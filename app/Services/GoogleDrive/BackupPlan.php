<?php

namespace App\Services\GoogleDrive;

use App\Models\MahasiswaTa;
use App\Models\Scopes\InstitutionScope;
use App\Models\ThesisFinalization;
use App\Models\User;
use App\Models\WorkspaceFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Rencana backup satu user ke Google Drive: daftar BackupItem (folder lebih
 * dulu daripada anaknya) yang menjadi acuan GoogleDriveSyncer.
 *
 * - Mahasiswa: per program (MahasiswaTa tempat ia anggota) ->
 *   `Tugas Akhir|Kerja Praktik/Workspace/<bab|Tanpa bab>` (+ `Arsip`).
 * - Dosen: `Workspace Saya/<bab|Tanpa bab>` (+ `Arsip`) untuk berkas pribadi
 *   (workspace_files.user_id = dosen, mahasiswa_ta_id null); dan untuk program
 *   yang dosennya terkait + sudah diberi akses ->
 *   `<Tugas Akhir|Kerja Praktik>/<Nama> (<NIM>)/Workspace/...` + `/Finalisasi/...`.
 * - Admin / role lain: rencana kosong.
 *
 * Key item berbasis ID (bukan nama), sehingga rename = ganti nama item Drive
 * yang sama, bukan buat baru.
 */
class BackupPlan
{
    public const ROOT_KEY = 'root';

    public const ROOT_NAME = 'Logbook – Backup';

    public const OWN_KEY = 'own';

    public const OWN_NAME = 'Workspace Saya';

    public const MHS_KEY = 'mhs';

    public const WS_NAME = 'Workspace';

    public const ARSIP_NAME = 'Arsip';

    public const FINAL_NAME = 'Finalisasi';

    public const NO_BAB_NAME = 'Tanpa bab';

    public const EMPTY_NAME = 'Tanpa nama';

    public const MAX_NAME_LENGTH = 120;

    /**
     * @return list<BackupItem> folder induk selalu sebelum anaknya
     */
    public static function for(User $user): array
    {
        if ($user->isAdmin()) {
            return [];
        }

        $isMahasiswa = $user->isMahasiswa();
        $isDosen = $user->isDosen();

        if (! $isMahasiswa && ! $isDosen) {
            return [];
        }

        $items = [self::folder(self::ROOT_KEY, null, self::ROOT_NAME)];

        if ($isMahasiswa) {
            self::appendMahasiswaPrograms($items, $user);
        }

        if ($isDosen) {
            self::appendDosenWorkspace($items, $user);
            self::appendDosenPrograms($items, $user);
        }

        // Urutan induk → anak: telusuri terbalik agar hanya rantai induk
        // berkas fisik yang lolos seleksi ikut dibuat, termasuk root.
        $needed = [];
        foreach (array_reverse($items) as $item) {
            if ($item->isFolder() && ! isset($needed[$item->key])) {
                continue;
            }
            $needed[$item->key] = true;
            if ($item->parentKey !== null) {
                $needed[$item->parentKey] = true;
            }
        }

        return array_values(array_filter($items, fn (BackupItem $item) => isset($needed[$item->key])));
    }

    /**
     * Nama aman untuk Google Drive: `/`, `\`, dan karakter kontrol diganti
     * `-`; trim; maks 120 karakter; kosong -> "Tanpa nama".
     */
    public static function safeName(?string $name): string
    {
        $value = (string) $name;
        $value = preg_replace('/[\/\\\\\x00-\x1F\x7F]/u', '-', $value) ?? $value;
        $value = preg_replace('/-{2,}/u', '-', $value) ?? $value;
        $value = trim($value);

        if (mb_strlen($value) > self::MAX_NAME_LENGTH) {
            $value = trim(mb_substr($value, 0, self::MAX_NAME_LENGTH));
        }

        return $value === '' ? self::EMPTY_NAME : $value;
    }

    /**
     * Key folder bab: satu folder untuk bab yang hanya beda kapitalisasi/spasi.
     */
    public static function babKey(?string $bab): string
    {
        $normalized = mb_strtolower(trim((string) $bab));

        return $normalized === '' ? '' : sha1($normalized);
    }

    // ------------------------------------------------------------------ mahasiswa

    /**
     * @param  list<BackupItem>  $items
     */
    private static function appendMahasiswaPrograms(array &$items, User $user): void
    {
        $programs = MahasiswaTa::withoutGlobalScope(InstitutionScope::class)
            ->where(function ($query) use ($user) {
                $query->where('user_id', $user->id)
                    ->orWhereHas('members', fn ($members) => $members->whereKey($user->id));
            })
            ->orderBy('id')
            ->get();

        if ($programs->isEmpty()) {
            return;
        }

        $labels = self::programLabels($programs);
        $files = self::workspaceFilesOfPrograms($programs->pluck('id')->all());

        foreach ($programs as $program) {
            $prefix = self::programPrefix($program).':'.$program->id;
            $items[] = self::folder($prefix, self::ROOT_KEY, self::safeName($labels[$program->id]));
            $items[] = self::folder($prefix.':ws', $prefix, self::WS_NAME);

            self::appendWorkspaceFiles($items, $prefix.':ws', $files->get($program->id) ?? collect());
        }
    }

