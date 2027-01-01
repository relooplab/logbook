@extends('layouts.public')

@php
    $home = route('landing');
    $guide = auth()->check() ? route('petunjuk.index') : route('petunjuk.public');

    // Ilustrasi alur bimbingan — kondisi mengikuti data contoh, bukan progres akun.
    $tracks = [
        'ta' => ['label' => 'Tugas Akhir', 'phases' => $taPhases, 'current' => 3],
        'kp' => ['label' => 'Kerja Praktik', 'phases' => $kpPhases, 'current' => 1],
    ];

    $features = [
        ['icon' => 'notebook-pen', 'title' => 'Logbook', 'copy' => 'Catat hasil pertemuan dan lampirkan naskah terbaru.'],
        ['icon' => 'messages-square', 'title' => 'Diskusi di PDF', 'copy' => 'Tandai bagian naskah dan balas catatan di halaman yang sama.'],
        ['icon' => 'calendar-days', 'title' => 'Seminar dan sidang', 'copy' => 'Lihat jadwal, bahan presentasi, dan nilai di satu tempat.'],
        ['icon' => 'bell', 'title' => 'Pesan dan pengingat', 'copy' => 'Ikuti pesan dosen dan tenggat perbaikan berikutnya.'],
        ['icon' => 'folder-open', 'title' => 'Workspace', 'copy' => 'Simpan berkas bimbingan dan temukan kembali versi terdahulu.'],
        ['icon' => 'file-text', 'title' => 'Rekap PDF', 'copy' => 'Unduh riwayat bimbingan untuk keperluan administrasi.'],
    ];

    $roles = [
        'mahasiswa' => [
            'label' => 'Mahasiswa',
            'copy' => 'Lihat apa yang perlu diperbaiki dan kirim kembali naskah kepada dosen.',
            'image' => 'images/petunjuk/m02c-dashboard-setelah-disetujui.webp',
            'alt' => 'Pratinjau dashboard mahasiswa Logbook dengan ringkasan bimbingan dan langkah berikutnya.',
        ],
        'dosen' => [
            'label' => 'Dosen',
            'copy' => 'Tinjau logbook, beri catatan di PDF, dan putuskan revisi tanpa berpindah halaman.',
            'image' => 'images/petunjuk/d00b-dashboard-dosen-baru.webp',
            'alt' => 'Pratinjau dashboard dosen Logbook dengan kotak masuk dan ringkasan bimbingan.',
        ],
        'pengelola' => [
            'label' => 'Pengelola',
            'copy' => 'Pantau ritme bimbingan mahasiswa dan kelengkapan administrasi program.',
            'image' => 'images/petunjuk/d09-mahasiswa-saya.webp',
            'alt' => 'Pratinjau halaman mahasiswa bimbingan untuk pengelola program.',
        ],
    ];
@endphp

@section('head-extra')
<link href="https://fonts.googleapis.com/css2?family=Geist:wght@400..700&display=swap" rel="stylesheet">
@vite('resources/css/landing.css')
<script>
    // Progressive enhancement: animasi hanya aktif bila JS beranda benar-benar berjalan.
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

@include('landing.partials.header-landing', ['onLanding' => true])

