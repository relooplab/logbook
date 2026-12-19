<?php

namespace App\Services\GoogleDrive;

use App\Models\GoogleDriveConnection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Alur OAuth 2.0 Google (authorization code + PKCE S256) untuk backup Drive.
 *
 * - authorizationUrl() menyimpan state & code_verifier di session (sekali pakai).
 * - exchangeCode() menukar kode menjadi token, memvalidasi scope drive.file,
 *   refresh_token, dan membaca email Google (id_token atau userinfo).
 * - refresh() menyegarkan access token; `invalid_grant` -> GoogleDriveRevokedException.
 * - revoke() mencabut token; kegagalan diabaikan (log tanpa token).
 *
 * Token/kode tidak pernah masuk ke pesan exception maupun log.
 */
class GoogleDriveOAuth
{
    public const AUTH_ENDPOINT = 'https://accounts.google.com/o/oauth2/v2/auth';

    public const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';

    public const REVOKE_ENDPOINT = 'https://oauth2.googleapis.com/revoke';

    public const USERINFO_ENDPOINT = 'https://openidconnect.googleapis.com/v1/userinfo';

    public const DRIVE_FILE_SCOPE = 'https://www.googleapis.com/auth/drive.file';

    public const SCOPE = self::DRIVE_FILE_SCOPE.' openid email';

    private const SESSION_STATE = 'google_drive.oauth_state';

    private const SESSION_VERIFIER = 'google_drive.oauth_verifier';

    /**
     * Redirect URI: dari config, atau route callback bila kosong.
     */
    public function redirectUri(): string
    {
        $configured = config('services.google_drive.redirect');

        return filled($configured) ? (string) $configured : route('google-drive.callback');
    }

