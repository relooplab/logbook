import { buildAssessmentPayload } from './assessment.js';

/**
 * Logika murni alur catatan PDF dosen: pemberitahuan sesudah anotasi,
 * keadaan kartu catatan berdasarkan proyeksi server (`review.note_requests`
 * dan `own_assessment`), ringkasan permintaan Minta Revisi, dan konfirmasi
 * persetujuan saat masih ada catatan yang belum pernah dikirim.
 */

export const ANNOTATION_SAVED_NOTICE = 'Catatan tersimpan dan masuk permintaan revisi.';
export const ANNOTATION_SAVED_NOTE_ONLY_NOTICE = 'Tersimpan sebagai catatan saja.';
export const NOTE_REQUEST_LABEL = 'Masuk permintaan revisi';
export const NOTE_ONLY_LABEL = 'Catatan saja';
export const GREEN_REVISI_GENERAL_HINT =
  'Belum ada catatan yang masuk permintaan revisi. Pesan umum akan menjadi satu permintaan.';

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

/** Daftar `review.note_requests` yang dinormalisasi dari proyeksi server. */
export function noteRequestsFrom(review) {
  const list = Array.isArray(review?.note_requests) ? review.note_requests : [];
  return list
    .filter((item) => item && typeof item === 'object')
    .map((item) => ({
      comment_id: idOf(item.comment_id),
      page_number: item.page_number != null && Number.isFinite(Number(item.page_number))
        ? Number(item.page_number)
        : null,
      text: String(item.text ?? ''),
    }));
}

/** Jumlah permintaan resmi dari server (`review.request_count`). */
export function requestCountFrom(review) {
  const n = Number(review?.request_count);
  return Number.isFinite(n) && n > 0 ? Math.floor(n) : 0;
}

export function entryCanReviewNotes(entry, canReview) {
  return !!canReview && entry?.status === 'submitted';
}

function pointForAnnotation(points, annotationId) {
  const list = Array.isArray(points) ? points : [];
  return list.find((point) => point && point.legacy !== true && (
    sameId(point.source_comment_id, annotationId)
    || sameId(point.own_assessment?.source_comment_id, annotationId)
  )) || null;
}

/**
 * Keadaan kartu catatan milik viewer: `request` (Masuk permintaan revisi)
 * atau `note` (Catatan saja). Hanya tersedia saat entri bisa direview dan
 * catatan milik viewer; sumber kebenaran tetap proyeksi server.
 */
export function annotationNoteState(annotation, {
  review = null,
  points = [],
  viewerId = null,
  entry = null,
  canReview = false,
} = {}) {
  if (!annotation || !entryCanReviewNotes(entry, canReview)) return null;
  if (annotation.isDosen !== true) return null;
  const viewer = idOf(viewerId);
  if (viewer == null || !sameId(annotation.userId, viewer)) return null;
  const commentId = idOf(annotation.id);
  if (commentId == null) return null;

  const inNoteRequests = noteRequestsFrom(review)
    .some((item) => sameId(item.comment_id, commentId));
  const point = pointForAnnotation(points, commentId);
  const decision = point?.own_assessment?.decision ?? null;
  const state = inNoteRequests || decision === 'perlu_perbaikan' ? 'request' : 'note';

  return {
    commentId,
    state,
    label: state === 'request' ? NOTE_REQUEST_LABEL : NOTE_ONLY_LABEL,
    targetState: state === 'request' ? 'note' : 'request',
    targetLabel: state === 'request' ? NOTE_ONLY_LABEL : NOTE_REQUEST_LABEL,
    targetDecision: state === 'request' ? 'catatan' : 'perlu_perbaikan',
    inNoteRequests,
    decision,
    pointId: point?.point_id ?? null,
  };
}

/**
 * Payload penilaian lewat endpoint yang ada untuk menukar keadaan catatan:
 * `note` => decision `catatan`, `request` => decision `perlu_perbaikan`.
 * Catatan selalu memakai teks anotasi (trim) sebagai note.
 */
export function noteStatePayload(annotation, targetState, token) {
  const decision = targetState === 'request' ? 'perlu_perbaikan' : 'catatan';
  const note = String(annotation?.comment ?? '').trim();
  return buildAssessmentPayload({
    decision,
    note,
    sourceCommentId: annotation?.id,
  }, token);
}

/**
 * Ringkasan catatan yang akan dikirim saat Minta Revisi: `note_requests`
 * ditambah poin yang sudah dinilai `perlu_perbaikan` (tanpa dobel, tanpa
 * penilaian `catatan` yang hanya informatif). Halaman + teks diambil dari
 * anotasi terkait bila tersedia.
 */
