/**
 * Logika murni batch /review-bahan: klasifikasi pratinjau dari server
 * (siap / perlu_konfirmasi / terblokir / dilewati), perencanaan aksi, dan
 * payload yang hanya mengonfirmasi entri terdampak. Aturan matriks tetap
 * milik server (ReviewRoundService); modul ini tidak menebak klasifikasi.
 */

export const READINESS = ['siap', 'perlu_konfirmasi', 'terblokir', 'dilewati'];
export const REVISI_MIN_LENGTH = 20;

export function summarizePreview(preview) {
  const out = { siap: 0, perlu_konfirmasi: 0, terblokir: 0, dilewati: 0 };
  for (const entry of preview?.entries || []) {
    if (entry && Object.prototype.hasOwnProperty.call(out, entry.status)) out[entry.status] += 1;
  }
  out.text = `${out.siap} siap · ${out.perlu_konfirmasi} perlu konfirmasi · ${out.terblokir} terblokir · ${out.dilewati} dilewati`;
  return out;
}

export function entriesForIds(preview, ids) {
  const byId = new Map((preview?.entries || []).map((e) => [Number(e.id), e]));
  return (Array.isArray(ids) ? ids : [])
    .map((id) => byId.get(Number(id)))
    .filter(Boolean);
}

function idList(values) {
  return (Array.isArray(values) ? values : []).map(Number);
}

/**
 * Rencana persetujuan: hanya `siap` diproses langsung; `perlu_konfirmasi`
 * masuk dialog eksplisit; `terblokir`/`dilewati` tidak diproses. Konfirmasi
 * hanya membuka entri perlu_konfirmasi yang disebut, bukan entri lain.
 */
export function approvePlan(preview, selectedIds, confirmedIds = []) {
  const confirmed = new Set(idList(confirmedIds));
  const processNow = [];
  const needConfirmation = [];
  const blocked = [];
  const skipped = [];
  for (const entry of entriesForIds(preview, selectedIds)) {
    const id = Number(entry.id);
    if (entry.status === 'siap') processNow.push(id);
    else if (entry.status === 'perlu_konfirmasi') {
      if (confirmed.has(id)) processNow.push(id);
      else needConfirmation.push(id);
    } else if (entry.status === 'terblokir') blocked.push(id);
    else skipped.push(id);
  }
  return { processNow, needConfirmation, blocked, skipped };
}

function versionMap(preview, ids) {
  const versions = {};
  for (const entry of entriesForIds(preview, ids)) {
    if (entry.review_token) versions[entry.id] = entry.review_token;
  }
  return versions;
}

export function buildApprovePayload({ preview, selectedIds, confirmedIds = [] } = {}) {
  const plan = approvePlan(preview, selectedIds, confirmedIds);
  const confirmed = new Set(idList(confirmedIds));
  const confirmations = {};
  for (const id of plan.processNow) {
    const entry = entriesForIds(preview, [id])[0];
    if (entry && entry.status === 'perlu_konfirmasi' && confirmed.has(id)) confirmations[id] = true;
  }
  const payload = {
    aksi: 'approve',
    ids: plan.processNow,
    confirmations,
    versions: versionMap(preview, plan.processNow),
  };
  return { ...payload, empty: plan.processNow.length === 0, plan };
}

/** Arsip bukan persetujuan: terblokir tetap boleh diarsipkan; dilewati tidak. */
export function buildArchivePayload({ preview, selectedIds, reason } = {}) {
  const ids = entriesForIds(preview, selectedIds)
    .filter((e) => e.status !== 'dilewati')
    .map((e) => Number(e.id));
  const payload = {
    aksi: 'archive',
    ids,
    versions: versionMap(preview, ids),
    empty: ids.length === 0,
  };
  const text = String(reason ?? '').trim();
  if (text !== '') payload.archive_reason = text;
  return payload;
}

export function validateRevisiFeedback(feedback) {
  const text = String(feedback ?? '').trim();
  if (text.length < REVISI_MIN_LENGTH) {
    return { ok: false, message: `Pesan revisi wajib diisi minimal ${REVISI_MIN_LENGTH} karakter.` };
  }
  return { ok: true };
}

/** Minta revisi batch: entri eligible (bukan dilewati) diproses satu per satu. */
export function buildRevisiPayload({ preview, selectedIds, feedback } = {}) {
  const ids = entriesForIds(preview, selectedIds)
    .filter((e) => e.status !== 'dilewati')
    .map((e) => Number(e.id));
  return {
    aksi: 'revisi',
    ids,
    feedback_dosen: String(feedback ?? '').trim(),
    versions: versionMap(preview, ids),
    empty: ids.length === 0,
  };
}

export function rejectionReasons(preview, selectedIds) {
  return entriesForIds(preview, selectedIds)
    .filter((e) => e.status === 'terblokir' || e.status === 'dilewati')
    .map((e) => ({
      id: Number(e.id),
      status: e.status,
      alasan: e.alasan || (e.status === 'terblokir' ? 'Masih ada poin Perlu perbaikan.' : 'Tidak diproses.'),
      pointIds: (e.status === 'terblokir' ? e.blocking_point_ids : []) || [],
    }));
}

export function summarizeResults(rincian) {
  const out = { diproses: 0, diblokir: 0, perlu_konfirmasi: 0, dilewati: 0 };
  for (const row of Object.values(rincian || {})) {
    const status = row?.status;
    if (status && Object.prototype.hasOwnProperty.call(out, status)) out[status] += 1;
  }
  return out;
}
