<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Tests\TestCase;

class DateLocaleTest extends TestCase
{
    public function test_nama_bulan_dan_hari_tampil_dalam_bahasa_indonesia_walau_app_locale_en(): void
    {
        // Diset AppServiceProvider saat boot, terlepas dari APP_LOCALE.
        $this->assertSame('id', Carbon::getLocale());

        $d = Carbon::parse('2026-12-21 09:00');
        $this->assertSame('21 Des 2026', $d->translatedFormat('d M Y'));
        $this->assertSame('Senin, 21 Desember 2026', $d->translatedFormat('l, d F Y'));
        $this->assertSame('2 jam yang lalu', now()->subHours(2)->diffForHumans());
    }
}
