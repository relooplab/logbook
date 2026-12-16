{{-- Kartu utama tahap penyelesaian (varian A): jalur menuju Selesai + satu fokus.
     Data dari App\Support\TaCompletion ($completion); penanda next-step sama dengan kartu biasa. --}}
@php
    $c = $completion;
    $f = $c->focus;
    $ring = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';
    $toneClass = match ($c->finished ? 'finished' : $f['tone']) {
        'finished' => 'border-status-success/45 from-status-success/[0.16]',
        'danger' => 'border-status-danger/45 from-status-danger/[0.12]',
        'pending' => 'border-status-pending/45 from-status-pending/[0.12]',
        'success' => 'border-status-success/40 from-status-success/[0.12]',
        default => 'border-brand/40 from-brand/[0.16]',
    };
    $focusClass = match ($f['tone']) {
        'danger' => 'border-status-danger/40 bg-status-danger/[0.06]',
        'pending' => 'border-status-pending/40 bg-status-pending/[0.06]',
        'success' => 'border-status-success/40 bg-status-success/[0.06]',
        default => 'border-brand/35 bg-brand/[0.06]',
    };
    $eyebrowClass = match ($f['tone']) {
        'danger' => 'text-status-danger',
        'pending' => 'text-status-pending',
        'success' => 'text-status-success',
        default => 'text-brand',
    };
    $dotClass = fn (string $state) => match ($state) {
        'done' => 'border-status-success bg-status-success/15 text-status-success',
        'now' => 'border-brand bg-brand/10 text-brand ring-4 ring-brand/20',
        'wait' => 'border-status-pending bg-status-pending/10 text-status-pending',
        'action' => 'border-status-danger bg-status-danger/10 text-status-danger',
        'goal' => 'border-dashed border-border bg-bg-surface text-text-secondary',
        default => 'border-border bg-bg-surface text-text-secondary',
    };
    $dotIcon = fn (string $state, string $key) => match (true) {
        $state === 'done' && $key === 'selesai' => 'workspace_premium',
        $state === 'done' => 'check',
        $state === 'wait' => 'hourglass_top',
        $state === 'action' => 'priority_high',
        $state === 'skip' => 'remove',
        $key === 'selesai' => 'flag',
        default => null,
    };
    $labelClass = fn (string $state) => match ($state) {
        'now' => 'text-brand',
        'action' => 'text-status-danger',
        'todo', 'optional', 'goal', 'skip' => 'text-text-secondary',
        default => 'text-text-primary',
    };
    $done = $c->doneCount();
    $sidangWord = $ta->isKp() ? 'Seminar KP' : 'Sidang';
    $heading = $c->finished
        ? $f['title']
        : ($c->sidangDone ? 'Satu tahap lagi: penyelesaian '.$ta->jenisLabel() : $sidangWord.', lalu penyelesaian '.$ta->jenisLabel());
