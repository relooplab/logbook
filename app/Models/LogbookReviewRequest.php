<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Permintaan dosen yang diterbitkan untuk satu putaran. Snapshot teks,
 * pelaku, waktu, asal entri, versi/berkas, dan lokasi dibekukan saat terbit.
 */
class LogbookReviewRequest extends Model
{
    public const KIND_PERBAIKAN = 'perbaikan';

    public const KIND_INFORMATIF = 'informatif';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_INFORMATIONAL = 'informational';

    protected $fillable = [
        'point_id', 'mahasiswa_ta_id', 'logbook_entry_id', 'parent_entry_id',
        'jenis', 'author_id', 'author_name', 'source_comment_id',
        'source_entry_id', 'source_author_name', 'source_file_version',
        'source_file_path', 'round', 'cycle', 'kind', 'status',
        'text_snapshot', 'instruction', 'page_number', 'location', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'location' => 'array',
            'published_at' => 'datetime',
            'round' => 'integer',
            'cycle' => 'integer',
            'source_file_version' => 'integer',
            'page_number' => 'integer',
        ];
    }

    public function point(): BelongsTo
    {
        return $this->belongsTo(LogbookReviewPoint::class, 'point_id');
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(LogbookEntry::class, 'logbook_entry_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function sourceComment(): BelongsTo
    {
        return $this->belongsTo(PdfComment::class, 'source_comment_id');
    }

    public function isPerbaikan(): bool
    {
        return $this->kind === self::KIND_PERBAIKAN;
    }

    public function isActiveObligation(): bool
    {
        return $this->isPerbaikan() && $this->status === self::STATUS_ACTIVE;
    }
}
