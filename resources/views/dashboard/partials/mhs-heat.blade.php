@php
    $__cols = count($weeks);
    $__labels = [];
    $__last = null;
    foreach ($weeks as $__i => $__w) {
        $__d = \Illuminate\Support\Carbon::parse($__w[0]['date']);
        $__m = $__d->translatedFormat('M');
        if ($__m !== $__last && ($__i === 0 || $__d->day <= 7) && $__i < $__cols - 1) {
            $__labels[$__i] = $__m;
        }
        $__last = $__m;
    }
    $__today = now()->toDateString();
    $__total = 0;
    $__lastDate = null;
    foreach ($weeks as $__w) {
        foreach ($__w as $__day) {
            $__c = (int) $__day['count'];
            if ($__day['date'] <= $__today && $__c > 0) {
                $__total += $__c;
                $__lastDate = $__day['date'];
            }
        }
    }
@endphp
<p class="sr-only">
    Grafik aktivitas 12 bulan: {{ $__total }} aktivitas{{ $__lastDate ? ', terakhir '.\Illuminate\Support\Carbon::parse($__lastDate)->translatedFormat('d M Y') : '' }}.
</p>
<div class="min-w-0" role="img" aria-label="Grafik aktivitas 12 bulan">
    <div class="relative mb-1 h-[17px]" aria-hidden="true">
        @foreach ($__labels as $__i => $__m)
            <span class="absolute top-0 text-xs leading-[17px] text-text-secondary" style="left: {{ round($__i * 100 / $__cols, 2) }}%">{{ $__m }}</span>
        @endforeach
    </div>
    <div class="grid grid-flow-col gap-[2px]" aria-hidden="true" style="grid-template-rows: repeat(7, minmax(0, 1fr)); grid-template-columns: repeat({{ $__cols }}, minmax(0, 1fr));">
        @foreach ($weeks as $__w)
            @foreach ($__w as $__day)
                @php $__c = (int) $__day['count']; @endphp
                <span class="aspect-square w-full rounded-[2px] {{ $__day['date'] > $__today ? 'bg-transparent' : ($__c >= 2 ? 'bg-brand' : ($__c === 1 ? 'bg-brand/50' : 'bg-bg-panel')) }}"></span>
            @endforeach
        @endforeach
    </div>
</div>
