<?php

namespace App\Services\GoogleDrive;

/**
 * Anggaran waktu sinkronisasi Google Drive habis. Pemanggil menghentikan run
 * dan menjadwalkan lanjutan (bukan kegagalan item).
 */
class GoogleDriveBudgetExceededException extends GoogleDriveException
{
}
