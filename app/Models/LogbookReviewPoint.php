<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Poin review stabil lintas versi (identitas tidak berubah antar putaran). */
class LogbookReviewPoint extends Model
{
    protected $fillable = [
        'mahasiswa_ta_id', 'origin_entry_id', 'source_comment_id', 'created_by',
    ];

    public function program(): BelongsTo
    {
        return $this->belongsTo(MahasiswaTa::class, 'mahasiswa_ta_id');
    }

    public function originEntry(): BelongsTo
    {
        return $this->belongsTo(LogbookEntry::class, 'origin_entry_id');
    }

    public function sourceComment(): BelongsTo
    {
        return $this->belongsTo(PdfComment::class, 'source_comment_id');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(LogbookReviewRequest::class, 'point_id');
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(LogbookReviewAssessment::class, 'point_id');
    }
}
