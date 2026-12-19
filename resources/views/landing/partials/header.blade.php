@php
    $onLanding = $onLanding ?? false;
    $home = $home ?? route('landing');
    $guide = $guide ?? (auth()->check() ? route('petunjuk.index') : route('petunjuk.public'));

    if (! isset($appName)) {
        try {
            $institution = \App\Models\Institution::active();
            $appName = $institution?->app_name ?: config('app.name');
        } catch (\Throwable $e) {
            $appName = config('app.name');
        }
    }

    if (! isset($active)) {
        $active = request()->routeIs('petunjuk.public') ? 'guide'
            : (request()->routeIs('privacy') ? 'privacy'
            : (request()->routeIs('terms') ? 'terms' : null));
    }

    $anchor = fn (string $section) => $onLanding ? '#'.$section : route('landing').'#'.$section;
@endphp

<header class="landing-header">
    <div class="landing-container flex items-center justify-between gap-4 h-16">
        <a href="{{ $home }}" class="flex items-center gap-2.5 min-w-0 font-heading font-extrabold tracking-tight text-text-primary" aria-label="{{ $appName }} — Beranda">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center">@include('partials.logo-mark')</span>
            <span data-header-app-name class="hidden sm:inline truncate text-sm sm:text-base">{{ $appName }}</span>
        </a>
        <nav aria-label="Navigasi utama" class="hidden lg:flex items-center gap-5 text-sm font-medium text-text-secondary [&>a]:px-1 [&>a]:py-2">
            <a href="{{ $anchor('alur') }}" class="hover:text-text-primary transition-colors">Alur</a>
            <a href="{{ $anchor('fitur') }}" class="hover:text-text-primary transition-colors">Fitur</a>
            <a href="{{ $anchor('peran') }}" class="hover:text-text-primary transition-colors">Peran</a>
            <a href="{{ $anchor('faq') }}" class="hover:text-text-primary transition-colors">FAQ</a>
            <a href="{{ $guide }}" class="hover:text-text-primary transition-colors{{ $active === 'guide' ? ' text-text-primary' : '' }}"@if ($active === 'guide') aria-current="page"@endif>Panduan</a>
            <a href="{{ route('privacy') }}" class="hover:text-text-primary transition-colors{{ $active === 'privacy' ? ' text-text-primary' : '' }}"@if ($active === 'privacy') aria-current="page"@endif title="Kebijakan Privasi" aria-label="Kebijakan Privasi">Privasi</a>
            <a href="{{ route('terms') }}" class="hover:text-text-primary transition-colors{{ $active === 'terms' ? ' text-text-primary' : '' }}"@if ($active === 'terms') aria-current="page"@endif title="Ketentuan Layanan" aria-label="Ketentuan Layanan">Ketentuan</a>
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
            <a href="{{ $anchor('alur') }}">Alur</a><a href="{{ $anchor('fitur') }}">Fitur</a><a href="{{ $anchor('peran') }}">Peran</a><a href="{{ $anchor('faq') }}">FAQ</a><a href="{{ $guide }}"@if ($active === 'guide') class="text-text-primary font-semibold" aria-current="page"@endif>Panduan</a><a href="{{ route('privacy') }}"@if ($active === 'privacy') class="text-text-primary font-semibold" aria-current="page"@endif title="Kebijakan Privasi" aria-label="Kebijakan Privasi">Privasi</a><a href="{{ route('terms') }}"@if ($active === 'terms') class="text-text-primary font-semibold" aria-current="page"@endif title="Ketentuan Layanan" aria-label="Ketentuan Layanan">Ketentuan</a>
            @auth
                <a href="{{ route('dashboard') }}" class="sm:hidden landing-accent-blue">Ke Dashboard</a>
            @else
                <a href="{{ route('login') }}" class="sm:hidden">Masuk</a><a href="{{ route('register') }}" class="sm:hidden landing-accent-blue">Daftar gratis</a>
            @endauth
        </div>
    </nav>
</header>
