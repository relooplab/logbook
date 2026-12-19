<?php

namespace Tests\Feature\GoogleDrive;

use App\Models\GoogleDriveConnection;
use App\Models\User;
use App\Services\GoogleDrive\GoogleDriveBudgetExceededException;
use App\Services\GoogleDrive\GoogleDriveClient;
use App\Services\GoogleDrive\GoogleDriveException;
use App\Services\GoogleDrive\GoogleDriveOAuth;
use App\Services\GoogleDrive\GoogleDriveRevokedException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Klien Google Drive API v3 (createFolder/rename/move/exists/upload/updateContent),
 * refresh token otomatis, retry 401 sekali, dan sanitasi pesan exception.
 */
class GoogleDriveClientTest extends TestCase
{
    use DatabaseTransactions;

    private GoogleDriveConnection $connection;

    private GoogleDriveClient $client;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['mahasiswa', 'dosen'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        config([
            'services.google_drive.client_id' => 'test-client-id',
            'services.google_drive.client_secret' => 'test-client-secret',
            'services.google_drive.redirect' => null,
        ]);

        $user = User::create([
            'name' => 'Mhs Klien',
            'email' => 'klien-'.uniqid().'@logbook.test',
            'password' => bcrypt('rahasia'),
            'registration_status' => 'active',
            'whatsapp' => '628123',
        ]);
        $user->assignRole('mahasiswa');

        $this->connection = GoogleDriveConnection::create([
            'user_id' => $user->id,
            'google_email' => 'klien@gmail.com',
            'refresh_token' => 'refresh-RAHASIA-1',
            'access_token' => 'access-RAHASIA-1',
            'access_token_expires_at' => now()->addHour(),
            'status' => GoogleDriveConnection::STATUS_ACTIVE,
        ]);

        $this->client = new GoogleDriveClient($this->connection, app(GoogleDriveOAuth::class));
    }

    // ------------------------------------------------------------------ folder

    public function test_create_folder_returns_id_and_sends_folder_metadata(): void
    {
        Http::fake([
            'https://www.googleapis.com/drive/v3/files*' => Http::response(['id' => 'folder-123'], 200),
        ]);

        $id = $this->client->createFolder('Logbook – Backup', 'parent-1');

        $this->assertSame('folder-123', $id);

        Http::assertSent(function (ClientRequest $request) {
            return $request->method() === 'POST'
                && str_starts_with($request->url(), 'https://www.googleapis.com/drive/v3/files')
                && ($request['name'] ?? null) === 'Logbook – Backup'
                && ($request['mimeType'] ?? null) === 'application/vnd.google-apps.folder'
                && ($request['parents'] ?? null) === ['parent-1']
                && $request->hasHeader('Authorization', 'Bearer access-RAHASIA-1');
        });
    }

    public function test_create_folder_without_parent_omits_parents(): void
    {
        Http::fake([
            'https://www.googleapis.com/drive/v3/files*' => Http::response(['id' => 'folder-root'], 200),
        ]);

        $id = $this->client->createFolder('Logbook – Backup');

        $this->assertSame('folder-root', $id);
        Http::assertSent(fn (ClientRequest $r) => ! array_key_exists('parents', $r->data()));
    }

    public function test_rename_sends_patch_with_new_name(): void
    {
        Http::fake([
            'https://www.googleapis.com/drive/v3/files/*' => Http::response(['id' => 'f1'], 200),
        ]);

        $this->client->rename('f1', 'Nama Baru');

        Http::assertSent(fn (ClientRequest $r) => $r->method() === 'PATCH'
            && str_contains($r->url(), '/drive/v3/files/f1')
            && ($r['name'] ?? null) === 'Nama Baru');
    }

    public function test_move_sends_add_and_remove_parents(): void
    {
        Http::fake([
            'https://www.googleapis.com/drive/v3/files/*' => Http::response(['id' => 'f1'], 200),
        ]);

        $this->client->move('f1', 'new-parent', 'old-parent');

        Http::assertSent(function (ClientRequest $r) {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

            return $r->method() === 'PATCH'
                && str_contains($r->url(), '/drive/v3/files/f1')
                && ($q['addParents'] ?? null) === 'new-parent'
                && ($q['removeParents'] ?? null) === 'old-parent';
        });
    }

    // ------------------------------------------------------------------ exists

