/**
 * Rencana pelepasan tautan anotasi basi pada baris riwayat_perbaikan sebelum
 * relink lewat POST anotasi dengan row_id. Murni, tanpa React/DOM.
 */
export function detachRowAnnotationLink(rows, rowId) {
  const key = rowId == null ? '' : String(rowId);
  if (!key) return { rows, changed: false };
  let changed = false;
  const next = (Array.isArray(rows) ? rows : []).map((row) => {
    if (!row || typeof row !== 'object') return row;
    if (String(row.row_id ?? '') !== key) return row;
    if (!row.anotasi_comment_id) return row;
    changed = true;
    return { ...row, anotasi_comment_id: null };
  });
  return { rows: changed ? next : rows, changed };
}

function emptyId(value) {
  return value === null || value === undefined || String(value).trim() === '';
}

function requestIdOf(targetRequest) {
  if (!targetRequest || typeof targetRequest !== 'object') return null;
  const value = targetRequest.requestId ?? targetRequest.id ?? null;
  return emptyId(value) ? null : String(value);
}

/**
 * Target baris untuk relink membawa identitas permintaan asalnya dan token
 * pilihan. Permintaan lain tidak boleh memakai row ID ini; tanpa jalur
 * permintaan (relink dari tab Catatan) target tetap dipakai.
 */
export function createRowTarget(rowId, row = null, token = null) {
  if (emptyId(rowId)) return null;
  const requestId = row && typeof row === 'object' && !emptyId(row.review_request_id)
    ? String(row.review_request_id)
    : null;
  return {
    rowId: String(rowId),
    requestId,
    token: token === null || token === undefined ? null : token,
  };
}

export function rowIdForRequestTarget(rowTarget, targetRequest) {
  if (!rowTarget || emptyId(rowTarget.rowId)) return null;
  if (!targetRequest) return rowTarget.rowId;
  const requestId = requestIdOf(targetRequest);
  if (!requestId || emptyId(rowTarget.requestId)) return null;
  return String(rowTarget.requestId) === requestId ? rowTarget.rowId : null;
}

/**
 * Rencana pembersihan target setelah percobaan simpan berhasil. Hanya target
 * dengan token identitas percobaan yang sama yang dibersihkan; pilihan baru
 * yang dibuat pengguna selama operasi berjalan dipertahankan.
 */
export function consumedTargetPlan({
  identity = null,
  currentRowTarget = null,
  currentRequestToken = null,
  currentRequest = null,
} = {}) {
  if (!identity || typeof identity !== 'object') {
    return { clearRow: false, clearRequest: false };
  }
  const clearRow = identity.rowToken !== null && identity.rowToken !== undefined
    && !!currentRowTarget
    && currentRowTarget.token === identity.rowToken;
  const clearRequest = identity.requestToken !== null && identity.requestToken !== undefined
    && currentRequestToken === identity.requestToken
    && String(currentRequest?.requestId ?? '') === String(identity.requestId ?? '');
  return { clearRow, clearRequest };
}
