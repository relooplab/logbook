/**
 * Pintasan keyboard & ingatan poin terakhir (murni):
 * - pintasan diabaikan saat fokus di input/textarea/select/contenteditable.
 * - kunci ingatan poin per akun + entri + versi.
 */

export function isTypingTarget(el) {
  if (!el) return false;
  const tag = String(el.tagName || '').toUpperCase();
  if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return true;
  if (el.isContentEditable === true) return true;
  if (typeof el.closest === 'function') {
    try {
      if (el.closest('[contenteditable="true"], [role="textbox"], input, textarea, select')) return true;
    } catch (e) { /* abaikan */ }
  }
  return false;
}

export function resolveShortcut(event, { hasSelectableText = true } = {}) {
  if (!event) return null;
  if (event.defaultPrevented || event.isComposing) return null;
  if (event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return null;
  if (isTypingTarget(event.target)) return null;
  const key = String(event.key || '').toLowerCase();
  if (key === 't') return hasSelectableText === false ? null : 'mode-text';
  if (key === 'a') return 'mode-area';
  if (key === 'j') return 'next-point';
  if (key === 'k') return 'prev-point';
  if (key === 'f') return 'toggle-focus';
  return null;
}

export function lastPointKey({ userId, entryId, version } = {}) {
  return `lb-last-point:${userId ?? ''}:${entryId ?? ''}:${version ?? 1}`;
}

export function saveLastPoint(storage, key, pointId) {
  if (!storage || !key) return false;
  const n = Number(pointId);
  if (!Number.isInteger(n) || n < 1) return false;
  try {
    storage.setItem(key, String(n));
    return true;
  } catch (e) {
    return false;
  }
}

export function loadLastPoint(storage, key) {
  if (!storage || !key) return null;
  try {
    const raw = storage.getItem(key);
    if (raw === null || raw === undefined || raw === '') return null;
    const n = Number(raw);
    return Number.isInteger(n) && n >= 1 ? n : null;
  } catch (e) {
    return null;
  }
}
