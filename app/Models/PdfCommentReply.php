<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Services\Logbook\PdfCommentPublicationService;

class PdfCommentReply extends Model
{
    protected $fillable = ['pdf_comment_id', 'user_id', 'body', 'published_at'];


    protected $casts = [
        'published_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (PdfCommentReply $reply) {
            if (array_key_exists('published_at', $reply->getAttributes())) {
                return;
            }
            $commentId = $reply->pdf_comment_id
                ? (int) $reply->pdf_comment_id
                : ($reply->relationLoaded('comment') ? $reply->comment?->id : null);
            $reply->published_at = app(PdfCommentPublicationService::class)->publishedAtForNewReply(
                $reply->user_id ? (int) $reply->user_id : null,
                $commentId ? (int) $commentId : null
            );
        });
    }

    public function scopeVisibleTo($query, $viewer)
    {
        if ($viewer->isDosen() || $viewer->isAdmin()) {
            return $query;
        }

        return $query->whereNotNull('published_at');
    }

    public function isVisibleTo($viewer): bool
    {
        if ($viewer->isDosen() || $viewer->isAdmin()) {
            return true;
        }

        return $this->published_at !== null;
    }

    public function comment(): BelongsTo
    {
        return $this->belongsTo(PdfComment::class, 'pdf_comment_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}