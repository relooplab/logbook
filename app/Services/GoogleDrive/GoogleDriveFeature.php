<?php

namespace App\Services\GoogleDrive;

use App\Models\User;

/**
 * Gerbang fitur "Backup ke Google Drive".
 * Fitur tersembunyi total (route 404) bila kredensial OAuth belum diisi.
 */
class GoogleDriveFeature
{
    /**
     * Fitur aktif hanya bila client_id dan client_secret tersedia.
     */
    public static function enabled(): bool
    {
        return filled(config('services.google_drive.client_id'))
            && filled(config('services.google_drive.client_secret'));
    }

    /**
     * Hanya mahasiswa dan dosen yang boleh memakai fitur ini.
     */
    public static function allowsUser(?User $user): bool
    {
        return $user !== null && ($user->isMahasiswa() || $user->isDosen());
    }
}
