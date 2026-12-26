/**
 * Guard draf belum tersimpan untuk perpindahan Quick Review dan keluar
 * halaman. Murni (tanpa DOM) agar bisa diuji unit; komponen yang memutuskan
 * dialog dan navigasi.
 */
import { unsavedDraftPointIds } from './assessment.js';
import { unsavedReplyDrafts } from './threadDrafts.js';

function normalizeText(value) {
  return String(value ?? '').trim();
}

/** Draf yang dikirim ke server sudah sama dengan draf yang sedang diedit? */
export function draftMatchesSent(currentDraft, sentSnapshot) {
  if (!currentDraft || !sentSnapshot) return false;
  return normalizeText(currentDraft.decision) === normalizeText(sentSnapshot.decision)
    && normalizeText(currentDraft.note) === normalizeText(sentSnapshot.note);
}

/**
 * Alasan-alasan pekerjaan belum tersimpan yang akan hilang saat pindah item
 * Quick Review / keluar halaman.
 */
export function unsavedWorkReasons({
  threads, points, drafts, pendingAnnotation, newPoint, revisiMessage, revisiBaseline, archiveReason, archiveBaseline,
} = {}) {
  const reasons = [];
  if (Array.isArray(threads)) {
    const replies = unsavedReplyDrafts(threads, drafts);
    if (replies.length > 0) {
      reasons.push({ type: 'reply', items: replies, keys: replies.map((r) => r.key), count: replies.length });
    }
  } else {
    const pointIds = unsavedDraftPointIds(points, drafts);
    if (pointIds.length > 0) {
      reasons.push({ type: 'assessment', pointIds, count: pointIds.length });
    }
  }
  if (pendingAnnotation && (normalizeText(newPoint?.note) !== '' || (newPoint?.decision && newPoint.decision !== 'perlu_perbaikan'))) {
    reasons.push({ type: 'new_point', count: 1 });
  }
  if (normalizeText(revisiMessage) !== normalizeText(revisiBaseline)) {
    reasons.push({ type: 'revisi_message', count: 1 });
  }
  if (normalizeText(archiveReason) !== normalizeText(archiveBaseline)) {
    reasons.push({ type: 'archive_reason', count: 1 });
  }
  return reasons;
}

export function hasUnsavedWork(options) {
  return unsavedWorkReasons(options).length > 0;
}

/** Perlu prompt sebelum mengikuti tautan navigasi? */
export function shouldGuardNavigation(dirty, targetUrl, currentUrl) {
  if (!dirty) return false;
  const target = String(targetUrl ?? '');
  const current = String(currentUrl ?? '');
  if (target === '' || target === '#') return false;
  if (target === current) return false;
  return true;
}
