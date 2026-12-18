<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan dasar untuk seluruh respons aplikasi.
 *
 * Header yang sudah diset oleh respons (mis. respons berkas unggahan dari
 * UploadedFileSafety) tidak ditimpa.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $defaults = [
            // Browser tidak boleh menebak jenis isi (mencegah berkas teks/gambar
            // diperlakukan sebagai HTML/JS).
            'X-Content-Type-Options' => 'nosniff',
            // Halaman aplikasi hanya boleh dibingkai oleh origin sendiri (clickjacking).
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ];

        foreach ($defaults as $name => $value) {
            if (! $headers->has($name)) {
                $headers->set($name, $value);
            }
        }

        if (! $headers->has('Strict-Transport-Security') && $this->servedOverHttps($request)) {
            // Tanpa includeSubDomains/preload: subdomain lain di luar aplikasi tidak ikut terkunci.
            $headers->set('Strict-Transport-Security', 'max-age=15552000');
        }

        return $response;
    }

    /**
     * HTTPS langsung, atau aplikasi produksi yang APP_URL-nya https (TLS
     * diterminasi di reverse proxy/Cloudflare sehingga request internal http).
     */
    private function servedOverHttps(Request $request): bool
    {
        if ($request->isSecure()) {
            return true;
        }

        return app()->environment('production')
            && str_starts_with((string) config('app.url'), 'https://');
    }
}