    public function test_exists_returns_false_on_404(): void
    {
        Http::fake([
            'https://www.googleapis.com/drive/v3/files/*' => Http::response([
                'error' => ['code' => 404, 'message' => 'File not found', 'status' => 'NOT_FOUND'],
            ], 404),
        ]);

        $this->assertFalse($this->client->exists('missing-id'));
    }

    public function test_exists_returns_false_when_item_is_trashed(): void
    {
        Http::fake([
            'https://www.googleapis.com/drive/v3/files/*' => Http::response(['id' => 'f1', 'trashed' => true], 200),
        ]);

        $this->assertFalse($this->client->exists('f1'));
    }

    public function test_exists_returns_true_for_active_item_and_requests_trashed_field(): void
    {
        Http::fake([
            'https://www.googleapis.com/drive/v3/files/*' => Http::response(['id' => 'f1', 'trashed' => false], 200),
        ]);

        $this->assertTrue($this->client->exists('f1'));

        Http::assertSent(function (ClientRequest $r) {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

            return $r->method() === 'GET'
                && str_contains($r->url(), '/drive/v3/files/f1')
                && ($q['fields'] ?? null) === 'id,trashed';
        });
    }

    // ------------------------------------------------------------------ upload

    public function test_upload_uses_multipart_for_small_file(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('docs/small.txt', str_repeat('a', 1024));

        Http::fake([
            'https://www.googleapis.com/upload/drive/v3/files*' => Http::response(['id' => 'file-small'], 200),
        ]);

        $id = $this->client->upload('small.txt', 'folder-1', 'local', 'docs/small.txt', 'text/plain');

        $this->assertSame('file-small', $id);

        Http::assertSent(function (ClientRequest $r) {
            if ($r->method() !== 'POST' || ! str_contains($r->url(), 'uploadType=multipart')) {
                return false;
            }

            if (! $r->isMultipart() || ! $r->hasFile('file', null, 'small.txt')) {
                return false;
            }

            $parts = collect($r->data())->keyBy('name');
            $meta = json_decode($parts['metadata']['contents'] ?? '{}', true);

            return ($meta['name'] ?? null) === 'small.txt'
                && ($meta['parents'] ?? null) === ['folder-1']
                && $r->hasHeader('Authorization', 'Bearer access-RAHASIA-1');
        });
    }

    public function test_upload_uses_resumable_streaming_for_file_larger_than_5mb(): void
    {
        Storage::fake('local');
        $size = 5 * 1024 * 1024 + 1024;
        Storage::disk('local')->put('docs/big.bin', str_repeat('b', $size));

        Http::fake([
            'https://www.googleapis.com/upload/drive/v3/files*' => Http::response('', 200, [
                'Location' => 'https://upload.example.test/session/big-1',
            ]),
            'https://upload.example.test/session/big-1' => Http::response(['id' => 'file-big'], 200),
        ]);

        $id = $this->client->upload('big.bin', null, 'local', 'docs/big.bin', 'application/octet-stream');

        $this->assertSame('file-big', $id);

        Http::assertSent(fn (ClientRequest $r) => $r->method() === 'POST'
            && str_contains($r->url(), 'uploadType=resumable')
            && $r->hasHeader('X-Upload-Content-Length', (string) $size)
            && $r->hasHeader('X-Upload-Content-Type', 'application/octet-stream')
            && ($r['name'] ?? null) === 'big.bin');

        Http::assertSent(fn (ClientRequest $r) => $r->method() === 'PUT'
            && $r->url() === 'https://upload.example.test/session/big-1'
            && $r->hasHeader('Content-Length', (string) $size)
            && $r->hasHeader('Content-Type', 'application/octet-stream')
            && $r->hasHeader('Authorization', 'Bearer access-RAHASIA-1'));

        // Berkas > 5 MB tidak dikirim lewat multipart.
        Http::assertNotSent(fn (ClientRequest $r) => str_contains($r->url(), 'uploadType=multipart'));
    }

    // ------------------------------------------------------------------ updateContent

