@php
    $onLanding = $onLanding ?? request()->routeIs('landing');
    $active = $active ?? null;
    $home = $home ?? route('landing');
    $guide = $guide ?? (auth()->check() ? route('petunjuk.index') : route('petunjuk.public'));
    // Halaman publik lain (petunjuk, privasi, ketentuan) menautkan seksi beranda lewat URL beranda.
    $anchor = fn (string $section) => $onLanding ? '#'.$section : route('landing').'#'.$section;
@endphp

<header class="lp-header">
    <div class="lp-nav">
        <a href="{{ $home }}" class="lp-brand" aria-label="{{ $appName }} — Beranda">
            <span class="lp-brand-mark">@include('partials.logo-mark')</span>
            <span>{{ $appName }}</span>
        </a>

        <nav aria-label="Navigasi utama" class="lp-nav-links">
            <a href="{{ $anchor('alur') }}">Alur</a>
            <a href="{{ $anchor('fitur') }}">Fitur</a>
            <a href="{{ $anchor('peran') }}">Peran</a>
            <a href="{{ $guide }}"@if ($active === 'guide') aria-current="page"@endif>Panduan</a>
        </nav>

        <div class="lp-header-actions">
            <a href="https://github.com/relooplab/logbook" target="_blank" rel="noopener noreferrer" class="lp-icon-btn lp-header-github" aria-label="GitHub Logbook (tab baru)" title="GitHub">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 .75a11.25 11.25 0 0 0-3.56 21.92c.56.1.77-.24.77-.54v-2.1c-3.13.68-3.79-1.33-3.79-1.33-.51-1.3-1.25-1.65-1.25-1.65-1.02-.7.08-.69.08-.69 1.13.08 1.73 1.16 1.73 1.16 1 1.72 2.64 1.22 3.28.93.1-.72.39-1.22.71-1.5-2.5-.28-5.13-1.25-5.13-5.56 0-1.23.44-2.23 1.16-3.02-.12-.28-.5-1.43.11-2.98 0 0 .95-.3 3.09 1.15a10.77 10.77 0 0 1 5.62 0c2.15-1.45 3.09-1.15 3.09-1.15.61 1.55.23 2.7.11 2.98.72.79 1.16 1.79 1.16 3.02 0 4.32-2.63 5.28-5.14 5.56.4.35.76 1.03.76 2.08v3.1c0 .3.2.65.78.54A11.25 11.25 0 0 0 12 .75Z"/></svg>
            </a>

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
            <a href="{{ $anchor('alur') }}">Alur</a>
            <a href="{{ $anchor('fitur') }}">Fitur</a>
            <a href="{{ $anchor('peran') }}">Peran</a>
            <a href="{{ $guide }}"@if ($active === 'guide') aria-current="page"@endif>Panduan</a>
            <a href="https://github.com/relooplab/logbook" target="_blank" rel="noopener noreferrer">GitHub</a>
            @auth
                <a href="{{ route('dashboard') }}" class="lp-mobile-primary">Ke Dashboard <x-icon name="arrow-up-right" /></a>
            @else
                <a href="{{ route('login') }}" class="lp-mobile-link">Masuk</a>
                <a href="{{ route('register') }}" class="lp-mobile-primary">Daftar gratis <x-icon name="arrow-up-right" /></a>
            @endauth
        </div>
    </nav>
</header>
