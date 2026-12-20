/**
 * Sinkronisasi kartu <-> anotasi (murni):
 * - baris tanpa tautan anotasi sah berlabel "Perlu anotasi".
 * - teks kartu lama yang berbeda dari anotasi menampilkan keduanya dan
 *   menerima resolve_conflict card|annotation.
 * - mengedit teks tidak mengubah geometri.
 * - ganti PDF mempertahankan teks tetapi membuang tautan/koordinat lama.
 */

export function cardLabel(row) {
  if (!row) return 'Perlu anotasi';
  if (!row.tautan_valid || !row.anotasi_comment_id) return 'Perlu anotasi';
  if (String(row.perbaikan || '').trim() === '') return 'Teks jawaban kosong';
  return row.status || 'Status belum dipilih';
}

export function isCardComplete(row) {
  if (!row) return false;
  if (!row.tautan_valid || !row.anotasi_comment_id) return false;
  if (String(row.perbaikan || '').trim() === '') return false;
  if (row.tautan_status === 'basi' || row.tautan_status === 'tidak_sah' || row.tautan_status === 'hilang') return false;
  if (!row.status) return true;
  return ['Sudah', 'Sebagian', 'Belum'].includes(row.status);
}

export function textConflict(row) {
  if (!row || row.anotasi_text == null) return null;
  if (String(row.perbaikan || '') === String(row.anotasi_text || '')) return null;
  if (!row.anotasi_comment_id || row.tautan_valid === false) return null;
  return {
    cardText: String(row.perbaikan || ''),
    annotationText: String(row.anotasi_text || ''),
    options: ['card', 'annotation'],
  };
}

export function applyConflictChoice(row, choice) {
  if (choice === 'card') {
    return { perbaikan: String(row?.perbaikan || ''), syncTarget: 'annotation' };
  }
  if (choice === 'annotation') {
    return { perbaikan: String(row?.anotasi_text || ''), syncTarget: 'card' };
  }
  throw new Error('resolve_conflict harus card atau annotation');
}

function cloneWithText(card, text) {
  const next = { ...(card || {}) };
  const trimmed = String(text ?? '').trim();
  if (trimmed !== '') next.text = trimmed;
  return next;
}

export function editCardText(card, text) {
  return cloneWithText(card, text);
}

export function editAnnotationText(card, text) {
  return cloneWithText(card, text);
}

export function fileChangePlan(rows) {
  const out = [];
  for (const row of Array.isArray(rows) ? rows : []) {
    if (!row || typeof row !== 'object') continue;
    const next = { ...row, perlu_anotasi: true, halaman: null, anotasi_comment_id: null };
    delete next.komentar_comment_id;
    delete next.page;
    delete next.x1;
    delete next.y1;
    delete next.x2;
    delete next.y2;
    out.push(next);
  }
  return { rows: out };
}

export function fileChangeImpact(rows, newFileName = 'PDF baru') {
  const count = (Array.isArray(rows) ? rows : []).filter(Boolean).length;
  return {
    requiresConfirm: true,
    affectedRows: count,
    message: `Mengganti PDF dengan ${newFileName} mempertahankan teks ${count} kartu, tetapi menandai semuanya Perlu anotasi. Tandai ulang lokasinya pada PDF baru; koordinat versi lama tidak dipakai.`,
  };
}
