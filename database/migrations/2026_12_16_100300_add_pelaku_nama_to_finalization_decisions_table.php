<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Snapshot nama pelaku keputusan finalisasi agar riwayat tetap menampilkan
 * nama semula walau akun dosen kemudian dihapus (user_id nullOnDelete).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finalization_decisions', function (Blueprint $table) {
            $table->string('pelaku_nama')->nullable()->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('finalization_decisions', function (Blueprint $table) {
            $table->dropColumn('pelaku_nama');
        });
    }
};
