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
  return 'Lengkap';
}

export function isCardComplete(row) {
  if (!row) return false;
  if (!row.tautan_valid || !row.anotasi_comment_id) return false;
  if (String(row.perbaikan || '').trim() === '') return false;
  if (row.tautan_status === 'basi' || row.tautan_status === 'tidak_sah' || row.tautan_status === 'hilang') return false;
  return true;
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

export function fileChangeImpact(rows, newFileName = 'PDF baru', hasExistingFile = true) {
  const count = (Array.isArray(rows) ? rows : []).filter(Boolean).length;
  if (!hasExistingFile) {
    return {
      requiresConfirm: false,
      affectedRows: count,
      message: `Mengunggah ${newFileName} sebagai PDF pertama. Belum ada tautan atau koordinat lama yang perlu dilepas.`,
    };
  }
  if (count === 0) {
    return {
      requiresConfirm: true,
      affectedRows: 0,
      message: `Mengganti PDF dengan ${newFileName}: belum ada kartu tersimpan, jadi tidak ada teks yang perlu ditandai ulang pada PDF baru.`,
    };
  }
  return {
    requiresConfirm: true,
    affectedRows: count,
    message: `Mengganti PDF dengan ${newFileName} mempertahankan teks ${count} kartu, menandai semuanya Perlu anotasi, dan melepas tautan serta koordinat lama. Tandai ulang lokasinya pada PDF baru; koordinat versi lama tidak dipakai.`,
  };
}

/**
 * Payload satu baris riwayat_perbaikan untuk PUT /logbook/{id}.
 * resolve_conflict (card|annotation) hanya dikirim bila dipilih agar server
 * menyinkronkan teks kartu/anotasi.
 */
export function rowPayload(row = {}) {
  return {
    row_id: row.row_id ?? undefined,
    anotasi_comment_id: row.anotasi_comment_id ?? null,
    komentar_comment_id: row.komentar_comment_id ?? null,
    halaman: row.halaman ?? null,
    komentar_dosen: row.komentar_dosen ?? '',
    perbaikan: row.perbaikan ?? '',
    kategori: row.kategori ?? null,
    point_id: row.point_id ?? null,
    review_request_id: row.review_request_id ?? null,
    ...(row.resolve_conflict ? { resolve_conflict: row.resolve_conflict } : {}),
  };
}

export function rowPayloads(rows = []) {
  return (Array.isArray(rows) ? rows : []).map(rowPayload);
}

/**
 * Ganti baris milik satu permintaan/poin tanpa menyisakan duplikat.
 * Saat menandai ulang permintaan yang sudah dijawab, baris lama untuk
 * review_request_id atau point_id yang sama harus dibuang lebih dulu.
 */
export function replaceRequestRow(rows = [], linkedRow = {}, target = {}) {
  const list = Array.isArray(rows) ? rows : [];
  const requestId = target?.requestId ?? null;
  const pointId = target?.pointId ?? null;
  const newRowId = linkedRow?.row_id ? String(linkedRow.row_id) : null;
  return [
    ...list.filter((row) => {
      if (!row || typeof row !== 'object') return false;
      if (newRowId && String(row.row_id ?? '') === newRowId) return false;
      if (requestId !== null && requestId !== undefined && requestId !== ''
        && String(row.review_request_id ?? '') === String(requestId)) return false;
      if (pointId !== null && pointId !== undefined && pointId !== ''
        && String(row.point_id ?? '') === String(pointId)) return false;
      return true;
    }),
    linkedRow,
  ];
}

/**
 * Tandai pilihan resolusi hanya pada baris target; sisa resolve_conflict
 * pada baris lain dibuang agar tidak terkirim salah sasaran.
 */
export function markResolveConflict(rows = [], rowId, choice) {
  return (Array.isArray(rows) ? rows : []).map((row) => {
    if (!row || typeof row !== 'object') return row;
    const next = { ...row };
    if (String(next.row_id || '') === String(rowId)) {
      if (choice) next.resolve_conflict = choice;
      else delete next.resolve_conflict;
    } else {
      delete next.resolve_conflict;
    }
    return next;
  });
}
