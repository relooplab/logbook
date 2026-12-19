<?php

namespace App\Http\Controllers;

use App\Models\GoogleDriveConnection;
use App\Models\User;
use App\Services\GoogleDrive\GoogleDriveException;
use App\Services\GoogleDrive\GoogleDriveFeature;
use App\Services\GoogleDrive\GoogleDriveOAuth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * OAuth Google Drive: Hubungkan, callback, Putuskan.
 * Hanya mahasiswa & dosen, hanya bila fitur aktif (config terisi).
 */
class GoogleDriveController extends Controller
{
    /**
     * Mulai alur OAuth: arahkan user ke halaman izin Google.
     */
    public function connect(Request $request, GoogleDriveOAuth $oauth): RedirectResponse
    {
        $this->authorizeUser($request->user());

        return redirect()->away($oauth->authorizationUrl());
    }

    /**
     * Terima callback Google: validasi state sekali pakai, tukar kode,
     * simpan/ganti koneksi, lalu kembali ke profil.
     */
    public function callback(Request $request, GoogleDriveOAuth $oauth): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeUser($user);

        $state = $request->query('state');
        $error = $request->query('error');

        if (is_string($error) && $error !== '') {
            // Konsumsi state/verifier agar tidak bisa dipakai ulang.
            $oauth->consumeAuthorization(is_string($state) ? $state : null);

            $message = $error === 'access_denied'
                ? 'Akses Google Drive dibatalkan. Akun Google tidak dihubungkan.'
                : 'Penghubungan Google Drive gagal. Silakan coba lagi.';

            return redirect()->route('profile.index')->with('error', $message);
        }

        $code = $request->query('code');
        $verifier = $oauth->consumeAuthorization(is_string($state) ? $state : null);

        if ($verifier === null) {
            return redirect()->route('profile.index')
                ->with('error', 'Sesi penghubungan Google Drive tidak valid atau sudah kedaluwarsa. Silakan coba lagi.');
        }

        if (! is_string($code) || $code === '') {
            return redirect()->route('profile.index')
                ->with('error', 'Kode otorisasi Google tidak ditemukan. Silakan coba lagi.');
        }

        try {
            $tokens = $oauth->exchangeCode($code, $verifier);
        } catch (GoogleDriveException $e) {
            Log::warning('Google Drive: gagal menghubungkan koneksi', [
                'user_id' => $user->id,
                'reason' => $e->getMessage(),
            ]);

            return redirect()->route('profile.index')
                ->with('error', 'Gagal menghubungkan Google Drive. Silakan coba lagi.');
        }

        $existing = $user->googleDriveConnection;
        $previousEmail = $existing?->google_email;

        $connection = $existing ?? new GoogleDriveConnection(['user_id' => $user->id]);
        $connection->fill([
            'google_email' => $tokens['google_email'],
            'refresh_token' => $tokens['refresh_token'],
            'access_token' => $tokens['access_token'],
            'access_token_expires_at' => $tokens['access_token_expires_at'],
            'status' => GoogleDriveConnection::STATUS_ACTIVE,
            'last_error' => null,
        ]);

        // Ganti akun Google -> folder akar lama tidak berlaku lagi.
        if ($existing !== null && $previousEmail !== $tokens['google_email']) {
            $connection->root_folder_id = null;
        }

        $connection->save();

        $this->afterConnected($connection);

        return redirect()->route('profile.index')
            ->with('success', 'Google Drive berhasil dihubungkan dengan akun '.$connection->google_email.'.');
    }

    /**
     * Putuskan koneksi: revoke token (best-effort), hapus koneksi + peta item.
     * Berkas di Google Drive tidak dihapus.
     */
    public function disconnect(Request $request, GoogleDriveOAuth $oauth): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeUser($user);

        $connection = $user->googleDriveConnection;

        if ($connection === null) {
            return redirect()->route('profile.index')->with('info', 'Google Drive belum terhubung.');
        }

        $refreshToken = null;
        try {
            $refreshToken = $connection->refresh_token;
        } catch (\Throwable) {
            // Token tidak bisa didekripsi — tetap lanjut hapus koneksi.
        }

        $oauth->revoke($refreshToken);

        $connection->delete();

        return redirect()->route('profile.index')
            ->with('success', 'Google Drive berhasil diputuskan. Salinan berkas di Google Drive tidak dihapus.');
    }

    /**
     * Titik ekstensi G2: dipanggil setelah koneksi tersimpan (mis. untuk
     * memicu sinkronisasi penuh / dispatch job). Sengaja kosong di G1.
     */
    protected function afterConnected(GoogleDriveConnection $connection): void
    {
        // G2: dispatch SyncGoogleDrive / event GoogleDriveConnected di sini.
    }

    /**
     * Fitur aktif (404) dan hanya untuk mahasiswa/dosen (403).
     */
    private function authorizeUser(?User $user): void
    {
        abort_unless(GoogleDriveFeature::enabled(), 404);
        abort_unless(GoogleDriveFeature::allowsUser($user), 403);
    }
}
