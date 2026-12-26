/**
 * Reducer murni untuk draf balasan/ubahan panel Catatan.
 * Dipisahkan dari hook React agar dapat diuji dengan node --test dan agar
 * ketikan tetap ada saat kartu di-unmount (saring, lipat grup, ganti tab,
 * tutup panel, atau daftar dimuat ulang).
 */

export const EMPTY_DRAFT = Object.freeze({
  replying: false,
  replyText: '',
  editing: false,
  editText: '',
  editOriginal: '',
});

function keyOf(id) {
  return String(id);
}

export function draftEntry(state, id) {
  return (state && state[keyOf(id)]) || EMPTY_DRAFT;
}

function same(a, b) {
  return a.replying === b.replying
    && a.replyText === b.replyText
    && a.editing === b.editing
    && a.editText === b.editText
    && a.editOriginal === b.editOriginal;
}

function withEntry(state, id, next) {
  const key = keyOf(id);
  const current = state[key] || EMPTY_DRAFT;
  if (same(current, next)) return state;
  return { ...state, [key]: next };
}

function withoutEntry(state, id) {
  const key = keyOf(id);
  if (!state[key]) return state;
  const next = { ...state };
  delete next[key];
  return next;
}

export function draftReducer(state, action) {
  const current = state || {};
  const id = action?.id;
  if (id == null) return current;
  const entry = draftEntry(current, id);
  switch (action.type) {
    case 'startReply':
      return withEntry(current, id, { ...entry, replying: true });
    case 'setReply':
      return withEntry(current, id, { ...entry, replying: true, replyText: String(action.text ?? '') });
    case 'cancelReply':
      if (!entry.replying && entry.replyText === '') return current;
      return withEntry(current, id, { ...entry, replying: false, replyText: '' });
    case 'startEdit': {
      if (entry.editing) {
        return withEntry(current, id, { ...entry, editing: true });
      }
      const original = String(action.original ?? '');
      return withEntry(current, id, {
        ...entry,
        editing: true,
        editText: original,
        editOriginal: original,
      });
    }
    case 'setEdit':
      return withEntry(current, id, { ...entry, editing: true, editText: String(action.text ?? '') });
    case 'cancelEdit':
      if (!entry.editing && entry.editText === '' && entry.editOriginal === '') return current;
      return withEntry(current, id, {
        ...entry,
        editing: false,
        editText: '',
        editOriginal: '',
      });
    case 'clearReply':
      if (!entry.replying && entry.replyText === '') return current;
      return withEntry(current, id, { ...entry, replying: false, replyText: '' });
    case 'clearEdit':
      if (!entry.editing && entry.editText === '' && entry.editOriginal === '') return current;
      return withEntry(current, id, {
        ...entry,
        editing: false,
        editText: '',
        editOriginal: '',
      });
    case 'clear':
      return withoutEntry(current, id);
    default:
      return current;
  }
}

export function draftIsUnsaved(entry = EMPTY_DRAFT) {
  if (!entry) return false;
  const replyHasText = String(entry.replyText || '').trim().length > 0;
  const editChanged = String(entry.editText || '').trim() !== String(entry.editOriginal || '').trim();
  return replyHasText || editChanged;
}

export function hasUnsavedDrafts(state = {}) {
  return Object.values(state || {}).some((entry) => draftIsUnsaved(entry));
}

/**
 * Penanda permintaan berjalan per id dan aksi (mis. balasan/ubahan/hapus).
 * Disimpan di tingkat ruang agar tetap ada saat kartu di-unmount/remount.
 */
export function busyKey(id, action) {
  return `${String(id)}:${String(action)}`;
}

export function isBusyFor(busy, id, action) {
  if (!busy || typeof busy !== 'object') return false;
  if (action == null) {
    const prefix = `${String(id)}:`;
    return Object.keys(busy).some((key) => key.startsWith(prefix));
  }
  return !!busy[busyKey(id, action)];
}

export function beginBusy(busy, id, action) {
  const current = busy || {};
  const key = busyKey(id, action);
  if (current[key]) return current;
  return { ...current, [key]: true };
}

export function endBusy(busy, id, action) {
  const current = busy || {};
  const key = busyKey(id, action);
  if (!current[key]) return current;
  const next = { ...current };
  delete next[key];
  return next;
}
