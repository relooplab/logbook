<?php

namespace App\Observers;

use App\Jobs\SyncGoogleDrive;
use App\Models\MahasiswaTa;
use App\Models\Scopes\InstitutionScope;
use App\Models\WorkspaceFile;

/**
 * Pemicu sinkronisasi Google Drive saat berkas workspace berubah.
 *
 * - created: antrekan backup untuk penerima berkas.
 * - updated: hanya bila `bab`, `is_archived`, `path`, atau `original_name` berubah.
 *
 * Penerima: berkas Workspace Saya dosen (mahasiswa_ta_id null) -> pemiliknya;
 * berkas program -> pemilik + anggota kelompok, ditambah semua dosen terkait
 * (pembimbing/penguji) bila program sudah diberi akses.
 */
class WorkspaceFileDriveObserver
{
    private const WATCHED = ['bab', 'is_archived', 'path', 'original_name'];

    public function created(WorkspaceFile $file): void
    {
        SyncGoogleDrive::dispatchForUsers($this->recipients($file));
    }

    public function updated(WorkspaceFile $file): void
    {
        if (! $file->wasChanged(self::WATCHED)) {
            return;
        }

        SyncGoogleDrive::dispatchForUsers($this->recipients($file));
    }

    /**
     * @return list<int>
     */
    private function recipients(WorkspaceFile $file): array
    {
        if ($file->mahasiswa_ta_id === null) {
            return $file->user_id ? [(int) $file->user_id] : [];
        }

        $program = MahasiswaTa::withoutGlobalScope(InstitutionScope::class)
            ->find($file->mahasiswa_ta_id);

        if ($program === null) {
            return [];
        }

        $ids = $program->allMembers()
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($program->dosenHasGrantedAccess()) {
            $ids = array_merge($ids, array_map('intval', $program->allDosenIds()));
        }

        return array_values(array_unique($ids));
    }
}
