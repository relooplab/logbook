import React, { useCallback, useEffect, useRef, useState } from 'react';
import {
  ChevronDown, ChevronLeft, ChevronRight, ChevronUp, Minus, Plus, Search, Square, Type, X,
} from 'lucide-react';
import { useAnnotationRoom } from './AnnotationRoom.jsx';
import { ZOOM_OPTIONS } from './zoom.js';
import { nextZoomScale, resolveZoomCommit, zoomBlurPlan, zoomInputKeyAction, zoomLabel } from './annotationTools.js';

/**
 * Kontrol PDF bersama (ruang mahasiswa, ruang dosen, dan viewer mandiri):
 * navigasi halaman, zoom fit-lebar/halaman/manual, pencarian Ctrl+F,
 * serta mode tandai Teks/Area. Semua kontrol berada DI LUAR area PDF.
 */

function isTypingTarget(target) {
  return target instanceof HTMLElement
    && (target.isContentEditable || !!target.closest('input, textarea, select, [contenteditable="true"]'));
}

export { zoomLabel, nextZoomScale };

export default function PdfTools({
  getUtils,
  utilsReady,
  activeKey = 'main',
  page = 1,
  onPageChange,
  numPages = 0,
  scale = 'page-width',
  onScaleChange,
  areaMode = false,
  onAreaModeChange,
  canEdit = true,
  showMarkingTools = true,
  hasSelectableText = true,
  searchDisabled = false,
  leading = null,
  extra = null,
  compact = false,
  compareMode = false,
}) {
  const { narrow } = useAnnotationRoom();
  const iconOnlyCompare = !!compareMode && !narrow;
  const getUtilsRef = useRef(getUtils);
  getUtilsRef.current = getUtils;
  const utils = () => (typeof getUtilsRef.current === 'function' ? getUtilsRef.current() : null);

  const [searchOpen, setSearchOpen] = useState(false);
  const [query, setQuery] = useState('');
  const queryRef = useRef('');
  queryRef.current = query;
  const [counts, setCounts] = useState(null);
  const searchInputRef = useRef(null);
  const [zoomMenuOpen, setZoomMenuOpen] = useState(false);
  const zoomGroupRef = useRef(null);
  const [isMobile, setIsMobile] = useState(() => {
    try { return window.matchMedia('(max-width: 767px)').matches; } catch (e) { return false; }
  });

  useEffect(() => {
    let mq;
    try { mq = window.matchMedia('(max-width: 767px)'); } catch (e) { return undefined; }
    const onChange = (event) => setIsMobile(!!event.matches);
    onChange(mq);
    if (mq.addEventListener) mq.addEventListener('change', onChange);
    else if (mq.addListener) mq.addListener(onChange);
    return () => {
      if (mq.removeEventListener) mq.removeEventListener('change', onChange);
      else if (mq.removeListener) mq.removeListener(onChange);
    };
  }, []);

  const [zoomText, setZoomText] = useState(() => zoomLabel(scale));
  const zoomFocusedRef = useRef(false);
  const zoomCancelRef = useRef(false);
  const [pageText, setPageText] = useState(String(page || 1));
  const pageFocusedRef = useRef(false);

  useEffect(() => {
    if (!zoomFocusedRef.current) setZoomText(zoomLabel(scale));
  }, [scale]);
  useEffect(() => {
    if (!pageFocusedRef.current) setPageText(String(page || 1));
  }, [page]);

  // Reset pencarian saat dokumen aktif berganti.
  useEffect(() => {
    setQuery('');
    queryRef.current = '';
    setCounts(null);
    setZoomMenuOpen(false);
  }, [activeKey]);

  // Menu zoom ponsel: tutup saat klik di luar / Escape.
  useEffect(() => {
    if (!zoomMenuOpen) return undefined;
    const onDown = (event) => {
      if (zoomGroupRef.current?.contains(event.target)) return;
      setZoomMenuOpen(false);
    };
    const onKey = (event) => {
      if (event.key === 'Escape') setZoomMenuOpen(false);
    };
    document.addEventListener('mousedown', onDown, true);
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('mousedown', onDown, true);
      document.removeEventListener('keydown', onKey);
    };
  }, [zoomMenuOpen]);

  const applySearch = useCallback((value) => {
    const next = value;
    queryRef.current = next;
    setQuery(next);
    const u = utils();
    if (!u) return;
    if (!next.trim()) {
      setCounts(null);
      u.clearSearch?.();
      return;
    }
    setCounts(null);
    u.search?.(next);
  }, []); // eslint-disable-line react-hooks/exhaustive-deps

  // Hitung hasil pencarian lewat event bus PDF.js (sama dengan viewer lama).
  useEffect(() => {
    if (!searchOpen) return undefined;
    const u = utils();
    const bus = u?.getEventBus?.();
    if (!bus) return undefined;
    const onCount = (event) => {
      if (event.rawQuery != null && event.rawQuery !== queryRef.current) return;
      if (event.state === 1) { setCounts({ current: 0, total: 0 }); return; }
      if (event.state === 3) return;
      setCounts(event.matchesCount || { current: 0, total: 0 });
    };
    bus.on('updatefindmatchescount', onCount);
    bus.on('updatefindcontrolstate', onCount);
    if (queryRef.current.trim()) {
      try { u.search?.(queryRef.current); } catch (e) { /* abaikan */ }
    }
    return () => {
      bus.off('updatefindmatchescount', onCount);
      bus.off('updatefindcontrolstate', onCount);
    };
  }, [searchOpen, utilsReady, activeKey]); // eslint-disable-line react-hooks/exhaustive-deps

  const closeSearch = useCallback(() => {
    const u = utils();
    queryRef.current = '';
    setQuery('');
    setCounts(null);
    u?.clearSearch?.();
    setSearchOpen(false);
  }, []); // eslint-disable-line react-hooks/exhaustive-deps

  const openSearch = useCallback(() => {
    if (searchDisabled) return;
    setSearchOpen(true);
    window.requestAnimationFrame(() => {
      searchInputRef.current?.focus();
      searchInputRef.current?.select?.();
    });
  }, [searchDisabled]);

  // Ctrl+F / Cmd+F saat fokus bukan di input ketik.
  useEffect(() => {
    const onKey = (event) => {
      if (event.defaultPrevented || event.isComposing) return;
      const key = event.key.toLowerCase();
      if ((event.ctrlKey || event.metaKey) && key === 'f' && !searchDisabled) {
        if (isTypingTarget(event.target) && event.target !== searchInputRef.current) return;
        event.preventDefault();
        openSearch();
        return;
      }
      if (event.key === 'Escape' && searchOpen) {
        if (event.target === searchInputRef.current || !isTypingTarget(event.target)) {
          event.preventDefault();
          closeSearch();
        }
      }
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [searchDisabled, searchOpen, openSearch, closeSearch]);

  // Pintasan T / A (tidak aktif saat mengetik).
  useEffect(() => {
    if (!canEdit || !showMarkingTools) return undefined;
    const onKey = (event) => {
      if (event.defaultPrevented || event.isComposing || event.ctrlKey || event.altKey || event.metaKey || event.shiftKey) return;
      if (isTypingTarget(event.target)) return;
      const key = event.key.toLowerCase();
      if (key === 't') {
        if (hasSelectableText === false) return;
        event.preventDefault();
        onAreaModeChange?.(false);
      } else if (key === 'a') {
        event.preventDefault();
        onAreaModeChange?.(true);
      }
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [canEdit, showMarkingTools, hasSelectableText, onAreaModeChange]);

  const goTo = useCallback((value) => {
    const u = utils();
    const parsed = Math.round(Number(value));
    const max = numPages || u?.getViewer?.()?.pagesCount || 0;
    if (!Number.isFinite(parsed) || parsed < 1 || (max > 0 && parsed > max)) {
      setPageText(String(page || 1));
      return;
    }
    try { u?.goToPage?.(parsed); } catch (e) { /* abaikan */ }
    onPageChange?.(parsed);
  }, [numPages, page, onPageChange]); // eslint-disable-line react-hooks/exhaustive-deps

  const movePage = (delta) => {
    const u = utils();
    const max = numPages || u?.getViewer?.()?.pagesCount || 1;
    const current = Number(page) || 1;
    const next = Math.max(1, Math.min(max, current + delta));
    goTo(next);
  };

  const commitZoom = (value) => {
    const result = resolveZoomCommit(value, scale);
    if (!result.apply) {
      setZoomText(result.text);
      return;
    }
    onScaleChange?.(result.scale);
    setZoomText(result.text);
  };

  const stepZoom = (direction) => {
    const viewer = utils()?.getViewer?.();
    const next = nextZoomScale(scale, direction, viewer?.currentScale);
    onScaleChange?.(next);
    setZoomText(zoomLabel(next));
  };

  const zoomSelectValue = (() => {
    if (scale === 'page-width') return 'page-width';
    if (scale === 'page-fit') return 'page-fit';
    const percent = Math.round(Number(scale) * 100);
    return ZOOM_OPTIONS.includes(percent) ? String(percent) : '__manual';
  })();

  const searchTotal = counts?.total ?? 0;
  const canSearch = !searchDisabled && utilsReady;

  return (
    <div className={`pdf-tools${compact ? ' pdf-tools--compact' : ''}`} data-pdf-tools>
      {leading}
      <div className="pdf-tools__group" role="group" aria-label="Navigasi halaman">
        <button
          type="button"
          className="annotation-room__icon-btn"
          data-tool="page-prev"
          onClick={() => movePage(-1)}
          disabled={Number(page) <= 1}
          aria-label="Halaman sebelumnya"
          title="Halaman sebelumnya"
        >
          <ChevronLeft className="h-4 w-4" aria-hidden="true" />
        </button>
        <input
          className="pdf-tools__num"
          data-tool="page-input"
          inputMode="numeric"
          aria-label="Nomor halaman"
          value={pageText}
          onFocus={() => { pageFocusedRef.current = true; }}
          onBlur={() => { pageFocusedRef.current = false; setPageText(String(page || 1)); }}
          onChange={(event) => {
            const digits = event.target.value.replace(/[^0-9]/g, '').slice(0, 4);
            setPageText(digits);
          }}
          onKeyDown={(event) => {
            if (event.key === 'Enter') {
              event.preventDefault();
              event.currentTarget.blur();
              goTo(pageText);
            } else if (event.key === 'Escape') {
              event.preventDefault();
              pageFocusedRef.current = false;
              setPageText(String(page || 1));
              event.currentTarget.blur();
            }
          }}
        />
        <span className="pdf-tools__total" aria-live="off">/ {numPages || '…'}</span>
        <button
          type="button"
          className="annotation-room__icon-btn"
          data-tool="page-next"
          onClick={() => movePage(1)}
          disabled={numPages > 0 && Number(page) >= numPages}
          aria-label="Halaman berikutnya"
          title="Halaman berikutnya"
        >
          <ChevronRight className="h-4 w-4" aria-hidden="true" />
        </button>
      </div>

      <span className="annotation-room__sep" aria-hidden="true" />

      <div className="pdf-tools__group" role="group" aria-label="Zoom" ref={zoomGroupRef}>
        <button
          type="button"
          className="annotation-room__icon-btn"
          data-tool="zoom-out"
          onClick={() => stepZoom(-1)}
          aria-label="Perkecil 20%"
          title="Perkecil 20%"
        >
          <Minus className="h-4 w-4" aria-hidden="true" />
        </button>
        <input
          className="pdf-tools__zoom"
          data-tool="zoom-input"
          aria-label="Zoom PDF dalam persen"
          title="10–400% · Lebar/Utuh · Ketik lalu Enter"
          value={zoomText}
          onFocus={() => { zoomFocusedRef.current = true; zoomCancelRef.current = false; }}
          onBlur={(event) => {
            zoomFocusedRef.current = false;
            const cancelled = zoomCancelRef.current;
            zoomCancelRef.current = false;
            const plan = zoomBlurPlan({ cancelNext: cancelled, value: event.target.value, scale });
            if (!plan.apply) {
              setZoomText(plan.text);
              return;
            }
            commitZoom(event.target.value);
          }}
          onChange={(event) => setZoomText(event.target.value)}
          onKeyDown={(event) => {
            const action = zoomInputKeyAction(event.key);
            if (action === 'commit') {
              event.preventDefault();
              zoomCancelRef.current = false;
              event.currentTarget.blur();
            } else if (action === 'cancel') {
              event.preventDefault();
              zoomCancelRef.current = true;
              zoomFocusedRef.current = false;
              setZoomText(zoomLabel(scale));
              event.currentTarget.blur();
            }
          }}
        />
        <button
          type="button"
          className="annotation-room__icon-btn pdf-tools__zoom-btn"
          data-tool="zoom-menu"
          aria-haspopup="menu"
          aria-expanded={zoomMenuOpen}
          aria-label={`Pilihan zoom: ${zoomLabel(scale)}`}
          title={`Pilihan zoom: ${zoomLabel(scale)}`}
          onClick={() => setZoomMenuOpen((v) => !v)}
        >
          {zoomLabel(scale)}
        </button>
        {zoomMenuOpen ? (
          <div className="pdf-tools__zoom-menu" role="menu" aria-label="Pilihan zoom" data-zoom-menu>
            <button
              type="button"
              role="menuitem"
              data-tool="zoom-fit-width"
              onClick={() => { onScaleChange?.('page-width'); setZoomText(zoomLabel('page-width')); setZoomMenuOpen(false); }}
              className={`pdf-tools__zoom-menu-item${scale === 'page-width' ? ' pdf-tools__zoom-menu-item--on' : ''}`}
            >
              Pas lebar
            </button>
            <button
              type="button"
              role="menuitem"
              data-tool="zoom-fit-page"
              onClick={() => { onScaleChange?.('page-fit'); setZoomText(zoomLabel('page-fit')); setZoomMenuOpen(false); }}
              className={`pdf-tools__zoom-menu-item${scale === 'page-fit' ? ' pdf-tools__zoom-menu-item--on' : ''}`}
            >
              Halaman penuh
            </button>
            {ZOOM_OPTIONS.map((value) => (
              <button
                key={value}
                type="button"
                role="menuitem"
                data-tool="zoom-option"
                onClick={() => { const next = value / 100; onScaleChange?.(next); setZoomText(zoomLabel(next)); setZoomMenuOpen(false); }}
                className={`pdf-tools__zoom-menu-item${Math.round(Number(scale) * 100) === value ? ' pdf-tools__zoom-menu-item--on' : ''}`}
              >
                {value}%
              </button>
            ))}
          </div>
        ) : null}
        <select
          className="pdf-tools__zoom-select"
          data-tool="zoom-select"
          aria-label="Pilihan zoom PDF"
          aria-hidden={isMobile ? 'true' : undefined}
          tabIndex={isMobile ? -1 : undefined}
          value={zoomSelectValue}
          onChange={(event) => {
            const value = event.target.value;
            if (value === '__manual') return;
            if (value === 'page-width' || value === 'page-fit') {
              onScaleChange?.(value);
              setZoomText(zoomLabel(value));
            } else {
              const next = Number(value) / 100;
              onScaleChange?.(next);
              setZoomText(zoomLabel(next));
            }
          }}
        >
          {zoomSelectValue === '__manual' && <option value="__manual">{Math.round(Number(scale) * 100)}%</option>}
          <option value="page-width">Pas lebar</option>
          <option value="page-fit">Halaman penuh</option>
          {ZOOM_OPTIONS.map((value) => <option key={value} value={String(value)}>{value}%</option>)}
        </select>
        <button
          type="button"
          className="annotation-room__icon-btn"
          data-tool="zoom-in"
          onClick={() => stepZoom(1)}
          aria-label="Perbesar 20%"
          title="Perbesar 20%"
        >
          <Plus className="h-4 w-4" aria-hidden="true" />
        </button>
      </div>

      {showMarkingTools && (
        <>
          <span className="annotation-room__sep" aria-hidden="true" />

          <div className="pdf-tools__group pdf-tools__seg" role="radiogroup" aria-label="Mode anotasi">
            <button
              type="button"
              role="radio"
              className={`annotation-room__btn pdf-tools__mode-btn${iconOnlyCompare ? ' pdf-tools__mode-btn--icon annotation-room__tip-host' : ''} ${!areaMode ? 'annotation-room__btn--on' : ''}`}
              data-tool="mode-text"
              onClick={() => onAreaModeChange?.(false)}
              disabled={!canEdit || hasSelectableText === false}
              aria-pressed={!areaMode}
              aria-checked={!areaMode}
              aria-keyshortcuts="t"
              aria-label="Teks"
              title={iconOnlyCompare ? undefined : "Tandai teks · blok tulisan (T)"}
            >
              <Type className="h-4 w-4" aria-hidden="true" /><span className="pdf-tools__btn-label">Teks</span>
              {iconOnlyCompare ? <span className="annotation-room__tip" data-room-tip>Teks</span> : null}
            </button>
            <button
              type="button"
              role="radio"
              className={`annotation-room__btn pdf-tools__mode-btn${iconOnlyCompare ? ' pdf-tools__mode-btn--icon annotation-room__tip-host' : ''} ${areaMode ? 'annotation-room__btn--on' : ''}`}
              data-tool="mode-area"
              onClick={() => onAreaModeChange?.(true)}
              disabled={!canEdit}
              aria-pressed={areaMode}
              aria-checked={areaMode}
              aria-keyshortcuts="a"
              aria-label="Area"
              title={iconOnlyCompare ? undefined : "Tandai area · seret kotak (A)"}
            >
              <Square className="h-4 w-4" aria-hidden="true" /><span className="pdf-tools__btn-label">Area</span>
              {iconOnlyCompare ? <span className="annotation-room__tip" data-room-tip>Area</span> : null}
            </button>
          </div>
        </>
      )}

      {!searchDisabled && (
        <div className="pdf-tools__search" role="search">
          {!searchOpen ? (
            <button
              type="button"
              className="annotation-room__icon-btn"
              data-tool="search-open"
              onClick={openSearch}
              disabled={!canSearch}
              aria-label="Cari di PDF (Ctrl+F)"
              title="Cari di PDF · Ctrl+F"
            >
              <Search className="h-4 w-4" aria-hidden="true" />
            </button>
          ) : (
            <>
              <Search className="h-4 w-4 pdf-tools__search-icon" aria-hidden="true" />
              <input
                ref={searchInputRef}
                className="pdf-tools__search-input"
                data-tool="search-input"
                aria-label="Cari di PDF"
                placeholder="Cari di PDF…"
                value={query}
                disabled={!canSearch}
                onChange={(event) => applySearch(event.target.value)}
                onKeyDown={(event) => {
                  if (event.key === 'Enter') {
                    event.preventDefault();
                    if (event.shiftKey) utils()?.findPrevious?.();
                    else utils()?.findNext?.();
                  }
                }}
              />
              <span className="pdf-tools__count" role="status" aria-live="polite" data-tool="search-count">
                {query.trim() ? (counts ? `${counts.current}/${counts.total}` : 'Mencari…') : ''}
              </span>
              <button
                type="button"
                className="annotation-room__icon-btn"
                data-tool="search-prev"
                onClick={() => utils()?.findPrevious?.()}
                disabled={!counts || searchTotal === 0}
                aria-label="Hasil sebelumnya (Shift+Enter)"
                title="Hasil sebelumnya · Shift+Enter"
              >
                <ChevronUp className="h-4 w-4" aria-hidden="true" />
              </button>
              <button
                type="button"
                className="annotation-room__icon-btn"
                data-tool="search-next"
                onClick={() => utils()?.findNext?.()}
                disabled={!counts || searchTotal === 0}
                aria-label="Hasil berikutnya (Enter)"
                title="Hasil berikutnya · Enter"
              >
                <ChevronDown className="h-4 w-4" aria-hidden="true" />
              </button>
              <button
                type="button"
                className="annotation-room__icon-btn"
                data-tool="search-close"
                onClick={closeSearch}
                aria-label="Hapus pencarian dan tutup"
                title="Hapus pencarian dan tutup (Esc)"
              >
                <X className="h-4 w-4" aria-hidden="true" />
              </button>
            </>
          )}
        </div>
      )}

      {extra}
    </div>
  );
}
