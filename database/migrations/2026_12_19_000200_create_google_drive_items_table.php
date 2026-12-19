<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Peta item aplikasi (source_key) -> item Google Drive (drive_id).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('google_drive_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connection_id')->constrained('google_drive_connections')->cascadeOnDelete();
            $table->string('source_key');
            $table->string('kind', 16);
            $table->string('drive_id');
            $table->string('version')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['connection_id', 'source_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('google_drive_items');
    }
};
