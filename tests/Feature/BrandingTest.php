<?php

namespace Tests\Feature;

use Tests\TestCase;

class BrandingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Deterministik: simulasikan DB production pasca-migrasi rename,
        // apa pun state awal DB test.
        \Illuminate\Support\Facades\Cache::forget('institution.active');
        $inst = \App\Models\Institution::first();
        if ($inst) {
            $inst->update([
                'app_name' => 'Logbook',
                'admin_contact_email' => 'admin@example.test',
            ]);
        }
        \Illuminate\Support\Facades\Cache::forget('institution.active');
    }

    public function test_login_and_register_show_compact_brand_and_legal_footer(): void
    {
        foreach ([route('login'), route('register')] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('class="auth-brand"', false)
                ->assertSee('<span>Logbook</span>', false)
                ->assertSeeInOrder(['Kebijakan Privasi', 'Ketentuan Layanan', 'class="auth-version"'], false)
                ->assertSee('Ada kendala? Hubungi', false)
                ->assertDontSee('Kirim Masukan')
                ->assertDontSee('Campus Logbook Management');
        }
    }

    public function test_login_has_no_duplicate_admin_or_version_blocks(): void
    {
        $html = $this->get(route('login'))->assertOk()->getContent();

        $this->assertSame(0, substr_count($html, 'Mengalami kendala? Hubungi admin:'));
        $this->assertSame(1, substr_count($html, 'Ada kendala? Hubungi'));
        $this->assertSame(1, preg_match_all('/v\d+\.\d+\.\d+/', $html));
    }

    public function test_wordmark_renders_two_tone_for_logbook_and_legacy_for_custom_names(): void
    {
        $logbook = view('partials.wordmark', ['name' => 'Logbook'])->render();
        $this->assertStringContainsString(
            '<span class="text-accent-blue">Log</span><span class="text-status-pending">book</span>',
            $logbook
        );

        $custom = view('partials.wordmark', ['name' => 'Portal Akademik Kita'])->render();
        $this->assertStringContainsString('Portal Akademik', $custom);
        // Teks wordmark kustom tetap satu warna (tanpa two-tone Log/book);
        // mark logo produk selalu two-tone.
        $this->assertStringNotContainsString('<span class="text-accent-blue">Log</span>', $custom);
    }

    public function test_landing_hero_uses_new_headline(): void
    {
        $this->get(route('landing'))
            ->assertOk()
            ->assertSee('<h1 id="hero-title" class="lp-display">Bimbingan tertata.<br>Revisi terlacak.</h1>', false)
            ->assertDontSee('Campus Logbook Management');
    }

    public function test_logo_mark_renders_two_tone_a2_without_background(): void
    {
        $mark = view('partials.logo-mark')->render();

        // A2: atap + L kecil biru, stroke-J besar emas; viewBox di-crop.
        $this->assertStringContainsString('viewBox="263 149 741 883"', $mark);
        $this->assertStringContainsString('text-accent-blue', $mark);
        $this->assertStringContainsString('text-status-pending', $mark);
        $this->assertStringNotContainsString('bg-brand-light', $mark);

        $wordmark = view('partials.wordmark', ['name' => 'Logbook'])->render();
        $this->assertStringNotContainsString('bg-brand-light', $wordmark);

        // Favicon SVG: tanpa <rect> background, two-tone via class bertema.
        $favicon = file_get_contents(public_path('favicon.svg'));
        $this->assertStringNotContainsString('<rect', $favicon);
        $this->assertStringContainsString('mark-blue', $favicon);
        $this->assertStringContainsString('mark-gold', $favicon);
        $this->assertStringContainsString('#4a6fc0', $favicon);
        $this->assertStringContainsString('#b8903f', $favicon);
    }
}