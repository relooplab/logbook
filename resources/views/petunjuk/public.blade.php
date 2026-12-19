@extends('layouts.public')

@section('title', $topic['label'].'. '.$topic['title'].' · Panduan '.$appName)
@section('canonical', route('petunjuk.public'))
@section('description', 'Panduan '.$appName.': cara mendaftar akun mahasiswa atau dosen, memverifikasi email, dan masuk.')

@section('content')
<a href="#konten" class="landing-skip">Lewati navigasi</a>

@include('landing.partials.header')

<main id="konten" class="landing-container py-8 sm:py-12">
    <article class="mx-auto max-w-3xl rounded-card border border-border bg-bg-surface p-5 sm:p-8" aria-labelledby="petunjuk-title">
        <nav aria-label="Breadcrumb" class="mb-2 text-xs text-text-secondary">
            <a href="{{ route('landing') }}" class="hover:text-brand hover:underline">Beranda</a>
            <span aria-hidden="true">›</span>
            <span>Panduan</span>
        </nav>
        <h1 id="petunjuk-title" class="font-heading text-2xl font-bold text-text-primary">
            <span class="mr-1 font-mono text-base text-text-secondary">{{ $topic['label'] }}</span>
            {{ $topic['title'] }}
        </h1>

        <div class="petunjuk-prose mt-5">{!! $html !!}</div>

        <aside class="mt-10 rounded-control border border-brand/40 bg-brand/5 p-4 sm:p-5" aria-label="Panduan lengkap">
            <p class="font-semibold text-text-primary">Panduan lengkap tersedia setelah masuk</p>
            <p class="mt-1 text-sm text-text-secondary">
                Langkah berikutnya untuk mahasiswa (memilih dosen, menulis logbook, seminar) dan dosen
                (afiliasi, menerima mahasiswa, review) ada di menu <strong>Petunjuk</strong> di dalam aplikasi.
            </p>
            <div class="mt-4 flex flex-wrap gap-2">
                <a href="{{ route('register') }}" class="landing-button landing-button-primary">Daftar</a>
                <a href="{{ route('login') }}" class="landing-button landing-button-ghost">Masuk</a>
            </div>
        </aside>
    </article>
</main>

@include('landing.partials.footer')
@endsection

@section('scripts')
@vite(['resources/css/landing-header.css', 'resources/js/landing-header.js'])
@endsection
