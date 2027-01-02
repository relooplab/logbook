<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Catatan pribadi dosen pada materi seminar. Hanya penulisnya yang boleh
 * melihat; sengaja terpisah dari pdf_comments (yang terbaca semua dosen dan
 * admin). Catatan yang dikirim sebagai revisi disalin ke pdf_comments.
 */
class SeminarAnnotation extends Model
{
    protected $fillable = [
        'seminar_annotation_file_id',
        'seminar_submission_id',
        'user_id',
        'page_number',
        'pos_x',
        'pos_y',
        'x2',
        'y2',
        'comment',
        'payload',
        'sent_at',
        'sent_entry_id',
    ];

    protected function casts(): array
    {
        return [
            'page_number' => 'integer',
            'pos_x' => 'float',
            'pos_y' => 'float',
            'x2' => 'float',
            'y2' => 'float',
            'payload' => 'array',
            'sent_at' => 'datetime',
        ];
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(SeminarAnnotationFile::class, 'seminar_annotation_file_id');
    }

    public function sentEntry(): BelongsTo
    {
        return $this->belongsTo(LogbookEntry::class, 'sent_entry_id');
    }

    public function isSent(): bool
    {
        return $this->sent_at !== null;
    }
}
