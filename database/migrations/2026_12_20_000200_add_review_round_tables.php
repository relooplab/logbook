<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * G1b: identitas poin lintas versi, permintaan dosen per putaran,
 * penilaian internal per reviewer, dan keputusan akhir per siklus.
 * Seluruhnya tambahan; data lama tidak dibackfill atau ditulis ulang.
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
            if (! Schema::hasColumn('logbook_entries', 'review_cycle')) {
                $table->unsignedInteger('review_cycle')->default(1);
            }
            if (! Schema::hasColumn('logbook_entries', 'review_state_version')) {
                $table->unsignedInteger('review_state_version')->default(1);
            }
        });

        if (! Schema::hasTable('logbook_review_points')) {
            Schema::create('logbook_review_points', function (Blueprint $table) {
                $table->id();
                $table->foreignId('mahasiswa_ta_id')->constrained('mahasiswa_ta')->cascadeOnDelete();
                $table->foreignId('origin_entry_id')->nullable()->constrained('logbook_entries')->nullOnDelete();
                $table->foreignId('source_comment_id')->nullable()->constrained('pdf_comments')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index('mahasiswa_ta_id', 'lrp_program_idx');
                $table->unique(['mahasiswa_ta_id', 'source_comment_id'], 'lrp_program_source_unique');
            });
        }

        if (! Schema::hasTable('logbook_review_requests')) {
            Schema::create('logbook_review_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('point_id')->constrained('logbook_review_points')->cascadeOnDelete();
                $table->foreignId('mahasiswa_ta_id')->constrained('mahasiswa_ta')->cascadeOnDelete();
                $table->foreignId('logbook_entry_id')->constrained('logbook_entries')->cascadeOnDelete();
                $table->foreignId('parent_entry_id')->nullable()->constrained('logbook_entries')->nullOnDelete();
                $table->string('jenis', 20);
                $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('source_comment_id')->nullable()->constrained('pdf_comments')->nullOnDelete();
                $table->unsignedInteger('source_file_version')->default(1);
                $table->string('source_file_path')->nullable();
                $table->unsignedInteger('round')->default(0);
                $table->unsignedInteger('cycle')->default(1);
                $table->string('kind', 20)->default('perbaikan');
                $table->string('status', 20)->default('active');
                $table->text('text_snapshot');
                $table->text('instruction')->nullable();
                $table->unsignedInteger('page_number')->nullable();
                $table->json('location')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->timestamps();

                $table->unique(['point_id', 'logbook_entry_id', 'cycle'], 'lrr_point_round_unique');
                $table->unique(['source_comment_id', 'logbook_entry_id'], 'lrr_source_unique');
                $table->index(['logbook_entry_id', 'cycle', 'status'], 'lrr_entry_status_idx');
                $table->index(['mahasiswa_ta_id', 'point_id'], 'lrr_program_point_idx');
            });
        }

        if (! Schema::hasTable('logbook_review_assessments')) {
            Schema::create('logbook_review_assessments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('logbook_entry_id')->constrained('logbook_entries')->cascadeOnDelete();
                $table->foreignId('point_id')->constrained('logbook_review_points')->cascadeOnDelete();
                $table->foreignId('review_request_id')->nullable()->constrained('logbook_review_requests')->nullOnDelete();
                $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedInteger('cycle')->default(1);
                $table->string('decision', 20);
                $table->text('note')->nullable();
                $table->foreignId('source_comment_id')->nullable()->constrained('pdf_comments')->nullOnDelete();
                $table->timestamps();

                $table->unique(['logbook_entry_id', 'cycle', 'point_id', 'reviewer_id'], 'lra_entry_point_reviewer_unique');
                $table->index(['logbook_entry_id', 'cycle', 'decision'], 'lra_entry_cycle_idx');
                $table->index('review_request_id', 'lra_request_idx');
            });
        }

        if (! Schema::hasTable('logbook_review_decisions')) {
            Schema::create('logbook_review_decisions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('logbook_entry_id')->constrained('logbook_entries')->cascadeOnDelete();
                $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedInteger('cycle')->default(1);
                $table->string('decision', 20);
                $table->text('feedback_snapshot')->nullable();
                $table->timestamps();

                $table->unique(['logbook_entry_id', 'cycle'], 'lrd_entry_cycle_unique');
                $table->index('reviewer_id', 'lrd_reviewer_idx');
            });
        }
    }

    public function down(): void
    {
        // Hanya tambahan G1b yang dilepas, berurutan terbalik dari FK.
        foreach ([
            'logbook_review_decisions',
            'logbook_review_assessments',
            'logbook_review_requests',
            'logbook_review_points',
        ] as $table) {
            if (Schema::hasTable($table)) {
                Schema::dropIfExists($table);
            }
        }

        Schema::table('logbook_entries', function (Blueprint $table) {
            if (Schema::hasColumn('logbook_entries', 'review_state_version')) {
                $table->dropColumn('review_state_version');
            }
            if (Schema::hasColumn('logbook_entries', 'review_cycle')) {
                $table->dropColumn('review_cycle');
            }
        });
    }
};
