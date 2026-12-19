@extends('layouts.public')

@section('title', 'Ketentuan Layanan · '.$appName)
@section('canonical', route('terms'))
@section('description', 'Ketentuan Layanan '.$appName.': penerimaan, layanan, akun, penggunaan, konten pengguna, Google Drive, ketersediaan, dan batasan tanggung jawab.')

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
    <article class="mx-auto max-w-3xl rounded-card border border-border bg-bg-surface p-5 sm:p-8" aria-labelledby="terms-title">
        <nav aria-label="Breadcrumb" class="mb-2 text-xs text-text-secondary">
            <a href="{{ route('landing') }}" class="hover:text-brand hover:underline">Beranda</a>
            <span aria-hidden="true">›</span>
            <span>Ketentuan Layanan</span>
        </nav>
        <h1 id="terms-title" class="font-heading text-2xl font-bold text-text-primary">Ketentuan Layanan</h1>
        <p class="mt-1 text-sm text-text-secondary">Tanggal berlaku: 19 Desember 2026</p>

        <div class="petunjuk-prose mt-6">
            <h2>1. Penerimaan ketentuan</h2>
            <p>Dengan mendaftar atau menggunakan {{ $appName }}, Anda menyetujui Ketentuan Layanan ini dan <a href="{{ route('privacy') }}" class="hover:text-brand hover:underline">Kebijakan Privasi</a>. Bila Anda tidak menyetujui ketentuan ini, jangan gunakan layanan.</p>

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
            <p>Backup ke Google Drive bersifat opsional dan berjalan satu arah ke Drive milik Anda. Penggunaan integrasi ini juga tunduk pada ketentuan Google. Anda dapat memutuskan koneksi kapan saja, dan berkas yang sudah tersalin tetap berada di Google Drive Anda. Lihat <a href="{{ route('privacy') }}" class="hover:text-brand hover:underline">Kebijakan Privasi</a> untuk detail data.</p>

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
