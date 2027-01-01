@props([
    'url',
    'category' => null,
    'tone' => 'info',
])
{{-- Wordmark email: teks two-tone dengan inline style (klien email tidak
     menjalankan Tailwind). "Logbook" → Log biru + book emas sesuai token
     Academic Minimal v2; nama kustom institusi → satu warna. Label kategori
     di kanan memberi konteks jenis email. Tanpa logo gambar karena dukungan
     SVG di Gmail/Outlook buruk. --}}
@php
    $brandName = trim((string) config('app.name', 'Logbook'));
    $categoryColor = match ($tone) {
        'warning' => '#874008',
        'danger' => '#b22232',
        'success' => '#12634c',
        default => '#6b7280',
    };
@endphp
<tr>
<td class="email-header">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
<tr>
<td class="email-brand" align="left" valign="middle">
<a href="{{ $url }}" class="brand-link" style="text-decoration: none;">
@if ($brandName === 'Logbook')
<span class="brand-wordmark" style="font-family: 'Geist', -apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; font-size: 20px; line-height: 1; font-weight: 700; letter-spacing: -0.01em;"><span class="brand-log" style="color: #2458ac;">Log</span><span class="brand-book" style="color: #874008;">book</span></span>
@else
<span class="brand-wordmark brand-custom" style="font-family: 'Geist', -apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; font-size: 19px; line-height: 1; font-weight: 700; letter-spacing: -0.01em; color: #151618;">{{ $brandName }}</span>
@endif
</a>
</td>
@if (filled($category))
<td class="email-category" align="right" valign="middle" style="color: {{ $categoryColor }};">{{ mb_strtoupper($category) }}</td>
@endif
</tr>
</table>
</td>
</tr>