    public function test_update_content_uses_media_upload_for_small_file(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('docs/small.txt', 'isi-baru');

        Http::fake([
            'https://www.googleapis.com/upload/drive/v3/files/*' => Http::response(['id' => 'f1'], 200),
        ]);

        $this->client->updateContent('f1', 'local', 'docs/small.txt', 'text/plain');

        Http::assertSent(fn (ClientRequest $r) => $r->method() === 'PATCH'
            && str_contains($r->url(), '/upload/drive/v3/files/f1')
            && str_contains($r->url(), 'uploadType=media')
            && $r->hasHeader('Content-Type', 'text/plain')
            && $r->hasHeader('Authorization', 'Bearer access-RAHASIA-1'));
    }

    public function test_update_content_uses_resumable_for_large_file(): void
    {
        Storage::fake('local');
        $size = 5 * 1024 * 1024 + 2048;
        Storage::disk('local')->put('docs/big.bin', str_repeat('c', $size));

        Http::fake([
            'https://www.googleapis.com/upload/drive/v3/files/*' => Http::response('', 200, [
                'Location' => 'https://upload.example.test/session/update-1',
            ]),
            'https://upload.example.test/session/update-1' => Http::response(['id' => 'f1'], 200),
        ]);

        $this->client->updateContent('f1', 'local', 'docs/big.bin', 'application/octet-stream');

        Http::assertSent(fn (ClientRequest $r) => $r->method() === 'PATCH'
            && str_contains($r->url(), '/upload/drive/v3/files/f1')
            && str_contains($r->url(), 'uploadType=resumable')
            && $r->hasHeader('X-Upload-Content-Length', (string) $size));

        Http::assertSent(fn (ClientRequest $r) => $r->method() === 'PUT'
            && $r->url() === 'https://upload.example.test/session/update-1'
            && $r->hasHeader('Content-Length', (string) $size));
    }

    // ------------------------------------------------------------------ token

