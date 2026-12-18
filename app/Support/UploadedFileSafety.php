<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kebijakan berkas unggahan Workspace: semua jenis berkas diterima, tetapi
 * diperlakukan sebagai data pasif.
 *
 * - Disimpan dengan nama acak TANPA ekstensi di disk privat (tidak pernah
 *   dijalankan server, tidak bisa dibuka langsung lewat web server).
 * - Nama asli dibersihkan dari karakter kontrol/bidi (trik `tugas‮fdp.exe`).
 * - Jenis MIME disimpan dari deteksi isi (finfo), bukan klaim browser.
 * - Diunduh sebagai `attachment` + `application/octet-stream` + nosniff +
 *   CSP sandbox, sehingga browser tidak pernah merender/menjalankan isinya.
 * - Pratinjau inline hanya untuk PDF, gambar raster dan teks polos yang isinya
 *   sudah diverifikasi saat disajikan.
 */
class UploadedFileSafety
{
    /** Ekstensi yang dapat menjalankan program/skrip/makro atau merender halaman web. */
    public const RISKY_EXTENSIONS = [
        // Program & penginstal
        'exe', 'msi', 'msix', 'msp', 'com', 'scr', 'pif', 'cpl', 'dll', 'sys', 'ocx',
        'apk', 'aab', 'xapk', 'ipa', 'app', 'dmg', 'pkg', 'deb', 'rpm', 'appimage', 'run', 'jar',
        // Skrip
        'bat', 'cmd', 'ps1', 'psm1', 'vbs', 'vbe', 'js', 'jse', 'wsf', 'wsh', 'hta', 'sh', 'bash',
        // Pintasan, registri, citra disk, bantuan terkompilasi
        'lnk', 'reg', 'inf', 'scf', 'url', 'iso', 'img', 'vhd', 'vhdx', 'msc', 'chm',
        // Office bermakro
        'docm', 'dotm', 'xlsm', 'xltm', 'xlam', 'pptm', 'potm', 'ppam', 'ppsm', 'sldm',
        // Konten web aktif
        'html', 'htm', 'xhtml', 'shtml', 'svg', 'svgz', 'mht', 'mhtml',
    ];

