<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Workspace pribadi dosen menyimpan berkas dengan user_id tanpa
 * mahasiswa_ta_id. Kolom mahasiswa_ta_id sejak awal NOT NULL sehingga
 * unggahan ke "Workspace Saya" selalu gagal (integrity constraint).
 * Jadikan nullable; foreign key ke mahasiswa_ta tetap dipertahankan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_files', function (Blueprint $table) {
            $table->unsignedBigInteger('mahasiswa_ta_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Tidak dikembalikan ke NOT NULL bila sudah ada berkas pribadi dosen.
        if (\Illuminate\Support\Facades\DB::table('workspace_files')->whereNull('mahasiswa_ta_id')->exists()) {
            return;
        }

        Schema::table('workspace_files', function (Blueprint $table) {
            $table->unsignedBigInteger('mahasiswa_ta_id')->nullable(false)->change();
        });
    }
};
