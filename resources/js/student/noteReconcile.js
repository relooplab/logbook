/**
 * Keputusan murni untuk respons yang hilang/tidak pasti pada ubah teks dan
 * hapus kartu: hasil nyata ditentukan dari data server yang dimuat ulang.
 */

export function isUncertainNoteResult(result) {
  if (!result) return false;
  if (result.networkError || result.timeout) return true;
  return Number(result.res?.status) === 0;
}

export function findAnnotationById(annotations, id) {
  if (!Array.isArray(annotations)) return null;
  const key = String(id);
  for (const annotation of annotations) {
    if (annotation && String(annotation.id) === key) return annotation;
  }
  return null;
}

export function editPersistedAfterReload(annotations, id, sentText) {
  const annotation = findAnnotationById(annotations, id);
  if (!annotation) return false;
  return String(annotation.comment ?? '').trim() === String(sentText ?? '').trim();
}

export function annotationGoneAfterReload(annotations, id) {
  if (!Array.isArray(annotations)) return false;
  return findAnnotationById(annotations, id) === null;
}

export function reconcileEditOutcome(annotations, id, sentText) {
  return editPersistedAfterReload(annotations, id, sentText) ? 'saved' : 'failed';
}

export function reconcileDeleteOutcome(annotations, id) {
  return annotationGoneAfterReload(annotations, id) ? 'deleted' : 'failed';
}

export function rowSavedAfterReload(rows, expectedRow) {
  if (!expectedRow || typeof expectedRow !== 'object') return false;
  const list = Array.isArray(rows) ? rows : [];
  const rowId = expectedRow.row_id == null ? '' : String(expectedRow.row_id);
  const found = rowId
    ? list.find((row) => row && String(row.row_id ?? '') === rowId)
    : null;
  if (!found) return false;
  const fields = ['perbaikan', 'status', 'point_id', 'review_request_id', 'anotasi_comment_id'];
  for (const field of fields) {
    if (!Object.prototype.hasOwnProperty.call(expectedRow, field)) continue;
    const left = found[field] == null ? null : String(found[field]);
    const right = expectedRow[field] == null ? null : String(expectedRow[field]);
    if (left !== right) return false;
  }
  return true;
}

export function reconcileRowSaveOutcome(rows, expectedRow) {
  return rowSavedAfterReload(rows, expectedRow) ? 'saved' : 'failed';
}

export function applySavedCommentLocally(annotations, rows, commentId, data) {
  const text = data && data.comment != null ? String(data.comment) : null;
  const key = String(commentId);
  const nextAnnotations = (Array.isArray(annotations) ? annotations : []).map((annotation) => {
    if (!annotation || String(annotation.id) !== key) return annotation;
    const highlight = annotation.highlight && typeof annotation.highlight === 'object'
      ? {
          ...annotation.highlight,
          content: {
            ...(annotation.highlight.content && typeof annotation.highlight.content === 'object'
              ? annotation.highlight.content
              : {}),
            ...(text === null ? {} : { text }),
          },
        }
      : annotation.highlight;
    return {
      ...annotation,
      ...(text === null ? {} : { comment: text }),
      highlight,
    };
  });
  const serverRow = data && data.row && typeof data.row === 'object' ? data.row : null;
  const nextRows = (Array.isArray(rows) ? rows : []).map((row) => {
    if (!serverRow || !row || typeof row !== 'object') return row;
    if (String(row.row_id ?? '') !== String(serverRow.row_id ?? '')) return row;
    return { ...row, ...serverRow };
  });
  return { annotations: nextAnnotations, rows: nextRows };
}

function replyOwnerId(reply) {
  const value = reply?.user_id ?? reply?.userId;
  return value == null ? null : String(value);
}

export function replyTextSnapshot(annotation, text, userId) {
  const exact = String(text ?? '');
  const replies = Array.isArray(annotation?.replies) ? annotation.replies : [];
  const filterOwner = userId !== undefined;
  const owner = filterOwner && userId != null ? String(userId) : null;
  const matching = replies.filter((reply) => {
    if (!reply || String(reply.body ?? '') !== exact) return false;
    if (!filterOwner) return true;
    if (owner === null) return false;
    const replyOwner = replyOwnerId(reply);
    return replyOwner !== null && replyOwner === owner;
  });
  return {
    count: matching.length,
    ids: matching
      .map((reply) => reply.id)
      .filter((id) => id != null)
      .map(String),
  };
}

export function replyPersistedAfterReload(annotation, text, baseline, userId) {
  if (!annotation) return false;
  const before = baseline && typeof baseline === 'object'
    ? baseline
    : { count: 0, ids: [] };
  const after = replyTextSnapshot(annotation, text, userId);
  const previousIds = new Set(Array.isArray(before.ids) ? before.ids.map(String) : []);
  if (after.ids.some((id) => !previousIds.has(id))) return true;
  return after.count > Number(before.count || 0);
}

export function resolutionStatusOf(annotation) {
  if (!annotation) return 'open';
  if (annotation.resolutionStatus) return annotation.resolutionStatus;
  if (annotation.resolution_status) return annotation.resolution_status;
  if (annotation.isResolved ?? annotation.is_resolved ?? annotation.resolved) return 'resolved';
  return 'open';
}

export function requestedResolutionStatus(beforeStatus) {
  return beforeStatus === 'open' || beforeStatus == null ? 'addressed' : 'open';
}

export function resolvePersistedAfterReload(annotation, beforeStatus) {
  if (!annotation) return false;
  return resolutionStatusOf(annotation) === requestedResolutionStatus(beforeStatus);
}

export function dropAnnotationAfterGone(annotations, rows, id) {
  const key = String(id);
  return {
    annotations: (Array.isArray(annotations) ? annotations : [])
      .filter((annotation) => !annotation || String(annotation.id) !== key),
    rows: (Array.isArray(rows) ? rows : [])
      .map((row) => {
        if (!row || typeof row !== 'object') return row;
        if (String(row.anotasi_comment_id ?? '') !== key) return row;
        return { ...row, anotasi_comment_id: null };
      }),
  };
}

export const RESPONSE_GONE_MESSAGE = 'Anotasi ini sudah tidak ada.';
export const DELETE_STILL_PRESENT_RELOAD_MESSAGE = 'Catatan belum bisa dihapus; muat ulang halaman lalu coba lagi.';

export function saveResponse404Decision(latest, id) {
  if (!latest) return { drop: true, message: RESPONSE_GONE_MESSAGE, retry: false };
  return { drop: false, message: RESPONSE_GONE_MESSAGE, retry: false };
}

export function deleteCard404Decision(latest, id) {
  if (!latest) return { drop: true, deleted: true, message: null, retry: false };
  if (annotationGoneAfterReload(latest.annotations, id)) {
    return { drop: false, deleted: true, message: null, retry: false };
  }
  return {
    drop: false,
    deleted: false,
    message: DELETE_STILL_PRESENT_RELOAD_MESSAGE,
    retry: false,
  };
}
