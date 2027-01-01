@props(['tone' => 'info'])
{{-- Kotak catatan bernada (info / success / warning / danger). Warna inline
     karena tone berbeda per email; isi mendukung markdown ringan. --}}
@php
    $palette = [
        'info' => ['bg' => '#f0ebff', 'border' => '#ddd4f7', 'text' => '#3f2e78', 'dot' => '#5840a8'],
        'success' => ['bg' => '#ddf7ec', 'border' => '#b7e6d3', 'text' => '#0b3f30', 'dot' => '#12634c'],
        'warning' => ['bg' => '#fff0dc', 'border' => '#f0d7b3', 'text' => '#5b3607', 'dot' => '#874008'],
        'danger' => ['bg' => '#feecef', 'border' => '#f6c9d0', 'text' => '#7a1520', 'dot' => '#b22232'],
    ];
    $palette = $palette[$tone] ?? $palette['info'];
    $body = Illuminate\Mail\Markdown::parse($slot);
    $body = preg_replace(
        '/<p>/',
        '<p style="margin: 0; font-size: 14px; line-height: 1.55; color: '.$palette['text'].';">',
        (string) $body
    );
@endphp
<table class="alert alert-{{ $tone }}" width="100%" cellpadding="0" cellspacing="0" role="presentation" style="margin: 20px 0;">
<tr>
<td class="alert-content" style="background-color: {{ $palette['bg'] }}; border: 1px solid {{ $palette['border'] }}; border-radius: 10px; padding: 13px 16px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
<tr>
<td class="alert-mark" width="16" valign="top" style="color: {{ $palette['dot'] }}; font-size: 10px; line-height: 22px;">&#9679;</td>
<td class="alert-text" valign="top" style="color: {{ $palette['text'] }}; font-size: 14px; line-height: 1.55;">
{!! $body !!}
</td>
</tr>
</table>
</td>
</tr>
</table>
