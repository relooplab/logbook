@php
    $emailTitle = $reminder
        ? 'Pengingat: berkas finalisasi menunggu'
        : 'Berkas finalisasi menunggu persetujuan';

    $preheaderText = $reminder
        ? 'Pengingat: '.$namaMahasiswa.' masih menunggu keputusan Anda untuk '.$jumlah.' berkas finalisasi.'
        : $namaMahasiswa.' mengirim '.$jumlah.' berkas finalisasi untuk disetujui.';

    $details = [
        'Mahasiswa' => $namaMahasiswa,
        'Program' => $jenisProgram,
        'Berkas ('.$jumlah.')' => $items,
    ];
@endphp
<x-mail::message :category="'Finalisasi'" :tone="$reminder ? 'warning' : 'info'" :preheader="$preheaderText">
<h1>{{ $emailTitle }}</h1>
<p class="greeting">{{ $greeting ?? ('Halo, '.$penerima) }}</p>

@if ($reminder)
Pengingat: berkas finalisasi berikut masih menunggu keputusan Anda.
@else
Berkas finalisasi berikut dikirim untuk disetujui.
@endif

<x-mail::detail title="Detail pengajuan" :items="$details" />

@if ($reminder)
Mohon periksa kembali berkas tersebut dan berikan keputusan Anda.
@else
Silakan periksa berkas tersebut dan ambil keputusan melalui halaman review.
@endif

<x-mail::button :url="$actionUrl">{{ $actionText }}</x-mail::button>

<p class="signature">Salam,<br>{{ config('app.name') }}</p>

<x-slot:subcopy>
Jika tombol "{{ $actionText }}" tidak bisa diklik, salin dan tempel URL berikut ke browser Anda:

<span class="break-all"><a href="{{ $actionUrl }}" style="color: #2458ac;">{{ $displayableActionUrl }}</a></span>
</x-slot:subcopy>
</x-mail::message>
