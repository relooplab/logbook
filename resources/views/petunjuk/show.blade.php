@extends('layouts.app')

@section('title', $topic['label'].'. '.$topic['title'].' · Petunjuk')

@section('content')
<div class="space-y-6">
    <div class="grid min-w-0 gap-6 lg:grid-cols-[17rem_minmax(0,1fr)]">
        <aside class="min-w-0">
            @include('petunjuk.partials.nav')
        </aside>

        <article class="card min-w-0 p-5 sm:p-8" aria-labelledby="petunjuk-title">
            <nav aria-label="Breadcrumb" class="mb-2 text-xs text-text-secondary">
                <a href="{{ route('petunjuk.index') }}" class="hover:text-brand hover:underline">Petunjuk</a>
                <span aria-hidden="true">›</span>
                <span>{{ $groupTitle }}</span>
            </nav>
            <h1 id="petunjuk-title" class="font-heading text-2xl font-bold text-text-primary">
                <span class="mr-1 font-mono text-base text-text-secondary">{{ $topic['label'] }}</span>
                {{ $topic['title'] }}
                @if ($topic['star'])
                    <span class="ml-1 align-middle text-xs font-semibold text-status-pending">★ Langkah pertama</span>
                @endif
            </h1>

            <div class="petunjuk-prose mt-5">{!! $html !!}</div>

            <nav aria-label="Topik sebelum dan sesudah" class="mt-10 grid gap-3 border-t border-border pt-5 sm:grid-cols-2">
                @if ($prev)
                    <a href="{{ route('petunjuk.show', $prev['code']) }}" class="rounded-control border border-border p-3 text-sm hover:border-brand/60 hover:bg-bg-hover">
                        <span class="block text-xs text-text-secondary">‹ Sebelumnya</span>
                        <span class="font-semibold text-text-primary">{{ $prev['label'] }}. {{ $prev['title'] }}</span>
                    </a>
                @else
                    <span></span>
                @endif
                @if ($next)
                    <a href="{{ route('petunjuk.show', $next['code']) }}" class="rounded-control border border-border p-3 text-right text-sm hover:border-brand/60 hover:bg-bg-hover">
                        <span class="block text-xs text-text-secondary">Berikutnya ›</span>
                        <span class="font-semibold text-text-primary">{{ $next['label'] }}. {{ $next['title'] }}</span>
                    </a>
                @endif
            </nav>
        </article>
    </div>
</div>
@endsection
