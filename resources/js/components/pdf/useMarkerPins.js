import { useEffect } from 'react';
import { markerNumbers } from './shellModel.js';

/**
 * Menempelkan penanda nomor (nomor kartu) pada setiap halaman PDF sesuai
 * koordinat ternormalisasi anotasi. Elemen DOM dipakai ulang (tidak dihapus
 * dan dibuat ulang saat redraw) agar fokus keyboard pada penanda tidak hilang.
 */
export function useMarkerPins({ scopeSelector, items, onOpen, labelFor = null, ariaLabelFor = null, focusable = false }) {
  useEffect(() => {
    const scope = scopeSelector ? document.querySelector(scopeSelector) : null;
    if (!scope || !Array.isArray(items) || items.length === 0) return undefined;
    let cancelled = false;
    let raf = 0;
    let lateTimer = 0;

    const desiredPins = () => {
      const nums = markerNumbers(items);
      const map = new Map();
      items.forEach((item) => {
        if (item.page == null) return;
        const pageEl = scope.querySelector(`.page[data-page-number="${Number(item.page)}"]`);
        if (!pageEl) return;
        const number = nums[String(item.id)];
        if (!number) return;
        const raw = labelFor ? labelFor(item, number) : number;
        const label = String(raw ?? number);
        const key = String(item.id ?? '');
        map.set(key, { key, label, pageEl, item, number });
      });
      return map;
    };

    const draw = () => {
      if (cancelled) return;
      const desired = desiredPins();
      const existing = new Map();
      scope.querySelectorAll('.annotation-pin--dom').forEach((el) => {
        const key = el.dataset.markerFor || '';
        if (desired.has(key) && !existing.has(key)) existing.set(key, el);
        else el.remove();
      });
      desired.forEach(({ key, label, pageEl, item, number }) => {
        let pin = existing.get(key);
        if (!pin) {
          pin = document.createElement('button');
          pin.type = 'button';
          pin.tabIndex = focusable ? 0 : -1;
          pin.className = 'annotation-pin annotation-pin--dom';
          pin.dataset.markerFor = key;
          pin.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            onOpen?.(item);
          });
        }
        if (pin.textContent !== label) pin.textContent = label;
        const aria = ariaLabelFor ? ariaLabelFor(item, number) : `Catatan #${label}`;
        if (pin.getAttribute('aria-label') !== aria) pin.setAttribute('aria-label', aria);
        const x2 = Number.isFinite(Number(item.x2)) ? Number(item.x2) : 0.9;
        const y1 = Number.isFinite(Number(item.y1)) ? Number(item.y1) : 0;
        const left = `calc(${Math.max(0, Math.min(1, x2)) * 100}% - 4px)`;
        const top = `calc(${Math.max(0, Math.min(1, y1)) * 100}% - 10px)`;
        if (pin.style.left !== left) pin.style.left = left;
        if (pin.style.top !== top) pin.style.top = top;
        if (pin.parentElement !== pageEl) pageEl.appendChild(pin);
      });
    };

    const schedule = () => {
      window.cancelAnimationFrame(raf);
      raf = window.requestAnimationFrame(draw);
    };

    schedule();
    lateTimer = window.setTimeout(draw, 600);
    const observer = new MutationObserver((mutations) => {
      const onlyPins = mutations.every((m) => {
        const nodes = [...m.addedNodes, ...m.removedNodes];
        return nodes.length > 0 && nodes.every((n) => n.nodeType === 1 && n.classList?.contains('annotation-pin--dom'));
      });
      if (!onlyPins) schedule();
    });
    observer.observe(scope, { childList: true, subtree: true });
    window.addEventListener('resize', schedule);
    return () => {
      cancelled = true;
      window.cancelAnimationFrame(raf);
      window.clearTimeout(lateTimer);
      observer.disconnect();
      window.removeEventListener('resize', schedule);
      scope.querySelectorAll('.annotation-pin--dom').forEach((el) => el.remove());
    };
  }, [scopeSelector, items, onOpen, labelFor, ariaLabelFor, focusable]);
}
