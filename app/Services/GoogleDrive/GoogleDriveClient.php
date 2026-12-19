<?php

namespace App\Services\GoogleDrive;

use App\Models\GoogleDriveConnection;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Klien Google Drive API v3 berbasis `Http::` (tanpa dependensi baru).
 *
 * Semua request memakai bearer access token; token disegarkan otomatis bila
 * kedaluwarsa atau bila respons 401 (retry sekali). Semua kegagalan HTTP
 * dilempar sebagai GoogleDriveException yang pesannya tidak memuat token.
 *
 * Bila klien diberi deadline (unix timestamp), tiap request dibatasi timeout
 * = min(default, sisa anggaran + 20 dtk, 80 dtk - elapsed) dan request baru
 * tidak dimulai bila sisa anggaran < 5 dtk.
 */
class GoogleDriveClient
{
    public const API_BASE = 'https://www.googleapis.com/drive/v3/files';

    public const UPLOAD_BASE = 'https://www.googleapis.com/upload/drive/v3/files';

    public const FOLDER_MIME = 'application/vnd.google-apps.folder';

    /** Batas multipart vs resumable: 5 MB. */
    public const MULTIPART_LIMIT = 5 * 1024 * 1024;

    /** Ukuran chunk resumable: 8 MB (kelipatan 256 KiB). */
    public const CHUNK_SIZE = 8 * 1024 * 1024;

    public const API_TIMEOUT = 60;

    public const TRANSFER_TIMEOUT = 300;

    public const BUDGET_MARGIN_SECONDS = 20;

    public const WORKER_LIMIT_SECONDS = 80;

    public const MIN_REMAINING_SECONDS = 5;

    private GoogleDriveOAuth $oauth;

    private ?float $deadlineAt;

    private float $startedAt;

    public function __construct(
        private GoogleDriveConnection $connection,
        ?GoogleDriveOAuth $oauth = null,
        ?float $deadline = null,
    ) {
        $this->oauth = $oauth ?? app(GoogleDriveOAuth::class);
        $this->deadlineAt = $deadline;
        $this->startedAt = microtime(true);
    }

    /**
     * Buat folder baru; mengembalikan ID folder Drive.
     *
     * @param  array<string, string>  $appProperties
     */
    public function createFolder(string $name, ?string $parentId = null, array $appProperties = []): string
    {
        $payload = [
            'name' => $name,
            'mimeType' => self::FOLDER_MIME,
        ];

        if ($parentId !== null && $parentId !== '') {
            $payload['parents'] = [$parentId];
        }

        if ($appProperties !== []) {
            $payload['appProperties'] = $appProperties;
        }

        $response = $this->send('Membuat folder Google Drive', fn (string $token) => Http::withToken($token)
            ->acceptJson()
            ->timeout($this->timeoutFor(self::API_TIMEOUT))
            ->post(self::API_BASE.'?fields=id', $payload));

        return $this->requireId($response, 'folder');
    }

    /**
     * Cari berkas/folder Drive berdasarkan appProperties.logbook_key.
     */
    public function findByLogbookKey(string $logbookKey): ?string
    {
        $escaped = str_replace(['\\', "'"], ['\\\\', "\\'"], $logbookKey);
        $q = "appProperties has { key='logbook_key' and value='".$escaped."' } and trashed=false";

        $query = http_build_query([
            'q' => $q,
            'fields' => 'files(id)',
            'spaces' => 'drive',
        ], '', '&', PHP_QUERY_RFC3986);

        $response = $this->send('Mencari berkas Google Drive', fn (string $token) => Http::withToken($token)
            ->acceptJson()
            ->timeout($this->timeoutFor(self::API_TIMEOUT))
            ->get(self::API_BASE.'?'.$query));

        $files = $response->json('files');
        if (! is_array($files)) {
            return null;
        }

        foreach ($files as $file) {
            $id = is_array($file) ? ($file['id'] ?? null) : null;
            if (is_string($id) && $id !== '') {
                return $id;
            }
        }

        return null;
    }

