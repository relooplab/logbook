<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * THIRD_PARTY_NOTICES.md harus mencakup seluruh dependensi runtime di
 * lockfile. Gagal di sini berarti dependensi berubah tanpa menjalankan
 * `php artisan notices:generate`.
 */
class ThirdPartyNoticesTest extends TestCase
{
    private function notices(): string
    {
        $path = base_path('THIRD_PARTY_NOTICES.md');
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }

    public function test_every_composer_runtime_package_is_listed(): void
    {
        $notices = $this->notices();
        $lock = json_decode((string) file_get_contents(base_path('composer.lock')), true);

        foreach ($lock['packages'] as $p) {
            $this->assertStringContainsString('| '.$p['name'].' |', $notices, "Paket Composer {$p['name']} belum tercantum. Jalankan php artisan notices:generate.");
        }
    }

    public function test_every_bundled_npm_package_is_listed(): void
    {
        $notices = $this->notices();
        $lock = json_decode((string) file_get_contents(base_path('package-lock.json')), true);

        foreach ($lock['packages'] as $path => $meta) {
            if ($path === '' || ($meta['dev'] ?? false) || ($meta['optional'] ?? false)) {
                continue;
            }
            $name = preg_replace('#^.*node_modules/#', '', $path);
            $this->assertMatchesRegularExpression('/\| '.preg_quote($name, '/').'(@[^ ]+)? \| '.preg_quote($meta['version'], '/').' \|/', $notices, "Paket npm {$name} {$meta['version']} belum tercantum.");
        }
    }

    public function test_vendored_and_cdn_components_are_acknowledged(): void
    {
        $notices = $this->notices();

        $this->assertStringContainsString('public/pdfjs/pdf.worker.min.mjs', $notices);
        foreach (['Plus Jakarta Sans', 'IBM Plex Mono', 'Material Symbols', 'Pusher JS'] as $name) {
            $this->assertStringContainsString($name, $notices);
        }
    }

    public function test_required_license_texts_are_present(): void
    {
        foreach (['Apache-2.0', 'LGPL-2.1', 'LGPL-3.0', 'GPL-3.0'] as $license) {
            $this->assertFileExists(base_path("licenses/{$license}.txt"));
        }
    }

    public function test_generate_command_runs(): void
    {
        $tmp = 'storage/framework/testing-notices.md';
        $this->artisan('notices:generate', ['--path' => $tmp])->assertSuccessful();
        $this->assertStringContainsString('# Pemberitahuan Pihak Ketiga', (string) file_get_contents(base_path($tmp)));
        @unlink(base_path($tmp));
    }

    public function test_readme_links_to_notices(): void
    {
        $readme = (string) file_get_contents(base_path('README.md'));
        $this->assertStringContainsString('THIRD_PARTY_NOTICES.md', $readme);
    }
}
