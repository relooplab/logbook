<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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

    private function backfill(string $table): void
    {
        // Query builder: published_at saja yang diubah, updated_at tidak disentuh.
        DB::table($table)->whereNull('published_at')->update(['published_at' => DB::raw('created_at')]);
        DB::table($table)->whereNull('published_at')->update(['published_at' => now()]);
    }

    public function up(): void
    {
        foreach (['pdf_comments', 'pdf_comment_replies'] as $table) {
            if (! Schema::hasColumn($table, 'published_at')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->timestamp('published_at')->nullable()->index();
                });
            } elseif (! $this->hasIndex($table, $table.'_published_at_index')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->index('published_at');
                });
            }
            $this->backfill($table);
        }
    }

    public function down(): void
    {
        foreach (['pdf_comment_replies', 'pdf_comments'] as $table) {
            $index = $table.'_published_at_index';
            if ($this->hasIndex($table, $index)) {
                Schema::table($table, function (Blueprint $blueprint) use ($index) {
                    $blueprint->dropIndex($index);
                });
            }
            if (Schema::hasColumn($table, 'published_at')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->dropColumn('published_at');
                });
            }
        }
    }
};
