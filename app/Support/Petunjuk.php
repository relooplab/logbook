<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;

/**
 * Halaman Petunjuk: membaca docs/PETUNJUK.md (satu sumber konten, juga
 * terbaca di GitHub) lalu memecahnya menjadi grup & topik.
 *
 * Struktur file yang diharapkan:
 *   ## A. Umum ...        -> grup "a" (semua peran)
 *   ## B. Mahasiswa       -> grup "b" (mahasiswa)
 *   ## C. Dosen           -> grup "c" (dosen)
 *   ### B3. ★ Judul topik -> topik "b3" (★ = langkah pertama)
 *
 * Setiap user hanya melihat grup yang relevan dengan perannya; topik di
 * luar perannya tidak dapat dibuka (404) dan tautan silang ke topik itu
 * ditampilkan sebagai teks biasa.
 */
class Petunjuk
{
    public const SOURCE = 'docs/PETUNJUK.md';

    /** Peran yang boleh membuka tiap grup. */
    private const AUDIENCE = [
        'a' => ['mahasiswa', 'dosen'],
        'b' => ['mahasiswa'],
        'c' => ['dosen'],
    ];

    private static ?array $parsed = null;

    /** Topik yang boleh dibaca tanpa login. */
    public const PUBLIC_TOPICS = ['a1'];

    /**
     * Hasil parse: ['intro' => string, 'groups' => [key => [...]], 'topics' => [code => [...]]].
     */
    public static function parse(): array
    {
        if (self::$parsed !== null) {
            return self::$parsed;
        }

        $path = base_path(self::SOURCE);
        $lines = is_file($path) ? preg_split('/\R/u', file_get_contents($path)) : [];

        $intro = [];
        $groups = [];
        $topics = [];
        $group = null;
        $topic = null;

        foreach ($lines as $line) {
            if (preg_match('/^##\s+([A-Z])\.\s+(.+?)\s*$/u', $line, $m)) {
                $group = strtolower($m[1]);
                $topic = null;
                $groups[$group] = [
                    'key' => $group,
                    'title' => trim($m[2]),
                    'intro' => [],
                    'topics' => [],
                ];

                continue;
            }

            if ($group !== null && preg_match('/^###\s+([A-Z])(\d+)\.\s+(.+?)\s*$/u', $line, $m)) {
                $code = strtolower($m[1]).$m[2];
                $title = trim($m[3]);
                $star = str_starts_with($title, '★');
                $topic = $code;
                $topics[$code] = [
                    'code' => $code,
                    'label' => strtoupper($code),
                    'group' => $group,
                    'title' => trim(preg_replace('/^★\s*/u', '', $title)),
                    'star' => $star,
                    'body' => [],
                ];
                $groups[$group]['topics'][] = $code;

                continue;
            }

            if ($topic !== null) {
                $topics[$topic]['body'][] = $line;
            } elseif ($group !== null) {
                $groups[$group]['intro'][] = $line;
            } else {
                $intro[] = $line;
            }
        }

        foreach ($topics as &$t) {
            $t['body'] = self::trimSeparators(implode("\n", $t['body']));
        }
        unset($t);
        foreach ($groups as &$g) {
            $g['intro'] = self::trimSeparators(implode("\n", $g['intro']));
        }
        unset($g);

        return self::$parsed = [
            'intro' => self::cleanIntro(implode("\n", $intro)),
            'groups' => $groups,
            'topics' => $topics,
        ];
    }

    /** Kunci grup yang boleh dilihat user (urut sesuai dokumen). */
    public static function groupsFor(User $user): array
    {
        $groups = self::parse()['groups'];

        // Admin/system admin melihat seluruh panduan.
        if ($user->isAdmin()) {
            return array_keys($groups);
        }

        $roles = array_filter([
            $user->isMahasiswa() ? 'mahasiswa' : null,
            $user->isDosen() ? 'dosen' : null,
        ]);

        return array_values(array_filter(array_keys($groups), function ($key) use ($roles) {
            $audience = self::AUDIENCE[$key] ?? [];

            return (bool) array_intersect($audience, $roles);
        }));
    }

    /** Navigasi sidebar untuk user: grup beserta topiknya. */
    public static function navFor(User $user): array
    {
        $data = self::parse();

        return array_map(fn ($key) => [
            'key' => $key,
            'title' => $data['groups'][$key]['title'],
            'intro' => $data['groups'][$key]['intro'],
            'topics' => array_map(fn ($c) => $data['topics'][$c], $data['groups'][$key]['topics']),
        ], self::groupsFor($user));
    }

    /** Daftar kode topik yang boleh dibuka user, urut sesuai dokumen. */
    public static function topicCodesFor(User $user): array
    {
        $codes = [];
        foreach (self::navFor($user) as $group) {
            foreach ($group['topics'] as $topic) {
                $codes[] = $topic['code'];
            }
        }

        return $codes;
    }

    public static function canView(User $user, string $code): bool
    {
        return in_array($code, self::topicCodesFor($user), true);
    }

    public static function topic(string $code): ?array
    {
        return self::parse()['topics'][$code] ?? null;
    }

    /** Topik ★ (langkah pertama) yang relevan untuk user. */
    public static function firstSteps(User $user): array
    {
        $topics = self::parse()['topics'];

        return array_values(array_filter(
            array_map(fn ($c) => $topics[$c], self::topicCodesFor($user)),
            fn ($t) => $t['star']
        ));
    }

