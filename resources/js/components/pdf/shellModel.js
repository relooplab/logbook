/**
 * Logika murni kerangka ruang anotasi seragam (HOM-174 revisi 22 Des 2026):
 * tab panel per peran, aksi utama per peran/konteks, nomor penanda PDF = nomor
 * kartu, dan daftar pintasan papan ketik untuk dialog menu ⋯.
 * Tidak bergantung React/DOM agar dapat diuji dengan node --test.
 */

export const SHELL_TAB_LABELS = {
  dosen: { first: 'Catatan', second: 'Poin peninjauan' },
  mahasiswa: { first: 'Catatan', second: 'Permintaan perbaikan' },
};

export function shellTabs(role, { catatanCount = 0, secondCount = 0 } = {}) {
  const labels = SHELL_TAB_LABELS[role] || SHELL_TAB_LABELS.mahasiswa;
  return [
    { id: 'catatan', label: labels.first, count: catatanCount },
    { id: 'second', label: labels.second, count: secondCount },
  ];
}

/**
 * Satu aksi utama per peran/konteks. Dosen: Susun umpan balik bila tersedia.
 * Mahasiswa: aksi selesai/kembali (tidak mengubah data). Selain itu null.
 */
export function primaryAction({ role = 'mahasiswa', hasFeedback = false, finishLabel = null } = {}) {
  if (role === 'dosen') {
    if (!hasFeedback) return null;
    return {
      label: 'Susun umpan balik',
      tool: 'build-feedback',
      title: 'Pilih catatan atau tanggapan untuk ditambahkan ke draf',
      kind: 'feedback',
    };
  }
  if (!finishLabel) return null;
  return { label: finishLabel, tool: 'return-form', title: finishLabel, kind: 'finish' };
}

/** Urutan penanda di PDF dan kartu: halaman, lalu atas-kiri bawah. */
export function markerNumbers(annotations = []) {
  const sorted = [...annotations].sort(
    (x, y) => (Number(x.page) || 0) - (Number(y.page) || 0)
      || (Number(x.y1) || 0) - (Number(y.y1) || 0)
      || (Number(x.x1) || 0) - (Number(y.x1) || 0),
  );
  const map = {};
  sorted.forEach((a, index) => { map[String(a.id)] = index + 1; });
  return map;
}

export const SHORTCUT_ITEMS = [
  { keys: 'T', label: 'Mode Teks (blok tulisan)' },
  { keys: 'A', label: 'Mode Area (seret kotak)' },
  { keys: 'Ctrl+F', label: 'Cari di PDF' },
  { keys: 'Enter', label: 'Simpan komentar / hasil berikutnya' },
  { keys: 'Shift+Enter', label: 'Baris baru pada komentar' },
  { keys: 'J / K', label: 'Pindah ke catatan berikutnya / sebelumnya' },
  { keys: 'Alt+← / Alt+→', label: 'Pindah poin peninjauan' },
  { keys: 'Esc', label: 'Tutup panel, dialog, atau pencarian' },
  { keys: '?', label: 'Buka pintasan papan ketik' },
];
