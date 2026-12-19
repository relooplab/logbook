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
        protected ?string $reason = null,
        protected ?int $retryAfter = null,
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
        $reason = null;

        try {
            $error = $response->json('error');
            if (is_string($error)) {
                $errorCode = $error;
            } elseif (is_array($error)) {
                $candidate = $error['status'] ?? $error['code'] ?? null;
                if (is_scalar($candidate)) {
                    $errorCode = (string) $candidate;
                }

                $reasonCandidate = $error['errors'][0]['reason'] ?? $error['reason'] ?? null;
                if (is_scalar($reasonCandidate)) {
                    $reason = (string) $reasonCandidate;
                }
            }
        } catch (\Throwable) {
            // Body bukan JSON / tidak bisa dibaca — abaikan.
        }

        if ($errorCode !== null) {
            $errorCode = preg_replace('/[^A-Za-z0-9_]/', '', $errorCode) ?: null;
            $errorCode = substr((string) $errorCode, 0, 60);
        }

        if ($reason !== null) {
            $reason = preg_replace('/[^A-Za-z0-9_]/', '', $reason) ?: null;
            $reason = substr((string) $reason, 0, 60);
        }

        $retryAfter = null;
        $header = $response->header('Retry-After');
        if (is_string($header) && trim($header) !== '') {
            $header = trim($header);
            if (ctype_digit($header)) {
                $retryAfter = max(0, (int) $header);
            } else {
                $timestamp = strtotime($header);
                if ($timestamp !== false) {
                    $retryAfter = max(0, $timestamp - time());
                }
            }
        }

        $detail = $errorCode ?? $reason;

        $message = sprintf(
            '%s gagal (HTTP %d%s).',
            $context,
            $status,
            $detail ? ', '.$detail : ''
        );

        return new static($message, $status, $errorCode, $reason, $retryAfter);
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
     * Alasan error Google (mis. userRateLimitExceeded) bila ada.
     */
    public function reason(): ?string
    {
        return $this->reason;
    }

    /**
     * Detik dari header Retry-After bila ada.
     */
    public function retryAfter(): ?int
    {
        return $this->retryAfter;
    }

    /**
     * Apakah kegagalan adalah 404 (berkas/folder tidak ditemukan).
     */
    public function isNotFound(): bool
    {
        return $this->status === 404;
    }

    /**
     * 429 atau 403 dengan alasan kuota/rate limit.
     */
    public function isRateLimited(): bool
    {
        if ($this->status === 429) {
            return true;
        }

        return $this->status === 403
            && in_array($this->reason, ['userRateLimitExceeded', 'rateLimitExceeded'], true);
    }

    /**
     * Kegagalan sementara yang sebaiknya diulang dengan jeda.
     */
    public function isTransient(): bool
    {
        return $this->isRateLimited()
            || ($this->status !== null && $this->status >= 500 && $this->status <= 599);
    }
}
