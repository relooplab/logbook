export function createCommentsSequence() {
  let current = 0;
  return {
    next() {
      current += 1;
      return current;
    },
    isCurrent(seq) {
      return seq != null && seq === current;
    },
  };
}

export function isUncertainNoteError(result) {
  if (!result) return false;
  if (result.networkError || result.timeout) return true;
  return Number(result.res?.status) === 0;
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
    if (!reply || reply.body !== exact) return false;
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
  if (!annotation) return null;
  if (annotation.resolutionStatus) return annotation.resolutionStatus;
  if (annotation.resolution_status) return annotation.resolution_status;
  if (annotation.isResolved ?? annotation.is_resolved ?? annotation.resolved) return 'resolved';
  return 'open';
}

export function requestedResolutionStatus(beforeStatus) {
  return beforeStatus === 'resolved' ? 'open' : 'resolved';
}

export function resolvePersistedAfterReload(annotation, beforeStatus) {
  if (!annotation) return false;
  return resolutionStatusOf(annotation) === requestedResolutionStatus(beforeStatus);
}

export function annotationGoneAfterReload(annotations, id) {
  if (!Array.isArray(annotations)) return false;
  return !annotations.some((annotation) => annotation && Number(annotation.id) === Number(id));
}

export function noteFailureMessage(baseMessage, reloadFailed = false) {
  const base = String(baseMessage || '').trim() || 'Jaringan gagal — periksa koneksi lalu coba lagi.';
  if (!reloadFailed) return base;
  return `${base} Data catatan terbaru gagal dimuat; muat ulang halaman lalu periksa lagi.`;
}
