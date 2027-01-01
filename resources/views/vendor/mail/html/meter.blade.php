@props([
    'percent' => 0,
    'caption' => null,
    'tone' => 'warning',
])
{{-- Meter pemakaian (mis. kuota penyimpanan): angka besar + bar tabel. --}}
@php
    $pct = max(0, min(100, (int) $percent));
    $toneColor = match ($tone) {
        'danger' => '#b22232',
        'success' => '#12634c',
        default => '#874008',
    };
@endphp
<table class="meter" width="100%" cellpadding="0" cellspacing="0" role="presentation" style="margin: 22px 0 4px;">
<tr>
<td>
<p class="meter-value" style="margin: 0; font-size: 30px; line-height: 1.1; font-weight: 600; letter-spacing: -0.02em; color: #151618;">{{ $pct }}%</p>
@if (filled($caption))
<p class="meter-caption" style="margin: 4px 0 0; font-size: 13px; line-height: 1.5; color: #565b64;">{{ $caption }}</p>
@endif
<table class="meter-bar" width="100%" cellpadding="0" cellspacing="0" role="presentation" style="margin-top: 12px; border-collapse: collapse;">
<tr>
<td class="meter-fill" width="{{ $pct }}%" style="background-color: {{ $toneColor }}; font-size: 0; line-height: 0; height: 8px; border-radius: 999px 0 0 999px;">&nbsp;</td>
<td class="meter-track" width="{{ 100 - $pct }}%" style="background-color: #e9ebef; font-size: 0; line-height: 0; height: 8px; border-radius: 0 999px 999px 0;">&nbsp;</td>
</tr>
</table>
</td>
</tr>
</table>
