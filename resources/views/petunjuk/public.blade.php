@extends('layouts.public')

@section('title', $topic['label'].'. '.$topic['title'].' · Panduan '.$appName)
@section('canonical', route('petunjuk.public'))
@section('description', 'Panduan '.$appName.': cara mendaftar akun mahasiswa atau dosen, memverifikasi email, dan masuk.')

@section('head-extra')
@vite('resources/css/landing.css')
@endsection

@section('content')
<a href="#konten" class="landing-skip">Lewati navigasi</a>

@include('landing.partials.header-landing', ['active' => 'guide'])

<main id="konten" tabindex="-1" class="lp-doc outline-none">
    <div class="lp-shell">
        <header class="lp-doc-head">
            <nav aria-label="Breadcrumb" class="lp-doc-crumb">
                <a href="{{ route('landing') }}">Beranda</a>
                <x-icon name="chevron-right" aria-hidden="true" />
                <span>Panduan</span>
            </nav>
            <p class="lp-eyebrow">Panduan · {{ $topic['label'] }}</p>
            <h1 id="petunjuk-title" class="lp-doc-title">{{ $topic['title'] }}</h1>
        </header>

        <div class="lp-doc-layout">
            <article class="lp-doc-main" aria-labelledby="petunjuk-title">
                <div class="lp-prose">{!! $html !!}</div>
            </article>

            <aside class="lp-doc-aside" aria-label="Panduan lengkap">
                <div class="lp-card">
                    <h2 class="lp-card-title">Panduan lengkap tersedia setelah masuk</h2>
                    <p>
                        Langkah berikutnya untuk mahasiswa (memilih dosen, menulis logbook, seminar) dan dosen
                        (afiliasi, menerima mahasiswa, review) ada di menu <strong>Petunjuk</strong> di dalam aplikasi.
                    </p>
                    <div class="lp-actions lp-callout-actions">
                        <a href="{{ route('register') }}" class="lp-btn lp-btn-primary lp-btn-sm">Daftar <x-icon name="arrow-up-right" /></a>
                        <a href="{{ route('login') }}" class="lp-btn lp-btn-ghost lp-btn-sm">Masuk</a>
                    </div>
                </div>
            </aside>
        </div>
    </div>
</main>

@include('landing.partials.footer-landing')
@endsection

@section('scripts')
@vite('resources/js/landing-header.js')
@endsection
