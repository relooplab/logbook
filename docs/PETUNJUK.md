# Petunjuk Penggunaan Logbook

Panduan langkah demi langkah untuk **mahasiswa** dan **dosen** yang baru mendaftar. Mulailah dari bagian bertanda ★ (langkah pertama), lalu baca bagian lain sesuai kebutuhan.

> Semua gambar diambil dari aplikasi versi saat ini memakai **data contoh**. Nama, judul, dan berkas di gambar hanyalah ilustrasi.

**Daftar isi**

- [A. Umum (dosen & mahasiswa)](#a-umum-dosen--mahasiswa)
- [B. Mahasiswa](#b-mahasiswa)
- [C. Dosen](#c-dosen)

---

## A. Umum (dosen & mahasiswa)

### A1. ★ Daftar, verifikasi email, dan masuk

**Mendaftar**

1. Buka halaman **Daftar**.
2. Pilih peran: kartu **Mahasiswa** ("Catat logbook bimbingan TA/KP") atau **Dosen** ("Bimbing & nilai mahasiswa").
3. Isi **Nama**, **Email**, **Kata sandi**, dan **Konfirmasi kata sandi**, lalu klik **Daftar akun**.

![Form daftar dengan peran Mahasiswa terpilih](../public/images/petunjuk/u01b-daftar-mahasiswa.webp)

![Form daftar dengan peran Dosen terpilih](../public/images/petunjuk/u01c-daftar-dosen.webp)

**Verifikasi email**

4. Setelah mendaftar, Anda diarahkan ke halaman **Verifikasi Email**. Buka kotak masuk email Anda dan klik tautan verifikasi.
   - Tidak ada di kotak masuk? Periksa folder **Spam/Promosi**.
   - Belum menerima email? Klik **Kirim Ulang Email Verifikasi**.
   - Salah ketik alamat? Klik **Alamat email salah? Ganti email**.

![Halaman verifikasi email](../public/images/petunjuk/u02-verifikasi-email.webp)

> ⚠️ Akun yang **tidak diverifikasi dalam 7 hari** dihapus otomatis oleh sistem. Silakan daftar ulang bila itu terjadi.

**Masuk**

5. Di halaman **Masuk**, isi email dan kata sandi lalu klik **Masuk**.

![Halaman masuk](../public/images/petunjuk/u01-login.webp)

<!-- peran: mahasiswa -->
Setelah masuk pertama kali, lanjutkan ke langkah pertama mahasiswa: [B1. Lengkapi profil dan afiliasi](#b1--lengkapi-profil-dan-afiliasi).
<!-- /peran -->

<!-- peran: dosen -->
Setelah masuk pertama kali, lanjutkan ke langkah pertama dosen: [C1. Lengkapi afiliasi institusi](#c1--lengkapi-afiliasi-institusi-wajib).
<!-- /peran -->

---

### A2. Lupa kata sandi dan keluar

1. Di halaman **Masuk**, klik **Lupa kata sandi?**.
2. Masukkan email akun Anda, lalu klik **Kirim tautan reset**.
3. Buka email dan ikuti tautan untuk membuat kata sandi baru.

![Halaman lupa kata sandi](../public/images/petunjuk/u03-lupa-password.webp)

- Pesan yang muncul selalu sama, terdaftar atau tidak emailnya (demi keamanan). Jika email tidak kunjung datang, pastikan alamatnya benar dan periksa folder spam.
- **Ganti kata sandi** saat sudah masuk: menu avatar (kanan atas) → **Profil** → bagian **Keamanan Akun**.
- **Keluar**: klik avatar di kanan atas → **Keluar**.

---

### A3. Mengenal dashboard dan sidebar

Tampilan terbagi menjadi tiga area:

| Area | Isi |
|---|---|
| **Header (atas)** | Kolom **Cari (Ctrl+K)**, lonceng **Notifikasi**, tombol mode gelap/terang, dan **avatar** (Profil, Kirim Masukan, Keluar). |
| **Sidebar (kiri)** | Menu sesuai peran. Tombol **‹** di atas sidebar untuk menciutkan/membuka sidebar. |
| **Konten (tengah)** | Halaman yang sedang dibuka. |

<!-- peran: mahasiswa -->
**Menu sidebar mahasiswa**

- **RINGKASAN**: Dashboard, Chat, Pengumuman, Petunjuk, Jadwalkan Bimbingan, Seminar/sidang
- **PROFIL**: Profil Akademik
- **TUGAS AKHIR / KERJA PRAKTIK** (muncul setelah program dibuat; label di samping judul menunjukkan status program: **menunggu**, **aktif**, **ditolak**, **nonaktif**, atau **tamat**): Logbook, Tambah Logbook, Kirim Perbaikan, **Finalisasi TA** (KP: **Finalisasi KP**), Pesan Dosen, Workspace. Menu **Finalisasi TA/KP** baru muncul setelah Anda masuk **tahap penyelesaian** (lihat [B11](#b11-finalisasi-takp)) dan menampilkan badge angka bila ada berkas yang perlu diperbaiki. Untuk KP ditambah **Logbook Harian** dan **Profil Perusahaan**.

**Dashboard mahasiswa**

Header dashboard menyapa Anda dengan **Halo,** diikuti nama Anda dan ringkasan singkat program; tombol aksi tidak ditaruh di header. Kartu-kartu utama disusun dari atas ke bawah:

1. **Langkah Berikutnya** — kartu paling atas dengan satu langkah dan satu tombol utama sesuai kondisi Anda (misalnya **Buat Sesi**, **Kirim Perbaikan**, atau **Kirim Bahan**). Setelah Anda mengirim bahan **Sidang** (TA) atau **Seminar KP** (KP), kartu ini berganti menjadi jalur lima titik **Sidang → Perbaikan pasca-sidang → Berkas akhir → Persetujuan dosen → Selesai** dengan label **MENUJU SELESAI · n DARI 4 LANGKAH** dan satu kotak fokus berisi tombol utama. Judul kartunya **Sidang, lalu penyelesaian TA** (sebelum sidang), **Satu tahap lagi: penyelesaian TA** (sesudah sidang), atau **Selamat! TA Anda selesai** (saat selesai). Rincian di [B11](#b11-finalisasi-takp).
2. **Perlu Tindakan (n)** — hal-hal yang benar-benar tertunda, misalnya draf belum dikirim, action item belum selesai, pengumuman belum dibaca, data wajib yang belum diisi, atau berkas finalisasi yang belum terkirim. Baris **Menunggu dosen: ...** (ikon jam) tampil di kartu ini tetapi tidak dihitung; setelah program **Selesai**, kartu menampilkan **Semua tahap selesai**.
3. **Perjalanan TA/KP** — posisi fase, sesi disetujui, dan ritme bimbingan. Pada tahap penyelesaian, tampil **Fase n dari 8: Sidang · tahap penyelesaian** dan **Penyelesaian: n dari 4 langkah** (tanpa hitungan sesi/ritme).
4. **Agenda Terdekat** dan **Hasil Sidang** (KP: **Hasil Seminar KP**) bila ada, lalu **Aktivitas Terbaru** dan **Tim Pembimbing**.
5. **Statistik & Pencapaian** — panel lipat; klik untuk membuka dan status buka diingat per perangkat.

![Dashboard mahasiswa pada tahap penyelesaian dengan penanda 1 Kartu utama menuju Selesai, 2 Perlu Tindakan, 3 Perjalanan TA, 4 Statistik & Pencapaian, 5 Menu Finalisasi TA](../public/images/petunjuk/m00-dashboard-mahasiswa.webp)

> 💡 Mulai dari kartu **Langkah Berikutnya** setiap kali masuk. Rincian kartu **Perjalanan TA/KP** ada di [B9](#b9-memantau-progres); alur penyelesaian dan finalisasi berkas di [B11](#b11-finalisasi-takp).
<!-- /peran -->

<!-- peran: dosen -->
**Menu sidebar dosen**

- **RINGKASAN**: Dashboard, Chat, Pengumuman, Petunjuk
- **BIMBINGAN**: Mahasiswa Saya, Riwayat Bimbingan, Antrean Review, Agenda Seminar/Sidang, Quick Review, Persetujuan
- **WORKSPACE & DATA**: Workspace, Workspace Mahasiswa, Workspace Institusi
- **PROFIL & KOMUNITAS**: Afiliasi Institusi, Grup Dosen, Riwayat Sidang, Finalisasi (badge angka = jumlah mahasiswa yang berkas finalisasinya menunggu persetujuan Anda)

![Dashboard dosen: 1 Kotak masuk, 2 Agenda 30 hari, 3 Mahasiswa aktif](../public/images/petunjuk/d00-dashboard.webp)

Dashboard dosen dibuka dengan sapaan **Halo, …** dan ringkasan jumlah mahasiswa aktif serta agenda 30 hari. Di bawahnya ada tiga kartu (nomor sesuai penanda pada gambar):

1. **Kotak masuk**: semua hal yang menunggu keputusan Anda, urut: permintaan bimbingan (dengan tenggat), usulan penguji, nilai sidang, **hasil sidang belum dicatat** (`Catat hasil sidang: {nama}`, tombol **Catat**), logbook/revisi, bahan seminar/sidang, lalu **finalisasi** (`Finalisasi: {nama mahasiswa}`, tombol **Periksa**). Baris **Catat hasil sidang** menampilkan tanggal sidang dan berapa hari sudah lewat; baris **Finalisasi** menampilkan jumlah berkas yang menunggu persetujuan Anda dan tanggal kirim. Filter **Semua**, **Persetujuan**, **Usulan penguji**, **Nilai sidang**, **Hasil sidang**, **Review**, **Bahan seminar**, dan **Finalisasi** muncul sesuai jumlah item. Tombol per baris: **Putuskan**, **Isi nilai**, **Catat**, **Review**, **Baca bahan**, atau **Periksa**. Tombol **Mulai Quick Review** muncul bila ada logbook atau revisi yang menunggu.
2. **Agenda 30 hari**: maksimal 4 seminar/sidang terdekat mahasiswa yang Anda bimbing atau uji, dengan label **Hari ini**, **Besok**, atau **n hari lagi**. Di bawahnya ada tautan **Catat hasil sidang**.
3. **Mahasiswa aktif**: tabel program aktif tempat Anda menjadi pembimbing atau penguji, dengan filter **Semua**, **Menunggu Anda**, **Perlu perhatian**, **Belum ada bimbingan**. Kolomnya mencakup mahasiswa, program · fase, sesi, **Bimbingan terakhir** (dengan label ritme), **Menunggu Anda** (termasuk **Finalisasi** dan **Hasil sidang**), dan **Peran Anda**. Di ponsel tampil sebagai kartu. Rinciannya di [C8](#c8-memantau-mahasiswa-mahasiswa-saya-dan-mahasiswa-aktif).

Dosen baru yang belum punya mahasiswa dan kotak masuknya kosong melihat checklist **Siap menerima mahasiswa bimbingan**. Isinya tiga langkah yang bertaut ke Petunjuk masing-masing: **Lengkapi afiliasi institusi**, **Lengkapi profil & tautan jadwal bimbingan**, dan **Terima mahasiswa pertama** (tombol **Buka Persetujuan**).

![Checklist dosen baru](../public/images/petunjuk/d00b-dashboard-dosen-baru.webp)

> 💡 Kartu **Kotak masuk** selalu menunjukkan hal yang paling mendesak. Banner kuning persetujuan hanya muncul di halaman lain, tidak di dashboard, karena permintaan bimbingan sudah tampil di **Kotak masuk** beserta batas waktunya.
<!-- /peran -->

---

### A4. Notifikasi

- Angka merah pada **lonceng** menunjukkan jumlah notifikasi yang belum dibaca. Klik lonceng untuk melihat daftar singkat, atau **Lihat semua** untuk halaman lengkap.
- Di halaman **Notifikasi**, klik **Tandai semua sudah dibaca** untuk membersihkan penanda.
- Contoh notifikasi: entri disetujui/diminta revisi, komentar baru pada PDF, pengumuman, bahan seminar terkirim, berkas finalisasi disetujui/ditolak beserta alasannya, status Selesai (otomatis, ditetapkan, atau dibatalkan dosen), dan achievement baru.
- Pada tahap penyelesaian: semua dosen terkait program (pembimbing dan penguji, unik) menerima notifikasi aplikasi dan email saat mahasiswa mengirim berkas finalisasi (bukan saat menyimpan draf). Sistem memeriksa setiap jam dan mengirim pengingat otomatis H+3 sekali untuk tiap berkas yang masih menunggu setelah minimal 72 jam sejak dikirim, dengan jeda bersama 24 jam terhadap pengingat manual; pengingat manual saat berkas berusia ≥72 jam memenuhi pengingat otomatis untuk berkas itu. Mahasiswa juga dapat mengirim pengingat manual maksimal sekali tiap 24 jam per program. Mahasiswa menerima notifikasi saat berkas disetujui/ditolak, saat semua berkas disetujui (TA/KP otomatis **Selesai**), saat permintaan revisi setelah berkas disetujui, dan saat pembimbing atau penguji menetapkan atau membatalkan status **Selesai** (termasuk alasan/catatannya).

![Dropdown notifikasi](../public/images/petunjuk/u04-notifikasi.webp)

![Halaman semua notifikasi](../public/images/petunjuk/u04b-notifikasi-halaman.webp)

**Notifikasi email berkala** (bila diaktifkan admin):

- **Digest mingguan** setiap Senin pukul 07.00 WIB berisi ringkasan bimbingan.
- **Pengingat harian** pukul 08.00 WIB: mahasiswa yang lama tidak bimbingan dan antrean review dosen.

---

### A5. Chat dan pengumuman

**Chat**

1. Buka menu **Chat**. Daftar di kiri berisi semua dosen/mahasiswa yang terhubung dengan program Anda.
2. Pilih nama lalu ketik pesan. Tekan **Enter** untuk mengirim.
3. Dari halaman detail entri logbook, tombol **Diskusikan entri ini** langsung membuka chat dengan konteks entri tersebut.

![Chat mahasiswa dengan dosen](../public/images/petunjuk/u05-chat.webp)

**Pengumuman**

- Mahasiswa melihat pengumuman dari dosen di menu **Pengumuman** dan di kartu **Perlu Tindakan** pada dashboard (pengumuman yang belum dibaca ikut dihitung di judul kartu). Klik **Tandai Dibaca** setelah membacanya. Dosen dapat melihat siapa yang belum membaca.
<!-- peran: dosen -->

- Cara membuat pengumuman ada di [C10. Membuat pengumuman](#c10-membuat-pengumuman).

<!-- /peran -->

![Daftar pengumuman di sisi mahasiswa](../public/images/petunjuk/u06-pengumuman-mahasiswa.webp)

---

### A6. Pencarian cepat (Ctrl+K)

Tekan **Ctrl+K** (Windows/Linux) atau **Cmd+K** (Mac), atau klik kolom **Cari** di header. Ketik kata kunci; hasil dikelompokkan, misalnya **Entri** logbook dan **File Workspace**. Klik hasil untuk langsung membukanya.

![Hasil pencarian cepat](../public/images/petunjuk/u07-pencarian.webp)

---

### A7. Format dan batas berkas

| Tempat unggah | Format | Batas |
|---|---|---|
| Lampiran logbook / revisi | **PDF** (agar bisa dianotasi) | 1 berkas per entri, maks. **10 MB** (mengikuti pengaturan institusi) |
| Workspace (mahasiswa, pribadi dosen, institusi) dan unggah lewat Pesan | **Semua jenis berkas** (mis. ZIP, gambar, kode program, APK) | maks. **50 MB per berkas**; beberapa berkas bisa diunggah sekaligus (lewat Pesan maks. 5 berkas) |
| Finalisasi (Cover & lembar pengesahan, File lengkap) | PDF | Cover & lembar pengesahan maks. **15 MB**, File lengkap maks. **75 MB**; 1 berkas per item; Abstrak & Kata kunci berupa teks |

- Berkas finalisasi yang sudah dikirim atau disetujui terkunci dan tidak bisa ditimpa; berkas yang ditolak cukup diunggah ulang.
- Unggah dengan **klik** zona unggah atau **tarik & lepas** berkas ke zona tersebut.
- Kuota penyimpanan mengikuti paket dosen pembimbing. Pemakaian terlihat di bagian bawah halaman Workspace.

![Zona unggah di Workspace: semua jenis file, maks. 50 MB per file](../public/images/petunjuk/m07b-workspace-upload.webp)

#### Keamanan berkas Workspace

- Berkas hanya **disimpan**, tidak pernah dijalankan oleh server, dan hanya bisa dibuka oleh pengguna yang berhak.
- **Pratinjau** di browser hanya untuk PDF, gambar (PNG, JPG, GIF, WebP), dan teks atau kode (TXT, CSV, MD, PY, dan sejenisnya). Berkas lain, termasuk HTML, SVG, dan dokumen Office, selalu **diunduh**.
- Berkas yang dapat menjalankan program, skrip, makro, atau halaman web (mis. EXE, MSI, APK, BAT, PS1, SH, JS, JAR, DOCM, XLSM, HTML, SVG) diberi label **Berisiko**. Saat diunduh muncul konfirmasi; unduh hanya bila Anda mengenal pengunggahnya.
- Berkas belum dipindai antivirus. Pindai berkas unduhan dengan antivirus di perangkat Anda sebelum dibuka.
- Materi seminar/sidang yang diambil dari Workspace tetap harus berjenis yang diizinkan institusi (lihat [B10](#b10-mengirim-bahan-seminarsidang)).

![Berkas program atau skrip di daftar Workspace diberi label Berisiko](../public/images/petunjuk/m07c-workspace-berisiko.webp)

---

### A8. Tanya jawab singkat

**Muncul "419 Page Expired".**
Sesi halaman kedaluwarsa karena terlalu lama dibiarkan. Muat ulang halaman (F5), lalu ulangi aksi. Isian logbook tersimpan otomatis sebagai draf, jadi tidak hilang.

<!-- peran: mahasiswa -->
**Mahasiswa: tidak bisa memilih dosen.**
Lengkapi dulu **NIM**, **WhatsApp**, dan **afiliasi sampai program studi** di Profil (lihat [B1](#b1--lengkapi-profil-dan-afiliasi)). Dosen yang muncul hanya dosen dari perguruan tinggi yang sama.

**Mahasiswa: dosen yang dicari tidak muncul di daftar Pilih Dosen.**
Dosen tersebut belum mendaftar atau belum mengisi afiliasi di perguruan tinggi Anda. Minta dosen melengkapi afiliasi institusinya di aplikasi.

**Mahasiswa: kartu Langkah Berikutnya berubah menjadi jalur Sidang → Perbaikan pasca-sidang → Berkas akhir → Persetujuan dosen → Selesai.**
Itu tanda Anda sudah masuk **tahap penyelesaian**, yaitu setelah mengirim bahan **Sidang** (TA) atau **Seminar KP** (KP). Isi berkas finalisasi dan pantau persetujuannya di [B11](#b11-finalisasi-takp).

**Mahasiswa: status TA/KP sudah Selesai padahal berkas finalisasi belum semua disetujui.**
Pembimbing atau penguji boleh menetapkan status **Selesai** dengan alasan (minimal 5 karakter) bila berkas belum lengkap. Status, nama penetap, tanggal, dan catatan dosen tampil di kartu selesai dashboard serta halaman Finalisasi. Lihat [B11](#b11-finalisasi-takp).
<!-- /peran -->

<!-- peran: dosen -->
**Dosen: semua menu mengarah ke halaman Afiliasi.**
Afiliasi institusi wajib diisi sampai program studi (lihat [C1](#c1--lengkapi-afiliasi-institusi-wajib)).

**Dosen: diarahkan terus ke halaman Persetujuan.**
Ada permintaan mahasiswa yang belum diputuskan lebih dari 4 hari. Setujui atau tolak dulu (lihat [C3](#c3--menerima-mahasiswa-persetujuan)).
<!-- /peran -->

**Entri logbook berstatus "Terkunci".**
Entri itu sudah dijawab lewat revisi. Perbaikan berikutnya dilakukan dengan revisi baru, bukan dengan mengedit entri lama.

---

### A9. Backup ke Google Drive

Fitur opsional untuk menyalin berkas Workspace ke Google Drive milik Anda sendiri. Buka **Profil** → kartu **Backup ke Google Drive** → **Hubungkan Google Drive**, lalu setujui izin di halaman akun Google. Aplikasi meminta izin `drive.file` untuk membuat dan memperbarui berkas backup di folder **Logbook – Backup**, serta `openid email` hanya untuk membaca alamat email akun Google Anda.

**Yang di-backup**

- **Mahasiswa**: berkas Workspace program Anda, disusun per program dan bab.
- **Dosen**: berkas **Workspace Saya** dan berkas Workspace mahasiswa bimbingan/uji. Berkas **Finalisasi** hanya ikut di-backup setelah **disetujui** dan disusun per mahasiswa.

Contoh folder backup dosen:

```text
Logbook – Backup/
├── Workspace Saya/
│   └── Bab 1/bahan-ajar.pdf
├── Tugas Akhir/
│   └── Ahmad (210407001)/
│       ├── Workspace/Bab 1/proposal.pdf
│       └── Finalisasi/Cover & lembar pengesahan.pdf
└── Kerja Praktik/
    └── Ahmad (210407001)/
        ├── Workspace/Bab 1/laporan.pdf
        └── Finalisasi/Cover & lembar pengesahan.pdf
```

Folder baru dibuat jika ada berkas yang bisa dicadangkan. Misalnya, jika hanya ada berkas Finalisasi yang disetujui, folder Workspace tidak dibuat. Untuk KP kelompok, nama folder mengikuti pemilik utama program.

Di Drive mahasiswa, berkas langsung berada di `Tugas Akhir/Workspace/` atau `Kerja Praktik/Workspace/` tanpa folder nama mahasiswa.

**Kapan berjalan**

- Otomatis setelah berkas Workspace atau Finalisasi berubah (sekitar 30 detik kemudian), dan untuk koneksi baru langsung disinkronkan penuh.
- Terjadwal setiap hari pukul **02:30 WIB** untuk semua koneksi aktif.
- Kapan saja lewat tombol **Backup sekarang** di kartu Profil (dibatasi sekali per 5 menit).

**Catatan penting**

- Berkas yang dihapus atau diarsipkan di Logbook **tetap ada di Drive**; aplikasi tidak menghapus berkas di Drive. Berkas yang diarsipkan dipindahkan ke folder **Arsip**.
- Berkas Finalisasi yang belum disetujui tidak dikirim. Berkas yang diganti dan disetujui ulang menimpa berkas Drive yang sama.
- Tombol **Putuskan** menghentikan backup dan menghapus koneksi; berkas yang sudah ada di Drive tetap tersimpan. Konfirmasi ditampilkan sebelum memutus.
- Bila koneksi terputus (misalnya izin dicabut dari akun Google), kartu menampilkan badge **Koneksi terputus** dan tombol **Hubungkan ulang**. Pesan galat terakhir juga ditampilkan bila ada.
- Aplikasi hanya dapat mengakses berkas yang dibuatnya sendiri; berkas lain di Drive tidak dibaca, diubah, atau dihapus. Lihat juga [Kebijakan Privasi](/privasi).

---

## B. Mahasiswa

Urutan yang disarankan untuk mahasiswa baru: **B1 → B2 → B3**. Bagian lain dipakai sesuai tahap bimbingan.

### B1. ★ Lengkapi profil dan afiliasi

Profil dan afiliasi **wajib** diisi sebelum Anda bisa memilih dosen.

1. Klik avatar (kanan atas) → **Profil**, atau di dashboard klik **Isi Profil** pada kartu **Langkah Berikutnya** (**Langkah 1 dari 3 — Lengkapi Profil Anda**). Bila langkah lain lebih mendesak, tautan **Isi Profil** tetap tersedia di kartu **Perlu Tindakan**.
2. Di **Informasi Profil**, isi **NIM** dan **WhatsApp** (wajib), serta Telegram/LinkedIn bila ada. Klik **Simpan Profil**.

![Mengisi NIM dan WhatsApp di profil](../public/images/petunjuk/m01-profil-isi.webp)

3. Di bagian **Afiliasi Akademik**, klik **Kelola Afiliasi**.
4. Pilih berurutan: **Perguruan Tinggi → Fakultas → Departemen → Program Studi**, lalu klik **Simpan Afiliasi**.

![Memilih afiliasi sampai program studi](../public/images/petunjuk/m01b-afiliasi-mahasiswa.webp)

> 💡 Program studi Anda tidak ada di daftar? Hubungi dosen pembimbing atau admin prodi. Struktur afiliasi dibuat oleh dosen/admin saat mereka mendaftar.

---

### B2. ★ Pilih dosen pembimbing

1. Setelah profil lengkap, klik **Pilih Dosen** pada kartu **Langkah Berikutnya** di dashboard (**Langkah 2 dari 3 — Pilih Dosen Pembimbing**), atau buka **Profil → Pilih Dosen**. Bila permintaan sebelumnya ditolak, kartu yang sama menampilkan alasan penolakan dan tombol **Pilih Dosen** untuk mengajukan ulang.
2. Isi formulir:
   - **Jenis Program**: TA atau KP.
   - **Fase/Milestone Saat Ini**: fase yang sedang Anda jalani (misalnya *Penyusunan Proposal*).
   - **Pembimbing 1**, **Pembimbing 2**, **Penguji 1**, **Penguji 2**: minimal satu dosen harus dipilih. Biasanya cukup pembimbing; penguji bisa ditetapkan kemudian.
   - Khusus KP: Anda bisa langsung menambahkan teman satu kelompok.
3. Klik **Kirim Permintaan**.

![Formulir Pilih Dosen](../public/images/petunjuk/m02-pilih-dosen.webp)

4. Dashboard akan menampilkan kartu **Langkah Berikutnya** berjudul **Menunggu Persetujuan Dosen** (**Langkah 2 dari 3**) beserta catatan tanggal batas persetujuan dan tombol **Buat Sesi**, karena Anda sudah bisa menulis logbook pertama. Di bawahnya tampil checklist **Mulai di Logbook** berisi tiga langkah (Lengkapi profil dan afiliasi, Pilih dosen pembimbing, Tulis logbook pertama) dengan status Selesai/Sekarang/Menunggu dosen/Berikutnya, masing-masing menaut ke **Petunjuk B1**, **B2**, atau **B3**. Program aktif setelah dosen menyetujui; Anda akan mendapat notifikasi.

![Status menunggu persetujuan dosen dengan catatan tanggal batas dan checklist Mulai di Logbook](../public/images/petunjuk/m02b-menunggu-persetujuan.webp)

5. Setelah disetujui, menu **TUGAS AKHIR** (atau **KERJA PRAKTIK**) muncul di sidebar dan Anda siap menulis logbook. Kartu **Langkah Berikutnya** berubah menjadi **Catat Sesi Bimbingan Berikutnya** dengan tombol **Buat Sesi**, sedangkan kartu **Perlu Tindakan (0)** menampilkan "Tidak ada tindakan lain yang tertunda".

![Dashboard setelah disetujui dosen: kartu Langkah Berikutnya dengan tombol Buat Sesi](../public/images/petunjuk/m02c-dashboard-setelah-disetujui.webp)

> ⚠️ Jika permintaan **ditolak**, alasan penolakan ditampilkan dan Anda dapat memilih dosen lain.
> ⚠️ Akun mahasiswa dihapus otomatis bila permintaan bimbingan (program yang **menunggu persetujuan dosen**) **belum disetujui dalam 1 bulan sejak dikirim** dan Anda tidak punya program lain yang sudah disetujui. Tanggal batasnya tampil di kartu **Langkah Berikutnya**.

**Mengusulkan penguji belakangan.** Buka **Profil Akademik** → **Usulkan Dosen Penguji**. Usulan perlu disetujui semua dosen terkait sebelum ditetapkan.

![Profil Akademik dan usulan penguji](../public/images/petunjuk/m15-profil-akademik.webp)

---

### B3. ★ Menulis logbook pertama

Satu entri logbook = satu sesi bimbingan. Formulirnya berbentuk **wizard 4 langkah**, dengan ringkasan entri di panel kanan.

1. Klik **Tambah Logbook** di sidebar, atau **Buat Sesi** pada kartu **Langkah Berikutnya** di dashboard (tombol ini juga tersedia saat program masih **Menunggu Persetujuan Dosen**).
2. **Langkah 1 · Info Bimbingan**
   - **Penerima**: dosen yang akan mereview entri (pembimbing atau penguji). Pembimbing tetap mendapat pemberitahuan.
   - **Tanggal Bimbingan** dan **Topik Bimbingan**.
   - Nomor **Sesi** terisi otomatis. Klik **Lanjut**.

![Langkah 1: info bimbingan](../public/images/petunjuk/m03-logbook-langkah1.webp)

3. **Langkah 2 · Upload File**: unggah berkas bimbingan dalam format **PDF** (wajib), lalu klik **Lanjut ke anotasi PDF**. Bila draf sudah punya PDF dan Anda mengganti berkasnya, aplikasi menjelaskan dampaknya lebih dulu: teks catatan dipertahankan, kartunya ditandai **Perlu anotasi**, dan koordinat lama tidak dipakai pada PDF baru. PDF pengganti tersimpan saat Anda klik **Lanjut ke anotasi PDF** atau **Simpan Draf**; setelah itu yang ditandai dan dikirim ke dosen adalah PDF baru.

![Langkah 2: unggah berkas](../public/images/petunjuk/m03-logbook-langkah2.webp)

4. **Langkah 3 · Jawaban** — aplikasi langsung membuka **ruang anotasi PDF layar penuh** (bukan kotak kecil di dalam wizard): satu lembar PDF lebar, bilah atas tunggal 56 px, area PDF netral, bilah alat PDF berupa **kapsul mengambang** di bawah tengah area PDF, dan panel catatan di kanan, tanpa sidebar global dan tanpa footer. Formulir asal tetap ada di belakang; tombol **Kembali ke logbook** dan tombol utama **Selesai menandai** menutup ruang tanpa mengirim apa pun.
   - Bilah atas menampilkan **Kembali ke logbook**, nama berkas + baris kecil status, ringkasan jumlah catatan, tombol panel **Catatan (n)**, tombol utama **Selesai menandai**, dan menu **⋯**. Menu **⋯** memuat **Unduh PDF bertanda** (PDF beserta tanda anotasi), **Salin ke Jawaban** (menyalin kartu ke jawaban tanpa mengirim), **Layar penuh**, **Tema terang/gelap**, dan **Pintasan papan ketik** (dialog yang sama dapat dibuka dengan tombol **?**).
   - Pada logbook baru, panel **Catatan** di kanan (desktop, ±380 px) atau bottom sheet (ponsel) **tetap tertutup secara default** agar PDF mendapat ruang penuh; buka lewat tombol **Catatan (n)**, tutup dengan tombol **×**, tombol panel, atau **Esc**. Pada revisi yang memiliki permintaan dosen, panel langsung terbuka di tab **Permintaan perbaikan** di komputer; di ponsel, ketuk tombol **Permintaan (n)**. Tab panel: **Catatan** dan **Permintaan perbaikan**. Isi panel tetap memuat pencarian, filter status (**Semua**, **Baru**, **Dibalas**, **Ditinjau**, **Belum dibalas**) + opsi lanjutan (jenis **Teks**/**Area**, urutan **Per halaman**/**Terbaru**), kartu catatan, dan aksi diskusi.
   - **Kapsul alat PDF** di bawah tengah area PDF berisi navigasi halaman (**‹ 1 / 12 ›**), zoom (**−**, nilai yang bisa diketik **10–400%** atau **Lebar/Utuh**, pilihan **Pas lebar**/**Halaman penuh**/persen, **+**), mode **Teks**/**Area** (radiogroup; tombol **T**/**A** saat tidak mengetik), dan tombol cari (**Ctrl+F**). Area PDF diberi ruang bawah agar halaman terakhir dapat digulir bebas dari kapsul; di ponsel kapsul tampil selebar layar di bawah dalam dua baris ikon tanpa geser horizontal, dan tombol persen/menu zoom kecil membuka pilihan **Pas lebar**/**Halaman penuh**/persen.
   - Tandai bagian PDF lalu tulis catatan pada kotak yang muncul (**Enter** menyimpan, **Shift+Enter** baris baru; editor tidak menutupi teks yang dipilih). Setiap tanda langsung menjadi satu kartu beranotasi (badge halaman, misalnya **Hal. 1**) — tidak perlu menyalin atau pindah tab.
   - **Kategori catatan baru (opsional)**: **Progres**, **Pertanyaan**, atau **Kendala**. Pilih sebelum menandai.
   - Kartu catatan ringkas menampilkan avatar/inisial, penulis, jenis + nomor penanda (**Area #n**/**Teks #n**), pill status (**Baru**, **Dibalas**, **Ditinjau**), isi, dan tanggapan bertingkat. Nomor penanda di PDF sama dengan nomor kartu; klik salah satu menyorot keduanya. Aksi berupa tombol teks tenang: **Ubah teks** juga mengubah teks anotasinya (satu isi); **Beri tanggapan**/**Tandai sebagai ditinjau**/**Buka kembali** untuk diskusi; **Salin** menyalin teks/kutipan; aksi destruktif **Hapus** berada di menu **⋯** kartu dan menghapus kartu sekaligus anotasinya setelah konfirmasi. Status diskusi terpisah dari keputusan akhir entri; **Tandai sebagai ditinjau** bukan persetujuan dokumen dan dapat dibuka kembali.
   - Bila teks kartu lama dan teks anotasinya berbeda, muncul pilihan **Pakai teks kartu** atau **Pakai teks anotasi**. Kartu lama tanpa anotasi sah bertanda **Perlu anotasi** dan tidak menampilkan tombol **Hapus**; bila baris lama punya ID baris, klik **Tandai untuk baris ini** lalu tandai lokasinya di PDF (kartu tanpa ID baris hanya tampil sebagai teks tersimpan dan dilengkapi dengan menandai ulang di PDF). Kirim ditolak sampai semua kartu berasal dari anotasi.
   - Kembali dari ruang tidak mengirim logbook dan mempertahankan isian. Status simpan tampil di ruang: **Menyimpan…**, **Tersimpan**, atau **Gagal menyimpan — Coba lagi**; teks catatan tetap ada saat gagal sehingga bisa dicoba lagi. Bila data di server lebih baru, muncul pemberitahuan dengan tombol **Muat ulang dari server**.
   - Tidak ada footer: daftar pintasan pindah ke dialog **Pintasan papan ketik** dari menu **⋯** (atau tombol **?**); **Salin ke Jawaban** ada di menu **⋯**. Di ponsel tampil satu dokumen; panel **Catatan** berupa bottom sheet yang dapat ditutup dan input berukuran 16px.
   - **Pesan untuk Dosen** (opsional): progres dan kendala singkat; tidak menggantikan kartu catatan.

![Ruang anotasi mahasiswa layar penuh dengan bilah atas tunggal, kapsul mengambang, dan panel Catatan](../public/images/petunjuk/m03-logbook-langkah3.webp)

5. **Langkah 4 · Review Ringkasan**: periksa **Info Bimbingan**, **Catatan** (misalnya **2 catatan**), **Pesan untuk Dosen**, dan **File Lampiran**, lalu klik **Kirim ke Dosen**. Ringkasan logbook baru menampilkan **jumlah catatan**, bukan persentase perbaikan. Tautan **Periksa catatan di langkah 3 →** mengembalikan Anda ke ruang kerja PDF.

![Langkah 4: periksa lalu kirim](../public/images/petunjuk/m03-logbook-langkah4.webp)

- Belum siap mengirim? Klik **Simpan Draf** di footer Langkah 2 atau 3. Draf tersimpan di akun Anda dan bisa dilanjutkan dari perangkat lain lewat **Lanjutkan draf terakhir** atau **Kelola Draf**.
- Ketikan dan tanda di PDF disimpan otomatis sebagai draf ke server selama mengisi. Tab baru aman ditutup setelah status penyimpanan menunjukkan **Tersimpan** (atau setelah **Simpan Draf** berhasil). Bila status **Menyimpan…** masih berjalan atau **Gagal menyimpan — Coba lagi**, jangan tutup tab dulu agar perubahan terakhir tidak hilang.

> ⚠️ **Masih ada revisi yang belum dijawab?** Di atas formulir muncul peringatan, misalnya **"… belum dikirim — lanjutkan sekarang"** atau **"… diminta revisi — jawab sekarang"**, dengan tombol **Kirim Perbaikan →**. Jawaban revisi dikirim lewat **Kirim Perbaikan** ([B5](#b5-mengirim-perbaikan-revisi)), bukan sesi baru. Di **Langkah 1** centang **"Ini topik baru, bukan jawaban revisi."** hanya jika memang membahas topik lain; tanpa centang, tombol kirim di langkah 4 nonaktif.

![Peringatan revisi pada formulir logbook](../public/images/petunjuk/m03b-peringatan-revisi.webp)

---

### B4. Membaca feedback dan anotasi PDF dosen

**Status entri**

| Status | Arti |
|---|---|
| Draf | Belum dikirim |
| Menunggu Review | Sudah dikirim, belum diputuskan dosen |
| Disetujui | Sesi diterima dan dihitung dalam progres |
| Revisi Diminta | Dosen meminta perbaikan |
| Revisi Sedang Dikerjakan / Terkunci | Entri sedang/sudah dijawab lewat revisi |
| Diarsipkan | Disimpan dosen tanpa dinilai |

1. Buka **Logbook** untuk melihat semua entri beserta statusnya. Kolom **Dilihat Dosen** menunjukkan apakah dosen sudah membuka entri.

![Daftar logbook mahasiswa](../public/images/petunjuk/m06-logbook-daftar.webp)

2. Klik **Detail** pada entri untuk membaca kartu ringkasan (topik, penerima, **Pesan untuk Dosen**), kartu **Pesan Dosen** (isi pesan revisi atau persetujuan), dan kartu **Jawaban**:
   - Bila statusnya **Revisi Diminta**, bagian **Permintaan perbaikan** memuat permintaan baru dosen beserta halamannya, termasuk yang hanya ditandai di PDF tanpa pesan tertulis. Balasan dosen atas jawaban Anda tampil di bawah jawaban itu.
   - Pada entri revisi, kartu **Jawaban** menampilkan permintaan dosen per poin, teks **Komentar dosen**, dan **Perbaikan Anda** beserta halaman anotasinya. Badge **Ditanggapi** atau **Belum lengkap** menunjukkan kelengkapan tanggapan beranotasi; tidak ada pilihan status tanggapan. Bila masih ada yang harus dijawab, tombol **Kirim Perbaikan** tersedia di panel kanan.
   - Ringkasan di kartu **Jawaban** memakai satu ringkasan domain yang sama dengan halaman lain, misalnya **2 dari 2 ditanggapi** (revisi tanpa permintaan: **n tanggapan**; logbook baru: **n catatan**) — **ditanggapi** berarti permintaan sudah punya tanggapan beranotasi sah dengan teks tidak kosong. Kiriman lama yang sudah memiliki status **Sudah/Sebagian/Belum** tetap menampilkannya; kiriman baru tidak. Angka verifikasi dosen (**diterima dosen**) hanya tampil di ruang kerja dosen. Verifikasi per poin (**Terima**, **Perlu perbaikan**, **Catatan**, **Tinjau nanti**) adalah penilaian internal dosen dan tidak bocor ke mahasiswa.
   - Pada logbook baru/progres, kartu hanya menampilkan jumlah catatan (**n catatan**), bukan persentase perbaikan atau tabel komentar dosen. Data kartu lama tetap terbaca beserta balasan dosennya.

![Detail entri dengan pesan dosen](../public/images/petunjuk/m04-detail-entri-revisi.webp)

3. Klik **Buka PDF** untuk melihat **anotasi** dosen pada shell ruang anotasi yang sama (bilah atas tunggal, kapsul alat PDF mengambang, panel **Catatan** di kanan). Kotak berwarna di halaman menandai bagian yang dikomentari; daftar komentar ada di panel **Catatan** (tab **Catatan**/**Permintaan perbaikan**) dan bisa difilter per status (**Baru**, **Dibalas**, **Ditinjau** — status diskusi, bukan persetujuan dokumen). Pada setiap komentar Anda bisa:
   - **Beri tanggapan**, atau
   - menandai **Tandai sudah ditanggapi**.

![Anotasi PDF dari sisi mahasiswa](../public/images/petunjuk/m04b-pdf-anotasi-mahasiswa.webp)

4. Menu **Pesan Dosen** merangkum seluruh umpan balik dan alur revisi per topik dalam satu halaman. Bila dosen meminta revisi tanpa pesan tertulis, yang tampil adalah isi setiap permintaannya beserta nomor halaman.

![Riwayat umpan balik](../public/images/petunjuk/m04c-pesan-dosen.webp)

---

### B5. Mengirim perbaikan (revisi)

Saat dosen memilih **Minta Revisi**, jawab melalui **Kirim Perbaikan** agar perbaikan tersambung dengan komentar dosen. Revisi selalu menjawab **satu** entri dan mewajibkan tanggapan beranotasi untuk setiap permintaan yang diterbitkan dosen pada putaran aktif.

1. Klik **Kirim Perbaikan** di sidebar, atau tombol **Kirim Perbaikan** pada kartu **Langkah Berikutnya** (**Perlu Dijawab**) / banner peringatan di halaman Tambah Logbook. Angka di samping menu menunjukkan jumlah entri yang menunggu jawaban.
2. **Langkah 1 · Pilih Sesi yang Dijawab**:
   - Pilih **entri yang dijawab** (wajib sebelum kirim; draf boleh disimpan dulu tanpa induk) dan **Kirim kepada (penerima perbaikan)** — pembimbing atau penguji.
   - Wizard revisi memakai satu kolom penuh tanpa panel **Ringkasan Revisi**; ringkasan permintaan wajib putaran aktif tampil di Langkah 1 dan Langkah 4. Setelah dijawab, ringkasannya seperti **"2 dari 2 ditanggapi"** (revisi tanpa permintaan: **"n tanggapan"**).

![Perbaikan langkah 1: pilih sesi](../public/images/petunjuk/m05-perbaikan-langkah1.webp)

3. **Langkah 2 · Upload File**: unggah PDF versi baru. Bila draf sudah punya PDF dan Anda mengganti berkasnya, aplikasi menjelaskan dampaknya lebih dulu: teks tanggapan dipertahankan, kartunya ditandai **Perlu anotasi**, dan koordinat versi lama tidak dipakai pada PDF baru. PDF pengganti tersimpan saat Anda klik **Lanjut menandai** atau **Simpan Draf**; setelah itu yang ditandai dan dikirim ke dosen adalah PDF baru.

![Perbaikan langkah 2: unggah berkas revisi](../public/images/petunjuk/m05-perbaikan-langkah2.webp)

4. **Langkah 3 · Tanggapi Permintaan** — aplikasi membuka **ruang anotasi PDF layar penuh yang sama** dengan bilah atas tunggal dan kapsul alat PDF mengambang. Pada revisi yang memiliki permintaan dosen, panel langsung terbuka di tab **Permintaan perbaikan** di komputer; di ponsel, ketuk tombol **Permintaan (n)** untuk membukanya. Bilah atas memuat **Kembali ke logbook**, nama berkas + status, tombol panel **Catatan (n)**, tombol utama **Selesai menandai**, dan menu **⋯** (**Unduh PDF bertanda**, **Salin ke Jawaban**, **Layar penuh**, **Tema terang/gelap**, **Pintasan papan ketik**). Formulir asal tetap di belakang dan tidak berubah sampai Anda menekan tombol kirim di langkah 4.
   - Di komputer, panel sudah terbuka di tab **Permintaan perbaikan**; di ponsel, buka lewat tombol **Permintaan (n)**. Tab tersebut menampilkan **Permintaan Wajib**. Pilih kartu permintaan dosen, klik **Tandai di PDF** pada kartu tersebut, lalu tandai bagian terkait pada PDF baru (mode **Area** atau **Teks**) dan tulis tanggapan pada kotak tip.
   - Kartu permintaan dosen menampilkan statusnya (**Perlu diperbaiki**, **Belum lengkap** dengan chip **Perlu anotasi**, atau **Ditanggapi**), nomor komentar, serta utas berisi **Balasan dosen** dan jawaban Anda yang tersimpan (berlabel **Anda** beserta halamannya). Isi **Tanggapan** pada kartu permintaan (wajib berisi teks tidak kosong). Buka lewat tombol **Tanggapan** di kartu; panelnya terbuka di bawah tombol. Tanggapan dianggap lengkap bila tertaut ke anotasi sah di PDF versi aktif dan teksnya tidak kosong; tidak ada pilihan status tanggapan. Tandai bagian yang masih perlu diperbaiki, bukan bukti perubahan fiktif.
   - **Lihat konteks lama (hanya baca)** membuka dialog **Konteks Lama** berisi potongan PDF versi sebelumnya pada halaman asal (badge **Hanya baca**). Bila bukti lama tidak tersedia, aplikasi menyebut alasannya dan menampilkan teks yang tersimpan. **Buka di tab baru ↗** membuka dokumen sumber di tab terpisah.
   - **Simpan tanggapan** menyimpan teks permintaan itu (wajib tidak kosong); **Lihat di PDF** menggulir ke anotasinya. Catatan tambahan boleh dibuat lewat mode tandai, tetapi catatan tambahan tidak menggantikan permintaan wajib.
   - Saat ruang anotasi ditutup, kartu **Permintaan dosen** di langkah 3 tetap menampilkan daftar terbaru: permintaan terstruktur atau permintaan lama beserta atribusinya, lalu **Catatan tambahan**, hitungan **n dari m ditanggapi**, dan tombol **Buka Ruang Anotasi**; status simpan tetap terlihat.
   - Bila hanya ada pesan revisi umum tanpa permintaan terstruktur, atau induk lama hanya punya feedback teks (permintaan lama), itu dihitung satu permintaan dan satu tanggapan beranotasi lengkap pada PDF baru sudah cukup.
   - Kartu lama tanpa anotasi bertanda **Perlu anotasi** dan tidak menampilkan **Hapus**; bila ada ID baris, klik **Tandai untuk baris ini** lalu tandai ulang di PDF, dan bila tidak ada ID baris cukup tandai ulang lokasinya.
   - Pintasan: **T** (Teks), **A** (Area), **Enter** simpan komentar, **Ctrl+F** cari, **Esc** menutup panel; saat tidak mengetik, **Alt+←/→** berpindah poin. Status simpan tampil di ruang: **Menyimpan…**, **Tersimpan**, atau **Gagal menyimpan — Coba lagi** (teks tetap tersimpan dan dapat dicoba lagi).

![Ruang anotasi revisi mahasiswa layar penuh dengan panel Catatan dan tab Permintaan perbaikan](../public/images/petunjuk/m05-perbaikan-langkah3.webp)

![Dialog Konteks Lama: potongan PDF versi sebelumnya hanya baca](../public/images/petunjuk/m05b-konteks-lama.webp)

5. **Langkah 4 · Kirim**: periksa ringkasan — daftar permintaan dosen (terstruktur atau lama) beserta tanggapan dan halamannya, lalu **Catatan tambahan** — beserta badge **Ditanggapi**/**Belum lengkap**, lalu klik **Kirim ke Dosen** (label mengikuti penerima yang dipilih). Tombol kirim nonaktif dan menampilkan **"Belum bisa dikirim — …"** sampai PDF ada, semua permintaan terstruktur terjawab, permintaan lama/tanpa permintaan punya minimal satu tanggapan lengkap, dan tidak ada baris belum lengkap; alasan **n tanggapan belum lengkap** dapat diklik menuju barisnya.

![Perbaikan langkah 4: kirim](../public/images/petunjuk/m05-perbaikan-langkah4.webp)

- Revisi bisa ditujukan ke **pembimbing** atau **penguji**. Pembimbing tetap mendapat notifikasi.
- Maksimal **3 putaran revisi** per entri.
- Draf revisi bisa disimpan dulu dengan **Simpan Draf** (atau otomatis saat mengetik sebagai draf server), tetapi baru bisa dikirim setelah ditautkan ke satu entri. Tab baru aman ditutup setelah status penyimpanan **Tersimpan**; bila masih **Menyimpan…** atau **Gagal menyimpan — Coba lagi**, pertahankan tab dan coba lagi. Setelah terkirim, entri hanya bisa dibaca (**Sudah dikirim — hanya baca.**) dan perbaikan berikutnya lewat revisi baru.
- Di ponsel, panel tampil sebagai bottom sheet yang dapat dibuka/ditutup lewat tombol **Permintaan (n)** (revisi dengan permintaan dosen) atau **Catatan (n)** dan kapsul alat PDF tampil selebar layar di bawah dalam dua baris ikon; bilah atas menampilkan nama berkas + baris versi dengan tombol ikon (ringkasan status disembunyikan secara visual namun tetap tersedia untuk pembaca layar); PDF tetap satu dokumen penuh di belakangnya dan tombol **Kembali ke logbook**/**Selesai menandai** menutup ruang tanpa mengirim.

![Ruang anotasi revisi di ponsel 390 px dengan panel Catatan dan tab Permintaan perbaikan](../public/images/petunjuk/m05c-revisi-seluler.webp)

---

### B6. Menandai teks atau area di PDF

Semua penandaan dilakukan di **ruang anotasi PDF layar penuh** pada **Langkah 3** wizard logbook maupun revisi — tanpa salin manual. Ruang terbuka langsung dari langkah 3; pada logbook baru panel catatan **tetap tertutup** dan dibuka lewat tombol **Catatan (n)**, sedangkan pada revisi yang memiliki permintaan dosen panel langsung terbuka di tab **Permintaan perbaikan** di komputer dan dibuka lewat tombol **Permintaan (n)** di ponsel (tab **Catatan** dan **Permintaan perbaikan**):

1. Pastikan PDF sudah diunggah, lalu buka **Langkah 3 · Jawaban** (logbook baru) atau **Langkah 3 · Tanggapi Permintaan** (revisi). Bila Anda menutup ruang dengan **Kembali ke logbook** atau **Selesai menandai**, formulir asal tetap utuh, daftar tanggapan terbaru tetap tampil di langkah 3, dan ruang dapat dibuka kembali.
2. Pilih mode **Teks** (toolbar atau tombol **T**) untuk menyorot blok teks, atau **Area** (toolbar atau tombol **A**) untuk menarik kotak pada gambar/tabel/pindaian. Pada PDF pindaian yang tidak punya teks, mode **Area** aktif otomatis. Tulis catatan pada kotak yang muncul, lalu simpan dengan **Enter** (**Shift+Enter** untuk baris baru, **Esc** membatalkan).
3. Setiap tanda langsung muncul sebagai kartu di panel **Catatan** dengan badge halaman (misalnya **Hal. 1**). Nomor penanda di PDF sama dengan nomor kartu; memilih salah satunya menyorot keduanya.
4. **Ubah teks** pada kartu memperbarui teks anotasi (satu isi). **Hapus** (di menu **⋯** kartu) menghapus keduanya setelah konfirmasi. **Beri tanggapan**/**Tandai sebagai ditinjau**/**Buka kembali** mengelola diskusi, dan **Salin** menyalin teks atau kutipan.
5. Pada revisi yang memiliki permintaan dosen, panel langsung terbuka di tab **Permintaan perbaikan** di komputer; di ponsel, ketuk **Permintaan (n)**. Pilih kartu **Permintaan Wajib** lebih dulu, lalu klik **Tandai di PDF** pada kartu tersebut agar tanda dan tanggapan terikat ke permintaan; klik **Tanggapan** untuk membuka kotak tanggapan.

> 💡 Kartu lama yang belum bertaut ke anotasi bertanda **Perlu anotasi** dan tidak menampilkan **Hapus**: bila punya ID baris, klik **Tandai untuk baris ini** lalu tandai ulang di PDF; tanpa ID baris, cukup tandai ulang lokasinya di PDF. Bila teks kartu dan anotasi lama berbeda, pilih **Pakai teks kartu** atau **Pakai teks anotasi** — aplikasi tidak memilih diam-diam.
>
> 💡 Saat tidak mengetik di kolom teks: **T** (Teks), **A** (Area), **Ctrl+F** (cari), dan **Esc** (tutup panel). Di ponsel, panel menjadi bottom sheet dan dapat ditutup; versi dokumen pada revisi dapat ditukar dari toolbar. Kontrol **Teks** tidak tersedia pada PDF pindaian (gunakan **Area**), dan **Unduh PDF** hanya tampil bila PDF tersedia.

---

### B7. Workspace (penyimpanan dokumen TA/KP)

Workspace adalah folder dokumen TA/KP Anda. **Dosen pembimbing dapat melihat dan mengunduh** berkas di sini. Yang dapat mengunggah adalah mahasiswa pemilik program (termasuk anggota kelompok KP).

1. Buka menu **Workspace**.
2. Isi **Label Bab** (opsional, misalnya *Bab 1*, *Data*, *Proposal*), pilih berkas (klik atau tarik & lepas), lalu klik **Upload**.
3. Berkas dikelompokkan per label. Gunakan filter **Tipe** dan kolom **Cari** untuk menemukan berkas.
4. Ikon pada setiap berkas: 👁 pratinjau (PDF, gambar, teks), unduh, ✏ ubah label/catatan, 🗑 hapus. Semua jenis berkas boleh diunggah; berkas program/skrip/makro diberi label **Berisiko** (lihat [A7](#a7-format-dan-batas-berkas)).

![Workspace mahasiswa](../public/images/petunjuk/m07-workspace.webp)

> 💡 Berkas di Workspace bisa langsung dipilih sebagai **materi seminar** ([B10](#b10-mengirim-bahan-seminarsidang)), jadi tidak perlu diunggah ulang.

---

### B8. Jadwalkan bimbingan

1. Buka **Jadwalkan Bimbingan**.
2. Klik **Buka Jadwalkan Bimbingan** pada kartu dosen untuk membuka tautan jadwal (Google Calendar/Calendly, dll.), atau **Hubungi WhatsApp** bila dosen mengaktifkannya.

![Daftar dosen dan tautan jadwal bimbingan](../public/images/petunjuk/m08-jadwal-bimbingan.webp)

Kartu dosen hanya muncul bila dosen sudah mengisi tautan jadwal di profilnya.

---

### B9. Memantau progres

Dashboard memantau progres lewat kartu **Perjalanan TA/KP** dan panel lipat **Statistik & Pencapaian**. Langkah yang perlu dikerjakan ditampilkan terpisah di kartu **Langkah Berikutnya**.

- **Perjalanan TA/KP**: bar fase bersegmen dan teks posisi, misalnya **Fase 5 dari 8: Seminar Hasil** dengan keterangan **Berikutnya: Draft Sidang**; jumlah sesi disetujui dibanding target beserta persentasenya, misalnya **2 / 7 sesi disetujui** dan **29%**; badge ritme bimbingan; **Judul TA** (KP: **Tempat Kerja Praktek**); serta tautan **Rekap PDF** dan **Excel** (KP juga **Logbook Harian** dan **Profil Perusahaan**). Fase ditetapkan oleh dosen pembimbing.

  | Badge | Arti |
  |---|---|
  | **Ritme: Teratur** | Bimbingan terakhir kurang dari 15 hari lalu |
  | **Ritme: Mulai jarang** | 15–40 hari sejak bimbingan terakhir |
  | **Ritme: Lama tidak bimbingan** | Lebih dari 40 hari sejak bimbingan terakhir |
  | **Ritme: Belum mulai** | Belum pernah ada sesi bimbingan |

  Di samping badge tampil keterangan seperti "Terakhir bimbingan 7 hari lalu (biasanya tiap 17 hari)". Untuk KP, kartu juga menampilkan **Tempat Kerja Praktek** beserta periode dan **Anggota Kelompok**.

  ![Kartu Perjalanan TA: Fase 5 dari 8, 2 / 7 sesi disetujui, dan Ritme: Teratur](../public/images/petunjuk/m09c-perjalanan.webp)

- **Saat tahap penyelesaian** (setelah bahan **Sidang** TA atau **Seminar KP** dikirim): kartu **Perjalanan TA/KP** menampilkan **Fase 7 dari 8: Sidang · tahap penyelesaian** (TA) atau **Fase 3 dari 4: Seminar KP · tahap penyelesaian** (KP). Keterangan di bawahnya menjelaskan bahwa fase **Selesai** terbuka otomatis setelah semua berkas finalisasi disetujui, atau ditetapkan dosen pembimbing/penguji. Progres berubah menjadi **Penyelesaian: n dari 4 langkah** beserta persentasenya; hitungan **n / 7 sesi disetujui** dan badge ritme tidak ditampilkan lagi (sesi yang sudah disetujui disebut singkat sebagai "n sesi bimbingan disetujui sepanjang TA/KP").

  ![Kartu Perjalanan TA pada tahap penyelesaian: Fase 7 dari 8: Sidang · tahap penyelesaian dan Penyelesaian: 1 dari 4 langkah](../public/images/petunjuk/m09f-perjalanan-penyelesaian.webp)

- **Panel Statistik & Pencapaian**: tertutup secara default. Klik baris **Statistik & Pencapaian** untuk membuka; status buka diingat per perangkat. Panel berisi:
  - **Statistik Ringkas**: streak konsistensi, rasio revisi, rata-rata tunggu review, dan rata-rata respons revisi, ditambah hitungan **Draf**, **Dikirim**, dan **Revisi**.

    ![Statistik Ringkas di dalam panel Statistik & Pencapaian](../public/images/petunjuk/m09h-statistik.webp)

  - **Pencapaian** (khusus TA): badge yang terbuka otomatis. Ada 8 badge:
    - Langkah Pertama
    - Konsisten
    - Zero Revisi
    - Comeback
    - Setengah Jalan
    - Garis Akhir
    - Responsif
    - Tepat Waktu

    ![Kartu pencapaian di dalam panel Statistik & Pencapaian](../public/images/petunjuk/m09d-achievement.webp)

  - **Aktivitas 12 Bulan**: peta intensitas bimbingan (semakin gelap, semakin aktif).

    ![Heatmap aktivitas 12 bulan di dalam panel Statistik & Pencapaian](../public/images/petunjuk/m09e-heatmap.webp)

> 💡 Mahasiswa yang lama tidak bimbingan dapat menerima email pengingat, dan dosen pembimbing ikut diberi tahu.

---

### B10. Mengirim bahan seminar/sidang

Bahan seminar/sidang (surat undangan + dokumen materi) dikirim lewat formulir **Pengajuan**. Ada tiga jenis bahan untuk TA:

- **Seminar Proposal**
- **Seminar Hasil**
- **Sidang**

KP hanya punya **Seminar KP**. Dosen yang diundang langsung mendapat notifikasi.

> ⚠️ Mengirim bahan **Sidang** (TA) atau **Seminar KP** (KP) memulai **tahap penyelesaian**. Setelah terkirim, kartu **Langkah Berikutnya** berganti menjadi jalur lima titik **Sidang → Perbaikan pasca-sidang → Berkas akhir → Persetujuan dosen → Selesai** (bukan lagi "Bahan Sidang: Dikirim" dengan label milestone), dan menu **Finalisasi TA/KP** muncul di sidebar. Untuk **Seminar Proposal** dan **Seminar Hasil**, kartu tetap menampilkan "Bahan ...: Dikirim" seperti contoh di bawah. Lihat [B11](#b11-finalisasi-takp).

Contoh di bawah: mahasiswa sedang di fase **Seminar Proposal** dan bahan proposalnya sudah terkirim. Sekarang ia ingin mengirim bahan **Seminar Hasil**.

#### Langkah 1 · Temukan tombolnya

Ada dua jalan ke formulir.

**① Dari kartu *Langkah Berikutnya* di Dashboard**

Saat fase Anda **Seminar Proposal**, **Seminar Hasil**, atau **Sidang** (KP: **Seminar KP**), kartu **Langkah Berikutnya** paling atas menampilkan kondisi bahan fase ini:

| Kondisi | Yang tampil di kartu | Tombol yang diklik |
|---|---|---|
| Belum pernah mengirim bahan untuk fase ini | Judul "Kirim Bahan Seminar Proposal" dengan keterangan "Unggah dokumen yang diminta untuk Seminar Proposal." | **Kirim Bahan** |
| Bahan fase ini **sudah terkirim** (contoh ini: Seminar Proposal atau Seminar Hasil) | Judul "Bahan Seminar Proposal: Dikirim", jadwal, dan label "Milestone Berikutnya · … hari lagi" bila jadwal masih akan datang | **Kirim Bahan Seminar/Sidang** (TA). Tautan **Lihat Detail** membuka bahan yang sudah ada; **Buat Sesi** untuk mencatat sesi bimbingan. |

> Untuk KP, hanya ada satu jenis bahan yaitu **Seminar KP**; setelah bahan itu terkirim, dashboard langsung masuk tahap penyelesaian (lihat catatan di bawah) dan bahan tetap bisa dibuka lewat **Seminar/sidang → Riwayat Seminar/Sidang**.
>
> Khusus bahan **Sidang** (TA) dan **Seminar KP** (KP), setelah terkirim kartu **Langkah Berikutnya** langsung memakai kartu tahap penyelesaian (lima titik) — tidak menampilkan baris "Bahan ...: Dikirim" atau **Milestone Berikutnya**.

Bila kartu **Langkah Berikutnya** sedang dipakai langkah lain yang lebih mendesak (misalnya revisi tertunda), milestone bahan tetap tampil sebagai butir **Milestone Berikutnya** di kartu **Perlu Tindakan** dengan tombol yang sama. Ini berlaku untuk Seminar Proposal/Seminar Hasil, bukan untuk tahap penyelesaian.

**② Dari menu sidebar Seminar/sidang**

Buka menu **Seminar/sidang** di sidebar, lalu klik **Kirim Bahan Seminar/Sidang** di kanan atas halaman **Riwayat Seminar/Sidang**. Jalur ini **selalu tersedia** di fase apa pun.

![Dashboard: tombol Kirim Bahan Seminar/Sidang (1) di kartu Langkah Berikutnya dan menu Seminar/sidang (2)](../public/images/petunjuk/m10a-dashboard-tombol-seminar.webp)

![Kartu Langkah Berikutnya: fase Seminar Proposal, bahan proposal sudah dikirim](../public/images/petunjuk/m10a2-perjalanan-tombol.webp)

![Halaman Riwayat Seminar/Sidang dengan tombol Kirim Bahan Seminar/Sidang](../public/images/petunjuk/m10a3-riwayat-tombol.webp)

> 💡 **Kartu tidak menampilkan tombol kirim bahan?** Kartu **Langkah Berikutnya** hanya memuat tombol kirim bahan saat fase Anda **Seminar Proposal**, **Seminar Hasil**, atau **Sidang** (KP: **Seminar KP**). Di fase lain, misalnya *Penyusunan Proposal* atau *Penyusunan Laporan*, kartu tersebut menampilkan **Catat Sesi Bimbingan Berikutnya** dengan tombol **Buat Sesi**. Gunakan jalur ② lewat menu **Seminar/sidang**.
>
> ![Kartu Langkah Berikutnya pada fase non-seminar: tanpa tombol kirim bahan](../public/images/petunjuk/m10g-perjalanan-fase-non-seminar.webp)

#### Langkah 2 · Pilih Jenis Bahan

Formulir terbuka dengan **Jenis Bahan** terisi otomatis sesuai fase. Di contoh ini terisi *Seminar Proposal*. Buka pilihan **Jenis Bahan**. Setiap opsi diberi keterangan efeknya terhadap fase:

| Opsi (fase saat ini: Seminar Proposal) | Artinya |
|---|---|
| Seminar Proposal — *sesuai fase saat ini* | Bahan untuk fase sekarang |
| **Seminar Hasil — *memajukan fase ke Seminar Hasil*** | Pilih ini untuk contoh kita |
| Sidang — *memajukan fase ke Sidang Akhir* | Bila sudah siap sidang |
| (jenis yang sudah lewat) — *perbaikan berkas, fase tidak berubah* | Muncul bila Anda memilih jenis di belakang fase sekarang |

![Jenis Bahan default mengikuti fase (Seminar Proposal)](../public/images/petunjuk/m10d0-jenis-default.webp)

Pilih **Seminar Hasil**. Kalimat di bawahnya berubah menjadi "Anda akan mengajukan: **Seminar Hasil — memajukan fase ke Seminar Hasil**".

![Jenis Bahan diubah ke Seminar Hasil](../public/images/petunjuk/m10d-jenis-seminar-hasil.webp)

> ⚠️ Judul halaman ("Pengajuan Seminar Proposal") dan judul bagian 3 tidak ikut berubah saat Anda mengganti pilihan. Itu hanya tampilan. Yang menentukan jenis bahan adalah pilihan di kolom **Jenis Bahan** dan kalimat "Anda akan mengajukan: …".

#### Langkah 3 · Isi formulir

| Bagian | Isi |
|---|---|
| **1. Jadwal Seminar** | **Tanggal\*** dan **Waktu\*** wajib. **Lokasi** dan **Tautan video conference** (Zoom/Meet) opsional. |
| **2. Surat Undangan\*** | Unggah **File Surat Undangan**, lalu centang dosen di **Diundang (penerima surat)\***, yaitu dosen yang namanya tercantum di surat. |
| **3. Dokumen Materi\*** | Pilih **Upload file baru** (dari perangkat) **atau** **Ambil dari Workspace** (berkas yang sudah ada di [Workspace](#b7-workspace-penyimpanan-dokumen-takp)). Pilihan Workspace hanya menampilkan berkas berjenis yang diizinkan institusi. |
| **4. Dokumen Tambahan** (opsional) | Maksimal 3 berkas (PDF/DOC/Excel, total 10 MB) dan/atau beberapa **Tautan**. |
| **5. Catatan Keterangan** (opsional) | Pesan untuk dosen, misalnya "Draf laporan BAB I–V terlampir". |

Panel kanan menampilkan **Status Pengajuan** (masih "Belum Dikirim") dan daftar dosen tujuan (**Diteruskan kepada**). Baca juga **Catatan Penting** dari dosen, misalnya kewajiban menyerahkan hardcopy paling lambat 48 jam sebelum jadwal.

![Formulir pengajuan Seminar Hasil yang sudah diisi](../public/images/petunjuk/m10e-form-seminar-hasil.webp)

#### Langkah 4 · Kirim dan periksa hasilnya

1. Klik **Kirim Pengajuan**. Muncul pesan "Bahan seminar/sidang berhasil dikirim." dan halaman **Detail Seminar Hasil**. Halaman ini memuat jadwal, ringkasan, dokumen (**Buka PDF**/**Download**), catatan hardcopy, dan tombol **Edit**.

![Detail Seminar Hasil setelah dikirim](../public/images/petunjuk/m10b-seminar-terkirim.webp)

2. Kembali ke Dashboard. Fase otomatis maju menjadi **Seminar Hasil**, dan karena contoh ini mengirim **Seminar Hasil** (bukan Sidang), kartu **Langkah Berikutnya** kini menampilkan **Bahan Seminar Hasil: Dikirim** dengan label **Milestone Berikutnya · … hari lagi** (hitung mundur ke jadwal) bila jadwal masih akan datang, jadwal, tombol **Kirim Bahan Seminar/Sidang**, serta tautan **Lihat Detail** dan **Buat Sesi**. Bila yang dikirim adalah bahan **Sidang** (TA) atau **Seminar KP** (KP), dashboard langsung masuk **tahap penyelesaian** dengan kartu lima titik dan menu **Finalisasi TA/KP** di sidebar (lihat [B11](#b11-finalisasi-takp)).

![Kartu Langkah Berikutnya setelah kirim: Bahan Seminar Hasil: Dikirim, Milestone Berikutnya · 20 hari lagi](../public/images/petunjuk/m10f-perjalanan-setelah-kirim.webp)

3. Semua bahan yang pernah dikirim (Proposal maupun Hasil) tercatat di **Seminar/sidang → Riwayat Seminar/Sidang**.

![Riwayat Seminar/Sidang berisi bahan Proposal dan Hasil](../public/images/petunjuk/m10c-seminar-daftar.webp)

#### Aturan yang perlu diketahui

- **Fase hanya maju, tidak pernah mundur.** Mengirim jenis yang lebih maju (misalnya Seminar Hasil saat masih di Seminar Proposal) langsung memajukan fase. Mengirim jenis yang sudah lewat hanya dianggap **perbaikan berkas**.
- **Bahan fase sebelumnya terkunci.** Setelah fase maju ke Seminar Hasil, bahan **Seminar Proposal** tidak bisa lagi Anda edit. Halaman detailnya hanya menampilkan "sudah melewati fase program saat ini — hanya dapat dilihat". Pastikan bahan proposal sudah final sebelum mengirim bahan Seminar Hasil.
- **Satu pengajuan aktif per jenis.** Bila sudah ada pengajuan Seminar Hasil yang masih aktif, Anda tidak bisa mengirim yang kedua. Gunakan **Edit** pada pengajuan tersebut.
- **Edit setelah hari H.** Seminar dianggap **selesai** sehari setelah jadwalnya, kecuali dosen menahannya. Setelah selesai, tombol **Edit** akan mengirim permintaan izin ke dosen. Perubahan baru bisa dilakukan setelah dosen menyetujuinya.
- **Salah memilih jenis?** Hubungi dosen pembimbing. Dosen dapat **mengoreksi Jenis Bahan** dari halaman detail, dan fase akan disesuaikan.
- **Mengirim bahan Sidang atau Seminar KP = masuk tahap penyelesaian.** Setelah pengajuan terkirim, dashboard berganti ke jalur penyelesaian dan menu **Finalisasi TA/KP** tersedia (lihat [B11](#b11-finalisasi-takp)).

---

### B11. Finalisasi TA/KP

Tahap penyelesaian dimulai setelah program Anda berstatus **aktif** dan Anda mengirim bahan **Sidang** untuk TA atau **Seminar KP** untuk KP. Tahap ini bukan sekadar milestone "Bahan Sidang: Dikirim": dashboard berubah menjadi jalur menuju **Selesai**, sidebar menampilkan menu **Finalisasi TA/KP**, dan Anda mengisi berkas finalisasi satu per satu untuk diperiksa dan disetujui dosen terkait (pembimbing atau penguji).

#### Masuk ke tahap penyelesaian

1. Kirim bahan **Sidang** (TA) atau **Seminar KP** (KP) lewat formulir **Pengajuan** ([B10](#b10-mengirim-bahan-seminarsidang)). Tahap ini juga terbuka setelah dosen mencatat baris sidang atau program sudah berada di fase **Selesai**.
2. Kartu utama dashboard berubah menjadi jalur lima titik **Sidang → Perbaikan pasca-sidang → Berkas akhir → Persetujuan dosen → Selesai** (KP: **Seminar KP → Perbaikan pasca-seminar → Berkas akhir → Persetujuan dosen → Selesai**), dengan label **MENUJU SELESAI · n DARI 4 LANGKAH**.
   - Sebelum sidang berlangsung, judul kartu **Sidang, lalu penyelesaian TA** (KP: **Seminar KP, lalu penyelesaian KP**).
   - Setelah sidang, judulnya **Satu tahap lagi: penyelesaian TA** (KP: **Satu tahap lagi: penyelesaian KP**).
   - Saat selesai, judulnya **Selamat! TA Anda selesai** (KP: **Selamat! KP Anda selesai**).
3. Di sidebar, menu **Finalisasi TA** (KP: **Finalisasi KP**) muncul setelah **Kirim Perbaikan** dan menampilkan badge angka bila ada berkas yang perlu diperbaiki.
4. Satu kotak fokus berisi langkah paling mendesak dan tombol utamanya, dengan urutan prioritas:
   - berkas finalisasi **ditolak** → **Perlu diperbaiki** (**Perbaiki berkas**);
   - revisi logbook tertunda → **Perlu dijawab**;
   - jadwal sidang belum berlangsung → **Jadwal sidang**;
   - berkas belum lengkap/terkirim → **Langkah yang bisa dikerjakan sekarang** (**Mulai finalisasi** / **Lanjutkan finalisasi**);
   - menunggu persetujuan dosen → **Menunggu dosen · belum selesai**, hanya tautan **Lihat status berkas** (tanpa tombol aksi);
   - semua berkas disetujui tetapi belum ditetapkan Selesai → **Hampir selesai** (**Lihat berkas akhir**).
5. Kartu **Perlu Tindakan** selalu mengingatkan berkas finalisasi yang belum terkirim. Baris **Menunggu dosen: ...** (ikon jam) tampil tetapi tidak dihitung sebagai tugas Anda. Selama program belum **Selesai**, kartu ini tidak menampilkan "Tidak ada tindakan lain yang tertunda"; setelah selesai, tampil **Semua tahap selesai**.
6. Kartu **Perjalanan TA** berubah menjadi **Fase 7 dari 8: Sidang · tahap penyelesaian** (KP: **Fase 3 dari 4: Seminar KP · tahap penyelesaian**) dengan **Penyelesaian: n dari 4 langkah**. Keterangan sesi/ritme diganti penjelasan bahwa fase **Selesai** terbuka otomatis setelah semua berkas disetujui dosen terkait atau ditetapkan pembimbing/penguji.

#### Mengisi dan mengirim berkas per berkas

1. Buka menu **Finalisasi TA** (KP: **Finalisasi KP**). Halaman **Finalisasi TA** menampilkan progres **n dari N berkas disetujui** beserta ringkasannya, misalnya **2 menunggu persetujuan · 1 perlu diperbaiki · 2 belum dikirim**.
2. Setiap berkas punya kartu sendiri dengan keadaan:
   - **Belum diisi** — belum ada isi/berkas;
   - **Draf** — sudah disimpan tetapi belum dikirim;
   - **Menunggu persetujuan** — sudah dikirim, menunggu satu keputusan dosen terkait;
   - **Disetujui** — sudah diputuskan setuju oleh satu dosen terkait (pembimbing atau penguji), tampil nama dosen pemutus dan waktunya;
   - **Perlu diperbaiki** — ditolak atau diminta revisi; nama dosen serta alasannya menempel di kartu tersebut;
   - **Diarsipkan** — sisa berkas yang belum selesai ketika program sudah **Selesai**; tidak ditagih dan tidak menunggu keputusan, riwayatnya tetap tersimpan.
3. Unggah hanya versi final yang **siap dijilid** (*camera-ready*): tidak ada lagi revisi, catatan, atau coretan. Untuk TA ada empat berkas; untuk **KP** hanya **File lengkap (PDF)**. Penjelasan singkat juga tampil di kartu tiap berkas:

   | Berkas | Isi |
   |---|---|
   | **Abstrak** (teks) | Salin naskah abstrak yang ada di tugas akhir/skripsi Anda (maks. 5.000 karakter) |
   | **Kata kunci** (teks) | Istilah utama topik TA, umumnya 3–5 kata kunci dipisah koma, sama dengan yang tercantum di bawah abstrak |
   | **Cover & lembar pengesahan (PDF)** | **Satu PDF** berisi halaman sampul, lalu lembar pengesahan yang sudah ditandatangani |
   | **File lengkap (PDF)** | Naskah final yang utuh dari sampul sampai lampiran |

   Di halaman Finalisasi, kotak **File lengkap** berjudul **Naskah lengkap** (TA) atau **Laporan KP lengkap** (KP).

   Bila lembar pengesahan Anda dulu dikirim sebagai berkas terpisah, kedua berkas kini tampil dalam satu kotak **Cover & lembar pengesahan** dengan satu status. Anda hanya perlu mengunggah PDF gabungan bila kotak itu **Perlu diperbaiki**.
4. Input hanya muncul untuk berkas berkeadaan **Belum diisi**, **Draf**, atau **Perlu diperbaiki**. Isi teks atau unggah PDF (Cover & lembar pengesahan maks. 15 MB, File lengkap maks. 75 MB). Nama dan ukuran PDF yang baru dipilih tampil dengan keterangan **Berkas baru, belum dikirim**; pastikan itu berkas yang benar, lalu klik **Simpan draf** untuk menyimpan sementara atau **Kirim untuk disetujui** untuk mengirim semua berkas yang siap. Sebelum mengirim, semua butir checklist **Sebelum mengirim, pastikan** (revisi selesai, naskah bersih, lembar pengesahan ditandatangani, siap dijilid) wajib dicentang, termasuk saat mengirim ulang. **Simpan draf** tidak memerlukan checklist.
5. Berkas yang sudah **Menunggu persetujuan** atau **Disetujui** terkunci dan tidak bisa ditimpa langsung. Bila ada yang salah dan berkas masih **Menunggu persetujuan**, klik **Tarik kiriman**: berkas kembali menjadi **Draf**, lalu perbaiki dan kirim lagi (checklist dicentang ulang). Setelah diputuskan dosen, berkas tidak bisa ditarik. Gunakan tautan **Lihat**/**Lihat PDF** untuk membukanya. Setiap keputusan menampilkan **nama dosen pemutus** beserta waktu dan alasannya (bila ada). Satu kiriman berkas disebut **Pengiriman ke-n** — kotak merah selalu memuat komentar kiriman terakhir (yang perlu dikerjakan sekarang) beserta waktu kirimnya, sedangkan komentar kiriman sebelumnya ada di **Pengiriman sebelumnya (jumlah)**: satu baris per kiriman lama (tanggal keputusan, nama dosen, cuplikan alasan) yang dapat diketuk untuk membaca komentar lengkapnya. Semua pengiriman tetap tersimpan meskipun berkas dikirim ulang. Halaman tersusun dua kolom: **Informasi naskah** dan **Dokumen final** di kiri, **Progres persetujuan** dan **Sebelum mengirim** di kanan; di layar sempit kedua kolom bertumpuk ke bawah. **Satu keputusan** dosen terkait (pembimbing atau penguji) sudah cukup untuk tiap berkas; setelah diputuskan, berkas tidak lagi menunggu dosen lain dan tidak ada chip **Menunggu** yang tersisa. **Nilai akhir hanya dapat diisi oleh pembimbing**.
6. Di bawah nama setiap PDF tampil waktu unggah dan ukurannya; pastikan itu versi terbaru Anda. Berkas yang **Perlu diperbaiki** cukup diunggah ulang lalu klik **Kirim untuk disetujui**. PDF yang isinya sama persis dengan versi yang pernah ditolak tidak diterima, walaupun namanya diganti; persetujuan berkas lain tidak ikut direset. Berkas versi baru kembali menunggu **satu keputusan** dosen terkait (boleh dosen yang berbeda); riwayat keputusan lama tetap tersimpan.

![Halaman Finalisasi TA: progres persetujuan, nama dosen pemutus, riwayat keputusan, dan isian tiap berkas (1 isi atau unggah, 2 tarik kiriman bila ada yang salah, 3 centang semua pernyataan, 4 kirim untuk disetujui, 5 simpan draf)](../public/images/petunjuk/m11-finalisasi-form.webp)

![Status berkas finalisasi: ada yang disetujui, menunggu persetujuan, dan perlu diperbaiki beserta alasannya](../public/images/petunjuk/m11b-finalisasi-status.webp)

#### Pengingat dosen (H+3 dan manual)

1. **Saat berkas dikirim.** Begitu Anda menekan **Kirim untuk disetujui**, semua dosen terkait program (pembimbing dan penguji, unik) menerima notifikasi aplikasi dan email berisi daftar berkas yang menunggu. Menyimpan draf tidak mengirim notifikasi.
2. **Pengingat manual.** Selama masih ada berkas **Menunggu persetujuan** dan program belum **Selesai**, halaman Finalisasi menampilkan kotak **Ingatkan dosen** dengan tombol **Ingatkan dosen**. Pengingat dikirim lewat aplikasi dan email. Tombol dapat dipakai satu kali setiap 24 jam per program; selama masa tunggu 24 jam tombol nonaktif dan menampilkan waktu pengingat berikutnya. Program **Selesai** tidak menampilkan tombol ini.
3. **Pengingat otomatis (minimal 72 jam / H+3).** Sistem memeriksa setiap jam dan mengirim pengingat otomatis satu kali untuk setiap berkas yang masih **Menunggu persetujuan** setelah minimal 72 jam (H+3) sejak berkas itu dikirim, dikelompokkan per program dan per dosen. Pengingat otomatis tunduk pada **jeda bersama** 24 jam dengan pengingat manual, sehingga tidak ada pengiriman ganda dalam 24 jam. **Pengingat manual** yang dikirim saat usia berkas sudah **≥72 jam** juga memenuhi pengingat otomatis untuk berkas tersebut, sehingga pengingat otomatis tidak dikirim lagi untuk berkas itu.

![Kotak Ingatkan dosen di halaman Finalisasi dengan tombol pengingat dan batas pengiriman berikutnya](../public/images/petunjuk/m11d-ingatkan-dosen.webp)

#### Minta perbaikan setelah berkas disetujui

- Dosen yang menyetujui dapat **menarik persetujuannya**. Berkas kembali **Menunggu persetujuan** dan Anda belum perlu mengirim ulang; tunggu keputusan berikutnya, atau pakai **Tarik kiriman** bila memang ingin memperbaikinya. Bila program sudah **Selesai**, status itu ikut dibatalkan. Anda mendapat notifikasi, dan penarikan tercatat di kartu berkas (persetujuan lalu ditarik) serta di **Pengiriman sebelumnya** bila berkas itu pernah dikirim ulang.
- Dosen terkait lain yang bukan pemberi persetujuan versi berkas itu dapat meminta perbaikan atas berkas **Disetujui** paling lama **satu bulan kalender** dari persetujuan pertama berkas tersebut. Batas ini dihitung per berkas, inklusif sampai detik yang sama, dan **tidak direset** oleh pengiriman ulang maupun persetujuan ulang. Tenggat ditampilkan spesifik beserta jam dan zona waktu aplikasi (misalnya **12 Feb 2026 14:35 WIB**).
- Bila jendela sudah lewat, formulir tidak muncul dan halaman menampilkan pesan **Permintaan revisi kedaluwarsa** beserta tanggal batasnya. Data lama yang tidak memiliki tanggal persetujuan pertama tepercaya tidak membuka jendela permintaan revisi.
- Permintaan perbaikan wajib disertai alasan **5–1000 karakter** (tidak boleh hanya spasi). Sebelum tombol **Minta perbaikan** ditekan, halaman menjelaskan dampaknya: berkas berubah menjadi **Perlu diperbaiki**, berkas lain tetap utuh, dan mahasiswa perlu mengirim versi baru untuk diputuskan ulang.
- Hanya revisi yang **diajukan** yang harus berada di dalam jendela waktu; perbaikan dari mahasiswa dan persetujuan ulang tetap boleh dilakukan sesudahnya.
- Bila program sudah **Selesai** (otomatis maupun ditetapkan manual), permintaan perbaikan otomatis membatalkan status Selesai dan membuat program **kembali aktif** ke tahap **Sidang** (TA) atau **Seminar KP** (KP) dalam aksi yang sama. Dashboard kembali ke tahap penyelesaian, tombol **Kirim untuk disetujui** aktif lagi, dan berkas **Perlu diperbaiki** dapat diperbaiki. Mahasiswa tetap dapat mengakses perbaikan meskipun program sebelumnya ditetapkan Selesai manual tanpa bahan sidang tercatat. Aturan dashboard pra-sidang biasa tidak berubah.
- Mahasiswa menerima satu notifikasi aplikasi dan email berisi nama dosen, nama berkas, alasan, dan tautan. Semua keputusan (pelaku, waktu, alasan) tersimpan permanen per **pengiriman** (lihat **Pengiriman sebelumnya**), termasuk setelah berkas dikirim ulang.

#### Selesai otomatis atau ditetapkan dosen

- Bila semua berkas disetujui, status TA/KP **otomatis Selesai** dan Anda mendapat notifikasi.
- Dosen **pembimbing atau penguji** juga dapat menetapkan status **Selesai** lebih awal, meskipun berkas finalisasi belum semuanya disetujui. Bila berkas belum lengkap, dosen wajib menulis alasan (minimal 5 karakter); bila sudah lengkap, alasan opsional. Dosen yang sama dapat **membatalkan status selesai**, dan Anda mendapat notifikasi untuk keduanya.
- Setelah **Selesai**, kartu utama dashboard menampilkan judul **Selamat! TA Anda selesai** (KP: **Selamat! KP Anda selesai**), keterangan **Ditetapkan selesai oleh ...** atau **Semua berkas finalisasi disetujui dosen terkait** beserta tanggal, **Catatan dosen** bila ada, tombol **Unduh rekap bimbingan (PDF)**, dan tautan **Lihat berkas akhir**. Kartu **Perlu Tindakan** menampilkan **Semua tahap selesai**.
- Halaman **Finalisasi TA** juga menampilkan kotak **Selesai** berisi tanggal, **Ditetapkan oleh ...** atau **Otomatis setelah semua berkas disetujui**, dan catatan dosen. Bila program ditetapkan Selesai lebih awal dan masih ada sisa berkas **Menunggu persetujuan** atau **Perlu diperbaiki**, berkas tersebut ditampilkan dengan status **Diarsipkan** (tidak ditagih dan tidak menunggu keputusan); riwayat keputusan tetap tersimpan. Setelah **Selesai**, halaman tidak menampilkan tombol **Kirim untuk disetujui**, **Simpan draf**, maupun **Ingatkan dosen**; berkas tidak dapat diubah kecuali status Selesai dibuka kembali lewat **Minta perbaikan** dari dosen lain (lihat bagian Minta perbaikan setelah berkas disetujui di atas).

![Kartu dashboard saat TA selesai: penetapan oleh dosen, catatan, tombol Unduh rekap bimbingan (PDF), dan tautan Lihat berkas akhir](../public/images/petunjuk/m11c-kartu-selesai.webp)

> 💡 Mahasiswa pemilik program hanya melihat informasi status selesai (tanpa tombol penetapan/pembatalan). Penetapan dan pembatalan dilakukan pembimbing atau penguji dari halaman detail program maupun **Review Finalisasi**. Mahasiswa menerima notifikasi setiap kali berkas disetujui/ditolak, semua berkas disetujui, permintaan revisi setelah berkas disetujui, atau status Selesai ditetapkan/dibatalkan.

> ⚠️ Tidak semua berkas harus disetujui untuk berstatus Selesai bila pembimbing/penguji menetapkannya dengan alasan. Tanpa penetapan dosen, TA/KP tetap berjalan sampai semua berkas disetujui.

---

### B12. Mengekspor rekap bimbingan

Di kartu **Perjalanan TA** (atau **Perjalanan KP**) pada dashboard, klik **Rekap PDF** atau **Excel** untuk mengunduh rekap seluruh sesi bimbingan, misalnya untuk syarat seminar/sidang. Saat program sudah **Selesai**, tombol **Unduh rekap bimbingan (PDF)** juga tersedia di kartu utama dashboard bersama tautan **Lihat berkas akhir** ([B11](#b11-finalisasi-takp)). Untuk KP, kartu **Perjalanan KP** juga memuat tautan **Logbook Harian** dan **Profil Perusahaan**.

![Tautan Rekap PDF dan Excel di kartu Perjalanan TA](../public/images/petunjuk/m09c-perjalanan.webp)

---

### B13. Khusus Kerja Praktik (KP)

Program KP punya dua menu tambahan di sidebar.

**Logbook Harian** mencatat kegiatan harian di tempat KP, terpisah dari logbook bimbingan.

1. Buka **Logbook Harian** → **+ Tambah Catatan**.
2. Isi **Tanggal**, **Kegiatan**, dan **Kendala**, serta lampirkan hingga **2 foto** kegiatan. Klik **Simpan**.

![Formulir catatan harian KP](../public/images/petunjuk/m13-logbook-harian-form.webp)

![Daftar logbook harian KP](../public/images/petunjuk/m13b-logbook-harian.webp)

**Profil Perusahaan** berisi nama instansi, alamat, **jenis instansi**, **pembimbing lapangan**, dan profil singkat. Klik **Simpan** setelah mengisi.

![Profil perusahaan KP](../public/images/petunjuk/m14-profil-perusahaan.webp)

**Kelompok KP dan dashboard KP.** Anggota kelompok ditampilkan di kartu **Perjalanan KP** pada dashboard. Tambah teman lewat **Profil Akademik → Tambah teman ke kelompok**. Kartu **Langkah Berikutnya** memilih satu aksi utama (misalnya **Buat Sesi**), kartu **Perjalanan KP** menampilkan fase, sesi disetujui, **Ritme**, **Tempat Kerja Praktek**, dan **Anggota Kelompok**, sedangkan kartu **Tim Pembimbing** memuat **Pembimbing Lapangan**.

**Tahap penyelesaian KP.** Setelah Anda mengirim bahan **Seminar KP** (satu-satunya jenis bahan KP), program masuk tahap penyelesaian. Kartu utama dashboard berubah menjadi jalur **Seminar KP → Perbaikan pasca-seminar → Berkas akhir → Persetujuan dosen → Selesai** dengan judul **Seminar KP, lalu penyelesaian KP** (sebelum seminar) atau **Satu tahap lagi: penyelesaian KP** (sesudah seminar), serta label **MENUJU SELESAI · n DARI 4 LANGKAH**. Menu **Finalisasi KP** muncul di sidebar setelah **Kirim Perbaikan**, dan menu **Finalisasi** dosen menampilkan berkas KP. Finalisasi KP hanya berisi **File lengkap (PDF)**; aturan kirim, satu keputusan dosen terkait untuk tiap berkas, Selesai otomatis, serta penetapan/pembatalan Selesai oleh pembimbing/penguji sama dengan TA (lihat [B11](#b11-finalisasi-takp)). Kartu **Perjalanan KP** menampilkan **Fase 3 dari 4: Seminar KP · tahap penyelesaian** dan **Penyelesaian: n dari 4 langkah**.

![Dashboard mahasiswa KP dengan kartu Langkah Berikutnya, Perlu Tindakan, dan Perjalanan KP](../public/images/petunjuk/m14b-dashboard-kp.webp)

---

## C. Dosen

Urutan yang disarankan untuk dosen baru: **C1 → C2 → C3**.

### C1. ★ Lengkapi afiliasi institusi (wajib)

Sebelum afiliasi lengkap, **semua menu dosen terkunci** dan Anda selalu diarahkan ke halaman ini.

1. Buka **Afiliasi Institusi** (otomatis terbuka setelah verifikasi email).
2. Isi **Perguruan Tinggi**, **Fakultas**, **Departemen**, dan **Program Studi**. Semua tingkat wajib diisi. Gunakan nama resmi supaya mahasiswa dapat menemukan Anda.
3. Klik **Simpan Afiliasi**.

![Halaman afiliasi saat belum terisi](../public/images/petunjuk/d01-afiliasi-gate.webp)

![Mengisi afiliasi institusi](../public/images/petunjuk/d01b-afiliasi-isi.webp)

- Mahasiswa hanya dapat memilih dosen dari **perguruan tinggi yang sama**.
- Satu dosen boleh punya lebih dari satu afiliasi; satu ditandai **Utama**.
- Bila prodi Anda sudah **berlangganan**, afiliasi perlu disetujui admin terlebih dahulu sebelum **Workspace Institusi** dapat diakses.

---

### C2. ★ Lengkapi profil dan tautan jadwal bimbingan

1. Klik avatar → **Profil**.
2. Lengkapi bagian-bagian berikut:
   - **Kontak & Komunikasi**: WhatsApp/Telegram. Centang **bimbingan via WhatsApp/Telegram** bila bersedia dihubungi lewat kanal itu.
   - **Tautan Akademik**: Google Scholar, ORCID, SINTA, ResearchGate.
   - **Tautan jadwal bimbingan**: misalnya Google Calendar appointment atau Calendly. Tautan ini muncul di halaman **Jadwalkan Bimbingan** mahasiswa.
3. Klik **Simpan Perubahan**.

![Profil dosen](../public/images/petunjuk/d02-profil-dosen.webp)

---

### C3. ★ Menerima mahasiswa (Persetujuan)

1. Buka **Persetujuan**. Di **Permintaan Menunggu** tampil mahasiswa yang memilih Anda beserta program dan dosen yang dipilihnya.
2. Untuk menyetujui, isi:
   - **Judul TA** (opsional; boleh diisi mahasiswa kemudian) atau **Tempat KP**.
   - **Peran Anda untuk mahasiswa ini**: Pembimbing I/II atau Penguji I/II.
   - **Target Sesi** (default 7) dan **Fase/Milestone** (bisa disesuaikan).
3. Klik **Setujui & Assign**. Atau isi **Alasan Penolakan** lalu klik **Tolak**; alasan akan ditampilkan ke mahasiswa.

![Halaman persetujuan dosen](../public/images/petunjuk/d03-persetujuan.webp)

![Formulir menyetujui mahasiswa](../public/images/petunjuk/d03b-persetujuan-isi.webp)

- **Tambah Mahasiswa Manual**: masukkan email mahasiswa. Mahasiswa tetap perlu verifikasi email dan memilih dosen.
- **Permintaan Penguji**: usulan penguji dari mahasiswa juga diputuskan di halaman ini.
- Permintaan bimbingan (filter **Persetujuan**) dan usulan penguji (filter **Usulan penguji**) juga muncul di kartu **Kotak masuk** dashboard dengan tombol **Putuskan**. Permintaan bimbingan menampilkan tenggat 4 hari sejak diajukan: **Batas** + tanggal, **Batas besok**, atau **Batas hari ini**. Lewat dari tenggat, dashboard dan menu lain dialihkan ke **Persetujuan** sampai permintaan diputuskan.
- Di halaman selain dashboard, banner kuning menampilkan peringatan persetujuan yang belum diputuskan dengan tombol **Keputusan Persetujuan →**.

> ⚠️ Putuskan permintaan **dalam 4 hari**. Lewat dari itu, akses menu lain dibatasi sampai permintaan diputuskan.

---

### C4. Antrean Review dan memutuskan entri

1. Pantau kartu **Kotak masuk** di dashboard (filter **Review**), atau buka menu **Antrean Review** (halaman **Antrean Review Bahan**). Di dashboard, logbook dan revisi tampil paling lama dulu (maksimal 5 baris) dengan tombol **Review**; bila lebih, ada tautan **+n logbook/revisi lainnya di Antrean Review →**. Halaman **Antrean Review** memuat daftar **Logbook & Revisi menunggu** (label **Baru** bila ada aktivitas belum dibaca dan **Draf** bila Anda punya draf keputusan) serta daftar **Bahan Seminar / Sidang belum dibaca**; tautan **Review Cepat →** membuka Quick Review.

![Kotak masuk di dashboard](../public/images/petunjuk/d04b-antrean-dashboard.webp)

2. Dari daftar **Antrean Review**, klik **Tinjau →** (bila membuka dari tombol **Review** di **Kotak masuk**, Anda langsung masuk ke detail entri). Halaman detail dan Quick Review memakai **ruang anotasi PDF layar penuh yang sama** seperti ruang mahasiswa dan viewer "Buka PDF": di halaman detail, halaman peninjauan tampil dulu dan PDF dibuka lewat **Buka PDF** di kepala halaman; di Quick Review ruang terbuka otomatis saat halaman dimuat; tanpa sidebar global, dengan bilah atas tunggal 56 px, area PDF netral, kapsul alat PDF mengambang di bawah tengah, dan panel catatan di kanan.
   - Bilah atas: **Kembali ke peninjauan**, nama berkas + baris kecil status/versi (di ponsel: nama berkas + baris versi, ringkasan status disembunyikan secara visual namun tetap tersedia lewat aria), ringkasan server (mis. **2 dari 2 ditanggapi** untuk kiriman baru; kiriman lama yang sudah berstatus dapat menampilkan **· n Sudah · n Sebagian · n Belum**; untuk logbook baru: **n catatan**), tombol panel **Catatan (n)**, dan menu **⋯** (**Bandingkan dengan versi lama** bila tersedia, **Unduh PDF bertanda**, **Layar penuh**, **Tema terang/gelap**, **Pintasan papan ketik**). Di layar lebar panel **langsung terbuka** saat ruang dibuka — tab **Tanggapan** bila ada kartu, selain itu **Catatan**; tombol panel **Catatan (n)** membuka/menutupnya (di ponsel panel tetap tertutup sampai dibuka dan menjadi bottom sheet), tutup dengan **×** atau **Esc**. Menekan **Kembali ke peninjauan** hanya menutup ruang tanpa mengirim penilaian atau keputusan; halaman detail menampilkan tombol **Setujui**, **Minta Revisi**, dan **Buka PDF** di kepala halaman (di ponsel, dua tombol keputusan menempel di bawah layar); **Arsipkan** ada di menu **⋯**. Di Quick Review, tombolnya ada di bilah **Keputusan Peninjauan** dan ruang dibuka lagi lewat **Buka Ruang Anotasi**.
   - **Kapsul alat PDF mengambang** di bawah tengah area PDF: navigasi halaman, zoom (**Pas lebar**/**Halaman penuh**/persen, **−**/**+**), mode **Teks**/**Area** (radiogroup), dan cari (**Ctrl+F**). Saat **Bandingkan** aktif (dari menu **⋯**), kapsul menampilkan **Versi lama**/**Versi baru** (satu versi di ponsel), **Tandai lama**, **Sinkron**, **Kunci pasangan ini** atau input halaman **baru ↔ lama** + **Kunci**, serta **Buka** untuk melepas kunci; label **Terkunci: a ↔ b** (dan **longgar** bila pengikut mentok) menunjukkan pasangan halaman aktif.
   - Panel memiliki dua tab: **Catatan** dan **Tanggapan** (dengan jumlah kartu tanggapan). Tab **Tanggapan** menjadi tab awal bila ada kartu; tanpa kartu (logbook baru), tab awal **Catatan**. Tab **Tanggapan** menampilkan kartu berisi komentar dosen, jawaban mahasiswa di bawahnya dalam utas (balasan panjang dilipat dengan tautan **n balasan lain**), serta aksi ikon di kaki utas: **Selesai**, **Balas** (berubah menjadi **Ubah balasan** bila sudah masuk revisi), dan menu **⋯** (**Aksi lain**: **Tinjau nanti**, **Simpan sebagai catatan**) — nama aksi tampil sebagai tooltip saat disorot atau difokuskan. Ikon **Selesai** menilai tanggapan sebagai diterima dan **Balas** mengirim balasan sebagai permintaan revisi; keduanya tersimpan ke server dan dapat diurungkan lewat pemberitahuan **Urungkan**. Ikon pin **Lihat di PDF** di baris tanggal (format DD/MM) menggulir PDF ke lokasi jawaban atau permintaan; di ponsel panel ditutup agar PDF terlihat. Klik penanda atau sorotan di PDF membuka tab **Tanggapan** pada kartu terkait, atau tab **Catatan** untuk komentar lain. **Alt+←/→** berpindah antarkartu menurut urutan daftar saat tidak mengetik; kartu terakhir diingat per akun, entri, dan versi. **T**/**A** mengganti mode, **Esc** menutup panel. Tab **Catatan** menampilkan daftar catatan ringkas dengan nomor penanda yang sama dengan penanda di PDF, termasuk status **Catatan saja** / **Masuk permintaan revisi** untuk catatan milik Anda.
   - **Versi lama** menampilkan dokumen versi sebelumnya **hanya baca** (label *Versi lama · hanya baca*); **Versi baru** kembali ke dokumen aktif dengan izin edit/tandai sesuai keadaan entri. Saat **Bandingkan** aktif di desktop, kedua dokumen tampil berdampingan dan tiap panel diarahkan ke lokasi bukti milik versinya sendiri saat kartu dipilih atau dipilih ulang (mis. lama 12 ↔ baru 16); di ponsel hanya versi yang dipilih yang tampil dan berpindah versi membawa kembali ke bukti terkait. Sorotan tidak pernah dipinjam dari dokumen versi lain: bukti yang tautannya usang/hilang disebut alasannya dan teks tersimpan tetap ditampilkan.
   - Area utama: PDF utama (dua panel saat **Bandingkan**) dengan ruang bawah agar halaman terakhir bebas dari kapsul. Tidak ada footer: daftar pintasan ada di dialog **Pintasan papan ketik** dari menu **⋯** (atau tombol **?**). Di tab **Catatan**, aksi setiap komentar: **Beri tanggapan**, **Tandai sebagai ditinjau** (atau **Buka kembali**), **Ubah**, **Hapus**; **Tandai sebagai ditinjau** hanya mengubah status diskusi catatan (dapat dibuka kembali), bukan menyetujui dokumen. Draf balasan yang sedang diketik (termasuk kotak yang sudah ditutup) tetap tersimpan saat panel atau ruang ditutup dan dihitung sebagai balasan belum terkirim.

![Ruang anotasi penuh peninjauan dosen dengan panel Tanggapan](../public/images/petunjuk/d05b-review-detail.webp)

3. Di tab **Tanggapan**, baca komentar dosen dan jawaban mahasiswa pada tiap kartu, lalu tekan ikon **Selesai** (setara Terima) atau ikon **Balas** dan tulis balasan (Enter mengirim, Shift+Enter baris baru). Balasan masuk permintaan revisi dan tampil sebagai **Balasan tersimpan** di kartu; pilih **Aksi lain → Tinjau nanti** untuk menunda atau **Simpan sebagai catatan** untuk catatan informatif. Penilaian ini adalah draf internal Anda: belum keputusan akhir, tidak menerbitkan tugas, dan tidak mengubah status entri. Bila kartu tidak tertaut ke PDF, nilai lewat **Setujui** atau **Minta Revisi**. Panel kaki menampilkan status dan tombol lanjut **Lanjut ke Setujui** atau **Lanjut ke Minta Revisi (n)** sesuai jumlah permintaan resmi server; tombol ini bekerja langsung dari ruang terbuka tanpa perlu menutupnya.
4. Tombol keputusan di halaman detail, bilah **Keputusan Peninjauan** di Quick Review, dan tombol lanjut di ruang mengikuti keadaan server:
   - **Setujui** dapat langsung diklik bila semua tanggapan sudah diterima (atau belum ada tanggapan).
   - Bila ada permintaan belum ditinjau atau **Tinjau nanti**, muncul dialog **Konfirmasi Persetujuan** yang menyebut teks komentar tiap permintaan; klik **Ya, setujui tanpa meninjau n permintaan** untuk menyetujui tanpa menandai permintaan tersebut diterima satu per satu.
   - Bila ada permintaan berstatus **Perlu perbaikan** pada putaran aktif, persetujuan diblokir: dialog **Persetujuan Diblokir** menyebut teks komentar tiap penahan (bila penahan milik dosen lain ditandai **Diminta oleh dosen lain**). Tombol **Lihat di PDF**/aksi lihat membuka tab **Tanggapan** pada kartu terkait atau tab **Catatan** pada catatan PDF aktif; sisa penilaian sendiri dari komentar yang sudah dihapus menyediakan **Batalkan permintaan ini** untuk menghapus penilaian tersebut. Tersedia juga **Minta Revisi** dan **Tutup**. Penilaian **Perlu perbaikan** milik reviewer lain juga menghalangi persetujuan tanpa membuka isi draf pribadinya.
   - **Minta Revisi**: tulis **Pesan untuk mahasiswa (wajib, min. 20 huruf)**. **Susun dari balasan** merangkum tanggapan berstatus Perlu perbaikan/Catatan milik Anda beserta balasannya. **Simpan Draf**/**Buang Draf** menyimpan atau membuang draf pesan; **Template** memilih template tersimpan, dan **Simpan sebagai Template** menyimpan pesan baru. Hanya tanggapan **Perlu perbaikan** (menjadi kewajiban) dan **Catatan** (informatif) milik Anda yang diterbitkan; **Tinjau nanti** tidak diterbitkan. Bila tidak ada tanggapan ditandai, pesan umum dikirim ke mahasiswa. Klik **Kirim Permintaan Revisi**.
   - **Arsipkan**: alasan opsional; arsip bukan persetujuan.
   - Bila masih ada balasan atau catatan panel yang belum terkirim, muncul dialog **Balasan belum dikirim** yang menyebut teks komentar kartunya; pilih **Batal** (ketikan dan balasan tetap ada) atau **Tetap lanjutkan tanpa menyimpan**. Penjagaan permintaan baru dari anotasi, pesan revisi, dan alasan arsip tetap berlaku seperti sebelumnya.

![Bilah keputusan saat semua tanggapan sudah diterima (siap disetujui)](../public/images/petunjuk/d05e-siap-setujui.webp)

5. **Aksi massal di Antrean Review.** Centang beberapa entri (**Pilih semua** tersedia), lalu pilih **Setujui**, **Minta Revisi** (isi pesan revisi minimal 20 huruf), atau **Arsipkan** (alasan opsional). Ringkasan di atas daftar menampilkan klasifikasi server untuk entri terpilih: **n siap · n perlu konfirmasi · n terblokir · n dilewati**. Sebelum dikirim, dialog menjelaskan entri yang terdampak:
   - **siap** diproses langsung;
   - **perlu konfirmasi** (masih ada permintaan belum ditinjau) disebut satu per satu dan hanya ikut diproses setelah Anda mengonfirmasi;
   - **terblokir** (ada permintaan Perlu perbaikan pada putaran aktif) tidak ikut diproses **untuk aksi Setujui**, tetapi tetap ikut diproses untuk **Minta Revisi** atau **Arsipkan** (blokir persetujuan bukan blokir semua tindakan); **dilewati** (sudah diproses/bukan kewenangan Anda) tidak ikut diproses untuk aksi apa pun. Dialog menyebut alasan per entri sebelum dikirim.
   Hasil per entri ditampilkan setelah aksi selesai.

![Antrean Review Bahan dengan ringkasan klasifikasi aksi massal](../public/images/petunjuk/d04-antrean-review.webp)

![Dialog konfirmasi per entri untuk aksi massal](../public/images/petunjuk/d04c-antrean-konfirmasi.webp)

![Dialog Minta Revisi massal](../public/images/petunjuk/d04d-antrean-revisi-massal.webp)

![Bilah Keputusan Peninjauan dengan Setujui, Minta Revisi, dan Arsipkan](../public/images/petunjuk/d05-keputusan-review.webp)

![Dialog persetujuan diblokir dengan daftar permintaan terkait](../public/images/petunjuk/d05d-blokir-persetujuan.webp)

![Dialog Konfirmasi Persetujuan untuk permintaan yang belum ditinjau](../public/images/petunjuk/d05c-konfirmasi-persetujuan.webp)

---

### C5. Memberi anotasi pada PDF

1. Di halaman detail entri, klik **Buka PDF** untuk membuka ruang anotasi penuh. Kartu **Berkas** membuka berkas aslinya di tab browser. Untuk entri yang sudah diputuskan, **Buka PDF** membuka **viewer mandiri** dengan panel komentar lengkap. Viewer mandiri memakai shell yang sama (bilah atas tunggal, kapsul alat PDF mengambang, panel di kanan). Di ruang peninjauan, Anda juga dapat langsung memilih mode **Teks**/**Area** di kapsul untuk membuat anotasi; setelah tersimpan, anotasi ditawarkan sebagai **Permintaan baru dari anotasi Anda**.
2. Pilih mode **Teks** (blok teks) atau **Area** (tarik kotak pada gambar/tabel), lalu tulis komentar. Di viewer mandiri, kontrol navigasi/zoom/cari berada di kapsul mengambang yang sama seperti ruang anotasi.
3. Komentar tampil di panel **Catatan** dan bisa difilter per status (**Baru**, **Dibalas**, **Ditinjau** — status diskusi, bukan persetujuan dokumen). Di ruang peninjauan, panel sudah terbuka di layar lebar pada tab **Tanggapan** (bila ada kartu; selain itu **Catatan**) untuk melihat kartu tanggapan dan menilainya, atau tab **Catatan** untuk komentar PDF — di ponsel buka lewat tombol **Catatan (n)**. Aksi pada setiap komentar: **Beri tanggapan**, **Tandai sebagai ditinjau** (atau **Buka kembali**), **Ubah**, **Hapus** (aksi sunting/hapus ada di menu **⋯** kartu). Komentar baru Anda dapat disimpan sebagai **Catatan saja** atau diatur penilaiannya lewat **Atur penilaian**.
4. Berkas **Draf** (utama) dan **Catatan** (catatan perbaikan, bila ada) ditukar lewat menu **⋯**; **Unduh PDF bertanda** mengunduh PDF beserta tanda/anotasinya dari menu **⋯**.

![Viewer anotasi PDF dosen dengan shell seragam, kapsul mengambang, dan panel Catatan](../public/images/petunjuk/d06-pdf-anotasi-dosen.webp)

> 💡 Di ruang kerja peninjauan, anotasi baru yang Anda buat pada PDF langsung ditawarkan sebagai **Permintaan baru dari anotasi Anda**: pilih **Perlu perbaikan** atau **Catatan (informatif)**, tulis **Catatan / instruksi (wajib)**, lalu klik **Simpan permintaan**. Permintaan itu masuk ke daftar tanggapan dan dapat dinilai seperti kartu lain; pilihan **Catatan saja** menyimpannya sebagai catatan informatif.
>
> 💡 Setelah memberi balasan pada kartu tanggapan, gunakan **Minta Revisi** dan **Susun dari balasan** ([C4](#c4-antrean-review-dan-memutuskan-entri)) agar pesan revisi tersusun otomatis dari balasan Anda.

---

### C6. Quick Review

Untuk antrean panjang, klik **Mulai Quick Review** di kartu **Kotak masuk** dashboard (tombol ini muncul bila ada logbook atau revisi yang menunggu), atau buka menu **Quick Review**. Antrean ditampilkan satu per satu (misalnya **"1 dari 5"**, dengan tombol **← Sebelumnya** dan **Berikutnya →**) memakai **ruang anotasi PDF layar penuh yang sama** dengan halaman detail: ruang terbuka otomatis, panel bertab **Catatan**/**Tanggapan (n)** langsung terbuka di layar lebar pada tab **Tanggapan (n)** bila ada kartu (di ponsel tertutup sampai dibuka), PDF, dan bilah **Keputusan Peninjauan** di halaman antrean setelah menekan **Kembali ke peninjauan**. Entri dengan draf keputusan ditandai badge **Draf**.

1. Periksa entri aktif di ruang anotasi; di layar lebar panel **Tanggapan (n)** sudah terbuka — tandai ikon **Selesai** atau **Balas** pada kartu bila perlu (sama seperti [C4](#c4-antrean-review-dan-memutuskan-entri)); tekan **Kembali ke peninjauan** untuk kembali ke bilah keputusan tanpa mengirim apa pun.
2. Pilih keputusan di bilah **Keputusan Peninjauan**:
   - **Simpan & Berikutnya** (tombol **Setujui** berlabel **Simpan & Berikutnya** saat masih ada item berikutnya di antrean; `aria-label`/`title` menjelaskan "Setujui entri ini dan lanjut ke berikutnya") menyetujui lalu pindah otomatis ke item berikutnya — perpindahan hanya terjadi setelah keputusan berhasil tersimpan. Bila tidak ada berikutnya, tombol menjadi **Selesai**.
   - **Minta Revisi** membuka dialog pesan revisi dengan **Template**, **Simpan Draf**/**Buang Draf**, **Susun dari balasan**, dan **Kirim Permintaan Revisi**.
   - **Arsipkan** mengarsipkan entri aktif.
3. Bila ada item berikutnya, kartu **Berikutnya dalam antrean** menampilkan nama mahasiswa, jenis entri, topik, status, dan tombol **Buka →**. Jika keputusan gagal (misalnya entri sudah diproses dosen lain), Anda tetap di item yang sama dan pesan kesalahannya ditampilkan.
4. **Balasan belum terkirim saat pindah antrean.** Bila Anda menulis balasan panel (termasuk kotak yang sudah ditutup), permintaan baru dari anotasi, pesan revisi, atau alasan arsip yang belum disimpan lalu menekan **← Sebelumnya**, **Berikutnya →**, atau tautan antrean lain, muncul dialog **Draf Belum Tersimpan** yang menyebut teks komentar dan data yang akan hilang. Pilih **Batal, kembali mengedit** untuk tetap di item ini tanpa kehilangan isian, URL, dan posisi; atau **Lanjut tanpa menyimpan** untuk pindah ke tujuan yang dipilih tanpa menulis/menyetujui apa pun. Tanpa perubahan, navigasi berjalan biasa. Menutup/memuat ulang tab saat ada perubahan juga memicu peringatan browser. Setelah **Simpan Draf** berhasil, perubahan baru setelahnya kembali dianggap belum tersimpan sampai disimpan lagi.

![Quick Review memakai ruang anotasi penuh yang sama](../public/images/petunjuk/d07-quick-review.webp)

![Dialog Minta Revisi di Quick Review dengan template dan draf](../public/images/petunjuk/d07b-quick-revisi-dialog.webp)

![Dialog Draf Belum Tersimpan saat berpindah item Quick Review](../public/images/petunjuk/d07c-draf-belum-tersimpan.webp)

---

### C7. Mereview revisi (termasuk sebagai penguji)

- Revisi tampil di antrean dengan label **Revisi** dan keterangan **Menjawab Sesi N**.
- Halaman peninjauan revisi memakai **ruang anotasi PDF layar penuh** yang sama dengan [C4](#c4-antrean-review-dan-memutuskan-entri): ruang dibuka lewat **Buka PDF** di halaman detail, dengan bilah atas tunggal, tombol panel **Catatan (n)**, kapsul alat PDF mengambang, panel bertab **Catatan**/**Tanggapan** yang langsung terbuka di layar lebar pada tab **Tanggapan** (tanpa kartu: **Catatan**) dan dapat ditutup/dibuka, dan **Kembali ke peninjauan** menampilkan tombol keputusan di halaman belakang tanpa mengirim penilaian:
  - ringkasan mengikuti verifikasi Anda, misalnya **2 dari 2 ditanggapi · 1 diterima dosen**; pada kiriman lama yang sudah memiliki status tersimpan, ringkasan juga dapat menampilkan klaim **Sudah/Sebagian/Belum**;
  - tiap kartu **Tanggapan** menampilkan komentar dosen (**hal. asal**), jawaban mahasiswa beserta teks dan halamannya dalam utas, ikon pin **Lihat di PDF**, serta aksi ikon di kaki utas: **Selesai**, **Balas**, dan menu **⋯** **Aksi lain** (**Tinjau nanti**, **Simpan sebagai catatan**) dengan tooltip; tab **Catatan** tetap menampilkan seluruh catatan PDF dengan status **Catatan saja**/**Masuk permintaan revisi**;
  - **Bandingkan dengan versi lama** (di menu **⋯**, bila ada versi sebelumnya) menampilkan **Versi lama (hanya baca)** dan **Versi baru** berdampingan di desktop; di ponsel tampil satu versi dengan tombol **Versi lama**/**Versi baru**. Kapsul perbandingan menyediakan **Tandai lama** (tampilkan/sembunyikan sorotan lama), **Sinkron** (gulir dua arah; label **longgar** muncul bila panel pengikut mentok), **Kunci pasangan ini** atau input halaman **baru ↔ lama** lalu **Kunci**, serta **Buka** untuk melepas kunci. Untuk tanggapan aktif, keterangan **Arah tiap versi untuk tanggapan aktif** menunjukkan halaman dan versi berkas masing-masing — bukti lama pada dokumen sumbernya dan tanggapan pada dokumen revisi. Saat kartu dipilih/dipilih ulang, diganti ukuran jendela, atau kembali dari tampilan satu versi, tiap panel yang terlihat digulir ke bukti milik versinya sendiri setelah dokumen siap. Bila lokasi lama tidak tersedia atau berasal dari versi lain, aplikasi menyebut alasannya dan tetap menampilkan teks tersimpan tanpa memindahkan sorotan ke dokumen kini;
  - tabel **Anotasi PDF sesi #N** (legal/legacy) tetap tersedia untuk membaca seluruh komentar PDF putaran sebelumnya; gunakan **Kembali ke peninjauan → Buka PDF** untuk viewer mandiri dengan panel komentar lengkap.
- Verifikasi tanggapan dengan **Selesai** (Terima) atau **Balas** (Perlu perbaikan) dan menu **Tinjau nanti**/**Simpan sebagai catatan**. **Selesai** tidak menutup tanggapan lain; **Balas** pada kartu yang sama menerbitkan permintaan lanjutan saat Anda memilih **Minta Revisi**. **Tinjau nanti** tidak menjadi tugas mahasiswa.
- **Minta Revisi** hanya menerbitkan balasan berstatus **Perlu perbaikan**/**Catatan** milik Anda; tanggapan yang sudah **Selesai** (Terima) tidak diminta ulang dan riwayatnya tetap dapat dibaca.
- Bila mahasiswa memilih Anda (sebagai **penguji**) sebagai penerima revisi, entri itu masuk ke antrean Anda dengan alur yang sama. Pembimbing tetap mendapat notifikasi.

![Ruang peninjauan revisi mahasiswa dengan Bandingkan dua versi berdampingan](../public/images/petunjuk/d08-review-revisi.webp)

![Ruang peninjauan seluler: Bandingkan menampilkan satu versi dengan tombol Versi lama/baru](../public/images/petunjuk/d05e-review-seluler.webp)

---

### C8. Memantau mahasiswa (Mahasiswa Saya dan Mahasiswa aktif)

1. **Mahasiswa Saya** menampilkan semua mahasiswa yang Anda bimbing atau uji.
   - Filter: program, fase, status, dan peran.
   - Tampilan bisa **Daftar** atau **Kelompokkan per Fase**.
   - **Fase** bisa diubah langsung dari baris mahasiswa (pilih fase → **Simpan**). Saat memilih fase akhir **Selesai**, muncul kolom **Alasan menetapkan selesai**: alasan **wajib** (minimal 5 karakter) bila berkas finalisasi TA belum semuanya disetujui, dan **opsional** bila sudah lengkap. Aturan yang sama berlaku untuk pengubah fase di halaman Detail Mahasiswa.

![Daftar Mahasiswa Saya dengan pengubah fase per baris; memilih fase Selesai menampilkan kolom alasan menetapkan selesai](../public/images/petunjuk/d09-mahasiswa-saya.webp)

2. Klik **Lihat** untuk membuka **Detail Mahasiswa**. Halaman ini memuat kontak, progres, fase, achievement, statistik, timeline, dan tombol **Chat**, **Workspace**, serta **Rekap PDF**. Pembimbing juga dapat **mengganti dosen penguji** dari sini.

   Untuk program pada tahap penyelesaian (setelah bahan sidang/Seminar KP dikirim) atau yang sudah **Selesai**, tersedia panel **Status penyelesaian**:
   - ringkasan **n dari N berkas disetujui** dan tautan **Lihat berkas finalisasi →** (untuk pembimbing dan penguji);
   - textarea **Alasan menetapkan selesai** (wajib bila berkas belum semuanya disetujui, opsional bila sudah lengkap) dan tombol **Tetapkan selesai**;
   - bila sudah selesai: **Selesai sejak [tanggal]**, **Selesai ditetapkan oleh [nama]** atau **Selesai otomatis setelah semua berkas finalisasi disetujui**, **Catatan: ...**, textarea **Catatan pembatalan (opsional)**, dan tombol **Batalkan status selesai**.

   Pembimbing (P1/P2) maupun penguji (1/2) dapat menetapkan atau membatalkan status **Selesai**; siapa, kapan, dan alasannya tercatat, dan mahasiswa mendapat notifikasi. Mahasiswa pemilik program hanya melihat informasi selesai secara hanya-baca.

![Detail mahasiswa dengan panel Status penyelesaian](../public/images/petunjuk/d09b-detail-mahasiswa.webp)

![Panel Status penyelesaian: ringkasan berkas disetujui, alasan menetapkan selesai, tombol Tetapkan selesai](../public/images/petunjuk/d09d-status-penyelesaian.webp)

![Panel Status penyelesaian saat sudah selesai: Selesai sejak tanggal, penetap, catatan, catatan pembatalan, tombol Batalkan status selesai](../public/images/petunjuk/d09e-status-selesai.webp)

3. Di dashboard, kartu **Mahasiswa aktif** merangkum program berstatus aktif tempat Anda menjadi pembimbing atau penguji (program lulus, nonaktif, atau menunggu ada di **Mahasiswa Saya**).
   - Filter: **Semua**, **Menunggu Anda**, **Perlu perhatian**, **Belum ada bimbingan**.
   - Kolom: **Mahasiswa** (klik nama → detail, beserta NIM), **Program · fase** (dengan batang fase), **Sesi** (disetujui/target), **Bimbingan terakhir**, **Menunggu Anda** (jenis dari kotak masuk), dan **Peran Anda** (**Pembimbing 1**, **Pembimbing 2**, **Penguji 1**, **Penguji 2**). Di ponsel tabel tampil sebagai kartu.
   - **Bimbingan terakhir** menampilkan "x hari lalu · biasanya tiap y hari" dan label ritme: **Teratur** (< 15 hari), **Mulai jarang** (15–40 hari), **Lama tidak bimbingan** (> 40 hari), atau **Belum ada bimbingan** (belum ada sesi bertanggal, misalnya baru disetujui). **Perlu perhatian** = **Mulai jarang** + **Lama tidak bimbingan**.
   - Urutan: yang **Menunggu Anda** dulu, lalu **Lama tidak bimbingan**, **Mulai jarang**, **Belum ada bimbingan**, dan **Teratur**.
   - Kolom **Menunggu Anda** memakai sumber data yang sama dengan **Kotak masuk** dashboard, termasuk **Finalisasi** (berkas menunggu persetujuan Anda) dan **Hasil sidang** (sidang sudah lewat tetapi hasil belum dicatat); angkanya selalu cocok dengan kotak masuk.
   - Tautan **Tambah mahasiswa** membuka **Persetujuan** (ada formulir **Tambah Mahasiswa Manual**); **Kelola di Mahasiswa Saya →** membuka daftar lengkap.

![Mahasiswa aktif di dashboard](../public/images/petunjuk/d09c-mahasiswa-aktif.webp)

**Kotak masuk dosen.** Di dashboard, **Kotak masuk** memuat dua jenis tambahan di samping item lama:

- **Finalisasi: {nama mahasiswa}** — keterangan "n berkas menunggu persetujuan Anda · dikirim {tanggal}", tombol **Periksa** menuju **Review Finalisasi** di bagian mahasiswa tersebut ([C13](#c13-menyetujui-finalisasi)).
- **Catat hasil sidang: {nama}** — keterangan "Sidang {tanggal} · sudah lewat n hari, hasil belum dicatat", tombol **Catat** menuju formulir [C12](#c12-riwayat-sidang-dan-penilaian) yang sudah terisi data sidang.

Keduanya menambah hitungan **Kotak masuk** dan kolom **Menunggu Anda** di tabel Mahasiswa aktif. Tampilan dan filter kotak masuk dirinci di [A3](#a3-mengenal-dashboard-dan-sidebar).

---

### C9. Riwayat bimbingan dan ekspor

**Riwayat Bimbingan** memuat seluruh logbook dan revisi mahasiswa Anda. Halaman ini dilengkapi ringkasan jumlah, pencarian, serta filter jenis, status, mahasiswa, dan rentang tanggal. Rekap bimbingan per mahasiswa dapat diunduh lewat tombol **Rekap PDF** di **Detail Mahasiswa**.

![Riwayat bimbingan](../public/images/petunjuk/d10-riwayat-bimbingan.webp)

---

### C10. Membuat pengumuman

1. Buka **Pengumuman** → **+ Buat Pengumuman**.
2. Isi **Judul** dan **Isi Pengumuman**, lalu pilih target: **Semua mahasiswa bimbingan** atau **Pilih manual per mahasiswa**.
3. Klik **Kirim Pengumuman**.

![Membuat pengumuman](../public/images/petunjuk/d11-pengumuman-buat.webp)

4. Di daftar pengumuman terlihat jumlah **Terkirim** dan **Sudah baca**. Klik **Lihat Detail** untuk laporan per mahasiswa, atau **Ingatkan yang belum baca**.

![Daftar pengumuman dosen](../public/images/petunjuk/d11b-pengumuman-daftar.webp)

![Laporan baca pengumuman](../public/images/petunjuk/d11c-pengumuman-laporan.webp)

---

### C11. Agenda seminar/sidang dan bahan mahasiswa

1. Kartu **Agenda 30 hari** di dashboard menampilkan maksimal 4 seminar/sidang mahasiswa yang Anda bimbing atau uji dalam 30 hari ke depan (jadwal hari ini yang jamnya belum lewat ikut). Setiap baris berlabel **Hari ini**, **Besok**, atau **n hari lagi**. Klik **Semua agenda →** untuk daftar lengkap, atau **Catat hasil sidang** untuk mencatat hasilnya ([C12](#c12-riwayat-sidang-dan-penilaian)). Bahan seminar/sidang yang belum dibaca juga muncul di kartu **Kotak masuk** dashboard (filter **Bahan seminar**, maksimal 3) dengan tombol **Baca bahan**.
2. **Agenda Seminar/Sidang** menampilkan jadwal seminar mahasiswa yang Anda bimbing/uji, diurutkan dari yang terdekat. Ada tab **Akan Datang** dan **Riwayat**, serta filter peran dan jenis.

![Agenda seminar/sidang](../public/images/petunjuk/d12-agenda-seminar.webp)

3. Klik **Lihat Bahan** untuk membuka detail. Di halaman ini Anda dapat:
   - **Buka PDF** atau **Download** surat undangan dan materi;
   - **Balas via Chat**;
   - mengisi **Catatan Hardcopy** (misalnya batas penyerahan cetakan);
   - mengoreksi **Jenis Bahan** bila mahasiswa salah memilih (fase ikut disesuaikan).
4. Setelah seminar berlangsung, klik **Catat Hasil Sidang / Seminar** ([C12](#c12-riwayat-sidang-dan-penilaian)).

![Detail bahan seminar](../public/images/petunjuk/d12b-detail-bahan.webp)

---

### C12. Riwayat sidang dan penilaian

1. Buka **Riwayat Sidang** (atau tautan **Catat hasil sidang** di kartu **Agenda 30 hari** dashboard, atau tombol **Catat** pada baris **Catat hasil sidang: ...** di **Kotak masuk**). Bila dibuka dari kotak masuk, formulir sudah terisi mahasiswa, jenis **Sidang Akhir**, dan tanggal dari bahan sidang dengan keterangan **Dari bahan seminar: ...**.
2. Di **Catat Riwayat Sidang / Seminar**, isi:
   - **Mahasiswa bimbingan**, atau ketik nama mahasiswa **di luar sistem**;
   - **Jenis**, **Tanggal**, dan **Hasil** (Lulus / Lulus + Revisi / Mengulang);
   - **Penguji**, serta nama **pembimbing** mahasiswa yang diuji (maks. 3).
3. Klik **Simpan Riwayat**.

![Formulir catat riwayat sidang terisi otomatis dari bahan seminar](../public/images/petunjuk/d13-catat-sidang.webp)

4. Bagian **Nilai yang perlu Anda isi** menampilkan sidang yang menunggu nilai Anda (0–100). Nilai yang belum diisi juga muncul di kartu **Kotak masuk** dashboard (filter **Nilai sidang**) dengan tombol **Isi nilai** yang langsung menuju bagian ini.
5. Gunakan **Export PDF** untuk mengunduh riwayat menguji (misalnya untuk BKD).

![Riwayat sidang dan nilai](../public/images/petunjuk/d13b-riwayat-sidang.webp)

---

### C13. Menyetujui finalisasi

Halaman **Review Finalisasi** dapat dibuka oleh semua dosen terkait program — pembimbing 1/2 maupun penguji 1/2 — lewat menu **Finalisasi** di sidebar, badge angkanya, atau tautan **Lihat berkas finalisasi →** pada panel **Status penyelesaian** di Detail Mahasiswa.

1. Menu **Finalisasi** di sidebar (badge angka = jumlah mahasiswa yang berkas finalisasinya menunggu persetujuan Anda) dan baris **Finalisasi: ...** di **Kotak masuk** (tombol **Periksa**) membuka **Review Finalisasi**. Halaman ini menampilkan daftar mahasiswa dalam kelompok **Perlu keputusan**, **Di mahasiswa**, dan **Selesai** beserta lembar kerja mahasiswa yang dipilih, lengkap dengan progres **n dari N berkas disetujui** dan jumlah berkas yang menunggu keputusan Anda.
2. Setiap item (Abstrak, Kata kunci, Cover & lembar pengesahan, File lengkap; KP hanya File lengkap) menampilkan chip keadaan, isi teks dan PDF yang tampil langsung di tab berkas, **Buka PDF di tab baru** untuk layar penuh, **nama dosen pemutus** beserta waktu keputusan, alasan bila ditolak/diminta revisi, dan **Riwayat keputusan** ringkas yang permanen. Berkas yang belum dikirim (masih draf) tidak dapat dibuka dosen. Chip **Menunggu** hanya muncul selama berkas belum diputuskan; setelah satu keputusan diambil, berkas tidak lagi menunggu dosen lain dan chip pending lama tidak ditampilkan.
   Baris **Mahasiswa menyatakan siap dijilid** menampilkan kapan mahasiswa terakhir mencentang checklist siap dijilid saat mengirim berkas. Kiriman sebelum fitur ini ada tidak memiliki baris tersebut.
3. Untuk item yang menunggu keputusan Anda:
   - klik **Setujui**, atau
   - klik **Minta perbaikan**, tulis alasan perbaikan (wajib 5–1000 karakter), lalu klik **Kirim permintaan perbaikan**;
   - **Setujui semua yang menunggu (n)** menyetujui sekaligus semua item yang menunggu Anda pada lembar kerja mahasiswa itu.

   Selama belum Anda putuskan, mahasiswa dapat menarik kirimannya untuk diperbaiki; Anda mendapat notifikasi aplikasi dan berkas itu tidak lagi menunggu Anda sampai dikirim ulang. Bila berkas diganti saat halaman Anda masih terbuka, keputusan ditolak dan Anda diminta memeriksa versi terbarunya.
4. **Satu keputusan cukup.** Item menjadi final (**Disetujui**) setelah **satu** keputusan dosen terkait (pembimbing atau penguji) — bukan menunggu semua pembimbing. Penolakan mewajibkan mahasiswa mengirim versi baru; versi baru kembali menunggu satu keputusan dosen terkait (boleh dosen berbeda) dan riwayat keputusan lama tetap tersimpan. Saat program sudah **Selesai**, sisa berkas submitted/rejected ditampilkan sebagai **Diarsipkan** dan tidak ditagih; form keputusan untuk sisa berkas tersebut disembunyikan.
5. Untuk item **Disetujui** milik dosen lain, tersedia tombol **Minta perbaikan** hanya bila Anda dosen terkait yang bukan pemberi persetujuan versi itu dan masih dalam **satu bulan kalender** sejak persetujuan pertama item. Formulir menampilkan tenggat spesifik (tanggal, jam, dan zona waktu), penjelasan dampak sebelum tombol, serta alasan wajib **5–1000 karakter**. Bila jendela sudah lewat, formulir tidak muncul dan tampil pesan **Permintaan revisi kedaluwarsa** beserta tanggal batasnya; data lama tanpa tanggal persetujuan pertama tidak membuka jendela. Batas kalender **tidak direset** oleh pengiriman ulang maupun persetujuan ulang. Bila program sudah Selesai, **Minta perbaikan** membatalkan status Selesai dan mengembalikan program ke tahap Sidang (TA)/Seminar KP (KP); berkas lain tetap utuh. Untuk item yang **Anda setujui sendiri**, tersedia tombol **Tarik persetujuan**: setelah dikonfirmasi, item kembali menunggu keputusan dan dapat Anda setujui lagi atau minta perbaikannya. Penarikan tidak dibatasi waktu selama program aktif. Bila program sudah Selesai, status Selesai ikut dibatalkan. Mahasiswa mendapat notifikasi.
6. **Nilai akhir hanya dapat diisi oleh pembimbing** lewat kolom **Nilai Akhir** dan tombol **Simpan Nilai** di tab **Nilai & penyelesaian**; penguji dapat memutuskan berkas tetapi tidak melihat formulir nilai.
7. Anda menerima notifikasi aplikasi dan email saat mahasiswa mengirim berkas (bukan draf). Untuk berkas yang masih menunggu, sistem memeriksa setiap jam dan mengirim pengingat otomatis **H+3** sekali setelah minimal 72 jam sejak pengiriman; pengingat otomatis tunduk pada **jeda bersama** 24 jam dengan pengingat manual. Mahasiswa juga dapat mengirim pengingat manual lewat tombol **Ingatkan dosen** maksimal sekali tiap 24 jam per program; pengingat manual saat berkas berusia **≥72 jam** memenuhi pengingat otomatis. Program **Selesai** tidak menagih persetujuan maupun pengingat.
8. Di tab **Nilai & penyelesaian**, bagian **Status penyelesaian**, Anda dapat:
   - menetapkan **Selesai** — isi kolom **Catatan** (wajib minimal 5 karakter bila berkas finalisasi belum semuanya disetujui, opsional bila sudah lengkap) lalu klik **Tetapkan selesai**;
   - membatalkan status selesai dengan tombol **Batalkan status selesai**.

   Pembimbing maupun penguji (1/2) juga dapat menetapkan atau membatalkan **Selesai** lewat panel **Status penyelesaian** di Detail Mahasiswa ([C8](#c8-memantau-mahasiswa-mahasiswa-saya-dan-mahasiswa-aktif)).

![Tombol Tarik persetujuan di bawah berkas yang Anda setujui sendiri](../public/images/petunjuk/d14b-tarik-persetujuan.webp)

![Review Finalisasi: pernyataan siap dijilid dari mahasiswa (1), nama dosen pemutus dan riwayat keputusan (2), Minta perbaikan dengan tenggat dan dampak (3), Setujui semua yang menunggu (4), serta Status penyelesaian (5)](../public/images/petunjuk/d14-finalisasi-review.webp)

![Formulir Minta perbaikan untuk berkas yang disetujui dosen lain: tenggat spesifik, penjelasan dampak, alasan wajib 5–1000 karakter, dan tombol Minta perbaikan](../public/images/petunjuk/d14b-minta-perbaikan.webp)

---

### C14. Grup dosen

1. Buka **Grup Dosen** → **Buat Grup Baru**: isi nama dan pilih level (Universitas/Fakultas/Departemen/Program Studi).
2. Undang rekan dari universitas yang sama lewat **Pilih dosen untuk diundang… → Undang**. Rekan yang diundang perlu menerima undangan terlebih dahulu.
3. Anggota grup dapat melihat data bimbingan rekan sesuai hubungan langsung (grup atau TA bersama).

![Grup dosen](../public/images/petunjuk/d15-grup-dosen.webp)

---

### C15. Workspace dosen

- **Workspace**:
  - **Workspace Pribadi**: berkas milik Anda sendiri, misalnya bahan ajar. Hanya Anda yang bisa melihatnya.
  - **Workspace Bimbingan**: daftar workspace setiap mahasiswa. Klik **Buka** untuk melihat dan mengunduh berkas mahasiswa.
- **Workspace Mahasiswa**: pemakaian kuota penyimpanan Anda, termasuk berkas mahasiswa bimbingan yang dibebankan ke kuota Anda. Berkas lama bisa dihapus dari sini.
- **Workspace Institusi**: folder bersama tingkat universitas/fakultas/departemen/prodi. Hanya tersedia bila institusi berlangganan dan afiliasi Anda sudah disetujui admin.

![Workspace dosen](../public/images/petunjuk/d16-workspace-saya.webp)

![Kuota dan berkas workspace mahasiswa](../public/images/petunjuk/d16b-workspace-mahasiswa.webp)

---

*Butuh bantuan lebih lanjut? Gunakan **Kirim Masukan** di menu avatar (kanan atas).*
