/**
 * Logika murni penilaian per poin (Terima / Perlu perbaikan / Tinjau nanti /
 * Catatan). Server tetap penegak aturan: catatan wajib untuk perlu_perbaikan
 * dan catatan, token selalu versi terkini, 409 tidak menimpa isian pengguna.
 */

export const ASSESSMENT_DECISIONS = [
  { key: 'terima', label: 'Terima' },
  { key: 'perlu_perbaikan', label: 'Perlu perbaikan' },
  { key: 'tinjau_nanti', label: 'Tinjau nanti' },
  { key: 'catatan', label: 'Catatan' },
];

const DECISION_KEYS = ASSESSMENT_DECISIONS.map((d) => d.key);
export const NOTE_REQUIRED_DECISIONS = ['perlu_perbaikan', 'catatan'];
export const NOTE_MAX_LENGTH = 2000;

export function noteRequired(decision) {
  return NOTE_REQUIRED_DECISIONS.includes(decision);
}

export function validateAssessment({ decision, note } = {}) {
  if (!DECISION_KEYS.includes(decision)) {
    return { ok: false, message: 'Pilih Terima, Perlu perbaikan, Tinjau nanti, atau Catatan.' };
  }
  const text = String(note ?? '').trim();
  if (noteRequired(decision) && text === '') {
    return { ok: false, message: 'Tuliskan catatan/instruksi untuk keputusan ini.' };
  }
  if (text.length > NOTE_MAX_LENGTH) {
    return { ok: false, message: `Catatan maksimal ${NOTE_MAX_LENGTH} karakter.` };
  }
  return { ok: true };
}

export function buildAssessmentPayload({ decision, note, pointId, reviewRequestId, sourceCommentId } = {}, token) {
  const payload = { decision, review_token: token };
  const text = String(note ?? '').trim();
  if (text !== '') payload.note = text;
  if (pointId != null && pointId !== '') payload.point_id = Number(pointId);
  if (reviewRequestId != null && reviewRequestId !== '') payload.review_request_id = Number(reviewRequestId);
  if (sourceCommentId != null && sourceCommentId !== '') payload.source_comment_id = Number(sourceCommentId);
  return payload;
}

/**
 * Adopsi token & review_state_version dari respons sukses seketika; respons
 * parsial tidak menghapus nilai lama dan tidak memundurkan versi.
 */
export function adoptAssessmentResult(previous = {}, result = null) {
  const prev = previous || {};
  const token = result && typeof result.review_token === 'string' && result.review_token !== ''
    ? result.review_token
    : prev.review_token;
  const prevVersion = Number(prev.review_state_version || 0);
  const resultVersion = Number(result?.review_state_version || 0);
  return {
    review_token: token,
    review_state_version: Math.max(prevVersion, resultVersion),
  };
}

/** Perbarui own_assessment pada poin target saja (poin lain tidak berubah). */
export function mergePointAssessment(points, assessment) {
  const list = Array.isArray(points) ? points : [];
  const targetId = assessment?.point_id != null ? Number(assessment.point_id) : null;
  return list.map((point) => {
    if (targetId === null || Number(point.point_id) !== targetId) return point;
    const own = { ...(point.own_assessment || {}), ...assessment };
    return { ...point, own_assessment: own };
  });
}

/**
 * Id poin yang punya draf penilaian belum tersimpan: draf ada dan
 * keputusan/catatan (trim) berbeda dari own_assessment tersimpan, termasuk
 * draf yang gagal disimpan. Draf identik dengan nilai tersimpan tidak dihitung.
 */
export function unsavedDraftPointIds(points, drafts) {
  const list = Array.isArray(points) ? points : [];
  const store = drafts && typeof drafts === 'object' ? drafts : {};
  const ids = [];
  for (const point of list) {
    if (!point || point.point_id == null) continue;
    const draft = store[point.point_id];
    if (draft == null || typeof draft !== 'object') continue;
    const own = point.own_assessment || {};
    const decisionChanged = (draft.decision ?? null) !== (own.decision ?? null);
    const noteChanged = String(draft.note ?? '').trim() !== String(own.note ?? '').trim();
    if (decisionChanged || noteChanged) ids.push(point.point_id);
  }
  return ids;
}

export function hasUnsavedPointDrafts(points, drafts) {
  return unsavedDraftPointIds(points, drafts).length > 0;
}

export function savingLabel(state) {
  if (state === 'saving') return 'Menyimpan…';
  if (state === 'saved') return 'Tersimpan';
  if (state === 'dirty') return 'Belum disimpan';
  if (state === 'error') return 'Gagal — Coba lagi';
  return '';
}
