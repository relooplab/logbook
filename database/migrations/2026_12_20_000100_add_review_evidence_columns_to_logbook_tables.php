<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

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
            if (! Schema::hasColumn('logbook_entries', 'content_version')) {
                $table->unsignedInteger('content_version')->default(1);
            }
            if (! Schema::hasColumn('logbook_entries', 'file_version')) {
                $table->unsignedInteger('file_version')->default(1);
            }
            if (! Schema::hasColumn('logbook_entries', 'operation_id')) {
                $table->string('operation_id', 100)->nullable();
            }
            if (! Schema::hasColumn('logbook_entries', 'operation_actor_id')) {
                $table->unsignedBigInteger('operation_actor_id')->nullable();
            }
            if (! Schema::hasColumn('logbook_entries', 'operation_hash')) {
                $table->string('operation_hash', 64)->nullable();
            }
        });

        if (! $this->hasIndex('logbook_entries', 'logbook_entries_operation_actor_operation_unique')) {
            Schema::table('logbook_entries', function (Blueprint $table) {
                $table->unique(['operation_actor_id', 'operation_id'], 'logbook_entries_operation_actor_operation_unique');
            });
        }
        if ($this->hasIndex('logbook_entries', 'logbook_entries_operation_id_index')) {
            Schema::table('logbook_entries', function (Blueprint $table) {
                $table->dropIndex('logbook_entries_operation_id_index');
            });
        }

        Schema::table('pdf_comments', function (Blueprint $table) {
            if (! Schema::hasColumn('pdf_comments', 'file_version')) {
                $table->unsignedInteger('file_version')->nullable();
            }
            if (! Schema::hasColumn('pdf_comments', 'operation_id')) {
                $table->string('operation_id', 100)->nullable();
            }
            if (! Schema::hasColumn('pdf_comments', 'operation_hash')) {
                $table->string('operation_hash', 64)->nullable();
            }
        });

        if (! $this->hasIndex('pdf_comments', 'pdf_comments_user_operation_unique')) {
            Schema::table('pdf_comments', function (Blueprint $table) {
                $table->unique(['user_id', 'operation_id'], 'pdf_comments_user_operation_unique');
            });
        }
        if ($this->hasIndex('pdf_comments', 'pdf_comments_operation_id_index')) {
            Schema::table('pdf_comments', function (Blueprint $table) {
                $table->dropIndex('pdf_comments_operation_id_index');
            });
        }
    }

    public function down(): void
    {
        // Seluruh indeks milik migrasi ini dilepas SEBELUM kolom yang
        // diindeks; SQLite menolak drop kolom yang masih diindeks.
        foreach ([
            'pdf_comments_user_operation_unique',
            'pdf_comments_operation_id_index',
        ] as $index) {
            if ($this->hasIndex('pdf_comments', $index)) {
                Schema::table('pdf_comments', function (Blueprint $table) use ($index) {
                    $table->dropIndex($index);
                });
            }
        }

        Schema::table('pdf_comments', function (Blueprint $table) {
            if (Schema::hasColumn('pdf_comments', 'operation_hash')) {
                $table->dropColumn('operation_hash');
            }
            if (Schema::hasColumn('pdf_comments', 'operation_id')) {
                $table->dropColumn('operation_id');
            }
            if (Schema::hasColumn('pdf_comments', 'file_version')) {
                $table->dropColumn('file_version');
            }
        });

        foreach ([
            'logbook_entries_operation_actor_operation_unique',
            'logbook_entries_operation_id_index',
        ] as $index) {
            if ($this->hasIndex('logbook_entries', $index)) {
                Schema::table('logbook_entries', function (Blueprint $table) use ($index) {
                    $table->dropIndex($index);
                });
            }
        }

        Schema::table('logbook_entries', function (Blueprint $table) {
            if (Schema::hasColumn('logbook_entries', 'operation_hash')) {
                $table->dropColumn('operation_hash');
            }
            if (Schema::hasColumn('logbook_entries', 'operation_actor_id')) {
                $table->dropColumn('operation_actor_id');
            }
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
