/**
 * Pencocokan hasil mutasi penilaian yang tidak pasti (jaringan putus / 5xx)
 * dengan proyeksi terbaru. Murni, tanpa React/DOM.
 */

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

function normalizeNote(value) {
  const text = String(value ?? '').trim();
  return text === '' ? null : text;
}

function ownEmpty(own) {
  return own == null || (typeof own === 'object' && (own.decision == null || own.decision === ''));
}

function threadMatches(thread, intent) {
  if (!thread || typeof thread !== 'object') return false;
  if (intent.key != null && String(thread.key) === String(intent.key)) return true;
  const target = intent.target;
  if (target && typeof target === 'object') {
    if (target.review_request_id != null
      && sameId(thread.target?.review_request_id, target.review_request_id)) return true;
    if (target.source_comment_id != null
      && sameId(thread.target?.source_comment_id, target.source_comment_id)) return true;
  }
  return false;
}

function pointMatches(point, intent) {
  if (!point || typeof point !== 'object') return false;
  if (intent.pointId != null
    && (sameId(point.point_id, intent.pointId) || sameId(point.own_assessment?.point_id, intent.pointId))) {
    return true;
  }
  const sourceId = intent.sourceCommentId ?? intent.target?.source_comment_id ?? null;
  if (sourceId != null
    && (sameId(point.source_comment_id, sourceId)
      || sameId(point.own_assessment?.source_comment_id, sourceId))) {
    return true;
  }
  return false;
}

function findTarget(projection, intent) {
  const threads = Array.isArray(projection?.review?.threads) ? projection.review.threads : [];
  for (const thread of threads) {
    if (threadMatches(thread, intent)) {
      return { found: true, own: thread.own_assessment ?? null };
    }
  }
  const points = Array.isArray(projection?.points) ? projection.points : [];
  for (const point of points) {
    if (pointMatches(point, intent)) {
      return { found: true, own: point.own_assessment ?? null };
    }
  }
  return { found: false, own: null };
}

/**
 * apakah proyeksi membuktikan maksud pengguna sudah tersimpan di server?
 * - assess: own_assessment target berisi decision + note (trim, kosong = null).
 * - undo: own_assessment target sudah kosong.
 */
export function reconcileAssessmentIntent(projection, intent) {
  if (!projection || typeof projection !== 'object') return false;
  if (!intent || typeof intent !== 'object') return false;
  const hit = findTarget(projection, intent);
  if (!hit.found) return false;
  if (intent.kind === 'undo') return ownEmpty(hit.own);
  if (intent.kind === 'assess') {
    const own = hit.own;
    if (!own || typeof own !== 'object') return false;
    return own.decision === intent.decision
      && normalizeNote(own.note) === normalizeNote(intent.note);
  }
  return false;
}
