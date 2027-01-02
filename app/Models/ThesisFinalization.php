<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Berkas akhir program (finalisasi). TA punya 4 item, KP hanya file lengkap.
 *
 * Cover dan lembar pengesahan adalah SATU item (`cover`). Data lama yang lembar
 * pengesahannya diunggah terpisah menyimpan berkas itu di `pengesahan_path`
 * sebagai lampiran baca-saja (lihat hasLegacyPengesahan) sampai mahasiswa
 * mengunggah PDF gabungannya; statusnya selalu mengikuti `cover`.
 *
 * Status per item (`<item>_status`): draft → submitted → approved / rejected.
 * Kontrak baru (keputusan HQ 16 Des 2026):
 * - semua dosen terkait (P1/P2/penguji 1/2, unik) adalah reviewer;
 * - cukup SATU keputusan per item submitted (approve/reject);
 * - item approved dapat diminta revisi (unlock Opsi A) oleh dosen lain yang
 *   terkait sampai first_approved_at + satu bulan kalender;
 * - submitted_at, auto_reminded_at, first_approved_at, approved_by_id per item.
 */
class ThesisFinalization extends Model
{
    public const ITEMS_TA = ['abstrak', 'keyword', 'cover', 'full_file'];

    public const ITEMS_KP = ['full_file'];

    /** Kolom berkas PDF (sisanya teks); `pengesahan` hanya terisi pada data lama. */
    public const FILE_ITEMS = ['cover', 'pengesahan', 'full_file'];

    /**
     * Batas ukuran PDF per item (MB). Total satu formulir harus di bawah batas
     * 100 MB per request di Cloudflare: cover 15 + file lengkap 75 = 90 MB.
     */
    public const MAX_MB = ['cover' => 15, 'pengesahan' => 15, 'full_file' => 75];

    public const ITEM_LABELS = [
        'abstrak' => 'Abstrak',
        'keyword' => 'Kata kunci',
        'cover' => 'Cover & lembar pengesahan',
        'pengesahan' => 'Lembar pengesahan',
        'full_file' => 'File lengkap',
    ];

    /** Checklist wajib sebelum berkas dikirim (TA dan KP; pada KP lembar pengesahan ada di dalam laporan). */
    public const PERNYATAAN = [
        'revisi' => 'Semua revisi dari pembimbing dan penguji sudah selesai',
        'bersih' => 'Naskah bersih: tidak ada komentar, coretan, atau bagian yang masih kosong',
        'pengesahan' => 'Lembar pengesahan sudah ditandatangani lengkap',
        'siap_jilid' => 'Berkas ini siap dijilid apa adanya',
    ];

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    /** Keadaan item untuk tampilan: `empty` = draf yang belum diisi sama sekali. */
    public const STATE_LABELS = [
        'empty' => 'Belum diisi',
        'draft' => 'Draf',
        'submitted' => 'Menunggu persetujuan',
        'approved' => 'Disetujui',
        'rejected' => 'Perlu diperbaiki',
    ];

    protected $fillable = [
        'mahasiswa_ta_id', 'abstrak', 'keyword',
        'cover_path', 'cover_original_name',
        'pengesahan_path', 'pengesahan_original_name',
        'full_file_path', 'full_file_original_name',
        'abstrak_status', 'keyword_status', 'cover_status',
        'pengesahan_status', 'full_file_status', 'nilai',
        'last_reminded_at', 'siap_jilid_at',
        'abstrak_submitted_at', 'keyword_submitted_at', 'cover_submitted_at',
        'pengesahan_submitted_at', 'full_file_submitted_at',
        'abstrak_auto_reminded_at', 'keyword_auto_reminded_at', 'cover_auto_reminded_at',
        'pengesahan_auto_reminded_at', 'full_file_auto_reminded_at',
        'abstrak_first_approved_at', 'keyword_first_approved_at', 'cover_first_approved_at',
        'pengesahan_first_approved_at', 'full_file_first_approved_at',
        'abstrak_approved_by_id', 'keyword_approved_by_id', 'cover_approved_by_id',
        'pengesahan_approved_by_id', 'full_file_approved_by_id',
    ];

