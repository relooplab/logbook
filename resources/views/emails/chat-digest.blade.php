@php
    $preheaderText = filled($opening) ? $opening : $intro;
@endphp
<x-mail::message :category="'Pesan'" :tone="'info'" :preheader="$preheaderText">
<h1>{{ $subject }}</h1>
<p class="greeting">{{ $greeting ?? ('Halo, '.$penerima) }}</p>

@if (filled($opening))
{{ $opening }}

@endif
{{ $intro }}

<table class="list" width="100%" cellpadding="0" cellspacing="0" role="presentation">
@foreach ($items as $item)
<tr>
<td class="list-item{{ $loop->first ? ' list-item-first' : '' }}">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="list-name" align="left" valign="middle">{{ $item['sender'] }}</td>
<td class="list-meta" align="right" valign="middle">{{ $item['time'] }}</td>
</tr>
</table>
<p class="list-body">{{ $item['body'] }}</p>
</td>
</tr>
@endforeach
</table>

@if (filled($closing))
{{ $closing }}

@endif
<x-mail::button :url="$url">
Balas di Aplikasi
</x-mail::button>

<p class="signature">Salam,<br>{{ config('app.name') }}</p>

<x-slot:subcopy>
Jika tombol di atas tidak bisa diklik, salin dan tempel tautan berikut ke browser Anda:

<span class="break-all">{{ $url }}</span>
</x-slot:subcopy>
</x-mail::message>
