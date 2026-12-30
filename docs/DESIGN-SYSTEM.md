# Logbook Design System — Academic Minimal

**Versi dokumen:** 1.0 · **Berlaku sejak:** 30 Desember 2026

Panduan ini adalah acuan desain antarmuka Logbook untuk halaman aplikasi. Sumber visual utamanya adalah **Design System v2 — Academic Minimal** di Figma, hasil review dan penyempurnaan dari konsep D yang dipilih.

| Sumber | Lokasi |
| --- | --- |
| Design System v2 | [Figma — `90:10849`](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=90-10849) |
| Dashboard acuan — Mahasiswa | [Figma — `89:9138`](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=89-9138) |
| Dashboard acuan — Dosen | [Figma — `89:9308`](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=89-9308) |
| Landing page — Pixel Dither | [Figma — `88:3189`](https://www.figma.com/design/mdTKYLogI1UJ6OEtzAibm3/Logbook-redesign?node-id=88-3189) |

## 1. Status implementasi

Dokumen ini menetapkan **standar desain target**. Source code belum seluruhnya memakai token dan komponen baru ini.

Per 30 Desember 2026, token warna, tipografi, dan sebagian komponen aplikasi masih memakai palet/komponen lama (brand guideline v1.0); ikon Lucide sudah diseragamkan pada branch kerja saat ini. Jangan menyalin nilai dari dokumen ini secara massal ke `resources/css/global.css` tanpa migrasi bertahap dan pemeriksaan visual. Lihat [bagian 11](#11-pemetaan-ke-source-code) untuk urutan migrasi.

| Area | Status |
| --- | --- |
| Design System v2 di Figma | Selesai, tersedia untuk dark dan light |
| Landing page Pixel Dither | Sudah diimplementasikan di source code lokal (belum di-commit/push) |
| Dashboard Academic Minimal | Mockup disetujui, belum diimplementasikan ke source code |
| Token di `resources/css/global.css` | Masih token lama |
| Ikon Lucide | Sudah diseragamkan di Blade dan React pada branch kerja saat ini |

## 2. Prinsip desain

1. **Tenang, tetapi jelas.** Latar netral, border tipis, dan ruang yang cukup. Fokus utama diberikan melalui tipografi dan satu aksi utama.
2. **Peran dikenali dari aksen, bukan dari dekorasi.** Mahasiswa memakai biru, dosen memakai emas. Warna status tidak berubah mengikuti peran.
3. **Tidak bergantung pada warna.** Status selalu memiliki label teks; ikon dan bentuk menjadi petunjuk tambahan.
4. **Publik ekspresif, aplikasi fungsional.** Pixel Dither hanya untuk halaman publik. Area kerja, formulir, tabel, dan PDF reviewer tidak memakai dekorasi tersebut.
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

Label mengikuti `LogbookEntry::STATUS_LABELS` dan tetap sama di semua peran. Warna status tidak mengikuti aksen mahasiswa/dosen.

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
- Struktur sidebar mahasiswa/dosen dapat dilihat pada board `04 Navigasi` di Figma.

### 8.4 Tabel dan daftar

- Tabel desktop boleh padat, tetapi setiap baris memiliki tinggi yang cukup untuk target sentuh.
- Pada 390 px, ubah tabel menjadi kartu berlabel; jangan memaksa tabel horizontal yang sempit.
- Aksi per baris memakai tombol sekunder/ikon yang jelas; aksi utama halaman berada di atas atau di panel detail.
- Status memakai badge; angka dan tanggal memakai `Data`.
- Pilihan jamak memiliki aksi massal yang terpisah dan tidak mengubah arti seleksi saat filter berubah.

### 8.5 Dialog, alert, dan state

- Dialog: fokus awal pada aksi aman (Batal untuk hapus), Esc menutup, klik overlay tidak menutup tindakan destruktif yang sedang diproses.
- Alert: empat tone (`success`, `danger`, `info`, `warning`) dengan ikon yang sesuai.
- Toast: singkat, tidak menutupi kontrol penting, dan tersedia alternatif teks bagi pembaca layar.
- Empty state selalu menawarkan langkah berikutnya.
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
- Satu catatan = satu utas. Balasan mahasiswa/dosen terlihat jelas; penulis ditandai nama dan peran.
- **Selesai** pada utas menutup diskusi, bukan menyetujui entri. Keputusan entri (`Setujui`, `Minta revisi`) berada di panel terpisah.
- Di ponsel tampilkan satu halaman PDF dan panel catatan bawah; jangan menampilkan dua panel berdampingan.
- Saat panel dibuka, pertahankan posisi baca, zoom, dan draf. Navigasi keyboard harus dapat menjangkau semua kontrol.

## 9. Responsif

| Lebar | Perilaku |
| --- | --- |
| ≥ 1200 px | Layout desktop penuh: sidebar, konten, panel samping |
| 768–1199 px | Sidebar dapat diciutkan; konten menyesuaikan; tabel boleh tetap dengan kolom prioritas |
| 390–767 px | Navigasi drawer; daftar menjadi kartu; tombol penuh; input 16 px; target sentuh 44 px |
| 320–389 px | Layout satu kolom; label panjang dan tombol membungkus; jangan memotong informasi penting |

Breakpoint bukan nilai mutlak di CSS saat ini; implementasi bebas memakai mekanisme Tailwind yang ada selama perilakunya sesuai tabel dan diuji.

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

- Hormati `prefers-reduced-motion`; hilangkan pergeseran/pembesaran dan gunakan perubahan instan.
- Jangan menganimasikan seluruh halaman saat berganti tema; perubahan warna harus langsung atau sangat singkat.
- Gunakan transisi untuk membantu orientasi, bukan dekorasi.

### Batas verifikasi

Rasio kontras teks, ukuran, overflow, dan struktur komponen diverifikasi pada desain statis. Perilaku keyboard, pembaca layar, zoom 200%, dan performa animasi **belum diverifikasi** sampai diimplementasikan dan diuji di browser.

## 11. Pemetaan ke source code

Source code saat ini masih menggunakan **brand guideline v1.0**. File utama:

- `resources/css/global.css` — token CSS lama; dipakai sebagai dasar utility Tailwind.
- `public/css/global.css` — salinan publik; jangan menyunting salah satu tanpa memeriksa build.
- `tailwind.config.js` — pemetaan warna/typography ke utility.
- `resources/css/app.css`, `resources/css/landing.css` — aturan komponen dan landing.
- `resources/views/layouts/*.blade.php` — font dan icon font yang dimuat.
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

Pemetaan ini panduan awal, bukan penggantian otomatis. Beberapa nama lama tidak memiliki padanan langsung (`--brand`, `--sand`, `--card-inverse`); tentukan peran semantiknya sebelum migrasi.

### Urutan migrasi yang disarankan

1. **Perbarui token dan tipografi** di satu branch khusus; jaga kompatibilitas alias lama selama transisi.
2. **Migrasikan komponen bersama**: tombol, field, badge status, alert, dialog, navigasi.
3. **Migrasikan halaman per alur**: autentikasi, dashboard mahasiswa, dashboard dosen, logbook/revisi, workspace, finalisasi.
4. **Landing page dan halaman publik** memakai Pixel Dither; jangan mengubah halaman aplikasi internal menjadi dekoratif.
5. Untuk setiap tahap, periksa dark dan light, lebar 1440/768/390/320, keyboard, dan screenshot Petunjuk yang terdampak.
6. Jalankan `npm run build` dan `php artisan test` sebelum menggabungkan perubahan.

Jangan mengganti font global atau seluruh token sekaligus tanpa memeriksa halaman lama. Beberapa layar memakai ukuran piksel dan kelas Tailwind yang sudah teruji.

## 12. Copywriting antarmuka

- Gunakan Bahasa Indonesia; istilah teknis yang lazim boleh dipertahankan.
- Label tombol berupa verba aksi yang spesifik: **Buat sesi**, **Kirim perbaikan**, **Lihat detail**, **Hapus draf**.
- Gunakan sentence case untuk tombol dan label; nama fitur/halaman boleh memakai kapital sesuai nama resmi.
- Status memakai label pada [bagian 4](#4-status-entri), bukan nama internal seperti `submitted` atau `revision_in_progress`.
- Pesan error menjelaskan penyebab yang diketahui dan langkah berikutnya.
- Jangan memakai kata yang menyalahkan pengguna. Contoh: “Masukkan judul logbook.” bukan “Judul tidak valid.”

## 13. Alur perubahan desain

1. Desain perubahan di Figma pada board terkait; jangan mengubah komponen inti tanpa mencatat dampaknya ke halaman lain.
2. Perbarui dokumen ini bila ada token, komponen, atau aturan baru.
3. Implementasikan di branch terpisah dan cantumkan tautan Figma di PR.
4. Periksa semua state yang terdampak: hover, focus, pressed, disabled, loading, empty, error, offline.
5. Validasi tema gelap/terang, breakpoint, keyboard, dan kontras sebelum merge.
6. Mockup atau aturan yang belum disetujui HQ tidak menjadi acuan implementasi.

## 14. Checklist sebelum PR UI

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