<main id="konten" tabindex="-1" class="landing-home outline-none">
    <section class="lp-hero" aria-labelledby="hero-title">
        <div class="lp-hero-inner">
            <span class="lp-eyebrow">TUGAS AKHIR&nbsp;&nbsp;/&nbsp;&nbsp;KERJA PRAKTIK</span>
            <h1 id="hero-title" class="lp-display">Bimbingan tertata.<br>Revisi terlacak.</h1>
            <p class="lp-hero-lead">
                <span class="lp-lead-desktop">Mahasiswa dan dosen mencatat bimbingan, memberi masukan langsung di PDF, dan mengikuti revisi hingga disetujui.</span>
                <span class="lp-lead-mobile">Catat bimbingan, beri masukan di PDF, dan ikuti revisi hingga disetujui.</span>
            </p>
            <div class="lp-actions lp-hero-actions">
                @auth
                    <a href="{{ route('dashboard') }}" class="lp-btn lp-btn-primary lp-btn-lg">Ke Dashboard <x-icon name="arrow-up-right" /></a>
                @else
                    <a href="{{ route('register') }}" class="lp-btn lp-btn-primary lp-btn-lg">Buat akun gratis <x-icon name="arrow-up-right" /></a>
                @endauth
                <a href="#alur" class="lp-btn lp-btn-ghost lp-btn-lg">Lihat cara kerjanya</a>
            </div>

            <figure class="lp-hero-preview">
                <picture>
                    <source media="(max-width: 767px)" srcset="{{ asset('images/petunjuk/m05c-revisi-seluler.webp') }}?v={{ @filemtime(public_path('images/petunjuk/m05c-revisi-seluler.webp')) }}">
                    <img src="{{ asset('images/petunjuk/m03-logbook-langkah3.webp') }}?v={{ @filemtime(public_path('images/petunjuk/m03-logbook-langkah3.webp')) }}" alt="Pratinjau ruang review PDF Logbook: halaman naskah dengan anotasi dan panel catatan dosen." width="1366" height="850">
                </picture>
                <span class="lp-fade" aria-hidden="true"></span>
            </figure>
        </div>
    </section>

    <section id="alur" class="lp-section lp-alur" aria-labelledby="alur-title" data-journey>
        <div class="lp-shell">
            <div class="lp-section-head lp-alur-head">
                <h2 id="alur-title" class="lp-h2">Alur bimbingan</h2>
                <div class="lp-switch" role="group" aria-label="Pilih jenis bimbingan">
                    @foreach ($tracks as $key => $track)
                        <button type="button" data-journey-track="{{ $key }}" aria-controls="journey-{{ $key }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $track['label'] }}</button>
                    @endforeach
                </div>
            </div>

            @foreach ($tracks as $key => $track)
                <div id="journey-{{ $key }}" class="lp-journey-panel" data-journey-panel="{{ $key }}" @if (! $loop->first) hidden @endif>
                    <ol class="lp-journey" aria-label="Fase perjalanan {{ $track['label'] }}">
                        @foreach ($track['phases'] as $slug => $phase)
                            @php
                                $state = $loop->index < $track['current'] ? 'is-done' : ($loop->index === $track['current'] ? 'is-current' : 'is-upcoming');
                                $icon = $state === 'is-done' ? 'circle-check' : ($state === 'is-current' ? 'circle-dot' : 'circle');
                                $stateLabel = $state === 'is-done' ? 'selesai' : ($state === 'is-current' ? 'sedang berjalan' : 'belum dimulai');
                            @endphp
                            <li class="lp-step {{ $state }}" data-journey-step="{{ $slug }}">
                                <x-icon :name="$icon" class="lp-step-icon" />
                                <span class="lp-step-text">
                                    {{ $phase }}
                                    @if ($state === 'is-current')<small>Saat ini</small>@endif
                                    <span class="sr-only">({{ $stateLabel }})</span>
                                </span>
                            </li>
                        @endforeach
                    </ol>
                </div>
            @endforeach
        </div>
    </section>

    <section id="fitur" class="lp-section lp-fitur" aria-labelledby="fitur-title">
        <div class="lp-shell">
            <h2 id="fitur-title" class="lp-h2 lp-fitur-title">
                <span class="lp-fitur-title-desktop">Dari catatan hingga sidang.</span>
                <span class="lp-fitur-title-mobile">Satu ruang kerja.</span>
            </h2>
            <div class="lp-features">
                @foreach ($features as $feature)
                    <article class="lp-feature" data-reveal style="--i:{{ $loop->index % 3 }}">
                        <x-icon :name="$feature['icon']" class="lp-feature-icon" />
                        <h3>{{ $feature['title'] }}</h3>
                        <p>{{ $feature['copy'] }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    <section id="peran" class="lp-section lp-peran" aria-labelledby="peran-title" data-roles>
        <div class="lp-shell lp-roles">
            <div class="lp-roles-copy">
                <h2 id="peran-title" class="lp-h2">
                    <span class="lp-peran-title-desktop">Satu bimbingan, tiga peran.</span>
                    <span class="lp-peran-title-mobile">Untuk setiap peran.</span>
                </h2>
                <div class="lp-tabs" role="tablist" aria-label="Pilih peran">
                    @foreach ($roles as $key => $role)
                        <button type="button"
                            id="role-tab-{{ $key }}"
                            role="tab"
                            data-role-tab="{{ $key }}"
                            aria-controls="role-panel-{{ $key }}"
                            aria-selected="{{ $loop->first ? 'true' : 'false' }}"
                            tabindex="{{ $loop->first ? '0' : '-1' }}">{{ $role['label'] }}</button>
                    @endforeach
                </div>
                <div class="lp-role-copies">
                    @foreach ($roles as $key => $role)
                        <p id="role-copy-{{ $key }}" data-role-copy="{{ $key }}" @if (! $loop->first) hidden @endif>{{ $role['copy'] }}</p>
                    @endforeach
                </div>
            </div>
            <div class="lp-role-panels">
                @foreach ($roles as $key => $role)
                    <figure id="role-panel-{{ $key }}" class="lp-role-visual" role="tabpanel" aria-labelledby="role-tab-{{ $key }}" data-role-panel="{{ $key }}" @if (! $loop->first) hidden @endif>
                        <img src="{{ asset($role['image']) }}?v={{ @filemtime(public_path($role['image'])) }}" alt="{{ $role['alt'] }}" loading="lazy" width="1366" height="820">
                        <span class="lp-fade" aria-hidden="true"></span>
                    </figure>
                @endforeach
            </div>
        </div>
    </section>

    <section id="faq" class="lp-section lp-faq" aria-labelledby="faq-title">
        <div class="lp-shell lp-faq-grid">
            <div class="lp-faq-intro">
                <h2 id="faq-title" class="lp-h2">Pertanyaan umum</h2>
                <a href="{{ $guide }}" class="lp-btn lp-btn-ghost lp-btn-sm">Panduan <x-icon name="arrow-up-right" /></a>
            </div>
            <div class="lp-faq-list">
                @foreach ($faqs as [$question, $answer])
                    <details>
                        <summary>{{ $question }}<x-icon name="plus" /></summary>
                        <p>{{ $answer }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>
</main>

@include('landing.partials.footer-landing')
@endsection

@section('scripts')
@vite('resources/js/landing.js')
@endsection
