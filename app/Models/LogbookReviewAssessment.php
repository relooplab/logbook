<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Penilaian internal per reviewer per poin; bukan keputusan akhir entri. */
class LogbookReviewAssessment extends Model
{
    public const DECISION_TERIMA = 'terima';

    public const DECISION_PERLU_PERBAIKAN = 'perlu_perbaikan';

    public const DECISION_TINJAU_NANTI = 'tinjau_nanti';

    public const DECISION_CATATAN = 'catatan';

    public const DECISIONS = [
        self::DECISION_TERIMA,
        self::DECISION_PERLU_PERBAIKAN,
        self::DECISION_TINJAU_NANTI,
        self::DECISION_CATATAN,
    ];

    protected $fillable = [
        'logbook_entry_id', 'point_id', 'review_request_id', 'reviewer_id',
        'cycle', 'decision', 'note', 'source_comment_id',
    ];

    protected function casts(): array
    {
        return ['cycle' => 'integer'];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(LogbookEntry::class, 'logbook_entry_id');
    }

    public function point(): BelongsTo
    {
        return $this->belongsTo(LogbookReviewPoint::class, 'point_id');
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(LogbookReviewRequest::class, 'review_request_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function sourceComment(): BelongsTo
    {
        return $this->belongsTo(PdfComment::class, 'source_comment_id');
    }
}
