@extends('layouts.public')

@php
    $home = route('landing');
    $guide = auth()->check() ? route('petunjuk.index') : route('petunjuk.public');
    // Kartu bimbingan contoh di hero: [tanggal kertas, tanggal digital, topik, keadaan]
    $sheetRows = [
        ['3/9', '3 Sep', 'Judul & latar belakang', 'acc'],
        ['17/9', '17 Sep', 'Bab I – rumusan masalah', 'acc'],
        ['1/10', '1 Okt', 'Bab II – tinjauan pustaka', 'revisi'],
        ['15/10', '15 Okt', 'Bab III – metode sampling', 'menunggu'],
    ];
    $parafPaths = [
        'M3 21c7-14 12 6 19-6s9-9 12 2 10-12 16-3 6 8 12-4 6-2 9 0',
        'M3 18c9-12 10 8 18-2s8-10 13 1 9-9 15-2 7 9 13-3 5-3 9-1',
    ];
    $statusChip = [
        'acc' => ['landing-chip-ok', 'check', \App\Models\LogbookEntry::STATUS_LABELS['approved']],
        'revisi' => ['landing-chip-warn', 'edit_note', \App\Models\LogbookEntry::STATUS_LABELS['revisi']],
        'menunggu' => ['landing-chip-info', 'schedule', \App\Models\LogbookEntry::STATUS_LABELS['submitted']],
    ];
@endphp

@section('head-extra')
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,700&family=Caveat:wght@600;700&family=Source+Serif+4:opsz,wght@8..60,400;8..60,600;8..60,700&display=swap" rel="stylesheet">
@vite('resources/css/landing.css')
<script>
    // Progressive enhancement: konten tersembunyi untuk animasi hanya bila JS beranda benar-benar berjalan.
    (function (h) {
        h.classList.add('landing-js');
        setTimeout(function () { if (!h.classList.contains('landing-ready')) h.classList.remove('landing-js'); }, 3000);
    })(document.documentElement);
</script>
<script type="application/ld+json">
{!! $faqJsonLd !!}
</script>
@endsection

@section('content')
<a href="#konten" class="landing-skip">Lewati navigasi</a>

<header class="landing-header">
    <div class="landing-container flex items-center justify-between gap-4 h-16">
        <a href="{{ $home }}" class="flex items-center gap-2.5 min-w-0 font-heading font-extrabold tracking-tight text-text-primary" aria-label="{{ $appName }} — Beranda">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center">@include('partials.logo-mark')</span>
            <span data-header-app-name class="hidden sm:inline truncate text-sm sm:text-base">{{ $appName }}</span>
        </a>
        <nav aria-label="Navigasi utama" class="hidden lg:flex items-center gap-5 text-sm font-medium text-text-secondary [&>a]:px-1 [&>a]:py-2">
            <a href="#alur" class="hover:text-text-primary transition-colors">Alur</a>
            <a href="#fitur" class="hover:text-text-primary transition-colors">Fitur</a>
            <a href="#peran" class="hover:text-text-primary transition-colors">Peran</a>
            <a href="#faq" class="hover:text-text-primary transition-colors">FAQ</a>
            <a href="{{ $guide }}" class="hover:text-text-primary transition-colors">Panduan</a>
            <a href="{{ route('privacy') }}" class="hover:text-text-primary transition-colors" title="Kebijakan Privasi" aria-label="Kebijakan Privasi">Privasi</a>
            <a href="{{ route('terms') }}" class="hover:text-text-primary transition-colors" title="Ketentuan Layanan" aria-label="Ketentuan Layanan">Ketentuan</a>
        </nav>
        <div class="flex items-center gap-1.5 shrink-0">
            <button type="button" data-theme-toggle class="landing-icon-button" aria-label="Ganti mode gelap atau terang" title="Mode gelap/terang">
                <span data-icon-dark class="material-symbols-outlined icon-md" aria-hidden="true">dark_mode</span>
                <span data-icon-light class="material-symbols-outlined icon-md hidden" aria-hidden="true">light_mode</span>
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
            <a href="#alur">Alur</a><a href="#fitur">Fitur</a><a href="#peran">Peran</a><a href="#faq">FAQ</a><a href="{{ $guide }}">Panduan</a><a href="{{ route('privacy') }}" title="Kebijakan Privasi" aria-label="Kebijakan Privasi">Privasi</a><a href="{{ route('terms') }}" title="Ketentuan Layanan" aria-label="Ketentuan Layanan">Ketentuan</a>
            @auth
                <a href="{{ route('dashboard') }}" class="sm:hidden landing-accent-blue">Ke Dashboard</a>
            @else
                <a href="{{ route('login') }}" class="sm:hidden">Masuk</a><a href="{{ route('register') }}" class="sm:hidden landing-accent-blue">Daftar gratis</a>
            @endauth
        </div>
    </nav>