    protected function casts(): array
    {
        return [
            'last_reminded_at' => 'datetime',
            'siap_jilid_at' => 'datetime',
            'abstrak_submitted_at' => 'datetime',
            'keyword_submitted_at' => 'datetime',
            'cover_submitted_at' => 'datetime',
            'pengesahan_submitted_at' => 'datetime',
            'full_file_submitted_at' => 'datetime',
            'abstrak_auto_reminded_at' => 'datetime',
            'keyword_auto_reminded_at' => 'datetime',
            'cover_auto_reminded_at' => 'datetime',
            'pengesahan_auto_reminded_at' => 'datetime',
            'full_file_auto_reminded_at' => 'datetime',
            'abstrak_first_approved_at' => 'datetime',
            'keyword_first_approved_at' => 'datetime',
            'cover_first_approved_at' => 'datetime',
            'pengesahan_first_approved_at' => 'datetime',
            'full_file_first_approved_at' => 'datetime',
        ];
    }

    public function mahasiswaTa(): BelongsTo
    {
        return $this->belongsTo(MahasiswaTa::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(FinalizationApproval::class, 'finalization_id');
    }

    /** Riwayat keputusan permanen (append-only). */
    public function decisions(): HasMany
    {
        return $this->hasMany(FinalizationDecision::class, 'finalization_id');
    }

    /** Item yang berlaku untuk program ini. */
    public function items(): array
    {
        return $this->itemsFor($this->mahasiswaTa);
    }

    /** Item yang berlaku bila program (mis. baris terkunci) sudah di tangan. */
    public function itemsFor(?MahasiswaTa $ta): array
    {
        if ($ta?->isKp()) {
            return self::ITEMS_KP;
        }

        return self::ITEMS_TA;
    }

    /** Data lama: lembar pengesahan masih berkas tersendiri, belum diganti PDF gabungan. */
    public function hasLegacyPengesahan(): bool
    {
        return filled($this->pengesahan_path);
    }

    /** Item pada riwayat keputusan yang termasuk item ini (data lama: pengesahan terpisah). */
    public static function historyItems(string $item): array
    {
        return $item === 'cover' ? ['cover', 'pengesahan'] : [$item];
    }

    public function itemLabel(string $item): string
    {
        return self::ITEM_LABELS[$item] ?? $item;
    }

    /** Penjelasan singkat isi item untuk mahasiswa. */
    public function itemHelp(string $item): string
    {
        return match ($item) {
            'abstrak' => 'Salin naskah abstrak yang ada di tugas akhir/skripsi Anda.',
            'keyword' => 'Istilah utama yang mewakili topik TA, umumnya 3–5 kata kunci, sama dengan yang tercantum di bawah abstrak.',
            'cover' => 'Satu PDF berisi halaman sampul dan lembar pengesahan yang sudah ditandatangani.',
            'full_file' => $this->mahasiswaTa?->isKp()
                ? 'Laporan KP final yang utuh dalam satu PDF, dari sampul sampai lampiran.'
                : 'Naskah TA final yang utuh dalam satu PDF, dari sampul sampai lampiran.',
            default => '',
        };
    }

    private function currentMahasiswaTa(): ?MahasiswaTa
    {
        if ($this->relationLoaded('mahasiswaTa')) {
            return $this->getRelation('mahasiswaTa');
        }

        return $this->mahasiswaTa;
    }

    public function isItemApproved(string $item): bool
    {
        return $this->{$item.'_status'} === self::STATUS_APPROVED;
    }

    /** Item sudah punya isi (teks atau berkas), terlepas dari statusnya. */
    public function itemFilled(string $item): bool
    {
        return in_array($item, self::FILE_ITEMS, true)
            ? filled($this->{$item.'_path'})
            : filled($this->{$item});
    }

    /** Item masih draf (status kosong/null termasuk draf) — belum dikirim mahasiswa. */
    public function isDraft(string $item): bool
    {
        $status = $this->{$item.'_status'} ?? null;

        return $status === null || $status === '' || $status === self::STATUS_DRAFT;
    }

    /**
     * Berkas draf tertutup bagi dosen reviewer yang bukan anggota program dan
     * bukan admin berwenang. Dipakai halaman/file dan lampiran chat.
     */
    public function isDraftHiddenFor(User $user, string $item = 'full_file'): bool
    {
        $ta = $this->currentMahasiswaTa();
        if (! $ta) {
            return false;
        }

        $isMember = $ta->isMember($user);
        $isAdmin = $user->isAdmin()
            && ($user->isSystemAdmin() || $user->institution_id === null || $ta->institution_id === $user->institution_id);
        $isReviewer = $user->isDosen() && ($ta->isPembimbing($user) || $ta->isPenguji($user));

        return $isReviewer && ! $isMember && ! $isAdmin && $this->isDraft($item === 'pengesahan' ? 'cover' : $item);
    }

    /**
     * Ukuran dan waktu unggah berkas tersimpan; null bila berkas tidak ada.
     *
     * @return array{ukuran: string, diunggah: CarbonInterface}|null
     */
    public function fileInfo(string $item): ?array
    {
        $path = in_array($item, self::FILE_ITEMS, true) ? $this->{$item.'_path'} : null;
        $disk = Storage::disk('local');
        if (blank($path) || ! $disk->exists($path)) {
            return null;
        }
        $bytes = $disk->size($path);

        return [
            'ukuran' => $bytes >= 1048576
                ? number_format($bytes / 1048576, 1, ',', '.').' MB'
                : max(1, (int) ceil($bytes / 1024)).' KB',
            'diunggah' => Carbon::createFromTimestamp($disk->lastModified($path), config('app.timezone')),
        ];
    }

    /** Sidik jari berkas tersimpan suatu item (null untuk teks/berkas tidak ada). */
    public function fileHash(string $item): ?string
    {
        $path = in_array($item, self::FILE_ITEMS, true) ? $this->{$item.'_path'} : null;

        return filled($path) && Storage::disk('local')->exists($path)
            ? self::hashFile(Storage::disk('local')->path($path))
            : null;
    }

    public static function hashFile(string $path): ?string
    {
        return is_file($path) && filesize($path) > 0 ? (hash_file('sha256', $path) ?: null) : null;
    }

    /** Penanda versi kiriman, agar dosen tidak memutuskan versi yang belum dilihatnya. */
    public function versiKiriman(string $item): string
    {
        return (string) ($this->{$item.'_submitted_at'}?->getTimestamp() ?? '');
    }

    /** empty | draft | submitted | approved | rejected */
    public function itemState(string $item): string
    {
        $status = $this->{$item.'_status'} ?: self::STATUS_DRAFT;

        return $status === self::STATUS_DRAFT && ! $this->itemFilled($item) ? 'empty' : $status;
    }

    /** Jumlah item per keadaan, mis. ['approved' => 3, 'submitted' => 2]. */
    public function stateCounts(): array
    {
        return collect($this->items())->countBy(fn ($item) => $this->itemState($item))->all();
    }

    public function allItemsApproved(): bool
    {
        foreach ($this->items() as $item) {
            if ($this->{$item.'_status'} !== self::STATUS_APPROVED) {
                return false;
            }
        }

        return true;
    }

    /** @return array<int, int> ID dosen terkait (P1, P2, penguji 1, penguji 2) unik. */
    private function reviewerIds(?MahasiswaTa $ta = null): array
    {
        $ta ??= $this->currentMahasiswaTa();
        if (! $ta) {
            return [];
        }

        return array_map('intval', $ta->allDosenIds());
    }

    private function isReviewerFor(User $user, ?MahasiswaTa $ta = null): bool
    {
        if (! $user->isDosen()) {
            return false;
        }

        return in_array((int) $user->id, $this->reviewerIds($ta), true);
    }

    /**
     * Semua dosen terkait program saat ini (P1, P2, penguji 1, penguji 2),
     * unik per user, dalam urutan peran. Dibaca dari program terbaru.
     *
     * @return Collection<int, User>
     */
    public function reviewers(): Collection
    {
        $ta = $this->currentMahasiswaTa();
        if (! $ta) {
            return collect();
        }

        $relations = ['pembimbing1', 'pembimbing2', 'penguji1', 'penguji2'];
        if (collect($relations)->every(fn ($relation) => $ta->relationLoaded($relation))) {
            $reviewers = collect();
            foreach ([$ta->pembimbing1, $ta->pembimbing2, $ta->penguji1, $ta->penguji2] as $dosen) {
                if ($dosen && ! $reviewers->contains(fn ($u) => (int) $u->id === (int) $dosen->id)) {
                    $reviewers->push($dosen);
                }
            }

            return $reviewers->values();
        }

        $ids = $this->reviewerIds($ta);
        if ($ids === []) {
            return collect();
        }

        $users = User::whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn ($id) => $users->get($id))->filter()->values();
    }