@endphp
<section class="min-w-0 rounded-card border bg-bg-surface bg-gradient-to-br via-transparent to-transparent p-5 sm:p-6 {{ $toneClass }}" aria-labelledby="next-step-heading" data-next-step="{{ $nextStep }}" data-completion="{{ $c->finished ? 'selesai' : $f['tone'] }}">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <p class="text-xs font-bold uppercase tracking-wider {{ $c->finished ? 'text-status-success' : 'text-brand' }}">{{ $c->finished ? 'Selesai' : 'Menuju selesai · '.$done.' dari 4 langkah' }}</p>
        <span class="rounded-full border border-border bg-bg-panel px-2.5 py-0.5 text-xs font-semibold text-text-primary">{{ $ta->jenisLabel() }} · {{ $ta->faseLabel() }}</span>
    </div>
    <h2 id="next-step-heading" class="mt-2 break-words font-heading text-xl font-bold leading-tight text-text-primary sm:text-2xl">{{ $heading }}</h2>
    @if ($c->finished)
        <p class="mt-2 max-w-3xl break-words text-sm text-text-secondary">{{ $f['desc'] }}</p>
        @if ($f['note'])
            <p class="mt-2 max-w-3xl break-words text-sm text-text-primary">{{ $f['note'] }}</p>
        @endif
    @endif

    <ol class="mt-5 grid min-w-0 sm:grid-cols-5" aria-label="Langkah menuju {{ $ta->jenisLabel() }} selesai">
        @foreach ($c->steps as $i => $s)
            <li class="relative flex min-w-0 gap-3 pb-4 last:pb-0 sm:flex-col sm:gap-2 sm:pb-0 sm:pr-3" data-completion-step="{{ $s['key'] }}" data-state="{{ $s['state'] }}" @if (in_array($s['state'], ['now', 'action'], true)) aria-current="step" @endif>
                @unless ($loop->last)
                    <span class="absolute bottom-0 left-[15px] top-9 w-0.5 sm:bottom-auto sm:left-10 sm:right-1 sm:top-[15px] sm:h-0.5 sm:w-auto {{ in_array($s['state'], ['done', 'skip'], true) ? 'bg-status-success' : 'bg-border' }}" aria-hidden="true"></span>
                @endunless
                <span class="relative z-[1] flex h-8 w-8 shrink-0 items-center justify-center rounded-full border-2 text-xs font-bold {{ $dotClass($s['state']) }}" aria-hidden="true">@if ($dotIcon($s['state'], $s['key']))<span class="material-symbols-outlined icon-sm">{{ $dotIcon($s['state'], $s['key']) }}</span>@else{{ $i + 1 }}@endif</span>
                <div class="min-w-0">
                    <p class="text-sm font-semibold leading-snug {{ $labelClass($s['state']) }}">{{ $s['label'] }}<span class="sr-only"> ({{ \App\Support\TaCompletion::STATE_LABELS[$s['state']] ?? $s['state'] }})</span></p>
                    <p class="mt-0.5 break-words text-xs leading-snug text-text-secondary">{{ $s['meta'] }}</p>
                </div>
            </li>
        @endforeach
    </ol>

    @if ($c->finished)
        @if ($f['primary'] || $f['links'])
            <div class="mt-5 flex flex-wrap items-center gap-x-5 gap-y-3">
                @if ($f['primary'])
                    <a href="{{ $f['primary'][1] }}" class="btn-primary inline-flex min-h-[44px] w-full items-center justify-center gap-2 px-5 py-2.5 text-sm font-semibold sm:w-auto {{ $ring }}"><span class="material-symbols-outlined icon-sm" aria-hidden="true">download</span>{{ $f['primary'][0] }}</a>
                @endif
                @foreach ($f['links'] as [$label, $href])
                    <a href="{{ $href }}" class="text-sm font-semibold text-brand hover:underline {{ $ring }}">{{ $label }}</a>
                @endforeach
            </div>
        @endif
    @else
        <div class="mt-5 rounded-card border p-4 sm:p-5 {{ $focusClass }}" data-completion-focus>
            <p class="text-xs font-bold uppercase tracking-wider {{ $eyebrowClass }}">{{ $f['eyebrow'] }}</p>
            <h3 class="mt-1 break-words text-base font-bold leading-snug text-text-primary sm:text-lg">{{ $f['title'] }}</h3>
            @if ($f['desc'])
                <p class="mt-1.5 max-w-3xl break-words text-sm text-text-secondary">{{ $f['desc'] }}</p>
            @endif
            @if ($f['note'])
                <p class="mt-3 flex max-w-3xl items-start gap-2 rounded-control border border-status-pending/35 bg-status-pending/10 px-3 py-2 text-xs text-text-primary"><span class="material-symbols-outlined icon-sm text-status-pending" aria-hidden="true">schedule</span><span>{{ $f['note'] }}</span></p>
            @endif
            @if ($f['primary'] || $f['links'])
                <div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-3">
                    @if ($f['primary'])
                        <a href="{{ $f['primary'][1] }}" class="btn-primary inline-flex min-h-[44px] w-full items-center justify-center gap-2 px-5 py-2.5 text-sm font-semibold sm:w-auto {{ $ring }}">{{ $f['primary'][0] }}<span class="material-symbols-outlined icon-sm" aria-hidden="true">arrow_forward</span></a>
                    @endif
                    @foreach ($f['links'] as [$label, $href])
                        <a href="{{ $href }}" class="text-sm font-semibold text-brand hover:underline {{ $ring }}">{{ $label }}</a>
                    @endforeach
                </div>
            @endif
        </div>
    @endif
</section>
