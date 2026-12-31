export const PANEL_WIDTH_KEY = 'lb-room-panel-width';
export const PANEL_WIDTH_MIN = 280;
export const PANEL_WIDTH_MAX = 760;
export const PANEL_WIDTH_DEFAULT = 360;
export const STAGE_MIN_WIDTH = 360;

export function clampPanelWidth(value, maxWidth = PANEL_WIDTH_MAX) {
  const capRaw = Number(maxWidth);
  const cap = Math.max(
    PANEL_WIDTH_MIN,
    Math.min(PANEL_WIDTH_MAX, Number.isFinite(capRaw) ? capRaw : PANEL_WIDTH_MAX),
  );
  const hasValue = value !== null && value !== undefined && value !== '';
  const raw = hasValue ? Number(value) : NaN;
  const base = Number.isFinite(raw) ? raw : PANEL_WIDTH_DEFAULT;
  return Math.round(Math.min(cap, Math.max(PANEL_WIDTH_MIN, base)));
}

export function maxPanelWidthFor(containerWidth, railWidth = 0) {
  const width = Number(containerWidth);
  const rail = Number(railWidth);
  if (!Number.isFinite(width)) return PANEL_WIDTH_MAX;
  const avail = width - (Number.isFinite(rail) ? rail : 0) - STAGE_MIN_WIDTH;
  return clampPanelWidth(Number.isFinite(avail) ? avail : PANEL_WIDTH_MIN);
}

export function readPanelWidth(storage = null) {
  try {
    const store = storage || (typeof window !== 'undefined' ? window.localStorage : null);
    if (!store) return PANEL_WIDTH_DEFAULT;
    const stored = store.getItem(PANEL_WIDTH_KEY);
    if (stored == null || stored === '') return PANEL_WIDTH_DEFAULT;
    return clampPanelWidth(stored);
  } catch (e) {
    return PANEL_WIDTH_DEFAULT;
  }
}

export function savePanelWidth(width, storage = null) {
  try {
    const store = storage || (typeof window !== 'undefined' ? window.localStorage : null);
    if (!store) return;
    store.setItem(PANEL_WIDTH_KEY, String(clampPanelWidth(width)));
  } catch (e) { /* abaikan penyimpanan gagal */ }
}

export function resizePanelByKey(key, current, { shiftKey = false, maxWidth = PANEL_WIDTH_MAX } = {}) {
  const step = shiftKey ? 48 : 16;
  const width = clampPanelWidth(current, maxWidth);
  if (key === 'ArrowLeft') return clampPanelWidth(width + step, maxWidth);
  if (key === 'ArrowRight') return clampPanelWidth(width - step, maxWidth);
  if (key === 'Home') return clampPanelWidth(PANEL_WIDTH_MIN, maxWidth);
  if (key === 'End') return clampPanelWidth(maxWidth, maxWidth);
  return null;
}
