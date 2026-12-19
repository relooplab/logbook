<?php

namespace App\Console\Commands;

use App\Jobs\SyncGoogleDrive;
use App\Models\GoogleDriveConnection;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Antrekan sinkronisasi backup workspace & finalisasi ke Google Drive untuk
 * semua koneksi active (atau satu user via --user). Dipakai jadwal harian 02:30.
 */
class GoogleDriveSyncCommand extends Command
{
    protected $signature = 'google-drive:sync
                            {--user= : ID user tertentu (default: semua koneksi aktif)}
                            {--full : Cek ulang semua item tercatat di Drive (exists) lalu sinkronkan}';

    protected $description = 'Antrekan sinkronisasi backup workspace & finalisasi ke Google Drive.';

    public function handle(): int
    {
        $userId = $this->option('user');

        if ($userId !== null && $userId !== '' && ! ctype_digit((string) $userId)) {
            $this->error('Opsi --user harus berupa ID user (angka).');

            return self::FAILURE;
        }

        $query = GoogleDriveConnection::where('status', GoogleDriveConnection::STATUS_ACTIVE);

        if ($userId !== null && $userId !== '') {
            $query->where('user_id', (int) $userId);
        }

        $userIds = $query->orderBy('user_id')->pluck('user_id');
        $full = (bool) $this->option('full');

        foreach ($userIds as $id) {
            DB::afterCommit(function () use ($id, $full) {
                SyncGoogleDrive::dispatch((int) $id, $full);
            });
        }

        if ($userIds->isEmpty() && $userId !== null && $userId !== '') {
            $this->warn('Tidak ada koneksi Google Drive aktif untuk user '.$userId.'.');

            return self::SUCCESS;
        }

        $this->info('Sinkronisasi Google Drive diantrekan untuk '.$userIds->count().' koneksi.');

        return self::SUCCESS;
    }
}
