@extends('layouts.public')

@section('title', 'Kebijakan Privasi · '.$appName)
@section('canonical', route('privacy'))
@section('description', 'Kebijakan Privasi '.$appName.': data yang dikumpulkan, tujuan, berbagi, Google Drive, penyimpanan, dan hak pengguna.')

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
                <span>Kebijakan Privasi</span>
            </nav>
            <p class="lp-eyebrow">Dokumen hukum</p>
            <h1 id="privacy-title" class="lp-doc-title">Kebijakan Privasi</h1>
            <p class="lp-doc-meta">
                <span>Tanggal berlaku: 19 Desember 2026</span>
                <a href="{{ route('terms') }}">Ketentuan Layanan</a>
            </p>
        </header>

        <div class="lp-doc-layout">
            <article class="lp-doc-main">
                <div class="lp-prose">
                    <h2>1. Data yang dikumpulkan</h2>
                    <ul>
                        <li><strong>Akun</strong>: nama, alamat email, NIM/NIDN, institusi/afiliasi, dan peran (mahasiswa, dosen, admin).</li>
                        <li><strong>Isi akademik</strong>: entri logbook, berkas Workspace, bahan seminar/sidang, berkas dan keputusan Finalisasi, pesan/chat, serta jadwal bimbingan.</li>
                        <li><strong>Data teknis</strong>: log server (misalnya waktu akses dan galat) serta cookie sesi untuk menjaga Anda tetap masuk.</li>
                    </ul>

                    <h2>2. Tujuan penggunaan</h2>
                    <p>Data digunakan untuk menjalankan bimbingan Tugas Akhir/Kerja Praktik: mencatat bimbingan, mengelola berkas, review, seminar/sidang, dan finalisasi. Data tidak dijual, tidak digunakan untuk iklan, dan tidak digunakan untuk melatih model AI.</p>

                    <h2>3. Berbagi data</h2>
                    <p>Data hanya dapat diakses oleh pihak dalam program — mahasiswa, pembimbing, penguji, dan admin institusi — sesuai hak aksesnya, serta oleh penyedia infrastruktur server yang menjalankan aplikasi.</p>

                    <h2>4. Google Drive (opsional)</h2>
                    <p>Backup ke Google Drive hanya aktif bila Anda menghubungkannya sendiri dari halaman Profil. Aplikasi meminta scope <code>drive.file</code> untuk berkas backup dan <code>openid email</code> hanya untuk membaca alamat email akun Google Anda:</p>
                    <ul>
                        <li>Aplikasi hanya membuat dan memperbarui berkas backup di folder <strong>Logbook – Backup</strong> pada Google Drive Anda.</li>
                        <li>Aplikasi tidak membaca, mengubah, atau menghapus berkas lain di Drive Anda.</li>
                        <li>Berkas backup di Drive tidak dihapus ketika berkas di Logbook dihapus.</li>
                        <li>Token akses disimpan terenkripsi. Anda dapat memutuskan koneksi kapan saja di halaman Profil atau melalui <a href="https://myaccount.google.com/permissions" target="_blank" rel="noopener noreferrer">https://myaccount.google.com/permissions</a>.</li>
                        <li>Data yang diperoleh dari Google API tidak dipindahkan ke pihak lain.</li>
                    </ul>
                    <p>Penggunaan dan pemindahan informasi yang diterima dari Google API oleh Logbook mematuhi <a href="https://developers.google.com/terms/api-services-user-data-policy" target="_blank" rel="noopener noreferrer">Google API Services User Data Policy</a>, termasuk persyaratan Limited Use.</p>

                    <h2>5. Penyimpanan &amp; keamanan</h2>
                    <p>Aplikasi diakses melalui HTTPS, token layanan pihak ketiga disimpan terenkripsi, dan pengelola melakukan backup data secara manual/operasional.</p>
                    <p>Masa simpan data mengikuti perintah terjadwal yang berjalan di server:</p>
                    <ul>
                        <li>Akun yang tidak memverifikasi email dihapus otomatis setelah 7 hari.</li>
                        <li>Mahasiswa yang permintaan programnya masih menunggu persetujuan dosen lebih dari 1 bulan (dan tidak memiliki program aktif lain) dihapus otomatis.</li>
                        <li>Data lain disimpan selama akun aktif atau selama diperlukan institusi.</li>
                    </ul>

                    <h2>6. Hak pengguna &amp; kontak</h2>
                    <p>Anda dapat mengakses data Anda, memperbaikinya di halaman Profil, dan meminta penghapusan dengan menghubungi kontak pengelola:</p>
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
                        <li><a href="{{ route('terms') }}">Ketentuan Layanan <x-icon name="arrow-right" aria-hidden="true" /></a></li>
                        <li><a href="{{ route('petunjuk.public') }}">Panduan pengguna <x-icon name="arrow-right" aria-hidden="true" /></a></li>
                        <li><a href="{{ route('landing') }}">Beranda <x-icon name="arrow-right" aria-hidden="true" /></a></li>
                    </ul>
                </div>
                @if ($privacyContact)
                    <div class="lp-card">
                        <h2 class="lp-card-title">Kontak</h2>
                        <p>Pertanyaan tentang data Anda: <a href="mailto:{{ $privacyContact }}">{{ $privacyContact }}</a></p>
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
