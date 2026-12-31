@extends('layouts.app')
@section('title', 'Dashboard Mahasiswa')

@section('content')
@php
    $ov = $overview;
    $multi = $ov['multi'];
    $tasks = $ov['tasks'];
    $primary = $tasks[0] ?? null;
    $rest = array_slice($tasks, 1);
    $toneText = fn (string $tone) => match ($tone) {
        'danger' => 'text-status-danger',
        'warning' => 'text-status-pending',
        'muted' => 'text-text-secondary',
        default => 'text-brand',
    };
    $runningCards = collect($ov['cards'])->reject(fn ($c) => $c['finished'])->values();
    $solo = $runningCards->count() < 2;
@endphp

<div class="min-w-0 space-y-5">
    {{-- Sapaan --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-[30px] font-semibold leading-[41px] text-text-primary">{{ $ov['greeting'] }}</h1>
            <p class="mt-1 text-sm leading-5 text-text-secondary">{{ $ov['summary'] }}</p>
        </div>
        @if ($ov['kp_done'] && isset($ov['cards']['KP']))
            <a href="{{ $ov['cards']['KP']['detail_url'] }}" class="pgm-kp flex items-center gap-3 rounded-[16px] bg-brand-light p-2 pr-4 hover:bg-brand-light/70">
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-control bg-brand text-on-accent" aria-hidden="true">
                    <x-icon name="award" class="icon-md" />
                </span>
                <span class="min-w-0">
                    <span class="block text-sm font-medium leading-5 text-text-primary">Kerja Praktik selesai</span>
                    <span class="block text-xs leading-[17px] text-text-secondary">{{ $ov['kp_approved'] }} sesi bimbingan, lihat riwayat</span>
                </span>
            </a>
        @endif
    </div>

    {{-- Area bersama: tugas + jadwal --}}
    <section class="flex min-w-0 flex-col overflow-hidden rounded-card border border-border bg-bg-surface lg:flex-row" aria-label="Tugas dan jadwal">
        <div class="min-w-0 flex-1">
            @if ($primary)
                <div class="{{ $primary['is_kp'] ? 'pgm-kp' : '' }} flex flex-col items-start gap-3 bg-brand-light p-6" @if (! empty($primary['step'])) data-next-step="{{ $primary['step'] }}" @endif>
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($multi)
                            @include('dashboard.partials.mhs-tag', ['program' => $primary['program'], 'solid' => true])
                        @endif
                        @if (! empty($primary['state']))
                            <span class="inline-flex items-center gap-1.5 text-[13px] font-semibold leading-[18px] {{ $toneText($primary['tone']) }}">
                                <x-icon :name="$primary['icon']" class="icon-sm" />
                                {{ $primary['state'] }}
                            </span>
                        @endif
                    </div>
                    <div class="min-w-0">
                        <h2 class="break-words text-[28px] font-semibold leading-[38px] text-text-primary">{{ $primary['title'] }}</h2>
                        <p class="mt-1 text-sm leading-5 text-text-secondary">{{ $primary['desc'] }}</p>
                    </div>
                    <a href="{{ $primary['cta'][1] }}" class="inline-flex h-11 items-center gap-2 rounded-control bg-brand px-4 text-sm font-semibold text-on-accent transition-opacity hover:opacity-90">
                        {{ $primary['cta'][0] }}
                        <x-icon name="arrow-right" class="icon-sm" />
                    </a>
                </div>
            @else
                <div class="flex items-center gap-3 p-6">
                    <x-icon name="circle-check" class="icon-md shrink-0 text-status-success" />
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-text-primary">Bagian Anda sudah selesai</p>
                        <p class="text-xs text-text-secondary">Catatan yang sudah dikirim sedang diperiksa dosen.</p>
                    </div>
                </div>
            @endif
            @foreach ($rest as $t)
                <a href="{{ $t['cta'][1] }}" class="flex min-h-[59px] items-center gap-3 border-t border-border px-5 py-2.5 hover:bg-bg-hover">
                    @if ($multi)
                        @include('dashboard.partials.mhs-tag', ['program' => $t['program']])
                    @endif
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-medium text-text-primary">{{ $t['title'] }}</span>
                        <span class="block truncate text-xs text-text-secondary">{{ $t['desc'] }}</span>
                    </span>
                    <x-icon name="chevron-right" class="icon-md shrink-0 text-text-secondary" />
                </a>
            @endforeach
        </div>

        <div class="flex min-w-0 w-full flex-col border-t border-border lg:w-[432px] lg:shrink-0 lg:border-l lg:border-t-0">
            <h2 class="px-5 pb-1 pt-4 text-[17px] font-semibold leading-6 text-text-primary">Jadwal terdekat</h2>
            @forelse ($ov['agenda'] as $a)
                <a href="{{ $a['url'] }}" class="flex min-h-[68px] items-center gap-3 px-5 py-2.5 hover:bg-bg-hover {{ $loop->index ? 'border-t border-border' : '' }}">
                    <span class="flex h-12 w-12 shrink-0 flex-col items-center justify-center rounded-control bg-bg-panel">
                        <span class="text-[17px] font-semibold leading-6 text-text-primary">{{ $a['day'] }}</span>
                        <span class="text-xs leading-[17px] text-text-secondary">{{ $a['month'] }}</span>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-medium text-text-primary">{{ $a['title'] }}</span>
                        <span class="block truncate text-xs text-text-secondary">{{ $a['sub'] }}</span>
                    </span>
                    @if ($multi && $a['program'])
                        @include('dashboard.partials.mhs-tag', ['program' => $a['program']])
                    @endif
                </a>
            @empty
                <p class="px-5 pb-4 text-sm text-text-secondary">Belum ada jadwal.</p>
            @endforelse
            @if ($ov['announcement'])
                <a href="{{ route('announcements.index') }}" class="flex min-h-[59px] items-center gap-3 border-t border-border px-5 py-2.5 hover:bg-bg-hover">
                    <x-icon name="megaphone" class="icon-md shrink-0 text-text-secondary" />
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-medium text-text-primary">{{ $ov['announcement']->title }}</span>
                        <span class="block truncate text-xs text-text-secondary">Pengumuman dari {{ $ov['announcement']->sender?->name }} · {{ $ov['announcement']->created_at?->diffForHumans() }}</span>
                    </span>
                    <x-icon name="chevron-right" class="icon-md shrink-0 text-text-secondary" />
                </a>
            @endif
        </div>
    </section>

    {{-- Area bersama: posisi + menunggu dosen --}}
    @php
        $finalPos = collect($ov['positions'])->first(fn ($p) => ! empty($p['final']));
        $normalPos = collect($ov['positions'])->reject(fn ($p) => ! empty($p['final']))->values();
    @endphp

    @if ($finalPos)
        <section class="min-w-0 rounded-card border border-border bg-bg-surface" aria-labelledby="mhs-final-heading" data-next-step="completion">
            <h2 id="mhs-final-heading" class="px-5 pb-1 pt-4 text-[17px] font-semibold leading-6 text-text-primary">{{ $finalPos['title'] }}</h2>
            <ol class="grid min-w-0 gap-3 px-5 py-4 md:grid-cols-5 md:gap-4">
                @foreach ($finalPos['steps'] as $step)
                    @php
                        [$__icon, $__color] = match ($step['state']) {
                            'done' => ['circle-check', 'text-status-success'],
                            'now' => ['clock', 'text-brand'],
                            'wait' => ['hourglass', 'text-status-pending'],
                            default => ['hourglass', 'text-text-secondary'],
                        };
                    @endphp
                    <li class="flex min-w-0 items-start gap-2.5">
                        <x-icon :name="$__icon" class="icon-lg mt-0.5 shrink-0 {{ $__color }}" />
                        <span class="min-w-0">
                            <span class="block text-sm font-medium leading-5 text-text-primary">{{ $step['label'] }}</span>
                            <span class="block text-xs leading-[17px] text-text-secondary">{{ $step['meta'] }}</span>
                        </span>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    @if ($normalPos->isNotEmpty())
        <div class="flex min-w-0 flex-col gap-5 lg:flex-row">
            <section class="min-w-0 flex-1 rounded-card border border-border bg-bg-surface" aria-labelledby="mhs-position-heading">
                <h2 id="mhs-position-heading" class="px-5 pb-1 pt-4 text-[17px] font-semibold leading-6 text-text-primary">Posisi Anda sekarang</h2>
                @foreach ($normalPos as $pos)
                    @php $__posMulti = $ov['multi'] || $normalPos->count() > 1; @endphp
                    <div class="{{ $pos['is_kp'] ? 'pgm-kp' : '' }} flex flex-col gap-3 px-5 py-3.5 md:flex-row md:items-center md:gap-4 {{ $loop->index ? 'border-t border-border' : '' }}">
                        @if ($__posMulti)
                            @include('dashboard.partials.mhs-tag', ['program' => $pos['key']])
                        @endif
                        <div class="min-w-0 md:w-[240px] md:shrink-0">
                            <p class="text-sm font-medium leading-5 text-text-primary">{{ $pos['title'] }}</p>
                            <p class="text-xs leading-[17px] text-text-secondary">{{ $pos['sub'] }}</p>
                        </div>
                        @if (empty($pos['pending']))
                            <div class="flex min-w-0 flex-1 items-center gap-1" aria-hidden="true">
                                @foreach ($pos['steps'] as $step)
                                    <span class="h-2 flex-1 rounded-full {{ $step['state'] === 'done' ? 'bg-brand' : ($step['state'] === 'now' ? 'border-[1.5px] border-brand bg-brand-light' : 'bg-bg-panel') }}"></span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </section>

            @if (! $finalPos)
                @include('dashboard.partials.mhs-waiting', ['ov' => $ov, 'multi' => $multi, 'wide' => 'lg:w-[422px] lg:shrink-0'])
            @endif
        </div>
    @endif

    @if ($finalPos)
        <div class="flex min-w-0 flex-col gap-5 lg:flex-row">
            @include('dashboard.partials.mhs-waiting', ['ov' => $ov, 'multi' => $multi, 'wide' => 'lg:w-[422px] lg:shrink-0'])
            <div class="min-w-0 flex-1">
                @include('dashboard.partials.mhs-activity', ['ov' => $ov, 'multi' => $multi, 'compact' => true])
            </div>
        </div>
    @else
        @include('dashboard.partials.mhs-activity', ['ov' => $ov, 'multi' => $multi, 'compact' => false])
    @endif

    {{-- Kolom program --}}
    @if ($runningCards->isNotEmpty())
        <div class="flex min-w-0 flex-col gap-5 lg:flex-row">
            @foreach ($runningCards as $card)
                <div class="min-w-0 {{ $solo ? 'w-full' : 'flex-1' }}">
                    @include('dashboard.partials.mhs-program-card', ['card' => $card, 'solo' => $solo])
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
