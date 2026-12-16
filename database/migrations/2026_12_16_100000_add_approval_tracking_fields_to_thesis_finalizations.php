<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jejak per item untuk keputusan HQ 16 Des 2026 (PR 57):
 * - submitted_at: waktu kirim versi berjalan per item;
 * - auto_reminded_at: penanda pengingat otomatis untuk kiriman versi berjalan;
 * - first_approved_at: persetujuan pertama item (tidak pernah di-reset);
 * - approved_by_id: dosen yang menyetujui versi approved saat ini.
 * Semua kolom nullable & aditif; data lama tidak diisi paksa (konservatif).
 */
return new class extends Migration
{
    private array $items = ['abstrak', 'keyword', 'cover', 'pengesahan', 'full_file'];

    public function up(): void
    {
        Schema::table('thesis_finalizations', function (Blueprint $table) {
            $table->timestamp('last_reminded_at')->nullable();

            foreach ($this->items as $item) {
                $table->timestamp($item.'_submitted_at')->nullable();
                $table->timestamp($item.'_auto_reminded_at')->nullable();
                $table->timestamp($item.'_first_approved_at')->nullable();
                $table->unsignedBigInteger($item.'_approved_by_id')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('thesis_finalizations', function (Blueprint $table) {
            $table->dropColumn('last_reminded_at');

            foreach ($this->items as $item) {
                $table->dropColumn([
                    $item.'_submitted_at',
                    $item.'_auto_reminded_at',
                    $item.'_first_approved_at',
                    $item.'_approved_by_id',
                ]);
            }
        });
    }
};
