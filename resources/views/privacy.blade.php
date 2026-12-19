@extends('layouts.public')

@section('title', 'Kebijakan Privasi · '.$appName)
@section('canonical', route('privacy'))
@section('description', 'Kebijakan Privasi '.$appName.': data yang dikumpulkan, tujuan, berbagi, Google Drive, penyimpanan, dan hak pengguna.')

@section('content')
<a href="#konten" class="landing-skip">Lewati navigasi</a>

<header class="landing-header">
    <div class="landing-container flex items-center justify-between gap-4 h-16">
        <a href="{{ route('landing') }}" class="flex items-center gap-2.5 min-w-0 font-heading font-extrabold tracking-tight text-text-primary" aria-label="{{ $appName }} — Beranda">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center">@include('partials.logo-mark')</span>
            <span class="hidden sm:inline truncate text-sm sm:text-base">{{ $appName }}</span>
        </a>
        <div class="flex items-center gap-1.5 shrink-0">
            <button type="button" data-theme-toggle class="landing-icon-button" aria-label="Ganti mode gelap atau terang" title="Mode gelap/terang">
                <span data-icon-dark class="material-symbols-outlined icon-md">dark_mode</span>
                <span data-icon-light class="material-symbols-outlined icon-md hidden">light_mode</span>
            </button>
            <a href="{{ route('login') }}" class="landing-nav-link inline-flex">Masuk</a>
            <a href="{{ route('register') }}" class="landing-button landing-button-primary">Daftar <span aria-hidden="true" class="hidden sm:inline">gratis ↗</span></a>
        </div>
    </div>
</header>

<main id="konten" class="landing-container py-8 sm:py-12">
    <article class="mx-auto max-w-3xl rounded-card border border-border bg-bg-surface p-5 sm:p-8" aria-labelledby="privacy-title">
        <nav aria-label="Breadcrumb" class="mb-2 text-xs text-text-secondary">
            <a href="{{ route('landing') }}" class="hover:text-brand hover:underline">Beranda</a>
            <span aria-hidden="true">›</span>
            <span>Kebijakan Privasi</span>
        </nav>
        <h1 id="privacy-title" class="font-heading text-2xl font-bold text-text-primary">Kebijakan Privasi</h1>
        <p class="mt-1 text-sm text-text-secondary">Tanggal berlaku: 19 Desember 2026 · <a href="{{ route('terms') }}" class="hover:text-brand hover:underline">Ketentuan Layanan</a></p>

        <div class="petunjuk-prose mt-6">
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
</main>

@include('landing.partials.footer')
@endsection

@section('scripts')
<script>
    (function () {
        var button = document.querySelector('[data-theme-toggle]');
        if (!button) return;
        function sync() {
            var dark = document.documentElement.classList.contains('dark');
            button.querySelector('[data-icon-dark]').classList.toggle('hidden', !dark);
            button.querySelector('[data-icon-light]').classList.toggle('hidden', dark);
        }
        button.addEventListener('click', function () {
            var dark = document.documentElement.classList.toggle('dark');
            try { localStorage.setItem('lbta-theme', dark ? 'dark' : 'light'); } catch (e) {}
            sync();
        });
        sync();
    })();
</script>
@endsection
