export const NOTE_ACTION_TIMEOUT_MS = 20000;
export const NOTE_ACTION_TIMEOUT_MESSAGE = 'Server tidak menjawab. Memeriksa apakah aksi sudah tersimpan…';
export const LOCKED_NOTE_MESSAGE = 'Muat ulang catatan dulu';
export const DELETE_STILL_PRESENT_MESSAGE = 'Catatan masih ada di server; muat ulang lalu coba lagi';

export function isNoteLocked(lockedIds, id) {
  if (!Array.isArray(lockedIds)) return false;
  return lockedIds.some((value) => String(value) === String(id));
}

export function lockNote(lockedIds, id) {
  const list = Array.isArray(lockedIds) ? lockedIds : [];
  if (isNoteLocked(list, id)) return list;
  return [...list, String(id)];
}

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
  if (annotation.status) return annotation.status;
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

export function delete404Decision(loaded, id) {
  if (!loaded) return 'unknown';
  return annotationGoneAfterReload(loaded.annotations, id) ? 'gone' : 'present';
}

export function draftEntryForLockedNote(entry, locked) {
  if (!entry || !locked) return entry;
  if (!entry.replying) return entry;
  return { ...entry, replying: false };
}

export function replyDraftDecisionAfterReload(annotation, text, baseline, userId) {
  return replyPersistedAfterReload(annotation, text, baseline, userId) ? 'clear' : 'keep';
}

export function replyDraftAfterPersist(currentText, persistedText) {
  const current = String(currentText ?? '');
  const trimmed = current.trim();
  if (trimmed === '') return '';
  const persisted = String(persistedText ?? '').trim();
  if (persisted !== '' && trimmed === persisted) return '';
  return current;
}

export function feedbackNoteForReconcile(catalog, note, viewerId) {
  if (!note) return null;
  const context = `Catatan mahasiswa: ${String(note.body ?? '')}`;
  const sources = Array.isArray(catalog?.sources) ? catalog.sources : [];
  const replies = sources
    .filter((source) => source && source.kind === 'reply'
      && String(source.context ?? '') === context)
    .map((source) => ({
      id: source.id,
      body: source.body,
      ...(viewerId != null ? { user_id: viewerId } : {}),
    }));
  const status = note.resolutionStatus ?? note.resolution_status ?? note.status ?? null;
  return {
    id: note.id,
    resolutionStatus: status,
    replies,
  };
}

export function feedbackNoteReplyPersisted(beforeNote, beforeSnapshot, afterNote, afterAnnotation, text, viewerId) {
  if (replyPersistedAfterReload(afterAnnotation, text, beforeSnapshot, viewerId)) return true;
  return !beforeNote?.replied_by_me && !!afterNote?.replied_by_me;
}

export function noteFailureMessage(baseMessage, reloadFailed = false) {
  const base = String(baseMessage || '').trim() || 'Jaringan gagal — periksa koneksi lalu coba lagi.';
  if (!reloadFailed) return base;
  return `${base} Data catatan terbaru gagal dimuat; ${LOCKED_NOTE_MESSAGE} lalu periksa lagi.`;
}
