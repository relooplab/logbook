@php
    $agendaTile = $agendaTerdekat->first();
    $tileLabel = $isCompletionCard ? 'Perlu tindakan' : 'Tindakan lain';
    $tileDesc = $isCompletionCard
        ? ($completion?->finished ? 'Semua tahap selesai' : 'Sebelum '.$ta->jenisLabel().' selesai')
        : 'Di luar langkah berikutnya';
@endphp
<dl class="grid min-w-0 grid-cols-2 gap-3 lg:grid-cols-3" aria-label="Ringkasan program">
    <div class="min-w-0 rounded-[12px] bg-brand-light p-3.5 sm:p-4">
        <dt class="flex items-center gap-1.5 text-xs font-semibold text-brand">
            <x-icon name="clipboard-list" class="icon-sm text-brand" />
            {{ $tileLabel }}
        </dt>
        <dd class="mt-1 text-[28px] font-semibold leading-tight tabular-nums text-brand">{{ $taskCount }}</dd>
        <dd class="text-xs text-text-secondary">{{ $tileDesc }}</dd>
    </div>
    <div class="bento-tile-success min-w-0 rounded-[12px] p-3.5 sm:p-4">
        <dt class="flex items-center gap-1.5 text-xs font-semibold text-status-success">
            <x-icon name="circle-check" class="icon-sm text-status-success" />
            Sesi disetujui
        </dt>
        <dd class="mt-1 text-[28px] font-semibold leading-tight tabular-nums text-status-success">{{ $approved }}/{{ $target }}</dd>
        <dd class="text-xs text-text-secondary">Target bimbingan</dd>
    </div>
    <div class="bento-tile-pending hidden min-w-0 rounded-[12px] p-3.5 sm:p-4 lg:block">
        <dt class="flex items-center gap-1.5 text-xs font-semibold text-status-pending">
            <x-icon name="calendar" class="icon-sm text-status-pending" />
            Agenda terdekat
        </dt>
        <dd class="mt-1 text-[28px] font-semibold leading-tight tabular-nums text-status-pending">{{ $agendaTile?->tanggal?->translatedFormat('j M') ?? '–' }}</dd>
        <dd class="text-xs text-text-secondary">{{ $agendaTile?->jenisLabel() ?? 'Belum ada jadwal' }}</dd>
    </div>
</dl>
