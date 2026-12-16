<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penanda eksplisit buka-kembali dari fase akhir (unlock Opsi A saat program
 * Selesai). Dipakai inCompletionStage() agar perbaikan pasca-unlock tetap dapat
 * diakses tanpa mengubah aturan dashboard pra-sidang biasa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mahasiswa_ta', function (Blueprint $table) {
            $table->timestamp('revisi_dibuka_at')->nullable()->after('fase');
        });
    }

    public function down(): void
    {
        Schema::table('mahasiswa_ta', function (Blueprint $table) {
            $table->dropColumn('revisi_dibuka_at');
        });
    }
};
