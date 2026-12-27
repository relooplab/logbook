<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Membuat THIRD_PARTY_NOTICES.md dari composer.lock & package-lock.json,
 * ditambah daftar manual komponen di luar package manager (file vendored,
 * aset CDN, image Docker). Jalankan ulang setiap kali dependensi berubah:
 *
 *   php artisan notices:generate
 */
class GenerateThirdPartyNotices extends Command
{
    protected $signature = 'notices:generate {--path=THIRD_PARTY_NOTICES.md : File keluaran (relatif ke root project)}';

    protected $description = 'Buat ulang THIRD_PARTY_NOTICES.md dari lockfile Composer & npm';

    /** Komponen yang ikut di-commit langsung di repositori (bukan via package manager). */
    private const VENDORED = [
        ['public/pdfjs/pdf.worker.min.mjs', 'PDF.js worker', '© Mozilla Foundation', 'Apache-2.0', 'https://github.com/mozilla/pdf.js', 'pdfjs-dist'],
    ];

    /** Aset yang dimuat dari CDN saat runtime (tidak didistribusikan bersama kode). */
    private const CDN = [
        ['Plus Jakarta Sans', 'Tokotype', 'OFL-1.1', 'Google Fonts', 'https://fonts.google.com/specimen/Plus+Jakarta+Sans'],
        ['Geist Mono', 'Vercel', 'OFL-1.1', 'Google Fonts', 'https://vercel.com/font?type=mono'],
        ['Material Symbols (Outlined & Rounded)', 'Google', 'Apache-2.0', 'Google Fonts', 'https://github.com/google/material-design-icons'],
        ['Pusher JS 7.2', 'Pusher Ltd', 'MIT', 'js.pusher.com', 'https://github.com/pusher/pusher-js'],
    ];

    public function handle(): int
    {
        $composer = json_decode((string) file_get_contents(base_path('composer.lock')), true);
        $npm = json_decode((string) file_get_contents(base_path('package-lock.json')), true);
        if (! $composer || ! $npm) {
            $this->error('composer.lock / package-lock.json tidak terbaca.');

            return self::FAILURE;
        }

        $npmPackages = $this->npmPackages($npm);
        $out = [];
        $out[] = '# Pemberitahuan Pihak Ketiga (Third-Party Notices)';
        $out[] = '';
        $out[] = 'Logbook dilisensikan di bawah [Business Source License 1.1](LICENSE). Aplikasi ini memakai komponen pihak ketiga berikut, masing-masing tetap tunduk pada lisensinya sendiri. Terima kasih kepada seluruh pembuat dan kontributornya.';
        $out[] = '';
        $out[] = '> Berkas ini dibuat otomatis oleh `php artisan notices:generate` dari `composer.lock` dan `package-lock.json`. Jangan mengedit manual; jalankan ulang perintah tersebut setiap kali dependensi berubah.';
        $out[] = '';
        $out[] = 'Teks lisensi copyleft/Apache yang wajib disertakan tersedia di folder [`licenses/`](licenses/). Pemberitahuan hak cipta MIT/BSD/ISC tersimpan di distribusi masing-masing paket.';
        $out[] = '';

        $out[] = '## 1. Disertakan langsung di repositori';
        $out[] = '';
        $out[] = '| Berkas | Komponen | Pemegang hak cipta | Lisensi | Sumber |';
        $out[] = '| --- | --- | --- | --- | --- |';
        foreach (self::VENDORED as [$file, $name, $holder, $license, $url, $npmName]) {
            $ver = $npmPackages[$npmName]['version'] ?? null;
            $out[] = "| `{$file}` | {$name}".($ver ? " {$ver}" : '')." | {$holder} | {$license} | {$url} |";
        }
        $out[] = '';

        $out[] = '## 2. Dimuat dari CDN saat aplikasi berjalan';
        $out[] = '';
        $out[] = '| Komponen | Pembuat | Lisensi | Disajikan dari | Sumber |';
        $out[] = '| --- | --- | --- | --- | --- |';
        foreach (self::CDN as [$name, $author, $license, $host, $url]) {
            $out[] = "| {$name} | {$author} | {$license} | {$host} | {$url} |";
        }
        $out[] = '';

        // Dibundel = dependensi produksi non-opsional + devDependency yang di-import kode frontend (mis. axios).
        $imported = $this->importedJsPackages();
        $prod = array_filter($npmPackages, fn ($p, $name) => (! $p['dev'] && ! $p['optional']) || in_array($name, $imported, true), ARRAY_FILTER_USE_BOTH);
        $out[] = '## 3. Library JavaScript yang dibundel ke aplikasi (npm)';
        $out[] = '';
        $out[] = '| Paket | Versi | Lisensi | Sumber |';
        $out[] = '| --- | --- | --- | --- |';
        foreach ($prod as $name => $p) {
            $out[] = "| {$name} | {$p['version']} | {$p['license']} | {$p['repo']} |";
        }
        $out[] = '';

        $out[] = '## 4. Library PHP (Composer)';
        $out[] = '';
        $out[] = '| Paket | Versi | Lisensi | Sumber |';
        $out[] = '| --- | --- | --- | --- |';
        foreach ($this->composerPackages($composer['packages'] ?? []) as $p) {
            $out[] = "| {$p['name']} | {$p['version']} | {$p['license']} | {$p['repo']} |";
        }
        $out[] = '';

        $out[] = '## 5. Alat pengembangan (tidak didistribusikan)';
        $out[] = '';
        $devComposer = array_map(fn ($p) => "{$p['name']} ({$p['license']})", $this->composerPackages($composer['packages-dev'] ?? []));
        $directDevNpm = array_keys(json_decode((string) file_get_contents(base_path('package.json')), true)['devDependencies'] ?? []);
        $devNpm = array_map(fn ($n) => $n.' ('.($npmPackages[$n]['license'] ?? 'tidak tercantum').')', array_diff($directDevNpm, $imported));
        $out[] = '- **Composer (require-dev, termasuk turunannya):** '.implode(', ', $devComposer).'.';
        $out[] = '- **npm (devDependencies langsung):** '.implode(', ', $devNpm).'.';
        $out[] = '';

        $out[] = '## 6. Image Docker';
        $out[] = '';
        $out[] = 'Image dasar yang dipakai saat build/deploy. Lisensi perangkat lunak di dalamnya mengikuti masing-masing proyek upstream.';
        $out[] = '';
        foreach ($this->dockerImages() as $img) {
            $out[] = "- `{$img}`";
        }
        $out[] = '';

        $path = base_path($this->option('path'));
        file_put_contents($path, implode("\n", $out));
        $this->info('Ditulis: '.$this->option('path').' ('.count($prod).' paket npm, '.count($composer['packages'] ?? []).' paket Composer).');

        return self::SUCCESS;
    }

