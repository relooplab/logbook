<?php

namespace Tests\Feature;

use App\Http\Controllers\LandingController;
use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\User;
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
        $this->assertStringContainsString('Umpan balik tepat <span class="landing-accent-gold">di halamannya.</span>', $html);

        // Teal/ungu tidak lagi dipakai sebagai aksen judul.
        $this->assertStringNotContainsString('<span class="text-accent-teal">', $html);
        $this->assertStringNotContainsString('<span class="text-accent-purple">', $html);
    }

    public function test_primary_buttons_use_gold_token_with_glow(): void
    {
        $css = $this->builtCss('resources/css/app.css');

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
        $css = $this->builtCss('resources/css/app.css');

        // Header: Masuk sebagai tautan teks, Daftar sebagai satu-satunya tombol emas.
        $this->assertStringContainsString('class="landing-nav-link hidden sm:inline-flex">Masuk</a>', $html);
        $this->assertStringContainsString('landing-button landing-button-primary hidden sm:inline-flex">Daftar gratis', $html);
        // Aksi kedua di hero & CTA akhir memakai ghost netral.
        $this->assertStringContainsString('landing-button landing-button-ghost landing-button-large"><svg class="icon icon-md" data-icon="circle-play" xmlns="http://www.w3.org/2000/svg" width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 9.003a1 1 0 0 1 1.517-.859l4.997 2.997a1 1 0 0 1 0 1.718l-4.997 2.997A1 1 0 0 1 9 14.996z"/><circle cx="12" cy="12" r="10"/></svg> Lihat cara kerjanya</a>', $html);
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

    public function test_hero_is_a_labelled_illustration_using_application_status_labels(): void
    {
        $html = $this->get(route('landing'))->assertOk()->getContent();

        // Hero: kartu bimbingan kertas -> entri Logbook (HTML, bukan screenshot dengan data kosong).
        $this->assertStringContainsString('class="landing-sheet" data-sheet role="img" aria-label="Ilustrasi:', $html);
        $this->assertStringContainsString('Ilustrasi dengan data contoh: kartu bimbingan kertas menjadi entri', $html);
        $this->assertStringNotContainsString('images/dashboard-mahasiswa.jpg', $html);
        $this->assertStringNotContainsString('images/dashboard-dosen.jpg', $html);
        foreach (['approved', 'revisi', 'submitted'] as $status) {
            $this->assertStringContainsString(LogbookEntry::STATUS_LABELS[$status], $html);
        }
        // Kontrol pembanding kertas/digital + putar ulang dapat dijangkau keyboard.
        $this->assertStringContainsString('role="group" aria-label="Tampilan kartu bimbingan"', $html);
        $this->assertStringContainsString('data-sheet-replay aria-label="Putar ulang animasi kartu"', $html);
        $this->assertSame(1, substr_count($html, '<h1 '));
        $this->assertStringContainsString('<main id="konten" tabindex="-1"', $html);
    }

    public function test_review_section_shows_one_review_cycle_with_pause_control(): void
    {
        $html = $this->get(route('landing'))->assertOk()->getContent();

        $this->assertStringContainsString('id="review" class="landing-sec" aria-labelledby="review-title"', $html);
        // Panggung animasi dekoratif disembunyikan dari pembaca layar, diganti deskripsi teks.
        $this->assertMatchesRegularExpression('#<p class="sr-only">Ilustrasi satu siklus review:[^<]+</p>\s*<div class="landing-review-stage" data-review aria-hidden="true">#', $html);
        // WCAG 2.2.2: animasi berulang punya tombol jeda.
        $this->assertStringContainsString('data-review-pause aria-pressed="false" aria-label="Jeda animasi review"', $html);
        $this->assertSeeInOrderHtml($html, ['id="masalah-title"', 'id="review-title"', 'id="alur"']);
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
            foreach (array_keys($phases) as $index => $key) {
                $response->assertSee($phases[$key])
                    ->assertSee('id="'.$track.'-phase-detail-'.$key.'"', false)
                    ->assertSee('data-journey-step="'.$index.'"', false);
            }
        }

        $response->assertSee('Tugas Akhir · '.count(MahasiswaTa::FASES).' fase')
            ->assertSee('Kerja Praktik · '.count(MahasiswaTa::FASES_KP).' fase')
            ->assertSee('id="journey-kp" class="landing-journey" data-journey-panel="kp"  hidden', false)
            ->assertSee('<ol class="landing-toc" aria-label="Fase perjalanan Tugas Akhir">', false)
            ->assertSee('Ini ilustrasi alur, bukan progres akun Anda.')
            ->assertSeeInOrder(['id="hero-title"', 'id="alur"', 'id="fitur"', 'id="peran"', 'id="faq"'], false);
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
        $this->assertStringContainsString('document.hidden', $js);
        $this->assertStringContainsString("classList.add('landing-ready')", $js);

        $css = file_get_contents(resource_path('css/landing.css'));
        $this->assertStringContainsString('@media (prefers-reduced-motion: reduce)', $css);
        $this->assertStringContainsString('html:not(.landing-js) .landing-scrap .is-after', $css);
        // Gerak dikurangi: semua transisi beranda langsung ke keadaan akhir.
        $this->assertStringContainsString('html.landing-rm .landing-home *, html.landing-rm .landing-home *::before', $css);
    }

    public function test_landing_assets_are_not_loaded_on_other_public_pages(): void
    {
        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
        $landingJs = 'build/'.$manifest['resources/js/landing.js']['file'];
        $landingCss = 'build/'.$manifest['resources/css/landing.css']['file'];
        $headerJs = 'build/'.$manifest['resources/js/landing-header.js']['file'];

        $this->get(route('petunjuk.public'))
            ->assertOk()
            ->assertDontSee($landingJs, false)
            ->assertDontSee($landingCss, false)
            ->assertSee($headerJs, false)
            ->assertSee('landing-header', false);
    }

    public function test_public_pages_use_same_header_and_landing_anchors(): void
    {
        foreach ([route('petunjuk.public'), route('privacy'), route('terms')] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $desktop = $this->sectionBetween($html, '<nav aria-label="Navigasi utama"', '</nav>');
            $this->assertSeeInOrderHtml($desktop, ['>Alur</a>', '>Fitur</a>', '>Peran</a>', '>FAQ</a>', '>Panduan</a>', '>Privasi</a>', '>Ketentuan</a>']);
            foreach (['alur', 'fitur', 'peran', 'faq'] as $anchor) {
                $this->assertStringContainsString('href="'.route('landing').'#'.$anchor.'"', $desktop);
            }
            $this->assertStringContainsString('id="landing-menu-toggle"', $html);
            $this->assertStringContainsString('id="landing-mobile-nav"', $html);
            $this->assertStringContainsString('href="'.route('login').'"', $html);
            $this->assertStringContainsString('href="'.route('register').'"', $html);
            $this->assertStringContainsString('Masuk', $html);
            $this->assertStringContainsString('Daftar gratis', $html);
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

    public function test_feature_bento_and_roles_replace_marquee_and_slider(): void
    {
        $this->get(route('landing'))->assertOk()
            ->assertSee('landing-bento', false)
            ->assertSee('Review dokumen PDF inline')
            ->assertSee('Langkah berikutnya, untuk mahasiswa')
            ->assertSee('Kotak masuk, untuk dosen')
            ->assertSee('landing-roles-grid', false)
            ->assertSee('role="group" aria-label="Pilih peran"', false)
            ->assertSee('aria-controls="peran-dosen-list"', false)
            ->assertSee('<b>Personal</b>', false)
            ->assertSee('<b>Institusi</b>', false)
            ->assertDontSee('data-capabilities-marquee', false)
            ->assertDontSee('data-dashboard-slider', false)
            ->assertDontSee('>Pengelola</h3>', false);
    }

    public function test_call_to_action_is_its_own_labelled_section(): void
    {
        $html = $this->get(route('landing'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<section class="landing-sec !pt-0" aria-labelledby="cta-title">#', $html);
        // FAQ hanya memuat satu judul tingkat dua.
        $faq = substr($html, strpos($html, 'id="faq"'), strpos($html, 'aria-labelledby="cta-title"') - strpos($html, 'id="faq"'));
        $this->assertSame(1, substr_count($faq, '<h2'));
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

    public function test_header_links_to_privacy_and_terms_after_panduan(): void
    {
        $html = $this->get(route('landing'))->assertOk()->getContent();

        $desktop = $this->sectionBetween($html, '<nav aria-label="Navigasi utama"', '</nav>');
        $this->assertStringContainsString('href="'.route('privacy').'"', $desktop);
        $this->assertStringContainsString('href="'.route('terms').'"', $desktop);
        $this->assertStringContainsString('title="Kebijakan Privasi" aria-label="Kebijakan Privasi">Privasi</a>', $desktop);
        $this->assertStringContainsString('title="Ketentuan Layanan" aria-label="Ketentuan Layanan">Ketentuan</a>', $desktop);
        $this->assertSeeInOrderHtml($desktop, ['Panduan', 'Privasi', 'Ketentuan']);

        $mobile = $this->sectionBetween($html, 'id="landing-mobile-nav"', '</nav>');
        $this->assertStringContainsString('href="'.route('privacy').'"', $mobile);
        $this->assertStringContainsString('href="'.route('terms').'"', $mobile);
        $this->assertSeeInOrderHtml($mobile, ['Panduan', 'Privasi', 'Ketentuan']);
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

    public function test_light_mode_overrides_keep_footer_text_readable(): void
    {
        $css = $this->builtCss('resources/css/app.css');

        $this->assertMatchesRegularExpression('/html:not\(\.dark\) \.landing-footer \.text-accent-teal\s*\{\s*color:\s*#2e6b5e/', $css);
        $this->assertMatchesRegularExpression('/html:not\(\.dark\) \.landing-footer \.text-status-pending\s*\{\s*color:\s*#7d5f16/', $css);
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
        $this->assertStringContainsString('.landing-sheet', $landing);
        $this->assertStringNotContainsString('.landing-sheet', $app);

        $this->get(route('login'))->assertOk()->assertSee('landing-social-link', false)->assertDontSee('build/assets/landing-', false);
        $this->get(route('register'))->assertOk()->assertSee('landing-social-link', false);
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
