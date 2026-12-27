/**
 * Murni: snapshot percobaan POST anotasi agar "Coba lagi" mengirim isi yang
 * sama persis dengan percobaan pertama (teks, permintaan, kategori,
 * operation_id) walaupun kartu tanggapan sudah diubah setelah gagal.
 */

export function createAnnotationAttempt({
  selection = null,
  commentText = '',
  reason = '',
  targetRequest = null,
  category = null,
  rowId = null,
  opId = null,
  payload = null,
  versions = null,
  sentDraftText = null,
} = {}) {
  return {
    __annotationAttempt: true,
    selection,
    commentText: String(commentText ?? ''),
    reason: String(reason ?? ''),
    targetRequest: targetRequest ? { ...targetRequest } : null,
    category: category || null,
    rowId: rowId || null,
    opId,
    payload,
    versions: versions ? { ...versions } : null,
    sentDraftText: sentDraftText === null || sentDraftText === undefined
      ? null
      : String(sentDraftText),
  };
}

export function isAnnotationAttempt(value) {
  return !!(value && typeof value === 'object' && value.__annotationAttempt === true);
}

export function resolveAnnotationAttempt(candidate) {
  if (!isAnnotationAttempt(candidate)) return null;
  return {
    retry: true,
    selection: candidate.selection,
    commentText: candidate.commentText,
    reason: candidate.reason,
    targetRequest: candidate.targetRequest,
    category: candidate.category,
    rowId: candidate.rowId,
    opId: candidate.opId,
    payload: candidate.payload,
    versions: candidate.versions,
    sentDraftText: candidate.sentDraftText ?? null,
  };
}
