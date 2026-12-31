/**
 * Logika murni kerangka ruang anotasi seragam (HOM-174 revisi 22 Des 2026):
 * tab panel per peran, aksi utama per peran/konteks, nomor penanda PDF = nomor
 * kartu, dan daftar pintasan papan ketik untuk dialog menu ⋯.
 * Tidak bergantung React/DOM agar dapat diuji dengan node --test.
 */

export const SHELL_TAB_LABELS = {
  dosen: { first: 'Catatan', second: 'Tanggapan' },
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
 * Tab panel yang dibuka otomatis saat ruang dosen dibuka: Tanggapan bila sudah
 * ada utas, selain itu Catatan. null = jangan buka (layar sempit/masih memuat).
 */
export function autoOpenPanelTab({ roomOpen = false, wide = false, loading = false, threadCount = 0, alreadyOpened = false } = {}) {
  if (alreadyOpened || !roomOpen || !wide) return null;
  if (loading && threadCount === 0) return null;
  return threadCount > 0 ? 'second' : 'catatan';
}

/**
 * Satu aksi utama per peran/konteks. Dosen tidak memiliki aksi utama.
 * Mahasiswa: aksi selesai/kembali (tidak mengubah data). Selain itu null.
 */
export function primaryAction({ role = 'mahasiswa', finishLabel = null } = {}) {
  if (role === 'dosen') return null;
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
  { key: 'mode-text', keys: 'T', label: 'Mode Teks (blok tulisan)', contexts: ['viewer', 'mahasiswa', 'dosen'] },
  { key: 'mode-area', keys: 'A', label: 'Mode Area (seret kotak)', contexts: ['viewer', 'mahasiswa', 'dosen'] },
  { key: 'search', keys: 'Ctrl+F', label: 'Cari di PDF', contexts: ['viewer', 'mahasiswa', 'dosen'] },
  { key: 'save-enter', keys: 'Enter', label: 'Simpan komentar / hasil berikutnya', contexts: ['viewer', 'mahasiswa', 'dosen'] },
  { key: 'newline', keys: 'Shift+Enter', label: 'Baris baru pada komentar', contexts: ['viewer', 'mahasiswa', 'dosen'] },
  { key: 'next-prev-note', keys: 'J / K', label: 'Pindah ke catatan berikutnya / sebelumnya', contexts: ['mahasiswa'] },
  { key: 'next-prev-point', keys: 'Alt+← / Alt+→', label: 'Pindah tanggapan', contexts: ['dosen'] },
  { key: 'close', keys: 'Esc', label: 'Tutup panel, dialog, atau pencarian', contexts: ['viewer', 'mahasiswa', 'dosen'] },
  { key: 'shortcuts', keys: '?', label: 'Buka pintasan papan ketik', contexts: ['viewer', 'mahasiswa', 'dosen'] },
];

/** Daftar pintasan yang benar-benar berfungsi untuk konteks ruang tersebut. */
export function shortcutsFor(context, { readOnly = false } = {}) {
  const allowed = context === 'mahasiswa' || context === 'dosen' ? context : 'viewer';
  const hiddenWhenReadOnly = new Set(['mode-text', 'mode-area', 'save-enter', 'newline']);
  return SHORTCUT_ITEMS.filter((item) => (
    (!item.contexts || item.contexts.includes(allowed))
    && (!readOnly || !hiddenWhenReadOnly.has(item.key))
  ));
}
