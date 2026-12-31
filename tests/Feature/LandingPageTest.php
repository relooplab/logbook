<?php

namespace Tests\Feature;

use App\Http\Controllers\LandingController;
use App\Models\MahasiswaTa;
use App\Models\User;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    public function test_guest_can_visit_public_landing_page(): void
    {
        $this->get(route('landing'))
            ->assertOk()
            ->assertSee('Bimbingan tertata.')
            ->assertSee('Revisi terlacak.')
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee('href="'.route('register').'"', false);
    }

    public function test_hero_headline_states_value_proposition(): void
    {
        $this->get(route('landing'))
            ->assertOk()
            ->assertSee('<h1 id="hero-title" class="lp-display">Bimbingan tertata.<br>Revisi terlacak.</h1>', false)
            ->assertSee('TUGAS AKHIR')
            ->assertSee('KERJA PRAKTIK')
            ->assertDontSee('Ruang kerja Tugas Akhir &amp; Kerja Praktik', false);
    }

    public function test_section_headings_follow_academic_minimal_copy(): void
    {
        $html = $this->get(route('landing'))->assertOk()->getContent();

        foreach ([
            'Alur bimbingan',
            'Dari catatan hingga sidang.',
            'Satu bimbingan, tiga peran.',
            'Pertanyaan umum',
        ] as $heading) {
            $this->assertStringContainsString($heading, $html);
        }

        // Palet aksen judul lama tidak dipakai lagi di beranda.
        $this->assertStringNotContainsString('landing-accent-gold', $html);
        $this->assertStringNotContainsString('landing-accent-blue', $html);
    }

    public function test_primary_buttons_use_neutral_landing_tokens(): void
    {
        $landing = file_get_contents(resource_path('css/landing.css'));
        $built = $this->builtCss('resources/css/landing.css');

        $this->assertMatchesRegularExpression('/\.lp-btn-primary\s*\{[^}]*background:\s*var\(--lp-btn-bg\)/s', $built);
        $this->assertMatchesRegularExpression('/\.lp-btn-ghost\s*\{[^}]*border-color:\s*var\(--lp-ghost-border\)/s', $built);
        $this->assertStringContainsString('--lp-accent: #8cbaff;', $landing);
        $this->assertStringContainsString('--lp-accent: #2458ac;', $landing);
        $this->assertStringContainsString('--lp-btn-bg: #fafafa;', $landing);
        $this->assertStringContainsString('--lp-btn-bg: #151618;', $landing);
    }

    public function test_single_primary_action_with_quiet_secondary_actions(): void
    {
        $html = $this->get(route('landing'))->assertOk()->getContent();

        // Header: Masuk sebagai tautan teks, Daftar gratis sebagai tombol utama.
        $this->assertStringContainsString('class="lp-header-link">Masuk</a>', $html);
        $this->assertStringContainsString('class="lp-btn lp-btn-primary lp-btn-sm lp-header-cta">Daftar gratis', $html);
        // Aksi kedua di hero & CTA akhir memakai ghost netral.
        $this->assertStringContainsString('class="lp-btn lp-btn-ghost lp-btn-lg">Lihat cara kerjanya</a>', $html);
        $this->assertStringContainsString('class="lp-btn lp-btn-ghost lp-btn-md">Masuk</a>', $html);
        $this->assertStringNotContainsString('landing-button-secondary', $html);
    }

    public function test_header_shows_brand_theme_toggle_and_mobile_menu_controls(): void
    {
        $this->get(route('landing'))->assertOk()
            ->assertSee('class="lp-brand"', false)
            ->assertSee('Logbook')
            ->assertSee('data-theme-toggle', false)
            ->assertSee('aria-label="Buka navigasi"', false)
            ->assertSee('id="landing-menu-toggle"', false)
            ->assertSee('id="landing-mobile-nav"', false)
            ->assertSee('aria-expanded="false"', false);
    }

    public function test_hero_preview_uses_local_application_screenshots(): void
    {
        $html = $this->get(route('landing'))->assertOk()->getContent();

        $this->assertStringContainsString('<figure class="lp-hero-preview">', $html);
        $this->assertStringContainsString('images/petunjuk/m03-logbook-langkah3.webp', $html);
        $this->assertStringContainsString('images/petunjuk/m05c-revisi-seluler.webp', $html);
        $this->assertStringContainsString('alt="Pratinjau ruang review PDF Logbook: halaman naskah dengan anotasi dan panel catatan dosen."', $html);
        $this->assertStringNotContainsString('landing-sheet', $html);
        $this->assertSame(1, substr_count($html, '<h1 '));
        $this->assertStringContainsString('<main id="konten" tabindex="-1"', $html);
    }

    public function test_landing_sections_are_labelled_and_in_narrative_order(): void
    {
        $html = $this->get(route('landing'))->assertOk()->getContent();

        $this->assertStringContainsString('id="alur" class="lp-section lp-alur" aria-labelledby="alur-title" data-journey', $html);
        $this->assertStringContainsString('id="fitur" class="lp-section lp-fitur" aria-labelledby="fitur-title"', $html);
        $this->assertStringContainsString('id="peran" class="lp-section lp-peran" aria-labelledby="peran-title" data-roles', $html);
        $this->assertStringContainsString('id="faq" class="lp-section lp-faq" aria-labelledby="faq-title"', $html);
        $this->assertSeeInOrderHtml($html, [
            'id="hero-title"',
            'id="alur"',
            'id="fitur"',
            'id="peran"',
            'id="faq"',
            'aria-labelledby="cta-title"',
        ]);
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
        $html = $this->get(route('landing'))->assertOk()->getContent();

        foreach (['ta' => MahasiswaTa::FASES, 'kp' => MahasiswaTa::FASES_KP] as $track => $phases) {
            $pressed = $track === 'ta' ? 'true' : 'false';
            $this->assertStringContainsString('data-journey-track="'.$track.'" aria-controls="journey-'.$track.'" aria-pressed="'.$pressed.'"', $html);
            $this->assertStringContainsString('aria-label="Fase perjalanan '.($track === 'ta' ? 'Tugas Akhir' : 'Kerja Praktik').'"', $html);

            foreach ($phases as $slug => $label) {
                $this->assertStringContainsString($label, $html);
                $this->assertStringContainsString('data-journey-step="'.$slug.'"', $html);
            }

            $panel = $this->sectionBetween($html, 'id="journey-'.$track.'"', '</ol>');
            $expectedDone = $track === 'ta' ? 3 : 1;
            $this->assertSame($expectedDone, substr_count($panel, 'lp-step is-done'));
            $this->assertSame(1, substr_count($panel, 'lp-step is-current'));
            $this->assertStringContainsString('Saat ini', $panel);
        }

        $this->assertMatchesRegularExpression('/id="journey-kp"[^>]*data-journey-panel="kp"[^>]*\bhidden\b/', $html);
        $this->assertStringContainsString('<ol class="lp-journey" aria-label="Fase perjalanan Tugas Akhir">', $html);
        $this->assertSeeInOrderHtml($html, ['id="hero-title"', 'id="alur"', 'id="fitur"', 'id="peran"', 'id="faq"']);
    }

    public function test_landing_motion_is_progressive_enhancement(): void
    {
        $html = $this->get(route('landing'))->assertOk()->getContent();

        // Konten animasi hanya disembunyikan bila JS beranda benar-benar berjalan (fallback 3 detik).
        $this->assertStringContainsString("h.classList.add('landing-js')", $html);
        $this->assertStringContainsString("if (!h.classList.contains('landing-ready')) h.classList.remove('landing-js')", $html);
        // Aset beranda terpisah dari bundle aplikasi.
        $this->assertMatchesRegularExpression('#build/assets/landing-[\w-]+\.css#', $html);
        $this->assertMatchesRegularExpression('#build/assets/landing-[\w-]+\.js#', $html);

        $js = file_get_contents(resource_path('js/landing.js'));
        $this->assertStringContainsString("matchMedia('(prefers-reduced-motion: reduce)')", $js);
        $this->assertStringContainsString('IntersectionObserver', $js);
        $this->assertStringContainsString("classList.add('landing-ready')", $js);
        $this->assertStringContainsString('landing-rm', $js);
        $this->assertStringContainsString('setTimeout', $js);

        $css = file_get_contents(resource_path('css/landing.css'));
        $this->assertStringContainsString('@media (prefers-reduced-motion: reduce)', $css);
        $this->assertStringContainsString('html:not(.landing-js) [data-reveal]', $css);
        // Gerak dikurangi: semua transisi beranda langsung ke keadaan akhir.
        $this->assertStringContainsString('html.landing-rm body.landing *, html.landing-rm body.landing *::before', $css);
    }

    public function test_public_pages_share_landing_styles_without_landing_motion_script(): void
    {
        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
        $landingJs = 'build/'.$manifest['resources/js/landing.js']['file'];
        $landingCss = 'build/'.$manifest['resources/css/landing.css']['file'];
        $headerJs = 'build/'.$manifest['resources/js/landing-header.js']['file'];

        foreach ([route('petunjuk.public'), route('privacy'), route('terms')] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee($landingCss, false)
                ->assertDontSee($landingJs, false)
                ->assertSee($headerJs, false)
                ->assertSee('landing-skip', false);
        }
    }

    public function test_public_pages_use_same_landing_header_and_anchors(): void
    {
        foreach ([route('petunjuk.public'), route('privacy'), route('terms')] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertStringContainsString('class="lp-header"', $html);
            $desktop = $this->sectionBetween($html, '<nav aria-label="Navigasi utama"', '</nav>');
            $this->assertSeeInOrderHtml($desktop, ['>Alur</a>', '>Fitur</a>', '>Peran</a>', '>Panduan</a>']);
            foreach (['alur', 'fitur', 'peran'] as $anchor) {
                $this->assertStringContainsString('href="'.route('landing').'#'.$anchor.'"', $desktop);
            }
            $this->assertStringNotContainsString(route('privacy'), $desktop);
            $this->assertStringNotContainsString(route('terms'), $desktop);
            $this->assertStringContainsString('id="landing-menu-toggle"', $html);
            $this->assertStringContainsString('id="landing-mobile-nav"', $html);
            $this->assertStringContainsString('href="'.route('login').'"', $html);
            $this->assertStringContainsString('href="'.route('register').'"', $html);
            $this->assertStringContainsString('Masuk', $html);
            $this->assertStringContainsString('Daftar gratis', $html);

            $footer = $this->sectionBetween($html, '<footer class="lp-footer">', '</footer>');
            $this->assertStringContainsString('href="'.route('privacy').'"', $footer);
            $this->assertStringContainsString('href="'.route('terms').'"', $footer);
        }
    }

    public function test_logged_in_user_sees_dashboard_action_in_public_headers(): void
    {
        $user = new User;
        $user->id = 999999;

        foreach ([route('privacy'), route('terms')] as $url) {
            $this->actingAs($user)->get($url)
                ->assertOk()
                ->assertSee('Ke Dashboard')
                ->assertSee('href="'.route('dashboard').'"', false)
                ->assertDontSee('Daftar gratis');
        }
    }

    public function test_landing_header_has_no_current_page_marker(): void
    {
        $this->get(route('landing'))
            ->assertOk()
            ->assertDontSee('aria-current="page"', false);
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

    public function test_feature_grid_and_role_tabs_render_new_landing_content(): void
    {
        $html = $this->get(route('landing'))->assertOk()->getContent();

        foreach (['Logbook', 'Diskusi di PDF', 'Seminar dan sidang', 'Pesan dan pengingat', 'Workspace', 'Rekap PDF'] as $feature) {
            $this->assertStringContainsString($feature, $html);
        }
        $this->assertSame(6, substr_count($html, 'class="lp-feature"'));
        $this->assertSame(6, substr_count($html, 'lp-feature-icon'));

        $this->assertStringContainsString('role="tablist" aria-label="Pilih peran"', $html);
        $this->assertSame(3, substr_count($html, 'role="tab"'));
        $this->assertSame(3, substr_count($html, 'role="tabpanel"'));
        $this->assertStringContainsString('data-role-tab="mahasiswa"', $html);
        $this->assertStringContainsString('data-role-tab="dosen"', $html);
        $this->assertStringContainsString('data-role-tab="pengelola"', $html);
        $this->assertStringContainsString('aria-controls="role-panel-dosen"', $html);
        $this->assertStringContainsString('data-role-panel="dosen"', $html);
        $this->assertMatchesRegularExpression('/id="role-tab-mahasiswa"[^>]*aria-selected="true"[^>]*tabindex="0">Mahasiswa<\/button>/s', $html);
        $this->assertStringContainsString('Satu bimbingan, tiga peran.', $html);
        $this->assertStringNotContainsString('data-capabilities-marquee', $html);
        $this->assertStringNotContainsString('data-dashboard-slider', $html);
    }

    public function test_call_to_action_is_its_own_labelled_section(): void
    {
        $html = $this->get(route('landing'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<section class="lp-cta" aria-labelledby="cta-title">#', $html);
        $this->assertStringContainsString('Mulai catatan pertama Anda.', $html);
        // FAQ hanya memuat satu judul tingkat dua.
        $faq = $this->sectionBetween($html, 'id="faq"', '</section>');
        $this->assertSame(1, substr_count($faq, '<h2'));
    }

    public function test_footer_has_current_year_copyright_and_social_links(): void
    {
        $this->get(route('landing'))->assertOk()
            ->assertSee('lp-footer-band', false)
            ->assertSee('© '.now()->year, false)
            ->assertSee('Made with', false)
            ->assertSee('class="lp-heart" aria-hidden="true">♥</span>', false)
            ->assertSee('href="https://reloop.id"', false)
            ->assertSee('ReLoop Lab')
            ->assertSee('Layanan ReLoop')
            ->assertSee('href="https://pdf.reloop.id"', false)
            ->assertSee('href="https://learn.reloop.id"', false)
            ->assertSee('href="https://drop.reloop.id"', false)
            ->assertSeeInOrder(['PDF Editor', 'Learn', 'File Drop'])
            ->assertDontSee('>pdf.reloop.id', false)
            ->assertSee('>PDF Editor</a>', false)
            ->assertSee('aria-label="GitHub Logbook (tab baru)"', false)
            ->assertSee('href="https://www.instagram.com/relooplab"', false)
            ->assertSee('aria-label="Instagram ReLoop Lab (tab baru)"', false)
            ->assertSee('href="https://www.linkedin.com/company/relooplab"', false)
            ->assertSee('aria-label="LinkedIn ReLoop Lab (tab baru)"', false)
            ->assertSee('lp-version', false)
            ->assertSee('class="lp-version">v', false);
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
            ->assertSee('Pertanyaan umum')
            ->assertDontSee('Kirim Masukan');
    }

    public function test_landing_header_points_to_main_sections_and_footer_holds_legal_links(): void
    {
        $html = $this->get(route('landing'))->assertOk()->getContent();

        $desktop = $this->sectionBetween($html, '<nav aria-label="Navigasi utama"', '</nav>');
        $this->assertSeeInOrderHtml($desktop, ['href="#alur"', 'href="#fitur"', 'href="#peran"', 'Panduan']);
        $this->assertStringNotContainsString(route('privacy'), $desktop);
        $this->assertStringNotContainsString(route('terms'), $desktop);

        $footer = $this->sectionBetween($html, '<footer class="lp-footer">', '</footer>');
        $this->assertStringContainsString('href="'.route('privacy').'"', $footer);
        $this->assertStringContainsString('href="'.route('terms').'"', $footer);
        $this->assertStringContainsString('href="#faq"', $footer);
        $this->assertSeeInOrderHtml($footer, ['FAQ', 'Kebijakan Privasi', 'Ketentuan Layanan']);

        $mobile = $this->sectionBetween($html, 'id="landing-mobile-nav"', '</nav>');
        $this->assertSeeInOrderHtml($mobile, ['Alur', 'Fitur', 'Peran', 'Panduan']);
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
        $this->assertSame(count(LandingController::FAQ), preg_match_all('/"@type": "Question"/', $html));
        $this->assertSame(4, count(LandingController::FAQ));
        // Satu sumber: setiap pertanyaan di JSON-LD juga tampil sebagai <details>.
        foreach (LandingController::FAQ as [$question, $answer]) {
            $this->assertStringContainsString('"name": '.json_encode($question, JSON_UNESCAPED_UNICODE), $html);
            $this->assertStringContainsString('<summary>'.e($question), $html);
            $this->assertStringContainsString('<p>'.e($answer).'</p>', $html);
        }
    }

    public function test_light_mode_footer_tokens_keep_contrast_readable(): void
    {
        $landing = file_get_contents(resource_path('css/landing.css'));

        $this->assertMatchesRegularExpression('/--lp-canvas:\s*#fafafa/', $landing);
        $this->assertMatchesRegularExpression('/--lp-footer-link:\s*#4a505a/', $landing);
        $this->assertMatchesRegularExpression('/--lp-hero-lead:\s*#525760/', $landing);
        $this->assertMatchesRegularExpression('/--lp-header-bg:\s*rgb\(250 250 250 \/ \.9\)/', $landing);
    }

    public function test_shared_public_classes_survive_landing_css_split(): void
    {
        // Kelas landing-* bersama tetap di bundle aplikasi karena dipakai Petunjuk publik & halaman tamu.
        $app = $this->builtCss('resources/css/app.css');
        foreach (['landing-header', 'landing-container', 'landing-skip', 'landing-icon-button', 'landing-nav-link', 'landing-button-primary', 'landing-button-ghost', 'landing-social-link', 'landing-footer'] as $class) {
            $this->assertMatchesRegularExpression('/\.'.$class.'\s*[{:,]/', $app, "Kelas bersama .$class hilang dari app.css");
        }
        // Gaya khusus beranda hanya di bundle beranda.
        $landing = $this->builtCss('resources/css/landing.css');
        $this->assertStringContainsString('.lp-hero-preview', $landing);
        $this->assertStringNotContainsString('.lp-hero-preview', $app);

        // Halaman autentikasi punya bundle sendiri, tidak memuat CSS beranda.
        foreach ([route('login'), route('register')] as $url) {
            $this->get($url)->assertOk()->assertDontSee('build/assets/landing-', false);
        }
    }

    /** CSS hasil build untuk entri Vite tertentu (lewat manifest, bukan glob). */
    private function builtCss(string $entry): string
    {
        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
        $this->assertArrayHasKey($entry, $manifest, "Jalankan npm run build: $entry tidak ada di manifest");

        return file_get_contents(public_path('build/'.$manifest[$entry]['file']));
    }

    private function assertSeeInOrderHtml(string $html, array $needles): void
    {
        $position = 0;
        foreach ($needles as $needle) {
            $found = strpos($html, $needle, $position);
            $this->assertNotFalse($found, 'Tidak ditemukan berurutan: '.$needle);
            $position = $found + strlen($needle);
        }
    }

    private function sectionBetween(string $html, string $startNeedle, string $endNeedle): string
    {
        $start = strpos($html, $startNeedle);
        $this->assertNotFalse($start, 'Tidak ditemukan: '.$startNeedle);
        $end = strpos($html, $endNeedle, $start);
        $this->assertNotFalse($end, 'Tidak ditemukan: '.$endNeedle);

        return substr($html, $start, $end - $start + strlen($endNeedle));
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
