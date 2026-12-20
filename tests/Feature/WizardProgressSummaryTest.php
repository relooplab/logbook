<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Panel ringkasan "Kemajuan" pada wizard logbook & revisi harus mengikuti
 * langkah yang sedang dibuka (bukan tetap "0 dari 4 langkah").
 */
class WizardProgressSummaryTest extends TestCase
{
    public function test_wizard_logbook_dan_revisi_memperbarui_kemajuan_langkah(): void
    {
        foreach (['logbook/create.blade.php', 'logbook/create-revisi.blade.php'] as $view) {
            $src = file_get_contents(resource_path('views/'.$view));
            $this->assertStringContainsString('function renderStepperProgress', $src, $view.' tidak memperbarui label Kemajuan.');
            $this->assertStringContainsString('[data-progress-label]', $src, $view.' tidak menulis label Kemajuan.');
            $this->assertStringContainsString('data-progress-segment', $src, $view.' tidak memperbarui segmen Kemajuan.');
            $this->assertMatchesRegularExpression('/function renderSteps[^{]*\{.*renderStepperProgress\(\);/s', $src,
                $view.' harus memanggil renderStepperProgress dari renderSteps().');
        }
    }
}
