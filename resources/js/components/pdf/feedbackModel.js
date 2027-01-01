/**
 * Logika murni label status dan tombol tinjau anotasi (dapat diuji node --test).
 */

export const ANNOTATION_STATUS_LABELS = {
  open: 'Baru',
  addressed: 'Dibalas',
  resolved: 'Ditinjau',
};

/**
 * Label tombol status diskusi. Reviewer menandai catatan "ditinjau" (bukan
 * menyetujui dokumen); mahasiswa menandai klaim sudah ditanggapi. Status
 * ditinjau/dibalas dapat dibuka kembali.
 */
export function feedbackToggleLabel(meta, canReview) {
  const status = meta?.resolutionStatus || meta?.resolution_status || 'open';
  if (status === 'resolved') return 'Buka kembali';
  if (!canReview && status === 'addressed') return 'Buka kembali';
  return canReview ? 'Tandai sebagai ditinjau' : 'Tandai sudah ditanggapi';
}

/** Pesan gagal yang menyebut langkah berikutnya. `status` kosong = tidak ada jawaban server. */
export function actionErrorMessage(action, status = null) {
  const head = `Gagal ${action}.`;
  if (status === 401 || status === 419) return `${head} Sesi Anda berakhir; muat ulang halaman, lalu masuk lagi.`;
  if (status === 403) return `${head} Catatan ini tidak bisa diubah lagi; muat ulang halaman untuk melihat status terbaru.`;
  if (status === 404) return `${head} Catatan sudah tidak ada; muat ulang halaman.`;
  if (status === 422) return `${head} Periksa isi catatan, lalu coba lagi.`;
  if (status >= 500) return `${head} Server sedang bermasalah; coba lagi beberapa saat lagi.`;
  return `${head} Periksa koneksi, lalu coba lagi.`;
}

/** Tanggal pesan sesuai pedoman desain §8.7: DD/MM. */
export function formatShortDate(value) {
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return '';
  return `${String(date.getDate()).padStart(2, '0')}/${String(date.getMonth() + 1).padStart(2, '0')}`;
}

/** Urutan baca: halaman, lalu atas ke bawah, lalu kiri ke kanan (sama dengan panel). */
export function compareNotePosition(a, b) {
  return (a.page - b.page) || (a.y1 - b.y1) || (a.x1 - b.x1) || (a.id - b.id);
}

/** Catatan dosen yang belum ditanggapi, dalam urutan baca. */
export function unrespondedNotes(annotations) {
  return (annotations || [])
    .filter((a) => a.isDosen && a.resolutionStatus === 'open' && !a.reply)
    .sort(compareNotePosition);
}

/** Catatan belum ditanggapi sesudah catatan `currentId`; setelah yang terakhir kembali ke awal. */
export function nextUnrespondedNote(annotations, currentId) {
  const current = (annotations || []).find((a) => a.id === currentId);
  const others = unrespondedNotes(annotations).filter((a) => a.id !== currentId);
  const after = current ? others.find((a) => compareNotePosition(a, current) > 0) : null;
  return after || others[0] || null;
}
