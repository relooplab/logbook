<?php

namespace App\Services\GoogleDrive;

use App\Models\GoogleDriveConnection;
use Closure;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Klien Google Drive API v3 berbasis `Http::` (tanpa dependensi baru).
 *
 * Semua request memakai bearer access token; token disegarkan otomatis bila
 * kedaluwarsa atau bila respons 401 (retry sekali). Semua kegagalan HTTP
 * dilempar sebagai GoogleDriveException yang pesannya tidak memuat token.
 */
class GoogleDriveClient
{
    public const API_BASE = 'https://www.googleapis.com/drive/v3/files';

    public const UPLOAD_BASE = 'https://www.googleapis.com/upload/drive/v3/files';

    public const FOLDER_MIME = 'application/vnd.google-apps.folder';

    /** Batas multipart vs resumable: 5 MB. */
    public const MULTIPART_LIMIT = 5 * 1024 * 1024;

    public const API_TIMEOUT = 60;

    public const TRANSFER_TIMEOUT = 300;

    private GoogleDriveOAuth $oauth;

    public function __construct(
        private GoogleDriveConnection $connection,
        ?GoogleDriveOAuth $oauth = null,
    ) {
        $this->oauth = $oauth ?? app(GoogleDriveOAuth::class);
    }

    /**
     * Buat folder baru; mengembalikan ID folder Drive.
     */
    public function createFolder(string $name, ?string $parentId = null): string
    {
        $payload = [
            'name' => $name,
            'mimeType' => self::FOLDER_MIME,
        ];

        if ($parentId !== null && $parentId !== '') {
            $payload['parents'] = [$parentId];
        }

        $response = $this->send('Membuat folder Google Drive', fn (string $token) => Http::withToken($token)
            ->acceptJson()
            ->timeout(self::API_TIMEOUT)
            ->post(self::API_BASE.'?fields=id', $payload));

        return $this->requireId($response, 'folder');
    }

    /**
     * Ganti nama berkas/folder Drive.
     */
    public function rename(string $id, string $name): void
    {
        $this->send('Mengganti nama item Google Drive', fn (string $token) => Http::withToken($token)
            ->acceptJson()
            ->timeout(self::API_TIMEOUT)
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
            ->timeout(self::API_TIMEOUT)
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
                ->timeout(self::API_TIMEOUT)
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
     * <= 5 MB: multipart; > 5 MB: resumable (stream dari Storage).
     */
    public function upload(string $name, ?string $parentId, string $disk, string $path, string $mime): string
    {
        $metadata = ['name' => $name];

        if ($parentId !== null && $parentId !== '') {
            $metadata['parents'] = [$parentId];
        }

        if ($this->size($disk, $path) <= self::MULTIPART_LIMIT) {
            $response = $this->send('Mengunggah berkas ke Google Drive', function (string $token) use ($metadata, $disk, $path, $mime, $name) {
                $stream = $this->openStream($disk, $path);

                try {
                    return Http::withToken($token)
                        ->timeout(self::TRANSFER_TIMEOUT)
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

        // Resumable: mulai sesi unggah lalu kirim isi berkas sebagai stream.
        $response = $this->send('Mengunggah berkas ke Google Drive', function (string $token) use ($metadata, $disk, $path, $mime) {
            $size = $this->size($disk, $path);

            $init = Http::withToken($token)
                ->acceptJson()
                ->timeout(self::API_TIMEOUT)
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

            return $this->putStream($token, $location, $disk, $path, $mime, $size);
        });

        return $this->requireId($response, 'berkas');
    }

    /**
     * Ganti isi berkas Drive yang sudah ada (ID tetap).
     * <= 5 MB: uploadType=media; > 5 MB: resumable (stream).
     */
    public function updateContent(string $id, string $disk, string $path, string $mime): void
    {
        $url = self::UPLOAD_BASE.'/'.rawurlencode($id);

        if ($this->size($disk, $path) <= self::MULTIPART_LIMIT) {
            $this->send('Memperbarui isi berkas Google Drive', function (string $token) use ($url, $disk, $path, $mime) {
                $stream = $this->openStream($disk, $path);

                try {
                    return Http::withToken($token)
                        ->timeout(self::TRANSFER_TIMEOUT)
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

        $this->send('Memperbarui isi berkas Google Drive', function (string $token) use ($url, $disk, $path, $mime) {
            $size = $this->size($disk, $path);

            $init = Http::withToken($token)
                ->acceptJson()
                ->timeout(self::API_TIMEOUT)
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

            return $this->putStream($token, $location, $disk, $path, $mime, $size);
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
        $this->ensureAccessToken();

        $response = $make((string) $this->connection->access_token);

        if ($response->status() === 401) {
            $this->oauth->refresh($this->connection);
            $response = $make((string) $this->connection->access_token);
        }

        if ($response->failed()) {
            throw GoogleDriveException::fromResponse($context, $response);
        }

        return $response;
    }

    /**
     * Kirim isi berkas sebagai stream ke URL sesi resumable.
     */
    private function putStream(string $token, string $location, string $disk, string $path, string $mime, int $size): Response
    {
        $stream = $this->openStream($disk, $path);

        try {
            return Http::withToken($token)
                ->timeout(self::TRANSFER_TIMEOUT)
                ->withHeaders(['Content-Length' => (string) $size])
                ->withBody($stream, $mime)
                ->put($location);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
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
