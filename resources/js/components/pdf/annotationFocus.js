/**
 * Utilitas fokus & latar untuk AnnotationRoom (dialog modal layar penuh).
 * Modul murni (tanpa React) agar dapat diuji langsung dengan node --test.
 */

export const FOCUSABLE_SELECTOR = [
  'a[href]',
  'area[href]',
  'button',
  'input',
  'select',
  'textarea',
  'iframe',
  'object',
  'embed',
  'summary',
  'audio[controls]',
  'video[controls]',
  '[contenteditable="true"]',
  '[tabindex]',
].join(',');

/**
 * Indeks elemen fokus tujuan saat Tab/Shift+Tab, atau null bila biarkan
 * browser memindahkan fokus secara default (masih di dalam daftar).
 * -1 berarti tidak ada elemen fokus (fokuskan container room).
 */
export function trapTargetIndex(count, activeIndex, backwards) {
  if (!Number.isFinite(count) || count <= 0) return -1;
  if (!Number.isFinite(activeIndex) || activeIndex < 0) return backwards ? count - 1 : 0;
  if (backwards) return activeIndex <= 0 ? count - 1 : null;
  return activeIndex >= count - 1 ? 0 : null;
}

export function isElementFocusable(el) {
  if (!el || el.nodeType !== 1) return false;
  if (el.disabled) return false;
  if (el.getAttribute('aria-hidden') === 'true') return false;
  if (typeof el.closest === 'function' && el.closest('[inert]')) return false;
  if (el.tagName === 'INPUT' && (el.getAttribute('type') || '').toLowerCase() === 'hidden') return false;
  if (el.hasAttribute('hidden')) return false;
  if (typeof el.closest === 'function') {
    if (el.closest('[hidden]')) return false;
    const closedDetails = el.closest('details:not([open])');
    if (closedDetails) {
      const summary = closedDetails.querySelector(':scope > summary');
      if (!summary || !summary.contains(el)) return false;
    }
  }
  const tabindex = el.getAttribute('tabindex');
  if (tabindex != null && Number(tabindex) < 0) return false;
  if (typeof window !== 'undefined' && window.getComputedStyle) {
    const style = window.getComputedStyle(el);
    if (style.display === 'none' || style.visibility === 'hidden' || style.visibility === 'collapse') return false;
  }
  if (typeof el.getClientRects === 'function' && el.getClientRects().length === 0) return false;
  return true;
}

export function getFocusableElements(root) {
  if (!root || typeof root.querySelectorAll !== 'function') return [];
  return Array.from(root.querySelectorAll(FOCUSABLE_SELECTOR)).filter(isElementFocusable);
}

/**
 * Ruang lingkup trap fokus: overlay modal yang dirender DI DALAM shell
 * (mis. dialog Konteks Lama bertanda data-room-overlay) menjadi scope
 * aktif selama terbuka; bila tidak ada, scope adalah shell room sendiri.
 */
export function focusScopeElement(scope) {
  if (!scope) return null;
  if (typeof scope.querySelector === 'function') {
    try {
      const overlay = scope.querySelector('[data-room-overlay]');
      if (overlay) return overlay;
    } catch (e) { /* abaikan */ }
  }
  return scope;
}

/**
 * Sibling latar di sepanjang rantai leluhur room sampai body. Rantai leluhur
 * yang memuat room sendiri tidak pernah dimasukkan.
 */
export function backgroundSiblings(roomEl, root = null) {
  const body = root || roomEl?.ownerDocument?.body || null;
  const out = [];
  let node = roomEl;
  while (node && node !== body) {
    const parent = node.parentElement;
    if (!parent) break;
    const children = parent.children || [];
    for (let i = 0; i < children.length; i += 1) {
      const child = children[i];
      if (child !== node) out.push(child);
    }
    node = parent;
  }
  return out;
}

/**
 * Jadikan latar inert + aria-hidden selama room terbuka; kembalikan fungsi
 * pemulih yang mengembalikan atribut persis seperti semula. MutationObserver
 * hanya memantau childList langsung tiap leluhur agar sibling baru ikut inert.
 */
export function applyBackgroundInert(roomEl, root = null) {
  const records = [];
  const seen = new Set();
  const mark = (el) => {
    if (!el || seen.has(el)) return;
    seen.add(el);
    records.push({
      el,
      inert: el.getAttribute('inert'),
      ariaHidden: el.getAttribute('aria-hidden'),
    });
    if (!el.hasAttribute('inert')) el.setAttribute('inert', '');
    if (el.getAttribute('aria-hidden') !== 'true') el.setAttribute('aria-hidden', 'true');
  };
  const markAll = () => {
    for (const sibling of backgroundSiblings(roomEl, root)) mark(sibling);
  };
  markAll();

  let observer = null;
  const body = root || roomEl?.ownerDocument?.body || null;
  if (typeof MutationObserver !== 'undefined' && roomEl) {
    const parents = [];
    let node = roomEl;
    while (node && node !== body) {
      const parent = node.parentElement;
      if (!parent) break;
      if (!parents.includes(parent)) parents.push(parent);
      node = parent;
    }
    if (parents.length) {
      observer = new MutationObserver(() => { markAll(); });
      for (const parent of parents) observer.observe(parent, { childList: true });
    }
  }

  let restored = false;
  return () => {
    if (restored) return;
    restored = true;
    if (observer) observer.disconnect();
    for (let i = records.length - 1; i >= 0; i -= 1) {
      const { el, inert, ariaHidden } = records[i];
      if (inert === null) el.removeAttribute('inert');
      else el.setAttribute('inert', inert);
      if (ariaHidden === null) el.removeAttribute('aria-hidden');
      else el.setAttribute('aria-hidden', ariaHidden);
    }
  };
}
