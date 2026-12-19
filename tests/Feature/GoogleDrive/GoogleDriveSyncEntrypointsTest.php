<?php

namespace Tests\Feature\GoogleDrive;

use App\Jobs\SyncGoogleDrive;
use App\Models\GoogleDriveConnection;
use Illuminate\Bus\UniqueLock;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Titik masuk sinkronisasi: afterConnected (connect sukses), tombol
 * "Backup sekarang" (POST /google-drive/sync + throttle), command
 * google-drive:sync, dan jadwal harian.
 */
class GoogleDriveSyncEntrypointsTest extends TestCase
{
    use DatabaseTransactions;
    use GoogleDriveFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGoogleDrive();
    }

    // ------------------------------------------------------------------ connect

    private function idToken(string $email): string
    {
        $payload = rtrim(strtr(base64_encode(json_encode(['email' => $email, 'sub' => '1234567890'])), '+/', '-_'), '=');

        return 'eyJhbGciOiJub25lIn0.'.$payload.'.signature';
    }

    public function test_successful_connect_dispatches_full_sync_job(): void
    {
        Queue::fake();

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'access-connect-1',
                'refresh_token' => 'refresh-connect-1',
                'expires_in' => 3600,
                'scope' => 'https://www.googleapis.com/auth/drive.file openid email',
                'token_type' => 'Bearer',
                'id_token' => $this->idToken('guser@gmail.com'),
            ], 200),
        ]);

        $mhs = $this->makeUser('mahasiswa');

        $start = $this->actingAs($mhs)->get(route('google-drive.connect'));
        parse_str((string) parse_url((string) $start->headers->get('Location'), PHP_URL_QUERY), $query);

        $this->actingAs($mhs)->get(route('google-drive.callback', [
            'state' => $query['state'],
            'code' => 'auth-code-1',
        ]))->assertRedirect(route('profile.index'))->assertSessionHas('success');

        $this->assertSame(1, GoogleDriveConnection::where('user_id', $mhs->id)->count());

        Queue::assertPushed(SyncGoogleDrive::class, function (SyncGoogleDrive $job) use ($mhs) {
            return $job->userId === $mhs->id && $job->full === true;
        });
    }

    // ------------------------------------------------------------------ syncNow

    public function test_sync_now_dispatches_full_job_and_flashes_message(): void
    {
        Queue::fake();

        $mhs = $this->makeUser('mahasiswa');
        $this->makeConnection($mhs);

        $response = $this->actingAs($mhs)->post(route('google-drive.sync'));

        $response->assertStatus(302);
        $response->assertSessionHas('success', 'Backup sedang diproses…');
        Queue::assertPushed(SyncGoogleDrive::class, fn (SyncGoogleDrive $job) => $job->userId === $mhs->id && $job->full === true);
        Queue::assertPushed(SyncGoogleDrive::class, 1);
    }

    public function test_sync_now_is_throttled_to_once_per_five_minutes(): void
    {
        Queue::fake();

        $mhs = $this->makeUser('mahasiswa');
        $this->makeConnection($mhs);

        $this->actingAs($mhs)->post(route('google-drive.sync'))->assertSessionHas('success');

        $second = $this->actingAs($mhs)->post(route('google-drive.sync'));

        $second->assertStatus(302);
        $second->assertSessionHas('error');
        $this->assertStringContainsString('Coba lagi', (string) session('error'));
        Queue::assertPushed(SyncGoogleDrive::class, 1);
    }

    public function test_sync_now_when_job_already_queued_reports_already_in_queue_without_dispatch(): void
    {
        Queue::fake();

        $mhs = $this->makeUser('mahasiswa');
        $this->makeConnection($mhs);

        $job = new SyncGoogleDrive($mhs->id, true);
        $lock = new UniqueLock(app('cache')->store());
        $this->assertTrue($lock->acquire($job));

        $response = $this->actingAs($mhs)->post(route('google-drive.sync'));

        $response->assertStatus(302);
        $response->assertSessionHas('success', 'Backup sudah dalam antrean.');
        Queue::assertNotPushed(SyncGoogleDrive::class);

        $lock->release($job);
    }

    public function test_sync_now_without_connection_flashes_error_and_dispatches_nothing(): void
    {
        Queue::fake();

        $mhs = $this->makeUser('mahasiswa');

        $response = $this->actingAs($mhs)->post(route('google-drive.sync'));

        $response->assertStatus(302);
        $response->assertSessionHas('error');
        Queue::assertNotPushed(SyncGoogleDrive::class);
    }

    public function test_sync_now_with_revoked_connection_flashes_error_and_dispatches_nothing(): void
    {
        Queue::fake();

        $mhs = $this->makeUser('mahasiswa');
        $this->makeConnection($mhs, ['status' => GoogleDriveConnection::STATUS_REVOKED]);

        $response = $this->actingAs($mhs)->post(route('google-drive.sync'));

        $response->assertStatus(302);
        $response->assertSessionHas('error');
        Queue::assertNotPushed(SyncGoogleDrive::class);
    }

    public function test_sync_now_requires_login(): void
    {
        $this->post(route('google-drive.sync'))->assertRedirect(route('login'));
    }

    public function test_sync_now_forbidden_for_admin_role(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post(route('google-drive.sync'))->assertForbidden();
    }

    public function test_sync_now_returns_404_when_feature_disabled(): void
    {
        config(['services.google_drive.client_id' => null, 'services.google_drive.client_secret' => null]);

        $mhs = $this->makeUser('mahasiswa');
        $this->makeConnection($mhs);

        $this->actingAs($mhs)->post(route('google-drive.sync'))->assertNotFound();
    }

    // ------------------------------------------------------------------ command

    public function test_command_dispatches_jobs_for_all_active_connections(): void
    {
        Queue::fake();

        $first = $this->makeUser('mahasiswa');
        $second = $this->makeUser('dosen');
        $revoked = $this->makeUser('mahasiswa');

        $this->makeConnection($first);
        $this->makeConnection($second);
        $this->makeConnection($revoked, ['status' => GoogleDriveConnection::STATUS_REVOKED]);

        $this->artisan('google-drive:sync')->assertExitCode(0);

        Queue::assertPushed(SyncGoogleDrive::class, 2);
        Queue::assertPushed(SyncGoogleDrive::class, fn (SyncGoogleDrive $job) => $job->userId === $first->id && $job->full === false);
        Queue::assertPushed(SyncGoogleDrive::class, fn (SyncGoogleDrive $job) => $job->userId === $second->id && $job->full === false);
        Queue::assertNotPushed(SyncGoogleDrive::class, fn (SyncGoogleDrive $job) => $job->userId === $revoked->id);
    }

    public function test_command_user_option_only_dispatches_that_user(): void
    {
        Queue::fake();

        $first = $this->makeUser('mahasiswa');
        $second = $this->makeUser('mahasiswa');
        $this->makeConnection($first);
        $this->makeConnection($second);

        $this->artisan('google-drive:sync', ['--user' => $first->id])->assertExitCode(0);

        Queue::assertPushed(SyncGoogleDrive::class, 1);
        Queue::assertPushed(SyncGoogleDrive::class, fn (SyncGoogleDrive $job) => $job->userId === $first->id && $job->full === false);
    }

    public function test_command_full_flag_is_passed_to_job(): void
    {
        Queue::fake();

        $user = $this->makeUser('mahasiswa');
        $this->makeConnection($user);

        $this->artisan('google-drive:sync', ['--full' => true])->assertExitCode(0);

        Queue::assertPushed(SyncGoogleDrive::class, fn (SyncGoogleDrive $job) => $job->userId === $user->id && $job->full === true);
    }

    public function test_command_rejects_non_numeric_user_option(): void
    {
        Queue::fake();

        $this->artisan('google-drive:sync', ['--user' => 'bukan-angka'])->assertExitCode(1);

        Queue::assertNotPushed(SyncGoogleDrive::class);
    }

    public function test_command_warns_when_user_has_no_active_connection(): void
    {
        Queue::fake();

        $user = $this->makeUser('mahasiswa');

        $this->artisan('google-drive:sync', ['--user' => $user->id])
            ->expectsOutputToContain('Tidak ada koneksi Google Drive aktif')
            ->assertExitCode(0);

        Queue::assertNotPushed(SyncGoogleDrive::class);
    }

    // ------------------------------------------------------------------ jadwal

    public function test_daily_schedule_is_registered_at_0230_jakarta_without_overlapping(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event) => str_contains((string) $event->command, 'google-drive:sync'))
            ->values();

        $this->assertCount(1, $events);

        $event = $events->first();
        $this->assertSame('30 2 * * *', $event->expression);
        $this->assertSame('Asia/Jakarta', $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
    }
}