    /** Render markdown topik/intro menjadi HTML aman untuk ditampilkan. */
    public static function render(string $markdown, ?User $user): string
    {
        $markdown = self::filterByRole($markdown, $user);

        // Path gambar relatif (agar tetap tampil di GitHub) -> URL aset publik.
        // ?v=<mtime> agar browser mengambil ulang gambar yang diganti (tanpa ini
        // cache heuristik browser bisa menahan gambar lama berhari-hari).
        $base = rtrim(asset('images/petunjuk'), '/');
        $markdown = preg_replace_callback(
            '#\.\./public/images/petunjuk/([A-Za-z0-9_.-]+\.webp)#',
            function ($m) use ($base) {
                $path = public_path('images/petunjuk/'.$m[1]);
                $v = is_file($path) ? '?v='.filemtime($path) : '';

                return $base.'/'.$m[1].$v;
            },
            $markdown
        );

        $env = new Environment(['html_input' => 'strip', 'allow_unsafe_links' => false]);
        $env->addExtension(new CommonMarkCoreExtension);
        $env->addExtension(new GithubFlavoredMarkdownExtension);
        $html = (string) (new MarkdownConverter($env))->convert($markdown);

        // Gambar berdiri sendiri -> <figure> dengan keterangan dari alt.
        $html = preg_replace_callback(
            '#<p>\s*<img src="([^"]+)" alt="([^"]*)"\s*/?>\s*</p>#u',
            fn ($m) => '<figure><a href="'.$m[1].'" target="_blank" rel="noopener"><img src="'.$m[1].'" alt="'.$m[2].'" loading="lazy"></a>'
                .($m[2] !== '' ? '<figcaption>'.$m[2].'</figcaption>' : '').'</figure>',
            $html
        );

        // Tautan silang "#b7-..." -> URL topik; topik di luar peran user jadi teks biasa.
        // Tamu (tanpa login) hanya punya akses ke topik publik.
        $allowed = $user ? self::topicCodesFor($user) : self::PUBLIC_TOPICS;
        $html = preg_replace_callback(
            '#<a href="\#([a-z])(\d+)-[^"]*">(.*?)</a>#u',
            function ($m) use ($allowed) {
                $code = $m[1].$m[2];

                return in_array($code, $allowed, true)
                    ? '<a href="'.route('petunjuk.show', $code).'">'.$m[3].'</a>'
                    : '<span class="petunjuk-xref-off">'.$m[3].'</span>';
            },
            $html
        );

        // Tabel lebar bisa digeser di layar kecil.
        $html = str_replace(['<table>', '</table>'], ['<div class="petunjuk-table"><table>', '</table></div>'], $html);

        return $html;
    }

    /** Ringkasan satu baris (untuk kartu indeks): kalimat pertama isi topik. */
    public static function summary(array $topic): string
    {
        foreach (preg_split('/\R/u', $topic['body']) as $line) {
            $line = trim($line);
            if ($line === '' || preg_match('/^(\||!\[|>|#|<|-{3}|\d+\.|[-*]\s)/', $line) || str_starts_with($line, '**')) {
                continue;
            }
            $plain = trim(preg_replace('/\[([^\]]+)\]\([^)]+\)/', '$1', str_replace(['**', '*'], '', $line)));

            return Str::limit($plain, 140);
        }

        return '';
    }

    /** Untuk pengujian: reset cache parse. */
    public static function flush(): void
    {
        self::$parsed = null;
    }

    /**
     * Blok khusus peran di dalam topik umum:
     *   <!-- peran: dosen --> ... <!-- /peran -->
     * Komentar HTML tidak terlihat di GitHub, jadi dokumen tetap terbaca utuh di sana.
     */
    public static function filterByRole(string $markdown, ?User $user): string
    {
        // Tamu melihat semua blok peran (belum tahu akan mendaftar sebagai apa).
        if ($user === null) {
            return preg_replace('/<!--\s*\/?peran(:[^>]*)?-->/u', '', $markdown) ?? $markdown;
        }

        $roles = array_filter([
            $user->isMahasiswa() ? 'mahasiswa' : null,
            $user->isDosen() ? 'dosen' : null,
        ]);
        $isAdmin = $user->isAdmin();

        return preg_replace_callback(
            '/<!--\s*peran:\s*([a-z,\s]+?)\s*-->(.*?)<!--\s*\/peran\s*-->/su',
            function ($m) use ($roles, $isAdmin) {
                $target = array_map('trim', explode(',', $m[1]));

                return ($isAdmin || array_intersect($target, $roles)) ? $m[2] : '';
            },
            $markdown
        ) ?? $markdown;
    }

    private static function trimSeparators(string $md): string
    {
        $lines = preg_split('/\R/u', trim($md));
        while ($lines && in_array(trim($lines[0]), ['---', ''], true)) {
            array_shift($lines);
        }
        while ($lines && in_array(trim(end($lines)), ['---', ''], true)) {
            array_pop($lines);
        }

        return implode("\n", $lines);
    }

    /** Buang judul H1 dan daftar isi dari pembuka (sidebar menggantikannya). */
    private static function cleanIntro(string $md): string
    {
        $out = [];
        $inToc = false;
        foreach (preg_split('/\R/u', $md) as $line) {
            $t = trim($line);
            if (str_starts_with($t, '# ')) {
                continue;
            }
            if ($t === '**Daftar isi**') {
                $inToc = true;

                continue;
            }
            if ($inToc && ($t === '' || str_starts_with($t, '- ['))) {
                continue;
            }
            $inToc = false;
            $out[] = $line;
        }

        return self::trimSeparators(implode("\n", $out));
    }
}
