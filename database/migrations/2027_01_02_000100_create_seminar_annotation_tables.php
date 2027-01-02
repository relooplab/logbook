<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('seminar_annotation_files')) {
            Schema::create('seminar_annotation_files', function (Blueprint $table) {
                $table->id();
                $table->foreignId('seminar_submission_id')->constrained('seminar_submissions')->cascadeOnDelete();
                $table->char('sha256', 64);
                $table->string('path');
                $table->string('original_name')->nullable();
                $table->unsignedBigInteger('size')->default(0);
                $table->timestamps();

                $table->unique(['seminar_submission_id', 'sha256'], 'seminar_annotation_files_version_unique');
            });
        }

        if (! Schema::hasTable('seminar_annotations')) {
            Schema::create('seminar_annotations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('seminar_annotation_file_id')->constrained('seminar_annotation_files')->cascadeOnDelete();
                $table->foreignId('seminar_submission_id')->constrained('seminar_submissions')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->unsignedInteger('page_number');
                $table->double('pos_x');
                $table->double('pos_y');
                $table->double('x2');
                $table->double('y2');
                $table->text('comment');
                $table->json('payload');
                $table->timestamp('sent_at')->nullable();
                $table->foreignId('sent_entry_id')->nullable()->constrained('logbook_entries')->nullOnDelete();
                $table->timestamps();

                $table->index(['seminar_submission_id', 'user_id'], 'seminar_annotations_owner_index');
            });
        }

        if (! Schema::hasColumn('logbook_entries', 'seminar_submission_id')) {
            Schema::table('logbook_entries', function (Blueprint $table) {
                // Rantai revisi yang berasal dari catatan materi seminar.
                $table->foreignId('seminar_submission_id')->nullable()->after('parent_entry_id')
                    ->constrained('seminar_submissions')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('logbook_entries', 'seminar_submission_id')) {
            Schema::table('logbook_entries', function (Blueprint $table) {
                $table->dropConstrainedForeignId('seminar_submission_id');
            });
        }
        Schema::dropIfExists('seminar_annotations');
        Schema::dropIfExists('seminar_annotation_files');
    }
};
