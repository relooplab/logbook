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

## Cakupan dan verifikasi

Asumsikan backup pertama. Tidak ada prosedur migrasi, penghapusan folder lama atau perubahan basis data. Uji rencana kosong, file hilang, TA dan KP untuk pemilik sama, Workspace pribadi, hanya finalisasi, hak akses dan sinkronisasi berulang dengan Drive simulasi. Deploy terpisah dari PR.