    /**
     * Label folder program mahasiswa. Bila user punya >1 program jenis sama:
     * tambah `<tahun created_at>`; bila masih bentrok tambah ` (#id)`.
     *
     * @param  Collection<int, MahasiswaTa>  $programs
     * @return array<int, string> [mahasiswa_ta_id => label]
     */
    private static function programLabels(Collection $programs): array
    {
        $labels = [];
        $countByJenis = $programs->countBy(fn (MahasiswaTa $ta) => $ta->jenis);

        foreach ($programs as $ta) {
            $base = $ta->isKp() ? 'Kerja Praktik' : 'Tugas Akhir';

            if (($countByJenis[$ta->jenis] ?? 0) > 1) {
                $base .= ' '.($ta->created_at?->year ?? '');
            }

            $labels[$ta->id] = $base;
        }

        $groups = [];
        foreach ($programs as $ta) {
            $groups[$ta->jenis.'|'.$labels[$ta->id]][] = $ta->id;
        }

        foreach ($programs as $ta) {
            if (count($groups[$ta->jenis.'|'.$labels[$ta->id]]) > 1) {
                $labels[$ta->id] .= ' (#'.$ta->id.')';
            }
        }

        return $labels;
    }

    /**
     * @param  list<BackupItem>  $items
     */
    private static function appendDosenPrograms(array &$items, User $user): void
    {
        $programs = MahasiswaTa::withoutGlobalScope(InstitutionScope::class)
            ->where(function ($query) use ($user) {
                $query->where('pembimbing_1_id', $user->id)
                    ->orWhere('pembimbing_2_id', $user->id)
                    ->orWhere('penguji_1_id', $user->id)
                    ->orWhere('penguji_2_id', $user->id);
            })
            ->with('mahasiswa')
            ->orderBy('id')
            ->get()
            ->filter(fn (MahasiswaTa $ta) => $ta->dosenHasGrantedAccess())
            ->values();

        if ($programs->isEmpty()) {
            return;
        }

        $items[] = self::folder('program:ta', self::ROOT_KEY, 'Tugas Akhir');
        $items[] = self::folder('program:kp', self::ROOT_KEY, 'Kerja Praktik');

        $files = self::workspaceFilesOfPrograms($programs->pluck('id')->all());
        $finalizations = ThesisFinalization::whereIn('mahasiswa_ta_id', $programs->pluck('id')->all())
            ->get()
            ->keyBy('mahasiswa_ta_id');

        foreach ($programs as $program) {
            $prefix = self::MHS_KEY.':'.$program->id;
            $items[] = self::folder($prefix, $program->isKp() ? 'program:kp' : 'program:ta', self::safeName(self::dosenProgramName($program)));
            $items[] = self::folder($prefix.':ws', $prefix, self::WS_NAME);

            self::appendWorkspaceFiles($items, $prefix.':ws', $files->get($program->id) ?? collect());
            self::appendFinalization($items, $prefix, $program, $finalizations->get($program->id));
        }
    }

    /**
     * `Nama (NIM)` (bagian NIM dilewati bila kosong).
     */
    private static function dosenProgramName(MahasiswaTa $program): string
    {
        $name = trim((string) ($program->mahasiswa?->name ?? ''));
        $nim = trim((string) ($program->mahasiswa?->nim ?? ''));

        $who = $name === '' ? self::EMPTY_NAME : $name;
        if ($nim !== '') {
            $who .= ' ('.$nim.')';
        }

        return $who;
    }

    // ------------------------------------------------------------------ dosen

    /**
     * @param  list<BackupItem>  $items
     */
    private static function appendDosenWorkspace(array &$items, User $user): void
    {
        $files = WorkspaceFile::where('user_id', $user->id)
            ->whereNull('mahasiswa_ta_id')
            ->orderBy('id')
            ->get();

        $items[] = self::folder(self::OWN_KEY, self::ROOT_KEY, self::OWN_NAME);

        self::appendWorkspaceFiles($items, self::OWN_KEY, $files);
    }

    // ------------------------------------------------------------------ workspace

    /**
     * @param  array<int, list<WorkspaceFile>>  $programIds
     * @return Collection<int, Collection<int, WorkspaceFile>>
     */
    private static function workspaceFilesOfPrograms(array $programIds): Collection
    {
        if ($programIds === []) {
            return collect();
        }

        return WorkspaceFile::whereIn('mahasiswa_ta_id', $programIds)
            ->orderBy('id')
            ->get()
            ->groupBy('mahasiswa_ta_id');
    }

