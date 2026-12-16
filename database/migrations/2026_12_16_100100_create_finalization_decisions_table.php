<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat keputusan finalisasi yang permanen (append-only): pelaku, waktu,
 * alasan, termasuk setelah item dikirim ulang / diputuskan ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finalization_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('finalization_id')->constrained('thesis_finalizations')->cascadeOnDelete();
            $table->string('item', 32);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 32);
            $table->text('alasan')->nullable();
            $table->timestamps();
            $table->index(['finalization_id', 'item']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finalization_decisions');
    }
};