    public function isReviewer(User $user): bool
    {
        return $this->isReviewerFor($user);
    }

    /**
     * Koleksi approvals yang sudah dimuat dipakai ulang untuk display agar tidak
     * terjadi query per item.
     */
    private function displayApprovals(): Collection
    {
        if ($this->relationLoaded('approvals')) {
            return $this->getRelation('approvals');
        }

        return $this->approvals()->get();
    }

    /** Waktu kirim versi berjalan item (null untuk data lama tanpa jejak tepercaya). */
    public function submittedAt(string $item): ?CarbonInterface
    {
        $ta = $this->currentMahasiswaTa();
        if ($ta && ! in_array($item, $this->itemsFor($ta), true)) {
            return null;
        }
        $value = $this->{$item.'_submitted_at'} ?? null;

        return $value ? Carbon::parse($value) : null;
    }

    private function menolak(FinalizationDecision $decision): bool
    {
        return in_array($decision->action, [FinalizationDecision::ACTION_REJECTED, FinalizationDecision::ACTION_REVISION_REQUESTED], true);
    }

    /**
     * Data lama: cover dan lembar pengesahan dikirim bersama tetapi diputuskan
     * terpisah. Keputusan atas bagian yang belum diputuskan masih milik kiriman
     * yang sudah ditutup bila jaraknya paling lama satu jam dan tidak ada
     * kiriman baru di antaranya.
     *
     * @param  array<int, FinalizationDecision>  $kiriman
     */
    private function satuKiriman(array $kiriman, FinalizationDecision $decision): bool
    {
        $akhir = $kiriman[array_key_last($kiriman)];
        if (collect($kiriman)->contains('item', $decision->item) || ! $akhir->created_at || ! $decision->created_at) {
            return false;
        }
        if ($akhir->created_at->diffInMinutes($decision->created_at, true) > 60) {
            return false;
        }
        $dikirim = $this->submittedAt($decision->item === 'pengesahan' ? 'cover' : $decision->item);

        return ! $dikirim || ! $dikirim->betweenExcluded($akhir->created_at, $decision->created_at);
    }

