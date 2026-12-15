<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Berkas akhir program (finalisasi). TA punya 5 item, KP hanya file lengkap.
 *
 * Status per item (`<item>_status`): draft → submitted → approved / rejected.
 * Kontrak "menunggu dosen X": item berstatus `submitted` DAN baris
 * FinalizationApproval (finalization, item, pembimbing X) berstatus `pending`.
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
    ];

    public function mahasiswaTa(): BelongsTo
    {
        return $this->belongsTo(MahasiswaTa::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(FinalizationApproval::class, 'finalization_id');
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
     * Item program ini yang sedang menunggu keputusan dosen tertentu: item `submitted`,
     * dosen adalah pembimbing SAAT INI, dan dosen itu belum menyetujuinya. Baris approval
     * yang belum ada (mis. pembimbing diganti setelah berkas dikirim) dihitung menunggu.
     */
    public function itemsAwaiting(User $dosen): array
    {
        $ta = $this->mahasiswaTa;
        if (! $ta || ! in_array((int) $dosen->id, array_map('intval', array_filter([$ta->pembimbing_1_id, $ta->pembimbing_2_id])), true)) {
            return [];
        }

        $approved = $this->approvals
            ->filter(fn ($a) => (int) $a->pembimbing_id === (int) $dosen->id && $a->status === 'approved')
            ->pluck('item')
            ->all();

        return array_values(array_filter(
            $this->items(),
            fn ($item) => $this->{$item.'_status'} === self::STATUS_SUBMITTED && ! in_array($item, $approved, true)
        ));
    }

    /** Pembimbing saat ini yang masih harus memutuskan item tertentu. */
    public function pendingDosenFor(string $item): Collection
    {
        $ta = $this->mahasiswaTa;
        if (! $ta || $this->{$item.'_status'} !== self::STATUS_SUBMITTED) {
            return collect();
        }

        return collect([$ta->pembimbing1, $ta->pembimbing2])
            ->filter()
            ->unique('id')
            ->filter(fn (User $d) => in_array($item, $this->itemsAwaiting($d), true))
            ->values();
    }

    /**
     * Finalisasi program aktif yang punya item menunggu dosen ini, terlama dulu.
     *
     * @return Collection<int, array{finalization: self, items: array}>
     */
    public static function awaitingFor(User $dosen): Collection
    {
        return self::query()
            ->whereHas('mahasiswaTa', fn ($q) => $q->where('status_ta', MahasiswaTa::STATUS_AKTIF)
                ->where(fn ($w) => $w->where('pembimbing_1_id', $dosen->id)->orWhere('pembimbing_2_id', $dosen->id)))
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
