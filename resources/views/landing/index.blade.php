@extends('layouts.public')

@section('head-extra')
<script type="application/ld+json">
{
    "@context": "https://schema.org",
    "@type": "FAQPage",
    "mainEntity": [
        {
            "@type": "Question",
            "name": "Siapa yang bisa menggunakan aplikasi ini?",
            "acceptedAnswer": { "@type": "Answer", "text": "Mahasiswa, dosen pembimbing atau penguji, serta pengelola akademik. Tampilan dan akses disesuaikan dengan peran masing-masing." }
        },
        {
            "@type": "Question",
            "name": "Apakah bisa digunakan untuk Tugas Akhir dan Kerja Praktik?",
            "acceptedAnswer": { "@type": "Answer", "text": "Ya. Aplikasi mendukung alur bimbingan Tugas Akhir maupun Kerja Praktik, termasuk pencatatan progres dan peninjauan dokumen." }
        },
        {
            "@type": "Question",
            "name": "Apakah harus bergabung ke institusi dulu?",
            "acceptedAnswer": { "@type": "Answer", "text": "Tidak selalu. Dosen dapat menggunakan ruang kerja personal; pengguna institusi dapat bekerja bersama sesuai pengaturan akses institusinya." }
        },
        {
            "@type": "Question",
            "name": "Bagaimana memulai?",
            "acceptedAnswer": { "@type": "Answer", "text": "Buat akun, lengkapi data yang diminta, lalu ikuti alur sesuai peran Anda. Jika sudah memiliki akun, langsung masuk ke Dashboard." }
        }
    ]
}
</script>
@endsection

@section('content')
<a href="#konten" class="landing-skip">Lewati navigasi</a>

<header class="landing-header">
    <div class="landing-container flex items-center justify-between gap-4 h-16">
        <a href="{{ route('landing') }}" class="flex items-center gap-2.5 min-w-0 font-heading font-extrabold tracking-tight text-text-primary" aria-label="{{ $appName }} — Beranda">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center">@include('partials.logo-mark')</span>
            <span data-header-app-name class="hidden sm:inline truncate text-sm sm:text-base">{{ $appName }}</span>
        </a>
        <nav aria-label="Navigasi utama" class="hidden lg:flex items-center gap-7 text-sm font-medium text-text-secondary">
            <a href="#alur" class="hover:text-text-primary transition-colors">Alur</a>
            <a href="#fitur" class="hover:text-text-primary transition-colors">Fitur</a>
            <a href="#peran" class="hover:text-text-primary transition-colors">Peran</a>
            <a href="#faq" class="hover:text-text-primary transition-colors">FAQ</a>
            <a href="{{ auth()->check() ? route('petunjuk.index') : route('petunjuk.public') }}" class="hover:text-text-primary transition-colors">Panduan</a>
        </nav>
        <div class="flex items-center gap-1.5 shrink-0">
            <button type="button" data-theme-toggle class="landing-icon-button" aria-label="Ganti mode gelap atau terang" title="Mode gelap/terang">
                <span data-icon-dark class="material-symbols-outlined icon-md">dark_mode</span>
                <span data-icon-light class="material-symbols-outlined icon-md hidden">light_mode</span>
            </button>
            @auth
                <a href="{{ route('dashboard') }}" class="landing-button landing-button-primary hidden sm:inline-flex">Ke Dashboard <span aria-hidden="true">↗</span></a>
            @else
                <a href="{{ route('login') }}" class="landing-nav-link hidden sm:inline-flex">Masuk</a>
                <a href="{{ route('register') }}" class="landing-button landing-button-primary hidden sm:inline-flex">Daftar gratis <span aria-hidden="true">↗</span></a>
            @endauth
            <button type="button" id="landing-menu-toggle" class="landing-icon-button lg:hidden" aria-label="Buka navigasi" aria-controls="landing-mobile-nav" aria-expanded="false">
                <span class="material-symbols-outlined icon-md" aria-hidden="true">menu</span>
            </button>
        </div>
    </div>
    <nav id="landing-mobile-nav" aria-label="Navigasi seluler" class="landing-mobile-nav hidden lg:hidden" hidden>
        <div class="landing-container flex flex-col gap-1 pb-4 text-sm font-medium">
            <a href="#alur">Alur</a><a href="#fitur">Fitur</a><a href="#peran">Peran</a><a href="#faq">FAQ</a><a href="{{ auth()->check() ? route('petunjuk.index') : route('petunjuk.public') }}">Panduan</a>
            @auth
                <a href="{{ route('dashboard') }}" class="sm:hidden landing-accent-blue">Ke Dashboard</a>
            @else
                <a href="{{ route('login') }}" class="sm:hidden">Masuk</a><a href="{{ route('register') }}" class="sm:hidden landing-accent-blue">Daftar gratis</a>
            @endauth
        </div>
    </nav>
