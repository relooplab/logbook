<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan operasi idempoten untuk penambahan sumber ke draf umpan balik.
 * Tambahan murni; tanpa mengubah tabel/migrasi lama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_draft_operations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('logbook_entry_id');
            $table->foreignId('user_id');
            $table->unsignedInteger('cycle')->default(1);
            $table->string('operation_id', 100);
            $table->string('fingerprint', 64);
            $table->longText('appended');
            $table->timestamps();

            $table->foreign('logbook_entry_id', 'rdo_entry_fk')
                ->references('id')->on('logbook_entries')->cascadeOnDelete();
            $table->foreign('user_id', 'rdo_user_fk')
                ->references('id')->on('users')->cascadeOnDelete();
            $table->unique(['user_id', 'operation_id'], 'rdo_user_operation_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_draft_operations');
    }
};
