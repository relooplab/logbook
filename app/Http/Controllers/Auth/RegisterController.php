<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * Registrasi mandiri mahasiswa & dosen.
 * - Mahasiswa: akun dibuat role 'mahasiswa' status ACTIVE.
 * - Dosen: akun dibuat role 'dosen' status ACTIVE.
 *
 * Perilaku verifikasi email dikontrol oleh system admin via setting
 * `institutions.email_verification_override` (null = Auto/ikuti SMTP,
 * true = Wajib, false = Tidak Wajib):
 *   - OFF (default): auto-verify + auto-login (perilaku lama).
 *   - ON:  email_verified_at = null, auto-login, lalu middleware
 *          EnsureEmailVerified mengarahkan ke halaman verifikasi.
 */
class RegisterController extends Controller
{
    public function showRegisterForm(): View
    {
        // Info bantuan untuk guest: email kontak admin default (global).
        return view('auth.register', [
            'adminContactEmail' => \App\Models\Institution::adminContactEmailFor(null),
        ]);
    }

    public function register(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
            'role' => ['required', 'in:mahasiswa,dosen'],
            // NIM/NIDN TIDAK dikumpulkan saat pendaftaran. Identitas diisi
            // setelah verifikasi email (via halaman profil) agar tidak "mengunci"
            // NIM/NIDN oleh akun yang belum terverifikasi / tak pernah dikonfirmasi.
        ]);

        $role = $validated['role'] ?? 'mahasiswa';
        $verificationRequired = Institution::emailVerificationRequiredNow();

        // Semua role langsung aktif (tanpa persetujuan admin).
        $registrationStatus = 'active';

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'nim' => null,
            'nidn' => null,
            'registration_status' => $registrationStatus,
            // Jika verifikasi email wajib, biarkan null agar user dipaksa
            // verifikasi sebelum bisa masuk fitur aplikasi.
            'email_verified_at' => $verificationRequired ? null : now(),
        ]);
        $user->syncRoles([$role]);

        // Login otomatis setelah registrasi (juga untuk kasus verifikasi wajib,
        // karena middleware akan mengarahkan ke halaman notice).
        auth()->login($user);

        // Kirim email verifikasi saat wajib. Aman dipanggil walau setting
        // berubah di tengah jalan — method ini no-op jika sudah verified.
        if ($verificationRequired && ! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        } else {
            // Tanpa verifikasi, akun langsung aktif: kirim email selamat datang sekarang.
            // (Bila verifikasi wajib, email ini dikirim setelah verifikasi berhasil.)
            $user->sendWelcomeNotification();
        }

        // Mahasiswa: langsung ke dashboard (isi profil & pilih dosen).
        // Dosen: langsung ke halaman afiliasi (wajib isi semua) sebelum fitur lain.
        if ($role === 'dosen') {
            return redirect()->route('profile.affiliation')
                ->with('success', 'Registrasi berhasil. Lengkapi afiliasi institusi Anda terlebih dahulu.');
        }

        return redirect()->route('dashboard')
            ->with('success', 'Registrasi berhasil. Selamat datang!');
    }

}