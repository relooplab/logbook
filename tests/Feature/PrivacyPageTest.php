<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Petunjuk;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Halaman publik Kebijakan Privasi, tautan footer, dan topik Petunjuk A9.
 */
class PrivacyPageTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['mahasiswa', 'dosen'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        config(['app.privacy_contact' => 'privasi@logbook.test']);
        Petunjuk::flush();
    }

    private function userWithRole(string $role): User
    {
        $user = User::create([
            'name' => ucfirst($role).' Privasi',
            'email' => $role.'-privasi-'.uniqid().'@t.test',
            'password' => bcrypt('x'),
            'registration_status' => 'active',
            'whatsapp' => '628',
            'email_verified_at' => now(),
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_guest_can_open_privacy_page(): void
    {
        $res = $this->get(route('privacy'))->assertOk();

        $res->assertSee('Kebijakan Privasi')
            ->assertSee('Tanggal berlaku: 19 Desember 2026')
        ->assertSee('drive.file')
        ->assertSee('openid email')
        ->assertDontSee('berkala')
        ->assertSee('pengelola melakukan backup data secara manual/operasional')
        ->assertSee('masih menunggu persetujuan dosen lebih dari 1 bulan')
        ->assertSee('tidak memiliki program aktif lain')
        ->assertSee('Limited Use')
            ->assertSee('https://developers.google.com/terms/api-services-user-data-policy', false)
            ->assertSee('https://myaccount.google.com/permissions', false)
            ->assertSee('privasi@logbook.test')
            ->assertSee('Logbook – Backup')
            ->assertSee('tidak dijual')
            ->assertSee('tidak digunakan untuk iklan')
            ->assertSee('tidak digunakan untuk melatih model AI')
            ->assertSee('7 hari')
            ->assertSee('1 bulan')
            ->assertSee('HTTPS')
            ->assertSee('terenkripsi');
    }

    public function test_privacy_page_states_google_limited_use_sentence(): void
    {
        $this->get(route('privacy'))->assertOk()
            ->assertSee('Penggunaan dan pemindahan informasi yang diterima dari Google API oleh Logbook mematuhi', false)
            ->assertSee('Google API Services User Data Policy')
            ->assertSee('termasuk persyaratan Limited Use');
    }

    public function test_login_page_footer_links_to_privacy_and_terms(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee(route('privacy'), false)
            ->assertSee('Kebijakan Privasi')
            ->assertSee(route('terms'), false)
            ->assertSee('Ketentuan Layanan');
    }

    public function test_privacy_page_uses_shared_landing_header(): void
    {
        $html = $this->get(route('privacy'))->assertOk()->getContent();

        $this->assertStringContainsString('class="lp-header"', $html);
        $this->assertStringContainsString('class="lp-nav-links"', $html);
        $this->assertStringNotContainsString('aria-current="page"', $html);

        $footer = substr($html, (int) strpos($html, '<footer class="lp-footer">'));
        $this->assertStringContainsString('href="'.route('privacy').'"', $footer);
        $this->assertStringContainsString('href="'.route('terms').'"', $footer);
    }

    public function test_privacy_page_links_to_terms(): void
    {
        $this->get(route('privacy'))->assertOk()
            ->assertSee('href="'.route('terms').'"', false)
            ->assertSee('Ketentuan Layanan');
    }

    public function test_landing_page_footer_links_to_privacy_and_terms(): void
    {
        $this->get(route('landing'))->assertOk()
            ->assertSee(route('privacy'), false)
            ->assertSee('Kebijakan Privasi')
            ->assertSee(route('terms'), false)
            ->assertSee('Ketentuan Layanan');
    }

    public function test_petunjuk_topic_a9_renders_for_student_and_lecturer(): void
    {
        $data = Petunjuk::parse();
        $this->assertArrayHasKey('a9', $data['topics']);
        $this->assertSame('Backup ke Google Drive', $data['topics']['a9']['title']);

        foreach (['mahasiswa', 'dosen'] as $role) {
            $user = $this->userWithRole($role);

            $this->actingAs($user)->get(route('petunjuk.show', 'a9'))
                ->assertOk()
                ->assertSee('Backup ke Google Drive')
                ->assertSee('Hubungkan Google Drive')
                ->assertSee('02:30 WIB')
                ->assertSee('Logbook – Backup')
                ->assertSee('Finalisasi');
        }
    }
}
