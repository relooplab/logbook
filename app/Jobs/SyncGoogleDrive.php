<?php

namespace App\Jobs;

use App\Models\GoogleDriveConnection;
use App\Notifications\GoogleDriveDisconnectedNotification;
use App\Services\GoogleDrive\GoogleDriveFeature;
use App\Services\GoogleDrive\GoogleDriveRevokedException;
use App\Services\GoogleDrive\GoogleDriveSyncer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Sinkronisasi backup satu user ke Google Drive.
 *
 * - Unik per user (ShouldBeUniqueUntilProcessing, uniqueFor 600): lock unik
 *   dilepas saat job mulai diproses sehingga perubahan selama job berjalan
 *   tetap terantre. Tanpa dua job aktif per user lewat middleware
 *   WithoutOverlapping("gdrive-sync:{user}").
 * - Anggaran waktu syncer 55 dtk; bila tersisa (`remaining`) job menjadwalkan
 *   dirinya lagi (meneruskan flag full) dengan delay 5 dtk selama ada progres.
 * - Rate limit/5xx (`transient`) -> lanjutan dengan delay Retry-After atau
 *   backoff eksponensial 30, 60, 120, ... maks 900 dtk.
 * - Batas umur job `retryUntil()` 30 menit; `$maxExceptions = 3` hanya menghitung
 *   exception nyata (release karena overlap tidak membuat job gagal).
 * - GoogleDriveRevokedException -> koneksi `revoked` + notifikasi in-app sekali
 *   (bukan bila status sudah revoked); job selesai tanpa retry.
 */
class SyncGoogleDrive implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public const CONTINUATION_DELAY_SECONDS = 5;

    public const MAX_RATE_LIMIT_DELAY_SECONDS = 900;

    public int $tries = 0;

    public int $maxExceptions = 3;

    public int $timeout = 85;

    public int $uniqueFor = 600;

    public function __construct(
        public int $userId,
        public bool $full = false,
        public int $rateLimitAttempt = 0,
    ) {
    }

    public function uniqueId(): string
    {
        return (string) $this->userId;
    }

    /**
     * Batas waktu total job di antrean (termasuk release karena overlap).
     * Release karena WithoutOverlapping tidak dihitung sebagai attempt gagal;
     * hanya exception nyata yang dibatasi $maxExceptions = 3.
     */
    public function retryUntil(): \DateTimeInterface
    {
        return now()->addMinutes(30);
    }

    /**
     * Satu job aktif per user: job yang muncul saat job lain berjalan
     * dilepas kembali ke antrean (30 dtk) selama lock overlap belum kedaluwarsa.
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('gdrive-sync:'.$this->userId))
                ->releaseAfter(30)
                ->expireAfter(180),
        ];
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

        if (! empty($result['transient'])) {
            $retryAfter = $result['retry_after'] ?? null;
            $delay = is_numeric($retryAfter)
                ? max(0, (int) $retryAfter)
                : $this->rateLimitDelay($this->rateLimitAttempt);

            $this->dispatchContinuation($delay, $this->rateLimitAttempt + 1);

            return;
        }

        if (! empty($result['remaining'])) {
            if (! $this->madeProgress($result)) {
                // Jangan lanjutan tanpa progres (mencegah loop tiap 5 dtk saat
                // API lambat). Catat error; jadwal harian mencoba lagi.
                $connection->refresh();

                if (blank($connection->last_error)) {
                    $connection->last_error = Str::limit(
                        'Sinkronisasi Google Drive dihentikan karena tidak ada progres dalam batas waktu.',
                        250
                    );
                    $connection->save();
                }

                return;
            }

            $this->dispatchContinuation(self::CONTINUATION_DELAY_SECONDS, 0);
        }
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function madeProgress(array $result): bool
    {
        foreach (['created', 'renamed', 'moved', 'uploaded', 'updated', 'skipped'] as $key) {
            if ((int) ($result[$key] ?? 0) > 0) {
                return true;
            }
        }

        return false;
    }

    private function rateLimitDelay(int $attempt): int
    {
        $power = min(max(0, $attempt), 10);

        return (int) min(self::MAX_RATE_LIMIT_DELAY_SECONDS, 30 * (2 ** $power));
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
            DB::afterCommit(function () use ($userId, $delaySeconds) {
                static::dispatch($userId, false)
                    ->delay(now()->addSeconds(max(0, $delaySeconds)))
                    ->afterCommit();
            });
        }

        return $activeUserIds->count();
    }

    private function markRevoked(GoogleDriveConnection $connection, GoogleDriveRevokedException $e): void
    {
        $alreadyRevoked = $connection->status === GoogleDriveConnection::STATUS_REVOKED;

        $connection->status = GoogleDriveConnection::STATUS_REVOKED;
        $connection->last_error = Str::limit($e->getMessage(), 250);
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
     * Lanjutkan sinkronisasi di job baru, meneruskan flag full dan mencoba
     * lagi dari posisi awal (cursor verifikasi full disimpan di koneksi).
     */
    private function dispatchContinuation(int $delaySeconds, int $attempt): void
    {
        static::dispatch($this->userId, $this->full, $attempt)
            ->delay(now()->addSeconds(max(0, $delaySeconds)));
    }
}
