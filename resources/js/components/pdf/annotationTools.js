/**
 * Logika murni kontrol PDF & bandingkan (dipakai ui ruang anotasi).
 * Tidak bergantung pada React/Tailwind agar dapat diuji unit.
 */

import { parseZoomPercent } from './zoom.js';

export function zoomLabel(scale) {
  if (scale === 'page-width') return 'Lebar';
  if (scale === 'page-fit') return 'Utuh';
  return `${Math.round(Number(scale) * 100)}%`;
}

/**
 * Keputusan murni untuk input zoom manual:
 * - Enter → commit (nilai valid diterapkan; tidak valid reset ke label skala).
 * - Escape → cancel (nilai ketikan dibatalkan, teks kembali ke skala aktif).
 */
export function zoomInputKeyAction(key) {
  if (key === 'Enter') return 'commit';
  if (key === 'Escape') return 'cancel';
  return null;
}

export function resolveZoomCommit(value, scale) {
  const raw = String(value || '').trim().toLowerCase();
  let next = null;
  if (raw === 'lebar' || raw === 'pas' || raw === 'fit' || raw === 'pas lebar') next = 'page-width';
  else if (raw === 'utuh' || raw === 'page' || raw === 'halaman penuh') next = 'page-fit';
  else next = parseZoomPercent(value);
  if (next === null) {
    return { apply: false, scale: null, text: zoomLabel(scale) };
  }
  return { apply: true, scale: next, text: zoomLabel(next) };
}

export function zoomBlurPlan({ cancelNext = false, value, scale } = {}) {
  if (cancelNext) return { apply: false, scale: null, text: zoomLabel(scale) };
  return resolveZoomCommit(value, scale);
}

export function nextZoomScale(scale, direction, viewerScale) {
  const start = typeof scale === 'number' ? scale : (Number(viewerScale) || 1);
  const percent = Math.max(10, Math.min(400, Math.round(start * 100) + direction * 20));
  return percent / 100;
}

export function pageTopScroll(viewer, page) {
  try {
    const div = viewer?.getPageView?.(page - 1)?.div;
    const container = viewer?.container;
    if (!div || !container || !Number.isInteger(page) || page < 1) return null;
    const r = div.getBoundingClientRect();
    const cr = container.getBoundingClientRect();
    return container.scrollTop + (r.top - cr.top);
  } catch (e) {
    return null;
  }
}

export function computeCompareScroll({
  fromTop,
  fromLock = null,
  toLock = null,
  fromMax,
  toMax,
}) {
  let target;
  let locked = false;
  if (fromLock != null && toLock != null) {
    target = toLock + (fromTop - fromLock);
    locked = true;
  } else {
    if (fromMax <= 0 || toMax <= 0) return { top: 0, loose: false, usable: false };
    target = (fromTop / fromMax) * toMax;
  }
  const max = Math.max(0, toMax);
  const top = Math.max(0, Math.min(max, target));
  return { top, loose: locked ? Math.abs(top - target) > 2 : false, usable: true };
}
