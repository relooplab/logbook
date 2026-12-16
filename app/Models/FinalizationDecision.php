<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinalizationDecision extends Model
{
    public const ACTION_APPROVED = 'approved';

    public const ACTION_REJECTED = 'rejected';

    public const ACTION_REVISION_REQUESTED = 'revision_requested';

    protected $fillable = ['finalization_id', 'item', 'user_id', 'action', 'alasan'];

    public function finalization(): BelongsTo
    {
        return $this->belongsTo(ThesisFinalization::class, 'finalization_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
