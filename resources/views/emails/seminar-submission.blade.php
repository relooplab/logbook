@php
    $emailTitle = ($isUpdate ?? false)
        ? 'Perubahan bahan '.$jenisLabel
        : 'Bahan '.$jenisLabel.' dikirim';

    $preheaderText = ($isUpdate ?? false)
        ? (($role ?? 'dosen') === 'mahasiswa'
            ? 'Salinan ringkas perubahan bahan '.$jenisLabel.' Anda.'
            : 'Perubahan bahan '.$jenisLabel.' dari '.$namaMahasiswa.'.')
        : (($role ?? 'dosen') === 'mahasiswa'
            ? 'Salinan ringkas bahan '.$jenisLabel.' yang Anda kirim.'
            : $namaMahasiswa.' mengirim bahan '.$jenisLabel.' untuk direview.');

    $details = [
        'Jenis' => $jenisLabel,
        'Mahasiswa' => $namaMahasiswa,
        'Tanggal' => $tanggal,
        'Waktu' => $waktuMulai.' – '.$waktuSelesai.' ('.$durasiMenit.' menit)',
        'Lokasi' => $lokasi,
    ];

    if (! empty($meetingLink)) {
        $details['Video conference'] = new \Illuminate\Support\HtmlString(
            '<a href="'.e($meetingLink).'" style="color: #2458ac; word-break: break-word;">'
            .e(preg_replace('~^https?://~i', '', $meetingLink)).'</a>'
        );
    }

    $details['Diundang'] = $diundang;

    if ($catatan) {
        $details['Catatan'] = $catatan;
    }
@endphp
<x-mail::message :category="'Jadwal'" :tone="($isUpdate ?? false) ? 'warning' : 'info'" :preheader="$preheaderText">
<h1>{{ $emailTitle }}</h1>
<p class="greeting">{{ $greeting ?? ('Halo, '.$penerima) }}</p>

@if (($isUpdate ?? false) && ($role ?? 'dosen') === 'mahasiswa')
Anda memperbarui bahan <strong>{{ $jenisLabel }}</strong>. Berikut salinan ringkas terbaru untuk acuan Anda.
@elseif (($isUpdate ?? false))
Mahasiswa <strong>{{ $namaMahasiswa }}</strong> memperbarui bahan <strong>{{ $jenisLabel }}</strong>. Mohon periksa kembali detail terbaru di bawah sebelum jadwal dimulai.
@elseif (($role ?? 'dosen') === 'mahasiswa')
Anda telah mengirim bahan <strong>{{ $jenisLabel }}</strong>. Berikut salinan ringkas untuk acuan Anda.
@else
Mahasiswa <strong>{{ $namaMahasiswa }}</strong> telah mengirim bahan <strong>{{ $jenisLabel }}</strong> beserta dokumen pendukungnya. Mohon untuk direview sebelum jadwal dimulai.
@endif

@if (($isUpdate ?? false) && !empty($changedFields ?? []))
> <strong>Yang berubah:</strong> {{ implode(', ', $changedFields) }}
@endif

<x-mail::detail title="Detail Jadwal" :items="$details" />

<x-mail::button :url="$urlUndangan">
Buka Surat Undangan di Browser
</x-mail::button>

@if ($urlMateri)
<x-mail::button :url="$urlMateri" color="secondary">
Buka Materi di Browser
</x-mail::button>
@endif

@if (!empty($urlAnotasi ?? null))
<x-mail::button :url="$urlAnotasi" color="secondary">
✎ Buka & Anotasi Materi
</x-mail::button>

Catatan anotasi hanya terlihat oleh Anda sampai Anda memilih mengirimnya ke mahasiswa. Perlu login.

@endif
[Lihat Detail Bahan]({{ $urlDetail }})

Lampiran <strong>.ics</strong> memuat jadwal di atas — buka untuk menambahkannya ke kalender Anda.

<x-slot:subcopy>
Jika tombol di atas tidak berfungsi, salin tautan berikut ke browser Anda:

<strong>Surat Undangan ({{ $namaFileUndangan }}):</strong> <span class="break-all">{{ $urlUndangan }}</span>

@if ($urlMateri)
<strong>Materi ({{ $namaFileMateri }}):</strong> <span class="break-all">{{ $urlMateri }}</span>
@endif

<strong>Detail Bahan:</strong> <span class="break-all">{{ $urlDetail }}</span>
</x-slot:subcopy>
</x-mail::message>
