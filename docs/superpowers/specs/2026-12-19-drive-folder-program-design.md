# Folder backup Google Drive dosen

```text
Logbook – Backup/
├── Workspace Saya/
├── Tugas Akhir/
│   └── Ahmad (210407001)/
│       ├── Workspace/
│       └── Finalisasi/
└── Kerja Praktik/
    └── Ahmad (210407001)/
        ├── Workspace/
        └── Finalisasi/
```

## Aturan

- `BackupPlan` mengelompokkan program dosen menurut jenis TA/KP. Folder mahasiswa memakai nama dan NIM pemilik utama, tanpa akhiran jenis. KP kelompok tetap satu folder per program, bukan salinan per anggota. Hak akses, subfolder bab, arsip dan cakupan backup mahasiswa tetap seperti sebelumnya.
- Susun rencana hanya dengan file fisik yang memenuhi syarat beserta rantai folder induknya. Berlaku juga pada Workspace Saya dan akun mahasiswa. Tanpa file, jangan buat folder baru, termasuk root. Finalisasi hanya memuat file yang disetujui. Jika hanya ada Finalisasi, jangan buat Workspace.

## Backup lama

Pertahankan kunci `mhs:<id>` dan seluruh kunci turunan. Untuk program yang masih memiliki berkas yang memenuhi syarat, gunakan `GoogleDriveSyncer::syncFolderMetadata` untuk mengganti nama dan memindahkan folder lama berdasarkan ID pada sinkronisasi berikutnya. Tidak mengunggah ulang file yang tidak berubah. Semua isi folder ikut pindah, termasuk berkas tambahan pengguna. Izin turunan dapat berubah jika folder induk dibagikan. Jangan menghapus folder Mahasiswa lama, folder kosong, atau arsip yang sudah tidak ada sumbernya. Tidak ada migrasi database.

## Verifikasi sebelum rilis

Uji rencana kosong, file hilang, TA dan KP untuk pemilik sama, Workspace pribadi, hanya finalisasi, dan hak akses. Simulasikan perpindahan dari folder lama dengan Drive palsu, lalu sinkronisasi kedua tanpa duplikasi. Uji kegagalan pemindahan agar bisa dicoba lagi tanpa menghapus berkas. Sesuaikan Petunjuk. Deploy dan perubahan Drive nyata memerlukan persetujuan terpisah.
