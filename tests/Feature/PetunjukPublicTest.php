<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Petunjuk;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Petunjuk A1 terbuka untuk publik + tautan "Panduan" di halaman masuk,
 * daftar, dan header beranda. Topik lain tetap butuh login.
 */
class PetunjukPublicTest extends TestCase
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

    public function test_guest_can_read_a1(): void
    {
        $res = $this->get('/petunjuk/a1')->assertOk();

        $res->assertSee('Daftar, verifikasi email, dan masuk');
        $res->assertSee(asset('images/petunjuk/u01b-daftar-mahasiswa.webp'), false);
        $res->assertSee('Panduan lengkap tersedia setelah masuk');
        $res->assertSee('<link rel="canonical" href="'.route('petunjuk.public').'">', false);
    }

    public function test_guest_sees_next_steps_for_both_roles_as_plain_text(): void
    {
        $html = $this->get('/petunjuk/a1')->getContent();

        // Blok peran mahasiswa & dosen sama-sama tampil untuk tamu…
        $this->assertStringContainsString('langkah pertama mahasiswa', $html);
        $this->assertStringContainsString('langkah pertama dosen', $html);
        // …tetapi tautan ke topik yang butuh login tidak dirender sebagai link.
        $this->assertStringNotContainsString('href="'.route('petunjuk.show', 'b1').'"', $html);
        $this->assertStringNotContainsString('href="'.route('petunjuk.show', 'c1').'"', $html);
        $this->assertStringContainsString('petunjuk-xref-off', $html);
        $this->assertStringNotContainsString('<!-- peran', $html);
    }

    public function test_other_topics_and_index_still_require_login(): void
    {
        $this->get('/petunjuk')->assertRedirect(route('login'));
        $this->get('/petunjuk/a2')->assertRedirect(route('login'));
        $this->get('/petunjuk/b1')->assertRedirect(route('login'));
    }

    public function test_logged_in_user_gets_in_app_version_with_role_nav(): void
    {
        $u = User::create([
            'name' => 'Mhs Publik', 'email' => 'pub-'.uniqid().'@t.test', 'password' => bcrypt('x'),
            'registration_status' => 'active', 'whatsapp' => '628', 'email_verified_at' => now(),
        ]);
        $u->assignRole('mahasiswa');

        $res = $this->actingAs($u)->get('/petunjuk/a1')->assertOk();
        $res->assertSee('href="'.route('petunjuk.show', 'b1').'"', false); // nav & tautan peran aktif
        $res->assertDontSee('Panduan lengkap tersedia setelah masuk');
    }

    public function test_public_guide_header_marks_panduan_as_current(): void
    {
        $html = $this->get('/petunjuk/a1')->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'aria-current="page"'));
        $this->assertSame(2, preg_match_all(
            '#href="'.preg_quote(route('petunjuk.public'), '#').'"[^>]*aria-current="page"[^>]*>Panduan</a>#',
            $html
        ));
    }

    public function test_login_page_links_to_guide_after_register(): void
    {
        $html = $this->get(route('login'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#Belum punya akun\?.*?Daftar</a>.*?\|.*?href="'.preg_quote(route('petunjuk.public'), '#').'"[^>]*>Panduan</a>#s', $html);
    }

    public function test_register_page_links_to_guide_after_login(): void
    {
        $html = $this->get(route('register'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#Sudah punya akun\?.*?Masuk</a>.*?\|.*?href="'.preg_quote(route('petunjuk.public'), '#').'"[^>]*>Panduan</a>#s', $html);
    }

    public function test_landing_header_has_guide_after_roles(): void
    {
        $html = $this->get(route('landing'))->assertOk()->getContent();
        $url = preg_quote(route('petunjuk.public'), '#');

        // Navigasi desktop & seluler: Panduan tepat setelah Peran (tautan FAQ pindah ke footer).
        $this->assertSame(2, preg_match_all('#href="\#peran"[^>]*>Peran</a>\s*<a href="'.$url.'"[^>]*>Panduan</a>#', $html));
    }

    public function test_sitemap_lists_public_guide(): void
    {
        $this->assertStringContainsString('/petunjuk/a1</loc>', (string) file_get_contents(public_path('sitemap.xml')));
    }
}
