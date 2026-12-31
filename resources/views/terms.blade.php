@extends('layouts.public')

@section('title', 'Ketentuan Layanan · '.$appName)
@section('canonical', route('terms'))
@section('description', 'Ketentuan Layanan '.$appName.': penerimaan, layanan, akun, penggunaan, konten pengguna, Google Drive, ketersediaan, dan batasan tanggung jawab.')

@section('head-extra')
@vite('resources/css/landing.css')
@endsection

@section('content')
<a href="#konten" class="landing-skip">Lewati navigasi</a>

@include('landing.partials.header-landing')

<main id="konten" tabindex="-1" class="lp-doc outline-none">
    <div class="lp-shell">
        <header class="lp-doc-head">
            <nav aria-label="Breadcrumb" class="lp-doc-crumb">
                <a href="{{ route('landing') }}">Beranda</a>
                <x-icon name="chevron-right" aria-hidden="true" />
                <span>Ketentuan Layanan</span>
            </nav>
            <p class="lp-eyebrow">Dokumen hukum</p>
            <h1 id="terms-title" class="lp-doc-title">Ketentuan Layanan</h1>
            <p class="lp-doc-meta">
                <span>Tanggal berlaku: 19 Desember 2026</span>
                <a href="{{ route('privacy') }}">Kebijakan Privasi</a>
            </p>
        </header>

        <div class="lp-doc-layout">
            <article class="lp-doc-main">
                <div class="lp-prose">
                    <h2>1. Penerimaan ketentuan</h2>
                    <p>Dengan mendaftar atau menggunakan {{ $appName }}, Anda menyetujui Ketentuan Layanan ini dan <a href="{{ route('privacy') }}">Kebijakan Privasi</a>. Bila Anda tidak menyetujui ketentuan ini, jangan gunakan layanan.</p>

                    <h2>2. Layanan</h2>
                    <p>{{ $appName }} adalah platform bimbingan Tugas Akhir/Kerja Praktik yang mencakup logbook, workspace berkas, seminar/sidang, finalisasi, pesan, dan notifikasi. Layanan disediakan oleh pengelola institusi.</p>

                    <h2>3. Akun</h2>
                    <ul>
                        <li>Anda wajib memberikan data pendaftaran yang benar, seperti nama, NIM/NIDN, dan email institusi.</li>
                        <li>Anda bertanggung jawab menjaga kerahasiaan kata sandi akun Anda.</li>
                        <li>Satu akun untuk satu orang.</li>
                        <li>Admin institusi dapat menyetujui, menolak, atau menonaktifkan akun.</li>
                        <li>Akun yang tidak memverifikasi email dihapus otomatis setelah 7 hari. Permintaan program mahasiswa yang masih menunggu persetujuan lebih dari 1 bulan tanpa program aktif lain dihapus otomatis.</li>
                    </ul>

                    <h2>4. Penggunaan yang dilarang</h2>
                    <ul>
                        <li>Mengunggah malware atau konten yang melanggar hukum atau hak cipta.</li>
                        <li>Mengakses data pengguna lain tanpa hak.</li>
                        <li>Mengganggu layanan, termasuk scraping masif dan serangan terhadap sistem.</li>
                        <li>Memalsukan identitas atau data akademik.</li>
                    </ul>

                    <h2>5. Konten pengguna</h2>
                    <p>Berkas dan isi yang Anda unggah tetap menjadi milik Anda dan/atau institusi. Anda memberi izin terbatas kepada aplikasi untuk menyimpan, memproses, dan menampilkannya kepada pihak berhak (pembimbing, penguji, admin) demi menjalankan layanan. Tanggung jawab atas orisinalitas dan integritas akademik konten tetap ada pada pengguna.</p>

                    <h2>6. Integrasi Google Drive (opsional)</h2>
                    <p>Backup ke Google Drive bersifat opsional dan berjalan satu arah ke Drive milik Anda. Penggunaan integrasi ini juga tunduk pada ketentuan Google. Anda dapat memutuskan koneksi kapan saja, dan berkas yang sudah tersalin tetap berada di Google Drive Anda. Lihat <a href="{{ route('privacy') }}">Kebijakan Privasi</a> untuk detail data.</p>

                    <h2>7. Ketersediaan &amp; perubahan layanan</h2>
                    <p>Layanan disediakan "sebagaimana adanya". Dapat terjadi pemeliharaan atau gangguan, dan pengelola dapat mengubah fitur layanan. Anda tetap disarankan menyimpan salinan sendiri berkas-berkas penting.</p>

                    <h2>8. Batasan tanggung jawab</h2>
                    <p>Sejauh diizinkan hukum, pengelola tidak bertanggung jawab atas kehilangan data atau kerugian tidak langsung. Layanan ini bukan pengganti sistem akademik resmi institusi.</p>

                    <h2>9. Pengakhiran</h2>
                    <p>Anda dapat meminta penghapusan akun melalui kontak di bawah. Pengelola dapat menangguhkan akun yang melanggar ketentuan ini.</p>

                    <h2>10. Perubahan ketentuan</h2>
                    <p>Perubahan ketentuan diumumkan dengan memperbarui tanggal berlaku pada halaman ini. Penggunaan layanan secara berkelanjutan setelah perubahan berarti Anda menyetujui ketentuan yang diperbarui.</p>

                    <h2>11. Hukum yang berlaku &amp; kontak</h2>
                    <p>Ketentuan ini tunduk pada hukum Republik Indonesia. Untuk pertanyaan mengenai ketentuan ini, hubungi:</p>
                    @if ($privacyContact)
                        <p><a href="mailto:{{ $privacyContact }}">{{ $privacyContact }}</a></p>
                    @else
                        <p>Hubungi admin institusi Anda melalui menu <strong>Kirim Masukan</strong> di aplikasi.</p>
                    @endif
                </div>
            </article>

            <aside class="lp-doc-aside" aria-label="Dokumen terkait">
                <div class="lp-card">
                    <h2 class="lp-card-title">Dokumen terkait</h2>
                    <ul class="lp-card-links">
                        <li><a href="{{ route('privacy') }}">Kebijakan Privasi <x-icon name="arrow-right" aria-hidden="true" /></a></li>
                        <li><a href="{{ route('petunjuk.public') }}">Panduan pengguna <x-icon name="arrow-right" aria-hidden="true" /></a></li>
                        <li><a href="{{ route('landing') }}">Beranda <x-icon name="arrow-right" aria-hidden="true" /></a></li>
                    </ul>
                </div>
                @if ($privacyContact)
                    <div class="lp-card">
                        <h2 class="lp-card-title">Kontak</h2>
                        <p>Pertanyaan tentang ketentuan ini: <a href="mailto:{{ $privacyContact }}">{{ $privacyContact }}</a></p>
                    </div>
                @endif
            </aside>
        </div>
    </div>
</main>

@include('landing.partials.footer-landing')
@endsection

@section('scripts')
@vite('resources/js/landing-header.js')
@endsection
