<?php

namespace App\Jobs;

use App\Models\GoogleDriveConnection;
use App\Notifications\GoogleDriveDisconnectedNotification;
use App\Services\GoogleDrive\GoogleDriveFeature;
use App\Services\GoogleDrive\GoogleDriveRevokedException;
use App\Services\GoogleDrive\GoogleDriveSyncer;
use Illuminate\Bus\Queueable;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Sinkronisasi backup satu user ke Google Drive.
 *
 * - Unik per user (ShouldBeUnique, uniqueFor 600) agar tidak dobel.
 * - Anggaran waktu syncer 60 dtk; bila tersisa (`remaining`) job menjadwalkan
 *   dirinya lagi (full=false) dengan delay 5 dtk.
 * - GoogleDriveRevokedException -> koneksi `revoked` + notifikasi in-app sekali
 *   (bukan bila status sudah revoked); job selesai tanpa retry.
 */
class SyncGoogleDrive implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public const CONTINUATION_DELAY_SECONDS = 5;

    public int $tries = 3;

    public int $timeout = 85;

    public int $uniqueFor = 600;

    public function __construct(
        public int $userId,
        public bool $full = false,
    ) {
    }

    public function uniqueId(): string
    {
        return (string) $this->userId;
    }

    /**
     * Jeda antar percobaan (detik) untuk kegagalan tak terduga.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 60];
    }

    public function handle(GoogleDriveSyncer $syncer): void
    {
        if (! GoogleDriveFeature::enabled()) {
            return;
        }

        $connection = GoogleDriveConnection::where('user_id', $this->userId)->first();

        if ($connection === null || $connection->status !== GoogleDriveConnection::STATUS_ACTIVE) {
            return;
        }

        try {
            $result = $syncer->sync($connection, $this->full);
        } catch (GoogleDriveRevokedException $e) {
            $this->markRevoked($connection, $e);

            return;
        }

        if (! empty($result['remaining'])) {
            $this->dispatchContinuation();
        }
    }

    /**
     * Dispatch job sinkronisasi untuk user-user yang punya koneksi active.
     * Dijalankan setelah commit transaksi (afterCommit), dengan delay.
     *
     * @param  iterable<int, int|string|null>  $userIds
     */
    public static function dispatchForUsers(iterable $userIds, int $delaySeconds = 30): int
    {
        $ids = [];

        foreach ($userIds as $id) {
            if (is_numeric($id) && (int) $id > 0) {
                $ids[(int) $id] = true;
            }
        }

        if ($ids === []) {
            return 0;
        }

        $activeUserIds = GoogleDriveConnection::whereIn('user_id', array_keys($ids))
            ->where('status', GoogleDriveConnection::STATUS_ACTIVE)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        foreach ($activeUserIds as $userId) {
            static::dispatch($userId, false)
                ->delay(now()->addSeconds(max(0, $delaySeconds)))
                ->afterCommit();
        }

        return $activeUserIds->count();
    }

    private function markRevoked(GoogleDriveConnection $connection, GoogleDriveRevokedException $e): void
    {
        $alreadyRevoked = $connection->status === GoogleDriveConnection::STATUS_REVOKED;

        $connection->status = GoogleDriveConnection::STATUS_REVOKED;
        $connection->last_error = $e->getMessage();
        $connection->save();

        if ($alreadyRevoked) {
            return;
        }

        Log::info('Google Drive: koneksi dicabut, notifikasi dikirim', [
            'user_id' => $connection->user_id,
        ]);

        $connection->user?->notify(new GoogleDriveDisconnectedNotification());
    }

    /**
     * Lanjutkan sisa sinkronisasi di job baru. Lock unik job yang sedang
     * berjalan dilepas lebih dulu agar job lanjutan tidak dianggap duplikat.
     */
    private function dispatchContinuation(): void
    {
        try {
            (new UniqueLock(app('cache')->store()))->release($this);
        } catch (\Throwable) {
            // Best-effort; kegagalan di sini tidak boleh menggagalkan job.
        }

        static::dispatch($this->userId, false)
            ->delay(now()->addSeconds(self::CONTINUATION_DELAY_SECONDS));
    }
}
