<?php

namespace Tests\Feature\GoogleDrive;

use App\Jobs\SyncGoogleDrive;
use App\Models\GoogleDriveConnection;
use App\Models\GoogleDriveItem;
use App\Notifications\GoogleDriveDisconnectedNotification;
use App\Services\GoogleDrive\GoogleDriveRevokedException;
use App\Services\GoogleDrive\GoogleDriveSyncer;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Job SyncGoogleDrive: gerbang fitur/koneksi, revoked + notifikasi sekali,
 * kelanjutan saat remaining, dan helper dispatchForUsers.
 */
class SyncGoogleDriveJobTest extends TestCase
{
    use DatabaseTransactions;
    use GoogleDriveFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGoogleDrive();
    }

    private function runJob(int $userId, bool $full = false): void
    {
        (new SyncGoogleDrive($userId, $full))->handle(app(GoogleDriveSyncer::class));
    }

    // ------------------------------------------------------------------ konfigurasi job

    public function test_job_declares_queue_uniqueness_and_timeout_settings(): void
    {
        $job = new SyncGoogleDrive(42);

        $this->assertInstanceOf(ShouldQueue::class, $job);
        $this->assertInstanceOf(ShouldBeUnique::class, $job);
        $this->assertInstanceOf(ShouldBeUniqueUntilProcessing::class, $job);
        $this->assertSame('42', $job->uniqueId());
        $this->assertSame(600, $job->uniqueFor);
        $this->assertSame(0, $job->tries);
        $this->assertSame(3, $job->maxExceptions);
        $retryUntil = $job->retryUntil();
        $this->assertInstanceOf(\DateTimeInterface::class, $retryUntil);
        $this->assertEqualsWithDelta(
            now()->addMinutes(30)->getTimestamp(),
            $retryUntil->getTimestamp(),
            2
        );
        $this->assertSame(85, $job->timeout);
        $this->assertFalse($job->full);
        $this->assertSame([30, 60], $job->backoff());
    }

    // ------------------------------------------------------------------ gerbang

    public function test_feature_disabled_makes_no_requests(): void
    {
        config(['services.google_drive.client_id' => null, 'services.google_drive.client_secret' => null]);
        Http::fake();

        $mhs = $this->makeUser('mahasiswa');
        $connection = $this->makeConnection($mhs);

        $this->runJob($mhs->id);

        Http::assertNothingSent();
        $connection->refresh();
        $this->assertNull($connection->last_synced_at);
        $this->assertSame(GoogleDriveConnection::STATUS_ACTIVE, $connection->status);
    }

    public function test_missing_connection_is_skipped_without_requests(): void
    {
        Http::fake();

        $mhs = $this->makeUser('mahasiswa');

        $this->runJob($mhs->id);

        Http::assertNothingSent();
        $this->assertSame(0, GoogleDriveItem::count());
    }

    public function test_connection_with_non_active_status_is_skipped(): void
    {
        Notification::fake();
        Http::fake();

        $mhs = $this->makeUser('mahasiswa');
        $connection = $this->makeConnection($mhs, ['status' => GoogleDriveConnection::STATUS_REVOKED]);

        $this->runJob($mhs->id);

        Http::assertNothingSent();
        Notification::assertNothingSent();
        $this->assertSame(GoogleDriveConnection::STATUS_REVOKED, $connection->fresh()->status);
    }

    // ------------------------------------------------------------------ revoked

    public function test_revoked_token_marks_connection_and_notifies_once(): void
    {
        Notification::fake();
        (new FakeGoogleDrive())->install();

        $mhs = $this->makeUser('mahasiswa');
        $this->makeWorkspaceFile($this->makeProgram($mhs));
        $connection = $this->makeConnection($mhs, ['access_token_expires_at' => now()->subMinute()]);

        $this->runJob($mhs->id);

        $connection->refresh();
        $this->assertSame(GoogleDriveConnection::STATUS_REVOKED, $connection->status);
        $this->assertNotNull($connection->last_error);
        $this->assertNull($connection->last_synced_at);

        Notification::assertSentTo($mhs, GoogleDriveDisconnectedNotification::class);
        Notification::assertSentToTimes($mhs, GoogleDriveDisconnectedNotification::class, 1);

        // Run berikutnya: status sudah revoked -> tidak menambah notifikasi.
        $this->runJob($mhs->id);
        Notification::assertSentToTimes($mhs, GoogleDriveDisconnectedNotification::class, 1);
    }

    public function test_revoked_flow_does_not_retry_via_exception(): void
    {
        Notification::fake();
        (new FakeGoogleDrive())->install();

        $mhs = $this->makeUser('mahasiswa');
        $this->makeProgram($mhs);
        $this->makeConnection($mhs, ['access_token_expires_at' => now()->subMinute()]);

        // Tidak melempar: job selesai tanpa retry.
        $this->runJob($mhs->id);

        $this->assertTrue(true);
    }

    public function test_revoked_notification_uses_database_channel_and_indonesian_text(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $notification = new GoogleDriveDisconnectedNotification();

        $this->assertSame(['database'], $notification->via($mhs));

        $payload = $notification->toArray($mhs);
        $this->assertSame(
            'Koneksi Google Drive terputus. Hubungkan ulang di Profil agar backup berlanjut.',
            $payload['message']
        );
        $this->assertSame(route('profile.index'), $payload['url']);
    }

    // ------------------------------------------------------------------ remaining -> lanjutan

    public function test_remaining_result_dispatches_continuation_job(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $this->makeConnection($mhs);

        $this->mock(GoogleDriveSyncer::class, function ($mock) {
            $mock->shouldReceive('sync')->once()->andReturn([
                'created' => 0,
                'renamed' => 0,
                'moved' => 0,
                'uploaded' => 0,
                'updated' => 0,
                'skipped' => 1,
                'remaining' => true,
            ]);
        });

        Bus::fake();
        $this->runJob($mhs->id);

        Bus::assertDispatched(SyncGoogleDrive::class, function (SyncGoogleDrive $job) use ($mhs) {
            return $job->userId === $mhs->id
                && $job->full === false
                && $job->delay !== null
                && abs($job->delay->getTimestamp() - now()->addSeconds(5)->getTimestamp()) <= 2;
        });
        Bus::assertDispatchedTimes(SyncGoogleDrive::class, 1);
    }

    public function test_finished_result_does_not_dispatch_continuation(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $this->makeConnection($mhs);

        $this->mock(GoogleDriveSyncer::class, function ($mock) {
            $mock->shouldReceive('sync')->once()->andReturn([
                'created' => 1,
                'renamed' => 0,
                'moved' => 0,
                'uploaded' => 1,
                'updated' => 0,
                'skipped' => 0,
                'remaining' => false,
            ]);
        });

        Bus::fake();
        $this->runJob($mhs->id);

        Bus::assertNotDispatched(SyncGoogleDrive::class);
    }

    public function test_full_flag_is_passed_to_syncer(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $connection = $this->makeConnection($mhs);

        $this->mock(GoogleDriveSyncer::class, function ($mock) use ($connection) {
            $mock->shouldReceive('sync')
                ->once()
                ->withArgs(fn ($conn, $full) => $conn->is($connection) && $full === true)
                ->andReturn([
                    'created' => 0,
                    'renamed' => 0,
                    'moved' => 0,
                    'uploaded' => 0,
                    'updated' => 0,
                    'skipped' => 0,
                    'remaining' => false,
                ]);
        });

        $this->runJob($mhs->id, true);

        $this->assertTrue(true);
    }

    // ------------------------------------------------------------------ integrasi ringan

    public function test_job_runs_syncer_and_saves_root_folder_and_timestamp(): void
    {
        $fake = (new FakeGoogleDrive())->install();

        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);
        $this->makeWorkspaceFile($program, ['bab' => 'Bab 1', 'original_name' => 'laporan.pdf']);
        $connection = $this->makeConnection($mhs);

        $this->runJob($mhs->id);

        $connection->refresh();
        $this->assertNotNull($connection->last_synced_at);
        $this->assertNotNull($connection->root_folder_id);
        $this->assertNull($connection->last_error);
        $this->assertSame(5, GoogleDriveItem::where('connection_id', $connection->id)->count());
        $this->assertSame(1, $fake->countOf('upload'));
    }

    // ------------------------------------------------------------------ dispatchForUsers

    public function test_dispatch_for_users_only_targets_active_connections(): void
    {
        Bus::fake();

        $active = $this->makeUser('mahasiswa');
        $this->makeConnection($active);

        $revoked = $this->makeUser('mahasiswa');
        $this->makeConnection($revoked, ['status' => GoogleDriveConnection::STATUS_REVOKED]);

        $withoutConnection = $this->makeUser('mahasiswa');

        $count = SyncGoogleDrive::dispatchForUsers([$active->id, $revoked->id, $withoutConnection->id, null, 'x']);

        $this->assertSame(1, $count);
        Bus::assertDispatchedTimes(SyncGoogleDrive::class, 1);
        Bus::assertDispatched(SyncGoogleDrive::class, function (SyncGoogleDrive $job) use ($active) {
            return $job->userId === $active->id
                && $job->full === false
                && $job->afterCommit === true
                && $job->delay !== null
                && abs($job->delay->getTimestamp() - now()->addSeconds(30)->getTimestamp()) <= 2;
        });
    }

    public function test_dispatch_for_users_deduplicates_ids_and_honours_delay(): void
    {
        Bus::fake();

        $user = $this->makeUser('dosen');
        $this->makeConnection($user);

        $count = SyncGoogleDrive::dispatchForUsers([$user->id, (string) $user->id, $user->id], 45);

        $this->assertSame(1, $count);
        Bus::assertDispatchedTimes(SyncGoogleDrive::class, 1);
        Bus::assertDispatched(SyncGoogleDrive::class, function (SyncGoogleDrive $job) use ($user) {
            return $job->userId === $user->id
                && abs($job->delay->getTimestamp() - now()->addSeconds(45)->getTimestamp()) <= 2;
        });
    }

    public function test_dispatch_for_users_with_empty_list_dispatches_nothing(): void
    {
        Bus::fake();

        $this->assertSame(0, SyncGoogleDrive::dispatchForUsers([]));
        $this->assertSame(0, SyncGoogleDrive::dispatchForUsers([null, 0, '']));
        Bus::assertNotDispatched(SyncGoogleDrive::class);
    }

    // ------------------------------------------------------------------ perbaikan review G5

    public function test_dispatch_while_job_waiting_is_rejected_but_accepted_after_processing_starts(): void
    {
        Bus::fake();

        $mhs = $this->makeUser('mahasiswa');
        $this->makeConnection($mhs);

        $job = new SyncGoogleDrive($mhs->id);
        $lock = new UniqueLock(app('cache')->store());
        $this->assertTrue($lock->acquire($job));

        // Masih menunggu di antrean -> dispatch baru ditolak lock unik.
        SyncGoogleDrive::dispatch($mhs->id);
        Bus::assertNotDispatched(SyncGoogleDrive::class);

        // UniqueUntilProcessing melepas lock saat job mulai diproses ->
        // perubahan selama job berjalan tetap terantre (menunggu middleware).
        $lock->release($job);
        SyncGoogleDrive::dispatch($mhs->id);
        Bus::assertDispatchedTimes(SyncGoogleDrive::class, 1);
    }

    public function test_job_middleware_uses_without_overlapping_per_user(): void
    {
        $job = new SyncGoogleDrive(42);
        $middleware = $job->middleware();

        $this->assertCount(1, $middleware);
        $this->assertInstanceOf(WithoutOverlapping::class, $middleware[0]);
        $this->assertSame('gdrive-sync:42', $middleware[0]->key);
        $this->assertSame(30, $middleware[0]->releaseAfter);
        $this->assertSame(180, $middleware[0]->expiresAfter);
    }

    public function test_remaining_continuation_preserves_full_flag_when_there_is_progress(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $this->makeConnection($mhs);

        $this->mock(GoogleDriveSyncer::class, function ($mock) {
            $mock->shouldReceive('sync')->once()->andReturn([
                'created' => 1,
                'renamed' => 0,
                'moved' => 0,
                'uploaded' => 0,
                'updated' => 0,
                'skipped' => 0,
                'remaining' => true,
                'transient' => false,
                'retry_after' => null,
            ]);
        });

        Bus::fake();
        $this->runJob($mhs->id, true);

        Bus::assertDispatched(SyncGoogleDrive::class, function (SyncGoogleDrive $job) use ($mhs) {
            return $job->userId === $mhs->id
                && $job->full === true
                && $job->delay !== null
                && abs($job->delay->getTimestamp() - now()->addSeconds(5)->getTimestamp()) <= 2;
        });
        Bus::assertDispatchedTimes(SyncGoogleDrive::class, 1);
    }

    public function test_zero_progress_remaining_does_not_dispatch_continuation_and_records_error(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $connection = $this->makeConnection($mhs);

        $this->mock(GoogleDriveSyncer::class, function ($mock) {
            $mock->shouldReceive('sync')->once()->andReturn([
                'created' => 0,
                'renamed' => 0,
                'moved' => 0,
                'uploaded' => 0,
                'updated' => 0,
                'skipped' => 0,
                'remaining' => true,
                'transient' => false,
                'retry_after' => null,
            ]);
        });

        Bus::fake();
        $this->runJob($mhs->id);

        Bus::assertNotDispatched(SyncGoogleDrive::class);

        $connection->refresh();
        $this->assertNotNull($connection->last_error);
        $this->assertLessThanOrEqual(255, strlen($connection->last_error));
    }

    public function test_transient_result_dispatches_continuation_with_retry_after_delay(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $this->makeConnection($mhs);

        $this->mock(GoogleDriveSyncer::class, function ($mock) {
            $mock->shouldReceive('sync')->once()->andReturn([
                'created' => 0,
                'renamed' => 0,
                'moved' => 0,
                'uploaded' => 0,
                'updated' => 0,
                'skipped' => 0,
                'remaining' => true,
                'transient' => true,
                'retry_after' => 120,
            ]);
        });

        Bus::fake();
        $this->runJob($mhs->id, true);

        Bus::assertDispatched(SyncGoogleDrive::class, function (SyncGoogleDrive $job) use ($mhs) {
            return $job->userId === $mhs->id
                && $job->full === true
                && $job->rateLimitAttempt === 1
                && $job->delay !== null
                && abs($job->delay->getTimestamp() - now()->addSeconds(120)->getTimestamp()) <= 2;
        });
        Bus::assertDispatchedTimes(SyncGoogleDrive::class, 1);
    }

    public function test_transient_without_retry_after_uses_exponential_backoff(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $this->makeConnection($mhs);

        $this->mock(GoogleDriveSyncer::class, function ($mock) {
            $mock->shouldReceive('sync')->once()->andReturn([
                'created' => 0,
                'renamed' => 0,
                'moved' => 0,
                'uploaded' => 0,
                'updated' => 0,
                'skipped' => 0,
                'remaining' => true,
                'transient' => true,
                'retry_after' => null,
            ]);
        });

        Bus::fake();
        $this->runJob($mhs->id);

        Bus::assertDispatched(SyncGoogleDrive::class, function (SyncGoogleDrive $job) use ($mhs) {
            return $job->userId === $mhs->id
                && $job->rateLimitAttempt === 1
                && abs($job->delay->getTimestamp() - now()->addSeconds(30)->getTimestamp()) <= 2;
        });
    }

    public function test_429_with_retry_after_stops_run_and_schedules_continuation_120_seconds(): void
    {
        $fake = new FakeGoogleDrive();
        $fake->uploadFailures = ['kena.pdf' => [
            'status' => 429,
            'headers' => ['Retry-After' => '120'],
            'body' => ['error' => [
                'code' => 429,
                'status' => 'RESOURCE_EXHAUSTED',
                'errors' => [['reason' => 'rateLimitExceeded']],
            ]],
        ]];
        $fake->install();

        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);
        $this->makeWorkspaceFile($program, ['bab' => 'Bab 1', 'original_name' => 'kena.pdf']);
        $this->makeWorkspaceFile($program, ['bab' => 'Bab 1', 'original_name' => 'belum-diproses.pdf']);
        $connection = $this->makeConnection($mhs);

        Bus::fake();
        $this->runJob($mhs->id);

        Bus::assertDispatched(SyncGoogleDrive::class, function (SyncGoogleDrive $job) use ($mhs) {
            return $job->userId === $mhs->id
                && $job->full === false
                && $job->delay !== null
                && abs($job->delay->getTimestamp() - now()->addSeconds(120)->getTimestamp()) <= 2;
        });
        Bus::assertDispatchedTimes(SyncGoogleDrive::class, 1);

        $this->assertSame(1, $fake->countOf('uploadFailed'));
        $this->assertSame(0, $fake->countOf('upload'));
        $this->assertSame(0, $fake->countOf('uploadConnectionError'));
        $this->assertSame(0, collect($fake->requests)->where('name', 'belum-diproses.pdf')->count());

        $connection->refresh();
        $this->assertNotNull($connection->last_error);
        $this->assertLessThanOrEqual(255, strlen($connection->last_error));
    }

    public function test_revoked_exception_last_error_is_limited_to_250_chars(): void
    {
        Notification::fake();

        $mhs = $this->makeUser('mahasiswa');
        $connection = $this->makeConnection($mhs);

        $this->mock(GoogleDriveSyncer::class, function ($mock) {
            $mock->shouldReceive('sync')->once()->andThrow(
                new GoogleDriveRevokedException(str_repeat('E', 500))
            );
        });

        $this->runJob($mhs->id);

        $connection->refresh();
        $this->assertSame(GoogleDriveConnection::STATUS_REVOKED, $connection->status);
        $this->assertLessThanOrEqual(255, strlen($connection->last_error));
    }
}