    /**
     * Tambahkan folder bab (+ Arsip bila ada berkas arsip) dan berkas-berkasnya
     * di bawah folder `$workspaceKey` yang sudah ditambahkan pemanggil.
     *
     * @param  list<BackupItem>  $items
     * @param  Collection<int, WorkspaceFile>  $files
     */
    private static function appendWorkspaceFiles(array &$items, string $workspaceKey, Collection $files): void
    {
        if ($files->isEmpty()) {
            return;
        }

        $disk = Storage::disk('local');
        $exists = fn (WorkspaceFile $file) => (string) $file->path !== ''
            && $disk->exists((string) $file->path);

        $active = $files->filter(fn (WorkspaceFile $file) => ! $file->is_archived);
        $archived = $files->filter(fn (WorkspaceFile $file) => $file->is_archived);

        $byBab = $active
            ->groupBy(fn (WorkspaceFile $file) => self::babKey($file->bab))
            ->sortBy(fn (Collection $group) => mb_strtolower(trim((string) $group->first()->bab)));

        foreach ($byBab as $babKey => $group) {
            $bab = trim((string) $group->first()->bab);

            if ($babKey === '') {
                $folderKey = $workspaceKey.':tanpa-bab';
                $folderName = self::NO_BAB_NAME;
            } else {
                $folderKey = $workspaceKey.':bab:'.$babKey;
                $folderName = self::safeName($bab);
            }

            $items[] = self::folder($folderKey, $workspaceKey, $folderName);

            foreach ($group->sortBy('id') as $file) {
                if (! $exists($file)) {
                    continue;
                }
                $items[] = self::workspaceFileItem($file, $folderKey);
            }
        }

        if ($archived->isNotEmpty()) {
            $arsipKey = $workspaceKey.':arsip';
            $items[] = self::folder($arsipKey, $workspaceKey, self::ARSIP_NAME);

            foreach ($archived->sortBy('id') as $file) {
                if (! $exists($file)) {
                    continue;
                }
                $items[] = self::workspaceFileItem($file, $arsipKey);
            }
        }
    }

    private static function workspaceFileItem(WorkspaceFile $file, string $folderKey): BackupItem
    {
        $path = (string) $file->path;
        $size = (int) $file->size;

        return new BackupItem(
            key: 'wf:'.$file->id,
            kind: BackupItem::KIND_FILE,
            parentKey: $folderKey,
            name: self::safeName($file->original_name),
            disk: 'local',
            path: $path,
            mime: (string) ($file->mime_type ?: 'application/octet-stream'),
            version: $path.'|'.$size,
        );
    }

    // ------------------------------------------------------------------ finalisasi

    /**
     * @param  list<BackupItem>  $items
     */
    private static function appendFinalization(
        array &$items,
        string $prefix,
        MahasiswaTa $program,
        ?ThesisFinalization $finalization,
    ): void {
        if ($finalization === null) {
            return;
        }

        $disk = Storage::disk('local');
        $files = [];

        $keys = $finalization->itemsFor($program);
        if (in_array('cover', $keys, true) && $finalization->hasLegacyPengesahan()) {
            $keys[] = 'pengesahan';
        }

        foreach ($keys as $item) {
            if (! in_array($item, ThesisFinalization::FILE_ITEMS, true)) {
                continue;
            }

            $statusItem = $item === 'pengesahan' ? 'cover' : $item;
            if ($finalization->{$statusItem.'_status'} !== ThesisFinalization::STATUS_APPROVED) {
                continue;
            }

            $path = (string) ($finalization->{$item.'_path'} ?? '');
            if ($path === '' || ! $disk->exists($path)) {
                continue;
            }

            $label = $finalization->itemLabel($item);
            $ext = pathinfo((string) ($finalization->{$item.'_original_name'} ?? ''), PATHINFO_EXTENSION)
                ?: pathinfo($path, PATHINFO_EXTENSION);

            $files[] = [
                'key' => 'fin:'.$finalization->id.':'.$item,
                'name' => self::safeName($label.($ext !== '' ? '.'.$ext : '')),
                'path' => $path,
                'mime' => self::mimeForExtension($ext),
                'size' => (int) $disk->size($path),
            ];
        }

        if ($files === []) {
            return;
        }

        $folderKey = $prefix.':fin';
        $items[] = self::folder($folderKey, $prefix, self::FINAL_NAME);

        foreach ($files as $file) {
            $items[] = new BackupItem(
                key: $file['key'],
                kind: BackupItem::KIND_FILE,
                parentKey: $folderKey,
                name: $file['name'],
                disk: 'local',
                path: $file['path'],
                mime: $file['mime'],
                version: $file['path'].'|'.$file['size'],
            );
        }
    }

    // ------------------------------------------------------------------ helpers

    private static function mimeForExtension(string $extension): string
    {
        $extension = strtolower(trim($extension));

        if ($extension === '') {
            return 'application/octet-stream';
        }

        try {
            $mimes = (new \Symfony\Component\Mime\MimeTypes())->getMimeTypes($extension);
        } catch (\Throwable) {
            $mimes = [];
        }

        return $mimes[0] ?? 'application/octet-stream';
    }

    private static function folder(string $key, ?string $parentKey, string $name): BackupItem
    {
        return new BackupItem(
            key: $key,
            kind: BackupItem::KIND_FOLDER,
            parentKey: $parentKey,
            name: $name,
            disk: null,
            path: null,
            mime: null,
            version: null,
        );
    }

    private static function programPrefix(MahasiswaTa $program): string
    {
        return $program->isKp() ? 'kp' : 'ta';
    }
}
