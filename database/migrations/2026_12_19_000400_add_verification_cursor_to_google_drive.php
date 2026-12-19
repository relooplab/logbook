<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kursor verifikasi full scan Google Drive:
 * - google_drive_items.verified_at: kapan item terakhir dipastikan ada di Drive
 *   (exists OK) pada full scan.
 * - google_drive_connections.full_sync_started_at: waktu mulai full scan yang
 *   sedang berjalan; item dengan verified_at >= waktu ini tidak dicek ulang
 *   oleh job lanjutan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('google_drive_items', function (Blueprint $table) {
            $table->timestamp('verified_at')->nullable()->after('synced_at');
        });

        Schema::table('google_drive_connections', function (Blueprint $table) {
            $table->timestamp('full_sync_started_at')->nullable()->after('last_synced_at');
        });
    }

    public function down(): void
    {
        Schema::table('google_drive_items', function (Blueprint $table) {
            $table->dropColumn('verified_at');
        });

        Schema::table('google_drive_connections', function (Blueprint $table) {
            $table->dropColumn('full_sync_started_at');
        });
    }
};