    /**
     * Keputusan satu item dikelompokkan per pengiriman berkas, terurut dari
     * yang terlama. Satu pengiriman ditutup oleh keputusan penolakan atau
     * permintaan revisi (mahasiswa harus mengirim ulang); persetujuan dan
     * penarikan persetujuan tetap berada di pengiriman yang sama. Pengiriman
     * yang sedang menunggu keputusan ikut dihitung walau belum ada keputusan.
     *
     * @return array<int, array{nomor: int, decisions: Collection<int, FinalizationDecision>, keputusan: ?FinalizationDecision, dikirim_at: ?CarbonInterface}>
     */
    public function pengiriman(string $item): array
    {
        $decisions = $this->decisions
            ->whereIn('item', self::historyItems($item))
            ->sortBy(fn ($d) => (($d->created_at?->getTimestamp() ?? 0) * 1000000) + ($d->id ?? 0))
            ->values();

        $groups = [];
        $current = [];
        foreach ($decisions as $decision) {
            if ($current === [] && $groups !== [] && $this->satuKiriman($groups[count($groups) - 1], $decision)) {
                $groups[count($groups) - 1][] = $decision;

                continue;
            }
            $current[] = $decision;
            if ($this->menolak($decision)) {
                $groups[] = $current;
                $current = [];
            }
        }

        // Kiriman yang belum diputuskan: belum ada keputusan sama sekali, atau
        // kiriman baru sesudah penolakan yang belum diputuskan.
        $menunggu = $current === [] && $this->itemState($item) === self::STATUS_SUBMITTED;
        if ($current !== []) {
            $groups[] = $current;
        }
        if ($menunggu) {
            $groups[] = [];
        }

        $submittedAt = $this->submittedAt($item);
        $total = count($groups);

        return array_map(fn (array $items, int $index) => [
            'nomor' => $index + 1,
            'decisions' => collect($items),
            // Penolakan menang atas persetujuan bagian lain pada kiriman yang sama.
            'keputusan' => $items === [] ? null : (collect($items)->last(fn ($d) => $this->menolak($d)) ?? $items[array_key_last($items)]),
            // Hanya kiriman berjalan yang waktu kirimnya tersimpan (kolom *_submitted_at).
            'dikirim_at' => $index === $total - 1 ? $submittedAt : null,
        ], $groups, array_keys($groups));
    }

