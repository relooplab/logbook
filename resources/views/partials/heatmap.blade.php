@php
    $weekCount = count($heatmap);
    $weekMonths = [];
    foreach ($heatmap as $weekIdx => $week) {
        $weekMonths[$weekIdx] = \Carbon\Carbon::parse($week[0]['date'])->month;
    }

    $header = [];
    foreach ($heatmap as $weekIdx => $week) {
        $header[$weekIdx] = '';
        $isMonthStart = $weekIdx === 0 || $weekMonths[$weekIdx] !== $weekMonths[$weekIdx - 1];
        if (! $isMonthStart) {
            continue;
        }

        $nextMonthIdx = null;
        for ($j = $weekIdx + 1; $j < $weekCount; $j++) {
            if ($weekMonths[$j] !== $weekMonths[$weekIdx]) {
                $nextMonthIdx = $j;
                break;
            }
        }
        if ($nextMonthIdx !== null && ($nextMonthIdx - $weekIdx) < 3) {
            continue;
        }

        $header[$weekIdx] = str_replace('Agt', 'Agu', \Carbon\Carbon::parse($week[0]['date'])->translatedFormat('M'));
    }

    $totalActivities = 0;
    $lastActivityDate = null;
    foreach ($heatmap as $week) {
        foreach ($week as $cell) {
            $count = (int) ($cell['count'] ?? 0);
            if ($count > 0) {
                $totalActivities += $count;
                if ($lastActivityDate === null || $cell['date'] > $lastActivityDate) {
                    $lastActivityDate = $cell['date'];
                }
            }
        }
    }
    $lastActivityLabel = $lastActivityDate
        ? str_replace('Agt', 'Agu', \Carbon\Carbon::parse($lastActivityDate)->translatedFormat('d M Y'))
        : null;

    if (!function_exists('heatColor')) {
        function heatColor($c) {
            if ($c <= 0) return 'bg-bg-hover';
            if ($c === 1) return 'bg-accent-blue/40';
            return 'bg-accent-blue';
        }
    }
@endphp
<p class="sr-only">{{ $totalActivities }} aktivitas dalam 12 bulan terakhir.@if ($lastActivityLabel) Terakhir {{ $lastActivityLabel }}.@endif</p>
<div dir="rtl" tabindex="0" role="region" aria-label="Grafik aktivitas 12 bulan" class="overflow-x-auto rounded-control focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
    <div dir="ltr" class="w-max min-w-full">
        <table class="border-separate" style="border-spacing:2px" aria-hidden="true">
            <tr>
                <td></td>
                @foreach ($header as $weekIdx => $label)
                    <td class="p-0 align-bottom">
                        <div class="relative h-4 w-0">
                            @if ($label !== '')
                                <span class="absolute top-0 whitespace-nowrap text-xs text-text-secondary {{ $loop->last ? 'right-0' : 'left-0' }}">{{ $label }}</span>
                            @endif
                        </div>
                    </td>
                @endforeach
            </tr>
            @for ($day = 0; $day < 7; $day++)
                @php
                    $dayDate = \Carbon\Carbon::parse($heatmap[0][$day]['date']);
                    $dayLabel = match ($dayDate->dayOfWeekIso) {
                        1 => 'Sen',
                        3 => 'Rab',
                        5 => 'Jum',
                        default => '',
                    };
                @endphp
                <tr>
                    <td class="pr-1 text-xs text-text-secondary">{{ $dayLabel }}</td>
                    @foreach ($heatmap as $week)
                        @php $cell = $week[$day]; @endphp
                        <td>
                            <span class="block h-3 w-3 rounded-sm {{ heatColor($cell['count']) }}"
                                title="{{ str_replace('Agt', 'Agu', \Carbon\Carbon::parse($cell['date'])->translatedFormat('d M Y')) }}: {{ $cell['count'] }} aktivitas"></span>
                        </td>
                    @endforeach
                </tr>
            @endfor
        </table>
    </div>
</div>
<div class="mt-2 flex items-center gap-1 text-xs text-text-secondary">
    Sedikit <span class="h-2.5 w-2.5 rounded-sm bg-bg-hover"></span>
    <span class="h-2.5 w-2.5 rounded-sm bg-accent-blue/40"></span>
    <span class="h-2.5 w-2.5 rounded-sm bg-accent-blue"></span>
    Banyak
</div>
