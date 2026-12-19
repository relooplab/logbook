<?php

namespace Tests\Feature\GoogleDrive;

use App\Models\GoogleDriveConnection;
use App\Models\GoogleDriveItem;
use App\Models\User;
use App\Services\GoogleDrive\GoogleDriveOAuth;
use App\Services\GoogleDrive\GoogleDriveRevokedException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Alur OAuth Google Drive: connect, callback, disconnect, refresh.
 * Semua HTTP di-fake (tanpa jaringan nyata).
 */
class OAuthFlowTest extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['mahasiswa', 'dosen', 'admin'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        config([
            'services.google_drive.client_id' => 'test-client-id',
            'services.google_drive.client_secret' => 'test-client-secret',
            'services.google_drive.redirect' => null,
        ]);

        $this->mhs = $this->makeUser('mahasiswa');
        $this->dosen = $this->makeUser('dosen');
        $this->admin = $this->makeUser('admin');
    }

    private function makeUser(string $role): User
    {
        $user = User::create([
            'name' => ucfirst($role).' Test',
            'email' => $role.'-'.uniqid().'@logbook.test',
            'password' => bcrypt('rahasia'),
            'registration_status' => 'active',
            'whatsapp' => '628123',
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function idToken(string $email): string
    {
        $payload = rtrim(strtr(base64_encode(json_encode(['email' => $email, 'sub' => '1234567890'])), '+/', '-_'), '=');

        return 'eyJhbGciOiJSUzI1NiJ9.'.$payload.'.signature';
    }

    /**
     * @return array<string, mixed>
     */
    private function tokenResponse(array $overrides = []): array
    {
        return array_merge([
            'access_token' => 'ya29-ACCESS-RAW-'.uniqid(),
            'refresh_token' => '1//REFRESH-RAW-'.uniqid(),
            'expires_in' => 3600,
            'scope' => 'https://www.googleapis.com/auth/drive.file openid email',
            'token_type' => 'Bearer',
            'id_token' => $this->idToken('guser@gmail.com'),
        ], $overrides);
    }

    /**
     * Mulai alur connect dan kembalikan nilai state dari URL redirect Google.
     */
    private function startConnect(User $user): string
    {
        $response = $this->actingAs($user)->get(route('google-drive.connect'));
        $response->assertRedirect();

        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return (string) ($query['state'] ?? '');
    }

    private function fakeTokenEndpoint(array $overrides = []): array
    {
        $payload = $this->tokenResponse($overrides);
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response($payload, 200),
            'https://oauth2.googleapis.com/revoke' => Http::response('', 200),
        ]);

        return $payload;
    }

    // ------------------------------------------------------------------ gerbang

    public function test_routes_return_404_when_credentials_are_empty(): void
    {
        config([
            'services.google_drive.client_id' => null,
            'services.google_drive.client_secret' => null,
        ]);

        $this->actingAs($this->mhs)->get(route('google-drive.connect'))->assertNotFound();
        $this->actingAs($this->mhs)->get(route('google-drive.callback', ['state' => 'x', 'code' => 'y']))->assertNotFound();
        $this->actingAs($this->mhs)->delete(route('google-drive.disconnect'))->assertNotFound();

        // Tamu pun mendapat 404 (bukan redirect login) agar fitur tak terungkap.
        auth()->logout();
        $this->get(route('google-drive.connect'))->assertNotFound();
    }

    public function test_routes_return_404_when_only_one_credential_is_set(): void
    {
        config(['services.google_drive.client_secret' => null]);

        $this->actingAs($this->mhs)->get(route('google-drive.connect'))->assertNotFound();
    }

    public function test_role_other_than_mahasiswa_or_dosen_is_forbidden(): void
    {
        $this->actingAs($this->admin)->get(route('google-drive.connect'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('google-drive.callback', ['state' => 'x', 'code' => 'y']))->assertForbidden();
        $this->actingAs($this->admin)->delete(route('google-drive.disconnect'))->assertForbidden();
    }

    public function test_guest_is_redirected_to_login_when_feature_enabled(): void
    {
        $this->get(route('google-drive.connect'))->assertRedirect(route('login'));
    }

    public function test_dosen_can_start_connect_flow(): void
    {
        $this->actingAs($this->dosen)->get(route('google-drive.connect'))->assertRedirect();
    }

    // ------------------------------------------------------------------ connect

    public function test_connect_redirects_to_google_with_required_parameters_state_and_pkce(): void
    {
        $response = $this->actingAs($this->mhs)->get(route('google-drive.connect'));
        $response->assertRedirect();

        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $q);

        $this->assertSame('test-client-id', $q['client_id']);
        $this->assertSame(route('google-drive.callback'), $q['redirect_uri']);
        $this->assertSame('code', $q['response_type']);
        $this->assertSame('https://www.googleapis.com/auth/drive.file openid email', $q['scope']);
        $this->assertSame('offline', $q['access_type']);
        $this->assertSame('consent', $q['prompt']);
        $this->assertArrayNotHasKey('include_granted_scopes', $q);
        $this->assertSame('S256', $q['code_challenge_method']);
        $this->assertNotEmpty($q['state']);
        $this->assertNotEmpty($q['code_challenge']);
        $this->assertSame(43, strlen($q['code_challenge']));

        // State & verifier tersimpan di session dan challenge = S256(verifier).
        $verifier = session('google_drive.oauth_verifier');
        $this->assertSame($q['state'], session('google_drive.oauth_state'));
        $this->assertIsString($verifier);
        $this->assertGreaterThanOrEqual(43, strlen($verifier));
        $expectedChallenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $this->assertSame($expectedChallenge, $q['code_challenge']);
    }

    public function test_connect_uses_configured_redirect_uri_when_present(): void
    {
        config(['services.google_drive.redirect' => 'https://logbook.example.id/google-drive/callback']);

        $response = $this->actingAs($this->mhs)->get(route('google-drive.connect'));
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $q);

        $this->assertSame('https://logbook.example.id/google-drive/callback', $q['redirect_uri']);
    }

    // ------------------------------------------------------------------ callback: state

    public function test_callback_rejects_missing_state_without_calling_google(): void
    {
        Http::fake();

        $this->actingAs($this->mhs)->get(route('google-drive.connect'));

        $response = $this->actingAs($this->mhs)->get(route('google-drive.callback', ['code' => 'auth-code']));

        $response->assertRedirect(route('profile.index'))->assertSessionHas('error');
        $this->assertSame(0, GoogleDriveConnection::count());
        Http::assertNothingSent();
    }

    public function test_callback_rejects_wrong_state_without_calling_google(): void
    {
        Http::fake();

        $this->actingAs($this->mhs)->get(route('google-drive.connect'));

        $response = $this->actingAs($this->mhs)->get(route('google-drive.callback', [
            'state' => 'state-yang-salah',
            'code' => 'auth-code',
        ]));

        $response->assertRedirect(route('profile.index'))->assertSessionHas('error');
        $this->assertSame(0, GoogleDriveConnection::count());
        Http::assertNothingSent();

        // State & verifier ikut dikonsumsi setelah percobaan gagal.
        $this->assertNull(session('google_drive.oauth_state'));
        $this->assertNull(session('google_drive.oauth_verifier'));
    }

    public function test_callback_state_is_single_use(): void
    {
        Queue::fake();
        $this->fakeTokenEndpoint();

        $state = $this->startConnect($this->mhs);

        $first = $this->actingAs($this->mhs)->get(route('google-drive.callback', [
            'state' => $state,
            'code' => 'auth-code-1',
        ]));
        $first->assertRedirect(route('profile.index'))->assertSessionHas('success');
        $this->assertSame(1, GoogleDriveConnection::count());

        // Replay state yang sama harus ditolak tanpa memanggil Google lagi.
        $second = $this->actingAs($this->mhs)->get(route('google-drive.callback', [
            'state' => $state,
            'code' => 'auth-code-2',
        ]));
        $second->assertRedirect(route('profile.index'))->assertSessionHas('error');
        $this->assertSame(1, GoogleDriveConnection::count());
        Http::assertSentCount(1);
    }

    public function test_callback_rejects_when_authorization_code_missing(): void
    {
        Http::fake();

        $state = $this->startConnect($this->mhs);
        $response = $this->actingAs($this->mhs)->get(route('google-drive.callback', ['state' => $state]));

        $response->assertRedirect(route('profile.index'))->assertSessionHas('error');
        $this->assertSame(0, GoogleDriveConnection::count());
        Http::assertNothingSent();
    }

    // ------------------------------------------------------------------ callback: respons Google

    public function test_callback_rejects_response_without_drive_file_scope(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(
                $this->tokenResponse(['scope' => 'openid email']),
                200
            ),
        ]);

        $state = $this->startConnect($this->mhs);
        $response = $this->actingAs($this->mhs)->get(route('google-drive.callback', [
            'state' => $state,
            'code' => 'auth-code',
        ]));

        $response->assertRedirect(route('profile.index'))->assertSessionHas('error');
        $this->assertSame(0, GoogleDriveConnection::count());
    }

    public function test_callback_rejects_response_without_refresh_token(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(
                $this->tokenResponse(['refresh_token' => null]),
                200
            ),
        ]);

        $state = $this->startConnect($this->mhs);
        $response = $this->actingAs($this->mhs)->get(route('google-drive.callback', [
            'state' => $state,
            'code' => 'auth-code',
        ]));

        $response->assertRedirect(route('profile.index'))->assertSessionHas('error');
        $this->assertSame(0, GoogleDriveConnection::count());
    }

    public function test_callback_access_denied_returns_to_profile_with_message_and_no_connection(): void
    {
        Http::fake();

        $state = $this->startConnect($this->mhs);
        $response = $this->actingAs($this->mhs)->get(route('google-drive.callback', [
            'state' => $state,
            'error' => 'access_denied',
        ]));

        $response->assertRedirect(route('profile.index'))->assertSessionHas('error');
        $this->assertStringContainsString('dibatalkan', (string) session('error'));
        $this->assertSame(0, GoogleDriveConnection::count());
        Http::assertNothingSent();
    }

    public function test_callback_token_endpoint_error_is_handled_without_leaking_details(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'error' => 'invalid_request',
                'error_description' => 'Bad Request auth-code-RAHASIA',
            ], 400),
        ]);

        $state = $this->startConnect($this->mhs);
        $response = $this->actingAs($this->mhs)->get(route('google-drive.callback', [
            'state' => $state,
            'code' => 'auth-code-RAHASIA',
        ]));

        $response->assertRedirect(route('profile.index'))->assertSessionHas('error');
        $this->assertStringNotContainsString('auth-code-RAHASIA', (string) session('error'));
        $this->assertSame(0, GoogleDriveConnection::count());
    }

    // ------------------------------------------------------------------ callback: sukses

    public function test_callback_stores_connection_with_encrypted_tokens_and_raw_db_differs(): void
    {
        Queue::fake();
        $payload = $this->fakeTokenEndpoint();
        $refresh = $payload['refresh_token'];
        $access = $payload['access_token'];

        $state = $this->startConnect($this->mhs);
        $response = $this->actingAs($this->mhs)->get(route('google-drive.callback', [
            'state' => $state,
            'code' => 'auth-code-123',
        ]));

        $response->assertRedirect(route('profile.index'))->assertSessionHas('success');

        $connection = GoogleDriveConnection::where('user_id', $this->mhs->id)->first();
        $this->assertNotNull($connection);
        $this->assertSame('guser@gmail.com', $connection->google_email);
        $this->assertSame(GoogleDriveConnection::STATUS_ACTIVE, $connection->status);
        $this->assertNull($connection->last_error);
        $this->assertSame($refresh, $connection->refresh_token);
        $this->assertSame($access, $connection->access_token);
        $this->assertNotNull($connection->access_token_expires_at);
        $this->assertTrue($connection->access_token_expires_at->isFuture());

        // Nilai mentah di DB tidak boleh sama dengan token asli (terenkripsi).
        $raw = DB::table('google_drive_connections')->where('id', $connection->id)->first();
        $this->assertNotSame($refresh, $raw->refresh_token);
        $this->assertNotSame($access, $raw->access_token);
        $this->assertStringNotContainsString($refresh, (string) $raw->refresh_token);
        $this->assertStringNotContainsString($access, (string) $raw->access_token);

        // Token tidak ikut serialisasi model.
        $serialized = $connection->toArray();
        $this->assertArrayNotHasKey('refresh_token', $serialized);
        $this->assertArrayNotHasKey('access_token', $serialized);

        // Flash sukses tidak memuat token.
        $this->assertStringNotContainsString($refresh, (string) session('success'));
        $this->assertStringNotContainsString($access, (string) session('success'));

        // Request token memuat code, PKCE verifier, redirect_uri, client_id.
        Http::assertSent(function (ClientRequest $request) {
            return $request->url() === 'https://oauth2.googleapis.com/token'
                && $request['grant_type'] === 'authorization_code'
                && $request['code'] === 'auth-code-123'
                && ! empty($request['code_verifier'])
                && $request['client_id'] === 'test-client-id'
                && $request['redirect_uri'] === route('google-drive.callback');
        });
    }

    public function test_callback_reads_email_from_userinfo_when_id_token_missing(): void
    {
        Queue::fake();
        $payload = $this->tokenResponse(['id_token' => null]);
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response($payload, 200),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'email' => 'fallback@gmail.com',
                'sub' => '1234567890',
            ], 200),
        ]);

        $state = $this->startConnect($this->mhs);
        $response = $this->actingAs($this->mhs)->get(route('google-drive.callback', [
            'state' => $state,
            'code' => 'auth-code',
        ]));

        $response->assertRedirect(route('profile.index'))->assertSessionHas('success');

        $connection = GoogleDriveConnection::where('user_id', $this->mhs->id)->first();
        $this->assertNotNull($connection);
        $this->assertSame('fallback@gmail.com', $connection->google_email);

        Http::assertSent(function (ClientRequest $request) use ($payload) {
            return str_starts_with($request->url(), 'https://openidconnect.googleapis.com/v1/userinfo')
                && $request->hasHeader('Authorization', 'Bearer '.$payload['access_token']);
        });
    }

    public function test_callback_replaces_existing_connection_and_resets_root_folder_for_new_account(): void
    {
        $existing = GoogleDriveConnection::create([
            'user_id' => $this->mhs->id,
            'google_email' => 'lama@gmail.com',
            'refresh_token' => 'refresh-LAMA',
            'access_token' => 'access-LAMA',
            'access_token_expires_at' => now()->addHour(),
            'root_folder_id' => 'root-lama',
            'status' => GoogleDriveConnection::STATUS_ACTIVE,
        ]);

        Queue::fake();
        $payload = $this->fakeTokenEndpoint(['id_token' => $this->idToken('baru@gmail.com'), 'refresh_token' => 'refresh-BARU']);

        $state = $this->startConnect($this->mhs);
        $this->actingAs($this->mhs)->get(route('google-drive.callback', [
            'state' => $state,
            'code' => 'auth-code',
        ]))->assertRedirect(route('profile.index'))->assertSessionHas('success');

        $this->assertSame(1, GoogleDriveConnection::count());
        $fresh = $existing->fresh();
        $this->assertSame('baru@gmail.com', $fresh->google_email);
        $this->assertSame($payload['refresh_token'], $fresh->refresh_token);
        $this->assertSame(GoogleDriveConnection::STATUS_ACTIVE, $fresh->status);
        $this->assertNull($fresh->root_folder_id);
        $this->assertNull($fresh->last_error);
    }

    public function test_callback_same_google_account_keeps_root_folder_id(): void
    {
        $existing = GoogleDriveConnection::create([
            'user_id' => $this->mhs->id,
            'google_email' => 'sama@gmail.com',
            'refresh_token' => 'refresh-LAMA',
            'access_token' => 'access-LAMA',
            'access_token_expires_at' => now()->addHour(),
            'root_folder_id' => 'root-sama',
            'status' => GoogleDriveConnection::STATUS_REVOKED,
            'last_error' => 'error lama',
        ]);

        Queue::fake();
        $this->fakeTokenEndpoint(['id_token' => $this->idToken('sama@gmail.com'), 'refresh_token' => 'refresh-SAMA']);

        $state = $this->startConnect($this->mhs);
        $this->actingAs($this->mhs)->get(route('google-drive.callback', [
            'state' => $state,
            'code' => 'auth-code',
        ]))->assertRedirect(route('profile.index'))->assertSessionHas('success');

        $fresh = $existing->fresh();
        $this->assertSame('root-sama', $fresh->root_folder_id);
        $this->assertSame('refresh-SAMA', $fresh->refresh_token);
        $this->assertSame(GoogleDriveConnection::STATUS_ACTIVE, $fresh->status);
        $this->assertNull($fresh->last_error);
    }

    public function test_reconnect_with_different_account_revokes_old_token_and_deletes_items(): void
    {
        $existing = GoogleDriveConnection::create([
            'user_id' => $this->mhs->id,
            'google_email' => 'lama@gmail.com',
            'refresh_token' => 'refresh-LAMA-REVOKE',
            'access_token' => 'access-LAMA',
            'access_token_expires_at' => now()->addHour(),
            'root_folder_id' => 'root-lama',
            'status' => GoogleDriveConnection::STATUS_ACTIVE,
            'last_synced_at' => now()->subDay(),
        ]);
        DB::table('google_drive_connections')->where('id', $existing->id)->update([
            'full_sync_started_at' => now()->subHour(),
        ]);
        GoogleDriveItem::create([
            'connection_id' => $existing->id,
            'source_key' => 'wf:10',
            'kind' => GoogleDriveItem::KIND_FILE,
            'drive_id' => 'drive-lama',
            'version' => 'v1',
            'synced_at' => now(),
        ]);

        Queue::fake();
        $this->fakeTokenEndpoint(['id_token' => $this->idToken('baru@gmail.com'), 'refresh_token' => 'refresh-BARU']);

        $state = $this->startConnect($this->mhs);
        $this->actingAs($this->mhs)->get(route('google-drive.callback', [
            'state' => $state,
            'code' => 'auth-code',
        ]))->assertRedirect(route('profile.index'))->assertSessionHas('success');

        $fresh = $existing->fresh();
        $this->assertSame('baru@gmail.com', $fresh->google_email);
        $this->assertNull($fresh->root_folder_id);
        $this->assertNull($fresh->last_synced_at);
        $this->assertNull($fresh->full_sync_started_at);
        $this->assertSame(0, GoogleDriveItem::where('connection_id', $existing->id)->count());

        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://oauth2.googleapis.com/revoke'
            && ($request['token'] ?? null) === 'refresh-LAMA-REVOKE');
    }

    public function test_reconnect_with_same_account_keeps_items(): void
    {
        $existing = GoogleDriveConnection::create([
            'user_id' => $this->mhs->id,
            'google_email' => 'sama@gmail.com',
            'refresh_token' => 'refresh-LAMA-SAMA',
            'access_token' => 'access-LAMA',
            'access_token_expires_at' => now()->addHour(),
            'root_folder_id' => 'root-sama',
            'status' => GoogleDriveConnection::STATUS_ACTIVE,
        ]);
        GoogleDriveItem::create([
            'connection_id' => $existing->id,
            'source_key' => 'wf:11',
            'kind' => GoogleDriveItem::KIND_FILE,
            'drive_id' => 'drive-sama',
            'version' => 'v1',
            'synced_at' => now(),
        ]);

        Queue::fake();
        $this->fakeTokenEndpoint(['id_token' => $this->idToken('sama@gmail.com'), 'refresh_token' => 'refresh-SAMA-2']);

        $state = $this->startConnect($this->mhs);
        $this->actingAs($this->mhs)->get(route('google-drive.callback', [
            'state' => $state,
            'code' => 'auth-code',
        ]))->assertRedirect(route('profile.index'))->assertSessionHas('success');

        $fresh = $existing->fresh();
        $this->assertSame('refresh-SAMA-2', $fresh->refresh_token);
        $this->assertSame('root-sama', $fresh->root_folder_id);
        $this->assertSame(1, GoogleDriveItem::where('connection_id', $existing->id)->count());

        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://oauth2.googleapis.com/revoke'
            && ($request['token'] ?? null) === 'refresh-LAMA-SAMA');
    }

    // ------------------------------------------------------------------ disconnect

    public function test_disconnect_revokes_token_and_deletes_connection_with_items(): void
    {
        $connection = $this->makeConnection();
        GoogleDriveItem::create([
            'connection_id' => $connection->id,
            'source_key' => 'folder:ta:1:bab:abc',
            'kind' => GoogleDriveItem::KIND_FOLDER,
            'drive_id' => 'drive-folder-1',
            'synced_at' => now(),
        ]);
        GoogleDriveItem::create([
            'connection_id' => $connection->id,
            'source_key' => 'wf:10',
            'kind' => GoogleDriveItem::KIND_FILE,
            'drive_id' => 'drive-file-1',
            'version' => 'path+size',
            'synced_at' => now(),
        ]);

        Http::fake(['https://oauth2.googleapis.com/revoke' => Http::response('', 200)]);

        $response = $this->actingAs($this->mhs)->delete(route('google-drive.disconnect'));

        $response->assertRedirect(route('profile.index'))->assertSessionHas('success');

        Http::assertSent(function (ClientRequest $request) use ($connection) {
            return $request->url() === 'https://oauth2.googleapis.com/revoke'
                && $request['token'] === $connection->refresh_token;
        });

        $this->assertNull($connection->fresh());
        $this->assertSame(0, GoogleDriveItem::where('connection_id', $connection->id)->count());
    }

    public function test_disconnect_still_deletes_connection_when_revoke_fails(): void
    {
        $connection = $this->makeConnection();

        Http::fake(['https://oauth2.googleapis.com/revoke' => Http::response(['error' => 'invalid_token'], 500)]);

        $response = $this->actingAs($this->mhs)->delete(route('google-drive.disconnect'));

        $response->assertRedirect(route('profile.index'))->assertSessionHas('success');
        $this->assertNull($connection->fresh());
    }

    public function test_disconnect_without_connection_redirects_with_info(): void
    {
        Http::fake();

        $response = $this->actingAs($this->mhs)->delete(route('google-drive.disconnect'));

        $response->assertRedirect(route('profile.index'))->assertSessionHas('info');
        Http::assertNothingSent();
    }

    // ------------------------------------------------------------------ refresh (service)

    public function test_refresh_updates_access_token_and_expires_at_minus_60_seconds(): void
    {
        $connection = $this->makeConnection([
            'access_token' => 'access-lama',
            'access_token_expires_at' => now()->subMinute(),
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'access-baru',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ], 200),
        ]);

        app(GoogleDriveOAuth::class)->refresh($connection);

        $fresh = $connection->fresh();
        $this->assertSame('access-baru', $fresh->access_token);
        $this->assertNotNull($fresh->access_token_expires_at);

        // expires_at = sekarang + (3600 - 60) detik, dengan toleransi eksekusi.
        $delta = now()->diffInSeconds($fresh->access_token_expires_at, false);
        $this->assertGreaterThanOrEqual(3525, $delta);
        $this->assertLessThanOrEqual(3545, $delta);

        Http::assertSent(function (ClientRequest $request) {
            return $request->url() === 'https://oauth2.googleapis.com/token'
                && $request['grant_type'] === 'refresh_token'
                && $request['refresh_token'] === 'refresh-RAHASIA-1'
                && $request['client_id'] === 'test-client-id';
        });
    }

    public function test_refresh_invalid_grant_throws_revoked_exception_without_token_in_message(): void
    {
        $connection = $this->makeConnection();

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'error' => 'invalid_grant',
                'error_description' => 'Token has been expired or revoked.',
            ], 400),
        ]);

        try {
            app(GoogleDriveOAuth::class)->refresh($connection);
            $this->fail('GoogleDriveRevokedException tidak dilempar.');
        } catch (GoogleDriveRevokedException $e) {
            $this->assertStringNotContainsString('refresh-RAHASIA-1', $e->getMessage());
            $this->assertStringNotContainsString('Bearer', $e->getMessage());
        }
    }

    public function test_revoke_failure_is_ignored_and_returns_false(): void
    {
        Http::fake(['https://oauth2.googleapis.com/revoke' => Http::response(['error' => 'invalid_token'], 400)]);

        $result = app(GoogleDriveOAuth::class)->revoke('refresh-RAHASIA-1');

        $this->assertFalse($result);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeConnection(array $overrides = []): GoogleDriveConnection
    {
        return GoogleDriveConnection::create(array_merge([
            'user_id' => $this->mhs->id,
            'google_email' => 'guser@gmail.com',
            'refresh_token' => 'refresh-RAHASIA-1',
            'access_token' => 'access-RAHASIA-1',
            'access_token_expires_at' => now()->addHour(),
            'status' => GoogleDriveConnection::STATUS_ACTIVE,
        ], $overrides));
    }
}