    /**
     * Ganti nama berkas/folder Drive.
     */
    public function rename(string $id, string $name): void
    {
        $this->send('Mengganti nama item Google Drive', fn (string $token) => Http::withToken($token)
            ->acceptJson()
            ->timeout($this->timeoutFor(self::API_TIMEOUT))
            ->patch(self::API_BASE.'/'.rawurlencode($id).'?fields=id', ['name' => $name]));
    }

    /**
     * Pindahkan berkas/folder ke parent lain (addParents/removeParents).
     */
    public function move(string $id, string $newParentId, string $oldParentId): void
    {
        $query = http_build_query([
            'addParents' => $newParentId,
            'removeParents' => $oldParentId,
            'fields' => 'id',
        ], '', '&', PHP_QUERY_RFC3986);

        $this->send('Memindahkan item Google Drive', fn (string $token) => Http::withToken($token)
            ->acceptJson()
            ->timeout($this->timeoutFor(self::API_TIMEOUT))
            ->withBody('{}', 'application/json')
            ->patch(self::API_BASE.'/'.rawurlencode($id).'?'.$query));
    }

    /**
     * Apakah item masih ada dan tidak di tempat sampah? 404/trashed -> false.
     */
    public function exists(string $id): bool
    {
        try {
            $response = $this->send('Memeriksa item Google Drive', fn (string $token) => Http::withToken($token)
                ->acceptJson()
                ->timeout($this->timeoutFor(self::API_TIMEOUT))
                ->get(self::API_BASE.'/'.rawurlencode($id), ['fields' => 'id,trashed']));
        } catch (GoogleDriveException $e) {
            if ($e->isNotFound()) {
                return false;
            }

            throw $e;
        }

        return ! (bool) $response->json('trashed', false);
    }

