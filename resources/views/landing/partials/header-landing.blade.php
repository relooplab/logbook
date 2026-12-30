@php
    $home = $home ?? route('landing');
    $guide = $guide ?? (auth()->check() ? route('petunjuk.index') : route('petunjuk.public'));
@endphp

<header class="lp-header">
    <div class="lp-nav">
        <a href="{{ $home }}" class="lp-brand" aria-label="{{ $appName }} — Beranda">
            <span class="lp-brand-mark">@include('partials.logo-mark')</span>
            <span>{{ $appName }}</span>
        </a>

        <nav aria-label="Navigasi utama" class="lp-nav-links">
            <a href="#alur">Alur</a>
            <a href="#fitur">Fitur</a>
            <a href="#peran">Peran</a>
            <a href="{{ $guide }}">Panduan</a>
        </nav>

        <div class="lp-header-actions">
            <button type="button" data-theme-toggle class="lp-icon-btn" aria-label="Ganti mode gelap atau terang" title="Mode gelap/terang">
                <x-icon name="sun" class="icon-md" data-icon-dark />
                <x-icon name="moon" class="icon-md hidden" data-icon-light />
            </button>

            @auth
                <a href="{{ route('dashboard') }}" class="lp-header-mobile-link">Dashboard</a>
                <a href="{{ route('dashboard') }}" class="lp-btn lp-btn-primary lp-btn-sm lp-header-cta">Ke Dashboard <x-icon name="arrow-up-right" /></a>
            @else
                <a href="{{ route('login') }}" class="lp-header-link">Masuk</a>
                <a href="{{ route('register') }}" class="lp-btn lp-btn-primary lp-btn-sm lp-header-cta">Daftar gratis <x-icon name="arrow-up-right" /></a>
            @endauth

            <button type="button" id="landing-menu-toggle" class="lp-icon-btn lp-menu-toggle" aria-label="Buka navigasi" aria-controls="landing-mobile-nav" aria-expanded="false">
                <x-icon name="menu" class="icon-md" data-menu-icon="open" />
                <x-icon name="x" class="icon-md hidden" data-menu-icon="close" />
            </button>
        </div>
    </div>

    <nav id="landing-mobile-nav" aria-label="Navigasi seluler" class="lp-mobile-nav" hidden>
        <div class="lp-mobile-inner">
            <a href="#alur">Alur</a>
            <a href="#fitur">Fitur</a>
            <a href="#peran">Peran</a>
            <a href="{{ $guide }}">Panduan</a>
            @auth
                <a href="{{ route('dashboard') }}" class="lp-mobile-primary">Ke Dashboard <x-icon name="arrow-up-right" /></a>
            @else
                <a href="{{ route('login') }}" class="lp-mobile-link">Masuk</a>
                <a href="{{ route('register') }}" class="lp-mobile-primary">Daftar gratis <x-icon name="arrow-up-right" /></a>
            @endauth
        </div>
    </nav>
</header>
