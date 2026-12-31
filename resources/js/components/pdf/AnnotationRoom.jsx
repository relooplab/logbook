import React, { createContext, useCallback, useContext, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import {
  ArrowLeft, BookOpen, Check, Columns2, Download, FileText, Keyboard, ListTree, Maximize, Minimize, Moon, PanelRight, Search,
  Sparkles, Sun, X,
} from 'lucide-react';
import { applyBackgroundInert, focusScopeElement, getFocusableElements, trapTargetIndex } from './annotationFocus.js';
import { SHORTCUT_ITEMS } from './shellModel.js';
import { normalizeMenuSeparators, splitHeaderMenuItems } from './viewMenuModel.js';
import {
  PANEL_WIDTH_DEFAULT,
  PANEL_WIDTH_MAX,
  PANEL_WIDTH_MIN,
  clampPanelWidth,
  maxPanelWidthFor,
  readPanelWidth,
  resizePanelByKey,
  savePanelWidth,
} from './panelWidth.js';

/**
 * Shell ruang anotasi PDF layar penuh bersama (mahasiswa & dosen, viewer
 * "Buka PDF" dan ruang anotasi formulir/peninjauan).
 *
 * - Bilah atas tunggal 56 px: kembali, nama berkas + versi/status, tombol
 *   panel Catatan + jumlah, satu tombol utama sesuai peran, menu ⋯.
 * - Bilah alat PDF berupa kapsul mengambang di bawah tengah area PDF.
 * - Panel kanan (desktop) / bottom sheet (ponsel) yang dapat ditutup.
 * - Tanpa footer; pintasan papan ketik di dialog dari menu ⋯ / tombol ?.
 */

const RoomContext = createContext({
  panelOpen: false,
  openPanel: () => {},
  closePanel: () => {},
  togglePanel: () => {},
  isMobile: false,
  narrow: false,
});

export function useAnnotationRoom() {
  return useContext(RoomContext);
}

function isTyping(element) {
  return element instanceof HTMLElement
    && (element.isContentEditable || !!element.closest('input, textarea, select, [contenteditable="true"]'));
}

function getMenuItems(menuRoot) {
  if (!menuRoot || typeof menuRoot.querySelectorAll !== 'function') return [];
  return Array.from(menuRoot.querySelectorAll('[role="menuitem"], [role="menuitemcheckbox"]'))
    .filter((el) => !el.disabled && el.getAttribute('aria-disabled') !== 'true' && el.tabIndex !== -1);
}

function useIsNarrow(breakpoint = 960) {
  const [narrow, setNarrow] = useState(() => {
    try { return window.matchMedia(`(max-width: ${breakpoint}px)`).matches; } catch (e) { return false; }
  });
  useEffect(() => {
    let mq;
    try { mq = window.matchMedia(`(max-width: ${breakpoint}px)`); } catch (e) { return undefined; }
    const onChange = (event) => setNarrow(!!event.matches);
    onChange(mq);
    if (mq.addEventListener) mq.addEventListener('change', onChange);
    else if (mq.addListener) mq.addListener(onChange);
    return () => {
      if (mq.removeEventListener) mq.removeEventListener('change', onChange);
      else if (mq.removeListener) mq.removeListener(onChange);
    };
  }, [breakpoint]);
  return narrow;
}

function useTheme() {
  const [light, setLight] = useState(() => {
    try { return !document.documentElement.classList.contains('dark'); } catch (e) { return false; }
  });
  useEffect(() => {
    const sync = () => {
      try { setLight(!document.documentElement.classList.contains('dark')); } catch (e) { /* abaikan */ }
    };
    document.addEventListener('lbta-theme-change', sync);
    return () => document.removeEventListener('lbta-theme-change', sync);
  }, []);
  const toggle = useCallback(() => {
    const next = !light;
    setLight(next);
    try {
      document.documentElement.classList.toggle('dark', !next);
      window.localStorage.setItem('lbta-theme', next ? 'light' : 'dark');
      document.dispatchEvent(new CustomEvent('lbta-theme-change', { detail: { light: next } }));
    } catch (e) { /* abaikan */ }
  }, [light]);
  return { light, toggle };
}

function useFullscreen() {
  const [full, setFull] = useState(false);
  useEffect(() => {
    const onChange = () => {
      try { setFull(!!document.fullscreenElement); } catch (e) { /* abaikan */ }
    };
    document.addEventListener('fullscreenchange', onChange);
    return () => document.removeEventListener('fullscreenchange', onChange);
  }, []);
  const toggle = useCallback(() => {
    try {
      if (document.fullscreenElement) {
        document.exitFullscreen?.();
      } else {
        document.documentElement.requestFullscreen?.().catch(() => {});
      }
    } catch (e) { /* abaikan */ }
  }, []);
  return { full, toggle };
}

function ShortcutsDialog({ onClose, items = SHORTCUT_ITEMS }) {
  const ref = useRef(null);
  const closeRef = useRef(null);
  useEffect(() => {
    const t = window.setTimeout(() => {
      (closeRef.current || getFocusableElements(ref.current)[0])?.focus?.({ preventScroll: true });
    }, 0);
    const onKey = (event) => {
      if (event.key !== 'Escape') return;
      event.preventDefault();
      event.stopPropagation();
      if (typeof event.stopImmediatePropagation === 'function') event.stopImmediatePropagation();
      closeRef.current?.focus?.();
      onClose?.();
    };
    document.addEventListener('keydown', onKey, true);
    return () => {
      window.clearTimeout(t);
      document.removeEventListener('keydown', onKey, true);
    };
  }, [onClose]);

  return (
    <div
      ref={ref}
      className="annotation-room__dialog-scrim"
      role="dialog"
      aria-modal="true"
      aria-label="Pintasan papan ketik"
      data-room-overlay
      data-shortcuts-dialog
      tabIndex={-1}
      onClick={(e) => { if (e.target === e.currentTarget) onClose?.(); }}
    >
      <div className="annotation-room__dialog">
        <div className="annotation-room__dialog-head">
          <h2><Keyboard className="h-4 w-4" aria-hidden="true" /> Pintasan papan ketik</h2>
          <button
            ref={closeRef}
            type="button"
            onClick={onClose}
            data-tool="shortcuts-close"
            aria-label="Tutup pintasan papan ketik"
            className="annotation-room__icon-btn"
          >
            <X className="h-4 w-4" aria-hidden="true" />
          </button>
        </div>
        <dl className="annotation-room__shortcuts">
          {items.map((item) => (
            <div key={item.key || item.keys} className="annotation-room__shortcut-row">
              <dt><kbd>{item.keys}</kbd></dt>
              <dd>{item.label}</dd>
            </div>
          ))}
        </dl>
      </div>
    </div>
  );
}

export default function AnnotationRoom({
  title,
  subtitle,
  version = null,
  fileName,
  variant = 'mahasiswa',
  onBack,
  backLabel = 'Kembali',
  backIcon = null,
  primaryAction = null,
  headerActions = null,
  toolbar = null,
  capsuleExtra = null,
  banners = null,
  panelTitle = 'Catatan',
  panelCount = null,
  panel = null,
  panelTabs = null,
  defaultPanelTab = null,
  panelTabRequest = null,
  panelFlush = false,
  panelOpen: controlledOpen,
  defaultPanelOpen = false,
  onPanelOpenChange,
  compare = null,
  leftRail = null,
  download = null,
  menuItems = [],
  shortcuts = SHORTCUT_ITEMS,
  children,
  overlay = null,
  hidden = false,
}) {
  const [internalOpen, setInternalOpen] = useState(defaultPanelOpen);
  const [panelWidth, setPanelWidth] = useState(() => readPanelWidth());
  const [resizingPanel, setResizingPanel] = useState(false);
  const resizeDragRef = useRef(null);
  const panelOpen = controlledOpen != null ? controlledOpen : internalOpen;
  const setPanelOpen = useCallback((next) => {
    if (controlledOpen == null) setInternalOpen(next);
    onPanelOpenChange?.(next);
  }, [controlledOpen, onPanelOpenChange]);

  const tabs = useMemo(() => {
    if (Array.isArray(panelTabs) && panelTabs.length) return panelTabs;
    return [{ id: 'single', label: panelTitle, count: panelCount ?? null, content: panel }];
  }, [panelTabs, panelTitle, panelCount, panel]);
  const [activeTab, setActiveTab] = useState(() => {
    const wanted = defaultPanelTab || tabs[0]?.id;
    return tabs.some((t) => t.id === wanted) ? wanted : tabs[0]?.id;
  });
  useEffect(() => {
    if (!tabs.some((t) => t.id === activeTab)) {
      const wanted = defaultPanelTab && tabs.some((t) => t.id === defaultPanelTab) ? defaultPanelTab : tabs[0]?.id;
      setActiveTab(wanted);
    }
  }, [tabs, activeTab, defaultPanelTab]);
  const requestedTab = panelTabRequest && typeof panelTabRequest === 'object'
    ? (panelTabRequest.tab ?? panelTabRequest.id ?? null)
    : (typeof panelTabRequest === 'string' ? panelTabRequest : null);
  const requestedTabToken = panelTabRequest && typeof panelTabRequest === 'object'
    ? (panelTabRequest.nonce ?? panelTabRequest.token ?? requestedTab)
    : requestedTab;
  const handledTabRequestRef = useRef(null);
  useEffect(() => {
    if (!requestedTab) return;
    if (handledTabRequestRef.current === requestedTabToken) return;
    if (!tabs.some((t) => t.id === requestedTab)) return;
    handledTabRequestRef.current = requestedTabToken;
    setActiveTab(requestedTab);
  }, [requestedTab, requestedTabToken, tabs]);
  const active = tabs.find((t) => t.id === activeTab) || tabs[0];

  const narrow = useIsNarrow(960);
  const isMobile = useIsNarrow(767);
  const tabButtonLabel = narrow && typeof active?.buttonLabel === 'string' && active.buttonLabel.trim()
    ? active.buttonLabel.trim()
    : null;
  const shortTabLabel = active?.id === 'second' && active?.label === 'Permintaan perbaikan' ? 'Permintaan' : null;
  const toggleLabel = tabButtonLabel || shortTabLabel || active?.label || 'Catatan';
  const toggleCount = active ? (active.count ?? null) : panelCount;
  const toggleAriaLabel = `Panel ${active?.label || panelTitle}${toggleCount != null ? ` ${toggleCount}` : ''}`;
  const toggleTitle = active?.label || toggleLabel;
  const toggleLabelMobile = !!tabButtonLabel && !!active?.buttonLabelOnMobile;
  const panelLabelHidden = isMobile && !toggleLabelMobile;
  const panelSheetOpen = narrow && panelOpen;
  const shellRef = useRef(null);
  const panelRef = useRef(null);
  const toggleRef = useRef(null);
  const closeRef = useRef(null);
  const backRef = useRef(null);
  const menuRef = useRef(null);
  const menuBtnRef = useRef(null);
  const wasOpenRef = useRef(panelOpen);
  const measurePanelMaxWidth = useCallback(() => {
    const shell = shellRef.current;
    const main = shell?.querySelector?.('.annotation-room__main');
    const rail = shell?.querySelector?.('.annotation-room__rail');
    const railWidth = rail && rail.getClientRects().length ? rail.getBoundingClientRect().width : 0;
    const containerWidth = main?.clientWidth ?? (typeof window !== 'undefined' ? window.innerWidth : 1440);
    return maxPanelWidthFor(containerWidth, railWidth);
  }, []);
  const panelMaxWidth = narrow ? PANEL_WIDTH_MAX : measurePanelMaxWidth();
  const startPanelResize = useCallback((event) => {
    if (event.pointerType === 'mouse' && event.button !== 0) return;
    event.preventDefault();
    event.currentTarget.setPointerCapture?.(event.pointerId);
    resizeDragRef.current = { pointerId: event.pointerId, startX: event.clientX, startWidth: panelWidth };
    setResizingPanel(true);
  }, [panelWidth]);
  const movePanelResize = useCallback((event) => {
    const drag = resizeDragRef.current;
    if (!drag || event.pointerId !== drag.pointerId) return;
    setPanelWidth(clampPanelWidth(drag.startWidth + (drag.startX - event.clientX), measurePanelMaxWidth()));
  }, [measurePanelMaxWidth]);
  const endPanelResize = useCallback((event) => {
    const drag = resizeDragRef.current;
    if (!drag || (event && drag.pointerId != null && event.pointerId !== drag.pointerId)) return;
    resizeDragRef.current = null;
    setResizingPanel(false);
    if (event?.currentTarget?.releasePointerCapture && drag.pointerId != null) {
      try { event.currentTarget.releasePointerCapture(drag.pointerId); } catch (e) { /* abaikan */ }
    }
  }, []);
  const cancelPanelResize = useCallback(() => {
    if (!resizeDragRef.current) return;
    resizeDragRef.current = null;
    setResizingPanel(false);
  }, []);
  const handlePanelResizeKeyDown = useCallback((event) => {
    const next = resizePanelByKey(event.key, panelWidth, {
      shiftKey: event.shiftKey,
      maxWidth: measurePanelMaxWidth(),
    });
    if (next == null) return;
    event.preventDefault();
    setPanelWidth(next);
  }, [panelWidth, measurePanelMaxWidth]);
  const resetPanelWidth = useCallback(() => {
    setPanelWidth(clampPanelWidth(PANEL_WIDTH_DEFAULT, measurePanelMaxWidth()));
  }, [measurePanelMaxWidth]);
  useEffect(() => {
    if (narrow) return undefined;
    const sync = () => setPanelWidth((width) => clampPanelWidth(width, measurePanelMaxWidth()));
    sync();
    window.addEventListener('resize', sync);
    return () => window.removeEventListener('resize', sync);
  }, [narrow, measurePanelMaxWidth]);
  useEffect(() => {
    if (resizingPanel) return;
    savePanelWidth(panelWidth);
  }, [panelWidth, resizingPanel]);
  useEffect(() => {
    if (!resizingPanel) return undefined;
    const previousCursor = document.body.style.cursor;
    const previousSelect = document.body.style.userSelect;
    document.body.style.cursor = 'col-resize';
    document.body.style.userSelect = 'none';
    return () => {
      document.body.style.cursor = previousCursor;
      document.body.style.userSelect = previousSelect;
    };
  }, [resizingPanel]);
  useEffect(() => {
    if (panelOpen || !resizingPanel) return;
    resizeDragRef.current = null;
    setResizingPanel(false);
  }, [panelOpen, resizingPanel]);
  const [menuOpen, setMenuOpen] = useState(false);
  const [shortcutsOpen, setShortcutsOpen] = useState(false);
  const theme = useTheme();
  const fullscreen = useFullscreen();

  // Kembalikan fokus ke tombol pembuka saat panel ditutup; ke tombol tutup saat dibuka.
  useEffect(() => {
    if (panelOpen && !wasOpenRef.current) {
      wasOpenRef.current = true;
      window.requestAnimationFrame(() => closeRef.current?.focus({ preventScroll: true }));
    } else if (!panelOpen && wasOpenRef.current) {
      wasOpenRef.current = false;
      toggleRef.current?.focus({ preventScroll: true });
    }
  }, [panelOpen]);

  // Fokus awal di tombol kembali saat room dibuka.
  useLayoutEffect(() => {
    backRef.current?.focus({ preventScroll: true });
  }, []);

  // Latar tidak dapat difokus/dioperasikan selama room terbuka; dipulihkan
  // persis saat room ditutup/unmount.
  useLayoutEffect(() => {
    if (hidden) return undefined;
    const shell = shellRef.current;
    if (!shell) return undefined;
    return applyBackgroundInert(shell);
  }, [hidden]);

  // Focus trap penuh: Tab/Shift+Tab berputar di dalam room (atau overlay).
  // Saat bottom sheet ponsel terbuka, fokus dibatasi ke panel tersebut agar
  // alat PDF yang tertutup tidak dapat dijangkau lewat papan ketik.
  useEffect(() => {
    if (hidden) return undefined;
    const activeScope = (shell) => {
      const overlay = shell.querySelector?.('[data-room-overlay]');
      if (overlay) return focusScopeElement(shell);
      if (panelSheetOpen && panelRef.current) return panelRef.current;
      return focusScopeElement(shell);
    };
    const onKeyDown = (event) => {
      if (event.key !== 'Tab' || event.defaultPrevented || event.isComposing) return;
      if (event.altKey || event.ctrlKey || event.metaKey) return;
      const shell = shellRef.current;
      if (!shell) return;
      const scope = activeScope(shell);
      if (!scope) return;
      const list = getFocusableElements(scope);
      if (!list.length) {
        event.preventDefault();
        scope.focus?.({ preventScroll: true });
        return;
      }
      const activeEl = document.activeElement;
      const activeIndex = scope.contains(activeEl) ? list.indexOf(activeEl) : -1;
      const target = trapTargetIndex(list.length, activeIndex, event.shiftKey);
      if (target === null) return;
      event.preventDefault();
      (list[target] || scope).focus?.({ preventScroll: true });
    };
    const onFocusIn = (event) => {
      const shell = shellRef.current;
      if (!shell) return;
      const scope = activeScope(shell);
      if (!scope || scope.contains(event.target)) return;
      const list = getFocusableElements(scope);
      (list[0] || scope).focus?.({ preventScroll: true });
    };
    document.addEventListener('keydown', onKeyDown, true);
    document.addEventListener('focusin', onFocusIn, true);
    return () => {
      document.removeEventListener('keydown', onKeyDown, true);
      document.removeEventListener('focusin', onFocusIn, true);
    };
  }, [hidden, panelSheetOpen]);

  // Escape: tutup dialog/pencarian/panel. Overlay modal menangani Escape sendiri.
  useEffect(() => {
    if (hidden) return undefined;
    const onKey = (event) => {
      if (event.defaultPrevented || event.isComposing) return;
      if (event.key !== 'Escape') return;
      if (isTyping(event.target)) return;
      const shell = shellRef.current;
      if (shell?.querySelector?.('[data-room-overlay]')) return;
      if (menuOpen) {
        event.preventDefault();
        setMenuOpen(false);
        menuBtnRef.current?.focus?.({ preventScroll: true });
        return;
      }
      if (panelOpen) {
        event.preventDefault();
        setPanelOpen(false);
      }
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [panelOpen, setPanelOpen, hidden, menuOpen]);

  // Menu ⋯: tutup saat klik di luar / Escape / pilihan.
  useEffect(() => {
    if (!menuOpen) return undefined;
    const onDown = (event) => {
      const root = menuRef.current;
      const btn = menuBtnRef.current;
      if (root?.contains(event.target) || btn?.contains(event.target)) return;
      setMenuOpen(false);
    };
    document.addEventListener('mousedown', onDown, true);
    return () => document.removeEventListener('mousedown', onDown, true);
  }, [menuOpen]);

  // Menu ⋯: fokus awal ke item pertama saat dibuka.
  useEffect(() => {
    if (!menuOpen) return undefined;
    const raf = window.requestAnimationFrame(() => {
      const items = getMenuItems(menuRef.current);
      (items[0] || menuRef.current)?.focus?.({ preventScroll: true });
    });
    return () => window.cancelAnimationFrame(raf);
  }, [menuOpen]);

  const restoreMenuFocus = useCallback(() => {
    window.requestAnimationFrame(() => menuBtnRef.current?.focus?.({ preventScroll: true }));
  }, []);

  const runMenuAction = useCallback((action) => {
    setMenuOpen(false);
    action?.();
    restoreMenuFocus();
  }, [restoreMenuFocus]);

  const onMenuKeyDown = useCallback((event) => {
    const items = getMenuItems(menuRef.current);
    if (!items.length) return;
    const idx = items.indexOf(document.activeElement);
    let next = null;
    if (event.key === 'ArrowDown') next = idx < 0 ? 0 : (idx + 1) % items.length;
    else if (event.key === 'ArrowUp') next = idx <= 0 ? items.length - 1 : idx - 1;
    else if (event.key === 'Home') next = 0;
    else if (event.key === 'End') next = items.length - 1;
    else return;
    event.preventDefault();
    event.stopPropagation();
    items[next]?.focus?.({ preventScroll: true });
  }, []);

  const onPanelTabKeyDown = useCallback((event) => {
    if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
    if (!tabs.length) return;
    const focusedIndex = tabs.findIndex((tab) => document.getElementById(`annotation-room-tab-${tab.id}`) === document.activeElement);
    const current = focusedIndex >= 0 ? focusedIndex : Math.max(0, tabs.findIndex((tab) => tab.id === active?.id));
    let next = current;
    if (event.key === 'ArrowRight') next = (current + 1) % tabs.length;
    else if (event.key === 'ArrowLeft') next = (current - 1 + tabs.length) % tabs.length;
    else if (event.key === 'Home') next = 0;
    else next = tabs.length - 1;
    event.preventDefault();
    const nextId = tabs[next].id;
    setActiveTab(nextId);
    window.requestAnimationFrame(() => {
      document.getElementById(`annotation-room-tab-${nextId}`)?.focus?.({ preventScroll: true });
    });
  }, [tabs, active?.id]);

  // Pintasan ? membuka dialog pintasan (tidak saat mengetik).
  useEffect(() => {
    if (hidden) return undefined;
    const onKey = (event) => {
      if (event.defaultPrevented || event.isComposing || event.ctrlKey || event.metaKey || event.altKey) return;
      if (event.key !== '?' || isTyping(event.target)) return;
      const shell = shellRef.current;
      if (shell?.querySelector?.('[data-room-overlay]')) return;
      event.preventDefault();
      setMenuOpen(false);
      setShortcutsOpen(true);
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [hidden]);

  const closeMenu = useCallback(() => {
    setMenuOpen(false);
    menuBtnRef.current?.focus?.({ preventScroll: true });
  }, []);

  const openShortcuts = useCallback(() => {
    setMenuOpen(false);
    setShortcutsOpen(true);
  }, []);

  const closeShortcuts = useCallback(() => {
    setShortcutsOpen(false);
    window.requestAnimationFrame(() => menuBtnRef.current?.focus?.({ preventScroll: true }));
  }, []);

  const ctx = useMemo(() => ({
    panelOpen,
    openPanel: () => setPanelOpen(true),
    closePanel: () => setPanelOpen(false),
    togglePanel: () => setPanelOpen(!panelOpen),
    isMobile,
    narrow,
  }), [panelOpen, setPanelOpen, isMobile, narrow]);

  if (hidden) return null;

  const compareAvailable = !!(compare && compare.available);
  const compareLabel = (compare && compare.label) || 'Bandingkan dengan versi lama';
  const downloadLabel = (download && download.label) || 'Unduh PDF bertanda';
  const hasDownload = !!(download && download.href);
  const hasMenu = true;
  const fileTitle = fileName || title || 'Dokumen PDF';
  const statusText = subtitle || title || '';
  const versionText = version || statusText;
  const versionPill = !narrow && version && version !== statusText ? version : null;
  const fullscreenLabel = fullscreen.full ? 'Keluar layar penuh' : 'Layar penuh';

  // Butir viewMenu bertanda header:true dipindah ke header hanya di layar
  // > 960 px; di layar sempit semuanya tetap di menu ⋯.
  const { header: headerViewItems, menu: restMenuItems } = splitHeaderMenuItems(menuItems, { narrow });

  const menuPreItems = [];
  if (narrow) {
    if (compareAvailable) {
      menuPreItems.push({
        key: 'compare',
        role: 'menuitem',
        tool: 'toggle-compare',
        label: compareLabel,
        pressed: !!compare.active,
        on: !!compare.active,
        onClick: compare?.onToggle,
        icon: <FileText className="h-4 w-4" aria-hidden="true" />,
      });
    }
    if (hasDownload) {
      menuPreItems.push({
        key: 'download',
        tool: 'download-burn',
        href: download.href,
        target: download.target || '_blank',
        label: downloadLabel,
        title: downloadLabel,
        icon: <Download className="h-4 w-4" aria-hidden="true" />,
      });
    }
    menuPreItems.push(...restMenuItems);
    menuPreItems.push({
      key: 'fullscreen',
      role: 'menuitem',
      tool: 'fullscreen',
      label: fullscreenLabel,
      pressed: !!fullscreen.full,
      on: !!fullscreen.full,
      onClick: fullscreen.toggle,
      icon: fullscreen.full
        ? <Minimize className="h-4 w-4" aria-hidden="true" />
        : <Maximize className="h-4 w-4" aria-hidden="true" />,
    });
  } else {
    menuPreItems.push(...restMenuItems);
  }
  const cleanMenuPreItems = normalizeMenuSeparators(menuPreItems);

  const runMenuItem = (item) => {
    if (item.disabled) return;
    runMenuAction(item.onClick);
  };

  return (
    <RoomContext.Provider value={ctx}>
      <section
        ref={shellRef}
        tabIndex={-1}
        className={`annotation-room annotation-room--${variant}${panelOpen ? ' annotation-room--panel-open' : ''}${narrow ? ' annotation-room--narrow' : ''}`}
        data-annotation-room
        data-variant={variant}
        role="dialog"
        aria-modal="true"
        aria-label="Ruang anotasi PDF"
      >
        <header className="annotation-room__header">
          <button
            ref={backRef}
            type="button"
            onClick={onBack}
            className="annotation-room__btn annotation-room__btn--ghost annotation-room__back annotation-room__tip-host"
            data-tool="back"
            aria-label={backLabel}
          >
            {backIcon || <ArrowLeft className="h-4 w-4" aria-hidden="true" />}
            <span className="annotation-room__back-label">{backLabel}</span>
            <span className="annotation-room__tip annotation-room__tip--start" data-room-tip>{backLabel}</span>
          </button>
          <span className="annotation-room__sep annotation-room__sep--top" aria-hidden="true" />
          <div className="annotation-room__title">
            <span className="annotation-room__title-text">
              <strong title={fileTitle}>{fileTitle}</strong>
              {narrow ? (
                <>
                  {versionText ? <small className="annotation-room__title-version">{versionText}</small> : null}
                  {statusText && statusText !== versionText ? <small className="annotation-room__title-status">{statusText}</small> : null}
                </>
              ) : (
                statusText ? <small className="annotation-room__title-status">{statusText}</small> : null
              )}
            </span>
          </div>
          <div className="annotation-room__header-actions">
            {headerActions ? <div className="annotation-room__header-extra">{headerActions}</div> : null}
            {versionPill ? <span className="annotation-room__version">{versionPill}</span> : null}
            {!narrow && compareAvailable ? (
              <button
                type="button"
                onClick={() => compare?.onToggle?.()}
                data-tool="toggle-compare"
                aria-label={compareLabel}
                aria-pressed={!!compare.active}
                className={`annotation-room__icon-btn annotation-room__icon-btn--ghost annotation-room__tip-host${compare.active ? ' annotation-room__btn--on' : ''}`}
              >
                <Columns2 className="h-4 w-4" aria-hidden="true" />
                <span className="annotation-room__tip" data-room-tip>{compareLabel}</span>
              </button>
            ) : null}
            {!narrow ? headerViewItems.map((item, idx) => {
              const disabled = !!item.disabled;
              const reason = item.title || 'Matikan mode banding dulu untuk memakai dua halaman';
              const tip = disabled ? `${item.label} — ${reason}` : item.label;
              const HeaderIcon = item.headerIcon || item.icon
                || (item.tool === 'toggle-outline'
                  ? <ListTree className="h-4 w-4" aria-hidden="true" />
                  : item.tool === 'toggle-spread'
                    ? <BookOpen className="h-4 w-4" aria-hidden="true" />
                    : null);
              return (
                <button
                  key={item.key || item.tool || `header-${idx}`}
                  type="button"
                  data-tool={item.tool}
                  aria-label={tip}
                  aria-pressed={item.pressed != null ? !!item.pressed : undefined}
                  aria-disabled={disabled ? 'true' : undefined}
                  onClick={(event) => {
                    if (disabled) { event.preventDefault(); return; }
                    item.onClick?.();
                  }}
                  className={`annotation-room__icon-btn annotation-room__icon-btn--ghost annotation-room__tip-host${item.on ? ' annotation-room__btn--on' : ''}${disabled ? ' annotation-room__icon-btn--disabled' : ''}`}
                >
                  {HeaderIcon}
                  <span className="annotation-room__tip" data-room-tip>{tip}</span>
                </button>
              );
            }) : null}
            {!narrow && hasDownload ? (
              <a
                data-tool="download-burn"
                href={download.href}
                target={download.target || '_blank'}
                rel="noopener"
                aria-label={downloadLabel}
                className="annotation-room__icon-btn annotation-room__icon-btn--ghost annotation-room__tip-host"
                onClick={() => { if (menuOpen) { setMenuOpen(false); } }}
              >
                <Download className="h-4 w-4" aria-hidden="true" />
                <span className="annotation-room__tip" data-room-tip>{downloadLabel}</span>
              </a>
            ) : null}
            {!narrow ? (
              <button
                type="button"
                onClick={fullscreen.toggle}
                data-tool="fullscreen"
                aria-label={fullscreenLabel}
                aria-pressed={!!fullscreen.full}
                className={`annotation-room__icon-btn annotation-room__icon-btn--ghost annotation-room__tip-host${fullscreen.full ? ' annotation-room__btn--on' : ''}`}
              >
                {fullscreen.full ? <Minimize className="h-4 w-4" aria-hidden="true" /> : <Maximize className="h-4 w-4" aria-hidden="true" />}
                <span className="annotation-room__tip" data-room-tip>{fullscreenLabel}</span>
              </button>
            ) : null}
            {!narrow ? <span className="annotation-room__sep annotation-room__sep--panel" aria-hidden="true" /> : null}
            <button
              ref={toggleRef}
              type="button"
              onClick={() => setPanelOpen(!panelOpen)}
              aria-expanded={panelOpen}
              aria-pressed={panelOpen}
              aria-controls="annotation-room-panel"
              data-tool="toggle-panel"
              className={`annotation-room__btn annotation-room__btn--outline annotation-room__panel-btn${panelOpen ? ' annotation-room__btn--on' : ''}${narrow ? '' : ' annotation-room__tip-host'}`}
              title={panelLabelHidden ? toggleTitle : undefined}
              aria-label={toggleAriaLabel}
            >
              <PanelRight className="h-4 w-4" aria-hidden="true" />
              <span className={`annotation-room__panel-btn-label${toggleLabelMobile ? ' annotation-room__panel-btn-label--mobile' : ''}`}>{toggleLabel}</span>
              {toggleCount != null && <span className="annotation-room__badge">{toggleCount}</span>}
              {!narrow ? <span className="annotation-room__tip annotation-room__tip--end" data-room-tip>{toggleAriaLabel}</span> : null}
            </button>
            {primaryAction ? (
              <button
                type="button"
                onClick={primaryAction.onClick}
                disabled={!!primaryAction.disabled}
                data-tool={primaryAction.tool || 'primary-action'}
                data-finish-state={primaryAction.state || undefined}
                className={`annotation-room__btn annotation-room__btn--primary ${primaryAction.className || ''}`}
                title={narrow ? (primaryAction.title || primaryAction.label) : undefined}
                aria-label={primaryAction.label}
              >
                {primaryAction.icon || <Sparkles className="h-4 w-4" aria-hidden="true" />}
                <span className="annotation-room__btn-label" title={primaryAction.title || undefined}>{primaryAction.label}</span>
              </button>
            ) : null}
            {hasMenu ? (
              <>
                <button
                  ref={menuBtnRef}
                  type="button"
                  onClick={() => setMenuOpen((v) => !v)}
                  aria-haspopup="menu"
                  aria-expanded={menuOpen}
                  data-tool="menu-toggle"
                  aria-label="Menu lainnya"
                  className="annotation-room__icon-btn annotation-room__icon-btn--ghost annotation-room__tip-host"
                >
                  <span className="annotation-room__dots" aria-hidden="true">
                    <span /><span /><span />
                  </span>
                  <span className="annotation-room__tip annotation-room__tip--end" data-room-tip>Menu lainnya</span>
                </button>
                {menuOpen ? (
                  <div ref={menuRef} className="annotation-room__menu" role="menu" aria-label="Menu lainnya" data-room-menu onKeyDown={onMenuKeyDown}>
                    {cleanMenuPreItems.map((item, idx) => {
                      if (item.type === 'separator') {
                        return <hr key={`sep-${idx}`} className="annotation-room__menu-sep" />;
                      }
                      if (item.href) {
                        return (
                          <a
                            key={item.key || item.label || `menu-${idx}`}
                            role="menuitem"
                            data-tool={item.tool}
                            href={item.href}
                            target={item.target || undefined}
                            rel="noopener"
                            onClick={() => { setMenuOpen(false); restoreMenuFocus(); }}
                            className="annotation-room__menu-item"
                            title={item.title || item.label}
                          >
                            {item.icon}<span>{item.label}</span>
                          </a>
                        );
                      }
                      const role = item.role || (item.pressed != null ? 'menuitemcheckbox' : 'menuitem');
                      return (
                        <button
                          key={item.key || item.label || `menu-${idx}`}
                          type="button"
                          role={role}
                          aria-checked={role === 'menuitemcheckbox' ? !!item.pressed : undefined}
                          aria-pressed={item.pressed != null ? !!item.pressed : undefined}
                          data-tool={item.tool}
                          disabled={!!item.disabled}
                          onClick={() => runMenuItem(item)}
                          className={`annotation-room__menu-item${item.on ? ' annotation-room__menu-item--on' : ''}`}
                          title={item.title || item.label}
                        >
                          {item.icon}<span>{item.label}</span>
                          {item.hint ? <kbd>{item.hint}</kbd> : null}
                        </button>
                      );
                    })}
                    {cleanMenuPreItems.length > 0 ? <hr className="annotation-room__menu-sep" /> : null}
                    <button type="button" role="menuitem" data-tool="theme" onClick={() => runMenuAction(theme.toggle)} className="annotation-room__menu-item">
                      {theme.light ? <Moon className="h-4 w-4" aria-hidden="true" /> : <Sun className="h-4 w-4" aria-hidden="true" />}
                      <span>Tema {theme.light ? 'gelap' : 'terang'}</span>
                    </button>
                    <button type="button" role="menuitem" data-tool="shortcuts" onClick={openShortcuts} className="annotation-room__menu-item">
                      <Keyboard className="h-4 w-4" aria-hidden="true" />
                      <span>Pintasan papan ketik</span><kbd>?</kbd>
                    </button>
                  </div>
                ) : null}
              </>
            ) : null}
          </div>
        </header>

        {banners ? <div className="annotation-room__banners">{banners}</div> : null}

        <div className="annotation-room__main">
          {leftRail ? (
            <aside
              className="annotation-room__rail"
              aria-label="Daftar permintaan"
              data-room-rail
              inert={panelSheetOpen ? true : undefined}
              aria-hidden={panelSheetOpen ? 'true' : undefined}
            >
              {leftRail}
            </aside>
          ) : null}
          <div
            className="annotation-room__stage"
            data-room-stage
            inert={panelSheetOpen ? true : undefined}
            aria-hidden={panelSheetOpen ? 'true' : undefined}
          >
            <div className="annotation-room__stage-body">{children}</div>
            {toolbar ? (
              <div className="annotation-room__capsule" role="toolbar" aria-label="Alat PDF" data-room-capsule>
                {toolbar}
                {capsuleExtra}
              </div>
            ) : null}
          </div>
          {panelOpen && !narrow ? (
            <div
              role="separator"
              aria-orientation="vertical"
              aria-label="Ubah lebar panel samping"
              aria-controls="annotation-room-panel"
              aria-valuemin={PANEL_WIDTH_MIN}
              aria-valuemax={panelMaxWidth}
              aria-valuenow={Math.round(panelWidth)}
              aria-valuetext={`${Math.round(panelWidth)} piksel`}
              tabIndex={0}
              data-room-resizer
              data-dragging={resizingPanel ? 'true' : undefined}
              className="annotation-room__resizer"
              onPointerDown={startPanelResize}
              onPointerMove={movePanelResize}
              onPointerUp={endPanelResize}
              onPointerCancel={endPanelResize}
              onLostPointerCapture={cancelPanelResize}
              onDoubleClick={resetPanelWidth}
              onKeyDown={handlePanelResizeKeyDown}
              title="Tarik untuk mengubah lebar panel. Klik ganda untuk ukuran awal."
            />
          ) : null}
          {panelOpen && (
            <aside id="annotation-room-panel" ref={panelRef} className="annotation-room__panel" aria-label={panelTitle} style={narrow ? undefined : { width: `${Math.round(panelWidth)}px` }}>
              <div className="annotation-room__panel-head">
                {isMobile ? <div className="annotation-room__grab" aria-hidden="true" /> : null}
                <div className="annotation-room__tabs" role="tablist" aria-label="Catatan dan permintaan" onKeyDown={onPanelTabKeyDown}>
                  {tabs.map((tab) => (
                    <button
                      key={tab.id}
                      type="button"
                      id={`annotation-room-tab-${tab.id}`}
                      role="tab"
                      aria-selected={active?.id === tab.id}
                      aria-controls="annotation-room-panel-body"
                      tabIndex={active?.id === tab.id ? 0 : -1}
                      data-panel-tab={tab.id}
                      onClick={() => setActiveTab(tab.id)}
                      className={`annotation-room__tab${active?.id === tab.id ? ' annotation-room__tab--on' : ''}`}
                    >
                      <span>{tab.label}</span>
                      {tab.count != null && <span className="annotation-room__tab-count">{tab.count}</span>}
                    </button>
                  ))}
                </div>
                <button
                  ref={closeRef}
                  type="button"
                  onClick={() => setPanelOpen(false)}
                  aria-label="Tutup panel (Esc)"
                  title="Tutup panel (Esc)"
                  data-tool="close-panel"
                  className="annotation-room__icon-btn annotation-room__icon-btn--ghost"
                >
                  <X className="h-4 w-4" aria-hidden="true" />
                </button>
              </div>
              <div
                id="annotation-room-panel-body"
                className={`annotation-room__panel-body${panelFlush ? ' annotation-room__panel-body--flush' : ''}`}
                role="tabpanel"
                aria-labelledby={active ? `annotation-room-tab-${active.id}` : undefined}
                tabIndex={0}
              >
                {active?.content}
              </div>
            </aside>
          )}
        </div>

        {shortcutsOpen ? <ShortcutsDialog onClose={closeShortcuts} items={shortcuts} /> : null}
        {overlay}
      </section>
    </RoomContext.Provider>
  );
}
