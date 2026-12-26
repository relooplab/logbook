import { threadCommentText, threadForPointId } from './threadMap.js';

function idOf(value) {
  if (value == null || value === '') return null;
  const n = Number(value);
  return Number.isFinite(n) ? n : null;
}

function sameId(a, b) {
  const left = idOf(a);
  const right = idOf(b);
  return left != null && right != null && left === right;
}

/**
 * Tujuan tiap penahan persetujuan berurutan:
 * kartu (cocok point_id) → catatan PDF aktif (source_comment_id) →
 * penilaian sendiri (own_assessment) → permintaan dosen lain.
 */
export function resolveBlockedTargets({ blockingIds = [], threads = [], annotations = [], points = [] } = {}) {
  const listThreads = Array.isArray(threads) ? threads : [];
  const listAnnotations = Array.isArray(annotations) ? annotations : [];
  const listPoints = Array.isArray(points) ? points : [];
  const ids = Array.isArray(blockingIds) ? blockingIds : [];

  return ids.map((rawId) => {
    const pointId = idOf(rawId);
    const thread = threadForPointId(listThreads, pointId);
    const point = pointId == null
      ? null
      : listPoints.find((item) => item && sameId(item.point_id, pointId)) || null;
    const ownDecision = thread?.own_assessment?.decision === 'perlu_perbaikan'
      || point?.own_assessment?.decision === 'perlu_perbaikan';

    if (thread) {
      return {
        pointId,
        kind: 'card',
        threadKey: thread.key,
        thread,
        text: threadCommentText(thread),
        otherDosen: !ownDecision,
        canCancel: false,
      };
    }

    const sourceId = point?.source_comment_id ?? point?.own_assessment?.source_comment_id ?? null;
    if (sourceId != null) {
      const annotation = listAnnotations.find((item) => item && sameId(item.id, sourceId)) || null;
      if (annotation) {
        return {
          pointId,
          kind: 'note',
          annotationId: idOf(annotation.id),
          annotation,
          text: String(annotation.comment ?? '').trim(),
          otherDosen: !ownDecision,
          canCancel: false,
        };
      }
    }

    if (point?.own_assessment && ownDecision) {
      return {
        pointId,
        kind: 'own',
        text: String(point.own_assessment.note ?? '').trim(),
        otherDosen: false,
        canCancel: true,
      };
    }

    return {
      pointId,
      kind: 'other',
      text: 'Permintaan dari dosen lain pada logbook ini.',
      otherDosen: true,
      canCancel: false,
    };
  });
}

/** Teks komentar untuk daftar konfirmasi persetujuan (tanpa nomor poin). */
export function resolvePendingTargets({ pendingIds = [], threads = [], points = [] } = {}) {
  const listThreads = Array.isArray(threads) ? threads : [];
  const listPoints = Array.isArray(points) ? points : [];
  return (Array.isArray(pendingIds) ? pendingIds : []).map((rawId) => {
    const pointId = idOf(rawId);
    const thread = threadForPointId(listThreads, pointId);
    if (thread) {
      return { pointId, kind: 'card', threadKey: thread.key, text: threadCommentText(thread) };
    }
    const point = pointId == null
      ? null
      : listPoints.find((item) => item && sameId(item.point_id, pointId)) || null;
    const text = String(point?.text ?? point?.own_assessment?.note ?? '').trim();
    return { pointId, kind: 'point', text };
  });
}
