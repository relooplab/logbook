# Logbook Design System — Academic Minimal

**Versi dokumen:** 1.2 · **Berlaku sejak:** 30 Desember 2026 · **Diperbarui:** 31 Desember 2026

Panduan ini menerjemahkan **Academic Minimal / Logbook Design System v2** (AM2) di Page 1 Figma menjadi aturan implementasi antarmuka Logbook. Versi panduan berbeda dari versi aplikasi dan versi design system.

| Sumber | Lokasi |
| --- | --- |
| Design System v2 | [Figma — `90:10849`](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=90-10849) |
| Autentikasi | [Masuk, Daftar, Lupa dan Reset kata sandi](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=99-30138) |
| Dashboard — semua peran | [Seluruh layar, drawer dan menu profil](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=100-30782) |
| Dashboard — Mahasiswa | [Dark](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=100-30783) · [Light](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=100-31014) · [Ponsel](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=100-31245) |
| Dashboard — Dosen | [Dark](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=100-31397) · [Light](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=100-31562) · [Ponsel](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=100-31727) |
| Dashboard — Admin | [Dark](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=100-31785) · [Light](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=100-31926) · [Ponsel](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=100-32067) |
| Mahasiswa — panel terbuka | [Detail Program dan Statistik](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=100-32722) · [Ponsel](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=101-33161) |
| Landing page — Pixel Dither | [Figma — `88:3189`](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=88-3189) |

### Acuan saat memperbarui UI

| Pertanyaan | Acuan |
| --- | --- |
| Apa yang boleh dilihat dan dilakukan pengguna? | Source code aktif: route, policy, controller, model, validasi, Blade dan JavaScript. Pertahankan label, istilah akademik dan kondisi tampil. |
| Bagaimana tampilannya? | AM2: token, tipografi, ikon, komponen, varian dan perilaku interaksi. |
| Di mana komponennya ditempatkan? | Mockup halaman yang sesuai peran dan lebar layar. Satu frame hanya menunjukkan satu kondisi akun. |
| Bagaimana menerapkan dan mengujinya? | Panduan ini, terutama bagian 8–10 dan checklist bagian 14. |

Demo lama bukan acuan fungsi. Jika mockup tidak memuat aksi yang tersedia di source, pertahankan aksi itu untuk pengguna yang berhak dan catat selisihnya. Sebaliknya, jangan mengaktifkan fitur hanya karena ada di Figma. Nama akun, angka, versi, jadwal, batas unggah dan jumlah tahap dalam contoh bukan konstanta aplikasi.

## 1. Status implementasi

Dokumen ini menetapkan **standar desain target**. Per 31 Desember 2026 fondasi token, tipografi, shell dan komponen bersama sudah memakai Academic Minimal v2; halaman-halaman memakai token melalui alias sehingga tampilan ikut berubah. Struktur khusus yang hanya ada di mockup (mis. penggabungan panel dashboard) belum diterapkan agar fungsi, informasi, terminologi dan alur pengguna tidak berubah.