    /**
     * Batas akhir permintaan revisi Opsi A: first_approved_at + satu bulan
     * kalender (addMonthNoOverflow). Null bila tanggal persetujuan pertama
     * tidak tepercaya (data legacy tidak di-backfill).
     */
    public function reopenUntil(string $item): ?CarbonInterface
    {
        return $this->reopenUntilFor($this->currentMahasiswaTa(), $item);
    }

    private function reopenUntilFor(?MahasiswaTa $ta, string $item): ?CarbonInterface
    {
        if ($ta && ! in_array($item, $this->itemsFor($ta), true)) {
            return null;
        }
        $first = $this->{$item.'_first_approved_at'} ?? null;
        if (! $first) {
            return null;
        }

        return Carbon::parse($first)->addMonthNoOverflow();
    }

    /** Pemberi persetujuan versi berjalan (kolom pelaku, fallback approval lama). */
    private function approvedById(string $item): ?int
    {
        $approverId = $this->{$item.'_approved_by_id'} ?? null;
        if ($approverId !== null) {
            return (int) $approverId;
        }

        $approval = $this->displayApprovals()
            ->filter(fn ($a) => $a->item === $item && $a->status === self::STATUS_APPROVED)
            ->sortByDesc(fn ($a) => (($a->updated_at?->getTimestamp() ?? 0) * 1000000) + ($a->id ?? 0))
            ->first();

        return $approval ? (int) $approval->pembimbing_id : null;
    }

    /**
     * Opsi A: dosen lain yang terkait (bukan pemberi persetujuan versi ini)
     * boleh meminta revisi item approved sampai tepat batas waktu (inklusif,
     * presisi detik) selama program aktif.
     */
    public function canReopen(User $user, string $item): bool
    {
        $ta = $this->currentMahasiswaTa();
        if (! $ta || $ta->status_ta !== MahasiswaTa::STATUS_AKTIF) {
            return false;
        }
        if (! in_array($item, $this->itemsFor($ta), true)) {
            return false;
        }
        if ($this->{$item.'_status'} !== self::STATUS_APPROVED) {
            return false;
        }
        if (! $this->isReviewerFor($user, $ta)) {
            return false;
        }

        $approverId = $this->approvedById($item);
        if ($approverId === null || $approverId === (int) $user->id) {
            return false;
        }

        $until = $this->reopenUntilFor($ta, $item);
        if ($until === null) {
            return false;
        }

        return now()->startOfSecond()->lessThanOrEqualTo($until->copy()->startOfSecond());
    }

    /**
     * Pemberi persetujuan versi berjalan boleh menarik persetujuannya sendiri
     * selama program aktif, termasuk setelah program Selesai.
     */
    public function canWithdrawApproval(User $user, string $item): bool
    {
        $ta = $this->currentMahasiswaTa();

        return $ta !== null
            && $ta->status_ta === MahasiswaTa::STATUS_AKTIF
            && in_array($item, $this->itemsFor($ta), true)
            && $this->{$item.'_status'} === self::STATUS_APPROVED
            && $this->isReviewerFor($user, $ta)
            && $this->approvedById($item) === (int) $user->id;
    }

