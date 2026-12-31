<h3 class="text-sm font-medium text-text-primary">Sesi disetujui</h3>
<div class="mt-2 flex items-baseline justify-between gap-3">
    <span class="text-sm text-text-primary">{{ $card['approved'] }} dari {{ $card['target'] }} sesi</span>
    <span class="font-mono text-[13px] leading-[18px] text-text-primary">{{ $card['percent'] }}%</span>
</div>
<div class="mt-2 h-1.5 overflow-hidden rounded-full bg-bg-panel" role="progressbar" aria-label="Sesi {{ $card['label'] }} disetujui" aria-valuemin="0" aria-valuemax="{{ $card['target'] }}" aria-valuenow="{{ min($card['approved'], $card['target']) }}">
    <div class="h-full rounded-full bg-brand" style="width: {{ $card['percent'] }}%"></div>
</div>
