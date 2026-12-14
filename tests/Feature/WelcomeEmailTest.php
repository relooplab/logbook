<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\User;
use App\Notifications\VerifyEmail;
use App\Notifications\WelcomeNotification;
use App\Support\Petunjuk;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Email selamat datang: dikirim sekali saat akun aktif dan memuat tautan
 * Petunjuk sesuai peran.
 */
class WelcomeEmailTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['dosen', 'mahasiswa'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        Petunjuk::flush();
    }

    private function user(string $role, bool $verified = true): User
    {
        $u = User::create([
            'name' => 'Welcome '.$role, 'email' => 'welcome-'.$role.'-'.uniqid().'@t.test',
            'password' => Hash::make('secret123'), 'registration_status' => 'active', 'whatsapp' => '628',
            'email_verified_at' => $verified ? now() : null,
        ]);
        $u->assignRole($role);

        return $u;
    }

    public function test_register_without_verification_sends_welcome(): void
    {
        Notification::fake();
        if (Institution::emailVerificationRequiredNow()) {
            $this->markTestSkipped('Verifikasi email wajib di env ini; jalur ini diuji lewat verify.');
        }

        $email = 'welcome-reg-'.uniqid().'@t.test';
        $this->post(route('register'), [
            'name' => 'Mhs Baru', 'email' => $email, 'password' => 'secret123',
            'password_confirmation' => 'secret123', 'role' => 'mahasiswa',
        ])->assertRedirect();

        $user = User::where('email', $email)->firstOrFail();
        Notification::assertSentToTimes($user, WelcomeNotification::class, 1);
        Notification::assertNotSentTo($user, VerifyEmail::class);
    }

    public function test_welcome_is_sent_once_after_email_verification(): void
    {
        Notification::fake();
        $user = $this->user('mahasiswa', verified: false);
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);

        $this->actingAs($user)->get($url)->assertRedirect(route('dashboard'));
        $this->actingAs($user)->get($url); // klik ulang tautan: tidak boleh kirim lagi

        Notification::assertSentToTimes($user, WelcomeNotification::class, 1);
    }

    public function test_mahasiswa_email_links_student_first_steps(): void
    {
        $mail = (new WelcomeNotification)->toMail($this->user('mahasiswa'));
        $body = implode("\n", array_map('strval', array_merge($mail->introLines, $mail->outroLines)));

        $this->assertSame(route('petunjuk.index'), $mail->actionUrl);
        $this->assertStringStartsWith('Selamat datang di ', $mail->subject);
        foreach (['b1', 'b2', 'b3'] as $code) {
            $this->assertStringContainsString(route('petunjuk.show', $code), $body);
        }
        $this->assertStringNotContainsString(route('petunjuk.show', 'c1'), $body);
        $this->assertStringContainsString('1 bulan', $body);
    }

    public function test_dosen_email_links_lecturer_first_steps(): void
    {
        $mail = (new WelcomeNotification)->toMail($this->user('dosen'));
        $body = implode("\n", array_map('strval', array_merge($mail->introLines, $mail->outroLines)));

        foreach (['c1', 'c2', 'c3'] as $code) {
            $this->assertStringContainsString(route('petunjuk.show', $code), $body);
        }
        $this->assertStringNotContainsString(route('petunjuk.show', 'b1'), $body);
        $this->assertStringNotContainsString('1 bulan', $body);
    }

    public function test_mail_renders_without_error(): void
    {
        $html = (string) (new WelcomeNotification)->toMail($this->user('mahasiswa'))->render();

        $this->assertStringContainsString('Buka Petunjuk Penggunaan', $html);
        $this->assertStringContainsString('href="'.route('petunjuk.show', 'b1').'"', $html);
    }
}