    public function test_expired_access_token_is_refreshed_before_request(): void
    {
        $this->connection->update([
            'access_token' => 'access-KEDALUWARSA',
            'access_token_expires_at' => now()->subMinute(),
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'access-BARU',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ], 200),
            'https://www.googleapis.com/drive/v3/files*' => Http::response(['id' => 'f1', 'trashed' => false], 200),
        ]);

        $this->assertTrue($this->client->exists('f1'));

        Http::assertSent(fn (ClientRequest $r) => $r->url() === 'https://oauth2.googleapis.com/token'
            && ($r['grant_type'] ?? null) === 'refresh_token');

        Http::assertSent(fn (ClientRequest $r) => str_starts_with($r->url(), 'https://www.googleapis.com/drive/v3/files')
            && $r->hasHeader('Authorization', 'Bearer access-BARU'));

        $this->assertSame('access-BARU', $this->connection->fresh()->access_token);
    }

    public function test_401_triggers_refresh_and_retries_once(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'access-SEGAR',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ], 200),
            'https://www.googleapis.com/drive/v3/files*' => Http::sequence()
                ->push(['error' => ['code' => 401, 'message' => 'Invalid Credentials', 'status' => 'UNAUTHENTICATED']], 401)
                ->push(['id' => 'f1', 'trashed' => false], 200),
        ]);

        $this->assertTrue($this->client->exists('f1'));

        // token + 2 percobaan files = 3 request
        Http::assertSentCount(3);
        Http::assertSent(fn (ClientRequest $r) => str_contains($r->url(), 'drive/v3/files')
            && $r->hasHeader('Authorization', 'Bearer access-SEGAR'));
        $this->assertSame('access-SEGAR', $this->connection->fresh()->access_token);
    }

    public function test_second_401_throws_and_message_never_contains_token(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'access-SEGAR-RAHASIA',
                'expires_in' => 3600,
            ], 200),
            'https://www.googleapis.com/drive/v3/files*' => Http::response([
                'error' => [
                    'code' => 401,
                    'message' => 'Invalid Credentials for access-RAHASIA-1',
                    'status' => 'UNAUTHENTICATED',
                ],
            ], 401),
        ]);

        try {
            $this->client->exists('f1');
            $this->fail('GoogleDriveException tidak dilempar.');
        } catch (GoogleDriveException $e) {
            $message = $e->getMessage();
            $this->assertStringNotContainsString('access-RAHASIA-1', $message);
            $this->assertStringNotContainsString('access-SEGAR-RAHASIA', $message);
            $this->assertStringNotContainsString('Bearer', $message);
            $this->assertStringNotContainsString('refresh-RAHASIA-1', $message);
            $this->assertSame(401, $e->status());
        }

        // 1 refresh + 2 percobaan files
        Http::assertSentCount(3);
    }

    public function test_server_error_throws_sanitized_exception_and_is_not_found_false(): void
    {
        Http::fake([
            'https://www.googleapis.com/drive/v3/files*' => Http::response([
                'error' => [
                    'code' => 500,
                    'message' => 'Backend error with access-RAHASIA-1',
                    'status' => 'INTERNAL',
                ],
            ], 500),
        ]);

        try {
            $this->client->createFolder('Gagal');
            $this->fail('GoogleDriveException tidak dilempar.');
        } catch (GoogleDriveException $e) {
            $this->assertStringNotContainsString('access-RAHASIA-1', $e->getMessage());
            $this->assertStringNotContainsString('Bearer', $e->getMessage());
            $this->assertFalse($e->isNotFound());
            $this->assertSame(500, $e->status());
        }
    }

    public function test_not_found_error_is_distinguishable(): void
    {
        Http::fake([
            'https://www.googleapis.com/drive/v3/files/*' => Http::response([
                'error' => ['code' => 404, 'message' => 'File not found', 'status' => 'NOT_FOUND'],
            ], 404),
        ]);

        try {
            $this->client->rename('hilang', 'Nama');
            $this->fail('GoogleDriveException tidak dilempar.');
        } catch (GoogleDriveException $e) {
            $this->assertTrue($e->isNotFound());
            $this->assertSame(404, $e->status());
            $this->assertStringNotContainsString('access-RAHASIA-1', $e->getMessage());
        }
    }

    public function test_invalid_grant_during_automatic_refresh_throws_revoked_exception(): void
    {
        $this->connection->update(['access_token_expires_at' => now()->subMinute()]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400),
        ]);

        $this->expectException(GoogleDriveRevokedException::class);
        $this->expectExceptionMessageMatches('/hubungkan ulang/i');

        $this->client->createFolder('Gagal');
    }

    // ------------------------------------------------------------------ idempoten & rate limit & budget

    public function test_create_folder_and_upload_send_app_properties(): void
    {
        Http::fake([
            'https://www.googleapis.com/drive/v3/files*' => Http::response(['id' => 'folder-1'], 200),
        ]);

        $this->client->createFolder('Folder', null, ['logbook_key' => 'kunci-1']);

        Http::assertSent(fn (ClientRequest $r) => $r->method() === 'POST'
            && ($r['appProperties']['logbook_key'] ?? null) === 'kunci-1');

        Storage::fake('local');
        Storage::disk('local')->put('docs/a.txt', 'isi');
        Http::fake([
            'https://www.googleapis.com/upload/drive/v3/files*' => Http::response(['id' => 'file-1'], 200),
        ]);

        $this->client->upload('a.txt', 'folder-1', 'local', 'docs/a.txt', 'text/plain', ['logbook_key' => 'kunci-2']);

        Http::assertSent(function (ClientRequest $r) {
            if ($r->method() !== 'POST' || ! str_contains($r->url(), 'uploadType=multipart')) {
                return false;
            }

            $parts = collect($r->data())->keyBy('name');
            $meta = json_decode($parts['metadata']['contents'] ?? '{}', true);

            return ($meta['appProperties']['logbook_key'] ?? null) === 'kunci-2';
        });
    }

    public function test_find_by_logbook_key_queries_app_properties_and_returns_id(): void
    {
        Http::fake([
            'https://www.googleapis.com/drive/v3/files*' => Http::response([
                'files' => [['id' => 'file-adopsi']],
            ], 200),
        ]);

        $id = $this->client->findByLogbookKey('abc123');

        $this->assertSame('file-adopsi', $id);

        Http::assertSent(function (ClientRequest $r) {
            if ($r->method() !== 'GET') {
                return false;
            }

            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

            return ($q['q'] ?? null) === "appProperties has { key='logbook_key' and value='abc123' } and trashed=false"
                && ($q['fields'] ?? null) === 'files(id)';
        });
    }

    public function test_429_parses_retry_after_and_is_rate_limited_transient(): void
    {
        Http::fake([
            'https://www.googleapis.com/drive/v3/files*' => Http::response([
                'error' => [
                    'code' => 429,
                    'status' => 'RESOURCE_EXHAUSTED',
                    'errors' => [['reason' => 'rateLimitExceeded']],
                ],
            ], 429, ['Retry-After' => '120']),
        ]);

        try {
            $this->client->rename('f1', 'Nama');
            $this->fail('GoogleDriveException tidak dilempar.');
        } catch (GoogleDriveException $e) {
            $this->assertTrue($e->isRateLimited());
            $this->assertTrue($e->isTransient());
            $this->assertSame(120, $e->retryAfter());
            $this->assertStringNotContainsString('access-RAHASIA-1', $e->getMessage());
        }
    }

    public function test_403_user_rate_limit_reason_is_transient_but_other_403_is_terminal(): void
    {
        Http::fake([
            'https://www.googleapis.com/drive/v3/files*' => Http::sequence()
                ->push([
                    'error' => [
                        'code' => 403,
                        'status' => 'PERMISSION_DENIED',
                        'errors' => [['reason' => 'userRateLimitExceeded']],
                    ],
                ], 403)
                ->push([
                    'error' => [
                        'code' => 403,
                        'status' => 'PERMISSION_DENIED',
                        'errors' => [['reason' => 'forbidden']],
                    ],
                ], 403),
        ]);

        try {
            $this->client->rename('f1', 'Nama');
            $this->fail('GoogleDriveException tidak dilempar.');
        } catch (GoogleDriveException $e) {
            $this->assertTrue($e->isRateLimited());
            $this->assertTrue($e->isTransient());
            $this->assertSame('userRateLimitExceeded', $e->reason());
        }

        try {
            $this->client->rename('f1', 'Nama');
            $this->fail('GoogleDriveException tidak dilempar.');
        } catch (GoogleDriveException $e) {
            $this->assertFalse($e->isRateLimited());
            $this->assertFalse($e->isTransient());
            $this->assertFalse($e->isNotFound());
        }
    }

    public function test_connection_exception_is_wrapped_as_sanitized_google_drive_exception(): void
    {
        Http::fake(function () {
            throw new ConnectionException('putus dengan access-RAHASIA-1');
        });

        try {
            $this->client->exists('f1');
            $this->fail('GoogleDriveException tidak dilempar.');
        } catch (GoogleDriveException $e) {
            $this->assertStringContainsString('koneksi ke Google Drive', $e->getMessage());
            $this->assertStringNotContainsString('access-RAHASIA-1', $e->getMessage());
            $this->assertFalse($e->isNotFound());
        }
    }

    public function test_resumable_upload_9mb_uses_two_chunks_with_content_range_and_308(): void
    {
        Storage::fake('local');
        $size = 9 * 1024 * 1024;
        $chunk = 8 * 1024 * 1024;
        Storage::disk('local')->put('docs/nine.bin', str_repeat('d', $size));

        Http::fake([
            'https://www.googleapis.com/upload/drive/v3/files*' => Http::response('', 200, [
                'Location' => 'https://upload.example.test/session/nine',
            ]),
            'https://upload.example.test/session/nine' => Http::sequence()
                ->push('', 308, ['Range' => 'bytes=0-'.($chunk - 1)])
                ->push(['id' => 'file-nine'], 200),
        ]);

        $id = $this->client->upload('nine.bin', null, 'local', 'docs/nine.bin', 'application/octet-stream');

        $this->assertSame('file-nine', $id);

        $puts = collect(Http::recorded())
            ->filter(fn ($pair) => $pair[0]->method() === 'PUT')
            ->values();

        $this->assertCount(2, $puts);
        $this->assertTrue($puts[0][0]->hasHeader('Content-Range', 'bytes 0-'.($chunk - 1).'/'.$size));
        $this->assertTrue($puts[1][0]->hasHeader('Content-Range', 'bytes '.$chunk.'-'.($size - 1).'/'.$size));
    }

    public function test_budget_deadline_prevents_request_when_remaining_below_five_seconds(): void
    {
        $client = new GoogleDriveClient(
            $this->connection,
            app(GoogleDriveOAuth::class),
            microtime(true) + 4
        );

        Http::fake();

        try {
            $client->exists('f1');
            $this->fail('GoogleDriveBudgetExceededException tidak dilempar.');
        } catch (GoogleDriveBudgetExceededException $e) {
            $this->assertStringContainsString('anggaran waktu', $e->getMessage());
        }

        Http::assertNothingSent();
    }
}