</header>

<main id="konten">
    {{-- 1. Hero --}}
    <section class="landing-hero" aria-labelledby="hero-title">
        <div class="landing-container flex flex-col items-center text-center gap-10">
            <div>
                <span class="landing-pill"><b>TA &amp; KP</b> Dari entri pertama sampai sidang terakhir</span>
                <h1 id="hero-title" class="landing-display">Bimbingan yang tertata, <span class="landing-accent-gold">kemajuan yang terlihat.</span></h1>
                <p class="landing-hero-sub">Mahasiswa dan dosen mencatat progres, memberi umpan balik pada dokumen, dan menuntaskan revisi dalam satu tempat.</p>
                <div class="landing-cta-row justify-center">
                    @auth
                        <a href="{{ route('dashboard') }}" class="landing-button landing-button-primary landing-button-large">Ke Dashboard <span aria-hidden="true">↗</span></a>
                    @else
                        <a href="{{ route('register') }}" class="landing-button landing-button-primary landing-button-large">Buat akun gratis <span aria-hidden="true">↗</span></a>
                    @endauth
                    <a href="#alur" class="landing-button landing-button-ghost landing-button-large"><span class="material-symbols-outlined icon-md" aria-hidden="true">play_circle</span> Lihat cara kerjanya</a>
                </div>
                <ul class="landing-roles" aria-label="Pengguna">
                    <li><span class="material-symbols-outlined icon-sm" aria-hidden="true">check_circle</span>Mahasiswa</li>
                    <li><span class="material-symbols-outlined icon-sm" aria-hidden="true">check_circle</span>Dosen pembimbing &amp; penguji</li>
                    <li><span class="material-symbols-outlined icon-sm" aria-hidden="true">check_circle</span>Pengelola program</li>
                </ul>
            </div>

            <figure class="landing-hero-shot">
                <div class="landing-browser">
                    <div class="landing-browser-bar" aria-hidden="true"><span class="landing-browser-dots"><i></i><i></i><i></i></span><span class="landing-browser-url">{{ parse_url(url('/'), PHP_URL_HOST) }}/dashboard</span></div>
                    <img src="{{ $dashboardImages['mahasiswa'] }}" alt="Dashboard mahasiswa: ringkasan progres dan aktivitas bimbingan" width="1705" height="922" fetchpriority="high">
                </div>
                <figcaption class="sr-only">Dashboard mahasiswa</figcaption>
                <div class="landing-chip landing-chip-1" aria-hidden="true"><span class="landing-chip-icon text-status-success material-symbols-outlined">task_alt</span><span><strong>Revisi Bab 3 disetujui</strong><small>Sesi bimbingan #7</small></span></div>
                <div class="landing-chip landing-chip-2" aria-hidden="true"><span class="landing-chip-icon text-accent-orange material-symbols-outlined">rate_review</span><span><strong>2 komentar baru di PDF</strong><small>Halaman 14 · Metodologi</small></span></div>
                <div class="landing-chip landing-chip-3" aria-hidden="true"><span class="landing-chip-icon text-accent-blue material-symbols-outlined">event_available</span><span><strong>Seminar proposal dijadwalkan</strong><small>Undangan terkirim ke dosen</small></span></div>
            </figure>
        </div>
    </section>

    {{-- 2. Masalah → solusi --}}
    <section class="landing-section" aria-labelledby="masalah-title">
        <div class="landing-container">
            <div class="landing-sec-head">
                <div><span class="landing-section-label">KENAPA PERLU SATU TEMPAT?</span><h2 id="masalah-title" class="landing-heading mt-3">Bimbingan tidak harus <span class="landing-accent-blue">tercecer.</span></h2></div>
                <p class="text-text-secondary leading-relaxed max-w-md">Saat waktunya meninjau progres, tidak ada lagi yang perlu menyusun ulang dari awal.</p>
            </div>
            <div class="landing-ps">
                <div class="landing-ps-card landing-ps-before">
                    <h3><span class="material-symbols-outlined icon-md text-text-secondary" aria-hidden="true">scatter_plot</span> Sebelumnya</h3>
                    <ul class="landing-scatter">
                        <li><span class="material-symbols-outlined icon-sm" aria-hidden="true">menu_book</span>Catatan di buku</li>
                        <li><span class="material-symbols-outlined icon-sm" aria-hidden="true">chat</span>Revisi di grup chat</li>
                        <li><span class="material-symbols-outlined icon-sm" aria-hidden="true">folder</span>Berkas di folder berbeda</li>
                        <li><span class="material-symbols-outlined icon-sm" aria-hidden="true">mail</span>Undangan via email</li>
                        <li><span class="material-symbols-outlined icon-sm" aria-hidden="true">help</span>"Versi terbaru yang mana?"</li>
                    </ul>
                </div>
                <div class="landing-ps-arrow" aria-hidden="true"><span class="material-symbols-outlined">arrow_forward</span></div>
                <div class="landing-ps-card landing-ps-after">
                    <h3><span class="material-symbols-outlined icon-md landing-accent-blue" aria-hidden="true">hub</span> Di {{ $appName }}</h3>
                    <ul class="landing-flow">
                        <li><span class="material-symbols-outlined" aria-hidden="true">edit_note</span>Entri logbook sesi bimbingan<b>TERCATAT</b></li>
                        <li><span class="material-symbols-outlined" aria-hidden="true">picture_as_pdf</span>Dokumen + anotasi dosen<b>TERHUBUNG</b></li>
                        <li><span class="material-symbols-outlined" aria-hidden="true">fact_check</span>Revisi &amp; status review<b>TERPANTAU</b></li>
                    </ul>
                </div>
            </div>
        </div>
    </section>

    {{-- 3. Alur TA | KP --}}
    @include('landing.partials.ta-journey')

    {{-- 4. Fitur --}}
    <section id="fitur" class="landing-section" aria-labelledby="fitur-title">
        <div class="landing-container">
            <div class="landing-sec-head"><div><span class="landing-section-label">ALAT UNTUK SETIAP LANGKAH</span><h2 id="fitur-title" class="landing-heading mt-3">Semua yang dibutuhkan, <span class="landing-accent-blue">tanpa memutus alur.</span></h2></div></div>
            <div class="landing-bento">
                <article class="landing-feature landing-feature-big">
                    <span class="landing-feature-icon text-accent-orange"><span class="material-symbols-outlined" aria-hidden="true">picture_as_pdf</span></span>
                    <h3>Review dokumen PDF inline</h3>
                    <p>Dosen menandai bagian dokumen dan memberi komentar tepat di tempatnya. Mahasiswa menindaklanjuti sampai tuntas.</p>
                    <div class="landing-pdf" aria-hidden="true">
                        <div class="landing-pdf-page"><i style="width:60%"></i><i></i><i style="width:92%"></i><i class="is-marked" style="width:78%"></i><i style="width:85%"></i><i></i><i style="width:70%"></i><i class="is-marked" style="width:50%"></i><i style="width:88%"></i></div>
                        <div class="landing-pdf-comments">
                            <div><b>Dosen · hal. 14</b>Perjelas alasan pemilihan metode sampling.</div>
                            <div class="is-resolved"><b>✓ Selesai</b>Sudah ditambahkan di subbab 3.2.</div>
                        </div>
                    </div>
                </article>
                @foreach ([
                    ['edit_document', 'Logbook & revisi', 'Catat setiap sesi, ajukan perbaikan, dan ikuti status review sampai disetujui.', 'blue'],
                    ['space_dashboard', 'Dashboard sesuai peran', 'Setiap peran melihat pekerjaan dan informasi yang relevan baginya.', 'teal'],
                    ['folder_open', 'Workspace berkas', 'Dokumen pendukung tersimpan terpusat dengan akses yang terkelola.', 'purple'],
                    ['event_available', 'Seminar & sidang', 'Undangan, materi, hingga finalisasi kelengkapan akhir.', 'orange'],
                ] as [$icon, $title, $description, $color])
                    <article class="landing-feature">
                        <span class="landing-feature-icon text-accent-{{ $color }}"><span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span></span>
                        <h3>{{ $title }}</h3>
                        <p>{{ $description }}</p>
                    </article>
                @endforeach
                <article class="landing-feature landing-feature-wide">
                    <span class="landing-feature-icon text-accent-blue"><span class="material-symbols-outlined" aria-hidden="true">forum</span></span>
                    <div><h3>Komunikasi terhubung</h3><p>Chat realtime, pengumuman, notifikasi email, dan pengingat membantu semua pihak tetap selaras.</p></div>
                    <div class="landing-chat" aria-hidden="true"><span>Pak, draft Bab 4 sudah saya unggah.</span><span>Baik, saya review sore ini.</span></div>
                </article>
            </div>
        </div>
    </section>

    {{-- 5. Peran & mode --}}
    <section id="peran" class="landing-section landing-band" aria-labelledby="peran-title">
        <div class="landing-container">
            <div class="landing-sec-head"><div><span class="landing-section-label">DIBUAT UNTUK BEKERJA BERSAMA</span><h2 id="peran-title" class="landing-heading mt-3">Satu ruang kerja, <span class="landing-accent-blue">sudut pandang yang tepat.</span></h2></div></div>
            <div class="landing-roles-grid">
                <div class="landing-role-list">
                    <article class="landing-role">
                        <span class="landing-role-icon text-accent-blue material-symbols-outlined" aria-hidden="true">school</span>
                        <div><h3>Mahasiswa</h3><p>Tahu apa yang perlu dikerjakan berikutnya.</p>
                            <ul><li>Catat bimbingan &amp; kirim revisi</li><li>Lihat umpan balik di dokumen</li><li>Ajukan seminar &amp; sidang</li></ul></div>
                    </article>
                    <article class="landing-role">
                        <span class="landing-role-icon text-accent-orange material-symbols-outlined" aria-hidden="true">co_present</span>
                        <div><h3>Dosen</h3><p>Pantau semua mahasiswa bimbingan dari satu layar.</p>
                            <ul><li>Antrean review terurut</li><li>Anotasi PDF &amp; template umpan balik</li><li>Penilaian sidang</li></ul></div>
                    </article>
                </div>
                <figure class="landing-role-shot">
                    <div class="landing-browser">
                        <div class="landing-browser-bar" aria-hidden="true"><span class="landing-browser-dots"><i></i><i></i><i></i></span><span class="landing-browser-url">{{ parse_url(url('/'), PHP_URL_HOST) }}/dashboard</span></div>
                        <img src="{{ $dashboardImages['dosen'] }}" alt="Dashboard dosen: mahasiswa bimbingan dan antrean review" width="1705" height="922" loading="lazy">
                    </div>
                    <figcaption class="sr-only">Dashboard dosen</figcaption>
                </figure>
            </div>
            <div class="landing-modes">
                <span class="landing-section-label text-text-secondary">DUA MODE</span>
                <div class="landing-mode"><span class="material-symbols-outlined icon-md landing-accent-blue" aria-hidden="true">person</span><p><b>Personal</b> · Dosen mengelola mahasiswa bimbingannya sendiri.</p></div>
                <div class="landing-mode"><span class="material-symbols-outlined icon-md landing-accent-blue" aria-hidden="true">domain</span><p><b>Institusi</b> · Tim akademik bekerja bersama dengan akses &amp; penyimpanan institusi.</p></div>
            </div>
        </div>
    </section>

    {{-- 6. FAQ + CTA akhir --}}
    <section id="faq" class="landing-section" aria-labelledby="faq-title">
        <div class="landing-container landing-end">
            <div>
                <span class="landing-section-label">PERTANYAAN UMUM</span><h2 id="faq-title" class="landing-heading mt-3 mb-6">Sebelum mulai.</h2>
                <div class="landing-faq">
                    <details><summary>Siapa yang bisa menggunakan aplikasi ini?<span class="material-symbols-outlined icon-md" aria-hidden="true">add</span></summary><p>Mahasiswa, dosen pembimbing atau penguji, serta pengelola akademik. Tampilan dan akses disesuaikan dengan peran masing-masing.</p></details>
                    <details><summary>Apakah bisa digunakan untuk Tugas Akhir dan Kerja Praktik?<span class="material-symbols-outlined icon-md" aria-hidden="true">add</span></summary><p>Ya. Aplikasi mendukung alur bimbingan Tugas Akhir maupun Kerja Praktik, termasuk pencatatan progres dan peninjauan dokumen.</p></details>
                    <details><summary>Apakah harus bergabung ke institusi dulu?<span class="material-symbols-outlined icon-md" aria-hidden="true">add</span></summary><p>Tidak selalu. Dosen dapat menggunakan ruang kerja personal; pengguna institusi dapat bekerja bersama sesuai pengaturan akses institusinya.</p></details>
                    <details><summary>Bagaimana memulai?<span class="material-symbols-outlined icon-md" aria-hidden="true">add</span></summary><p>Buat akun, lengkapi data yang diminta, lalu ikuti alur sesuai peran Anda. Jika sudah memiliki akun, langsung masuk ke Dashboard.</p></details>
                </div>
            </div>
            <div class="landing-final-cta" aria-labelledby="cta-title">
                <span class="landing-section-label landing-accent-gold">MULAI DARI SATU ENTRI</span>
                <h2 id="cta-title">Beri setiap langkah bimbingan <span class="landing-accent-gold">tempat yang semestinya.</span></h2>
                <p>Catat yang sudah dikerjakan, lihat yang perlu diperbaiki, dan lanjutkan bersama.</p>
                <div class="landing-cta-row">
                    @auth
                        <a href="{{ route('dashboard') }}" class="landing-button landing-button-primary landing-button-large">Ke Dashboard <span aria-hidden="true">↗</span></a>
                    @else
                        <a href="{{ route('register') }}" class="landing-button landing-button-primary landing-button-large">Buat akun gratis <span aria-hidden="true">↗</span></a>
                        <a href="{{ route('login') }}" class="landing-button landing-button-ghost landing-button-large">Masuk</a>
                    @endauth
                </div>
            </div>
        </div>
    </section>
