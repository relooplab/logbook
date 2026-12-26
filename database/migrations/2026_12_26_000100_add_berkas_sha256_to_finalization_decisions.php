<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sidik jari berkas yang ditolak/diminta revisi, agar berkas yang isinya sama
 * persis tidak dikirim ulang. Null untuk item teks dan keputusan lama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finalization_decisions', function (Blueprint $table) {
            $table->string('berkas_sha256', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('finalization_decisions', function (Blueprint $table) {
            $table->dropColumn('berkas_sha256');
        });
    }
};
