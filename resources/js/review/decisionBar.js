/**
 * Logika murni bilah keputusan (Setujui / Minta Revisi / Arsipkan).
 * Status bilah mengikuti matriks server (`review`): blocked > confirmation > ready.
 * Tidak ada izin umum: konfirmasi selalu menyebut poin/entri yang terdampak.
 */

import { noteRequestsFrom } from './noteRequests.js';

export const REVISI_MIN_LENGTH = 20;
export const REVISI_MAX_LENGTH = 5000;
export const APPROVAL_CONFIRMATION_FALLBACK = 'Persetujuan memerlukan konfirmasi.';

export function approvalState(review) {
  if (!review) return 'unavailable';
  if (review.approval_blocked) return 'blocked';
  if (review.requires_confirmation) return 'confirmation';
  if (review.can_approve) return 'ready';
  return 'unavailable';
}

/** Alasan konfirmasi Setujui dari jumlah poin tertunda dan catatan belum dikirim. */
export function approveConfirmationReason(review) {
  const pendingRaw = Number(review?.pending);
  const pendingIds = Array.isArray(review?.pending_point_ids) ? review.pending_point_ids : [];
  const pendingCount = Number.isFinite(pendingRaw) && pendingRaw > 0
    ? Math.floor(pendingRaw)
    : pendingIds.length;
  const noteCount = noteRequestsFrom(review).length;
  if (pendingCount > 0 && noteCount > 0) {
    return `Masih ada ${pendingCount} permintaan belum ditinjau atau ditunda dan ${noteCount} catatan yang belum dikirim ke mahasiswa.`;
  }
  if (pendingCount > 0) {
    return `Masih ada ${pendingCount} permintaan belum ditinjau atau ditunda.`;
  }
  if (noteCount > 0) {
    return `Masih ada ${noteCount} catatan yang belum dikirim ke mahasiswa.`;
  }
  return APPROVAL_CONFIRMATION_FALLBACK;
}

export function blockingPoints(points, review) {
  const ids = new Set((review?.blocking_point_ids || []).map(Number));
  return (Array.isArray(points) ? points : []).filter((p) => p.point_id != null && ids.has(Number(p.point_id)));
}

export function pendingPoints(points, review) {
  const ids = new Set((review?.pending_point_ids || []).map(Number));
  return (Array.isArray(points) ? points : []).filter((p) => p.point_id != null && ids.has(Number(p.point_id)));
}

/**
 * Payload Setujui. Blocked tidak pernah mengirim; perlu konfirmasi hanya
 * mengirim `confirm_unreviewed=1` setelah pengguna mengonfirmasi eksplisit.
 */
export function approvePayload({ review, token, confirmed = false, feedback = null } = {}) {
  const state = approvalState(review);
  if (state === 'unavailable') {
    return { ok: false, reason: 'unavailable', message: 'Persetujuan tidak tersedia untuk keadaan review ini.' };
  }
  if (state === 'blocked') {
    return {
      ok: false,
      reason: 'blocked',
      blockingPointIds: (review.blocking_point_ids || []).map(Number),
      message: 'Masih ada permintaan berstatus Perlu perbaikan. Tinjau ulang permintaan atau minta revisi.',
    };
  }
  if (state === 'confirmation' && !confirmed) {
    return {
      ok: false,
      reason: 'confirmation_required',
      pendingCount: Number(review.pending || (review.pending_point_ids || []).length || 0),
      pendingPointIds: (review.pending_point_ids || []).map(Number),
      message: `${approveConfirmationReason(review)} Konfirmasi eksplisit diperlukan untuk menyetujui.`,
    };
  }
  const payload = { review_token: token };
  if (confirmed && state === 'confirmation') payload.confirm_unreviewed = 1;
  const text = String(feedback ?? '').trim();
  if (text !== '') payload.feedback_dosen = text;
  return { ok: true, payload };
}

