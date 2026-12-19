<?php

namespace App\Services\GoogleDrive;

/**
 * Refresh token ditolak Google (`invalid_grant`): akses user dicabut atau
 * refresh token kedaluwarsa. User perlu menghubungkan ulang Google Drive.
 */
class GoogleDriveRevokedException extends GoogleDriveException
{
}
