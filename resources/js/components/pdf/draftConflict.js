/**
 * Logika murni konflik draf (dapat diuji node --test).
 *
 * Aturan pokok: klien hanya boleh memegang versi server bila isi server pada
 * versi itu sudah menjadi baseline yang dikenal klien, atau dosen memilih
 * menimpa secara eksplisit.
 */
import { appendDraftText, missingDraftVersion } from './feedbackModel.js';

export function normalizeDraftText(value) {
  return String(value ?? '').replace(/\r\n?/g, '\n').trim();
}

export function sameDraftText(a, b) {
  return normalizeDraftText(a) === normalizeDraftText(b);
}

function parseVersion(value) {
  if (value === null || value === undefined || value === '') return null;
  const version = Number(value);
  return Number.isFinite(version) ? version : null;
}

/** Versi respons yang lebih rendah daripada versi terkini diabaikan. */
export function mergeDraftVersion(currentVersion, incomingVersion) {
  const current = parseVersion(currentVersion) ?? 0;
  const incoming = parseVersion(incomingVersion);
  if (incoming === null) return current;
  return incoming < current ? current : incoming;
}

export function isStaleDraftVersion(currentVersion, incomingVersion) {
  const current = parseVersion(currentVersion) ?? 0;
  const incoming = parseVersion(incomingVersion);
  return incoming !== null && incoming < current;
}

export function isDraftVersionConflict(status, data) {
  return Number(status) === 409
    && !!data
    && data.reason === 'draft_version'
    && !!data.draft
    && typeof data.draft === 'object';
}

export function conflictFromResponse(data) {
  const draft = data && data.draft && typeof data.draft === 'object' ? data.draft : {};
  return {
    version: parseVersion(data?.draft_version) ?? 0,
    exists: draft.exists === true,
    feedback_dosen: typeof draft.feedback_dosen === 'string' ? draft.feedback_dosen : '',
    archive_reason: typeof draft.archive_reason === 'string' ? draft.archive_reason : '',
    archive_known: true,
  };
}

/**
 * Pengecualian aman: teks dan alasan arsip server sama persis dengan baseline
 * klien (hanya versi yang naik). Draf yang sudah dibuang bukan pengecualian.
 */
export function isSafeVersionOnlyConflict(data, baselineText, baselineArchive) {
  if (!isDraftVersionConflict(409, data)) return false;
  const draft = data.draft;
  if (draft.exists !== true) return false;
  return String(draft.feedback_dosen ?? '') === String(baselineText ?? '')
    && String(draft.archive_reason ?? '') === String(baselineArchive ?? '');
}

export function classifySaveConflict({
  currentVersion = 0,
  data = null,
  baselineText = '',
  baselineArchive = '',
} = {}) {
  if (!isDraftVersionConflict(409, data)) return { kind: 'other' };
  const incoming = parseVersion(data.draft_version);
  if (incoming !== null && isStaleDraftVersion(currentVersion, incoming)) {
    return { kind: 'stale', version: parseVersion(currentVersion) ?? 0 };
  }
  if (isSafeVersionOnlyConflict(data, baselineText, baselineArchive)) {
    return { kind: 'safe_retry', version: incoming ?? (parseVersion(currentVersion) ?? 0) };
  }
  return { kind: 'conflict', conflict: conflictFromResponse(data) };
}

/**
 * Klasifikasi respons tambah ke draf (onFeedbackAppended).
 * Saat localDirty, isi yang diharapkan = baseline klien + appended.
 */
export function classifyAppendedResponse({
  data = null,
  localText = '',
  baselineText = '',
} = {}) {
  const serverText = data && typeof data.feedback_dosen === 'string' ? data.feedback_dosen : null;
  const addition = data && typeof data.appended === 'string' ? data.appended : '';
  const local = String(localText ?? '');
  const baseline = String(baselineText ?? '');
  const localDirty = local !== baseline;

  if (!localDirty) {
    return {
      localDirty: false,
      matches: true,
      nextLocal: serverText !== null ? serverText : local,
      nextBaseline: serverText !== null ? serverText : null,
      adoptVersion: true,
      conflict: null,
    };
  }

  const expected = appendDraftText(baseline, addition);
  const matches = serverText !== null && sameDraftText(serverText, expected);
  const nextLocal = addition ? appendDraftText(local, addition) : local;
  if (matches) {
    return {
      localDirty: true,
      matches: true,
      nextLocal,
      nextBaseline: serverText,
      adoptVersion: true,
      conflict: null,
    };
  }

  return {
    localDirty: true,
    matches: false,
    nextLocal,
    nextBaseline: null,
    adoptVersion: false,
    conflict: {
      version: parseVersion(data?.draft_version) ?? 0,
      exists: true,
      feedback_dosen: serverText ?? '',
      archive_reason: '',
      archive_known: false,
    },
  };
}

/** onDraftVersion dari hasil missing: abaikan bila teks tidak sama atau versi lebih rendah. */
export function acceptMissingDraftVersion(data, baselineText, currentVersion = 0) {
  const current = parseVersion(currentVersion) ?? 0;
  const candidate = missingDraftVersion(data, baselineText);
  if (candidate === null) return current;
  return mergeDraftVersion(current, candidate);
}

/** Hasil memilih "Pakai draf terbaru"; archive_known:false tidak mengubah alasan arsip lokal. */
export function useServerResult(conflict, localArchiveReason = '') {
  const exists = conflict?.exists === true;
  const text = exists ? String(conflict?.feedback_dosen ?? '') : '';
  const archiveChanged = conflict?.archive_known !== false;
  const archiveReason = archiveChanged
    ? (exists ? String(conflict?.archive_reason ?? '') : '')
    : String(localArchiveReason ?? '');
  return {
    text,
    archiveReason,
    archiveChanged,
    status: exists ? 'Draf tersimpan' : 'Belum ada draf',
  };
}

export function shouldShowConflictArchive(conflict, localArchiveReason = '') {
  if (!conflict || conflict.exists !== true || conflict.archive_known === false) return false;
  const server = String(conflict.archive_reason ?? '');
  if (server === '') return false;
  return server !== String(localArchiveReason ?? '');
}
