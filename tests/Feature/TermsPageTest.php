<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Halaman publik Ketentuan Layanan.
 */
class TermsPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.privacy_contact' => 'privasi@logbook.test']);
    }

    public function test_guest_can_open_terms_page(): void
    {
        $res = $this->get(route('terms'))->assertOk();

        $res->assertSee('Ketentuan Layanan')
            ->assertSee('Tanggal berlaku: 19 Desember 2026')
            ->assertSee('Google Drive')
            ->assertSee(route('privacy'), false)
            ->assertSee('privasi@logbook.test')
            ->assertSee('Kebijakan Privasi')
            ->assertSee('Penerimaan ketentuan')
            ->assertSee('Hukum yang berlaku')
            ->assertSee('sebagaimana adanya')
            ->assertSee('7 hari')
            ->assertSee('1 bulan')
            ->assertSee('hukum Republik Indonesia');
    }

    public function test_terms_page_uses_shared_landing_header(): void
    {
        $html = $this->get(route('terms'))->assertOk()->getContent();

        $this->assertStringContainsString('class="lp-header"', $html);
        $this->assertStringContainsString('class="lp-nav-links"', $html);
        $this->assertStringNotContainsString('aria-current="page"', $html);

        $footer = substr($html, (int) strpos($html, '<footer class="lp-footer">'));
        $this->assertStringContainsString('href="'.route('terms').'"', $footer);
        $this->assertStringContainsString('href="'.route('privacy').'"', $footer);
    }

    public function test_terms_page_links_back_to_privacy(): void
    {
        $this->get(route('terms'))->assertOk()
            ->assertSee('href="'.route('privacy').'"', false)
            ->assertSee('href="'.route('landing').'"', false);
    }
}
