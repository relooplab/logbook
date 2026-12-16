<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jejak penyelesaian program: kapan fase akhir tercapai, oleh siapa, dan caranya
 * (otomatis lewat finalisasi atau ditetapkan dosen pembimbing/penguji).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mahasiswa_ta', function (Blueprint $table) {
            $table->timestamp('selesai_at')->nullable()->after('fase');
            $table->foreignId('selesai_oleh_id')->nullable()->after('selesai_at')->constrained('users')->nullOnDelete();
            $table->string('selesai_cara', 20)->nullable()->after('selesai_oleh_id');
            $table->text('selesai_catatan')->nullable()->after('selesai_cara');
        });
    }

    public function down(): void
    {
        Schema::table('mahasiswa_ta', function (Blueprint $table) {
            $table->dropConstrainedForeignId('selesai_oleh_id');
            $table->dropColumn(['selesai_at', 'selesai_cara', 'selesai_catatan']);
        });
    }
};
