@php
    $agendaTile = $agendaTerdekat->first();
    $tileLabel = $isCompletionCard ? 'Perlu tindakan' : 'Tindakan lain';
    $tileDesc = $isCompletionCard
        ? ($completion?->finished ? 'Semua tahap selesai' : 'Sebelum '.$ta->jenisLabel().' selesai')
        : 'Di luar langkah berikutnya';
@endphp
<dl class="grid min-w-0 grid-cols-2 gap-3 lg:grid-cols-3" aria-label="Ringkasan program">
    <div class="min-w-0 rounded-[12px] bg-brand-light p-3.5 sm:p-4">
        <dt class="flex items-center gap-1.5 text-xs font-bold text-brand">
            <span class="material-symbols-outlined icon-sm text-brand" aria-hidden="true">assignment</span>
            {{ $tileLabel }}
        </dt>
        <dd class="mt-1 text-[28px] font-extrabold leading-tight tabular-nums text-brand">{{ $taskCount }}</dd>
        <dd class="text-xs text-text-secondary">{{ $tileDesc }}</dd>
    </div>
    <div class="bento-tile-success min-w-0 rounded-[12px] p-3.5 sm:p-4">
        <dt class="flex items-center gap-1.5 text-xs font-bold text-status-success">
            <span class="material-symbols-outlined icon-sm text-status-success" aria-hidden="true">check_circle</span>
            Sesi disetujui
        </dt>
        <dd class="mt-1 text-[28px] font-extrabold leading-tight tabular-nums text-status-success">{{ $approved }}/{{ $target }}</dd>
        <dd class="text-xs text-text-secondary">Target bimbingan</dd>
    </div>
    <div class="bento-tile-pending hidden min-w-0 rounded-[12px] p-3.5 sm:p-4 lg:block">
        <dt class="flex items-center gap-1.5 text-xs font-bold text-status-pending">
            <span class="material-symbols-outlined icon-sm text-status-pending" aria-hidden="true">calendar_month</span>
            Agenda terdekat
        </dt>
        <dd class="mt-1 text-[28px] font-extrabold leading-tight tabular-nums text-status-pending">{{ $agendaTile?->tanggal?->translatedFormat('j M') ?? '–' }}</dd>
        <dd class="text-xs text-text-secondary">{{ $agendaTile?->jenisLabel() ?? 'Belum ada jadwal' }}</dd>
    </div>
</dl>
