<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Penghitung versi draf keputusan per entri + reviewer + siklus. Tetap ada
 * setelah draf dihapus agar retry/delete dari tab lama tidak lolos CAS.
 */
class ReviewDraftVersion extends Model
{
    protected $fillable = [
        'logbook_entry_id',
        'user_id',
        'cycle',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'cycle' => 'integer',
            'version' => 'integer',
        ];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(LogbookEntry::class, 'logbook_entry_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
