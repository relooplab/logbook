import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { Check, FileText, ListTree, Lock } from 'lucide-react';

import {
  PdfHighlighter,
  PdfLoader,
  TextHighlight,
  useHighlightContainerContext,
} from 'react-pdf-highlighter-plus';
import SelectionTip from './pdf/SelectionTip.jsx';
import LockedAreaHighlight from './pdf/LockedAreaHighlight.jsx';
import AnnotationSidebar from './pdf/AnnotationSidebar.jsx';
import AnnotationConversation from './pdf/AnnotationConversation.jsx';
import OutlinePane from './pdf/OutlinePane.jsx';
import { useAnnotationControls } from './pdf/HighlightToolbar.jsx';
import useConfirmDelete from './pdf/confirmDelete.jsx';
import PdfTools from './pdf/PdfTools.jsx';
import useSeminarMode, { SEMINAR_STATUS_LABELS } from './pdf/seminarMode.jsx';
import AnnotationRoom from './pdf/AnnotationRoom.jsx';
import {
  initialViewerPanelTab,
  normalizeRepairRequests,
  repairRequestScrollPlan,
} from './pdf/readOnlyModel.js';
import { markerNumbers, primaryAction as resolvePrimaryAction, shellTabs, shortcutsFor } from './pdf/shellModel.js';
import { useMarkerPins } from './pdf/useMarkerPins.js';
import useNoteDrafts from './pdf/useNoteDrafts.js';
import useSpreadMode from './pdf/useSpreadMode.js';
import { viewMenuItems } from './pdf/viewMenu.jsx';
import { capturePdfPosition, restorePdfPosition } from './pdf/viewPosition.js';
import { scrollHighlightToCenter } from './pdf/scrollHighlightCenter.js';
import { correctAreaSelection } from './pdf/areaPosition.js';
import { parseZoomPercent } from './pdf/zoom.js';
import {
  CONFLICT_FALLBACK_MESSAGE,
  adoptVersions,
  conflictMessage,
  createMutationQueue,
  versionsFromConfig,
  versionsFromHeaders,
  versionsPayload,
} from './pdf/viewerVersions.js';
import {
  buildPayloadFromSelection,
  statusColor,
  toAnnotation,
} from './pdf/annotationAdapter.js';
import { studentNotePermissions } from '../student/notesPanel.js';
import { visibleInstruction } from '../student/reviewLogic.js';

/**
 * Anotasi PDF dengan react-pdf-highlighter-plus — hanya dua fitur:
 *  - Text highlight: blok teks sebagai kutipan berkomentar.
 *  - Area highlight: seret kotak pada halaman.
 *
 * Layout: sidebar kiri (daftar kartu anotasi) + viewer PDF + tip mengambang
 * "+ Tambah komentar" + toolbar inline pada highlight terpilih.
 * Navigasi hash: klik kartu -> #highlight-{id} -> scroll + ring aktif.
 *
 * Logika kampus dipertahankan: tabs draf/catatan, anotasi tersimpan sebagai
 * W3C Web Annotation (backend tidak berubah), warna status
 * open/addressed/resolved, reply/tanggapan, resolve, hapus,
 * Jadikan Feedback, dan Unduh PDF dengan Anotasi (burn server-side).
 */

const DATA = window.PDF_VIEWER_DATA || {};
const { title, draftUrl, catatanUrl, hasCatatan, entryId, csrf, commentsUrl, storeUrl, resolveUrl, replyUrl, deleteUrl, updateUrl, burnUrl, canReview, canReply, canDiscuss, currentUserId, returnUrl, quickReviewUrl, returnLabel, backLabel: viewerReturnBackLabel, fromCreateRevisi, wizardParentId, wizardDraftId, canPullAnnotations, pullAnnotationsUrl, entryKind, entryStatus, isDraftPdf, isCatatanPdf, parentPdfUrl, parentCommentsUrl, parentTitle, parentEntryId, isProgramOwner } = DATA;
const canCompare = !!parentPdfUrl;
// Materi seminar: catatan pribadi dosen (lihat pdf/seminarMode.jsx).
const seminarConfig = DATA.seminar || null;
// Catatan seminar membawa tautan entri revisi setelah dikirim.
const fromItem = (item) => (seminarConfig ? { ...toAnnotation(item), entryUrl: item.entry_url || null } : toAnnotation(item));
const readOnly = DATA.readOnly === true;
const repairRequests = normalizeRepairRequests(DATA.repairRequests);

