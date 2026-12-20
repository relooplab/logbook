<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Keputusan akhir entri (approve/revisi/archive) satu kali per siklus review. */
class LogbookReviewDecision extends Model
{
    public const DECISION_APPROVE = 'approve';

    public const DECISION_REVISI = 'revisi';

    public const DECISION_ARCHIVE = 'archive';

    protected $fillable = [
        'logbook_entry_id', 'reviewer_id', 'cycle', 'decision', 'feedback_snapshot',
    ];

    protected function casts(): array
    {
        return ['cycle' => 'integer'];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(LogbookEntry::class, 'logbook_entry_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
