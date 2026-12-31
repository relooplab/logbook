@php
    $inst = \App\Models\Institution::active();
    $appName = $inst?->app_name ?: config('app.name');
    $version = \App\Support\ReleaseVersion::get();
@endphp
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Masuk') · {{ $appName }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon-32x32.png') }}" sizes="32x32" type="image/png">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Geist:wght@400..600&family=Geist+Mono:wght@400&display=swap" rel="stylesheet">
    <script>
        (function () {
            try { if (localStorage.getItem('lbta-theme') === 'light') document.documentElement.classList.remove('dark'); } catch (e) {}
        })();
    </script>
    <link rel="stylesheet" href="{{ asset('css/global.css') }}?v={{ @filemtime(public_path('css/global.css')) }}">
    @vite(['resources/css/app.css', 'resources/css/auth.css', 'resources/js/auth.js'])
</head>
<body class="auth-page">
    <div class="auth-dither" aria-hidden="true"></div>

    <button type="button" class="auth-theme" data-theme-toggle aria-label="Ganti mode gelap atau terang">
        <x-icon name="sun" class="auth-theme-sun" />
        <x-icon name="moon" class="auth-theme-moon" />
    </button>

    <main class="auth-main">
        <div class="auth-column" @yield('column-attributes')>
            <a href="{{ route('landing') }}" class="auth-brand">
                <span class="auth-mark" aria-hidden="true">@include('partials.logo-mark')</span>
                <span>{{ $appName }}</span>
            </a>
            @yield('auth-content')
        </div>
    </main>

    <footer class="auth-footer">
        <a href="{{ route('privacy') }}">Kebijakan Privasi</a>
        <span aria-hidden="true">·</span>
        <a href="{{ route('terms') }}">Ketentuan Layanan</a>
        <span aria-hidden="true">·</span>
        <span class="auth-version">v{{ $version }}</span>
    </footer>
    @yield('auth-scripts')
</body>
</html>
