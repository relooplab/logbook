<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Koneksi Google Drive milik seorang user.
 * `refresh_token` dan `access_token` dienkripsi via cast `encrypted` dan
 * tidak pernah ikut serialisasi ($hidden).
 */
class GoogleDriveConnection extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_REVOKED = 'revoked';

    public const STATUS_ERROR = 'error';

    protected $fillable = [
        'user_id',
        'google_email',
        'refresh_token',
        'access_token',
        'access_token_expires_at',
        'root_folder_id',
        'status',
        'last_synced_at',
        'last_error',
    ];

    protected $hidden = [
        'refresh_token',
        'access_token',
    ];

    protected function casts(): array
    {
        return [
            'refresh_token' => 'encrypted',
            'access_token' => 'encrypted',
            'access_token_expires_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(GoogleDriveItem::class, 'connection_id');
    }

    /**
     * Apakah access token masih berlaku (dengan margin 60 detik yang sudah
     * dikurangkan saat refresh).
     */
    public function accessTokenValid(): bool
    {
        return is_string($this->access_token)
            && $this->access_token !== ''
            && $this->access_token_expires_at !== null
            && $this->access_token_expires_at->isFuture();
    }
}
