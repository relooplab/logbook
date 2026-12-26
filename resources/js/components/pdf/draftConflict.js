/**
 * Logika murni konflik draf (dapat diuji node --test).
 *
 * Aturan pokok: klien hanya boleh memegang versi server bila isi server pada
 * versi itu sudah menjadi baseline yang dikenal klien, atau dosen memilih
 * menimpa secara eksplisit.
 */

export const STALE_DRAFT_MESSAGE = 'Draf berubah saat permintaan berjalan. Klik Simpan Draf untuk memeriksa.';
export const DRAFT_REQUEST_TIMEOUT_MS = 30000;
export const DRAFT_TIMEOUT_MESSAGE = 'Server tidak menjawab dalam 30 detik. Draf mungkin sudah berubah; klik Simpan Draf untuk memeriksa.';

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

export function latestKnownDraftVersion(clientVersion, panelVersion = 0) {
  return Math.max(parseVersion(clientVersion) ?? 0, parseVersion(panelVersion) ?? 0);
}

export function isStaleResponseVersion(clientVersion, panelVersion, incomingVersion) {
  return isStaleDraftVersion(latestKnownDraftVersion(clientVersion, panelVersion), incomingVersion);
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

function draftHasArchiveField(draft) {
  if (!draft || typeof draft !== 'object') return false;
  if (!Object.prototype.hasOwnProperty.call(draft, 'archive_reason')) return false;
  return draft.archive_reason === null || typeof draft.archive_reason === 'string';
}

function draftHasFeedbackField(draft) {
  if (!draft || typeof draft !== 'object') return false;
  if (!Object.prototype.hasOwnProperty.call(draft, 'feedback_dosen')) return false;
  return draft.feedback_dosen === null || typeof draft.feedback_dosen === 'string';
}

/**
 * Klasifikasi respons 409 draft_version setelah permintaan sebelumnya habis
 * waktu. Hanya kecocokan persis yang boleh mengenali tulisan sendiri:
 * - jenis 'save': draf server ada, teks DAN alasan arsip persis sama dengan
 *   yang dikirim saat timeout;
 * - jenis 'discard': draf server sudah tidak ada dan yang diingat discard.
 * Selain itu tidak pernah mengambil versi server.
 */
function retryVersion(value) {
  if (typeof value !== 'number' || !Number.isFinite(value) || !Number.isInteger(value) || value < 0) {
    return null;
  }
  return value;
}

export function classifyTimedOutDraftRetry({ kind = '', remembered = null, data = null } = {}) {
  if (!isDraftVersionConflict(409, data)) return { match: false };
  if (!remembered || typeof remembered !== 'object' || remembered.kind !== kind) {
    return { match: false };
  }
  const rememberedVersion = retryVersion(remembered.version);
  const incomingVersion = retryVersion(data.draft_version);
  if (rememberedVersion === null || incomingVersion === null) return { match: false };
  if (incomingVersion !== rememberedVersion + 1) return { match: false };
  const draft = data.draft;
  if (kind === 'save') {
    if (draft.exists !== true) return { match: false };
    if (!draftHasFeedbackField(draft) || !draftHasArchiveField(draft)) {
      return { match: false };
    }
    const text = String(draft.feedback_dosen ?? '');
    const archive = String(draft.archive_reason ?? '');
    if (text !== String(remembered.text ?? '') || archive !== String(remembered.archive ?? '')) {
      return { match: false };
    }
    return {
      match: true,
      kind: 'save',
      version: incomingVersion,
      text,
      archive,
    };
  }
  if (kind === 'discard') {
    if (draft.exists !== false) return { match: false };
    return {
      match: true,
      kind: 'discard',
      version: incomingVersion,
    };
  }
  return { match: false };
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
  return server !== String(localArchiveReason ?? '');
}
