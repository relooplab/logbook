<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Models\MahasiswaTa;
use App\Support\ReleaseVersion;
use Illuminate\Contracts\View\View;

class LandingController extends Controller
{
    /**
     * Pertanyaan umum beranda. Satu sumber untuk <details> dan JSON-LD FAQPage.
     *
     * @var array<int, array{0: string, 1: string}>
     */
    public const FAQ = [
        ['Siapa yang bisa menggunakan aplikasi ini?', 'Mahasiswa, dosen pembimbing atau penguji, serta pengelola akademik. Tampilan dan akses disesuaikan dengan peran masing-masing.'],
        ['Apakah bisa digunakan untuk Tugas Akhir dan Kerja Praktik?', 'Ya. Aplikasi mendukung alur bimbingan Tugas Akhir maupun Kerja Praktik, termasuk pencatatan progres dan peninjauan dokumen.'],
        ['Apakah harus bergabung ke institusi dulu?', 'Tidak selalu. Dosen dapat menggunakan ruang kerja personal; pengguna institusi dapat bekerja bersama sesuai pengaturan akses institusinya.'],
        ['Bagaimana memulai?', 'Buat akun, lengkapi data yang diminta, lalu ikuti alur sesuai peran Anda. Jika sudah memiliki akun, langsung masuk ke Dashboard.'],
    ];

    public function __invoke(): View
    {
        // Beranda tetap dapat dibuka saat database belum siap / sedang dipulihkan.
        try {
            $institution = Institution::active();
        } catch (\Throwable $e) {
            $institution = null;
        }

        return view('landing.index', [
            'appName' => $institution?->app_name ?: config('app.name'),
            'institutionName' => $institution?->institution_name,
            'adminContactEmail' => $institution?->admin_contact_email,
            'version' => ReleaseVersion::get(),
            'taPhases' => MahasiswaTa::FASES,
            'kpPhases' => MahasiswaTa::FASES_KP,
            'faqs' => self::FAQ,
            'faqJsonLd' => json_encode([
                '@context' => 'https://schema.org',
                '@type' => 'FAQPage',
                'mainEntity' => array_map(fn (array $qa) => [
                    '@type' => 'Question',
                    'name' => $qa[0],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $qa[1]],
                ], self::FAQ),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG),
        ]);
    }
}
