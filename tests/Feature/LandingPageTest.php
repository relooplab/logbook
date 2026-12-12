<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\MahasiswaTa;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    public function test_guest_can_visit_public_landing_page(): void
    {
        $this->get(route('landing'))
            ->assertOk()
            ->assertSee('Bimbingan yang tertata')
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee('href="'.route('register').'"', false);
    }

    public function test_hero_headline_states_value_proposition(): void
    {
        $this->get(route('landing'))
            ->assertOk()
            ->assertSee('<h1 id="hero-title" class="landing-display">Bimbingan yang tertata, <span class="landing-accent-gold">kemajuan yang terlihat.</span></h1>', false)
            ->assertSee('<span class="landing-pill"><b>TA &amp; KP</b>', false)
            ->assertDontSee('Ruang kerja Tugas Akhir &amp; Kerja Praktik', false);
    }

    public function test_section_headings_use_consistent_brand_accent(): void
    {
        $html = $this->get(route('landing'))->assertOk()->getContent();

        $this->assertStringContainsString('tidak harus <span class="landing-accent-blue">tercecer.</span>', $html);
        $this->assertStringContainsString('<span class="landing-accent-blue">langkah yang jelas.</span>', $html);
        $this->assertStringContainsString('<span class="landing-accent-blue">tanpa memutus alur.</span>', $html);
        $this->assertStringContainsString('<span class="landing-accent-blue">sudut pandang yang tepat.</span>', $html);
        $this->assertStringContainsString('<span class="landing-accent-gold">tempat yang semestinya.</span>', $html);

        // Teal/ungu tidak lagi dipakai sebagai aksen judul.
        $this->assertStringNotContainsString('<span class="text-accent-teal">', $html);
        $this->assertStringNotContainsString('<span class="text-accent-purple">', $html);
    }

    public function test_primary_buttons_use_gold_token_with_glow(): void
    {
        $css = file_get_contents(public_path('build/assets/'.basename(glob(public_path('build/assets/app-*.css'))[0])));

        $this->assertMatchesRegularExpression('/\.landing-button-primary\s*\{[^}]*status-pending/s', $css);
        $this->assertMatchesRegularExpression('/\.landing-button-primary[^{]*\{[^}]*box-shadow/s', $css);
        $this->assertMatchesRegularExpression('/\.landing-accent-gold\s*\{[^}]*status-pending/s', $css);
        // Emas terang gagal AA di light mode (2.7:1) — pastikan override gelap #7d5f16 (5.5:1) ada.
        $this->assertMatchesRegularExpression('/html:not\(\.dark\) \.landing-accent-gold\s*\{\s*color:\s*#7d5f16/s', $css);
        // Biru token gagal AA di light mode (4.45:1) — pastikan override gelap #3b5aa0 (5.6:1) ada.
        $this->assertMatchesRegularExpression('/html:not\(\.dark\) \.landing-accent-blue\s*\{\s*color:\s*#3b5aa0/s', $css);
    }

    public function test_single_primary_action_with_quiet_secondary_actions(): void
    {
        $html = $this->get(route('landing'))->assertOk()->getContent();
        $css = file_get_contents(public_path('build/assets/'.basename(glob(public_path('build/assets/app-*.css'))[0])));

        // Header: Masuk sebagai tautan teks, Daftar sebagai satu-satunya tombol emas.
        $this->assertStringContainsString('class="landing-nav-link hidden sm:inline-flex">Masuk</a>', $html);
        $this->assertStringContainsString('landing-button landing-button-primary hidden sm:inline-flex">Daftar gratis', $html);
        // Aksi kedua di hero & CTA akhir memakai ghost netral.
        $this->assertStringContainsString('landing-button landing-button-ghost landing-button-large"><span class="material-symbols-outlined icon-md" aria-hidden="true">play_circle</span> Lihat cara kerjanya</a>', $html);
        $this->assertStringContainsString('landing-button landing-button-ghost landing-button-large">Masuk</a>', $html);

        // Tombol biru solid lama tidak dipakai lagi.
        $this->assertStringNotContainsString('landing-button-secondary', $html);

        $this->assertMatchesRegularExpression('/\.landing-button-ghost\s*\{[^}]*border/s', $css);
    }

    public function test_header_application_name_is_hidden_on_mobile(): void
    {
        $this->get(route('landing'))->assertOk()
            ->assertSee('data-header-app-name class="hidden sm:inline truncate text-sm sm:text-base"', false)
            ->assertSee('aria-label="Buka navigasi"', false)
            ->assertSee('data-theme-toggle', false);
    }

    public function test_dashboard_previews_use_presentation_assets(): void
    {
        $response = $this->get(route('landing'))->assertOk();

        foreach (['mahasiswa', 'dosen'] as $role) {
            $image = 'images/dashboard-'.$role.'.jpg';

            $version = hash_file('sha256', public_path($image));
            $response->assertSee('src="'.asset($image).'?v='.$version.'"', false)
                ->assertSee('Dashboard '.$role);
            $this->assertFileExists(public_path($image));
        }

        // Hero menampilkan screenshot asli dalam bingkai browser; dimensi eksplisit mencegah layout shift.
        $response->assertSee('width="1705" height="922" fetchpriority="high"', false)
            ->assertSee('width="1705" height="922" loading="lazy"', false)
            ->assertSee('landing-hero-shot', false)
            ->assertSee('landing-browser', false)
            ->assertSeeInOrder(['id="hero-title"', 'landing-hero-shot', 'id="masalah-title"'], false);
    }


    public function test_readme_shows_dashboard_previews(): void
    {
        $readme = file_get_contents(base_path('README.md'));

        foreach (['mahasiswa', 'dosen'] as $role) {
            $image = 'images/dashboard-'.$role.'.jpg';

            $this->assertFileExists(public_path($image));
            $this->assertStringContainsString('(public/'.$image.')', $readme);
        }
    }

    public function test_journey_uses_application_phases_and_accessible_controls(): void
    {
        $response = $this->get(route('landing'))->assertOk();

        foreach (['ta' => MahasiswaTa::FASES, 'kp' => MahasiswaTa::FASES_KP] as $track => $phases) {
            $response->assertSee('data-journey-track="'.$track.'" aria-controls="journey-'.$track.'"', false);
            foreach ($phases as $key => $label) {
                $response->assertSee($label)
                    ->assertSee('id="'.$track.'-phase-detail-'.$key.'"', false)
                    ->assertSee('aria-controls="'.$track.'-phase-detail-'.$key.'"', false);
            }
        }

        $response->assertSee('Tugas Akhir · '.count(MahasiswaTa::FASES).' fase')
            ->assertSee('Kerja Praktik · '.count(MahasiswaTa::FASES_KP).' fase')
            ->assertSee('id="journey-kp" class="landing-journey" data-journey-panel="kp"  hidden', false)
            ->assertSee('data-journey-play', false)
            ->assertSee('prefers-reduced-motion: reduce', false)
            ->assertSee('Ini ilustrasi alur, bukan progres akun Anda.')
            ->assertSeeInOrder(['id="hero-title"', 'id="alur"', 'id="fitur"', 'id="peran"', 'id="faq"'], false);
    }

    public function test_landing_motion_is_progressive_enhancement(): void
    {
        $response = $this->get(route('landing'))->assertOk();

        foreach (array_keys(MahasiswaTa::FASES) as $index => $key) {
            $response->assertSee('data-journey-step="'.$index.'"', false);
        }

        // Tombol putar tersembunyi tanpa JS; auto-play hanya saat terlihat dan tab aktif.
        $response->assertSee('data-journey-play aria-pressed="false" hidden', false)
            ->assertSee('IntersectionObserver', false)
            ->assertSee('visibilitychange', false);

        $css = file_get_contents(public_path('build/assets/'.basename(glob(public_path('build/assets/app-*.css'))[0])));
        $this->assertMatchesRegularExpression('/prefers-reduced-motion:\s*reduce\)\s*\{[^}]*\.landing-chip\s*\{\s*animation:\s*none/s', $css);
    }

    public function test_authenticated_user_stays_on_landing_page_and_sees_dashboard_cta(): void
    {
        $user = new User;
        $user->id = 999999;

        $this->actingAs($user)->get(route('landing'))
            ->assertOk()
            ->assertSee('Ke Dashboard')
            ->assertSee('href="'.route('dashboard').'"', false)
            ->assertDontSee('Buat akun gratis');
    }

    public function test_feature_bento_and_roles_replace_marquee_and_slider(): void
    {
        $this->get(route('landing'))->assertOk()
            ->assertSee('landing-bento', false)
            ->assertSee('landing-feature landing-feature-big', false)
            ->assertSee('Review dokumen PDF inline')
            ->assertSee('landing-roles-grid', false)
            ->assertSee('<b>Personal</b>', false)
            ->assertSee('<b>Institusi</b>', false)
            ->assertDontSee('data-capabilities-marquee', false)
            ->assertDontSee('data-dashboard-slider', false)
            ->assertDontSee('>Pengelola</h3>', false);
    }


    public function test_footer_has_current_year_copyright_and_social_links(): void
    {
        $this->get(route('landing'))->assertOk()
            ->assertSee('©', false)
            ->assertSee('text-accent-teal font-semibold">'.now()->year, false)
            ->assertSee('Made', false)
            ->assertSee('text-accent-blue font-semibold">with', false)
            ->assertSee('aria-hidden="true">❤️</span>', false)
            ->assertSee('href="https://reloop.id"', false)
            ->assertSee('ReLoop Lab')
            ->assertSee('href="https://github.com/relooplab/logbook"', false)
            ->assertSee('href="https://www.linkedin.com/company/relooplab"', false)
            ->assertSee('aria-label="LinkedIn Reloop Lab (tab baru)"', false)
            ->assertSee('aria-label="GitHub Logbook (tab baru)"', false);
    }

    public function test_footer_omits_institution_name_and_keeps_centered_identity(): void
    {
        $html = view('landing.partials.footer', [
            'appName' => 'Logbook',
            'institutionName' => 'Institution Must Not Appear',
            'version' => '1.2.3',
            'adminContactEmail' => null,
        ])->render();

        $this->assertStringNotContainsString('Institution Must Not Appear', $html);
        $this->assertStringContainsString('items-center gap-3 text-center', $html);
        $this->assertStringContainsString('v1.2.3', $html);
        $this->assertStringContainsString('text-accent-teal font-semibold">'.now()->year, $html);
        $this->assertStringContainsString('text-accent-blue font-semibold">with', $html);
        $this->assertStringNotContainsString('landing-accent-gold', $html);
        $this->assertStringContainsString('href="https://reloop.id"', $html);
        $this->assertStringContainsString('>ReLoop Lab</a>', $html);
        $this->assertStringNotContainsString('>Beranda</a>', $html);
        $this->assertStringNotContainsString('Kirim Masukan', $html);
        $this->assertStringContainsString('width="14" height="14"', $html);
        $document = new \DOMDocument;
        @$document->loadHTML($html);
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//*[@data-footer-meta]/p')->length);
        $this->assertSame(2, $xpath->query('//*[@data-footer-meta]/nav/a')->length);
    }

    public function test_landing_page_hides_technical_stack_and_license_blurb(): void
    {
        $this->get(route('landing'))
            ->assertOk()
            ->assertDontSee('DIBANGUN DENGAN')
            ->assertDontSee('Laravel · Tailwind CSS · React · PDF.js · Reverb')
            ->assertDontSee('Dilisensikan dengan Business Source License 1.1.')
            ->assertSee('PERTANYAAN UMUM')
            ->assertDontSee('Kirim Masukan');
    }

    public function test_landing_page_has_metadata_for_public_sharing(): void
    {
        $this->get(route('landing'))
            ->assertOk()
            ->assertSee('<link rel="canonical" href="'.url('/').'">', false)
            ->assertSee('<meta name="description"', false)
            ->assertSee('property="og:title"', false);
    }

    public function test_landing_page_has_full_seo_metadata(): void
    {
        $this->get(route('landing'))
            ->assertOk()
            ->assertSee('<meta name="robots" content="index, follow, max-image-preview:large">', false)
            ->assertSee('property="og:site_name"', false)
            ->assertSee('property="og:image" content="'.url('/images/og-image.png').'"', false)
            ->assertSee('property="og:image:width" content="1200"', false)
            ->assertSee('property="og:image:height" content="630"', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image">', false)
            ->assertSee('"@type": "WebSite"', false)
            ->assertSee('"@type": "SoftwareApplication"', false)
            ->assertSee('applicationCategory', false);
    }

    public function test_landing_page_has_faq_structured_data(): void
    {
        $html = $this->get(route('landing'))->assertOk()->getContent();

        $this->assertStringContainsString('"@type": "FAQPage"', $html);
        $this->assertSame(4, preg_match_all('/"@type": "Question"/', $html));
    }

    public function test_robots_and_sitemap_are_served_for_search_engines(): void
    {
        $this->get('/robots.txt')
            ->assertOk()
            ->assertSee('Sitemap: https://logbook.reloop.id/sitemap.xml');
        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertSee('https://logbook.reloop.id/');
        $this->assertFileExists(public_path('images/og-image.png'));
    }
}