const parseIdFromHash = () => {
  const m = (document.location.hash || '').match(/^#highlight-(.+)$/);
  return m ? m[1] : null;
};

// Posisi scroll agar atas halaman `page` tepat di atas viewport.
function pageTopScroll(viewer, page) {
  try {
    const div = viewer?.getPageView?.(page - 1)?.div;
    const c = viewer?.container;
    if (!div || !c || !Number.isInteger(page) || page < 1) return null;
    const r = div.getBoundingClientRect();
    const cr = c.getBoundingClientRect();
    return c.scrollTop + (r.top - cr.top);
  } catch (e) {
    return null;
  }
}

// Gulir viewer ke halaman + lokasi (y1) target permintaan. false bila viewer belum siap.
function scrollViewerToTarget(utils, target) {
  if (!utils || !target || target.page == null) return false;
  const viewer = utils.getViewer?.();
  if (!viewer || !viewer.pagesCount || !viewer.container) return false;
  const top = pageTopScroll(viewer, target.page);
  if (top !== null) {
    let offset = 0;
    if (target.location) {
      try {
        const div = viewer.getPageView?.(target.page - 1)?.div;
        const height = div?.getBoundingClientRect?.().height || 0;
        if (height > 0) {
          offset = Math.max(0, Math.min(1, target.location.y1)) * height;
        }
      } catch (e) { /* abaikan */ }
    }
    const container = viewer.container;
    const max = Math.max(0, container.scrollHeight - container.clientHeight);
    const dest = Math.max(0, Math.min(max, top + offset - 48));
    try {
      if (typeof container.scrollTo === 'function') container.scrollTo({ top: dest, behavior: 'smooth' });
      else container.scrollTop = dest;
    } catch (e) {
      container.scrollTop = dest;
    }
    return true;
  }
  try {
    utils.goToPage?.(target.page);
    return true;
  } catch (e) {
    return false;
  }
}
const resetHash = () => {
  if (document.location.hash) document.location.hash = '';
};

// ---------------------------------------------------------------------------
// Container render tiap highlight. Toolbar aksi kampus menempel lewat slot
// extraButtons/extraPanel bawaan lib (pola example-app).
// Mode readOnly (panel berkas sebelumnya & viewer mahasiswa baca saja):
// sorotan polos tanpa toolbar aksi; klik (bukan saat memblok teks) membuka
// panel baca komentar + riwayat balasan dan/atau menggulir ke anotasi.
// ---------------------------------------------------------------------------
function ReadOnlyHighlightContainer({ highlight, meta, isScrolledTo, color, pin, onOpenOld }) {
  const [open, setOpen] = useState(false);
  const tip = meta?.comment || highlight.content?.text || '';
  const activate = () => {
    try {
      if (window.getSelection && !window.getSelection().isCollapsed) return;
    } catch (e) { /* abaikan */ }
    if (onOpenOld) onOpenOld(highlight);
    if (meta) setOpen((v) => !v);
  };
  const panel = open && meta ? (
    <div
      className="min-w-64 max-w-[85vw] max-h-[min(70vh,36rem)] overflow-y-auto rounded-md border border-border bg-bg-surface p-3 text-left shadow-lg"
      onClick={(e) => e.stopPropagation()}
    >
      <div className="mb-1.5 flex items-center justify-between gap-2">
        <span className="text-xs font-semibold text-text-primary">
          {meta.user || (meta.isDosen ? 'Dosen' : 'Mahasiswa')} · Hal. {meta.page}
        </span>
      </div>
      <p className="text-sm mb-2 break-words [overflow-wrap:anywhere] whitespace-pre-wrap">
        {meta.comment || highlight.content?.text || ''}
      </p>
      <AnnotationConversation annotation={meta} />
      <div className="mt-2 flex justify-end">
        <button
          type="button"
          onClick={() => setOpen(false)}
          className="rounded-md bg-bg-panel px-2.5 py-1 text-xs"
        >
          Tutup
        </button>
      </div>
    </div>
  ) : null;
  const extraButtons = pin != null ? <span className="annotation-pin" aria-hidden="true">{pin}</span> : undefined;
  if (highlight.type === 'text') {
    return (
      <div onClick={activate} title={tip}>
        <TextHighlight
          highlight={highlight}
          isScrolledTo={isScrolledTo}
          highlightColor={color}
          extraButtons={extraButtons}
          extraPanel={panel}
        />
      </div>
    );
  }
  return (
    <div onClick={activate} title={tip}>
      <LockedAreaHighlight
        highlight={highlight}
        isScrolledTo={isScrolledTo}
        highlightColor={color}
        extraButtons={extraButtons}
        extraPanel={panel}
      />
    </div>
  );
}

function HighlightContainer({ annotationsById, onReply, onToggleResolve, onDelete, onEdit, onSkipNext, hasNext, readOnly, readPanel = false, onOpenOld, markers = {}, permissions }) {
  const { highlight, isScrolledTo } = useHighlightContainerContext();
  const meta = annotationsById[highlight.id];
  const pin = markers[String(highlight.id)] || meta?.markerNumber || null;
  const color = statusColor(meta?.resolutionStatus);
  if (readOnly && readPanel) {
    return (
      <ReadOnlyHighlightContainer
        highlight={highlight}
        meta={meta}
        isScrolledTo={isScrolledTo}
        color={color}
        pin={pin}
        onOpenOld={onOpenOld}
      />
    );
  }
  if (readOnly) {
    const tip = meta?.comment || highlight.content?.text || '';
    const open = () => {
      try {
        if (window.getSelection && !window.getSelection().isCollapsed) return;
      } catch (e) { /* abaikan */ }
      if (onOpenOld) onOpenOld(highlight);
    };
    if (highlight.type === 'text') {
      return (
        <div onClick={open} title={tip}>
          <TextHighlight
            highlight={highlight}
            isScrolledTo={isScrolledTo}
            highlightColor={color}
            extraButtons={pin != null ? <span className="annotation-pin" aria-hidden="true">{pin}</span> : undefined}
          />
        </div>
      );
    }
    return (
      <div onClick={open} title={tip}>
        <LockedAreaHighlight
          highlight={highlight}
          isScrolledTo={isScrolledTo}
          highlightColor={color}
          extraButtons={pin != null ? <span className="annotation-pin" aria-hidden="true">{pin}</span> : undefined}
        />
      </div>
    );
  }
  const controls = useAnnotationControls(highlight, meta, {
    canReview,
    canReply,
    canDiscuss,
    currentUserId,
    onReply,
    onToggleResolve,
    onDelete,
    onEdit,
    onSkipNext,
    hasNext,
    number: pin,
    permissions,
    statusLabels: seminarConfig ? SEMINAR_STATUS_LABELS : null,
  });
  const copyText = highlight.type === 'text' ? highlight.content?.text : meta?.comment || highlight.content?.text;

  if (highlight.type === 'text') {
    return (
      <TextHighlight
        highlight={highlight}
        isScrolledTo={isScrolledTo}
        highlightColor={color}
        copyText={copyText}
        extraButtons={controls.button}
        extraPanel={controls.panel}
        onClick={controls.openFromHighlight}
        // Tanpa onDelete lib tidak menggambar toolbar; tombol bawaannya disembunyikan CSS.
        onDelete={controls.handleDelete}
      />
    );
  }
  return (
    <LockedAreaHighlight
      highlight={highlight}
      isScrolledTo={isScrolledTo}
      highlightColor={color}
      copyText={copyText}
      extraButtons={controls.button}
      extraPanel={controls.panel}
      onPartClick={controls.openFromHighlight}
      onDelete={controls.handleDelete}
    />
  );
}

// ---------------------------------------------------------------------------
// View dalam PdfLoader: PdfHighlighter text + area saja.
// ---------------------------------------------------------------------------
function HighlighterView({
  pdfDocument,
  highlights,
  annotationsById,
  actions,
  hasNext,
  areaMode,
  scale,
  initialPage,
  onPageChange,
  onScaleChange,
  onSaveSelection,
  onDocumentReady,
  onTextDetect,
  onUtilsReady,
  leftOpen,
  onLeftOpenChange,
  isMobile,
  utilsRef,
  readOnly,
  readPanel = false,
  onOpenHighlight,
  onDirtyChange,
  markers = {},
  permissions,
}) {
  const [utilsReady, setUtilsReady] = useState(false);
  const readyRef = useRef(false);
  useEffect(() => {
    if (utilsReady) return onUtilsReady();
  }, [utilsReady, onUtilsReady]);
  useEffect(() => {
    if (!pdfDocument) return;
    let cancelled = false;
    onDocumentReady(pdfDocument.numPages || 0);
    // Deteksi apakah PDF punya lapisan teks yang bisa diseleksi.
    // PDF hasil pindaian (gambar) tidak punya teks -> mode teks tak berguna.
    (async () => {
      try {
        const n = Math.min(pdfDocument.numPages || 0, 3);
        let found = 0;
        for (let p = 1; p <= n && found === 0; p++) {
          const page = await pdfDocument.getPage(p);
          if (cancelled) return;
          const tc = await page.getTextContent();
          if (cancelled) return;
          found += (tc.items || []).filter((it) => (it.str || '').trim()).length;
        }
        if (!cancelled) onTextDetect(found > 0);
      } catch (e) {
        /* abaikan: anggap teks tersedia */
      }
    })();
    return () => {
      cancelled = true;
    };
  }, [pdfDocument, onDocumentReady, onTextDetect]);

  return (
    <div className="relative flex h-full w-full">
      <OutlinePane
        pdfDocument={pdfDocument}
        utilsRef={utilsRef}
        open={leftOpen}
        onOpenChange={onLeftOpenChange}
        isMobile={isMobile}
      />
      <div className="relative min-w-0 flex-1">
        <PdfHighlighter
          pdfDocument={pdfDocument}
          highlights={highlights}
          enableAreaSelection={() => (readOnly ? false : areaMode)}
          areaSelectionMode={readOnly ? false : areaMode}
          pdfScaleValue={scale}
          initialPage={initialPage}
          onPageChange={onPageChange}
          onZoomChange={(s) => onScaleChange(Math.min(4, Math.max(0.1, Math.round(s * 100) / 100)))}
          onScrollAway={resetHash}
          utilsRef={(u) => {
            utilsRef.current = u;
            if (u && !readyRef.current) {
              readyRef.current = true;
              setUtilsReady(true);
            }
          }}
          selectionTip={readOnly ? null : <SelectionTip onSave={onSaveSelection} onDirtyChange={onDirtyChange} />}
          style={{ height: '100%' }}
        >
          <HighlightContainer
            annotationsById={annotationsById}
            onReply={actions.reply}
            onToggleResolve={actions.toggleResolve}
            onDelete={actions.remove}
            onEdit={actions.edit}
            onSkipNext={actions.skipNext}
            hasNext={hasNext}
            readOnly={readOnly}
            readPanel={readPanel}
            onOpenOld={onOpenHighlight}
            markers={markers}
            permissions={permissions}
          />
        </PdfHighlighter>
      </div>
    </div>
  );
}

function authorInitials(name) {
  const parts = String(name || 'Dosen').trim().split(/\s+/).filter(Boolean);
  if (!parts.length) return 'D';
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
  return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
}

function RepairRequestsPanel({ items, onOpen, resolveAction }) {
  return (
    <div className="annotation-sidebar" data-repair-requests>
      <div className="annotation-sidebar__list">
        <div className="annotation-sidebar__cards">
          {items.map((item, index) => {
            const instruction = visibleInstruction(item);
            const action = resolveAction ? resolveAction(item) : { mode: 'none', message: null };
            const clickable = action.mode === 'main' || action.mode === 'compare';
            const locationHint = action.mode === 'unavailable'
              ? action.message
              : clickable
                ? `Klik untuk melihat lokasi di ${action.mode === 'compare' ? 'berkas sebelumnya' : 'PDF'}.`
                : null;
            const content = (
              <>
                <div className="annotation-card__head">
                  <span className="annotation-avatar annotation-avatar--d" aria-hidden="true">
                    {authorInitials(item.author_name)}
                  </span>
                  <span className="annotation-card__author">{item.author_name || 'Dosen'}</span>
                  <span className="annotation-card__meta">
                    {item.page_number != null ? `· Hal. ${item.page_number}` : '· Permintaan umum'}
                  </span>
                </div>
                <div className="annotation-card__body">
                  <p className="annotation-card__text">
                    {String(item.text || '').trim() || 'Permintaan tanpa teks.'}
                  </p>
                  {instruction ? (
                    <p className="annotation-card__hint">Instruksi: {instruction}</p>
                  ) : null}
                  {item.student_note ? (
                    <p className="annotation-card__quote">Catatan mahasiswa: {item.student_note}</p>
                  ) : null}
                  {locationHint ? (
                    <p className="annotation-card__hint">{locationHint}</p>
                  ) : null}
                </div>
              </>
            );
            if (!clickable) {
              return (
                <div
                  key={item.id ?? `request-${index}`}
                  className="annotation-card"
                  data-repair-request={item.id ?? index}
                  style={{ cursor: 'default' }}
                >
                  {content}
                </div>
              );
            }
            return (
              <button
                key={item.id ?? `request-${index}`}
                type="button"
                onClick={() => onOpen(item)}
                className="annotation-card annotation-card--button"
                data-repair-request={item.id ?? index}
                aria-label={`Lihat permintaan ${item.author_name || 'Dosen'} di halaman ${item.page_number ?? ''}`}
              >
                {content}
              </button>
            );
          })}
        </div>
      </div>
    </div>
  );
}

function PdfLoadError({ onRetry, onBack, backLabel = 'Kembali' }) {
  return (
    <div className="flex flex-col items-center justify-center gap-3 p-8 text-center text-sm" role="alert">
      <p className="font-semibold text-status-danger">PDF tidak dapat dimuat.</p>
      <p className="max-w-md text-text-secondary">Periksa koneksi lalu coba lagi. Bila berkas sedang diganti, tunggu beberapa saat.</p>
      <div className="flex flex-wrap items-center justify-center gap-2">
        <button type="button" onClick={onRetry} className="annotation-room__btn annotation-room__btn--outline">Coba lagi</button>
        {onBack ? <button type="button" onClick={onBack} className="annotation-room__btn">{backLabel}</button> : null}
      </div>
    </div>
  );
}

function PdfViewerApp() {
  const [activeType, setActiveType] = useState(() => {
    try {
      const requested = new URLSearchParams(window.location.search).get('file');
      if (requested === 'catatan' && hasCatatan) return 'catatan';
    } catch (e) { /* abaikan */ }
    return 'draft';
  });
  const initialPageRef = useRef(null);
  if (initialPageRef.current === null) {
    try {
      const requestedPage = Number(new URLSearchParams(window.location.search).get('page'));
      initialPageRef.current = Number.isInteger(requestedPage) && requestedPage >= 1 ? requestedPage : undefined;
    } catch (e) {
      initialPageRef.current = undefined;
    }
  }
  const [annotations, setAnnotations] = useState([]);
  const [numPages, setNumPages] = useState(0);
  // Skala awal "page-width" (pas lebar panel, seperti viewer lama) agar tajam;
  // setelah pengguna zoom, onZoomChange mengisinya dengan angka.
  const [scale, setScale] = useState('page-width');
  const [zoomInput, setZoomInput] = useState('Pas');
  const [error, setError] = useState(null);
  const [areaMode, setAreaMode] = useState(false); // false = blok teks (default), true = seret area
  const [hasSelectableText, setHasSelectableText] = useState(null); // null = memeriksa, false = PDF pindaian
  const [sidebarOpen, setSidebarOpen] = useState(true);
  const [pdfReloadKey, setPdfReloadKey] = useState(0);
  const [scrolledId, setScrolledId] = useState(null);
  const [allResponded, setAllResponded] = useState(false);
  const [isMobile, setIsMobile] = useState(false);
  const [isFullscreen, setIsFullscreen] = useState(false);
  const [searchQuery, setSearchQuery] = useState('');
  const [searchCount, setSearchCount] = useState(null);
  const [leftOpen, setLeftOpen] = useState(false);
  const [searchReady, setSearchReady] = useState(false);
  const [pulling, setPulling] = useState(false);
  const [pullMessage, setPullMessage] = useState(null);
  const [pullCount, setPullCount] = useState(0);
  const noteDrafts = useNoteDrafts();
  const [versions, setVersions] = useState(() => versionsFromConfig(DATA));
  const versionsRef = useRef(versions);
  const activeTypeRef = useRef(activeType);
  activeTypeRef.current = activeType;
  const mutationQueueRef = useRef(null);
  if (!mutationQueueRef.current) mutationQueueRef.current = createMutationQueue();
  const enqueueMutation = mutationQueueRef.current;
  const deletion = useConfirmDelete();
  const seminar = useSeminarMode(seminarConfig, {
    annotations,
    setAnnotations,
    fromItem,
    csrf,
    enqueueMutation,
    hasUnsavedEdits: noteDrafts.hasUnsaved,
  });
  const adopt = useCallback((source) => {
    const next = adoptVersions(versionsRef.current, source);
    if (next === versionsRef.current) return;
    versionsRef.current = next;
    setVersions(next);
  }, []);
  // Mode banding berkas sebelumnya (hanya bila induk ber-PDF & boleh dilihat).
  const readPref = (key, def) => {
    try {
      const v = window.localStorage.getItem(key);
      return v === null ? def : v === '1';
    } catch (e) {
      return def;
    }
  };
  const [compareOpen, setCompareOpen] = useState(() => readPref('pdf-compare-open', false));
  const [compareAnn, setCompareAnn] = useState(() => readPref('pdf-compare-ann', true));
  const [syncOn, setSyncOn] = useState(() => readPref('pdf-compare-sync', true));
  const [parentAnnotations, setParentAnnotations] = useState([]);
  const [mainViewerReady, setMainViewerReady] = useState(false);
  const [parentViewerReady, setParentViewerReady] = useState(false);
  const parentUtilsRef = useRef(null);
  const syncingRef = useRef(false);
  useEffect(() => { try { window.localStorage.setItem('pdf-compare-open', compareOpen ? '1' : '0'); } catch (e) {} }, [compareOpen]);
  useEffect(() => { try { window.localStorage.setItem('pdf-compare-ann', compareAnn ? '1' : '0'); } catch (e) {} }, [compareAnn]);
  useEffect(() => { try { window.localStorage.setItem('pdf-compare-sync', syncOn ? '1' : '0'); } catch (e) {} }, [syncOn]);
  useEffect(() => {
    if (!compareOpen) {
      setParentViewerReady(false);
      parentUtilsRef.current = null;
      setPageLock(null);
    }
  }, [compareOpen]);
  // Kunci halaman: {aPage, bPage, scrollA, scrollB} — snapshot posisi kedua
  // kontainer saat dikunci. Mode longgar: pengikut yang mentok berhenti,
  // lalu tersambung lagi begitu kembali ke jangkauan.
  const [pageLock, setPageLock] = useState(null);
  const [pageA, setPageA] = useState(1);
  const [pageB, setPageB] = useState(1);
  const [parentNumPages, setParentNumPages] = useState(0);
  const [lockInputA, setLockInputA] = useState('');
  const [lockInputB, setLockInputB] = useState('');
  const [lockLoose, setLockLoose] = useState(false);
  const lockLooseRef = useRef(false);
  const setLoose = (v) => {
    if (lockLooseRef.current === v) return;
    lockLooseRef.current = v;
    setLockLoose(v);
  };
  // Ganti berkas utama membatalkan kunci (offset lama tak lagi valid).
  const fileEpochRef = useRef(activeType);
  useEffect(() => {
    setPageLock(null);
    setLoose(false);
  }, [activeType]);
  // Zoom mengubah tinggi halaman: kunci di-rebase ke atas halaman terkunci.
  // Lewati bila kunci baru saja dibatalkan oleh ganti berkas.
  useEffect(() => {
    if (fileEpochRef.current !== activeType) {
      fileEpochRef.current = activeType;
      return;
    }
    if (!pageLock) return;
    const va = utilsRef.current?.getViewer?.();
    const vb = parentUtilsRef.current?.getViewer?.();
    if (!va || !vb) return;
    const sa = pageTopScroll(va, pageLock.aPage);
    const sb = pageTopScroll(vb, pageLock.bPage);
    if (sa === null || sb === null) return;
    setPageLock({ aPage: pageLock.aPage, bPage: pageLock.bPage, scrollA: sa, scrollB: sb });
    setLoose(false);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [scale, activeType]);
  const sidebarCloseRef = useRef(null);

  const searchQueryRef = useRef('');
  searchQueryRef.current = searchQuery;

  const utilsRef = useRef(null);
  const positionsRef = useRef({ draft: null, catatan: null });
  const pendingRestoreRef = useRef(null);
  const pendingRequestScrollRef = useRef(null);
  const showCompare = compareOpen && canCompare && !isMobile;
  // Mode dua halaman (desktop saja, saling lepas dengan mode banding).
  const { spreadOn, setSpreadOn } = useSpreadMode({
    getUtils: () => utilsRef.current,
    ready: mainViewerReady,
    docKey: activeType,
    enabled: !isMobile && !showCompare,
  });

  useEffect(() => {
    setZoomInput(typeof scale === 'number' ? `${Math.round(scale * 100)}%` : 'Pas');
  }, [scale]);

  function commitZoom(value) {
    const next = value.trim().toLowerCase() === 'pas' ? 'page-width' : parseZoomPercent(value);
    if (next === null) {
      setZoomInput(typeof scale === 'number' ? `${Math.round(scale * 100)}%` : 'Pas');
      return;
    }
    setScale(next);
    setZoomInput(typeof next === 'number' ? `${Math.round(next * 100)}%` : 'Pas');
  }

  function switchFile(type, requestTarget = null) {
    if (type === activeType) return;
    positionsRef.current[activeType] = capturePdfPosition(utilsRef.current?.getViewer()) || positionsRef.current[activeType];
    if (requestTarget) {
      pendingRestoreRef.current = null;
      pendingRequestScrollRef.current = { type, target: requestTarget };
    } else {
      pendingRequestScrollRef.current = null;
      pendingRestoreRef.current = positionsRef.current[type] ? { type, position: positionsRef.current[type] } : null;
    }
    setActiveType(type);
  }

  const restorePending = useCallback((page) => {
    const pending = pendingRestoreRef.current;
    if (!pending || pending.type !== activeType || pending.position.page !== page) return;
    const viewer = utilsRef.current?.getViewer();
    if (!viewer || !viewer.pagesCount) return;
    // PDF.js may adjust the scroll position while it lays out the page/zoom.
    requestAnimationFrame(() => requestAnimationFrame(() => {
      if (pendingRestoreRef.current !== pending) return;
      if (restorePdfPosition(viewer, pending.position)) pendingRestoreRef.current = null;
    }));
  }, [activeType]);

  const flushPendingRequestScroll = useCallback(() => {
    const pending = pendingRequestScrollRef.current;
    if (!pending || pending.type !== activeType) return;
    const viewer = utilsRef.current?.getViewer();
    if (!viewer || !viewer.pagesCount) return;
    requestAnimationFrame(() => requestAnimationFrame(() => {
      if (pendingRequestScrollRef.current !== pending) return;
      if (activeTypeRef.current !== pending.type) return;
      if (scrollViewerToTarget(utilsRef.current, pending.target)) {
        pendingRequestScrollRef.current = null;
      }
    }));
  }, [activeType]);

  const pdfUrl = activeType === 'catatan' ? catatanUrl : draftUrl;

  // Esc menutup mode fullscreen.
  useEffect(() => {
    if (!isFullscreen) return;
    const onKey = (e) => {
      if (e.key === 'Escape') setIsFullscreen(false);
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [isFullscreen]);

  useEffect(() => {
    const mq = window.matchMedia('(max-width: 768px)');
    const update = () => setIsMobile(mq.matches);
    update();
    mq.addEventListener('change', update);
    return () => mq.removeEventListener('change', update);
  }, []);

  useEffect(() => {
    if (isMobile) {
      setSidebarOpen(false);
    }
  }, [isMobile]);

  // Fokus: saat sidebar dibuka (terutama mobile), pindahkan fokus ke tombol tutup
  // agar pengguna keyboard/pembaca layar langsung berada di panel anotasi.
  useEffect(() => {
    if (sidebarOpen) sidebarCloseRef.current?.focus();
  }, [sidebarOpen]);

  useEffect(() => {
    if (readOnly) return undefined;
    const onModeShortcut = (event) => {
      if (event.defaultPrevented || event.isComposing || event.ctrlKey || event.altKey || event.metaKey || event.shiftKey) return;
      const target = event.target;
      if (target instanceof HTMLElement && (target.isContentEditable || target.closest('input, textarea, select, [role="textbox"]'))) return;
      const key = event.key.toLowerCase();
      const textShortcut = key === 't';
      const areaShortcut = key === 'a';
      if (!textShortcut && !areaShortcut) return;
      if (textShortcut && hasSelectableText === false) return;
      event.preventDefault();
      setAreaMode(areaShortcut);
    };
    document.addEventListener('keydown', onModeShortcut);
    return () => document.removeEventListener('keydown', onModeShortcut);
  }, [hasSelectableText, readOnly]);

  // (Mode dua halaman dimatikan — satu halaman penuh agar fokus & stabil di mobile.)

  function doSearch(q) {
    searchQueryRef.current = q;
    setSearchQuery(q);
    if (!q.trim()) {
      setSearchCount(null);
      utilsRef.current?.clearSearch?.();
      return;
    }
    setSearchCount(null);
    utilsRef.current?.search?.(q);
  }
  function clearSearchBox() {
    searchQueryRef.current = '';
    setSearchQuery('');
    setSearchCount(null);
    utilsRef.current?.clearSearch?.();
  }

  const handleUtilsReady = useCallback(() => {
    const utils = utilsRef.current;
    const bus = utils?.getEventBus();
    if (!bus) return;
    setSearchReady(true);
    const restoreFirstPage = () => {
      restorePending(1);
      flushPendingRequestScroll();
    };
    bus.on('pagesinit', restoreFirstPage);
    if (utils.getViewer()?.pagesCount) restoreFirstPage();
    const onCount = (e) => {
      if (!searchQueryRef.current.trim()) return;
      if (e.rawQuery != null && e.rawQuery !== searchQueryRef.current) return;
      if (e.state === 1) {
        setSearchCount({ current: 0, total: 0 });
        return;
      }
      if (e.state === 3) return;
      setSearchCount(e.matchesCount || { current: 0, total: 0 });
    };
    bus.on('updatefindmatchescount', onCount);
    bus.on('updatefindcontrolstate', onCount);
    return () => {
      bus.off('updatefindmatchescount', onCount);
      bus.off('updatefindcontrolstate', onCount);
      bus.off('pagesinit', restoreFirstPage);
      utils.clearSearch();
    };
  }, [restorePending, flushPendingRequestScroll]);

  // ---------------------------------------------------------------- muat anotasi
  const reloadComments = useCallback(async (type) => {
    const targetType = type || activeTypeRef.current;
    try {
      const r = await fetch(commentsUrl + '?type=' + targetType, { credentials: 'same-origin' });
      if (!r.ok) return false;
      adopt(versionsFromHeaders(r));
      const list = await r.json();
      if (Array.isArray(list) && targetType === activeTypeRef.current) {
        setAnnotations(list.map(fromItem));
      }
      return true;
    } catch (e) {
      return false;
    }
  }, [adopt]);

  useEffect(() => {
    let cancelled = false;
    setError(null);
    setAnnotations([]);
    setAllResponded(false);
    setNumPages(0);
    setScrolledId(null);
    setHasSelectableText(null);
    searchQueryRef.current = '';
    setSearchQuery('');
    setSearchCount(null);
    setSearchReady(false);
    setScale(positionsRef.current[activeType]?.scale ?? 'page-width');
    utilsRef.current = null;
    if (!pdfUrl) {
      setError('Tidak ada file PDF untuk ditampilkan.');
      return;
    }
    // Edge non-PDF (doc/docx bila institusi mengizinkan): jangan tampilkan kanvas
    // kosong — arahkan unduh file asli.
    const activeIsPdf = activeType === 'catatan' ? isCatatanPdf !== false : isDraftPdf !== false;
    if (!activeIsPdf) {
      setError('NON_PDF');
      return;
    }
    fetch(commentsUrl + '?type=' + activeType, { credentials: 'same-origin' })
      .then((r) => {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        adopt(versionsFromHeaders(r));
        return r.json();
      })
      .then((list) => {
        if (!cancelled) {
          setAnnotations(list.map(fromItem));
        }
      })
      .catch(() => {
        if (!cancelled) {
          setError('Gagal memuat anotasi.');
        }
      });
    return () => {
      cancelled = true;
    };
  }, [activeType, pdfUrl, adopt]);

  const handleConflict = useCallback(async (res, fallback = CONFLICT_FALLBACK_MESSAGE) => {
    let body = null;
    try {
      body = await res.json();
    } catch (e) {
      body = null;
    }
    if (body) adopt(body);
    await reloadComments();
    alert(conflictMessage(body, fallback));
    return false;
  }, [adopt, reloadComments]);

  const highlights = useMemo(() => annotations.map((a) => a.highlight), [annotations]);
  const annotationsById = useMemo(() => {
    const map = {};
    annotations.forEach((a) => {
      map[String(a.id)] = a;
    });
    return map;
  }, [annotations]);

  // ---------------------------------------------------------------- banding berkas sebelumnya
  useEffect(() => {
    if (!compareOpen || !parentCommentsUrl) return;
    let cancelled = false;
    fetch(parentCommentsUrl + '?type=draft', { credentials: 'same-origin' })
      .then((r) => {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
      })
      .then((list) => {
        if (!cancelled) setParentAnnotations(list.map(toAnnotation));
      })
      .catch(() => {
        if (!cancelled) setParentAnnotations([]);
      });
    return () => {
      cancelled = true;
    };
  }, [compareOpen, parentCommentsUrl]);

  const noopActions = useMemo(() => ({ reply: () => {}, toggleResolve: () => {}, remove: () => {}, edit: () => {}, skipNext: () => {} }), []);

  const parentHighlights = useMemo(() => parentAnnotations.map((a) => a.highlight), [parentAnnotations]);
  const parentById = useMemo(() => {
    const map = {};
    parentAnnotations.forEach((a) => {
      map[String(a.id)] = a;
    });
    return map;
  }, [parentAnnotations]);

  const scrollParentTo = useCallback((hl) => {
    try {
      const target = parentById[String(hl.id)] || hl;
      if (parentUtilsRef.current && target.highlight) {
        scrollHighlightToCenter(parentUtilsRef.current, target.highlight);
      }
    } catch (e) { /* abaikan */ }
  }, [parentById]);

  const handleMainUtilsReady = useCallback(() => {
    setMainViewerReady(true);
    handleUtilsReady();
  }, [handleUtilsReady]);

  // Sinkron gulir dua arah; toleransi 2px cegah pantulan.
  // Tanpa kunci: proporsional. Dengan kunci: offset relatif terhadap snapshot
  // (longgar — pengikut yang mentok berhenti lalu tersambung lagi).
  useEffect(() => {
    if (!compareOpen || !syncOn) return;
    const a = utilsRef.current?.getViewer?.()?.container;
    const b = parentUtilsRef.current?.getViewer?.()?.container;
    if (!a || !b || a === b) return;
    const lock = pageLock;
    const apply = (from, to, fromLock, toLock) => {
      if (syncingRef.current) return;
      let target;
      let slipped = false;
      if (lock && fromLock !== null && toLock !== null) {
        target = toLock + (from.scrollTop - fromLock);
      } else {
        const fMax = from.scrollHeight - from.clientHeight;
        const tMax = to.scrollHeight - to.clientHeight;
        if (fMax <= 0 || tMax <= 0) return;
        target = (from.scrollTop / fMax) * tMax;
      }
      const max = to.scrollHeight - to.clientHeight;
      const clamped = Math.max(0, Math.min(max < 0 ? 0 : max, target));
      slipped = Math.abs(clamped - target) > 2;
      if (Math.abs(to.scrollTop - clamped) < 2 && !slipped) { setLoose(false); return; }
      setLoose(lock ? slipped : false);
      if (Math.abs(to.scrollTop - clamped) < 2) return;
      syncingRef.current = true;
      to.scrollTop = clamped;
      requestAnimationFrame(() => { syncingRef.current = false; });
    };
    const onA = () => apply(a, b, lock ? lock.scrollA : null, lock ? lock.scrollB : null);
    const onB = () => apply(b, a, lock ? lock.scrollB : null, lock ? lock.scrollA : null);
    a.addEventListener('scroll', onA, { passive: true });
    b.addEventListener('scroll', onB, { passive: true });
    return () => {
      a.removeEventListener('scroll', onA);
      b.removeEventListener('scroll', onB);
    };
  }, [compareOpen, syncOn, mainViewerReady, parentViewerReady, activeType, pageLock]);

  const scrollToPageTop = (utils, page) => {
    try {
      const viewer = utils?.current?.getViewer?.();
      if (!viewer || !Number.isInteger(page) || page < 1) return null;
      const top = pageTopScroll(viewer, page);
      if (top === null) return null;
      viewer.container.scrollTop = top;
      return top;
    } catch (e) {
      return null;
    }
  };

  const lockCurrentPair = () => {
    const va = utilsRef.current?.getViewer?.();
    const vb = parentUtilsRef.current?.getViewer?.();
    if (!va || !vb) return;
    const pa = va.currentPageNumber || pageA || 1;
    const pb = vb.currentPageNumber || pageB || 1;
    if (!syncOn) setSyncOn(true);
    setPageLock({ aPage: pa, bPage: pb, scrollA: va.container.scrollTop, scrollB: vb.container.scrollTop });
    setLoose(false);
    setLockInputA('');
    setLockInputB('');
  };

  const lockManualPair = () => {
    const va = utilsRef.current?.getViewer?.();
    const vb = parentUtilsRef.current?.getViewer?.();
    if (!va || !vb) return;
    const pa = parseInt(lockInputA, 10);
    const pb = parseInt(lockInputB, 10);
    if (!Number.isInteger(pa) || pa < 1 || (numPages > 0 && pa > numPages)) return;
    if (!Number.isInteger(pb) || pb < 1 || (parentNumPages > 0 && pb > parentNumPages)) return;
    const sa = scrollToPageTop(utilsRef, pa);
    const sb = scrollToPageTop(parentUtilsRef, pb);
    if (sa === null || sb === null) return;
    if (!syncOn) setSyncOn(true);
    setPageLock({ aPage: pa, bPage: pb, scrollA: sa, scrollB: sb });
    setLoose(false);
    setLockInputA('');
    setLockInputB('');
  };

  const unlockPair = () => {
    setPageLock(null);
    setLoose(false);
  };

  // ---------------------------------------------------------------- navigasi hash ala demo
  const scrollToAnnotation = useCallback((a) => {
    const target = annotationsById[String(a.id)] || a;
    try {
      if (utilsRef.current && target.highlight) {
        scrollHighlightToCenter(utilsRef.current, target.highlight);
        return;
      }
    } catch (e) {
      /* abaikan, highlight belum siap */
    }
  }, [annotationsById]);

  const getAnnotationById = useCallback((id) => annotations.find((x) => String(x.id) === String(id)) || null, [annotations]);

  // PDF pindaian tak punya teks yang bisa diblok -> paksa mode Area; selain itu tetap mode Teks.
  useEffect(() => {
    if (!readOnly && hasSelectableText === false) setAreaMode(true);
  }, [hasSelectableText, readOnly]);

  const handleTextDetect = useCallback((v) => setHasSelectableText(v), []);

  function zoomIn() {
    const currentScale = utilsRef.current?.getViewer()?.currentScale || 1;
    setScale(Math.min(4, Math.round((currentScale + 0.2) * 100) / 100));
  }
  function zoomOut() {
    const currentScale = utilsRef.current?.getViewer()?.currentScale || 1;
    setScale(Math.max(0.1, Math.round((currentScale - 0.2) * 100) / 100));
  }

  useEffect(() => {
    const onHashChange = () => {
      const id = parseIdFromHash();
      setScrolledId(id);
      if (id) {
        const found = getAnnotationById(id);
        if (found) scrollToAnnotation(found);
      }
    };
    window.addEventListener('hashchange', onHashChange);
    onHashChange();
    return () => window.removeEventListener('hashchange', onHashChange);
  }, [getAnnotationById, scrollToAnnotation]);

  const openAnnotation = useCallback((a) => {
    pendingRestoreRef.current = null;
    pendingRequestScrollRef.current = null;
    const next = `#highlight-${a.id}`;
    if (document.location.hash === next) {
      setScrolledId(String(a.id));
      scrollToAnnotation(a);
    } else {
      document.location.hash = next; // memicu hashchange -> scroll + ring
    }
    if (isMobile) setSidebarOpen(false);
  }, [scrollToAnnotation, isMobile]);

  const requestScrollPlan = useCallback((item) => repairRequestScrollPlan(item, {
    entryId,
    parentEntryId,
    compareOpen,
    activeType,
    hasMainFile: !!draftUrl,
  }), [entryId, parentEntryId, compareOpen, activeType]);

  const scrollToRepairRequest = useCallback((item) => {
    const plan = requestScrollPlan(item);
    if (plan.mode === 'compare') {
      scrollViewerToTarget(parentUtilsRef.current, plan.target);
      return;
    }
    if (plan.mode !== 'main') return;
    if (isMobile) setSidebarOpen(false);
    if (plan.switchToMain) {
      switchFile('draft', plan.target);
      return;
    }
    if (!scrollViewerToTarget(utilsRef.current, plan.target)) {
      pendingRequestScrollRef.current = { type: 'draft', target: plan.target };
    }
  }, [requestScrollPlan, isMobile]);

  // ---------------------------------------------------------------- antrean tanggapan
  const unrespondedDosen = useMemo(() => (canReply && !readOnly
    ? annotations
        .filter((a) => a.isDosen && a.resolutionStatus === 'open' && !a.reply)
        .sort((x, y) => (x.page - y.page) || (y.y1 - x.y1) || (x.x1 - x.x1))
    : []), [annotations, canReply, readOnly]);

  function nextUnresponded(excludeId) {
    return annotations
      .filter((x) => x.isDosen && x.resolutionStatus === 'open' && !x.reply && x.id !== excludeId)
      .sort((x, y) => (x.page - y.page) || (y.y1 - x.y1) || (y.x1 - x.x1))[0] || null;
  }

  // ---------------------------------------------------------------- simpan (dari SelectionTip)
  async function saveAnnotation(selection, commentText) {
    if (readOnly) return false;
    if (!selection || !selection.position) return false;
    const comment = (commentText || '').trim() || 'Tandai area';
    const corrected = correctAreaSelection(selection, utilsRef.current?.getViewer());
    const payload = buildPayloadFromSelection(entryId, activeType, corrected, comment);
    const fileType = activeType;
    return enqueueMutation(async () => {
      try {
        const res = await fetch(storeUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
          credentials: 'same-origin',
          body: JSON.stringify({
            file_type: fileType,
            payload,
            ...(seminarConfig ? { comment } : null),
            ...versionsPayload(versionsRef.current),
          }),
        });
        if (res.status === 409) return handleConflict(res);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const saved = await res.json();
        adopt(saved);
        setAnnotations((a) => [...a, toAnnotation({ ...saved, is_dosen: canReview ? true : saved.is_dosen })]);
        return true;
      } catch (e) {
        alert('Gagal menyimpan anotasi.');
        return false;
      }
    });
  }

  // ---------------------------------------------------------------- reply / resolve / hapus
  async function saveReply(id, reply) {
    if (readOnly) return false;
    if (!replyUrl || !String(reply || '').trim()) return false;
    return enqueueMutation(async () => {
      try {
        const res = await fetch(replyUrl.replace('{id}', id), {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
          credentials: 'same-origin',
          body: JSON.stringify({ reply }),
        });
        if (res.status === 409) return handleConflict(res);
        if (!res.ok) {
          alert('Gagal menyimpan balasan. Status: ' + res.status);
          return false;
        }
        const d = await res.json();
        adopt(d);
        setAnnotations((a) => a.map((x) => (x.id === id ? {
          ...x,
          reply: d.reply || '',
          replies: d.replies || [],
          resolutionStatus: d.resolution_status || x.resolutionStatus,
          resolved: (d.resolution_status || x.resolutionStatus) === 'resolved',
        } : x)));
        // Lanjut otomatis ke anotasi dosen berikutnya yang belum ditanggapi.
        const next = nextUnresponded(id);
        if (next) openAnnotation(next);
        else setAllResponded(true);
        return true;
      } catch (e) {
        alert('Gagal menyimpan balasan.');
        return false;
      }
    });
  }

  async function toggleResolve(id) {
    if (readOnly) return false;
    return enqueueMutation(async () => {
      try {
        const res = await fetch(resolveUrl.replace('{id}', id), {
          method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, credentials: 'same-origin',
        });
        if (res.status === 409) return handleConflict(res);
        if (!res.ok) {
          alert('Gagal mengubah status anotasi. Status: ' + res.status);
          return false;
        }
        const d = await res.json();
        adopt(d);
        setAnnotations((a) => a.map((x) => (x.id === id ? {
          ...x,
          resolved: d.resolution_status === 'resolved',
          resolutionStatus: d.resolution_status,
        } : x)));
        return true;
      } catch (e) {
        alert('Gagal mengubah status anotasi.');
        return false;
      }
    });
  }

  async function removeAnnotation(id) {
    if (readOnly) return false;
    if (!(await deletion.confirmDelete())) return false;
    return enqueueMutation(async () => {
      try {
        const res = await fetch(deleteUrl.replace('{id}', id), {
          method: 'DELETE',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
          credentials: 'same-origin',
          body: JSON.stringify(versionsPayload(versionsRef.current)),
        });
        if (res.status === 409) return handleConflict(res);
        if (!res.ok) {
          alert('Gagal menghapus anotasi. Status: ' + res.status);
          return false;
        }
        const d = await res.json().catch(() => null);
        if (d) adopt(d);
        setAnnotations((a) => a.filter((x) => x.id !== id));
        if (String(scrolledId) === String(id)) {
          setScrolledId(null);
          resetHash();
        }
        return true;
      } catch (e) {
        alert('Gagal menghapus anotasi.');
        return false;
      }
    });
  }

  async function saveEdit(id, comment) {
    if (readOnly) return false;
    const text = String(comment || '').trim();
    if (!updateUrl || !text) return false;
    return enqueueMutation(async () => {
      try {
        const res = await fetch(updateUrl.replace('{id}', id), {
          method: 'PATCH',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
          credentials: 'same-origin',
          body: JSON.stringify({
            comment: text,
            ...versionsPayload(versionsRef.current),
          }),
        });
        if (res.status === 409) return handleConflict(res);
        if (!res.ok) {
          alert('Gagal menyimpan perubahan. Status: ' + res.status);
          return false;
        }
        const d = await res.json();
        adopt(d);
        setAnnotations((a) => a.map((x) => (x.id === id ? {
          ...x,
          comment: d.comment || text,
          highlight: x.highlight ? {
            ...x.highlight,
            content: { ...(x.highlight.content || {}), text: d.comment || text },
          } : x.highlight,
        } : x)));
        return true;
      } catch (e) {
        alert('Gagal menyimpan perubahan.');
        return false;
      }
    });
  }

  function skipToNext(excludeId) {
    const next = nextUnresponded(excludeId);
    if (next) openAnnotation(next);
  }

  async function pullToTable() {
    if (readOnly) return;
    if (!pullAnnotationsUrl || pulling) return;
    setPulling(true);
    setPullMessage(null);
    try {
      await enqueueMutation(async () => {
        const res = await fetch(pullAnnotationsUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
          credentials: 'same-origin',
          body: JSON.stringify(versionsPayload(versionsRef.current)),
        });
        const d = await res.json().catch(() => ({}));
        if (res.status === 409) {
          adopt(d);
          await reloadComments();
          throw new Error(conflictMessage(d));
        }
        if (!res.ok) throw new Error(d.message || ('HTTP ' + res.status));
        adopt(d);
        var skipNote = d.skipped_empty > 0 ? ' ' + d.skipped_empty + ' yang kosong dilewati.' : '';
        if (d.pulled > 0) {
          setPullCount(d.pulled);
          setPullMessage(d.pulled + (entryKind === 'revisi' ? ' jawaban sudah disalin.' : ' poin sudah disalin.') + ' Kembali dan lengkapi.' + skipNote);
        } else {
          setPullMessage('Belum ada yang baru. Tandai dulu, lalu klik lagi.' + skipNote);
        }
      });
    } catch (e) {
      setPullMessage(e?.message && e.message !== 'Failed to fetch' ? e.message : 'Gagal. Coba lagi.');
    } finally {
      setPulling(false);
    }
  }

  const actions = useMemo(() => ({
    reply: saveReply,
    toggleResolve,
    remove: removeAnnotation,
    edit: saveEdit,
    skipNext: skipToNext,
  }), [annotations]); // eslint-disable-line react-hooks/exhaustive-deps

  // Kembali ke halaman revisi (manual, via tombol di banner sukses).
  function goBackToRevision() {
    if (returnUrl) window.location.href = returnUrl;
  }

  // Kembali ke wizard create-revisi: beri sinyal ke tab wizard agar auto-pull
  // lalu tutup tab ini (kembali fokus ke tab wizard). Bila tab viewer dibuka
  // manual (tanpa opener), fallback ke navigasi returnUrl seperti biasa.
  // Sinyal ditulis dalam 3 bentuk agar wizard selalu cocok:
  // spesifik entry, generik JSON, dan parent (kasus anotasi di induk).
  function signalWizardReturn() {
    try {
      var now = String(Date.now());
      localStorage.setItem('lbta-revisi-autopull:' + entryId, now);
      if (wizardDraftId && String(wizardDraftId) !== String(entryId)) {
        localStorage.setItem('lbta-revisi-autopull:' + wizardDraftId, now);
      }
      var parentKey = wizardParentId || (entryKind !== 'revisi' ? entryId : null);
      if (parentKey) {
        localStorage.setItem('lbta-revisi-autopull:parent:' + parentKey, now);
      }
      localStorage.setItem('lbta-revisi-autopull', JSON.stringify({
        entryId: entryId, wizardParentId: wizardParentId || null,
        wizardDraftId: wizardDraftId || null, at: Date.now(),
      }));
    } catch (e) { /* abaikan */ }
  }
  function goBackFromWizard() {
    signalWizardReturn();
    if (window.opener) { window.close(); return; }
    if (returnUrl) window.location.href = returnUrl;
  }

  const markers = useMemo(() => markerNumbers(annotations), [annotations]);
  const parentMarkerNumbers = useMemo(() => markerNumbers(parentAnnotations), [parentAnnotations]);
  const mainPinItems = useMemo(() => annotations.map(({ id, page, x1, y1, x2, y2 }) => ({ id, page, x1, y1, x2, y2 })), [annotations]);
  const parentPinItems = useMemo(() => parentAnnotations.map(({ id, page, x1, y1, x2, y2 }) => ({ id, page, x1, y1, x2, y2 })), [parentAnnotations]);
  useMarkerPins({ scopeSelector: '[data-viewer-main]', items: mainPinItems, onOpen: openAnnotation });
  useMarkerPins({ scopeSelector: compareOpen ? '[data-viewer-compare]' : null, items: parentPinItems, onOpen: scrollParentTo });

  const role = canReview ? 'dosen' : 'mahasiswa';
  const viewerPermissions = role === 'mahasiswa'
    ? studentNotePermissions({
      canEdit: !readOnly,
      userId: currentUserId,
      isProgramOwner: isProgramOwner === true,
    })
    : undefined;
  const backLabel = seminarConfig ? 'Kembali'
    : role === 'dosen' ? 'Kembali ke peninjauan'
    : (viewerReturnBackLabel || (fromCreateRevisi ? 'Kembali' : (readOnly ? 'Kembali ke detail entri' : 'Kembali ke logbook')));
  const mainFileLabel = activeType === 'catatan'
    ? 'Catatan perbaikan'
    : (role === 'mahasiswa' && ['draft', 'revision_in_progress'].includes(entryStatus) ? 'Draf' : 'Berkas utama');
  const subtitle = seminarConfig
    ? ['Materi seminar', title, seminarConfig.studentName].filter(Boolean).join(' · ')
    : [mainFileLabel, title, readOnly ? 'Baca saja' : null].filter(Boolean).join(' · ');

  const mainPane = (
    <div className="relative flex min-h-0 flex-1 overflow-hidden" data-viewer-main>
      <div className="relative min-w-0 flex-1 flex flex-col">
        {showCompare && (
          <p className="viewer-compare-label">
            <span className="font-semibold">Berkas baru</span>
          </p>
        )}
        <div className="relative min-w-0 flex-1">
        {error === 'NON_PDF' ? (
          <div className="flex flex-col items-center justify-center gap-3 p-8 text-center text-sm">
            <p className="font-semibold">File ini bukan PDF sehingga tidak bisa dianotasi di sini.</p>
            <p className="text-text-secondary">Unduh file asli, perbaiki, lalu unggah ulang sebagai PDF bila perlu anotasi.</p>
            <a href={pdfUrl} download className="rounded-lg bg-brand px-4 py-2 font-semibold text-on-accent hover:opacity-90">
              Unduh file asli
            </a>
          </div>
        ) : error ? (
          <div className="flex items-center justify-center p-8 text-center text-sm text-status-danger">
            {error}
          </div>
        ) : null}
        {!error && pdfUrl && (
          <PdfLoader
            key={`${activeType}-${pdfReloadKey}`}
            document={pdfUrl}
            disableAutoFetch={false}
            enableCache={pdfReloadKey === 0}
            beforeLoad={() => (
              <div className="flex items-center justify-center p-8 text-center text-sm text-text-secondary">
                Memuat PDF…
              </div>
            )}
            errorMessage={() => (
              <PdfLoadError
                onRetry={() => setPdfReloadKey((key) => key + 1)}
                onBack={() => goBack()}
                backLabel={backLabel}
              />
            )}
          >
            {(pdfDocument) => (
              <HighlighterView
                pdfDocument={pdfDocument}
                highlights={highlights}
                annotationsById={annotationsById}
                actions={actions}
                hasNext={unrespondedDosen.length > 0}
                areaMode={areaMode}
                scale={scale}
                    initialPage={positionsRef.current[activeType]?.page ?? initialPageRef.current}
                    onPageChange={(p) => { setPageA(p); restorePending(p); }}
                onScaleChange={setScale}
                onSaveSelection={saveAnnotation}
                onDocumentReady={setNumPages}
                onTextDetect={handleTextDetect}
                onUtilsReady={handleMainUtilsReady}
                leftOpen={leftOpen}
                onLeftOpenChange={setLeftOpen}
                isMobile={isMobile}
                utilsRef={utilsRef}
                readOnly={readOnly}
                readPanel={readOnly}
                onOpenHighlight={openAnnotation}
                onDirtyChange={seminar.onDirtyChange}
                markers={markers}
                permissions={seminar.enabled ? seminar.sidebarProps.permissions : viewerPermissions}
              />
            )}
          </PdfLoader>
        )}
        </div>
      </div>
    </div>
  );

  const comparePane = showCompare ? (
    <div className="flex min-h-0 flex-col overflow-hidden" data-viewer-compare>
      <p className="viewer-compare-label">
        <span className="font-semibold">Berkas sebelumnya</span>
      </p>
      <div className="relative min-h-0 flex-1">
        <PdfLoader
          key="parent"
          document={parentPdfUrl}
          disableAutoFetch={false}
          beforeLoad={() => (
            <div className="flex items-center justify-center p-8 text-center text-sm text-text-secondary">
              Memuat berkas sebelumnya…
            </div>
          )}
          errorMessage={() => (
            <div className="flex items-center justify-center p-8 text-center text-sm text-status-danger">
              Gagal memuat berkas sebelumnya.
            </div>
          )}
        >
          {(parentDoc) => (
            <HighlighterView
              readOnly
              readPanel={false}
              pdfDocument={parentDoc}
              highlights={compareAnn ? parentHighlights : []}
              annotationsById={parentById}
              actions={noopActions}
              hasNext={false}
              areaMode={false}
              scale={scale}
              initialPage={undefined}
                onPageChange={(p) => setPageB(p)}
              onScaleChange={setScale}
                onSaveSelection={() => {}}
                                  onDocumentReady={(n) => setParentNumPages(n || 0)}
              onTextDetect={() => {}}
              onUtilsReady={() => setParentViewerReady(true)}
              leftOpen={false}
              onLeftOpenChange={() => {}}
              isMobile={isMobile}
              utilsRef={parentUtilsRef}
              onOpenHighlight={scrollParentTo}
              markers={parentMarkerNumbers}
            />
          )}
        </PdfLoader>
      </div>
    </div>
  ) : null;

  const viewerRequests = role === 'mahasiswa' ? repairRequests : [];
  const finishLabel = readOnly
    ? null
    : (fromCreateRevisi ? (returnLabel || 'Kembali') : (role === 'dosen' ? null : 'Selesai menandai'));
  const primarySpec = resolvePrimaryAction({ role, finishLabel });
  const goBack = () => {
    if (readOnly) {
      if (returnUrl) window.location.href = returnUrl;
      return;
    }
    if (fromCreateRevisi) goBackFromWizard();
    else if (returnUrl) window.location.href = returnUrl;
  };
  const finishAction = primarySpec ? {
    ...primarySpec,
    icon: <Check className="h-4 w-4" aria-hidden="true" />,
    onClick: goBack,
  } : null;
  const primary = seminar.enabled ? seminar.primary : finishAction;

  const defaultPanelTab = initialViewerPanelTab({ requests: viewerRequests, role });
  const tabs = shellTabs(role, {
    catatanCount: annotations.length,
    secondCount: viewerRequests.length,
  }).filter((tab) => !seminarConfig || tab.id === 'catatan').map((tab) => ({
    ...tab,
    content: tab.id === 'catatan' ? (
      <AnnotationSidebar
        annotations={annotations}
        scrolledId={scrolledId}
        canReview={canReview}
        canReply={canReply}
        canDiscuss={canDiscuss}
        currentUserId={currentUserId}
        unrespondedCount={unrespondedDosen.length}
        onOpen={openAnnotation}
        onReply={saveReply}
        onToggleResolve={toggleResolve}
        onDelete={removeAnnotation}
        onEdit={saveEdit}
        permissions={viewerPermissions}
        noteDrafts={noteDrafts}
        readOnly={readOnly}
        {...seminar.sidebarProps}
      />
    ) : canReview ? (
      <div className="annotation-empty">
        <div className="annotation-empty__icon"><FileText className="h-5 w-5" aria-hidden="true" /></div>
        <b>Poin peninjauan</b>
        <p>Buka Ruang Kerja Peninjauan untuk menilai poin per poin.</p>
      </div>
    ) : viewerRequests.length > 0 ? (
      <RepairRequestsPanel
        items={viewerRequests}
        onOpen={scrollToRepairRequest}
        resolveAction={requestScrollPlan}
      />
    ) : (
      <div className="annotation-empty">
        <div className="annotation-empty__icon"><FileText className="h-5 w-5" aria-hidden="true" /></div>
        <b>Permintaan perbaikan</b>
        <p>Tidak ada permintaan perbaikan pada dokumen ini.</p>
      </div>
    ),
  }));

  const menuItems = [...(seminar.menuItems || [])];
  if (hasCatatan) {
    menuItems.push({
      key: 'switch-draft', label: 'Berkas utama (Draf)', tool: 'switch-file-draft', pressed: activeType === 'draft',
      on: activeType === 'draft', onClick: () => switchFile('draft'),
      icon: <FileText className="h-4 w-4" aria-hidden="true" />,
    });
    menuItems.push({
      key: 'switch-catatan', label: 'Berkas catatan', tool: 'switch-file-catatan', pressed: activeType === 'catatan',
      on: activeType === 'catatan', onClick: () => switchFile('catatan'),
      icon: <FileText className="h-4 w-4" aria-hidden="true" />,
    });
    menuItems.push({ type: 'separator' });
  }
  menuItems.push(...viewMenuItems({
    leftOpen,
    onToggleOutline: () => setLeftOpen((v) => !v),
    spreadOn,
    onToggleSpread: () => { if (!spreadOn) setCompareOpen(false); setSpreadOn((v) => !v); },
    isMobile,
    spreadDisabled: showCompare,
    spreadDisabledTitle: 'Matikan mode banding dulu untuk memakai dua halaman',
  }));
  if (canPullAnnotations && !readOnly) {
    menuItems.push({
      key: 'pull', label: pulling ? 'Menyalin…' : ('Salin ke Jawaban' + (pullCount > 0 ? ' (' + pullCount + ')' : '')),
      tool: 'pull-annotations', onClick: pullToTable, disabled: pulling,
      icon: <ListTree className="h-4 w-4" aria-hidden="true" />,
    });
  }

  const capsuleExtra = showCompare ? (
    <div className="annotation-room__capsule-group" role="group" aria-label="Bandingkan berkas">
      <button type="button" onClick={() => compareOpen && setCompareAnn((v) => !v)} disabled={!compareOpen}
        aria-pressed={compareAnn} data-tool="toggle-compare-ann"
        className={`annotation-room__btn ${compareAnn ? 'annotation-room__btn--on' : ''}`}>
        Anotasi lama: {compareAnn ? 'Tampil' : 'Sembunyi'}
      </button>
      <button type="button" onClick={() => { if (!compareOpen) return; if (syncOn) unlockPair(); setSyncOn(!syncOn); }}
        disabled={!compareOpen} aria-pressed={syncOn} data-tool="toggle-sync"
        className={`annotation-room__btn ${syncOn ? 'annotation-room__btn--on' : ''}`}>
        Sinkron: {syncOn ? 'Aktif' : 'Nonaktif'}
      </button>
      <span className="pdf-tools__total" aria-live="off">
        Hal. {pageA}{numPages ? `/${numPages}` : ''} ↔ {pageB}{parentNumPages ? `/${parentNumPages}` : ''}
      </span>
      {pageLock ? (
        <>
          <span className="pdf-tools__total" data-lock-label title="Halaman terkunci">
            Terkunci: {pageLock.aPage} ↔ {pageLock.bPage}{lockLoose ? ' · longgar' : ''}
          </span>
          <button type="button" onClick={unlockPair} data-tool="unlock-pair" className="annotation-room__btn">Buka</button>
        </>
      ) : (
        <>
          <button type="button" onClick={() => compareOpen && lockCurrentPair()} data-tool="lock-current"
            className="annotation-room__btn pdf-tools__lock-btn annotation-room__tip-host" aria-label="Kunci pasangan ini">
            <Lock className="h-4 w-4" aria-hidden="true" />
            <span className="pdf-tools__lock-label">Kunci pasangan ini</span>
            <span className="annotation-room__tip" data-room-tip>Kunci pasangan ini</span>
          </button>
          <input value={lockInputA} onChange={(e) => setLockInputA(e.target.value.replace(/[^0-9]/g, '').slice(0, 4))}
            aria-label="Nomor halaman berkas baru" data-tool="pair-new" placeholder={`${pageA}`} inputMode="numeric" className="pdf-tools__num" />
          <input value={lockInputB} onChange={(e) => setLockInputB(e.target.value.replace(/[^0-9]/g, '').slice(0, 4))}
            aria-label="Nomor halaman berkas sebelumnya" data-tool="pair-old" placeholder={`${pageB}`} inputMode="numeric" className="pdf-tools__num" />
          <button type="button" onClick={() => compareOpen && lockManualPair()} data-tool="lock-manual"
            className="annotation-room__btn">Kunci</button>
        </>
      )}
    </div>
  ) : null;

  const banners = (
    <>
      {!readOnly && canReply && allResponded && (
        <div className="annotation-banner annotation-banner--success">
          <p className="text-sm">
            <span className="font-semibold">Semua komentar dosen telah Anda tanggapi. </span>
            <span className="text-text-secondary">{unrespondedDosen.length === 0 ? 'Tidak ada lagi yang menunggu tanggapan.' : 'Anda dapat menanggapi sisa komentar.'}</span>
          </p>
          <button onClick={goBackToRevision} className="annotation-room__btn annotation-room__btn--primary">
            Kembali ke Revisi
          </button>
        </div>
      )}
      {pullMessage && (
        <div className="annotation-banner annotation-banner--info" role="status">
          <span>{pullMessage}</span>
          {pullCount > 0 && (returnUrl || fromCreateRevisi) && (
            <button onClick={fromCreateRevisi ? goBackFromWizard : () => { window.location.href = returnUrl; }} className="annotation-room__btn annotation-room__btn--outline">
              {returnLabel || 'Kembali & lengkapi'} →
            </button>
          )}
        </div>
      )}
      {!readOnly && hasSelectableText === false && !error && (
        <div className="annotation-banner annotation-banner--pending" role="status">
          <span className="font-semibold">PDF ini tampaknya hasil pindaian (gambar)</span>
          <span className="text-text-secondary"> — teks tidak dapat diblok. Mode Area sudah diaktifkan otomatis; seret kotak pada halaman untuk menandai.</span>
        </div>
      )}
      {seminar.banners}
    </>
  );

  return (
    <AnnotationRoom
      variant={role}
      title={title}
      fileName={DATA.fileName || title || 'Dokumen PDF'}
      subtitle={subtitle}
      onBack={goBack}
      backLabel={backLabel}
      primaryAction={primary}
      overlay={deletion.dialog || seminar.overlay}
      banners={banners}
      panelTitle="Catatan"
      panelCount={annotations.length}
      panelTabs={tabs}
      defaultPanelTab={defaultPanelTab}
      panelFlush
      panelOpen={sidebarOpen}
      onPanelOpenChange={setSidebarOpen}
      compare={canCompare && !isMobile ? {
        available: true,
        active: compareOpen,
        label: 'Bandingkan dengan versi lama',
        onToggle: () => setCompareOpen((v) => !v),
      } : null}
      download={burnUrl && (!seminarConfig || annotations.length > 0) ? { href: burnUrl.replace('__TYPE__', activeType), label: 'Unduh PDF bertanda' } : null}
      menuItems={menuItems}
      shortcuts={shortcutsFor('viewer', { readOnly })}
      toolbar={(
        <PdfTools
          getUtils={() => utilsRef.current}
          utilsReady={mainViewerReady && searchReady}
          activeKey={activeType}
          page={pageA}
          onPageChange={(p) => setPageA(p)}
          numPages={numPages}
          scale={scale}
          onScaleChange={(value) => setScale(value)}
          areaMode={readOnly ? false : areaMode}
          onAreaModeChange={readOnly ? undefined : setAreaMode}
          canEdit={!readOnly}
          showMarkingTools={!readOnly}
          hasSelectableText={hasSelectableText !== false}
          searchDisabled={!!error}
          compact
          compareMode={showCompare}
        />
      )}
      capsuleExtra={capsuleExtra}
    >
      {showCompare ? (
        <div className="viewer-compare-grid">
          {mainPane}
          {comparePane}
        </div>
      ) : (
        mainPane
      )}
    </AnnotationRoom>
  );
}

const rootEl = document.getElementById('pdf-viewer-root');
if (rootEl) createRoot(rootEl).render(<PdfViewerApp />);
