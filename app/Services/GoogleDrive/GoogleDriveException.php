<?php

namespace App\Services\GoogleDrive;

use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * Kegagalan saat berkomunikasi dengan Google (OAuth / Drive API).
 *
 * Pesan TIDAK PERNAH memuat token, kode otorisasi, isi header Authorization,
 * maupun body respons mentah — hanya konteks operasi + status HTTP + kode
 * error Google yang sudah dibersihkan.
 */
class GoogleDriveException extends RuntimeException
{
    public function __construct(
        string $message,
        protected ?int $status = null,
        protected ?string $errorCode = null,
    ) {
        parent::__construct($message);
    }

    /**
     * Bangun exception dari respons HTTP yang gagal.
     */
    public static function fromResponse(string $context, Response $response): static
    {
        $status = $response->status();
        $errorCode = null;

        try {
            $error = $response->json('error');
            if (is_string($error)) {
                $errorCode = $error;
            } elseif (is_array($error)) {
                $candidate = $error['status'] ?? $error['code'] ?? null;
                if (is_scalar($candidate)) {
                    $errorCode = (string) $candidate;
                }
            }
        } catch (\Throwable) {
            // Body bukan JSON / tidak bisa dibaca — abaikan.
        }

        if ($errorCode !== null) {
            $errorCode = preg_replace('/[^A-Za-z0-9_]/', '', $errorCode) ?: null;
            $errorCode = substr((string) $errorCode, 0, 60);
        }

        $message = sprintf(
            '%s gagal (HTTP %d%s).',
            $context,
            $status,
            $errorCode ? ', '.$errorCode : ''
        );

        return new static($message, $status, $errorCode);
    }

    /**
     * Status HTTP respons (null bila kegagalan bukan dari respons HTTP).
     */
    public function status(): ?int
    {
        return $this->status;
    }

    /**
     * Kode error Google (mis. NOT_FOUND, invalid_grant) bila ada.
     */
    public function errorCode(): ?string
    {
        return $this->errorCode;
    }

    /**
     * Apakah kegagalan adalah 404 (berkas/folder tidak ditemukan).
     */
    public function isNotFound(): bool
    {
        return $this->status === 404;
    }
}
