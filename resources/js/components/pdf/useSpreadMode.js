import { useCallback, useEffect, useRef, useState } from 'react';

import { captureSpreadAnchor, centerPdfSpread } from './viewPosition.js';

const PREF_KEY = 'pdf-spread';

function readSpreadPref() {
  try {
    return window.localStorage.getItem(PREF_KEY) === '1';
  } catch (e) {
    return false;
  }
}

/**
 * Mode dua halaman (desktop) dengan pemusatan ulang bertahap setelah PDF.js
 * menata ulang halaman. `enabled=false` menampilkan satu halaman tanpa
 * mengubah preferensi yang tersimpan di localStorage.
 */
export function useSpreadMode({ getUtils, ready, docKey, enabled = true }) {
  const [prefOn, setPrefOn] = useState(readSpreadPref);
  const getUtilsRef = useRef(getUtils);
  getUtilsRef.current = getUtils;

  useEffect(() => {
    if (!enabled) return;
    try { window.localStorage.setItem(PREF_KEY, prefOn ? '1' : '0'); } catch (e) { /* abaikan */ }
  }, [prefOn, enabled]);

  const setSpreadOn = useCallback((value) => {
    if (!enabled) return;
    setPrefOn((current) => (typeof value === 'function' ? value(current) : value));
  }, [enabled]);

  const spreadOn = enabled ? prefOn : false;

  useEffect(() => {
    const utils = getUtilsRef.current?.();
    const viewer = utils?.getViewer?.();
    if (!viewer || typeof viewer.spreadMode === 'undefined') return undefined;
    if (viewer.spreadMode === (spreadOn ? 1 : 0)) return undefined;
    // Layout PDF.js (render halaman + hitung ulang skala) berjalan asinkron
    // setelah spreadMode diganti, jadi pemusatan sekali-tebak basi.
    // Pusatkan ulang sampai layout stabil / batas waktu tercapai.
    const anchor = captureSpreadAnchor(viewer);
    viewer.spreadMode = spreadOn ? 1 : 0;
    const bus = utils?.getEventBus?.();
    const t0 = Date.now();
    const TIME_BUDGET_MS = 2000;
    const MAX_FRAMES = 15;
    let settled = false;
    let frames = 0;
    let raf = 0;
    function cleanup() {
      settled = true;
      cancelAnimationFrame(raf);
      if (bus) {
        try { bus.off('pagerendered', onRendered); } catch (e) { /* abaikan */ }
        try { bus.off('pagesloaded', onRendered); } catch (e) { /* abaikan */ }
      }
    }
    function recenter() {
      if (settled) return false;
      if (centerPdfSpread(viewer, anchor)) return true;
      if (!spreadOn && anchor) {
        try { getUtilsRef.current?.()?.goToPage?.(anchor.page); return true; } catch (e) { /* abaikan */ }
      }
      return false;
    }
    function onRendered() {
      if (settled || Date.now() - t0 > TIME_BUDGET_MS) { cleanup(); return; }
      recenter();
    }
    function tick() {
      if (settled) return;
      if (frames++ > MAX_FRAMES || Date.now() - t0 > TIME_BUDGET_MS) { cleanup(); return; }
      recenter();
      raf = requestAnimationFrame(tick);
    }
    recenter();
    if (bus) {
      try { bus.on('pagerendered', onRendered); } catch (e) { /* abaikan */ }
      try { bus.on('pagesloaded', onRendered); } catch (e) { /* abaikan */ }
    }
    raf = requestAnimationFrame(tick);
    return cleanup;
  }, [spreadOn, ready, docKey, enabled]);

  return { spreadOn, setSpreadOn };
}

export default useSpreadMode;
