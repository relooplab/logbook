import { useCallback, useEffect, useRef, useState } from 'react';
import { computeCompareScroll, pageTopScroll } from './annotationTools.js';

/**
 * Sinkron gulir dua arah dan kunci pasangan halaman untuk mode Bandingkan.
 * - Tanpa kunci: proporsional terhadap tinggi scroll.
 * - Dengan kunci: offset relatif terhadap snapshot halaman terkunci; bila sisi
 *   pengikut mentok, status "longgar" ditampilkan lalu tersambung lagi saat
 *   sisi penggerak kembali ke jangkauan.
 */

export { computeCompareScroll, pageTopScroll };

export default function useCompareSync({
  enabled,
  syncOn,
  onSyncChange,
  getNewViewer,
  getOldViewer,
  readyNew,
  readyOld,
  rebaseKey,
}) {
  const [pageLock, setPageLock] = useState(null);
  const [lockLoose, setLockLoose] = useState(false);
  const lockLooseRef = useRef(false);
  const syncingRef = useRef(false);
  const gettersRef = useRef({ getNewViewer, getOldViewer });
  gettersRef.current = { getNewViewer, getOldViewer };

  const setLoose = useCallback((value) => {
    if (lockLooseRef.current === value) return;
    lockLooseRef.current = value;
    setLockLoose(value);
  }, []);

  // Lepas kunci saat banding ditutup.
  useEffect(() => {
    if (!enabled) {
      setPageLock(null);
      setLoose(false);
    }
  }, [enabled, setLoose]);

  // Rebase offset kunci saat skala/zoom berubah (tinggi halaman berubah).
  useEffect(() => {
    setPageLock((current) => {
      if (!current) return current;
      const va = gettersRef.current.getNewViewer?.();
      const vb = gettersRef.current.getOldViewer?.();
      if (!va || !vb) return current;
      const sa = pageTopScroll(va, current.aPage);
      const sb = pageTopScroll(vb, current.bPage);
      if (sa === null || sb === null) return current;
      if (Math.abs(sa - current.scrollA) < 0.5 && Math.abs(sb - current.scrollB) < 0.5) return current;
      return { ...current, scrollA: sa, scrollB: sb };
    });
    setLoose(false);
  }, [rebaseKey, setLoose]);

  // Pasang listener scroll dua arah.
  useEffect(() => {
    if (!enabled || !syncOn) return undefined;
    const va = gettersRef.current.getNewViewer?.();
    const vb = gettersRef.current.getOldViewer?.();
    const a = va?.container;
    const b = vb?.container;
    if (!a || !b || a === b) return undefined;

    const apply = (from, to, fromLock, toLock) => {
      if (syncingRef.current) return;
      const fromMax = from.scrollHeight - from.clientHeight;
      const toMax = to.scrollHeight - to.clientHeight;
      const result = computeCompareScroll({
        fromTop: from.scrollTop,
        fromLock,
        toLock,
        fromMax,
        toMax,
      });
      if (!result.usable) return;
      if (Math.abs(to.scrollTop - result.top) < 2) {
        setLoose(result.loose);
        return;
      }
      setLoose(result.loose);
      syncingRef.current = true;
      to.scrollTop = result.top;
      window.requestAnimationFrame(() => { syncingRef.current = false; });
    };
    const onNew = () => apply(a, b, pageLock ? pageLock.scrollA : null, pageLock ? pageLock.scrollB : null);
    const onOld = () => apply(b, a, pageLock ? pageLock.scrollB : null, pageLock ? pageLock.scrollA : null);
    a.addEventListener('scroll', onNew, { passive: true });
    b.addEventListener('scroll', onOld, { passive: true });
    return () => {
      a.removeEventListener('scroll', onNew);
      b.removeEventListener('scroll', onOld);
    };
  }, [enabled, syncOn, readyNew, readyOld, pageLock, setLoose]);

  const lockAt = useCallback((aPage, bPage) => {
    const va = gettersRef.current.getNewViewer?.();
    const vb = gettersRef.current.getOldViewer?.();
    if (!va || !vb) return false;
    const maxA = va.pagesCount || 0;
    const maxB = vb.pagesCount || 0;
    if (!Number.isInteger(aPage) || aPage < 1 || (maxA > 0 && aPage > maxA)) return false;
    if (!Number.isInteger(bPage) || bPage < 1 || (maxB > 0 && bPage > maxB)) return false;
    const sa = pageTopScroll(va, aPage);
    const sb = pageTopScroll(vb, bPage);
    if (sa === null || sb === null) return false;
    try { va.container.scrollTop = sa; } catch (e) { /* abaikan */ }
    try { vb.container.scrollTop = sb; } catch (e) { /* abaikan */ }
    if (!syncOn) onSyncChange?.(true);
    setPageLock({ aPage, bPage, scrollA: sa, scrollB: sb });
    setLoose(false);
    return true;
  }, [syncOn, onSyncChange, setLoose]);

  const lockCurrent = useCallback((fallbackA, fallbackB) => {
    const va = gettersRef.current.getNewViewer?.();
    const vb = gettersRef.current.getOldViewer?.();
    if (!va || !vb) return false;
    return lockAt(Number(va.currentPageNumber || fallbackA || 1), Number(vb.currentPageNumber || fallbackB || 1));
  }, [lockAt]);

  const lockManual = useCallback((aPage, bPage) => lockAt(Number(aPage), Number(bPage)), [lockAt]);

  const unlock = useCallback(() => {
    setPageLock(null);
    setLoose(false);
  }, [setLoose]);

  const toggleSync = useCallback(() => {
    onSyncChange?.(!syncOn);
  }, [syncOn, onSyncChange]);

  return {
    pageLock,
    lockLoose,
    lockCurrent,
    lockManual,
    unlock,
    toggleSync,
  };
}