/**
 * Susun ringkasan pesan revisi dari penilaian milik sendiri yang aktif
 * (perlu_perbaikan / catatan). Tinjau nanti & Terima tidak pernah menjadi
 * tugas. Hasil teks boleh disunting pengguna; aturan min. 20 huruf tetap
 * ditegakkan validateRevisiMessage & server.
 */
export function composeRevisiSummary(points) {
  const list = Array.isArray(points) ? points : [];
  const lines = [];
  for (const point of list) {
    if (!point || point.legacy === true) continue;
    const own = point.own_assessment || null;
    const decision = own?.decision;
    if (decision !== 'perlu_perbaikan' && decision !== 'catatan') continue;
    const text = String(point.text || '').trim();
    const note = String(own.note || '').trim();
    const label = text || note;
    if (!label) continue;
    lines.push(note && note !== label ? `${lines.length + 1}. ${label} — ${note}` : `${lines.length + 1}. ${label}`);
  }
  return lines.join('\n');
}

/** Tambahkan teks di akhir pesan; pesan yang sudah ditulis tidak pernah ditimpa. */
export function appendRevisiText(current, addition) {
  const base = String(current ?? '').trimEnd();
  const extra = String(addition ?? '').trim();
  const text = [base, extra].filter(Boolean).join('\n\n');
  if (text.length > REVISI_MAX_LENGTH) {
    return { ok: false, message: `Pesan melebihi ${REVISI_MAX_LENGTH} huruf. Ringkas pesan dulu, lalu coba lagi.` };
  }
  return { ok: true, text };
}

export function validateRevisiMessage(message, requestCount = 0) {
  const text = String(message ?? '').trim();
  // Sudah ada permintaan revisi: pesan umum boleh kosong.
  if (requestCount > 0) return { ok: true };
  if (text.length < REVISI_MIN_LENGTH) {
    return { ok: false, message: `Tulis pesan minimal ${REVISI_MIN_LENGTH} huruf.` };
  }
  return { ok: true };
}

export function revisiPayload({ message, token } = {}) {
  return { feedback_dosen: String(message ?? '').trim(), review_token: token };
}

export function archivePayload({ reason, token } = {}) {
  const payload = { review_token: token };
  const text = String(reason ?? '').trim();
  if (text !== '') payload.archive_reason = text;
  return payload;
}

/** Ambil token & versi dari outcome (camelCase) dalam bentuk hasil penilaian. */
export function decisionTokenVersion(outcome) {
  const value = outcome && typeof outcome === 'object' ? outcome : {};
  const token = value.reviewToken ?? value.review_token;
  const version = value.reviewStateVersion ?? value.review_state_version;
  const result = {};
  if (token != null) result.review_token = token;
  if (version != null) result.review_state_version = version;
  return result;
}

/**
 * Normalisasi respons keputusan JSON (detail & Quick). 409 tidak pernah
 * memindahkan item: blocked/confirmation/stale semuanya `keepItem: true`.
 */
export function normalizeDecisionOutcome(data, status) {
  const d = data || {};
  const ok = status >= 200 && status < 300 && d.ok === true;
  if (ok) {
    return {
      ok: true,
      keepItem: false,
      entryId: d.entry_id ?? null,
      status: d.status ?? null,
      reviewToken: d.review_token ?? null,
      reviewStateVersion: d.review_state_version ?? null,
      next: d.next ?? null,
      message: d.message ?? null,
    };
  }
  const error = d.error || (status === 409 || d.conflict ? 'conflict' : 'request_failed');
  return {
    ok: false,
    keepItem: true,
    error,
    message: d.message || 'Permintaan gagal. Coba lagi.',
    status,
    entryId: d.entry_id ?? null,
    reviewToken: d.review_token ?? null,
    reviewStateVersion: d.review_state_version ?? null,
    blockingPointIds: (d.blocking_point_ids || []).map(Number),
    pendingPointIds: (d.pending_point_ids || []).map(Number),
    pendingCount: d.pending_count != null ? Number(d.pending_count) : null,
    next: null,
  };
}
