@props([
    'title' => null,
    'items' => [],
])
{{-- Panel detail label–nilai (email-safe: tabel dua kolom).
     $items: label => nilai. Nilai boleh string, HtmlString, atau array baris. --}}
<table class="panel detail" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="panel-content detail-content">
@if (filled($title))
<p class="detail-title">{{ $title }}</p>
@endif
<table class="detail-table" width="100%" cellpadding="0" cellspacing="0" role="presentation">
@foreach ($items as $label => $value)
@continue($value === null || $value === '' || $value === [])
<tr class="detail-row{{ $loop->first ? ' detail-row-first' : '' }}">
<td class="detail-label" width="132" valign="top">{{ $label }}</td>
<td class="detail-value" valign="top">
@if (is_array($value))
<ul class="detail-list">
@foreach ($value as $line)
<li>{{ $line }}</li>
@endforeach
</ul>
@elseif ($value instanceof \Illuminate\Support\HtmlString)
{!! $value !!}
@else
{{ $value }}
@endif
</td>
</tr>
@endforeach
</table>
</td>
</tr>
</table>