export function revisionRequestItems(review, points = [], annotations = []) {
  const out = [];
  const seen = new Set();
  noteRequestsFrom(review).forEach((item, idx) => {
    const key = item.comment_id != null ? `c:${item.comment_id}` : `n:${idx}:${item.page_number}:${item.text}`;
    if (seen.has(key)) return;
    seen.add(key);
    out.push({
      key,
      comment_id: item.comment_id,
      page_number: item.page_number,
      text: item.text,
      note: '',
      source: 'note_request',
    });
  });

  const anns = Array.isArray(annotations) ? annotations : [];
  const list = Array.isArray(points) ? points : [];
  for (const point of list) {
    if (!point || point.legacy === true) continue;
    if (point.own_assessment?.decision !== 'perlu_perbaikan') continue;
    const commentId = idOf(point.source_comment_id ?? point.own_assessment?.source_comment_id);
    const key = commentId != null ? `c:${commentId}` : `p:${point.point_id ?? out.length}`;
    if (seen.has(key)) continue;
    seen.add(key);
    const annotation = commentId != null
      ? anns.find((item) => item && sameId(item.id, commentId)) || null
      : null;
    const rawPage = annotation?.page ?? point.page_number ?? null;
    const pageNumber = rawPage != null && Number.isFinite(Number(rawPage)) ? Number(rawPage) : null;
    const text = String(
      annotation?.comment ?? point.text ?? point.own_assessment?.note ?? '',
    ).trim();
    const note = String(point.own_assessment?.note ?? '').trim();
    out.push({
      key,
      comment_id: commentId,
      page_number: pageNumber,
      text,
      note,
      source: 'assessment',
    });
  }
  return out;
}

export function revisiDialogModel({ review = null, points = [], annotations = [] } = {}) {
  const count = requestCountFrom(review);
  const items = revisionRequestItems(review, points, annotations);
  return {
    count,
    items,
    zero: count === 0,
    explanation: count === 0 ? GREEN_REVISI_GENERAL_HINT : '',
  };
}

/** Keadaan konfirmasi Setujui: poin belum ditinjau dan/atau note_requests. */
export function approveConfirmationState(review) {
  const pendingIds = (Array.isArray(review?.pending_point_ids) ? review.pending_point_ids : [])
    .map((id) => Number(id))
    .filter((id) => Number.isFinite(id));
  const pendingRaw = Number(review?.pending);
  const pendingCount = Number.isFinite(pendingRaw) && pendingRaw > 0
    ? Math.floor(pendingRaw)
    : pendingIds.length;
  const noteRequests = noteRequestsFrom(review);
  return {
    pendingCount,
    pendingIds,
    noteRequests,
    noteCount: noteRequests.length,
    requiresPointConfirm: pendingCount > 0,
    requiresNoteConfirm: noteRequests.length > 0,
    needsConfirmation: pendingCount > 0 || noteRequests.length > 0,
  };
}

export const PROJECTION_RELOAD_MESSAGE =
  'Ringkasan belum diperbarui; muat ulang halaman untuk memperbarui ringkasan.';

/**
 * Rencana Setujui dari proyeksi yang baru dimuat ulang (bukan closure lama).
 * `null`/tanpa review berarti muat ulang gagal: jangan menyetujui.
 */
export function approveStartPlan(projection) {
  const review = projection && typeof projection === 'object' ? projection.review : null;
  if (!review || typeof review !== 'object') {
    return { ok: false, reason: 'reload_failed', message: 'Gagal memuat data terbaru. Coba lagi.' };
  }
  if (review.approval_blocked) {
    return {
      ok: true,
      action: 'blocked',
      blockingIds: (review.blocking_point_ids || []).map(Number),
      review,
    };
  }
  const state = review.requires_confirmation
    ? 'confirmation'
    : (review.can_approve ? 'ready' : 'unavailable');
  const confirmState = approveConfirmationState(review);
  if (state === 'confirmation' || confirmState.requiresNoteConfirm) {
    return {
      ok: true,
      action: 'confirm',
      pendingIds: state === 'confirmation'
        ? (review.pending_point_ids || []).map(Number)
        : [],
      count: state === 'confirmation'
        ? Number(review.pending ?? confirmState.pendingCount ?? 0)
        : 0,
      noteRequests: confirmState.requiresNoteConfirm ? confirmState.noteRequests : [],
      review,
    };
  }
  return { ok: true, action: 'approve', review };
}

export function savedAnnotationNoticeHeading(notice) {
  return notice?.saved === true ? ANNOTATION_SAVED_NOTE_ONLY_NOTICE : ANNOTATION_SAVED_NOTICE;
}

/** Notice anotasi hanya dihapus bila id-nya sama dengan catatan yang berubah. */
export function clearSavedAnnotationNoticeFor(notice, id) {
  if (!notice) return null;
  return sameId(notice.id, id) ? null : notice;
}

/** Penyelesaian catatan hanya membersihkan notice bila terbukti tersimpan. */
export function clearSavedAnnotationNoticeAfterResolve(notice, id, persisted) {
  return persisted === true ? clearSavedAnnotationNoticeFor(notice, id) : notice;
}

/** Tandai notice sudah tersimpan sebagai Catatan saja agar tidak dikirim ulang. */
export function markSavedAnnotationNotice(notice, id) {
  if (!notice || !sameId(notice.id, id)) return notice;
  return { ...notice, saved: true };
}

/** Draf poin baru hanya boleh dikosongkan bila isi saat ini sama dengan payload terkirim. */
export function shouldClearNewPointAfterSave(current, sent) {
  if (!current || !sent) return false;
  return String(current.decision ?? '') === String(sent.decision ?? '')
    && String(current.note ?? '').trim() === String(sent.note ?? '').trim();
}
