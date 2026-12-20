<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Regresi tata letak ponsel (390 px) untuk stepper wizard logbook/revisi.
 *
 * Di layar sempit stepper bergulir horizontal (overflow-x: auto). Penanda
 * sr-only di dalam tiap item bersifat absolute; tanpa containing block pada
 * .stepper-item, posisi statisnya di ujung antrean melebarkan dokumen
 * (documentElement.scrollWidth > innerWidth). Aturan CSS ini menahannya.
 */
class WizardStepperMobileTest extends TestCase
{
    private function stepperCss(): string
    {
        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertIsString($css);
        $this->assertMatchesRegularExpression('/\.stepper-item\s*\{[^}]*\}/s', $css, 'Aturan .stepper-item harus ada di app.css.');
        preg_match('/\.stepper-item\s*\{[^}]*\}/s', $css, $m);

        return $m[0];
    }

    public function test_stepper_mobile_menahan_penanda_sr_only_di_dalam_item(): void
    {
        $rule = $this->stepperCss();
        $this->assertMatchesRegularExpression('/position:\s*relative/', $rule,
            '.stepper-item perlu position: relative agar .sr-only absolute tidak melebarkan dokumen di 390 px.');
    }

    public function test_stepper_memakai_overflow_x_auto_dan_sr_only_per_langkah(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertMatchesRegularExpression('/\.stepper\s*\{[^}]*overflow-x:\s*auto/s', $css);
        $partial = file_get_contents(resource_path('views/logbook/partials/wizard/stepper.blade.php'));
        $this->assertStringContainsString('class="sr-only" data-step-status=', $partial);
        $this->assertStringContainsString('stepper-button wizard-step', $partial);
    }
}