Token v2 di `resources/css/global.css` dan `public/css/global.css` (identik) dengan alias lama (`--bg-base`, `--brand`, `--status-*`, dst.) tetap dipertahankan selama transisi. Lihat [bagian 11](#11-pemetaan-ke-source-code).

| Area | Status |
| --- | --- |
| Design System v2 di Figma | Selesai, tersedia untuk dark dan light |
| Landing page Pixel Dither | Sudah di-commit di branch `feat/academic-minimal` (belum di-push) |
| Masuk, Daftar, Lupa dan Reset kata sandi ([Figma `99:30138`](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=99-30138)) | Sudah diimplementasikan di source code lokal (`layouts/auth.blade.php`, `resources/css/auth.css`; token v2 dibatasi ke halaman ini) |
| Dashboard Academic Minimal | Token, tipografi, shell dan komponen AM2 sudah dipakai; penataan ulang struktur panel mengikuti mockup belum diterapkan |
| Token di `resources/css/global.css` + `public/css/global.css` | Sudah memakai token AM2 (nilai `--am-*`) dengan alias lama |
| Font UI | Geist + Geist Mono dimuat di seluruh layout aplikasi |
| Shell aplikasi | Sidebar 252 px / 72 px collapsed, topbar 66 px, padding konten 36 px |
| Komponen bersama | Tombol, field, badge status (ikon + label), upload, tabel, avatar, checkbox mengikuti AM2 |
| Ikon Lucide | Sudah diseragamkan di Blade dan React pada branch kerja saat ini |

## 2. Prinsip desain

1. **Tenang, tetapi jelas.** Latar netral, border tipis, dan ruang yang cukup. Fokus utama diberikan melalui tipografi dan satu aksi utama.
2. **Peran dikenali dari aksen, bukan dari dekorasi.** Mahasiswa memakai biru, dosen memakai emas. Warna status tidak berubah mengikuti peran.
3. **Tidak bergantung pada warna.** Status selalu memiliki label teks; ikon dan bentuk menjadi petunjuk tambahan.
4. **Publik ekspresif, aplikasi fungsional.** Pixel Dither hanya untuk halaman publik. Pada autentikasi, letakkan pola di bagian bawah latar, bukan pada formulir. Area kerja, tabel dan penampil PDF tidak memakai dekorasi tersebut.
5. **Konsisten lintas tema.** Dark dan light memakai token semantik yang sama, bukan warna yang ditulis langsung per halaman.
6. **Dapat digunakan ulang.** Komponen memakai Auto Layout, variants, dan instance. Jangan menggandakan komponen untuk mengubah label.

## 3. Warna

Nama token pada tabel adalah nama variable di Figma. Nilai ditulis berurutan **Dark / Light**.

### 3.1 Permukaan dan teks

| Token | Dark | Light | Penggunaan |
| --- | --- | --- | --- |
| `canvas` | `#090909` | `#fafafa` | Latar halaman dan bidang isian |
| `surface` | `#101010` | `#ffffff` | Panel, kartu, tabel, dialog |
| `raised` | `#1c1c1c` | `#f0f1f3` | Bidang terangkat, hover netral, latar sekunder |
| `line` | `#292929` | `#dedfe3` | Garis dekoratif, pemisah, border panel |
| `control` | `#747474` | `#777981` | Border kontrol yang perlu dikenali, misalnya input |
| `text` | `#fafafa` | `#151618` | Teks utama dan ikon utama |
| `muted` | `#a6a6a6` | `#565b64` | Teks sekunder, metadata, placeholder |
| `onAccent` | `#101217` | `#ffffff` | Teks dan ikon di atas tombol beraksen |

Gunakan `line` untuk struktur visual. Gunakan `control` pada batas kontrol interaktif yang harus terbaca minimal 3:1 terhadap latarnya. Jangan memakai warna aksen sebagai border dekoratif.

### 3.2 Aksen peran

| Token | Dark | Light | Penggunaan |
| --- | --- | --- | --- |
| `student` | `#8bb4fc` | `#2458ac` | Teks, ikon, dan aksi utama mahasiswa |
| `studentTint` | `#152134` | `#e8f0ff` | Latar lembut untuk mahasiswa |
| `hoverStudent` | `#a3c5ff` | `#18468e` | Hover tombol utama mahasiswa |
| `lecturer` | `#eac083` | `#814b0a` | Teks, ikon, dan aksi utama dosen |
| `lecturerTint` | `#282014` | `#fff1d9` | Latar lembut untuk dosen |
| `hoverLecturer` | `#f6d097` | `#693b05` | Hover tombol utama dosen |

Hanya satu aksi utama per area yang memakai warna aksen. Tindakan sekunder memakai `secondary`, `outline`, atau `ghost` netral.

### 3.3 Status dan umpan balik

| Token | Dark | Light | Penggunaan |
| --- | --- | --- | --- |
| `success` | `#74cfab` | `#12634c` | Berhasil, disetujui |
| `successTint` | `#112920` | `#ddf7ec` | Latar alert sukses |
| `warning` | `#f3b872` | `#874008` | Peringatan, revisi diminta |
| `warningTint` | `#322112` | `#fff0dc` | Latar alert peringatan |
| `danger` | `#ff9999` | `#b22232` | Kesalahan, tindakan destruktif |
| `dangerTint` | `#35191e` | `#feecef` | Latar alert bahaya |
| `hoverDanger` | `#ffb3b3` | `#951525` | Hover tombol destruktif |
| `info` | `#bbafff` | `#5840a8` | Informasi, menunggu tinjauan |
| `infoTint` | `#241e38` | `#f0ebff` | Latar alert informasi |
| `progress` | `#67d7ed` | `#056478` | Revisi sedang dikerjakan, progres |
| `progressTint` | `#102b32` | `#dcf7fc` | Latar status progres |

Gunakan `danger` hanya untuk masalah atau tindakan yang merusak/menghapus. Jangan menggunakan warna bahaya untuk hiasan.

## 4. Status entri

Gunakan `LogbookEntry::statusLabel()` untuk tampilan. Enam status tersimpan mengikuti `LogbookEntry::STATUS_LABELS`; **Terkunci** adalah kondisi tampilan, bukan status tersimpan atau opsi filter tambahan. Warna status tidak mengikuti aksen mahasiswa/dosen.

| Status | Warna | Ikon Lucide |
| --- | --- | --- |
| Draf | `muted` dengan latar `raised` | `file-pen` |
| Menunggu Review | `info` dengan `infoTint` | `clock` |
| Disetujui | `success` dengan `successTint` | `circle-check` |
| Revisi Diminta | `warning` dengan `warningTint` | `message-square-warning` |
| Revisi Sedang Dikerjakan | `progress` dengan `progressTint` | `pencil-line` |
| Diarsipkan | `muted` dengan latar `raised` | `archive` |
| Terkunci | `muted` dengan latar `raised` | `lock` |

Badge berbentuk kapsul, tinggi 32–36 px, ikon di depan label. Selalu sediakan ruang untuk label panjang; jangan memotong teks atau mengecilkan font di bawah 12 px.

## 5. Tipografi

Font utama: **Geist** (Regular 400, Medium 500, SemiBold 600). Font data: **Geist Mono** Regular. Font lama Plus Jakarta Sans (dan varian mono lama pada palet v1) tidak dipakai pada UI baru.

| Style | Font | Ukuran / line-height | Weight | Penggunaan |
| --- | --- | --- | --- | --- |
| `Page` | Geist | 30 / 41 px | SemiBold | Judul halaman |
| `Focus` | Geist | 28 / 38 px | SemiBold | Judul fokus, modal utama, judul halaman ringkas |
| `Section` | Geist | 17 / 24 px | SemiBold | Judul kartu dan bagian |
| `Label` | Geist | 14 / 20 px | Medium | Label form, nama menu, teks penting |
| `Body` | Geist | 14 / 20 px | Regular | Isi dan teks pendukung |
| `Button` | Geist | 13 / 18 px | SemiBold | Label tombol dan badge |
| `Caption` | Geist | 12 / 17 px | Regular | Bantuan, error inline, metadata singkat |
| `Data` | Geist Mono | 13 / 18 px | Regular | Tanggal, NIM, ID, angka, waktu |
| `Mobile` | Geist | 16 / 24 px | Regular | Teks isian pada ponsel |

Aturan:

- Gunakan tracking `-3%` hanya untuk `Page` dan `Focus`.
- Teks isian pada ponsel **wajib 16 px** agar tidak memicu zoom otomatis browser.
- Jangan memakai font weight di bawah Regular atau di atas SemiBold pada UI aplikasi.
- Judul panjang harus dibungkus, bukan dipotong dengan ellipsis, kecuali pada tabel yang ruangnya terbatas dan sudah tersedia detail lengkap.

## 6. Ukuran, jarak, dan bentuk

| Elemen | Nilai |
| --- | --- |
| Grid dasar | 4 px |
| Skala jarak | 4, 8, 12, 16, 24, 32, 40, 48 px |
| Padding konten desktop | 36 px |
| Jarak antarpanel | 20 px |
| Sidebar desktop | 252 px |
| Sidebar collapsed | 72 px |
| Topbar | 66 px |
| Radius kecil | 6 px |
| Radius kontrol | 8 px |
| Radius panel | 10–12 px |
| Radius dialog | 16 px |
| Border default | 1 px |
| Target sentuh | minimal 44 × 44 px |

Pada kartu: gunakan `surface` dengan border `line` dan radius 10–12 px. Hindari kartu di dalam kartu. Untuk memisahkan isi dalam satu panel, gunakan jarak dan garis pemisah.

## 7. Ikon

- Pustaka tunggal: **Lucide Icons**.
- Ukuran UI: 18–20 px; ikon di tombol mengikuti tinggi teks atau 16–18 px.
- Ketebalan garis: **1.75 px** (stroke SVG 2 pada viewBox 24, diskalakan ke ukuran render).
- Warna mengikuti teks: gunakan `text`, `muted`, atau aksen yang sesuai.
- Jangan mencampur Material Symbols dengan Lucide pada tampilan baru.
- Ikon tanpa label wajib memiliki nama aksesibel, misalnya tombol menu atau tombol tema.
- Untuk ikon status, gunakan pemetaan pada [bagian 4](#4-status-entri).

## 8. Komponen

Design System v2 memiliki komponen native dalam dua tema. Pilih instance dari **Assets → AM2 → Dark/Light**. Jangan merusak instance atau membuat komponen lokal duplikat hanya untuk mengganti label.

### 8.1 Button

- **Type:** student, lecturer, secondary, outline, ghost, danger.
- **State:** Default, Hover, Pressed, Focus, Disabled, Loading.
- **Ukuran:** Small 32 px, Medium 40 px, Large 44 px, icon-only 40/44 px.
- Label mengikuti panjang teks; tombol boleh membungkus pada ruang sempit. Jangan menetapkan lebar 122 px untuk semua tombol.
- Tombol icon-only wajib memiliki label aksesibel dan area sentuh minimal 44 px.
- Tombol pada kartu entri memakai tinggi 44 px.
- Focus: outline 2 px dengan offset 2 px.
- Loading: tampilkan indikator dan teks seperti “Memproses…” serta cegah klik ganda.

Aksi berbahaya seperti **Hapus draf** memakai `danger` dan selalu didahului dialog konfirmasi.

### 8.2 Field dan form

Komponen yang tersedia: Field (Desktop/Mobile, Default/Focus/Error/Disabled), Picker (Select, Combobox, Date, Time), Choice (Checkbox, Radio, Switch), Upload (Empty/Uploading/Ready/Error), Textarea.

- Tampilkan label secara permanen, bukan hanya placeholder.
- Tinggi kontrol minimal 44 px; input mobile 16 px.
- Pesan kesalahan berada dekat bidang, memakai `Caption` + `danger`, dan menjelaskan cara memperbaiki.
- Fokus field memakai border `student` 2 px.
- Upload wajib memiliki status progres, berhasil, gagal, dan tombol coba lagi. Jika gagal, pertahankan draf dan berkas yang sudah dipilih.
- Jangan menandai bidang valid hanya dari warna; sediakan teks atau ikon.

### 8.3 Navigasi

- Sidebar desktop 252 px; collapsed 72 px; topbar 66 px.
- Menu aktif memakai aksen peran, penanda vertikal 2–3 px, dan latar `studentTint`/`lecturerTint`. Jangan hanya mengandalkan perubahan warna latar.
- Profil tetap terlihat saat daftar menu digulir.
- Pada ponsel gunakan drawer; fokus terkurung di dalam drawer saat terbuka, Esc menutup, dan fokus kembali ke tombol pembuka.
- Tooltip diperlukan saat sidebar collapsed.
- Gunakan `04 Navigasi` untuk bentuk komponen dan `11 Program, peran dan hak akses` untuk variasi menu. Jangan menyalin seluruh daftar menu ke setiap peran.

### 8.4 Tabel dan daftar

- Tabel desktop: tinggi baris 56 px, header 44 px, dipisahkan garis `line` 1 px.
- Lebar kolom tanggal, status, dan tindakan dibatasi; kolom topik mengisi sisa ruang. Contoh di Figma selebar 1140 px.
- Pencarian dan filter adalah kontrol terpisah: tinggi 44 px, latar `raised`, border `control`, jarak 16 px.
- Filter yang aktif menampilkan nilai dan jumlahnya, misalnya **Revisi Diminta · 1 filter**.
- Pilihan jamak memakai checkbox di tiap baris dan checkbox pilih semua (termasuk kondisi sebagian) di header. Baris terpilih memakai latar tint peran (`studentTint`/`lecturerTint`).
- Pada layar sempit, gunakan kartu berlabel untuk riwayat entri. Untuk tabel dengan kolom prioritas, ikuti aturan halaman di bagian 9.
- Aksi per baris memakai tombol sekunder/ikon yang jelas; aksi utama halaman berada di atas atau di panel detail.
- Status memakai badge; angka dan tanggal memakai `Data`.
- Pilihan jamak memiliki aksi massal yang terpisah dan tidak mengubah arti seleksi saat filter berubah.

### 8.5 Dialog, alert, dan state

- Dialog: fokus awal pada aksi aman (Batal untuk hapus), Esc menutup, klik overlay tidak menutup tindakan destruktif yang sedang diproses.
- Alert: empat tone (`success`, `danger`, `info`, `warning`) dengan ikon yang sesuai.
- Toast: singkat, tidak menutupi kontrol penting, dan tersedia alternatif teks bagi pembaca layar.
- Saat kosong, jelaskan kondisi dan tampilkan langkah berikutnya hanya jika tersedia dan diizinkan. Jangan menambahkan tombol baru sekadar untuk mengisi ruang.
- Loading memakai label yang menjelaskan apa yang dimuat.
- Error mempertahankan data dan menyediakan **Coba lagi** bila masuk akal.
- Offline menjelaskan koneksi dan tidak menghapus perubahan yang belum tersimpan.

### 8.6 Komponen akademik

- `Progress` memiliki varian program TA dan KP. Jangan menganggap jumlah tahap sama untuk semua program.
- Timeline bimbingan menampilkan tanggal, topik, dan status; tindakan membuka detail.
- Seminar menampilkan jadwal dan bahan; finalisasi menampilkan kelengkapan berkas.
- Persetujuan berkas finalisasi bukan otomatis penetapan selesai; jelaskan konsekuensi keputusan sebelum konfirmasi.

### 8.7 Ruang review PDF

- Bilah penampil memuat kembali, nama berkas, jumlah catatan; toolbar memuat navigasi halaman, zoom, sorotan, komentar, dan unduh.
- Sorotan pada PDF diberi nomor yang terhubung ke utas komentar.
- Satu catatan = satu utas. Balasan mahasiswa/dosen terlihat jelas; penulis ditandai nama dan peran. Balasan menjorok di bawah rail 2 px; bila lebih dari dua balasan, yang lama dilipat di balik simpul **N balasan lain**.
- Meta pesan satu baris: tanggal **DD/MM** · **Hal. N** (angka tabular), lalu ikon pin **Lihat di PDF** untuk menuju sorotan di PDF.
- Aksi kartu berupa baris ikon 28 px (**Selesai**, **Balas**, aksi lain) di **kaki utas**, bukan di kepala komentar — supaya jelas milik utas, bukan milik penulis yang sedang dibaca. Tooltip saat hover dan fokus keyboard; area klik minimal 36 px (44 px di layar sentuh). Tombol ikon **Selesai** menutup utas, bukan menyetujui entri. Pisahkan dari keputusan entri: **Setujui**, **Minta Revisi**, **Arsipkan**. Tampilkan hanya keputusan yang diizinkan.
- Panel **Permintaan** di ruang mahasiswa memakai pola kartu yang sama: kepala avatar · **Dosen** · status · nomor komentar, meta satu baris, teks, lalu rail utas untuk **Balasan dosen** dan jawaban **Anda**. Aksi di kaki utas: **Tandai di PDF** tetap ikon + teks (bukan ikon saja), **Tanggapan** membuka composer; tautan konteks lama tetap berupa teks.
- Di ponsel tampilkan satu halaman PDF dan panel catatan bawah; jangan menampilkan dua panel berdampingan.
- Saat panel dibuka, pertahankan posisi baca, zoom, dan draf. Navigasi keyboard harus dapat menjangkau semua kontrol.

### 8.8 Komponen berdasarkan alur

| Board AM2 | Tema | Aturan implementasi |
| --- | --- | --- |
| 11 · Program, peran dan hak akses | [Dark](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=101-35021) · [Light](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=101-35953) | Tentukan menu dari `layouts/app.blade.php`, program aktif dan hak akses. Bedakan TA, KP, dosen, admin dan system admin. Periksa kondisi profil, revisi, tahap finalisasi dan izin `@can`. Jangan menampilkan menu khusus system admin untuk semua admin. |
| 12 · Riwayat bimbingan dan pilihan entri | [Dark](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=101-36693) · [Light](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=101-36950) | Bedakan riwayat mahasiswa dan dosen. Pada logbook mahasiswa, hanya entri yang boleh dihapus yang bisa dipilih (Draf atau Revisi Sedang Dikerjakan). Pilih semua mengabaikan entri yang tidak memenuhi syarat. **Hapus terpilih** menampilkan jumlah dan meminta konfirmasi. **Rekap PDF** bukan aksi seleksi. |
| 13 · Logbook dan perbaikan | [Dark](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=101-37213) · [Light](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=101-37544) | Jangan gabungkan dua alur. Entri baru: **Info Bimbingan → Upload File → Jawaban → Review & Kirim**. Perbaikan: **Pilih Sesi → Upload File → Tanggapi Permintaan → Kirim**. Pertahankan validasi per langkah, penerima, draf dan syarat tanggapan. Ikuti konfigurasi institusi untuk jenis dan ukuran berkas. |
| 14 · Kerja Praktik, seminar dan finalisasi | [Dark](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=101-37325) · [Light](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=101-37656) | Tampilkan Logbook Harian dan Profil Perusahaan hanya untuk KP. Ambil nama fase dari `ProgramNamingService`, jenis bahan dari program dan kelengkapan finalisasi dari persyaratan yang berlaku. Jangan menyamakan tahapan TA dan KP. |
| 15 · Penilaian, perbandingan dan keputusan | [Dark](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=101-37446) · [Light](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=101-37777) | Pisahkan penilaian per poin (**Terima**, **Perlu perbaikan**, **Tinjau nanti**) dari keputusan entri. Saat persetujuan diblokir, tampilkan alasan dan tindakan yang tersedia. Perbandingan versi memerlukan dokumen sebelumnya. Jangan menerapkan keputusan entri ke alur review finalisasi. |

### 8.9 Autentikasi

Gunakan tata letak yang sama untuk masuk, daftar, lupa dan reset kata sandi: logo, formulir di tengah, versi rilis di footer. Tanpa hero atau tagline. Pada layar pendek, izinkan halaman bergulir agar keyboard, pesan validasi dan footer tidak menutupi tombol. Pertahankan semua field, tautan dan pilihan peran sesuai `resources/views/auth/`.

## 9. Responsif

| Lebar | Perilaku |
| --- | --- |
| ≥ 1200 px | Layout desktop penuh: sidebar, konten, panel samping |
| 768–1199 px | Sidebar dapat diciutkan; konten menyesuaikan; tabel boleh tetap dengan kolom prioritas |
| 390–767 px | Navigasi drawer; daftar menjadi kartu; tombol penuh; input 16 px; target sentuh 44 px |
| 320–389 px | Layout satu kolom; label panjang dan tombol membungkus; jangan memotong informasi penting |

Breakpoint bukan nilai mutlak di CSS saat ini; implementasi bebas memakai mekanisme Tailwind yang ada selama perilakunya sesuai tabel dan diuji.

### 9.1 Dashboard per peran

Tabel breakpoint di atas adalah panduan umum. Untuk dashboard, ikuti kondisi di `resources/views/dashboard/` dan `layouts/app.blade.php`. Di bawah 768 px, sidebar menjadi drawer. **Jangan menghapus konten dari semua ukuran hanya karena disembunyikan pada ponsel.**

| Peran dan template | Desktop | Layar sempit |
| --- | --- | --- |
| Mahasiswa · `mahasiswa.blade.php` | Untuk program aktif biasa, kiri: langkah berikutnya, Perlu Tindakan, Aktivitas Terbaru, Detail Program. Kanan: Agenda Terdekat, Perjalanan program, Menunggu dosen, Tim Pembimbing. Statistik di bawah kedua kolom. | Di bawah 1024 px, sembunyikan hanya ubin ringkasan **Agenda terdekat**, bukan kartu agenda. Urutan setelah ringkasan: langkah berikutnya, tindakan, agenda, perjalanan, menunggu dosen, tim, aktivitas, detail, statistik. Agenda, tim dan aktivitas awalnya dilipat. |
| Dosen · `dosen.blade.php` | Kotak masuk dan Agenda 30 hari berdampingan mulai 1280 px. Mahasiswa aktif di bawahnya. Filter kotak masuk dan mahasiswa bekerja terpisah. | Di bawah 1280 px, susun kedua panel vertikal. Di bawah 768 px, gunakan daftar mahasiswa dengan program, fase, sesi, peran, ritme dan status menunggu. |
| Admin · `admin.blade.php` | Empat ringkasan, Import Mahasiswa (Excel) dan Data TA Terbaru. **Kelola** mengikuti izin `admin.tas`. | Di bawah 768 px gunakan dua kolom ringkasan dan sembunyikan kolom Judul. Di bawah 640 px sembunyikan juga Pembimbing dan Entri; pertahankan Mahasiswa. |

- **Kondisi akun:** periksa onboarding, program belum tersedia, lebih dari satu program, penyelesaian dan data kosong. Jangan menampilkan semua panel sekaligus. Gunakan kondisi `partials/mahasiswa-*` dan pertahankan preferensi buka/tutup statistik.
- **Ukuran:** padding umum desktop 36 px (bagian 6). Untuk meniru frame dashboard 1440 px, gunakan 32 px di sisi konten setelah sidebar 252 px, sehingga lebar konten 1124 px. Pada frame 390 px, margin sisi 16 px. Jangan mengunci lebar konten pada ukuran contoh.
- **Identitas:** logo dan nama mengikuti konfigurasi aplikasi. Jangan menambahkan kepanjangan nama produk, slogan, judul tambahan atau label peran yang tidak ada di source.

### 9.2 Kanvas konten

- Semua halaman di dalam `layouts.app` memakai satu kanvas kerja: `max-w-[1600px]`, dipusatkan oleh pembungkus di `resources/views/layouts/app.blade.php` (di dalam `<main>`), bukan oleh masing-masing view.
- Halaman baca satu kolom dan formulir ringkas (notifikasi, pengaturan admin, formulir ringkas) memakai kanvas baca `mx-auto max-w-3xl` (768 px) di dalam kanvas kerja; selalu di tengah, bukan menempel ke kiri. Daftar seperti pengumuman dan logbook harian KP memakai kanvas kerja penuh.
- View tidak boleh menambahkan `max-w-*` lebar sendiri di elemen root. Pengecualian: layout fokus layar penuh (review/PDF) yang memang memakai seluruh viewport.

## 10. Aksesibilitas dan gerakan

### Kontras dan fokus

- Teks normal minimal 4.5:1; teks besar minimal 3:1; batas kontrol minimal 3:1.
- Focus visible: outline 2 px, offset 2 px, warna `text` atau aksen yang kontras.
- Jangan menghilangkan outline pada `:focus-visible`.
- Hover hanya untuk perangkat dengan pointer hover; target sentuh tetap 44 px di perangkat sentuh.

### Keyboard

- Tab/Shift+Tab mengikuti urutan visual.
- Enter/Space mengaktifkan tombol; Enter pada link membuka.
- Modal dan drawer mengurung fokus; Esc menutup dan mengembalikan fokus ke pemicu.
- Formulir yang gagal memindahkan fokus ke bidang pertama yang bermasalah atau ringkasan error yang dapat dijangkau.

### Motion

Gunakan nilai ini sebagai batas atas, bukan kewajiban animasi:

| Interaksi | Durasi |
| --- | --- |
| Hover warna | 120 ms |
| Dialog muncul | 350 ms |
| Dialog menutup | 150 ms |
| Hero beranda, kartu, dan tahap alur (sekali, jeda 100 ms) | 300 ms |
| Penanda tab beranda bergeser | 250 ms |
| Pergantian isi tab | 150 ms |
| Pixel Dither terbentuk (14 langkah, sekali) | 600 ms |

- Hormati `prefers-reduced-motion`; hilangkan pergeseran/pembesaran dan gunakan perubahan instan.
- Jangan menganimasikan seluruh halaman saat berganti tema; perubahan warna harus langsung atau sangat singkat.
- Gunakan transisi untuk membantu orientasi, bukan dekorasi.

### Batas verifikasi

Rasio kontras teks, ukuran, overflow, dan struktur komponen diverifikasi pada desain statis. Perilaku keyboard, pembaca layar, zoom 200%, dan performa animasi **belum diverifikasi** sampai diimplementasikan dan diuji di browser.

## 11. Pemetaan ke source code

Fondasi token v2 sudah diterapkan; alias nama lama dipertahankan selama transisi. File utama:

- `resources/css/global.css` — token semantik `--am-*` (dark + light), alias token lama, dan komponen dasar (badge, tombol, card, avatar, checkbox, fokus).
- `public/css/global.css` — salinan identik yang dimuat langsung oleh layout aplikasi; edit bersama `resources/css/global.css`.
- `tailwind.config.js` — pemetaan warna/typography ke utility; font UI Geist, Geist Mono untuk data.
- `resources/css/app.css`, `resources/css/landing.css` — aturan komponen dan landing (landing memakai token `--lp-*` sendiri).
- `resources/views/layouts/*.blade.php` — memuat Geist + Geist Mono.
- `resources/views/partials/status-badge.blade.php` — badge status dengan ikon Lucide sesuai bagian 4.
- `resources/icons/lucide.php` dan komponen `<x-icon>` — ikon Lucide untuk Blade.
- `resources/js/**` dan `lucide-react` — ikon Lucide pada React.

### Pemetaan awal token lama ke token baru

| Token lama | Contoh dark lama | Token baru | Nilai dark baru |
| --- | --- | --- | --- |
| `--bg-base` | `#14161c` | `canvas` | `#090909` |
| `--bg-surface` | `#1a1d25` | `surface` | `#101010` |
| `--bg-panel` | `#20232c` | `raised` | `#1c1c1c` |
| `--border` | `#2f333f` | `line` | `#292929` |
| `--text-primary` | `#f2f3f5` | `text` | `#fafafa` |
| `--text-secondary` | `#9aa1ad` | `muted` | `#a6a6a6` |
| `--accent-blue` | `#6d8fd9` | `student` | `#8bb4fc` |
| `--accent-orange` | `#d99a5b` | `lecturer` | `#eac083` |
| `--status-pending` | `#d9b35f` | `warning` | `#f3b872` |

Pemetaan ini sudah diterapkan sebagai alias di `global.css`. `--accent-teal` dipetakan ke `progress`, `--accent-purple` ke `info`, `--brand` mengikuti aksen peran (`.ctx-*`), dan `--card-inverse` ke `text`. Beberapa layar masih memakai kelas utilitas lama; saat menyentuh halaman tersebut, ganti ke token semantik.

### Urutan migrasi yang disarankan

1. **Perbarui token dan tipografi** di satu branch khusus; jaga kompatibilitas alias lama selama transisi.
2. **Migrasikan komponen bersama**: tombol, field, badge status, alert, dialog, navigasi.
3. **Migrasikan halaman per alur**: autentikasi, dashboard mahasiswa, dosen dan admin, logbook/revisi, workspace, finalisasi.
4. **Landing page dan halaman publik** memakai Pixel Dither; jangan mengubah halaman aplikasi internal menjadi dekoratif.
5. Untuk setiap tahap, periksa dark dan light, lebar 1440/768/390/320, keyboard, dan screenshot Petunjuk yang terdampak.
6. Jalankan `npm run build` dan `php artisan test` sebelum menggabungkan perubahan.

Font global dan token sudah dimigrasikan; setiap perubahan tampilan berikutnya tetap diperiksa pada dark dan light serta lebar 1440/768/390/320 agar kelas Tailwind lama tidak menurunkan keterbacaan.

## 12. Copywriting antarmuka

- Gunakan Bahasa Indonesia; istilah teknis yang lazim boleh dipertahankan.
- Pertahankan label aksi sesuai konteks source, termasuk kapitalisasi: **Buat Sesi**, **Kirim Perbaikan**, **Detail**, **Hapus terpilih**. Jangan mengganti istilah akademik atau menambah keterangan yang tidak diperlukan.
- Untuk teks baru yang sudah disetujui, gunakan sentence case kecuali nama resmi fitur/halaman.
- Status memakai label pada [bagian 4](#4-status-entri), bukan nama internal seperti `submitted` atau `revision_in_progress`.
- Pesan error menjelaskan penyebab yang diketahui dan langkah berikutnya.
- Jangan memakai kata yang menyalahkan pengguna. Contoh: “Masukkan judul logbook.” bukan “Judul tidak valid.”

## 13. Alur perubahan desain

1. Inventarisasi dahulu field, aksi, status, izin dan kondisi tampil di source. Gunakan kembali komponen AM2 sebelum membuat komponen baru. Desain perubahan di Figma pada board terkait; jangan mengubah komponen inti tanpa mencatat dampaknya ke halaman lain.
2. Perbarui dokumen ini bila ada token, komponen, atau aturan baru.
3. Implementasikan di branch terpisah dan cantumkan tautan Figma di PR.
4. Periksa semua state yang terdampak: hover, focus, pressed, disabled, loading, empty, error, offline.
5. Validasi tema gelap/terang, breakpoint, keyboard, dan kontras sebelum merge.
6. Mockup atau aturan yang belum disetujui HQ tidak menjadi acuan implementasi.

## 14. Checklist sebelum PR UI

- [ ] Catat template sumber dan frame AM2 yang dibandingkan. Periksa peran, program dan izin yang terdampak, termasuk akun tanpa izin.
- [ ] Tidak ada aksi, field, validasi atau informasi yang hilang; tidak ada fitur atau label rekaan dari demo.
- [ ] Periksa kedua sisi breakpoint yang mengubah isi atau urutan panel, termasuk kondisi dilipat dan dibuka.

- [ ] Warna yang dipakai adalah token semantik, bukan hex acak.
- [ ] Tidak ada teks di bawah 12 px; input ponsel 16 px.
- [ ] Ikon memakai Lucide dan ukuran/ketebalan konsisten.
- [ ] Tombol memiliki label aksi yang jelas dan focus ring 2 px + offset 2 px.
- [ ] Status memakai teks + ikon, tidak hanya warna.
- [ ] Layout diuji pada 1440, 768, 390, dan 320 px.
- [ ] Dark dan light sama-sama diperiksa.
- [ ] State loading, empty, error, dan offline tersedia untuk alur data.
- [ ] Dialog/drawer mengurung fokus dan dapat ditutup dengan Esc.
- [ ] Tidak menambahkan Pixel Dither ke halaman aplikasi internal.
- [ ] Screenshot Petunjuk diperbarui bila tampilan yang terdokumentasi berubah.
- [ ] `npm run build` dan `php artisan test` lulus.

---

*Dokumen ini mendeskripsikan desain target. Jika ada perbedaan antara Figma dan dokumen, Figma Design System v2 adalah sumber visual; catat perbedaan agar dokumen diperbarui.*