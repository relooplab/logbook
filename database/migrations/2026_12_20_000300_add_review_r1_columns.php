<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * G1b-R1: kolom tambahan untuk snapshot sumber/penerbit permintaan, siklus
 * kewajiban revisi, serta versi/CAS draf keputusan per siklus. Tambahan saja.
 */
return new class extends Migration
{
    private function hasIndex(string $table, string $index): bool
    {
        foreach (Schema::getIndexes($table) as $meta) {
            if (($meta['name'] ?? null) === $index) {
                return true;
            }
        }

        return false;
    }

    public function up(): void
    {
        Schema::table('logbook_entries', function (Blueprint $table) {
            if (! Schema::hasColumn('logbook_entries', 'review_source_cycle')) {
                $table->unsignedInteger('review_source_cycle')->nullable();
            }
        });

        Schema::table('logbook_review_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('logbook_review_requests', 'source_entry_id')) {
                $table->unsignedBigInteger('source_entry_id')->nullable();
            }
            if (! Schema::hasColumn('logbook_review_requests', 'author_name')) {
                $table->string('author_name')->nullable();
            }
            if (! Schema::hasColumn('logbook_review_requests', 'source_author_name')) {
                $table->string('source_author_name')->nullable();
            }
            if (! $this->hasIndex('logbook_review_requests', 'lrr_source_entry_idx')) {
                $table->index('source_entry_id', 'lrr_source_entry_idx');
            }
        });

        Schema::table('review_drafts', function (Blueprint $table) {
            if (! Schema::hasColumn('review_drafts', 'cycle')) {
                $table->unsignedInteger('cycle')->default(1);
            }
            if (! Schema::hasColumn('review_drafts', 'version')) {
                $table->unsignedInteger('version')->default(1);
            }
        });

        // Buat indeks pengganti dulu agar MySQL tidak menolak drop indeks lama yang masih dipakai FK (error 1553).
        if (! $this->hasIndex('review_drafts', 'rd_entry_user_cycle_unique')) {
            Schema::table('review_drafts', function (Blueprint $table) {
                $table->unique(['logbook_entry_id', 'user_id', 'cycle'], 'rd_entry_user_cycle_unique');
            });
        }

        // Satu draf per reviewer per entri per siklus; data siklus lama tetap.
        foreach (Schema::getIndexes('review_drafts') as $meta) {
            $name = $meta['name'] ?? null;
            if ($meta['unique'] ?? false) {
                $cols = array_map('strval', $meta['columns'] ?? []);
                if ($cols === ['logbook_entry_id', 'user_id']) {
                    Schema::table('review_drafts', fn (Blueprint $t) => $t->dropUnique($name));
                }
            }
        }

        if (! Schema::hasTable('review_draft_versions')) {
            Schema::create('review_draft_versions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('logbook_entry_id')->constrained('logbook_entries')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->unsignedInteger('cycle')->default(1);
                $table->unsignedInteger('version')->default(0);
                $table->timestamps();

                $table->unique(['logbook_entry_id', 'user_id', 'cycle'], 'rdv_entry_user_cycle_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('review_draft_versions');

        // Buat ulang indeks lama dulu sebelum drop indeks pengganti dan kolom yang dipakainya (hindari error 1553 MySQL).
        if (! $this->hasIndex('review_drafts', 'review_drafts_logbook_entry_id_user_id_unique')) {
            Schema::table('review_drafts', function (Blueprint $table) {
                $table->unique(['logbook_entry_id', 'user_id'], 'review_drafts_logbook_entry_id_user_id_unique');
            });
        }

        Schema::table('review_drafts', function (Blueprint $table) {
            if ($this->hasIndex('review_drafts', 'rd_entry_user_cycle_unique')) {
                $table->dropUnique('rd_entry_user_cycle_unique');
            }
            if (Schema::hasColumn('review_drafts', 'version')) {
                $table->dropColumn('version');
            }
            if (Schema::hasColumn('review_drafts', 'cycle')) {
                $table->dropColumn('cycle');
            }
        });

        Schema::table('logbook_review_requests', function (Blueprint $table) {
            if ($this->hasIndex('logbook_review_requests', 'lrr_source_entry_idx')) {
                $table->dropIndex('lrr_source_entry_idx');
            }
            foreach (['source_author_name', 'author_name', 'source_entry_id'] as $col) {
                if (Schema::hasColumn('logbook_review_requests', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('logbook_entries', function (Blueprint $table) {
            if (Schema::hasColumn('logbook_entries', 'review_source_cycle')) {
                $table->dropColumn('review_source_cycle');
            }
        });
    }
};
