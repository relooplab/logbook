@php
    $preheaderText = $opening;
@endphp
<x-mail::message :category="'Workspace'" :tone="'info'" :preheader="$preheaderText">
<h1>{{ $subject }}</h1>
<p class="greeting">{{ $greeting ?? ('Halo, '.$penerima) }}</p>

{{ $opening }}

<table class="list" width="100%" cellpadding="0" cellspacing="0" role="presentation">
@foreach ($files as $file)
<tr>
<td class="list-item{{ $loop->first ? ' list-item-first' : '' }}">
<p class="list-name">{{ $file['name'] }}</p>
<p class="list-meta-line">
@if (! empty($file['bab']))
<span class="list-tag">{{ $file['bab'] }}</span>
@endif
{{ $file['time'] }}
</p>
</td>
</tr>
@endforeach
</table>

Klik tombol di bawah untuk membuka workspace dan meninjau file.

<x-mail::button :url="$url">
Buka Workspace
</x-mail::button>

<p class="signature">Salam,<br>{{ config('app.name') }}</p>

<x-slot:subcopy>
Jika tombol di atas tidak bisa diklik, salin dan tempel tautan berikut ke browser Anda:

<span class="break-all">{{ $url }}</span>
</x-slot:subcopy>
</x-mail::message>