    /** Nama paket npm yang di-import langsung oleh kode di resources/js. */
    private function importedJsPackages(): array
    {
        $names = [];
        $dir = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('resources/js'), \FilesystemIterator::SKIP_DOTS));
        foreach ($dir as $file) {
            if (! preg_match('/\.(js|jsx|ts|tsx|mjs)$/', $file->getFilename())) {
                continue;
            }
            preg_match_all('/(?:from\s+|import\s+|require\()[\'"]([^.\/\'"][^\'"]*)[\'"]/', (string) file_get_contents($file->getPathname()), $m);
            foreach ($m[1] as $spec) {
                $parts = explode('/', $spec);
                $names[] = str_starts_with($spec, '@') ? $parts[0].'/'.($parts[1] ?? '') : $parts[0];
            }
        }

        return array_values(array_unique($names));
    }

    /** @return array<string, array{version:string,license:string,repo:string,dev:bool,optional:bool}> */
    private function npmPackages(array $lock): array
    {
        $result = [];
        foreach ($lock['packages'] ?? [] as $path => $meta) {
            if ($path === '' || ! str_starts_with($path, 'node_modules/')) {
                continue;
            }
            $name = preg_replace('#^.*node_modules/#', '', $path);
            if (isset($result[$name]) && $result[$name]['version'] === ($meta['version'] ?? '')) {
                continue;
            }
            $key = isset($result[$name]) ? $name.'@'.($meta['version'] ?? '') : $name;
            $result[$key] = [
                'version' => (string) ($meta['version'] ?? ''),
                'license' => $this->npmLicense($path, $meta),
                'repo' => $this->npmRepo($path),
                'dev' => (bool) ($meta['dev'] ?? false),
                'optional' => (bool) ($meta['optional'] ?? false),
            ];
        }
        ksort($result);

        return $result;
    }

    /** Lisensi dari lockfile; bila kosong, baca package.json paket (jika node_modules terpasang). */
    private function npmLicense(string $path, array $meta): string
    {
        $license = $meta['license'] ?? null;
        if (! $license) {
            $pkg = $this->npmPackageJson($path);
            $license = $pkg['license'] ?? null;
        }

        return is_array($license) ? ($license['type'] ?? 'lihat sumber') : ($license ?: 'lihat sumber');
    }

    private function npmRepo(string $path): string
    {
        $repo = $this->npmPackageJson($path)['repository'] ?? null;
        $url = is_array($repo) ? ($repo['url'] ?? '') : (string) $repo;
        $url = preg_replace(['#^git\+#', '#^git://#', '#\.git$#'], ['', 'https://', ''], $url);
        if ($url !== '' && ! str_contains($url, '://')) {
            $url = 'https://github.com/'.$url;
        }

        return $url !== '' ? $url : 'https://www.npmjs.com/package/'.preg_replace('#^.*node_modules/#', '', $path);
    }

    private function npmPackageJson(string $path): array
    {
        static $cache = [];
        if (! array_key_exists($path, $cache)) {
            $file = base_path($path.'/package.json');
            $cache[$path] = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
        }

        return $cache[$path];
    }

    /** @return list<array{name:string,version:string,license:string,repo:string}> */
    private function composerPackages(array $packages): array
    {
        $rows = array_map(fn ($p) => [
            'name' => $p['name'],
            'version' => ltrim((string) ($p['version'] ?? ''), 'v'),
            'license' => implode(' / ', $p['license'] ?? ['lihat sumber']),
            'repo' => preg_replace('#\.git$#', '', (string) ($p['source']['url'] ?? $p['homepage'] ?? '')),
        ], $packages);
        usort($rows, fn ($a, $b) => strcmp($a['name'], $b['name']));

        return $rows;
    }

    /** Image dasar dari Dockerfile (FROM) dan docker-compose.yml (image:), tanpa image hasil build lokal. */
    private function dockerImages(): array
    {
        $images = [];
        foreach (['Dockerfile', 'nginx/Dockerfile'] as $file) {
            if (is_file(base_path($file)) && preg_match_all('/^FROM\s+(\S+)/mi', (string) file_get_contents(base_path($file)), $m)) {
                array_push($images, ...$m[1]);
            }
        }
        if (is_file(base_path('docker-compose.yml')) && preg_match_all('/^\s*image:\s*(\S+)/mi', (string) file_get_contents(base_path('docker-compose.yml')), $m)) {
            array_push($images, ...array_filter($m[1], fn ($i) => ! str_starts_with($i, 'logbook-')));
        }
        $images = array_values(array_unique($images));
        sort($images);

        return $images;
    }
}