    /** Gambar raster yang boleh dipratinjau (SVG sengaja dikecualikan). */
    public const IMAGE_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'webp'];

    private const IMAGE_MIMES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    /** Teks polos yang boleh dipratinjau sebagai text/plain (HTML/SVG/XML tidak). */
    public const TEXT_EXTENSIONS = [
        'txt', 'md', 'csv', 'tsv', 'log', 'json', 'yaml', 'yml', 'ini', 'cfg', 'conf', 'toml',
        'tex', 'bib', 'r', 'py', 'm', 'sql', 'c', 'h', 'cpp', 'java', 'kt', 'php', 'go', 'rs',
    ];

    /** Batas ukuran pratinjau teks; lebih besar → unduh. */
    public const TEXT_PREVIEW_MAX_BYTES = 2 * 1024 * 1024;

    /**
     * Simpan unggahan dengan nama acak tanpa ekstensi. Mengembalikan path relatif
     * di disk, atau false bila gagal.
     */
    public static function store(UploadedFile $file, string $directory, string $disk = 'local'): string|false
    {
        return $file->storeAs(trim($directory, '/'), Str::random(40), $disk);
    }

    /** Nama asli yang aman ditampilkan & dipakai di Content-Disposition. */
    public static function cleanName(?string $name, string $fallback = 'berkas'): string
    {
        $name = basename(str_replace('\\', '/', (string) $name));
        if (! mb_check_encoding($name, 'UTF-8')) {
            $name = mb_convert_encoding($name, 'UTF-8', 'UTF-8');
        }

        // C0/C1 control, bidi override/isolate/mark, zero-width & BOM.
        $name = preg_replace('/[\x{0000}-\x{001F}\x{007F}-\x{009F}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{2066}-\x{2069}\x{FEFF}]/u', '', $name) ?? '';
        $name = preg_replace('/\s+/u', ' ', $name) ?? '';
        $name = rtrim(trim($name), '. ');

        if ($name === '' || $name === '.' || $name === '..') {
            return $fallback;
        }

        if (mb_strlen($name) > 200) {
            $ext = self::extension($name);
            $keep = $ext !== '' && mb_strlen($ext) <= 15 ? '.'.$ext : '';
            $name = rtrim(mb_substr($name, 0, 200 - mb_strlen($keep)), '. ').$keep;
        }

        return $name;
    }

    /** MIME hasil deteksi isi berkas (finfo), fallback octet-stream. */
    public static function detectedMime(UploadedFile $file): string
    {
        try {
            $mime = $file->getMimeType();
        } catch (\Throwable) {
            $mime = null;
        }

        return $mime ? strtolower($mime) : 'application/octet-stream';
    }

    public static function extension(?string $name): string
    {
        return strtolower((string) pathinfo((string) $name, PATHINFO_EXTENSION));
    }

    public static function isRisky(?string $name): bool
    {
        return in_array(self::extension($name), self::RISKY_EXTENSIONS, true);
    }

    public static function riskWarning(?string $name): string
    {
        $ext = self::extension($name);

        return 'Berkas .'.$ext.' dapat menjalankan program, skrip, makro, atau halaman web di komputer Anda. '
            .'Unduh hanya jika Anda mengenal pengunggahnya dan memang membutuhkannya. Lanjutkan mengunduh?';
    }

    /**
     * Jenis pratinjau menurut metadata (untuk UI, tanpa membaca disk).
     * Kebenaran isinya tetap diverifikasi saat disajikan.
     */
    public static function previewKindFor(?string $name, ?string $mime): ?string
    {
        $ext = self::extension($name);
        $mime = strtolower((string) $mime);

        if ($ext === 'pdf' || str_contains($mime, 'pdf')) {
            return 'pdf';
        }
        if (in_array($ext, self::IMAGE_EXTENSIONS, true)) {
            return 'image';
        }
        if (in_array($ext, self::TEXT_EXTENSIONS, true)) {
            return 'text';
        }

        return null;
    }

    /**
     * Jenis pratinjau setelah memverifikasi isi berkas di disk.
     *
     * @return array{0: string, 1: string}|null [kind, content-type]
     */
    public static function verifiedPreview(string $absolutePath, ?string $name, ?string $mime): ?array
    {
        $kind = self::previewKindFor($name, $mime);
        if ($kind === null || ! is_file($absolutePath) || ! is_readable($absolutePath)) {
            return null;
        }

        $handle = @fopen($absolutePath, 'rb');
        if ($handle === false) {
            return null;
        }
        $head = (string) fread($handle, 1024);
        fclose($handle);

        if ($kind === 'pdf') {
            return str_contains($head, '%PDF-') ? ['pdf', 'application/pdf'] : null;
        }

        if ($kind === 'image') {
            $detected = strtolower((string) (new \finfo(FILEINFO_MIME_TYPE))->file($absolutePath));

            return in_array($detected, self::IMAGE_MIMES, true) ? ['image', $detected] : null;
        }

        // text
        $size = (int) @filesize($absolutePath);
        if ($size > self::TEXT_PREVIEW_MAX_BYTES) {
            return null;
        }
        $content = (string) @file_get_contents($absolutePath);
        if (str_contains($content, "\0") || ! mb_check_encoding($content, 'UTF-8')) {
            return null;
        }

        return ['text', 'text/plain; charset=UTF-8'];
    }

    /** Header pasif untuk setiap respons berkas unggahan. */
    public static function passiveHeaders(): array
    {
        return [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'self'; sandbox",
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'X-Download-Options' => 'noopen',
            'Cache-Control' => 'private, no-transform',
        ];
    }

    /** Unduhan: selalu attachment + octet-stream, apa pun jenisnya. */
    public static function download(string $path, ?string $name, string $disk = 'local'): Response
    {
        $storage = Storage::disk($disk);
        abort_unless($path !== '' && $storage->exists($path), 404, 'Berkas tidak ditemukan.');

        return $storage->download($path, self::cleanName($name), self::passiveHeaders() + [
            'Content-Type' => 'application/octet-stream',
        ]);
    }

    /**
     * Pratinjau inline bila isinya terverifikasi PDF/gambar/teks; selain itu
     * jatuh ke unduhan attachment.
     */
    public static function preview(string $path, ?string $name, ?string $mime, string $disk = 'local'): Response
    {
        $storage = Storage::disk($disk);
        abort_unless($path !== '' && $storage->exists($path), 404, 'Berkas tidak ditemukan.');

        $verified = self::verifiedPreview($storage->path($path), $name, $mime);
        if ($verified === null) {
            return self::download($path, $name, $disk);
        }

        [$kind, $contentType] = $verified;
        $headers = self::passiveHeaders();
        if ($kind === 'pdf') {
            // Penampil PDF bawaan browser diblokir di dokumen ber-CSP sandbox.
            // Isi sudah terverifikasi PDF dan disajikan dengan nosniff.
            $headers['Content-Security-Policy'] = "frame-ancestors 'self'";
        }

        return $storage->response($path, self::cleanName($name), $headers + [
            'Content-Type' => $contentType,
        ], 'inline');
    }
}
