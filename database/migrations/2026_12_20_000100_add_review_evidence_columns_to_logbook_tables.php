<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('logbook_entries', function (Blueprint $table) {
            if (! Schema::hasColumn('logbook_entries', 'content_version')) {
                $table->unsignedInteger('content_version')->default(1);
            }
            if (! Schema::hasColumn('logbook_entries', 'file_version')) {
                $table->unsignedInteger('file_version')->default(1);
            }
            if (! Schema::hasColumn('logbook_entries', 'operation_id')) {
                $table->string('operation_id', 100)->nullable()->index();
            }
        });

        Schema::table('pdf_comments', function (Blueprint $table) {
            if (! Schema::hasColumn('pdf_comments', 'file_version')) {
                $table->unsignedInteger('file_version')->nullable();
            }
            if (! Schema::hasColumn('pdf_comments', 'operation_id')) {
                $table->string('operation_id', 100)->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('pdf_comments', function (Blueprint $table) {
            if (Schema::hasColumn('pdf_comments', 'operation_id')) {
                $table->dropColumn('operation_id');
            }
            if (Schema::hasColumn('pdf_comments', 'file_version')) {
                $table->dropColumn('file_version');
            }
        });

        Schema::table('logbook_entries', function (Blueprint $table) {
            if (Schema::hasColumn('logbook_entries', 'operation_id')) {
                $table->dropColumn('operation_id');
            }
            if (Schema::hasColumn('logbook_entries', 'file_version')) {
                $table->dropColumn('file_version');
            }
            if (Schema::hasColumn('logbook_entries', 'content_version')) {
                $table->dropColumn('content_version');
            }
        });
    }
};
