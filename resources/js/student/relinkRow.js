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