    /**
     * Item program ini yang sedang menunggu keputusan dosen tertentu: item `submitted`,
     * dosen adalah reviewer SAAT INI, dan dosen itu belum mengambil keputusan pada
     * versi berjalan. Keputusan satu dosen langsung menyelesaikan item untuk semua.
     */
    public function itemsAwaiting(User $dosen): array
    {
        $ta = $this->currentMahasiswaTa();
        if (! $ta || $ta->status_ta !== MahasiswaTa::STATUS_AKTIF || $ta->isFinalFase() || ! $this->isReviewerFor($dosen, $ta)) {
            return [];
        }

        $decided = $this->displayApprovals()
            ->filter(fn ($a) => (int) $a->pembimbing_id === (int) $dosen->id
                && in_array($a->status, [self::STATUS_APPROVED, self::STATUS_REJECTED], true))
            ->pluck('item')
            ->all();

        return array_values(array_filter(
            $this->itemsFor($ta),
            fn ($item) => $this->{$item.'_status'} === self::STATUS_SUBMITTED && ! in_array($item, $decided, true)
        ));
    }

    /** Reviewer saat ini yang masih harus memutuskan item tertentu. */
    public function pendingDosenFor(string $item): Collection
    {
        $ta = $this->currentMahasiswaTa();
        if (! $ta || $ta->status_ta !== MahasiswaTa::STATUS_AKTIF || $ta->isFinalFase()
            || $this->{$item.'_status'} !== self::STATUS_SUBMITTED
            || ! in_array($item, $this->itemsFor($ta), true)) {
            return collect();
        }

        $decidedIds = $this->displayApprovals()
            ->filter(fn ($a) => $a->item === $item
                && in_array($a->status, [self::STATUS_APPROVED, self::STATUS_REJECTED], true))
            ->map(fn ($a) => (int) $a->pembimbing_id)
            ->all();

        return $this->reviewers()
            ->reject(fn (User $d) => in_array((int) $d->id, $decidedIds, true))
            ->values();
    }

    /**
     * Finalisasi program aktif (belum Selesai) yang punya item menunggu dosen ini.
     * Program Selesai/nonaktif tidak ditagih.
     *
     * @return Collection<int, array{finalization: self, items: array}>
     */
    public static function awaitingFor(User $dosen): Collection
    {
        $finalTa = array_key_last(MahasiswaTa::FASES);
        $finalKp = array_key_last(MahasiswaTa::FASES_KP);

        return self::query()
            ->whereHas('mahasiswaTa', function ($q) use ($dosen, $finalTa, $finalKp) {
                $q->where('status_ta', MahasiswaTa::STATUS_AKTIF)
                    ->where(function ($w) use ($dosen) {
                        $w->where('pembimbing_1_id', $dosen->id)
                            ->orWhere('pembimbing_2_id', $dosen->id)
                            ->orWhere('penguji_1_id', $dosen->id)
                            ->orWhere('penguji_2_id', $dosen->id);
                    })
                    ->where(function ($w) use ($finalTa, $finalKp) {
                        $w->where(fn ($t) => $t->where('jenis', MahasiswaTa::JENIS_TA)->where('fase', '!=', $finalTa))
                            ->orWhere(fn ($t) => $t->where('jenis', MahasiswaTa::JENIS_KP)->where('fase', '!=', $finalKp));
                    });
            })
            ->where(function ($q) {
                foreach (self::ITEMS_TA as $item) {
                    $q->orWhere($item.'_status', self::STATUS_SUBMITTED);
                }
            })
            ->with(['approvals', 'mahasiswaTa.mahasiswa'])
            ->orderBy('updated_at')
            ->get()
            ->map(fn (self $f) => ['finalization' => $f, 'items' => $f->itemsAwaiting($dosen)])
            ->filter(fn ($row) => $row['items'] !== [])
            ->values();
    }
}
