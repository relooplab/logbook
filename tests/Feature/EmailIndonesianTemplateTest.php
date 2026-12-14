<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\VerifyEmail;
use App\Notifications\WelcomeNotification;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Semua email memakai teks Bahasa Indonesia, termasuk bagian bawaan
 * template Laravel (salam penutup, teks cadangan tombol, footer) dan
 * email reset kata sandi.
 */
class EmailIndonesianTemplateTest extends TestCase
{
    use DatabaseTransactions;

    private const ENGLISH = ['Regards,', "If you're having trouble", 'All rights reserved', 'Hello!', 'Reset Password Notification', 'You are receiving this email'];

    private function user(): User
    {
        Role::firstOrCreate(['name' => 'mahasiswa', 'guard_name' => 'web']);
        $u = User::create([
            'name' => 'Email ID', 'email' => 'email-id-'.uniqid().'@t.test',
            'password' => Hash::make('secret123'), 'registration_status' => 'active', 'whatsapp' => '628',
            'email_verified_at' => now(),
        ]);
        $u->assignRole('mahasiswa');

        return $u;
    }

    private function assertNoEnglish(string $html): void
    {
        foreach (self::ENGLISH as $s) {
            $this->assertStringNotContainsString($s, $html, "Masih ada teks Inggris: {$s}");
        }
    }

    public function test_welcome_email_footer_is_indonesian(): void
    {
        $html = (string) (new WelcomeNotification)->toMail($this->user())->render();

        $this->assertStringContainsString('Salam,', $html);
        $this->assertStringContainsString('tidak bisa diklik, salin dan tempel URL berikut', $html);
        $this->assertStringContainsString('Hak cipta dilindungi.', $html);
        $this->assertNoEnglish($html);
    }

    public function test_verify_email_is_indonesian(): void
    {
        $html = (string) (new VerifyEmail)->toMail($this->user())->render();

        $this->assertStringContainsString('Verifikasi Email', $html);
        $this->assertNoEnglish($html);
    }

    public function test_reset_password_email_is_indonesian(): void
    {
        $user = $this->user();
        $mail = (new ResetPassword('token-uji'))->toMail($user);
        $html = (string) $mail->render();

        $this->assertSame('Atur Ulang Kata Sandi', $mail->subject);
        $this->assertSame(route('password.reset', ['token' => 'token-uji', 'email' => $user->email]), $mail->actionUrl);
        $this->assertStringContainsString('berlaku selama 60 menit', $html);
        $this->assertNoEnglish($html);
    }
}