    /**
     * URL otorisasi Google; sekaligus menaruh state & PKCE verifier di session.
     */
    public function authorizationUrl(): string
    {
        $state = Str::random(48);
        $verifier = Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        session()->put(self::SESSION_STATE, $state);
        session()->put(self::SESSION_VERIFIER, $verifier);

        $query = http_build_query([
            'client_id' => (string) config('services.google_drive.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => self::SCOPE,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);

        return self::AUTH_ENDPOINT.'?'.$query;
    }

    /**
     * Cocokkan state sekali pakai; selalu mengonsumsi state & verifier.
     * Mengembalikan code_verifier bila state cocok, null bila tidak.
     */
    public function consumeAuthorization(?string $state): ?string
    {
        $expected = session()->pull(self::SESSION_STATE);
        $verifier = session()->pull(self::SESSION_VERIFIER);

        if (! is_string($state) || $state === ''
            || ! is_string($expected) || $expected === ''
            || ! hash_equals($expected, $state)) {
            return null;
        }

        return is_string($verifier) && $verifier !== '' ? $verifier : null;
    }

    /**
     * Tukar authorization code menjadi token + email Google.
     *
     * @return array{access_token: string, refresh_token: string, access_token_expires_at: \Illuminate\Support\Carbon, google_email: string, scope: string}
     *
     * @throws GoogleDriveException
     */
    public function exchangeCode(string $code, ?string $codeVerifier = null): array
    {
        $payload = [
            'code' => $code,
            'client_id' => (string) config('services.google_drive.client_id'),
            'client_secret' => (string) config('services.google_drive.client_secret'),
            'redirect_uri' => $this->redirectUri(),
            'grant_type' => 'authorization_code',
        ];

        if ($codeVerifier !== null && $codeVerifier !== '') {
            $payload['code_verifier'] = $codeVerifier;
        }

        $response = Http::asForm()->acceptJson()->timeout(30)->post(self::TOKEN_ENDPOINT, $payload);

        if ($response->failed()) {
            throw GoogleDriveException::fromResponse('Pertukaran kode OAuth Google', $response);
        }

        $scope = (string) $response->json('scope', '');
        $granted = preg_split('/\s+/', trim($scope)) ?: [];

        if (! in_array(self::DRIVE_FILE_SCOPE, $granted, true)) {
            throw new GoogleDriveException('Izin Google Drive (drive.file) tidak diberikan.');
        }

        $refreshToken = $response->json('refresh_token');
        if (! is_string($refreshToken) || $refreshToken === '') {
            throw new GoogleDriveException('Google tidak mengirim refresh token. Cabut akses aplikasi di akun Google lalu hubungkan ulang.');
        }

        $accessToken = $response->json('access_token');
        if (! is_string($accessToken) || $accessToken === '') {
            throw new GoogleDriveException('Google tidak mengirim access token.');
        }

        $email = $this->emailFromIdToken($response->json('id_token'));
        if ($email === null) {
            $email = $this->fetchUserinfoEmail($accessToken);
        }

        if ($email === null) {
            throw new GoogleDriveException('Email akun Google tidak dapat dibaca.');
        }

        $expiresIn = (int) ($response->json('expires_in') ?? 3600);

        return [
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'access_token_expires_at' => now()->addSeconds(max(0, $expiresIn - 60)),
            'google_email' => $email,
            'scope' => $scope,
        ];
    }

    /**
     * Segarkan access token koneksi; simpan access_token + expires_at (minus 60 dtk).
     *
     * @throws GoogleDriveRevokedException bila Google menjawab invalid_grant
     * @throws GoogleDriveException
     */
    public function refresh(GoogleDriveConnection $connection): GoogleDriveConnection
    {
        $refreshToken = $connection->refresh_token;

        if (! is_string($refreshToken) || $refreshToken === '') {
            throw new GoogleDriveRevokedException('Refresh token Google Drive tidak tersedia. Hubungkan ulang Google Drive.');
        }

        $response = Http::asForm()->acceptJson()->timeout(30)->post(self::TOKEN_ENDPOINT, [
            'client_id' => (string) config('services.google_drive.client_id'),
            'client_secret' => (string) config('services.google_drive.client_secret'),
            'refresh_token' => $refreshToken,
            'grant_type' => 'refresh_token',
        ]);

        if ($response->failed()) {
            if ($response->json('error') === 'invalid_grant') {
                throw new GoogleDriveRevokedException(
                    'Akses Google Drive sudah dicabut atau kedaluwarsa. Silakan hubungkan ulang.',
                    $response->status(),
                    'invalid_grant'
                );
            }

            throw GoogleDriveException::fromResponse('Penyegaran token Google Drive', $response);
        }

        $accessToken = $response->json('access_token');
        if (! is_string($accessToken) || $accessToken === '') {
            throw new GoogleDriveException('Google tidak mengirim access token saat penyegaran.');
        }

        $expiresIn = (int) ($response->json('expires_in') ?? 3600);

        $connection->access_token = $accessToken;
        $connection->access_token_expires_at = now()->addSeconds(max(0, $expiresIn - 60));

        $rotated = $response->json('refresh_token');
        if (is_string($rotated) && $rotated !== '') {
            $connection->refresh_token = $rotated;
        }

        $connection->save();

        return $connection;
    }

    /**
     * Cabut token di Google. Kegagalan diabaikan (best-effort) dan dicatat
     * tanpa menyertakan token.
     */
    public function revoke(?string $token): bool
    {
        $token = is_string($token) ? trim($token) : '';

        if ($token === '') {
            return false;
        }

        try {
            $response = Http::asForm()->acceptJson()->timeout(20)->post(self::REVOKE_ENDPOINT, [
                'token' => $token,
            ]);

            if ($response->failed()) {
                Log::warning('Google Drive: pencabutan akses gagal', ['status' => $response->status()]);

                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('Google Drive: pencabutan akses gagal', ['error' => get_class($e)]);

            return false;
        }
    }

    /**
     * Email dari payload JWT id_token (tanpa verifikasi tanda tangan: id_token
     * diterima langsung dari endpoint token Google via TLS).
     */
    private function emailFromIdToken(mixed $idToken): ?string
    {
        if (! is_string($idToken) || substr_count($idToken, '.') < 2) {
            return null;
        }

        $segments = explode('.', $idToken);
        $json = base64_decode(strtr($segments[1], '-_', '+/'), false);

        if ($json === false) {
            return null;
        }

        $payload = json_decode($json, true);
        $email = is_array($payload) ? ($payload['email'] ?? null) : null;

        return is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    /**
     * Fallback: baca email dari endpoint userinfo OpenID Connect.
     */
    private function fetchUserinfoEmail(string $accessToken): ?string
    {
        try {
            $response = Http::withToken($accessToken)->acceptJson()->timeout(30)->get(self::USERINFO_ENDPOINT);
        } catch (\Throwable) {
            return null;
        }

        if ($response->failed()) {
            return null;
        }

        $email = $response->json('email');

        return is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }
}
