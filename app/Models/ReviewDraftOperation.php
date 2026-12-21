<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Operasi penambahan sumber ke draf umpan balik (idempoten per pengguna). */
class ReviewDraftOperation extends Model
{
    protected $fillable = [
        'logbook_entry_id',
        'user_id',
        'cycle',
        'operation_id',
        'fingerprint',
        'appended',
    ];

    protected function casts(): array
    {
        return [
            'cycle' => 'integer',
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