    /**
     * Unggah berkas baru; mengembalikan ID berkas Drive.
     * <= 5 MB: multipart; > 5 MB: resumable chunked (stream dari Storage).
     *
     * @param  array<string, string>  $appProperties
     */
    public function upload(string $name, ?string $parentId, string $disk, string $path, string $mime, array $appProperties = []): string
    {
        $metadata = ['name' => $name];

        if ($parentId !== null && $parentId !== '') {
            $metadata['parents'] = [$parentId];
        }

        if ($appProperties !== []) {
            $metadata['appProperties'] = $appProperties;
        }

        $size = $this->size($disk, $path);

        if ($size <= self::MULTIPART_LIMIT) {
            $response = $this->send('Mengunggah berkas ke Google Drive', function (string $token) use ($metadata, $disk, $path, $mime, $name) {
                $stream = $this->openStream($disk, $path);

                try {
                    return Http::withToken($token)
                        ->timeout($this->timeoutFor(self::TRANSFER_TIMEOUT))
                        ->attach('metadata', json_encode($metadata, JSON_THROW_ON_ERROR), 'metadata.json', ['Content-Type' => 'application/json'])
                        ->attach('file', $stream, $name, ['Content-Type' => $mime])
                        ->post(self::UPLOAD_BASE.'?uploadType=multipart&fields=id');
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
            });

            return $this->requireId($response, 'berkas');
        }

        // Resumable: mulai sesi unggah lalu kirim isi berkas per chunk.
        $response = $this->send('Mengunggah berkas ke Google Drive', function (string $token) use ($metadata, $disk, $path, $mime, $size) {
            $init = Http::withToken($token)
                ->acceptJson()
                ->timeout($this->timeoutFor(self::API_TIMEOUT))
                ->withHeaders([
                    'X-Upload-Content-Type' => $mime,
                    'X-Upload-Content-Length' => (string) $size,
                ])
                ->post(self::UPLOAD_BASE.'?uploadType=resumable&fields=id', $metadata);

            if ($init->failed()) {
                return $init;
            }

            $location = $init->header('Location');
            if (! is_string($location) || $location === '') {
                throw new GoogleDriveException('Google Drive tidak mengembalikan URL unggah resumable.');
            }

            return $this->putChunks($token, $location, $disk, $path, $mime, $size, 'Mengunggah berkas ke Google Drive');
        });

        return $this->requireId($response, 'berkas');
    }

    /**
     * Ganti isi berkas Drive yang sudah ada (ID tetap).
     * <= 5 MB: uploadType=media; > 5 MB: resumable chunked.
     */
    public function updateContent(string $id, string $disk, string $path, string $mime): void
    {
        $url = self::UPLOAD_BASE.'/'.rawurlencode($id);
        $size = $this->size($disk, $path);

        if ($size <= self::MULTIPART_LIMIT) {
            $this->send('Memperbarui isi berkas Google Drive', function (string $token) use ($url, $disk, $path, $mime) {
                $stream = $this->openStream($disk, $path);

                try {
                    return Http::withToken($token)
                        ->timeout($this->timeoutFor(self::TRANSFER_TIMEOUT))
                        ->withBody($stream, $mime)
                        ->patch($url.'?uploadType=media&fields=id');
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
            });

            return;
        }

        $this->send('Memperbarui isi berkas Google Drive', function (string $token) use ($url, $disk, $path, $mime, $size) {
            $init = Http::withToken($token)
                ->acceptJson()
                ->timeout($this->timeoutFor(self::API_TIMEOUT))
                ->withHeaders([
                    'X-Upload-Content-Type' => $mime,
                    'X-Upload-Content-Length' => (string) $size,
                ])
                ->withBody('{}', 'application/json')
                ->patch($url.'?uploadType=resumable&fields=id');

            if ($init->failed()) {
                return $init;
            }

            $location = $init->header('Location');
            if (! is_string($location) || $location === '') {
                throw new GoogleDriveException('Google Drive tidak mengembalikan URL unggah resumable.');
            }

            return $this->putChunks($token, $location, $disk, $path, $mime, $size, 'Memperbarui isi berkas Google Drive');
        });
    }

    /**
     * Pastikan access token masih berlaku; token yang kedaluwarsa disegarkan.
     */
    private function ensureAccessToken(): void
    {
        if (! $this->connection->accessTokenValid()) {
            $this->oauth->refresh($this->connection);
        }
    }

    /**
     * Jalankan request dengan bearer token; pada 401 segarkan token lalu
     * coba sekali lagi. Kegagalan lain -> GoogleDriveException.
     *
     * @param  Closure(string): Response  $make
     */
    private function send(string $context, Closure $make): Response
    {
        $this->assertTimeAvailable($context);
        $this->ensureAccessToken();

        $response = $this->sendRequest($context, fn () => $make((string) $this->connection->access_token));

        if ($response->status() === 401) {
            $this->assertTimeAvailable($context);
            $this->oauth->refresh($this->connection);
            $response = $this->sendRequest($context, fn () => $make((string) $this->connection->access_token));
        }

        if ($response->failed()) {
            throw GoogleDriveException::fromResponse($context, $response);
        }

        return $response;
    }

    /**
     * @param  Closure(): Response  $make
     */
    private function sendRequest(string $context, Closure $make): Response
    {
        try {
            return $make();
        } catch (ConnectionException|RequestException $e) {
            throw new GoogleDriveException($context.' gagal: koneksi ke Google Drive bermasalah.');
        }
    }

    /**
     * Kirim isi berkas per chunk ke URL sesi resumable (Content-Range).
     * 308 -> lanjut chunk berikutnya; 200/201 -> selesai. Deadline dicek
     * antar-chunk; bila habis -> GoogleDriveBudgetExceededException.
     */
    private function putChunks(string &$token, string $location, string $disk, string $path, string $mime, int $size, string $context): Response
    {
        $stream = $this->openStream($disk, $path);
        $offset = 0;

        try {
            while ($offset < $size) {
                $this->assertTimeAvailable($context);

                $length = min(self::CHUNK_SIZE, $size - $offset);
                $chunk = $this->readExact($stream, $length);

                if ($chunk === '') {
                    throw new GoogleDriveException('Berkas sumber tidak dapat dibaca dari storage.');
                }

                $end = $offset + strlen($chunk) - 1;
                $response = $this->putChunkWithAuth($token, $location, $chunk, $offset, $end, $size, $mime, $context);
                $status = $response->status();

                if ($status === 308) {
                    $next = $this->nextOffsetFromRange($response->header('Range'), $offset + strlen($chunk));
                    $offset = $next > $offset ? $next : $offset + strlen($chunk);

                    continue;
                }

                if ($status === 200 || $status === 201) {
                    return $response;
                }

                if ($response->failed()) {
                    throw GoogleDriveException::fromResponse($context, $response);
                }

                return $response;
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        throw new GoogleDriveException('Google Drive tidak menyelesaikan unggahan resumable.');
    }

    /**
     * @param  string  $token  diperbarui bila refresh 401
     */
    private function putChunkWithAuth(string &$token, string $location, string $chunk, int $start, int $end, int $size, string $mime, string $context): Response
    {
        $response = null;

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->assertTimeAvailable($context);

            $response = $this->sendRequest($context, fn () => Http::withToken($token)
                ->timeout($this->timeoutFor(self::TRANSFER_TIMEOUT))
                ->withHeaders([
                    'Content-Length' => (string) strlen($chunk),
                    'Content-Range' => 'bytes '.$start.'-'.$end.'/'.$size,
                ])
                ->withBody($chunk, $mime)
                ->put($location));

            if ($response->status() === 401 && $attempt === 0) {
                $this->assertTimeAvailable($context);
                $this->oauth->refresh($this->connection);
                $token = (string) $this->connection->access_token;

                continue;
            }

            return $response;
        }

        return $response;
    }

    private function nextOffsetFromRange(?string $range, int $fallback): int
    {
        if (is_string($range) && preg_match('/bytes=(\d+)-(\d+)/i', $range, $matches)) {
            return ((int) $matches[2]) + 1;
        }

        return $fallback;
    }

    /**
     * @return resource
     */
    private function readExact($stream, int $length): string
    {
        $data = '';

        while (strlen($data) < $length && ! feof($stream)) {
            $part = fread($stream, $length - strlen($data));

            if ($part === false) {
                break;
            }

            if ($part === '') {
                if (feof($stream)) {
                    break;
                }

                continue;
            }

            $data .= $part;
        }

        return $data;
    }

    /**
     * Timeout request: min(default, sisa anggaran + 20 dtk, 80 dtk - elapsed).
     */
    private function timeoutFor(int $default): int
    {
        if ($this->deadlineAt === null) {
            return $default;
        }

        $now = microtime(true);
        $remaining = $this->deadlineAt - $now;
        $elapsed = $now - $this->startedAt;

        $limit = min(
            (float) $default,
            $remaining + self::BUDGET_MARGIN_SECONDS,
            self::WORKER_LIMIT_SECONDS - $elapsed
        );

        return max(1, (int) floor($limit));
    }

    private function assertTimeAvailable(string $context): void
    {
        if ($this->deadlineAt === null) {
            return;
        }

        if (($this->deadlineAt - microtime(true)) < self::MIN_REMAINING_SECONDS) {
            throw new GoogleDriveBudgetExceededException($context.' dihentikan: anggaran waktu sinkronisasi habis.');
        }
    }

    private function size(string $disk, string $path): int
    {
        return (int) Storage::disk($disk)->size($path);
    }

    /**
     * @return resource
     */
    private function openStream(string $disk, string $path)
    {
        $stream = Storage::disk($disk)->readStream($path);

        if (! is_resource($stream)) {
            throw new GoogleDriveException('Berkas sumber tidak dapat dibaca dari storage.');
        }

        return $stream;
    }

    private function requireId(Response $response, string $label): string
    {
        $id = $response->json('id');

        if (! is_string($id) || $id === '') {
            throw new GoogleDriveException('Google Drive tidak mengembalikan ID '.$label.'.');
        }

        return $id;
    }
}
