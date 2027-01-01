@php
    $preheaderText = 'Pemakaian penyimpanan Anda sudah mencapai '.$percent.'% dari kuota.';
@endphp
<x-mail::message :category="'Penyimpanan'" :tone="'warning'" :preheader="$preheaderText">
<h1>Kuota penyimpanan hampir penuh</h1>
<p class="greeting">{{ $greeting ?? ('Halo, '.$penerima) }}</p>

Pemakaian penyimpanan Anda sudah mencapai <strong>{{ $percent }}%</strong> dari kuota.

<x-mail::meter :percent="$percent" :caption="'Terpakai '.$usedMb.' MB dari '.$limitMb.' MB'" tone="warning" />

<x-mail::alert tone="warning">
Segera kelola file Anda untuk menghindari pemblokiran upload.
</x-mail::alert>

<x-mail::button :url="$url">
Kelola Penyimpanan
</x-mail::button>

<p class="signature">Salam,<br>{{ config('app.name') }}</p>

<x-slot:subcopy>
Jika tombol di atas tidak bisa diklik, salin dan tempel tautan berikut ke browser Anda:

<span class="break-all">{{ $url }}</span>
</x-slot:subcopy>
</x-mail::message>
