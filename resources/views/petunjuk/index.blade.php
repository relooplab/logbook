@extends('layouts.app')

@section('title', 'Petunjuk')

@section('content')
<div class="space-y-6">
    <x-page-header subtitle="Bantuan" title="Petunjuk Penggunaan"
        description="Panduan langkah demi langkah sesuai peran Anda. Pilih topik di daftar sebelah kiri." />

    <div class="grid min-w-0 gap-6 lg:grid-cols-[17rem_minmax(0,1fr)]">
        <aside class="min-w-0">
            @include('petunjuk.partials.nav')
        </aside>

        <div class="min-w-0 space-y-6">
            @if (trim(strip_tags($introHtml)) !== '')
                <div class="petunjuk-prose petunjuk-intro">{!! $introHtml !!}</div>
            @endif

            @if (count($firstSteps))
                <section class="card p-5 sm:p-6" aria-labelledby="first-steps-heading">
                    <h2 id="first-steps-heading" class="font-heading font-semibold text-text-primary">
                        <span class="text-status-pending" aria-hidden="true">★</span> Langkah pertama
                    </h2>
                    <p class="mt-1 text-sm text-text-secondary">Baru mendaftar? Selesaikan topik berikut secara berurutan.</p>
                    <ol class="mt-4 grid gap-3 sm:grid-cols-2">
                        @foreach ($firstSteps as $i => $t)
                            <li>
                                <a href="{{ route('petunjuk.show', $t['code']) }}"
                                   class="flex h-full items-start gap-3 rounded-control border border-border bg-bg-panel p-3 transition-colors hover:border-brand/60 hover:bg-bg-hover focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">
                                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand/15 text-xs font-bold text-brand">{{ $i + 1 }}</span>
                                    <span class="min-w-0">
                                        <span class="block text-sm font-semibold text-text-primary">{{ $t['title'] }}</span>
                                        <span class="mt-0.5 block text-xs text-text-secondary">{{ \App\Support\Petunjuk::summary($t) }}</span>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif

            @foreach ($nav as $group)
                <section class="card p-5 sm:p-6" aria-labelledby="group-{{ $group['key'] }}">
                    <h2 id="group-{{ $group['key'] }}" class="font-heading font-semibold text-text-primary">{{ $group['title'] }}</h2>
                    @if ($group['intro'] !== '')
                        <p class="mt-1 text-sm text-text-secondary">{{ strip_tags(\Illuminate\Support\Str::markdown($group['intro'])) }}</p>
                    @endif
                    <ul class="mt-3 divide-y divide-border">
                        @foreach ($group['topics'] as $t)
                            <li>
                                <a href="{{ route('petunjuk.show', $t['code']) }}" class="flex items-center gap-3 py-2.5 text-sm hover:text-brand focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">
                                    <span class="w-8 shrink-0 font-mono text-xs text-text-secondary">{{ $t['label'] }}</span>
                                    <span class="min-w-0 flex-1 font-medium text-text-primary">{{ $t['title'] }}</span>
                                    @if ($t['star'])<span class="text-status-pending" title="Langkah pertama">★</span>@endif
                                    <span class="material-symbols-outlined icon-sm text-text-secondary" aria-hidden="true">chevron_right</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach

        </div>
    </div>
</div>
@endsection