</header>

<main id="konten" tabindex="-1" class="landing-home outline-none">
    {{-- 1. Hero: kartu bimbingan kertas menjadi entri Logbook --}}
    <section class="landing-hero" aria-labelledby="hero-title">
        <div class="landing-container landing-hero-grid">
            <div class="landing-enter">
                <span class="landing-pill"><b>TA &amp; KP</b> Dari entri pertama sampai sidang terakhir</span>
                <h1 id="hero-title" class="landing-display">Bimbingan yang tertata, <span class="landing-accent-gold">kemajuan yang terlihat.</span></h1>
                <p class="landing-lead">Kartu bimbingan, catatan di buku, dan revisi di grup chat pindah ke satu logbook. Mahasiswa mencatat sesi, dosen memberi umpan balik di dokumen, dan setiap revisi tuntas di tempatnya.</p>
                <div class="landing-cta-row">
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

            <figure data-sheet-stage>
                <div class="landing-sheet" data-sheet role="img" aria-label="Ilustrasi: kartu bimbingan kertas berisi empat sesi berubah menjadi entri {{ $appName }} dengan status Disetujui, Revisi Diminta, dan Menunggu Review">
                    <div class="landing-sheet-head landing-stack" aria-hidden="true">
                        <div class="is-paper"><p class="landing-sheet-title">KARTU BIMBINGAN TUGAS AKHIR</p><p class="landing-sheet-sub">Program Studi Teknik Lingkungan</p></div>
                        <div class="is-digi"><span class="landing-avatar">PA</span><div><b>Putri Ayu Ramadhani</b><div class="landing-progress mt-0.5">TA · Seminar Proposal</div></div></div>
                    </div>
                    <div class="landing-sheet-meta landing-stack" aria-hidden="true">
                        <div class="is-paper"><span>Nama: <span class="landing-hand">Putri Ayu R.</span></span><span>NIM: <span class="landing-hand">200407011</span></span><span>Pembimbing: <span class="landing-hand">Dr. Andi P.</span></span></div>
                        <div class="is-digi landing-progress"><span>2 dari 7 sesi disetujui</span><span class="landing-progress-bar"><i data-sheet-bar></i></span></div>
                    </div>
                    <div class="landing-sheet-table" aria-hidden="true">
                        <div class="landing-sheet-row landing-sheet-thead">
                            <span class="landing-stack"><span class="is-paper">No</span><span class="is-digi">Sesi</span></span>
                            <span class="landing-stack"><span class="is-paper">Tanggal</span><span class="is-digi">Tanggal</span></span>
                            <span class="landing-stack"><span class="is-paper">Materi bimbingan</span><span class="is-digi">Topik</span></span>
                            <span class="landing-stack"><span class="is-paper">Paraf dosen</span><span class="is-digi">Status</span></span>
                        </div>
                        @foreach ($sheetRows as $i => [$paperDate, $digiDate, $topic, $state])
                            <div class="landing-sheet-row" style="--i:{{ $i }}" data-sheet-row>
                                <span class="landing-sheet-no">{{ $i + 1 }}</span>
                                <span class="landing-sheet-cell landing-stack"><span class="is-paper landing-hand">{{ $paperDate }}</span><span class="is-digi landing-mono">{{ $digiDate }}</span></span>
                                <span class="landing-sheet-cell landing-stack"><span class="is-paper landing-hand">{{ $topic }}</span><span class="is-digi">{{ str_replace(' – ', ' · ', $topic) }}</span></span>
                                <span class="landing-sheet-cell landing-stack">
                                    <span class="is-paper landing-sign">
                                        @if ($state === 'acc')
                                            <span class="landing-hand">ACC</span><svg class="landing-paraf" viewBox="0 0 74 30"><path d="{{ $parafPaths[$i % 2] }}"/></svg>
                                        @elseif ($state === 'revisi')
                                            <span class="landing-hand landing-hand-red">perbaiki!</span>
                                        @endif
                                    </span>
                                    <span class="is-digi"><span class="landing-chip {{ $statusChip[$state][0] }}"><span class="material-symbols-outlined">{{ $statusChip[$state][1] }}</span>{{ $statusChip[$state][2] }}</span></span>
                                </span>
                            </div>
                        @endforeach
                        <div class="landing-scan" data-sheet-scan></div>
                    </div>
                </div>
                <div class="landing-sheet-controls">
                    <div class="landing-seg" role="group" aria-label="Tampilan kartu bimbingan" data-seg="sheet">
                        <span class="landing-seg-ind" aria-hidden="true"></span>
                        <button type="button" aria-pressed="true" data-face="paper">Di kertas</button>
                        <button type="button" aria-pressed="false" data-face="digital">Di {{ $appName }}</button>
                    </div>
                    <button type="button" class="landing-icon-button" data-sheet-replay aria-label="Putar ulang animasi kartu"><span class="material-symbols-outlined icon-md" aria-hidden="true">replay</span></button>
                </div>
                <figcaption class="landing-figcaption">Ilustrasi dengan data contoh: kartu bimbingan kertas menjadi entri {{ $appName }}.</figcaption>
            </figure>
        </div>
    </section>

    {{-- 2. Masalah → solusi --}}
    <section class="landing-sec landing-sec-band" aria-labelledby="masalah-title">
        <div class="landing-container landing-mess">
            <div class="landing-head" data-reveal>
                <span class="landing-eyebrow">KENAPA PERLU SATU TEMPAT?</span>
                <h2 id="masalah-title" class="landing-h2">Bimbingan tidak harus <span class="landing-accent-blue">tercecer.</span></h2>
                <p class="landing-lead">Saat waktunya meninjau progres, tidak ada yang perlu disusun ulang dari awal. Catatan, revisi, dan berkas sudah berada dalam satu riwayat.</p>
            </div>
            <div class="landing-mess-stage" data-mess>
                <div class="landing-mess-top">
                    <p class="landing-mess-title"><span class="is-before"><span class="material-symbols-outlined icon-md" aria-hidden="true">scatter_plot</span>Sebelumnya</span><span class="is-after"><span class="material-symbols-outlined icon-md" aria-hidden="true">hub</span>Di {{ $appName }}</span></p>
                    <button type="button" class="landing-icon-button" data-mess-replay aria-label="Ulangi animasi sebelum dan sesudah"><span class="material-symbols-outlined icon-md" aria-hidden="true">replay</span></button>
                </div>
                <ul class="landing-scraps">
                    @foreach ([
                        ['menu_book', 'Catatan di buku', 'Halaman mana yang dibahas minggu lalu?', 'Entri logbook per sesi', 'Tanggal, topik, dan keputusan dosen', 'TERCATAT', 'landing-chip-ok', '-16px', '8px', '-3.5deg'],
                        ['chat', 'Revisi di grup chat', 'Tertimbun di antara ratusan pesan', 'Komentar di dokumen', 'Tepat di halaman dan kalimatnya', 'TERHUBUNG', 'landing-chip-info', '28px', '-4px', '2.5deg'],
                        ['folder', 'Berkas di folder berbeda', 'draft_final_revisi3_FIX.docx', 'Revisi & status review', 'Versi dan keputusan dalam satu riwayat', 'TERPANTAU', 'landing-chip-warn', '-6px', '10px', '-1.5deg'],
                    ] as $i => [$icon, $before, $beforeNote, $after, $afterNote, $badge, $tone, $x, $y, $r])
                        <li class="landing-scrap" style="--i:{{ $i }};--x:{{ $x }};--y:{{ $y }};--r:{{ $r }}">
                            <span class="landing-scrap-icon"><span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span></span>
                            <span class="landing-scrap-text">
                                <span class="is-before"><b>{{ $before }}</b><small @class(['landing-mono' => $i === 2])>{{ $beforeNote }}</small></span>
                                <span class="is-after"><b>{{ $after }}</b><small>{{ $afterNote }}</small></span>
                            </span>
                            <span class="landing-scrap-end"><span class="is-before"></span><span class="is-after landing-chip {{ $tone }}">{{ $badge }}</span></span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </section>

    {{-- 3. Review dokumen: satu siklus di halaman skripsi --}}
    <section id="review" class="landing-sec" aria-labelledby="review-title">
        <div class="landing-container">
            <div class="landing-head landing-head-split" data-reveal>
                <div>
                    <span class="landing-eyebrow">Review dokumen PDF inline</span>
                    <h2 id="review-title" class="landing-h2">Umpan balik tepat <span class="landing-accent-gold">di halamannya.</span></h2>
                </div>
                <p class="landing-lead">Dosen menandai langsung di dokumen. Mahasiswa merevisi di tempat yang sama. Setiap keputusan tercatat di logbook, lengkap dengan statusnya.</p>
            </div>
            <p class="sr-only">Ilustrasi satu siklus review: dosen menandai kalimat di halaman 14 dan meminta revisi, mahasiswa menambahkan penjelasan di subbab 3.2, lalu dosen menyetujui sehingga sesi 4 berstatus Disetujui.</p>
            <div class="landing-review-stage" data-review aria-hidden="true">
                <div class="landing-review-entry">
                    <p class="landing-kicker">Logbook · Sesi 4</p>
                    <p class="landing-review-topic">Bab III Metodologi Penelitian</p>
                    <p class="landing-review-chips">
                        <span class="landing-chip landing-chip-info is-on" data-state="0"><span class="material-symbols-outlined" aria-hidden="true">schedule</span>{{ \App\Models\LogbookEntry::STATUS_LABELS['submitted'] }}</span>
                        <span class="landing-chip landing-chip-warn" data-state="1"><span class="material-symbols-outlined" aria-hidden="true">edit_note</span>{{ \App\Models\LogbookEntry::STATUS_LABELS['revisi'] }}</span>
                        <span class="landing-chip landing-chip-info" data-state="2"><span class="material-symbols-outlined" aria-hidden="true">send</span>{{ \App\Models\LogbookEntry::STATUS_LABELS['submitted'] }}</span>
                        <span class="landing-chip landing-chip-ok" data-state="3"><span class="material-symbols-outlined" aria-hidden="true">check</span>{{ \App\Models\LogbookEntry::STATUS_LABELS['approved'] }}</span>
                    </p>
                    <div class="landing-progress"><span data-review-count>3 dari 7 sesi</span><span class="landing-progress-bar"><i data-review-bar style="--w:.43"></i></span></div>
                </div>
                <div class="landing-page">
                    <div class="landing-page-head" aria-hidden="true"><span>BAB III · METODOLOGI PENELITIAN</span><span>hal. 14</span></div>
                    <p class="landing-page-title">3.2 Teknik Pengambilan Sampel</p>
                    <p>Pengambilan sampel air limbah dilakukan pada instalasi pengolahan di Kota Medan selama empat minggu. <span class="landing-hl">Sampel diambil secara purposive pada 12 titik di sepanjang saluran inlet dan outlet.</span><span class="landing-ins" data-review-ins></span></p>
                    <p>Setiap sampel dianalisis untuk parameter BOD, COD, TSS, dan pH mengikuti SNI 6989. Hasil pengukuran dibandingkan dengan baku mutu air limbah domestik sebelum dan sesudah pengolahan.</p>
                    <p>Data dianalisis secara deskriptif dan diuji perbedaannya untuk melihat efisiensi penyisihan pada setiap unit pengolahan.</p>
                    <span class="landing-pin" aria-hidden="true">1</span>
                    <p class="landing-page-no">14</p>
                </div>
                <div class="landing-comments">
                    <div class="landing-comment landing-comment-1"><div class="landing-comment-who"><span class="landing-avatar landing-avatar-gold" aria-hidden="true">AP</span><span><b>Dr. Andi Pratama</b> · hal. 14</span></div><p>Perjelas alasan pemilihan metode purposive dan dasar penentuan 12 titik.</p><span class="landing-comment-done"><span class="material-symbols-outlined icon-sm" aria-hidden="true">check_circle</span>Selesai</span></div>
                    <div class="landing-comment landing-comment-2"><div class="landing-comment-who"><span class="landing-avatar" aria-hidden="true">PA</span><span><b>Putri</b> · membalas</span></div><p>Sudah saya tambahkan di subbab 3.2, Pak.</p></div>
                </div>
            </div>
            <div class="landing-review-steps">
                <span class="landing-review-step" data-review-step="1"><span>1</span>Dosen menandai</span>
                <span class="landing-review-step" data-review-step="2"><span>2</span>Mahasiswa merevisi</span>
                <span class="landing-review-step" data-review-step="3"><span>3</span>Dosen menyetujui</span>
                <button type="button" class="landing-icon-button" data-review-pause aria-pressed="false" aria-label="Jeda animasi review"><span class="material-symbols-outlined icon-md" aria-hidden="true">pause</span></button>
            </div>
            <p class="landing-note text-center">Ilustrasi dengan data contoh: satu siklus review di {{ $appName }}.</p>
        </div>
    </section>

    {{-- 4. Alur TA | KP --}}
    @include('landing.partials.ta-journey')

    {{-- 5. Fitur --}}
    <section id="fitur" class="landing-sec" aria-labelledby="fitur-title">
        <div class="landing-container">
            <div class="landing-head" data-reveal>
                <span class="landing-eyebrow">ALAT UNTUK SETIAP LANGKAH</span>
                <h2 id="fitur-title" class="landing-h2">Semua yang dibutuhkan, <span class="landing-accent-blue">tanpa memutus alur.</span></h2>
            </div>
            <div class="landing-bento">
                <article class="landing-feature" data-reveal style="--i:0">
                    <div><h3>Langkah berikutnya, untuk mahasiswa</h3><p>Dashboard mahasiswa menampilkan satu hal terpenting yang perlu dikerjakan sekarang.</p></div>
                    <div class="landing-next" data-pop aria-hidden="true">
                        <p class="landing-kicker">Langkah berikutnya</p><b>Jawab revisi Bab II</b><small>Dr. Andi meminta perbaikan pada sesi 3.</small><br>
                        <span class="landing-mini-btn"><span class="material-symbols-outlined icon-sm">send</span>Kirim Perbaikan</span>
                    </div>
                </article>
                <article class="landing-feature" data-reveal style="--i:1">
                    <div><h3>Kotak masuk, untuk dosen</h3><p>Persetujuan, review, bahan seminar, dan nilai sidang dalam satu daftar, yang terlama lebih dulu.</p></div>
                    <ul class="landing-mini" aria-hidden="true">
                        <li class="landing-mini-row" data-pop style="--j:0"><span class="landing-mini-icon landing-tone-red"><span class="material-symbols-outlined">how_to_reg</span></span><span><b>Permintaan bimbingan: Nadia</b><small>TA · Pembimbing 1</small></span><small class="font-semibold">Batas besok</small></li>
                        <li class="landing-mini-row" data-pop style="--j:1"><span class="landing-mini-icon landing-tone-blue"><span class="material-symbols-outlined">rate_review</span></span><span><b>Logbook sesi 4 · Putri</b><small>2 jam yang lalu</small></span><small>Review</small></li>
                        <li class="landing-mini-row" data-pop style="--j:2"><span class="landing-mini-icon landing-tone-gold"><span class="material-symbols-outlined">grading</span></span><span><b>Isi nilai Seminar Proposal</b><small>Fajar · 10 Des</small></span><small>Isi nilai</small></li>
                    </ul>
                </article>
                <article class="landing-feature landing-feature-big" data-reveal style="--i:0">
                    <div><h3>Seminar, sidang, dan nilai</h3><p>Mahasiswa mengirim bahan, dosen membacanya sebelum jadwal, penguji mengisi nilai di aplikasi.</p></div>
                    <ul class="landing-mini" aria-hidden="true">
                        <li class="landing-mini-row" data-pop style="--j:0"><span class="landing-cal"><b>21</b><small>Des</small></span><span><b>Seminar Proposal · Rina Lestari</b><small>09.00 · Ruang Seminar</small></span><span class="landing-chip landing-chip-info">6 hari lagi</span></li>
                        <li class="landing-mini-row" data-pop style="--j:1"><span class="landing-cal"><b>04</b><small>Jan</small></span><span><b>Seminar Hasil · Putri Ayu</b><small>09.00 · Ruang Sidang</small></span><span class="landing-chip landing-chip-neutral">20 hari lagi</span></li>
                    </ul>
                </article>
                <article class="landing-feature landing-feature-side landing-feature-compact" data-reveal style="--i:1">
                    <div><h3>Chat dan pengingat</h3><p>Pesan realtime, pengumuman, dan email pengingat agar semua pihak tetap selaras.</p></div>
                    <div class="landing-mini landing-chat" aria-hidden="true">
                        <span class="landing-bubble landing-bubble-me" data-pop style="--j:0">Pak, draf Bab 4 sudah saya unggah.</span>
                        <span class="landing-bubble landing-bubble-you" data-pop style="--j:1">Baik, saya review sore ini.</span>
                    </div>
                </article>
                <article class="landing-feature landing-feature-compact" style="grid-column: 1 / -1" data-reveal>
                    <div><h3>Workspace dan rekap PDF</h3><p>Berkas bersama per program, dan rekap bimbingan yang bisa diunduh kapan saja.</p></div>
                    <ul class="landing-mini grid gap-x-6 sm:grid-cols-2" aria-hidden="true">
                        <li class="landing-mini-row" data-pop style="--j:0"><span class="landing-mini-icon landing-tone-blue"><span class="material-symbols-outlined">picture_as_pdf</span></span><span><b>Proposal_Putri_v3.pdf</b><small>Workspace · 2,4 MB</small></span></li>
                        <li class="landing-mini-row sm:!border-t-0" data-pop style="--j:1"><span class="landing-mini-icon landing-tone-green"><span class="material-symbols-outlined">download</span></span><span><b>Rekap bimbingan.pdf</b><small>7 sesi · siap diunduh</small></span></li>
                    </ul>
                </article>
            </div>
        </div>
    </section>

    {{-- 6. Peran & mode --}}
    <section id="peran" class="landing-sec landing-sec-band" aria-labelledby="peran-title">
        <div class="landing-container landing-roles-grid">
            <div data-reveal>
                <span class="landing-eyebrow">DIBUAT UNTUK BEKERJA BERSAMA</span>
                <h2 id="peran-title" class="landing-h2 mt-4">Satu ruang kerja, <span class="landing-accent-blue">sudut pandang yang tepat.</span></h2>
                <div class="landing-seg mt-6" role="group" aria-label="Pilih peran" data-seg="role">
                    <span class="landing-seg-ind" aria-hidden="true"></span>
                    <button type="button" aria-pressed="true" data-role="mahasiswa" aria-controls="peran-mahasiswa-list">Mahasiswa</button>
                    <button type="button" aria-pressed="false" data-role="dosen" aria-controls="peran-dosen-list">Dosen</button>
                </div>
                <div class="landing-role-panels">
                    <ul id="peran-mahasiswa-list" class="landing-role-list" data-role-panel="mahasiswa" aria-label="Untuk mahasiswa">
                        <li><span class="material-symbols-outlined" aria-hidden="true">edit_note</span><span><b>Catat bimbingan &amp; kirim revisi</b><small>Satu entri per sesi, lengkap dengan berkasnya.</small></span></li>
                        <li><span class="material-symbols-outlined" aria-hidden="true">picture_as_pdf</span><span><b>Lihat umpan balik di dokumen</b><small>Komentar dosen tepat di halaman yang dimaksud.</small></span></li>
                        <li><span class="material-symbols-outlined" aria-hidden="true">event_available</span><span><b>Ajukan seminar &amp; sidang</b><small>Kirim bahan dan jadwal dari dashboard.</small></span></li>
                    </ul>
                    <ul id="peran-dosen-list" class="landing-role-list" data-role-panel="dosen" aria-label="Untuk dosen">
                        <li><span class="material-symbols-outlined" aria-hidden="true">inbox</span><span><b>Kotak masuk yang terurut</b><small>Yang terlama dan yang punya batas waktu lebih dulu.</small></span></li>
                        <li><span class="material-symbols-outlined" aria-hidden="true">bolt</span><span><b>Quick Review &amp; anotasi PDF</b><small>Putuskan entri berurutan tanpa berpindah halaman.</small></span></li>
                        <li><span class="material-symbols-outlined" aria-hidden="true">groups</span><span><b>Pantau ritme mahasiswa</b><small>Siapa yang lama tidak bimbingan, dan di fase mana.</small></span></li>
                    </ul>
                </div>
                <div class="landing-modes">
                    <p class="landing-mode"><span class="material-symbols-outlined icon-md" aria-hidden="true">person</span><span><b>Personal</b> · Dosen mengelola mahasiswa bimbingannya sendiri.</span></p>
                    <p class="landing-mode"><span class="material-symbols-outlined icon-md" aria-hidden="true">domain</span><span><b>Institusi</b> · Tim akademik bekerja bersama dengan akses &amp; penyimpanan institusi.</span></p>
                </div>
            </div>
            <div class="landing-role-panels" data-reveal style="--i:1" aria-hidden="true">
                <div id="peran-mahasiswa-dash" class="landing-dash" data-role-panel="mahasiswa">
                    <p class="landing-dash-hello">Halo, Putri</p><p class="landing-dash-sub">TA · Seminar Proposal · 3 dari 7 sesi disetujui</p>
                    <div class="landing-next"><p class="landing-kicker">Langkah berikutnya</p><b>Kirim bahan Seminar Proposal</b><small>Jadwal 21 Des · dosen membaca bahan sebelum seminar.</small><br><span class="landing-mini-btn">Kirim bahan seminar</span></div>
                    <ul class="landing-mini">
                        <li class="landing-mini-row"><span class="landing-mini-icon landing-tone-green"><span class="material-symbols-outlined">check</span></span><span><b>Sesi 3 disetujui</b><small>Dr. Andi · kemarin</small></span></li>
                        <li class="landing-mini-row"><span class="landing-mini-icon landing-tone-gold"><span class="material-symbols-outlined">campaign</span></span><span><b>Pengumuman: jadwal seminar Desember</b><small>Program studi</small></span></li>
                    </ul>
                </div>
                <div id="peran-dosen-dash" class="landing-dash" data-role-panel="dosen">
                    <p class="landing-dash-hello">Halo, Dr. Andi Pratama</p><p class="landing-dash-sub">4 mahasiswa aktif · 2 agenda dalam 30 hari</p>
                    <ul class="landing-mini">
                        <li class="landing-kicker pb-1">Kotak masuk · 5 hal</li>
                        <li class="landing-mini-row"><span class="landing-mini-icon landing-tone-red"><span class="material-symbols-outlined">how_to_reg</span></span><span><b>Permintaan bimbingan: Nadia</b><small>Batas besok</small></span></li>
                        <li class="landing-mini-row"><span class="landing-mini-icon landing-tone-blue"><span class="material-symbols-outlined">rate_review</span></span><span><b>Jawaban revisi · Putri</b><small>18 jam yang lalu</small></span></li>
                        <li class="landing-mini-row"><span class="landing-mini-icon landing-tone-gold"><span class="material-symbols-outlined">grading</span></span><span><b>Isi nilai Seminar Proposal</b><small>Fajar · 10 Des</small></span></li>
                    </ul>
                    <span class="landing-mini-btn"><span class="material-symbols-outlined icon-sm">bolt</span>Mulai Quick Review</span>
                </div>
            </div>
        </div>
    </section>

    {{-- 7. FAQ --}}
    <section id="faq" class="landing-sec" aria-labelledby="faq-title">
        <div class="landing-container landing-faq-grid">
            <div data-reveal>
                <span class="landing-eyebrow">PERTANYAAN UMUM</span>
                <h2 id="faq-title" class="landing-h2 mt-4">Sebelum mulai.</h2>
                <p class="landing-lead mt-4">Panduan bergambar untuk setiap peran ada di halaman <a href="{{ $guide }}" class="landing-accent-blue font-bold underline-offset-4 hover:underline">Panduan</a>.</p>
            </div>
            <div class="landing-faq" data-reveal style="--i:1">
                @foreach ($faqs as [$question, $answer])
                    <details><summary>{{ $question }}<span class="material-symbols-outlined icon-md" aria-hidden="true">add</span></summary><p>{{ $answer }}</p></details>
                @endforeach
            </div>
        </div>
    </section>

    {{-- 8. Ajakan akhir --}}
    <section class="landing-sec !pt-0" aria-labelledby="cta-title">
        <div class="landing-container">
            <div class="landing-final-cta" data-cta>
                <span class="landing-stamp" aria-hidden="true">ACC</span>
                <div>
                    <span class="landing-eyebrow">MULAI DARI SATU ENTRI</span>
                    <h2 id="cta-title" class="landing-h2 mt-4">Beri setiap langkah bimbingan <span class="landing-accent-gold">tempat yang semestinya.</span></h2>
                    <p class="landing-lead">Catat yang sudah dikerjakan, lihat yang perlu diperbaiki, dan lanjutkan bersama.</p>
                </div>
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
@vite('resources/js/landing.js')
@endsection
