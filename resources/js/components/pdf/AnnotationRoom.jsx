import React, { createContext, useCallback, useContext, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { ArrowLeft, FileText, Moon, PanelRight, Sun, X } from 'lucide-react';
import { applyBackgroundInert, focusScopeElement, getFocusableElements, trapTargetIndex } from './annotationFocus.js';

/**
 * Shell ruang anotasi PDF layar penuh bersama (mahasiswa & dosen).
 *
 * - Menutup seluruh viewport tanpa sidebar global (bukan sekadar fullscreen
 *   browser). Halaman asal/form tetap hidup di belakang; menutup room tidak
 *   mengirim atau memutuskan apa pun.
 * - Header padat: kembali, judul, aksi status, tema, tombol panel.
 * - Toolbar berada di luar area PDF (baris sendiri), tidak menutupi teks/halaman.
 * - Panel kanan (desktop) / bottom sheet (ponsel), default TERTUTUP agar PDF
 *   mendapat lebar penuh sejak awal.
 */

const RoomContext = createContext({
  panelOpen: false,
  openPanel: () => {},
  closePanel: () => {},
  togglePanel: () => {},
  isMobile: false,
});

export function useAnnotationRoom() {
  return useContext(RoomContext);
}

function isTyping(element) {
  return element instanceof HTMLElement
    && (element.isContentEditable || !!element.closest('input, textarea, select, [contenteditable="true"]'));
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

function ThemeToggle() {
  const [light, setLight] = useState(() => {
    try { return !document.documentElement.classList.contains('dark'); } catch (e) { return false; }
  });
  const toggle = () => {
    const next = !light;
    setLight(next);
    try {
      document.documentElement.classList.toggle('dark', !next);
      window.localStorage.setItem('lbta-theme', next ? 'light' : 'dark');
    } catch (e) { /* abaikan */ }
  };
  return (
    <button
      type="button"
      onClick={toggle}
      data-tool="theme"
      aria-label={light ? 'Gunakan tema gelap' : 'Gunakan tema terang'}
      title={light ? 'Tema gelap' : 'Tema terang'}
      className="annotation-room__icon-btn"
    >
      {light ? <Moon className="h-4 w-4" aria-hidden="true" /> : <Sun className="h-4 w-4" aria-hidden="true" />}
    </button>
  );
}

export default function AnnotationRoom({
  title,
  subtitle,
  fileName,
  variant = 'mahasiswa',
  onBack,
  backLabel = 'Kembali',
  headerActions = null,
  toolbar = null,
  banners = null,
  footer = null,
  panelTitle = 'Tandaan',
  panelCount = null,
  panel = null,
  panelOpen: controlledOpen,
  defaultPanelOpen = false,
  onPanelOpenChange,
  children,
  overlay = null,
  hidden = false,
}) {
  const [internalOpen, setInternalOpen] = useState(defaultPanelOpen);
  const panelOpen = controlledOpen != null ? controlledOpen : internalOpen;
  const setPanelOpen = useCallback((next) => {
    if (controlledOpen == null) setInternalOpen(next);
    onPanelOpenChange?.(next);
  }, [controlledOpen, onPanelOpenChange]);

  const narrow = useIsNarrow(960);
  const isMobile = useIsNarrow(767);
  const shellRef = useRef(null);
  const toggleRef = useRef(null);
  const closeRef = useRef(null);
  const wasOpenRef = useRef(panelOpen);
  const backRef = useRef(null);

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

  // Fokus awal di tombol kembali saat room dibuka (kecuali ada dialog lain).
  // Layout effect agar fokus sudah masuk room sebelum latar dijadikan inert.
  useLayoutEffect(() => {
    backRef.current?.focus({ preventScroll: true });
  }, []);

  // Latar tidak dapat difokus/dioperasikan selama room terbuka; dipulihkan
  // persis saat room ditutup/unmount (layout cleanup sinkron sebelum rAF
  // pengembali fokus milik halaman asal).
  useLayoutEffect(() => {
    if (hidden) return undefined;
    const shell = shellRef.current;
    if (!shell) return undefined;
    return applyBackgroundInert(shell);
  }, [hidden]);

  // Focus trap penuh: Tab/Shift+Tab berputar di dalam room, dan fokus yang
  // entah bagaimana berada di luar room ditarik kembali ke dalam.
  useEffect(() => {
    if (hidden) return undefined;
    const onKeyDown = (event) => {
      if (event.key !== 'Tab' || event.defaultPrevented || event.isComposing) return;
      if (event.altKey || event.ctrlKey || event.metaKey) return;
      const shell = shellRef.current;
      if (!shell) return;
      const scope = focusScopeElement(shell);
      if (!scope) return;
      const list = getFocusableElements(scope);
      if (!list.length) {
        event.preventDefault();
        scope.focus?.({ preventScroll: true });
        return;
      }
      const active = document.activeElement;
      const activeIndex = scope.contains(active) ? list.indexOf(active) : -1;
      const target = trapTargetIndex(list.length, activeIndex, event.shiftKey);
      if (target === null) return;
      event.preventDefault();
      (list[target] || scope).focus?.({ preventScroll: true });
    };
    const onFocusIn = (event) => {
      const shell = shellRef.current;
      if (!shell) return;
      const scope = focusScopeElement(shell);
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
  }, [hidden]);

  useEffect(() => {
    if (hidden) return undefined;
    const onKey = (event) => {
      if (event.defaultPrevented || event.isComposing) return;
      if (event.key !== 'Escape') return;
      if (isTyping(event.target)) return;
      const shell = shellRef.current;
      if (shell?.querySelector?.('[data-room-overlay]')) return;
      if (panelOpen) {
        event.preventDefault();
        setPanelOpen(false);
      }
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [panelOpen, setPanelOpen, hidden]);

  const ctx = useMemo(() => ({
    panelOpen,
    openPanel: () => setPanelOpen(true),
    closePanel: () => setPanelOpen(false),
    togglePanel: () => setPanelOpen(!panelOpen),
    isMobile,
    narrow,
  }), [panelOpen, setPanelOpen, isMobile, narrow]);

  if (hidden) return null;

  return (
    <RoomContext.Provider value={ctx}>
      <section
        ref={shellRef}
        tabIndex={-1}
        className={`annotation-room annotation-room--${variant}${panelOpen ? ' annotation-room--panel-open' : ''}`}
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
            className="annotation-room__btn"
            data-tool="back"
            aria-label={backLabel}
            title={backLabel}
          >
            <ArrowLeft className="h-4 w-4" aria-hidden="true" />
            <span className="annotation-room__back-label">{backLabel}</span>
          </button>
          <div className="annotation-room__title">
            <span className="annotation-room__docicon" aria-hidden="true"><FileText className="h-4 w-4" /></span>
            <span className="annotation-room__title-text">
              <strong>{fileName || title || 'Dokumen PDF'}</strong>
              <small>{subtitle || title || ''}</small>
            </span>
          </div>
          <div className="annotation-room__header-actions">
            {headerActions}
            <ThemeToggle />
            <button
              ref={toggleRef}
              type="button"
              onClick={() => setPanelOpen(!panelOpen)}
              aria-expanded={panelOpen}
              aria-controls="annotation-room-panel"
              data-tool="toggle-panel"
              className={`annotation-room__btn ${panelOpen ? 'annotation-room__btn--on' : ''}`}
              title={panelTitle}
            >
              <PanelRight className="h-4 w-4" aria-hidden="true" />
              <span>{panelTitle}{panelCount != null ? ` (${panelCount})` : ''}</span>
            </button>
          </div>
        </header>

        {toolbar ? (
          <div className="annotation-room__toolbar" role="toolbar" aria-label="Alat PDF">
            {toolbar}
          </div>
        ) : null}

        {banners ? <div className="annotation-room__banners">{banners}</div> : null}

        <div className="annotation-room__main">
          <div className="annotation-room__stage" data-room-stage>
            {children}
          </div>
          {panelOpen && (
            <aside id="annotation-room-panel" className="annotation-room__panel" aria-label={panelTitle}>
              <div className="annotation-room__panel-head">
                <h2>{panelTitle}{panelCount != null ? ` (${panelCount})` : ''}</h2>
                <button
                  ref={closeRef}
                  type="button"
                  onClick={() => setPanelOpen(false)}
                  aria-label={`Tutup ${panelTitle}`}
                  data-tool="close-panel"
                  className="annotation-room__icon-btn"
                >
                  <X className="h-4 w-4" aria-hidden="true" />
                </button>
              </div>
              <div className="annotation-room__panel-body">{panel}</div>
            </aside>
          )}
        </div>

        {footer ? <footer className="annotation-room__footer">{footer}</footer> : null}
        {overlay}
      </section>
    </RoomContext.Provider>
  );
}
