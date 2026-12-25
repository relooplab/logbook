<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Waktu mahasiswa terakhir menyatakan berkas finalisasi siap dijilid (checklist
 * wajib saat kirim). Null untuk kiriman sebelum checklist ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('thesis_finalizations', function (Blueprint $table) {
            $table->timestamp('siap_jilid_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('thesis_finalizations', function (Blueprint $table) {
            $table->dropColumn('siap_jilid_at');
        });
    }
};
