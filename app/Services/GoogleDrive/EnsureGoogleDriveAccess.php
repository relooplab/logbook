<?php

namespace App\Services\GoogleDrive;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Gerbang route Google Drive, dijalankan berurutan sebelum middleware lain:
 * 1. Fitur nonaktif (kredensial OAuth kosong) -> 404 untuk SEMUA orang,
 *    termasuk tamu, agar keberadaan fitur tidak terungkap.
 * 2. Tamu -> redirect ke halaman login.
 * 3. Role selain mahasiswa/dosen -> 403.
 *
 * Sengaja tidak memakai alias `auth` di route: middleware `auth` termasuk
 * daftar prioritas Laravel sehingga akan berjalan lebih dulu daripada cek
 * fitur dan mengubah 404 menjadi redirect login.
 */
class EnsureGoogleDriveAccess
{
    public function handle(Request $request, Closure $next): SymfonyResponse
    {
        if (! GoogleDriveFeature::enabled()) {
            abort(404);
        }

        $user = $request->user();

        if ($user === null) {
            return redirect()->guest(route('login'));
        }

        if (! GoogleDriveFeature::allowsUser($user)) {
            abort(403);
        }

        return $next($request);
    }
}
