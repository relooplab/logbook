<section class="card min-w-0 p-4 sm:p-5" aria-labelledby="journey-heading">
    <h2 id="journey-heading" class="font-semibold text-text-primary">Perjalanan {{ $ta->jenisLabel() }}</h2>
    <div class="mt-3 flex gap-1" aria-hidden="true">
        @foreach ($faseKeys as $i => $key)
            <span title="{{ $faseLabels[$key] ?? $key }}" class="h-2 flex-1 rounded-full {{ $i < $faseIndex ? 'bg-status-success' : ($i === $faseIndex ? 'bg-brand' : 'bg-bg-hover') }}"></span>
        @endforeach
    </div>
    <ol class="sr-only">
        @foreach ($faseKeys as $i => $key)
            <li>{{ $faseLabels[$key] ?? $key }}: {{ $i < $faseIndex ? 'selesai' : ($i === $faseIndex ? 'saat ini' : 'akan datang') }}</li>
        @endforeach
    </ol>
    @php
        $finalFaseLabel = $faseLabels[end($faseKeys)] ?? 'Selesai';
    @endphp
    @if ($completion && $completion->finished)
        <p class="mt-2 text-sm font-semibold text-text-primary">Fase {{ $faseIndex + 1 }} dari {{ count($faseKeys) }}: {{ $ta->faseLabel() }}</p>
        <p class="text-xs text-text-secondary">Riwayat bimbingan tetap tersimpan dan bisa direkap kapan saja.</p>
    @elseif ($completion)
        <p class="mt-2 text-sm font-semibold text-text-primary">Fase {{ $faseIndex + 1 }} dari {{ count($faseKeys) }}: {{ $ta->faseLabel() }} · tahap penyelesaian</p>
        <p class="text-xs text-text-secondary">Fase {{ $finalFaseLabel }} terbuka otomatis setelah semua berkas finalisasi disetujui dosen terkait, atau ditetapkan dosen pembimbing/penguji.</p>
    @else
        <p class="mt-2 text-sm font-semibold text-text-primary">Fase {{ $faseIndex + 1 }} dari {{ count($faseKeys) }}: {{ $ta->faseLabel() }}</p>
        <p class="text-xs text-text-secondary">@if (isset($faseKeys[$faseIndex + 1]))Berikutnya: {{ $faseLabels[$faseKeys[$faseIndex + 1]] ?? $faseKeys[$faseIndex + 1] }} · @endif Fase ditetapkan oleh dosen pembimbing.</p>
    @endif

    @if ($completion && $completion->finished)
        <p class="mt-4 text-sm text-text-secondary">Tahap penyelesaian sudah dilalui; riwayat bimbingan tetap dapat direkap kapan saja.</p>
    @elseif ($completion)
        @php
            $doneSteps = $completion->doneCount();
        @endphp
        <div class="mt-4 flex justify-between text-sm"><span class="text-text-secondary">Penyelesaian: {{ $doneSteps }} dari 4 langkah</span><strong class="tabular-nums text-text-primary">{{ $doneSteps * 25 }}%</strong></div>
        <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-bg-hover" role="progressbar" aria-label="Langkah penyelesaian" aria-valuemin="0" aria-valuemax="4" aria-valuenow="{{ $doneSteps }}" aria-valuetext="{{ $doneSteps }} dari 4 langkah penyelesaian"><div class="h-full rounded-full bg-status-success" style="width: {{ $doneSteps * 25 }}%"></div></div>
        <p class="mt-2 text-xs text-text-secondary">{{ $approved }} sesi bimbingan disetujui sepanjang {{ $ta->jenisLabel() }}.</p>
    @else
        <div class="mt-4 flex justify-between text-sm"><span class="text-text-secondary">{{ $approved }} / {{ $target }} sesi disetujui</span><strong class="tabular-nums text-text-primary">{{ $progressPercent }}%</strong></div>
        <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-bg-hover" role="progressbar" aria-label="Sesi bimbingan disetujui" aria-valuemin="0" aria-valuemax="{{ max(1, $target) }}" aria-valuenow="{{ min($approved, max(1, $target)) }}" aria-valuetext="{{ $approved }} dari {{ $target }} sesi disetujui"><div class="h-full rounded-full bg-brand" style="width: {{ min(100, max(0, $progressPercent)) }}%"></div></div>
        <div class="mt-3 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs"><span class="badge {{ $ritmeBadge }}">Ritme: {{ $ritmeLabel }}</span><span class="text-text-secondary">{{ $regularityTooltip }}</span></div>
    @endif

    <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs font-semibold text-brand">
        @if ($ta->pembimbing1 || $ta->pembimbing2)
            <a href="{{ route('logbook.export.pdf', $ta) }}" class="inline-flex min-h-[44px] items-center hover:underline lg:min-h-0 {{ $focusRing }}">Rekap PDF</a>
            <a href="{{ route('logbook.export.excel', $ta) }}" class="inline-flex min-h-[44px] items-center hover:underline lg:min-h-0 {{ $focusRing }}">Excel</a>
        @endif
        @if ($ta->isKp())
            <a href="{{ route('logbook-harian.index', $ta) }}" class="inline-flex min-h-[44px] items-center hover:underline lg:min-h-0 {{ $focusRing }}">Logbook Harian</a>
            <a href="{{ route('profil-perusahaan.index', $ta) }}" class="inline-flex min-h-[44px] items-center hover:underline lg:min-h-0 {{ $focusRing }}">Profil Perusahaan</a>
        @endif
    </div>
</section>
