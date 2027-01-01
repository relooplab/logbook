<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Cover dan lembar pengesahan menjadi satu item (`cover`) untuk semua data.
 *
 * Data lama yang dua berkasnya terpisah: keadaan gabungannya mengikuti berkas
 * yang paling belum beres (ditolak > draf > menunggu > disetujui). Berkas
 * pengesahan tidak dihapus dan riwayat keputusannya tidak diubah.
 *
 * Keadaan terpisah tidak dapat disusun ulang, jadi down() sengaja kosong.
 */
return new class extends Migration
{
    private const URUTAN = ['rejected', 'draft', 'submitted', 'approved'];

    public function up(): void
    {
        // Satu transaksi: penggabungan tidak boleh diulang pada baris yang sudah selesai.
        DB::transaction(function () {
            DB::table('thesis_finalizations')
                ->where(fn ($q) => $q->whereNotNull('pengesahan_path')->orWhere('pengesahan_status', '!=', 'draft'))
                ->orderBy('id')->lockForUpdate()->get()
                ->each(fn ($row) => $this->gabungkan($row));
        });
    }

    private function gabungkan(object $row): void
    {
        $cover = $row->cover_status ?: 'draft';
        $pengesahan = $row->pengesahan_status ?: 'draft';
        $status = collect(self::URUTAN)->first(fn ($s) => $cover === $s || $pengesahan === $s) ?? 'draft';
        $latest = fn (string $suffix) => collect([$row->{'cover_'.$suffix}, $row->{'pengesahan_'.$suffix}])->filter()->max();

        $approvals = fn (string $item) => DB::table('finalization_approvals')
            ->where('finalization_id', $row->id)->where('item', $item);
        if ($status === 'draft') {
            $approvals('cover')->delete();
        } elseif ($cover !== $status) {
            $approvals('cover')->delete();
            $approvals('pengesahan')->update(['item' => 'cover']);
        }
        $approvals('pengesahan')->delete();

        DB::table('thesis_finalizations')->where('id', $row->id)->update([
            'cover_status' => $status,
            'cover_submitted_at' => $status === 'draft' ? null : $latest('submitted_at'),
            'cover_auto_reminded_at' => $status === 'submitted' ? $latest('auto_reminded_at') : $row->cover_auto_reminded_at,
            'cover_first_approved_at' => $status === 'approved' ? $latest('first_approved_at') : $row->cover_first_approved_at,
            'cover_approved_by_id' => $status === 'approved' ? ($row->cover_approved_by_id ?? $row->pengesahan_approved_by_id) : null,
            'pengesahan_status' => 'draft',
            'pengesahan_submitted_at' => null,
            'pengesahan_auto_reminded_at' => null,
            'pengesahan_first_approved_at' => null,
            'pengesahan_approved_by_id' => null,
        ]);
    }

    public function down(): void
    {
        // Lihat keterangan di atas.
    }
};