</main>

@include('landing.partials.footer')
@endsection

@section('scripts')
<script>
    (function () {
        var root = document.documentElement;
        var themeButton = document.querySelector('[data-theme-toggle]');
        function syncTheme() {
            var dark = root.classList.contains('dark');
            document.querySelector('[data-icon-dark]').classList.toggle('hidden', !dark);
            document.querySelector('[data-icon-light]').classList.toggle('hidden', dark);
        }
        syncTheme();
        themeButton.addEventListener('click', function () {
            root.classList.toggle('dark');
            try { localStorage.setItem('lbta-theme', root.classList.contains('dark') ? 'dark' : 'light'); } catch (e) {}
            syncTheme();
        });

        var menuButton = document.getElementById('landing-menu-toggle');
        var menu = document.getElementById('landing-mobile-nav');
        function closeMenu() {
            menu.hidden = true;
            menu.classList.add('hidden');
            menuButton.setAttribute('aria-expanded', 'false');
            menuButton.setAttribute('aria-label', 'Buka navigasi');
        }
        menuButton.addEventListener('click', function () {
            var opening = menuButton.getAttribute('aria-expanded') !== 'true';
            menu.hidden = !opening;
            menu.classList.toggle('hidden', !opening);
            menuButton.setAttribute('aria-expanded', String(opening));
            menuButton.setAttribute('aria-label', opening ? 'Tutup navigasi' : 'Buka navigasi');
        });
        menu.querySelectorAll('a').forEach(function (link) { link.addEventListener('click', closeMenu); });
        document.addEventListener('keydown', function (event) { if (event.key === 'Escape') closeMenu(); });

        // Perjalanan TA/KP: auto-play saat terlihat, berhenti saat disentuh, hormati reduced motion.
        var journey = document.querySelector('[data-journey]');
        var motion = window.matchMedia('(prefers-reduced-motion: reduce)');
        var trackButtons = Array.from(journey.querySelectorAll('[data-journey-track]'));
        var panels = Array.from(journey.querySelectorAll('[data-journey-panel]'));
        var panel = panels[0];
        var activePhase = 0;
        var playing = !motion.matches;
        var visible = false;
        var timer = null;

        function steps() { return Array.from(panel.querySelectorAll('[data-journey-select]')); }
        function selectPhase(index) {
            var buttons = steps();
            activePhase = index;
            buttons.forEach(function (button, i) {
                button.setAttribute('aria-pressed', String(i === index));
                var step = button.closest('li');
                step.classList.toggle('is-current', i === index);
                step.classList.toggle('is-complete', i < index);
            });
            panel.querySelector('.landing-steps').style.setProperty('--progress', String(index / Math.max(buttons.length - 1, 1)));
            panel.querySelectorAll('[data-journey-detail]').forEach(function (detail, i) { detail.hidden = i !== index; });
        }
        function syncPlayback() {
            window.clearInterval(timer);
            timer = null;
            var active = playing && visible && !document.hidden && !motion.matches;
            panels.forEach(function (p) {
                var button = p.querySelector('[data-journey-play]');
                button.textContent = playing ? 'Jeda animasi' : 'Putar animasi';
                button.setAttribute('aria-pressed', String(playing));
            });
            if (active) {
                timer = window.setInterval(function () { selectPhase((activePhase + 1) % steps().length); }, 4000);
            }
        }
        trackButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                trackButtons.forEach(function (b) { b.setAttribute('aria-pressed', String(b === button)); });
                panels.forEach(function (p) { p.hidden = p.getAttribute('data-journey-panel') !== button.getAttribute('data-journey-track'); });
                panel = journey.querySelector('[data-journey-panel="' + button.getAttribute('data-journey-track') + '"]');
                selectPhase(0);
                syncPlayback();
            });
        });
        panels.forEach(function (p) {
            p.querySelector('[data-journey-play]').hidden = false;
            p.querySelector('[data-journey-play]').addEventListener('click', function () { playing = !playing; syncPlayback(); });
            p.querySelectorAll('[data-journey-select]').forEach(function (button, index) {
                button.addEventListener('click', function () { playing = false; selectPhase(index); syncPlayback(); });
            });
        });
        journey.addEventListener('focusin', function (event) {
            if (!event.target.matches('[data-journey-play]')) { playing = false; syncPlayback(); }
        });
        motion.addEventListener('change', function () { if (motion.matches) playing = false; syncPlayback(); });
        document.addEventListener('visibilitychange', syncPlayback);
        if ('IntersectionObserver' in window) {
            new IntersectionObserver(function (entries) {
                visible = entries[0].isIntersecting;
                syncPlayback();
            }, { threshold: .2 }).observe(journey);
        } else {
            visible = true;
        }
        syncPlayback();
    })();
</script>
@endsection
