@php
    $programs = \App\Support\ProgramContext::programs(auth()->user());
    $currentTa = $ta ?? null;
@endphp

@if ($programs->count() > 1)
    <div class="flex flex-wrap gap-2">
        @foreach ($programs as $p)
            <a href="{{ $route ? route($route, array_merge($routeParams ?? [], ['program' => $p->jenis])) : '#' }}"
                @if ($currentTa && $currentTa->id === $p->id) aria-current="page" @endif
                class="inline-flex min-h-[44px] items-center px-4 py-2 rounded-xl text-sm font-medium border transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand
                {{ $currentTa && $currentTa->id === $p->id ? 'bg-brand text-on-accent dark:text-on-accent border-brand' : 'bg-bg-surface text-text-secondary border-border hover:bg-bg-hover' }}">
                {{ $p->jenisLabel() }}
                @if ($p->status_ta === \App\Models\MahasiswaTa::STATUS_AKTIF)
                    <span class="ml-1 text-xs opacity-80">(aktif)</span>
                @endif
            </a>
        @endforeach
    </div>
@endif