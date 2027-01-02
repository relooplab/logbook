<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Services\Logbook\PdfCommentPublicationService;

class PdfComment extends Model
{
    use HasFactory;

    /** File types a comment can belong to. */
    public const FILE_TYPE_DRAFT = 'draft';
    public const FILE_TYPE_CATATAN = 'catatan';

    public const FILE_TYPES = [self::FILE_TYPE_DRAFT, self::FILE_TYPE_CATATAN];
    public const STATUS_OPEN = 'open';
    public const STATUS_ADDRESSED = 'addressed';
    public const STATUS_RESOLVED = 'resolved';

    protected $fillable = [
        'logbook_entry_id',
        'user_id',
        'file_type',
        'page_number',
        'pos_x',
        'pos_y',
        'x2',
        'y2',
        'comment',
        'reply',
        'is_resolved',
        'resolution_status',
        'payload',
        'file_version',
        'operation_id',
        'operation_hash',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'pos_x' => 'float',
            'pos_y' => 'float',
            'x2' => 'float',
            'y2' => 'float',
            'is_resolved' => 'boolean',
            'payload' => 'array',
            'file_version' => 'integer',
            'published_at' => 'datetime',
        ];
    }


    protected static function booted(): void
    {
        static::creating(function (PdfComment $comment) {
            // Nilai eksplisit dari pemanggil/tes (termasuk null) selalu dihormati.
            if (array_key_exists('published_at', $comment->getAttributes())) {
                return;
            }
            $comment->published_at = app(PdfCommentPublicationService::class)->publishedAtForNewComment(
                $comment->user_id ? (int) $comment->user_id : null,
                $comment->logbook_entry_id ? (int) $comment->logbook_entry_id : null
            );
        });
    }

    public function scopeVisibleTo($query, User $viewer)
    {
        if ($viewer->isAdmin()) {
            return $query;
        }
        if (! $viewer->isDosen()) {
            return $query->whereNotNull('published_at');
        }

        // Draf hanya untuk penulisnya dan dosen peserta entri.
        return $query->where(fn ($q) => $q->whereNotNull($this->qualifyColumn('published_at'))
            ->orWhere($this->qualifyColumn('user_id'), $viewer->id)
            ->orWhereHas('entry', fn ($entry) => $entry->assignedTo((int) $viewer->id)));
    }

    /**
     * Dosen reviewer boleh memperbaiki catatannya sendiri selama entri masih
     * menunggu review dan catatan itu belum terbit ke mahasiswa.
     */
    public function editableByReviewer(User $viewer, bool $canReviewEntry): bool
    {
        return $canReviewEntry
            && (int) $this->user_id === (int) $viewer->id
            && $this->published_at === null;
    }

    public function isVisibleTo(User $viewer): bool
    {
        return app(PdfCommentPublicationService::class)->canSeeComment($this, $viewer);
    }

    public function isOpen(): bool
    {
        return ($this->resolution_status ?: ($this->is_resolved ? self::STATUS_RESOLVED : self::STATUS_OPEN)) === self::STATUS_OPEN;
    }

    public function isResolved(): bool
    {
        return ($this->resolution_status ?: ($this->is_resolved ? self::STATUS_RESOLVED : self::STATUS_OPEN)) === self::STATUS_RESOLVED;
    }

    public function setResolutionStatus(string $status): void
    {
        $this->resolution_status = $status;
        $this->is_resolved = $status === self::STATUS_RESOLVED;

        $payload = $this->payload;
        if (is_array($payload) && isset($payload['body'][0]) && is_array($payload['body'][0])) {
            $payload['body'][0]['resolved'] = $this->is_resolved;
            $payload['body'][0]['resolution_status'] = $status;
            $this->payload = $payload;
        }
    }

    /**
     * Ubah teks anotasi tanpa menyentuh geometri, target, atau sumber
     * masukan dosen. `comment` dan payload W3C body[0].value selalu satu isi.
     */
    public function syncText(string $text): void
    {
        $this->comment = $text;
        $payload = $this->payload;
        if (is_array($payload)) {
            if (isset($payload['body'][0]) && is_array($payload['body'][0])) {
                $payload['body'][0]['value'] = $text;
                $this->payload = $payload;
            } elseif (array_key_exists('comment', $payload) || array_key_exists('text', $payload)) {
                // Payload flat legacy: jaga bentuk lama tetap satu isi.
                if (array_key_exists('comment', $payload)) {
                    $payload['comment'] = $text;
                }
                if (array_key_exists('text', $payload)) {
                    $payload['text'] = $text;
                }
                $this->payload = $payload;
            }
        }
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(LogbookEntry::class, 'logbook_entry_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function replies(): HasMany
    {
        return $this->hasMany(PdfCommentReply::class)->orderBy('id');
    }

    public function repliesForViewer(?User $viewer = null): array
    {
        $viewer ??= auth()->user();
        if ($viewer && ! $this->isVisibleTo($viewer)) {
            return [];
        }
        $visible = $this->replies->filter(fn (PdfCommentReply $reply) => $viewer
            ? $reply->isVisibleTo($viewer)
            : $reply->getAttribute('published_at') !== null);

        $replies = $visible->map(fn (PdfCommentReply $reply) => [
            'id' => $reply->id,
            'user_id' => $reply->user_id,
            'user' => $reply->user?->name,
            'body' => $reply->body,
            'created_at' => $reply->created_at,
        ])->values()->all();

        // Data lama yang ditulis setelah migrasi (atau belum dibackfill) tetap terbaca.
        $owner = $this->entry?->mahasiswaTa?->user_id;
        if ($this->reply && ! collect($replies)->contains(fn ($item) => $item['user_id'] === $owner && $item['body'] === $this->reply)) {
            array_unshift($replies, [
                'id' => null,
                'user_id' => $owner,
                'user' => $this->entry?->mahasiswaTa?->mahasiswa?->name,
                'body' => $this->reply,
                'created_at' => $this->updated_at,
            ]);
        }

        return $replies;
    }

    /**
     * True when this comment represents a highlighted area (has geometry).
     */
    public function isArea(): bool
    {
        return $this->pos_x !== null
            && $this->pos_y !== null
            && $this->x2 !== null
            && $this->y2 !== null;
    }

    public function scopeFileType($query, $fileType)
    {
        return $query->where('file_type', $fileType);
    }

    /**
     * Ambil geometri (page + normalized x1,y1,x2,y2) dari payload
     * W3C Web Annotation (selector FragmentSelector media-frags).
     * Kembalikan null bila tidak tersedia.
     */
    public function geometryFromPayload(): ?array
    {
        $payload = $this->payload;
        if (!is_array($payload)) {
            return null;
        }

        $target = $payload['target'] ?? null;
        if (!is_array($target)) {
            return null;
        }

        $selector = $target['selector'] ?? null;
        if (!is_array($selector)) {
            return null;
        }

        $value = $selector['value'] ?? '';
        if (!is_string($value)) {
            return null;
        }

        $page = null;
        $coords = null;
        foreach (explode('&', $value) as $part) {
            if (str_starts_with($part, 'page=')) {
                $page = (int) substr($part, 5);
            } elseif (str_starts_with($part, 'xywh=normalized:')) {
                $coords = array_map('floatval', explode(',', substr($part, 17)));
            }
        }

        if ($page === null || !is_array($coords) || count($coords) < 4) {
            return null;
        }

        return [
            'page' => $page,
            'x1' => $coords[0],
            'y1' => $coords[1],
            'x2' => $coords[2],
            'y2' => $coords[3],
        ];
    }

    /**
     * Sinkronkan kolom geometri dari payload Web Annotation.
     */
    public function syncFromPayload(): void
    {
        $geo = $this->geometryFromPayload();
        if ($geo) {
            $this->page_number = $geo['page'];
            $this->pos_x = $geo['x1'];
            $this->pos_y = $geo['y1'];
            $this->x2 = $geo['x2'];
            $this->y2 = $geo['y2'];
        }

        $body = $this->payload['body'] ?? null;
        if (is_array($body) && isset($body[0]['value'])) {
            $this->comment = $body[0]['value'];
            $status = $body[0]['resolution_status'] ?? (!empty($body[0]['resolved']) ? self::STATUS_RESOLVED : self::STATUS_OPEN);
            $this->setResolutionStatus($status);
        }
    }

    /**
     * Bangun payload W3C Web Annotation dari kolom-kolom sederhana
     * (fallback bila payload kosong, mis. data lama).
     */
    public function buildPayloadFromColumns(): array
    {
        return [
            '@context' => 'http://www.w3.org/ns/anno.jsonld',
            'type' => 'Annotation',
            'motivation' => 'commenting',
            'body' => [
                [
                    'type' => 'TextualBody',
                    'value' => $this->comment,
                    'purpose' => 'commenting',
                    'resolved' => $this->isResolved(),
                    'resolution_status' => $this->resolution_status ?: ($this->is_resolved ? self::STATUS_RESOLVED : self::STATUS_OPEN),
                ],
            ],
            'target' => [
                'type' => 'SpecificResource',
                'source' => 'urn:logbook-ta:entry:'.$this->logbook_entry_id.':'.$this->file_type,
                'selector' => [
                    'type' => 'FragmentSelector',
                    'conformsTo' => 'http://www.w3.org/TR/media-frags/',
                    'value' => sprintf('page=%d&xywh=normalized:%f,%f,%f,%f', $this->page_number, $this->pos_x, $this->pos_y, $this->x2, $this->y2),
                ],
            ],
        ];
    }
}
