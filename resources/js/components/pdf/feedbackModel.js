/**
 * Logika murni pemilih sumber umpan balik (dapat diuji node --test):
 * label status/aksi anotasi, pilihan checkbox, pratinjau, dan penambahan
 * ke draf manual tanpa menimpa.
 */

export const ANNOTATION_STATUS_LABELS = {
  open: 'Baru',
  addressed: 'Dibalas',
  resolved: 'Ditinjau',
};

export function annotationStatusLabel(status) {
  return ANNOTATION_STATUS_LABELS[status] || ANNOTATION_STATUS_LABELS.open;
}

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

/** Toggle ID sumber dalam daftar terpilih, buang duplikat & id kosong. */
export function toggleSelectedSource(selected, id) {
  const list = Array.isArray(selected) ? selected.filter((x) => typeof x === 'string' && x !== '') : [];
  const key = typeof id === 'string' ? id : (id == null ? '' : String(id));
  if (key === '') return list;
  const set = new Set(list);
  if (set.has(key)) set.delete(key);
  else set.add(key);
  return Array.from(set);
}

/** ID terpilih dalam urutan katalog server (bukan urutan klik). */
export function orderedSelectedSourceIds(sources, selected) {
  const chosen = new Set(Array.isArray(selected) ? selected : []);
  return (Array.isArray(sources) ? sources : [])
    .filter((source) => source && chosen.has(source.id))
    .map((source) => source.id);
}

/** Pratinjau bernomor hanya untuk sumber terpilih; kosong bila belum memilih. */
export function buildSelectionPreview(sources, selected) {
  const chosen = new Set(Array.isArray(selected) ? selected : []);
  const lines = (Array.isArray(sources) ? sources : [])
    .filter((source) => source && chosen.has(source.id))
    .map((source, index) => `${index + 1}. ${source.preview || ''}`);
  return lines.join('\n');
}

/** Tambahkan blok ke teks manual yang ada dengan pemisah paragraf; jangan menimpa. */
export function appendDraftText(existing, addition) {
  const base = String(existing ?? '').replace(/\s+$/, '');
  const extra = String(addition ?? '').trim();
  if (extra === '') return base;
  if (base.trim() === '') return extra;
  return `${base}\n\n${extra}`;
}
