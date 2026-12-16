<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Berkas akhir program (finalisasi). TA punya 5 item, KP hanya file lengkap.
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
    public const ITEMS_TA = ['abstrak', 'keyword', 'cover', 'pengesahan', 'full_file'];

    public const ITEMS_KP = ['full_file'];

    /** Item berupa berkas PDF (sisanya teks). */
    public const FILE_ITEMS = ['cover', 'pengesahan', 'full_file'];

    public const ITEM_LABELS = [
        'abstrak' => 'Abstrak',
        'keyword' => 'Kata kunci',
        'cover' => 'Cover',
        'pengesahan' => 'Lembar pengesahan',
        'full_file' => 'File lengkap',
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
        'last_reminded_at',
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
        return self::itemsFor($this->mahasiswaTa);
    }

    public static function itemsFor(?MahasiswaTa $ta): array
    {
        return $ta?->isKp() ? self::ITEMS_KP : self::ITEMS_TA;
    }

    private function currentMahasiswaTa(): ?MahasiswaTa
    {
        if ($this->exists && $this->mahasiswa_ta_id) {
            $fresh = MahasiswaTa::withoutGlobalScopes()->find($this->mahasiswa_ta_id);
            if ($fresh) {
                return $fresh;
            }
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

        $ids = [];
        foreach ([
            $ta->pembimbing_1_id,
            $ta->pembimbing_2_id,
            $ta->penguji_1_id,
            $ta->penguji_2_id,
        ] as $id) {
            if ($id && ! in_array((int) $id, $ids, true)) {
                $ids[] = (int) $id;
            }
        }
        if ($ids === []) {
            return collect();
        }

        $users = User::whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn ($id) => $users->get($id))->filter()->values();
    }

    public function isReviewer(User $user): bool
    {
        return $this->reviewers()->contains(fn (User $d) => (int) $d->id === (int) $user->id);
    }

    /** Waktu kirim versi berjalan item (null untuk data lama tanpa jejak tepercaya). */
    public function submittedAt(string $item): ?CarbonInterface
    {
        $ta = $this->currentMahasiswaTa();
        if ($ta && ! in_array($item, self::itemsFor($ta), true)) {
            return null;
        }
        $value = $this->{$item.'_submitted_at'} ?? null;

        return $value ? Carbon::parse($value) : null;
    }

    /**
     * Batas akhir permintaan revisi Opsi A: first_approved_at + satu bulan
     * kalender (addMonthNoOverflow). Null bila tanggal persetujuan pertama
     * tidak tepercaya (data legacy tidak di-backfill).
     */
    public function reopenUntil(string $item): ?CarbonInterface
    {
        $ta = $this->currentMahasiswaTa();
        if ($ta && ! in_array($item, self::itemsFor($ta), true)) {
            return null;
        }
        $first = $this->{$item.'_first_approved_at'} ?? null;
        if (! $first) {
            return null;
        }

        return Carbon::parse($first)->addMonthNoOverflow();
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
        if (! in_array($item, self::itemsFor($ta), true)) {
            return false;
        }
        if ($this->{$item.'_status'} !== self::STATUS_APPROVED) {
            return false;
        }
        if (! $this->isReviewer($user)) {
            return false;
        }

        $approverId = $this->{$item.'_approved_by_id'} ?? null;
        if ($approverId === null) {
            // Fallback konservatif untuk baris approval lama yang belum punya kolom pelaku.
            $approverId = $this->approvals()
                ->where('item', $item)
                ->where('status', self::STATUS_APPROVED)
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->value('pembimbing_id');
        }
        if ($approverId === null || (int) $approverId === (int) $user->id) {
            return false;
        }

        $until = $this->reopenUntil($item);
        if ($until === null) {
            return false;
        }

        return now()->startOfSecond()->lessThanOrEqualTo($until->copy()->startOfSecond());
    }

    /**
     * Item program ini yang sedang menunggu keputusan dosen tertentu: item `submitted`,
     * dosen adalah reviewer SAAT INI, dan dosen itu belum mengambil keputusan pada
     * versi berjalan. Keputusan satu dosen langsung menyelesaikan item untuk semua.
     */
    public function itemsAwaiting(User $dosen): array
    {
        $ta = $this->currentMahasiswaTa();
        if (! $ta || $ta->status_ta !== MahasiswaTa::STATUS_AKTIF || $ta->isFinalFase() || ! $this->isReviewer($dosen)) {
            return [];
        }

        $decided = $this->approvals()
            ->where('pembimbing_id', $dosen->id)
            ->whereIn('status', [self::STATUS_APPROVED, self::STATUS_REJECTED])
            ->pluck('item')
            ->all();

        return array_values(array_filter(
            self::itemsFor($ta),
            fn ($item) => $this->{$item.'_status'} === self::STATUS_SUBMITTED && ! in_array($item, $decided, true)
        ));
    }

    /** Reviewer saat ini yang masih harus memutuskan item tertentu. */
    public function pendingDosenFor(string $item): Collection
    {
        $ta = $this->currentMahasiswaTa();
        if (! $ta || $ta->status_ta !== MahasiswaTa::STATUS_AKTIF || $ta->isFinalFase()
            || $this->{$item.'_status'} !== self::STATUS_SUBMITTED
            || ! in_array($item, self::itemsFor($ta), true)) {
            return collect();
        }

        $decidedIds = $this->approvals()
            ->where('item', $item)
            ->whereIn('status', [self::STATUS_APPROVED, self::STATUS_REJECTED])
            ->pluck('pembimbing_id')
            ->map(fn ($id) => (int) $id)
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
