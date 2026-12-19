<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Peta item aplikasi (source_key) ke item Google Drive (drive_id).
 */
class GoogleDriveItem extends Model
{
    public const KIND_FOLDER = 'folder';

    public const KIND_FILE = 'file';

    protected $fillable = [
        'connection_id',
        'source_key',
        'kind',
        'drive_id',
        'version',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'synced_at' => 'datetime',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(GoogleDriveConnection::class, 'connection_id');
    }
}
