<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Simpan nama & parent Drive terakhir yang diterapkan pada tiap item agar
 * deteksi rename/move tidak perlu request ke Google Drive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('google_drive_items', function (Blueprint $table) {
            $table->string('name')->nullable()->after('version');
            $table->string('parent_id')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('google_drive_items', function (Blueprint $table) {
            $table->dropColumn(['name', 'parent_id']);
        });
    }
};
