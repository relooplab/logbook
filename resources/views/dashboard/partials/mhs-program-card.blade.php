@php
    $__kp = $card['is_kp'];
    $__heat = view('dashboard.partials.mhs-heat', ['weeks' => $card['weeks']])->render();
@endphp
<section class="{{ $__kp ? 'pgm-kp' : '' }} min-w-0 rounded-card border border-border bg-bg-surface p-5">
    <div class="flex min-w-0 items-center gap-3">
        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-control bg-brand-light" aria-hidden="true">
            <x-icon :name="$__kp ? 'building' : 'graduation-cap'" class="icon-md text-brand" />
        </span>
        <div class="min-w-0">
            <h2 class="text-[17px] font-semibold leading-6 text-text-primary">{{ $card['label'] }}</h2>
            <p class="truncate text-sm leading-5 text-text-secondary" title="{{ $card['sub'] }}">{{ $card['sub'] }}</p>
        </div>
    </div>

    @if ($solo)
        <div class="mt-4 flex min-w-0 flex-col gap-5 border-t border-border pt-4 lg:flex-row lg:gap-10">
            <div class="min-w-0 flex-1">
                <h3 class="text-sm font-medium text-text-primary">Aktivitas 12 bulan</h3>
                <div class="mt-2">{!! $__heat !!}</div>
                <p class="mt-2 text-xs text-text-secondary">
                    {{ $card['total'] > 0 ? $card['total'].' aktivitas dalam 12 bulan terakhir' : 'Belum ada aktivitas' }}
                </p>
            </div>
            <div class="flex w-full min-w-0 shrink-0 flex-col gap-5 lg:w-[398px]">
                @include('dashboard.partials.mhs-sessions', ['card' => $card])
                @include('dashboard.partials.mhs-program-actions', ['card' => $card])
            </div>
        </div>
    @else
        <div class="mt-4 border-t border-border pt-4">
            <h3 class="text-sm font-medium text-text-primary">Aktivitas 12 bulan</h3>
            <div class="mt-2">{!! $__heat !!}</div>
            <p class="mt-2 text-xs text-text-secondary">
                {{ $card['total'] > 0 ? $card['total'].' aktivitas dalam 12 bulan terakhir' : 'Belum ada aktivitas' }}
            </p>
        </div>
        <div class="mt-4 border-t border-border pt-4">
            @include('dashboard.partials.mhs-sessions', ['card' => $card])
        </div>
        <div class="mt-4">
            @include('dashboard.partials.mhs-program-actions', ['card' => $card])
        </div>
    @endif
</section>
