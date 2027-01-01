import 'pdfjs-dist/web/pdf_viewer.css';
import 'react-pdf-highlighter-plus/style/style.css';
import './student/staleCard.css';
import '../css/student-requests.css';

import React, { useCallback, useEffect, useMemo, useReducer, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import {
  PdfHighlighter,
  PdfLoader,
  TextHighlight,
  useHighlightContainerContext,
} from 'react-pdf-highlighter-plus';
import {
  CheckCheck,
  ChevronDown,
  Copy,
  Download,
  FileText,
  ListTree,
  MapPin,
  MessageSquare,
  RefreshCw,
  RotateCcw,
  Save,
  Trash2,
  X,
} from 'lucide-react';

import SelectionTip from './components/pdf/SelectionTip.jsx';
import LockedAreaHighlight from './components/pdf/LockedAreaHighlight.jsx';
import AnnotationRoom from './components/pdf/AnnotationRoom.jsx';
import { scrollHighlightToCenter } from './components/pdf/scrollHighlightCenter.js';
import AnnotationSidebar from './components/pdf/AnnotationSidebar.jsx';
import OutlinePane from './components/pdf/OutlinePane.jsx';
import PdfTools from './components/pdf/PdfTools.jsx';
import useNoteDrafts from './components/pdf/useNoteDrafts.js';
import useSpreadMode from './components/pdf/useSpreadMode.js';
import { viewMenuItems } from './components/pdf/viewMenu.jsx';
import { markerNumbers, primaryAction as resolvePrimaryAction, shellTabs, shortcutsFor } from './components/pdf/shellModel.js';
import { useMarkerPins } from './components/pdf/useMarkerPins.js';
import {
  buildSidebarAnnotations,
  deleteCardConfirmation,
  partitionCards,
  studentNotePermissions,
} from './student/notesPanel.js';
import {
  resolveRetryEditText,
  retryDraftCleanup,
  retryEditDecision,
} from './student/draftRetry.js';
import {
  createAnnotationAttempt,
  resolveAnnotationAttempt,
} from './student/annotationRetry.js';
import {
  annotationGoneAfterReload,
  applySavedCommentLocally,
  deleteCard404Decision,
  dropAnnotationAfterGone,
  isUncertainNoteResult,
  reconcileDeleteOutcome,
  reconcileEditOutcome,
  reconcileRowSaveOutcome,
  replyPersistedAfterReload,
  replyTextSnapshot,
  requestedResolutionStatus,
  resolutionStatusOf,
  resolvePersistedAfterReload,
  saveResponse404Decision,
} from './student/noteReconcile.js';
import {
  consumedTargetPlan,
  createRowTarget,
  detachRowAnnotationLink,
  rowIdForRequestTarget,
} from './student/relinkRow.js';
import { withReturnTo } from './student/viewerReturn.js';
import {
  buildPayloadFromSelection,
  statusColor,
  toAnnotation,
} from './components/pdf/annotationAdapter.js';
import { correctAreaSelection } from './components/pdf/areaPosition.js';
import {
  createSaveState,
  saveReducer,
  createReloadState,
  reloadReducer,
  reloadSuccessPlan,
  saveLabel,
  canSubmitSave,
  makeOperationId,
  createRetrySlot,
} from './student/saveState.js';
import {
  formatSummary,
  revisionItems,
  validateResponse,
  resolveResponseDraft,
  resolveLiveResponseDraft,
  cleanupResponseDraft,
  cleanupSentResponseDraft,
  annotationContentText,
  hasUnsavedEdits,
  rowMatches,
  requestContextLabel,
  visibleInstruction,
  requiredItemsPayload,
  submitGate,
} from './student/reviewLogic.js';
import { buildResponseList } from './student/responseList.js';
import {
  isCardComplete,
  rowPayloads,
  markResolveConflict,
  replaceRequestRow,
} from './student/cardSync.js';
import {
  lastPointKey,
  loadLastPoint,
  saveLastPoint,
  resolveShortcut,
} from './student/shortcuts.js';
import { createEntryVersions } from './student/entryVersions.js';
import { sourceContext } from './student/sourceContext.js';
import { buildParentRequestBlocks } from './student/parentRequests.js';
import {
  applyPullResponse,
  canPullAnnotations,
  pullMessage,
} from './student/pullState.js';
import {
  initialPanelOpen,
  initialPanelTab,
  legacyRequestAttribution,
  requestTabCount,
} from './student/workspaceTabs.js';
import {
  nextRequestAfterSave,
  finishButtonState,
  requestCardStatus,
  requestCommentSnippet,
  requestCountLabel,
  requestProgress,
  resolveActiveRequest,
  restoredActiveRequestId,
} from './student/requestCards.js';

const CATEGORIES = ['Progres', 'Pertanyaan', 'Kendala'];

function readConfig() {
  const el = document.getElementById('student-workspace-config');
  if (!el) return null;
  try {
    return JSON.parse(el.textContent || 'null');
  } catch (e) {
    return null;
  }
}

function readWizardStep() {
  const root = document.getElementById('student-workspace-root');
  const raw = root?.getAttribute('data-wizard-step');
  if (raw === null || raw === undefined || raw === '') return null;
  const step = Number(raw);
  return Number.isFinite(step) && step >= 1 && step <= 4 ? step : null;
}

function readWideRoom() {
  try { return !window.matchMedia('(max-width: 960px)').matches; } catch (e) { return true; }
}

function csrfFrom(config) {
  return config?.viewer?.csrf
    || document.querySelector('input[name="_token"]')?.value
    || '';
}

function formField(id, fallback) {
  const el = document.getElementById(id);
  if (el && el.value !== undefined && String(el.value).trim() !== '') return el.value;
  return fallback ?? '';
}

function HighlightBody({ annotationsById, onOpen }) {
  const { highlight, isScrolledTo } = useHighlightContainerContext();
  const meta = annotationsById[String(highlight.id)];
  const color = statusColor(meta?.resolutionStatus);
  const open = () => {
    try {
      if (window.getSelection && !window.getSelection().isCollapsed) return;
    } catch (e) { /* abaikan */ }
    onOpen?.(highlight.id);
  };
  if (highlight.type === 'text') {
    return (
      <div onClick={open}>
        <TextHighlight highlight={highlight} isScrolledTo={isScrolledTo} highlightColor={color} />
      </div>
    );
  }
  return (
    <div onClick={open}>
      <LockedAreaHighlight highlight={highlight} isScrolledTo={isScrolledTo} highlightColor={color} />
    </div>
  );
}

/**
 * Highlight blok komentar dosen pada berkas lama. Tooltip komentar dikelola
 * oleh pane (hover/fokus pada blok atau penanda nomor), bukan kartu daftar.
 */
function ParentRequestHighlightBody({ annotationsById }) {
  const { highlight, isScrolledTo } = useHighlightContainerContext();
  const meta = annotationsById[String(highlight.id)];
  const color = statusColor(meta?.resolutionStatus);
  const body = highlight.type === 'text'
    ? <TextHighlight highlight={highlight} isScrolledTo={isScrolledTo} highlightColor={color} />
    : <LockedAreaHighlight highlight={highlight} isScrolledTo={isScrolledTo} highlightColor={color} />;
  return (
    <div data-parent-comment-id={String(highlight.id)}>
      {body}
    </div>
  );
}

function CardExtra({
  card, annotation, busy, canEdit, canRelink, editing, onEditStart, onRelink, onResolveConflict,
}) {
  const [copied, setCopied] = useState(false);
  const row = card?.row || null;
  const copyValue = () => {
    const value = card?.text || annotation?.quote || '';
    const fallback = () => {
      try { setCopied(false); } catch (e) { /* abaikan */ }
    };
    try {
      if (navigator.clipboard?.writeText) {
        navigator.clipboard.writeText(value).then(() => setCopied(true)).catch(fallback);
      } else {
        fallback();
      }
    } catch (e) { fallback(); }
    window.setTimeout(() => setCopied(false), 2200);
  };
  return (
    <div className="space-y-2">
      <div className="flex flex-wrap items-center gap-1.5">
        {card?.category && <span className="badge badge-neutral">{card.category}</span>}
        {annotation?.isDosen && <span className="badge badge-info">Dosen</span>}
        {card?.needsAnnotation && <span className="badge badge-pending">Perlu anotasi</span>}
        {!card?.needsAnnotation && row && !isCardComplete(row) && (
          <span className="badge badge-pending">Belum lengkap</span>
        )}
      </div>
      {row?.konflik_teks && (
        <div className="rounded-md border border-status-pending/40 bg-status-pending/10 p-2 text-xs" role="alert">
          <p className="font-semibold">Teks kartu dan teks anotasi berbeda</p>
          <p className="mt-1">Teks kartu: {row.perbaikan}</p>
          <p>Teks anotasi: {row.anotasi_text}</p>
          <div className="mt-1.5 flex flex-wrap gap-1.5">
            <button type="button" disabled={busy} onClick={() => onResolveConflict?.(card, 'card')}
              className="min-h-11 rounded-md bg-brand px-2 py-1 text-xs font-semibold text-on-accent disabled:opacity-50">Pakai teks kartu</button>
            <button type="button" disabled={busy} onClick={() => onResolveConflict?.(card, 'annotation')}
              className="min-h-11 rounded-md bg-bg-surface px-2 py-1 text-xs font-semibold disabled:opacity-50">Pakai teks anotasi</button>
          </div>
        </div>
      )}
      <div className="flex flex-wrap items-center gap-1.5">
        {card?.id && (
          <button type="button" onClick={copyValue} title="Salin komentar" className="annotation-text-btn min-h-11">
            <Copy className="h-4 w-4" aria-hidden="true" /> {copied ? 'Tersalin' : 'Salin'}
          </button>
        )}
        {canRelink && card?.row?.row_id && (
          <button type="button" onClick={onRelink} disabled={busy} data-card-relink
            className="annotation-text-btn min-h-11 disabled:opacity-50">Tandai untuk baris ini</button>
        )}
        {canEdit && (
          <button type="button" onClick={onEditStart} disabled={busy || editing} data-card-edit
            className="annotation-text-btn min-h-11 disabled:opacity-50">Ubah teks</button>
        )}
      </div>
      <details className="annotation-card__more" hidden style={{ display: 'none' }}>
        <summary aria-hidden="true" />
      </details>
    </div>
  );
}

function rowFocusTarget(card) {
  if (!card) return null;
  return card.querySelector('textarea')
    || card.querySelector('input:not([type="hidden"])')
    || card.querySelector('[data-card-edit]')
    || card.querySelector('[data-card-relink]')
    || firstUsableControl(card);
}

function flashFocusCard(card) {
  if (!card) return;
  try {
    if (typeof card.animate === 'function') {
      const anim = card.animate([
        { boxShadow: '0 0 0 5px rgb(var(--brand) / .45)', borderColor: 'rgb(var(--brand))' },
        { boxShadow: '0 0 0 0 rgb(var(--brand) / 0)', borderColor: 'rgb(var(--brand))' },
      ], { duration: 1400, easing: 'ease-out' });
      if (anim && anim.finished && anim.finished.catch) anim.finished.catch(() => {});
      return;
    }
  } catch (e) { /* abaikan */ }
  try {
    const previous = card.style.boxShadow;
    card.style.boxShadow = '0 0 0 5px rgb(var(--brand) / .45)';
    window.setTimeout(() => {
      if (card.isConnected) card.style.boxShadow = previous;
    }, 1400);
  } catch (e) { /* abaikan */ }
}

function firstUsableControl(container) {
  if (!container) return null;
  const candidates = container.querySelectorAll(
    'button, a[href], input, select, textarea, [tabindex]:not([tabindex="-1"])',
  );
  for (const el of Array.from(candidates)) {
    if (el.disabled || el.hidden || el.closest('[hidden]')) continue;
    if (el.getAttribute('aria-hidden') === 'true' || el.tabIndex < 0) continue;
    const style = typeof window !== 'undefined' && window.getComputedStyle
      ? window.getComputedStyle(el) : null;
    if (style && (style.display === 'none' || style.visibility === 'hidden')) continue;
    return el;
  }
  return null;
}

function PdfReadyProbe({ pdfDocument, onPages, onTextDetect }) {
  useEffect(() => {
    if (!pdfDocument) return undefined;
    onPages?.(pdfDocument.numPages || 0);
    let cancelled = false;
    (async () => {
      try {
        const count = Math.min(pdfDocument.numPages || 0, 3);
        let found = 0;
        for (let p = 1; p <= count && found === 0; p++) {
          const page = await pdfDocument.getPage(p);
          if (cancelled) return;
          const tc = await page.getTextContent();
          if (cancelled) return;
          found += (tc.items || []).filter((it) => (it.str || '').trim()).length;
        }
        if (!cancelled) onTextDetect?.(found > 0);
      } catch (e) {
        if (!cancelled) onTextDetect?.(true);
      }
    })();
    return () => { cancelled = true; };
  }, [pdfDocument]);
  return null;
}

function SourceContextDialog({ config, contextItem, onClose }) {
  const context = sourceContext(config, contextItem);
  const closeRef = useRef(null);

  useEffect(() => {
    const onKey = (event) => {
      if (event.key !== 'Escape') return;
      event.preventDefault();
      event.stopPropagation();
      if (typeof event.stopImmediatePropagation === 'function') event.stopImmediatePropagation();
      onClose?.();
    };
    document.addEventListener('keydown', onKey, true);
    closeRef.current?.focus?.({ preventScroll: true });
    return () => document.removeEventListener('keydown', onKey, true);
  }, [onClose]);

  return (
    <div
      className="fixed inset-0 z-[90] flex items-center justify-center bg-black/50 p-2"
      role="dialog"
      aria-modal="true"
      aria-label="Konteks lama hanya baca"
      data-source-context
      data-room-overlay
      tabIndex={-1}
    >
      <div className="flex max-h-[92vh] w-full max-w-3xl flex-col overflow-hidden rounded-xl border border-border bg-bg-surface shadow-xl">
        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border p-3">
          <div className="min-w-0">
            <h3 className="text-sm font-semibold text-text-primary">Konteks Lama</h3>
            <p className="text-xs text-text-secondary">
              <span className="badge badge-neutral">Hanya baca</span>
              {context.doc && (
                <> · Versi berkas {context.doc.file_version ?? '—'}</>
              )}
              {context.page != null && <> · Hal. {context.page}</>}
            </p>
          </div>
          <button
            ref={closeRef}
            type="button"
            autoFocus
            onClick={onClose}
            className="rounded-md bg-bg-panel px-3 py-1 text-xs font-semibold"
          >
            Tutup
          </button>
        </div>
        <div className="min-h-0 flex-1 overflow-y-auto p-3">
          <p className="mb-2 text-sm text-text-primary">{contextItem.text}</p>
          {context.available ? (
            <iframe
              src={context.url}
              title="Dokumen sumber (hanya baca)"
              className="h-[60vh] w-full rounded-md border border-border bg-bg-panel"
            />
          ) : (
            <div className="rounded-md border border-status-pending/40 bg-status-pending/10 p-3 text-xs text-text-secondary" role="status">
              <p className="font-semibold text-text-primary">{context.reason}</p>
              <p className="mt-1 whitespace-pre-wrap">Teks tersimpan: {context.text || contextItem.text}</p>
            </div>
          )}
        </div>
      </div>
    </div>
  );
}

function StudentWorkspaceApp({ initialConfig }) {
  const [config, setConfig] = useState(initialConfig);
  const [annotations, setAnnotations] = useState(() => (initialConfig?.annotations || []).map(toAnnotation));
  const annotationsRef = useRef(annotations);
  annotationsRef.current = annotations;
  const [rows, setRows] = useState(initialConfig?.rows || []);
  const rowsRef = useRef(rows);
  rowsRef.current = rows;
  const [points, setPoints] = useState(initialConfig?.points || []);
  const [summary, setSummary] = useState(initialConfig?.summary || {});
  const [entry, setEntry] = useState(initialConfig?.entry || {});
  const [formData, setFormData] = useState(initialConfig?.form || {});
  const mode = config?.mode === 'revision' ? 'revision' : 'logbook';
  const parentPdfUrl = config?.parentPdf || null;
  const requiredItems = useMemo(() => (mode === 'revision'
    ? revisionItems({ entry, summary, points })
    : []), [mode, entry, summary, points]);
  const legacyRequest = config?.legacyRequest && typeof config.legacyRequest === 'object'
    ? config.legacyRequest
    : null;
  const requestCount = requestTabCount({ requiredItems, legacyRequest });
  const listView = useMemo(() => buildResponseList({
    mode,
    summary,
    points,
    rows,
    annotations,
    legacyRequest,
  }), [mode, summary, points, rows, annotations, legacyRequest]);
  const defaultPanelTab = initialPanelTab({ mode, requiredItems, legacyRequest });
  const [roomWide, setRoomWide] = useState(readWideRoom);
  const [compareOpen, setCompareOpen] = useState(() => !!parentPdfUrl && readWideRoom());
  const [save, dispatchRaw] = useReducer(saveReducer, undefined, createSaveState);
  const saveStateRef = useRef(save);
  const dispatch = useCallback((action) => {
    saveStateRef.current = saveReducer(saveStateRef.current, action);
    dispatchRaw(action);
  }, []);
  const [error, setError] = useState(null);
  const [panelError, setPanelError] = useState(null);
  const [conflictNote, setConflictNote] = useState(null);
  const conflictSeqRef = useRef(0);
  const [activeId, setActiveId] = useState(null);
  const [activeRequestId, setActiveRequestId] = useState(null);
  const pendingRequestRef = useRef(null);
  const pendingRequestTokenRef = useRef(0);
  const pendingRowTargetRef = useRef(null);
  const targetSeqRef = useRef(0);
  const [pendingRequest, setPendingRequestState] = useState(null);
  const setPendingRequest = useCallback((next) => {
    const value = typeof next === 'function' ? next(pendingRequestRef.current) : next;
    pendingRequestRef.current = value;
    targetSeqRef.current += 1;
    pendingRequestTokenRef.current = targetSeqRef.current;
    setPendingRequestState(value);
  }, []);
  const draftResponsesRef = useRef({});
  const [draftResponses, setDraftResponsesState] = useState({});
  const setDraftResponses = useCallback((updater) => {
    const prev = draftResponsesRef.current;
    const next = typeof updater === 'function' ? updater(prev) : updater;
    draftResponsesRef.current = next;
    setDraftResponsesState(next);
  }, []);
  const [openResponses, setOpenResponses] = useState({});
  const toggleResponseOpen = useCallback((requestId) => {
    setOpenResponses((prev) => ({ ...prev, [requestId]: !prev[requestId] }));
  }, []);
  const getSelectionInitialComment = useCallback(() => {
    const target = pendingRequestRef.current;
    if (!target) return '';
    const live = resolveLiveResponseDraft({
      targetRequest: target,
      draftResponses: draftResponsesRef.current,
    });
    return String(live.draft?.reason ?? '');
  }, []);
  const selectedRequest = useMemo(
    () => resolveActiveRequest({ items: requiredItems, chosenId: activeRequestId }),
    [requiredItems, activeRequestId],
  );
  const selectedRequestId = selectedRequest ? selectedRequest.requestId : null;
  const clearResponseDraftIfUnchanged = useCallback((requestId, sentText) => {
    setDraftResponses((prev) => cleanupResponseDraft(prev, requestId, sentText));
  }, []);
  const clearSentResponseDraft = useCallback((requestId, sentCardText) => {
    setDraftResponses((prev) => cleanupSentResponseDraft(prev, requestId, sentCardText));
  }, []);
  const [category, setCategory] = useState('');
  const [areaMode, setAreaMode] = useState(false);
  const [panelOpen, setPanelOpen] = useState(() => initialPanelOpen({
    mode,
    requiredItems,
    legacyRequest,
    wide: roomWide,
  }));
  const [panelTabRequest, setPanelTabRequest] = useState(null);
  const panelTabRequestSeqRef = useRef(0);
  const requestPanelTab = useCallback((tab) => {
    panelTabRequestSeqRef.current += 1;
    setPanelTabRequest({ tab, nonce: panelTabRequestSeqRef.current });
  }, []);
  const [roomOpen, setRoomOpen] = useState(true);
  const [wizardStep, setWizardStep] = useState(readWizardStep);
  const [focusRowRequest, setFocusRowRequest] = useState(null);
  const [scale, setScale] = useState('page-width');
  const [pdfPage, setPdfPage] = useState(1);
  const [numPages, setNumPages] = useState(0);
  const [utilsReady, setUtilsReady] = useState(false);
  const [hasSelectableText, setHasSelectableText] = useState(true);
  const [pullState, setPullState] = useState({ busy: false, message: '', count: 0 });
  const [reloadState, dispatchReload] = useReducer(reloadReducer, undefined, createReloadState);
  const reloading = reloadState.status === 'loading';
  const reloadError = reloadState.error;
  const reloadInFlightRef = useRef(null);
  const [retryReady, setRetryReady] = useState(false);
  const reopenRef = useRef(null);
  const [busy, setBusy] = useState(false);
  const [isMobile, setIsMobile] = useState(() => {
    try { return window.matchMedia('(max-width: 767px)').matches; } catch (e) { return false; }
  });
  const [leftOpen, setLeftOpen] = useState(false);
  const noteDrafts = useNoteDrafts();
  const noteDraftsRef = useRef(noteDrafts);
  noteDraftsRef.current = noteDrafts;
  const [contextItem, setContextItem] = useState(null);
  const [parentTip, setParentTip] = useState(null);
  const contextReturnRef = useRef(null);
  const openContext = useCallback((item, opener) => {
    contextReturnRef.current = opener || null;
    setContextItem(item);
  }, []);
  const closeContext = useCallback(() => {
    const target = contextReturnRef.current;
    contextReturnRef.current = null;
    setContextItem(null);
    window.requestAnimationFrame(() => {
      const fallback = document.querySelector('[data-tool="toggle-panel"]');
      const focusTarget = target && target.isConnected ? target : fallback;
      focusTarget?.focus?.({ preventScroll: true });
    });
  }, []);
  const utilsRef = useRef(null);
  const versionsRef = useRef(null);
  if (!versionsRef.current) versionsRef.current = createEntryVersions(initialConfig?.entry || {});
  const entryVersions = versionsRef.current;
  const retrySlotRef = useRef(null);
  if (!retrySlotRef.current) retrySlotRef.current = createRetrySlot();
  const syncRetryReady = useCallback(() => {
    setRetryReady(retrySlotRef.current ? retrySlotRef.current.has() : false);
  }, []);
  const storeRetry = useCallback((fn) => {
    const result = retrySlotRef.current.remember(fn);
    syncRetryReady();
    return result;
  }, [syncRetryReady]);
  const actionRefs = useRef({});
  const createAnnotationRef = useRef(null);
  const saveSelection = useCallback((selection, commentText) => {
    const handler = createAnnotationRef.current;
    if (typeof handler !== 'function') return Promise.resolve(false);
    return handler(selection, commentText);
  }, []);

  const canEdit = !!config?.canEdit;
  const urls = config?.viewer?.urls || {};
  const csrf = csrfFrom(config);
  const hasFile = !!config?.hasFile;
  const userId = config?.viewer?.userId ?? null;
  const entryId = config?.entryId ?? entry?.id ?? null;
  const stepGated = wizardStep !== null;
  const roomStepActive = !stepGated || wizardStep === 3;
  const roomVisible = roomOpen && roomStepActive;
  const prevRoomVisibleRef = useRef(roomVisible);
  if (prevRoomVisibleRef.current !== roomVisible) {
    prevRoomVisibleRef.current = roomVisible;
    setPanelTabRequest(null);
    if (roomVisible) {
      setPanelOpen(initialPanelOpen({ mode, requiredItems, legacyRequest, wide: roomWide }));
    }
  }
  const openRoom = useCallback(() => {
    setPanelTabRequest(null);
    setPanelOpen(initialPanelOpen({ mode, requiredItems, legacyRequest, wide: roomWide }));
    setRoomOpen(true);
  }, [mode, requiredItems, legacyRequest, roomWide]);
  useEffect(() => {
    const onOpenRoom = () => openRoom();
    window.addEventListener('lb-workspace-open-room', onOpenRoom);
    return () => window.removeEventListener('lb-workspace-open-room', onOpenRoom);
  }, [openRoom]);
  const versionPayload = useCallback(() => entryVersions.versions(), [entryVersions]);
  const adoptVersions = useCallback((payload) => {
    const next = entryVersions.adopt(payload);
    setEntry((prev) => ({ ...prev, ...next }));
    return next;
  }, [entryVersions]);
  // Simpan Draf di wizard menaikkan versi entri di server.
  useEffect(() => {
    const onDraftSaved = (event) => { adoptVersions(event.detail); };
    window.addEventListener('lb-draft-saved', onDraftSaved);
    return () => window.removeEventListener('lb-draft-saved', onDraftSaved);
  }, [adoptVersions]);
  const rememberRetry = useCallback((key, args, opId = null, options = null) => storeRetry(async () => {
    const fn = actionRefs.current[key];
    if (typeof fn !== 'function') return false;
    const invokeArgs = typeof options?.retryArgs === 'function' ? options.retryArgs() : args;
    const cancelReason = typeof options?.shouldCancel === 'function'
      ? options.shouldCancel(invokeArgs)
      : null;
    if (cancelReason) {
      if (typeof options?.onCancel === 'function') options.onCancel(cancelReason);
      return false;
    }
    const result = opId != null ? await fn(...invokeArgs, opId) : await fn(...invokeArgs);
    if (result && typeof options?.afterSuccess === 'function') options.afterSuccess(invokeArgs);
    return result;
  }), [storeRetry]);
  const clearRetry = useCallback(() => {
    retrySlotRef.current.clear();
    syncRetryReady();
  }, [syncRetryReady]);
  const relinkRow = useCallback((rowId) => {
    if (!rowId) return;
    const row = (rowsRef.current || []).find((r) => r && String(r.row_id ?? '') === String(rowId)) || null;
    targetSeqRef.current += 1;
    pendingRowTargetRef.current = createRowTarget(rowId, row, targetSeqRef.current);
    setPanelError(null);
    setAreaMode(true);
    if (isMobile) setPanelOpen(false);
  }, [isMobile]);
  const clearConsumedPendingTargets = useCallback((identity) => {
    const plan = consumedTargetPlan({
      identity,
      currentRowTarget: pendingRowTargetRef.current,
      currentRequestToken: pendingRequestTokenRef.current,
      currentRequest: pendingRequestRef.current,
    });
    if (plan.clearRequest) setPendingRequest(null);
    if (plan.clearRow) pendingRowTargetRef.current = null;
  }, [setPendingRequest]);

  useEffect(() => {
    let mq;
    try { mq = window.matchMedia('(max-width: 767px)'); } catch (e) { return undefined; }
    const update = () => setIsMobile(!!mq.matches);
    update();
    if (mq.addEventListener) mq.addEventListener('change', update);
    else if (mq.addListener) mq.addListener(update);
    return () => {
      if (mq.removeEventListener) mq.removeEventListener('change', update);
      else if (mq.removeListener) mq.removeListener(update);
    };
  }, []);

  useEffect(() => {
    let mq;
    try { mq = window.matchMedia('(max-width: 960px)'); } catch (e) { return undefined; }
    const update = () => setRoomWide(!mq.matches);
    update();
    if (mq.addEventListener) mq.addEventListener('change', update);
    else if (mq.addListener) mq.addListener(update);
    return () => {
      if (mq.removeEventListener) mq.removeEventListener('change', update);
      else if (mq.removeListener) mq.removeListener(update);
    };
  }, []);

  // Sintesis langkah wizard dari Blade: ruang PDF hanya hidup di langkah 3.
  useEffect(() => {
    const onStep = (event) => {
      const next = Number(event?.detail?.step);
      if (Number.isFinite(next) && next >= 1 && next <= 4) {
        setWizardStep(next);
        if (next === 3) setRoomOpen(true);
        return;
      }
      setWizardStep(readWizardStep());
    };
    const syncFromDom = () => setWizardStep(readWizardStep());
    window.addEventListener('lb-wizard-step', onStep);
    window.addEventListener('popstate', syncFromDom);
    window.addEventListener('pageshow', syncFromDom);
    return () => {
      window.removeEventListener('lb-wizard-step', onStep);
      window.removeEventListener('popstate', syncFromDom);
      window.removeEventListener('pageshow', syncFromDom);
    };
  }, []);

  const prevWizardStepRef = useRef(wizardStep);
  useEffect(() => {
    const prev = prevWizardStepRef.current;
    if (wizardStep === 3 && prev !== 3) setRoomOpen(true);
    if (wizardStep !== null && wizardStep !== 3) setContextItem(null);
    prevWizardStepRef.current = wizardStep;
  }, [wizardStep]);

  const requiredItemsRef = useRef(requiredItems);
  requiredItemsRef.current = requiredItems;

  // Klik pesan gerbang kirim membawa ke kartu pertama yang kurang di langkah 3.
  useEffect(() => {
    const onFocusRow = (event) => {
      const detail = event?.detail || {};
      const requestId = detail.review_request_id ?? detail.reviewRequestId;
      if (!detail.requestPanel && !detail.rowId && detail.annotationId == null
        && (requestId === null || requestId === undefined || requestId === '')) return;
      setFocusRowRequest({ ...detail, nonce: Date.now() });
    };
    window.addEventListener('lb-workspace-focus-row', onFocusRow);
    return () => window.removeEventListener('lb-workspace-focus-row', onFocusRow);
  }, []);

  useEffect(() => {
    if (!focusRowRequest || !roomVisible) return undefined;
    setPanelOpen(true);
    if (focusRowRequest.annotationId !== null && focusRowRequest.annotationId !== undefined
      && focusRowRequest.annotationId !== '') {
      setActiveId(Number(focusRowRequest.annotationId));
    }
    const requestId = focusRowRequest.review_request_id ?? focusRowRequest.reviewRequestId;
    const hasRequestId = requestId !== null && requestId !== undefined && String(requestId).trim() !== '';
    const wantsRequest = hasRequestId
      && requiredItemsRef.current.some((item) => String(item.requestId) === String(requestId));
    const wantsRequestPanel = focusRowRequest.requestPanel === true;
    let cancelled = false;
    let tries = 0;
    let timer = null;
    let tabClicked = false;
    const attempt = () => {
      if (cancelled) return;
      const tabSel = (wantsRequest || wantsRequestPanel) ? '[data-panel-tab="second"]' : '[data-panel-tab="catatan"]';
      const tab = document.querySelector(tabSel);
      if (tab && tab.getAttribute('aria-selected') !== 'true' && !tabClicked) {
        tabClicked = true;
        tab.click();
        timer = window.setTimeout(() => {
          tabClicked = false;
          attempt();
        }, 50);
        return;
      }
      const rowId = focusRowRequest.rowId != null ? String(focusRowRequest.rowId).replace(/"/g, '\\"') : '';
      const annId = focusRowRequest.annotationId != null ? String(focusRowRequest.annotationId) : '';
      let card = null;
      let target = null;
      if (wantsRequest) {
        const reqKey = String(requestId).replace(/"/g, '\\"');
        card = document.querySelector(`[data-workspace-request="${reqKey}"]`);
        if (card) {
          target = card.querySelector('textarea')
            || card.querySelector('input:not([type="hidden"])')
            || firstUsableControl(card);
        }
      } else if (wantsRequestPanel) {
        const requestPanelRoot = document.querySelector('[data-workspace-request-panel]');
        if (requestPanelRoot) {
          const legacyCard = requestPanelRoot.querySelector('[data-workspace-legacy-request]');
          card = legacyCard || requestPanelRoot;
          target = firstUsableControl(card)
            || firstUsableControl(requestPanelRoot)
            || tab
            || card;
        }
      } else {
        if (annId) card = document.querySelector(`[data-workspace-card="${annId}"]`);
        if (!card && rowId) {
          const rowCards = Array.from(document.querySelectorAll(`[data-row-id="${rowId}"]`));
          const workspaceCards = rowCards.filter((el) => el.hasAttribute('data-workspace-card'));
          const pool = workspaceCards.length ? workspaceCards : rowCards;
          card = pool.find((el) => rowFocusTarget(el)) || pool[0] || null;
        }
        if (card) target = rowFocusTarget(card);
      }
      if (card && !target && tries >= 10) target = card;
      if (card && target) {
        if (target === card && !card.hasAttribute('tabindex')) card.setAttribute('tabindex', '-1');
        try { card.scrollIntoView({ block: 'center', behavior: 'smooth' }); } catch (e) { /* abaikan */ }
        if (wantsRequest) setActiveRequestId(requestId);
        if (focusRowRequest.highlight) flashFocusCard(card);
        target.focus({ preventScroll: true });
        window.requestAnimationFrame(() => {
          window.requestAnimationFrame(() => {
            if (cancelled || !target.isConnected) return;
            target.focus({ preventScroll: true });
            setFocusRowRequest(null);
          });
        });
        return;
      }
      if (tries < 40) {
        tries += 1;
        timer = window.setTimeout(attempt, 50);
      }
    };
    timer = window.setTimeout(attempt, 0);
    return () => {
      cancelled = true;
      if (timer) window.clearTimeout(timer);
    };
  }, [focusRowRequest, roomVisible]);

  const annotationsById = useMemo(() => {
    const map = {};
    annotations.forEach((a) => { map[String(a.id)] = a; });
    return map;
  }, [annotations]);

  const flatCards = useMemo(() => {
    const linkedIds = new Set();
    const fromRows = rows.map((row) => {
      if (row.anotasi_comment_id) linkedIds.add(String(row.anotasi_comment_id));
      return row;
    });
    const cardFromRow = (row) => {
      const ann = row.anotasi_comment_id ? annotationsById[String(row.anotasi_comment_id)] : null;
      return {
        id: row.anotasi_comment_id ? Number(row.anotasi_comment_id) : null,
        row,
        ann,
        text: row.perbaikan || ann?.comment || row.anotasi_text || '',
        page: ann?.page || (String(row.halaman || '').match(/(\d+)/)?.[1] ?? null),
        category: row.kategori || null,
        needsAnnotation: !row.tautan_valid || !row.anotasi_comment_id || !ann,
      };
    };
    const cards = fromRows
      .filter((row) => row.anotasi_comment_id || String(row.perbaikan || '').trim() !== '' || row.row_id)
      .map(cardFromRow);
    const orphans = annotations.filter((a) => !linkedIds.has(String(a.id))).map((a) => ({
      id: Number(a.id),
      row: { anotasi_comment_id: a.id, tautan_valid: true, perbaikan: a.comment, halaman: a.page ? `Hal. ${a.page}` : null },
      ann: a,
      text: a.comment,
      page: a.page,
      category: null,
      needsAnnotation: false,
    }));
    return [...cards, ...orphans];
  }, [rows, annotations, annotationsById]);

  const { validCards, relinkCards } = useMemo(() => partitionCards(flatCards), [flatCards]);
  const contentGate = useMemo(() => submitGate({
    mode,
    projection: { entry, summary, points, rows, legacyRequest },
    cards: flatCards,
    rows,
    hasFile: true,
    saveStatus: 'saved',
  }), [mode, entry, summary, points, rows, legacyRequest, flatCards]);
  const cardsById = useMemo(() => {
    const map = {};
    flatCards.forEach((card) => {
      if (card && card.id !== null && card.id !== undefined) map[String(card.id)] = card;
    });
    return map;
  }, [flatCards]);
  const sidebarAnnotations = useMemo(
    () => buildSidebarAnnotations(annotations, validCards, { userId }),
    [annotations, validCards, userId],
  );
  const highlights = useMemo(
    () => sidebarAnnotations.filter((a) => a && a.highlight).map((a) => a.highlight),
    [sidebarAnnotations],
  );
  const parentBlocks = useMemo(() => buildParentRequestBlocks(requiredItems), [requiredItems]);
  const parentAnnotations = useMemo(
    () => parentBlocks.map((block) => block.annotation).filter(Boolean),
    [parentBlocks],
  );
  const parentHighlights = useMemo(
    () => parentAnnotations.map((annotation) => annotation.highlight),
    [parentAnnotations],
  );
  const parentById = useMemo(() => {
    const map = {};
    parentAnnotations.forEach((annotation) => {
      map[String(annotation.id)] = annotation;
    });
    return map;
  }, [parentAnnotations]);
  const parentPinItems = useMemo(() => parentAnnotations.map((annotation) => {
    const pos = annotation.highlight?.position || {};
    const rect = pos.boundingRect || pos.rects?.[0] || {};
    const norm = (value, fallback) => {
      const n = Number(value);
      return Number.isFinite(n) ? n / 100 : fallback;
    };
    return {
      id: annotation.id,
      page: annotation.page ?? rect.pageNumber ?? pos.pageNumber ?? null,
      x1: norm(rect.x1, 0),
      y1: norm(rect.y1, 0),
      x2: norm(rect.x2, 1),
      y2: norm(rect.y2, 1),
    };
  }), [parentAnnotations]);
  const parentNumbers = useMemo(() => markerNumbers(parentPinItems), [parentPinItems]);
  const parentNumberByRequest = useMemo(() => {
    const map = {};
    parentBlocks.forEach((block) => {
      if (!block || block.requestId == null) return;
      const key = String(block.annotation?.id ?? `old-request-${block.requestId}`);
      const number = parentNumbers[key];
      if (number != null) map[String(block.requestId)] = number;
    });
    return map;
  }, [parentBlocks, parentNumbers]);
  const resolveParentTipTarget = useCallback((node) => {
    if (!node || typeof node.closest !== 'function') return null;
    const pin = node.closest('.annotation-pin--dom');
    if (pin) {
      const id = pin.dataset.markerFor || '';
      if (parentById[id]) return { id, anchor: pin };
    }
    const holder = node.closest('[data-parent-comment-id]');
    if (!holder) return null;
    const id = holder.getAttribute('data-parent-comment-id') || '';
    if (!parentById[id]) return null;
    const anchor = node.closest('.AreaHighlight__part, .TextHighlight')
      || holder.querySelector('.AreaHighlight__part, .TextHighlight')
      || holder;
    return { id, anchor };
  }, [parentById]);
  const showParentTipFrom = useCallback((node) => {
    const resolved = resolveParentTipTarget(node);
    if (!resolved) {
      setParentTip(null);
      return;
    }
    const rect = resolved.anchor?.getBoundingClientRect?.();
    if (!rect || (rect.width === 0 && rect.height === 0)) return;
    const pane = node.closest?.('[data-compare-old-pane]');
    const paneRect = pane?.getBoundingClientRect?.();
    const edge = 8;
    const paneLeft = paneRect ? paneRect.left + edge : edge;
    const paneRight = paneRect ? paneRect.right - edge : window.innerWidth - edge;
    const width = Math.min(288, Math.max(180, Math.min(window.innerWidth - 16, paneRight - paneLeft)));
    let left = rect.left;
    if (left + width > paneRight) left = paneRight - width;
    if (left < paneLeft) left = paneLeft;
    const placeAbove = rect.top > window.innerHeight * 0.55;
    const next = placeAbove
      ? { id: resolved.id, left, maxWidth: width, bottom: Math.max(8, window.innerHeight - rect.top + 6) }
      : { id: resolved.id, left, maxWidth: width, top: Math.max(8, rect.bottom + 6) };
    setParentTip((prev) => (
      prev
      && prev.id === next.id
      && Math.abs(prev.left - next.left) < 1
      && prev.maxWidth === next.maxWidth
      && prev.top === next.top
      && prev.bottom === next.bottom
        ? prev
        : next
    ));
  }, [resolveParentTipTarget]);
  const hideParentTipFrom = useCallback((node, related) => {
    const from = resolveParentTipTarget(node);
    if (!from) return;
    const to = resolveParentTipTarget(related);
    if (to && to.id === from.id) return;
    setParentTip(null);
  }, [resolveParentTipTarget]);
  const openParentPin = useCallback((item) => {
    const id = String(item?.id ?? '');
    const safeId = typeof CSS !== 'undefined' && CSS.escape ? CSS.escape(id) : id;
    const holder = document.querySelector(`[data-compare-old-pane] [data-parent-comment-id="${safeId}"]`);
    holder?.scrollIntoView?.({ block: 'nearest', inline: 'nearest' });
  }, []);
  const parentPinAriaLabel = useCallback((item, number) => {
    const meta = parentById[String(item.id)];
    const text = String(meta?.comment || '').replace(/\s+/g, ' ').trim();
    return `Komentar dosen nomor ${number}${text ? `: ${text}` : ''}`;
  }, [parentById]);
  const isProgramOwner = config?.isProgramOwner ?? canEdit;
  const permissions = useMemo(
    () => studentNotePermissions({ canEdit, userId, isProgramOwner }),
    [canEdit, userId, isProgramOwner],
  );
  const unrespondedCount = useMemo(
    () => sidebarAnnotations.filter((a) => a.isDosen && a.resolutionStatus === 'open' && !a.reply && !(a.replies?.length)).length,
    [sidebarAnnotations],
  );

  const localDirty = useMemo(() => noteDrafts.hasUnsaved || hasUnsavedEdits({
    cards: [],
    items: requiredItems,
    draftResponses,
  }), [noteDrafts.hasUnsaved, requiredItems, draftResponses]);

  // Label aksesibel textarea sunting bersama dan biarkan tombol Simpan kosong
  // dapat ditekan agar validasi teks kosong terlihat pengguna.
  useEffect(() => {
    const apply = () => {
      document.querySelectorAll('#workspace-cards .annotation-card__body textarea.annotation-field').forEach((el) => {
        if (!el.getAttribute('aria-label')) el.setAttribute('aria-label', 'Ubah teks catatan');
        if (el.value.trim() !== '') return;
        const body = el.closest('.annotation-card__body');
        const saveBtn = body && Array.from(body.querySelectorAll('button'))
          .find((b) => b.textContent.trim() === 'Simpan');
        const saving = document.querySelector('[data-save-status="saving"]') !== null;
        if (saveBtn && saveBtn.disabled && !saving) saveBtn.disabled = false;
      });
    };
    apply();
    const observer = new MutationObserver(apply);
    observer.observe(document.body, {
      childList: true,
      subtree: true,
      attributes: true,
      attributeFilter: ['aria-label', 'disabled'],
    });
    return () => observer.disconnect();
  }, []);

  // R2: Enter atau Simpan pada teks catatan kosong menampilkan pesan validasi.
  // Handler simpan React (saveCardText) sudah menolak teks kosong, tetapi
  // AnnotationSidebar menahan pengiriman kosong sebelum memanggil onEdit dan
  // tombol Simpan dinonaktifkan; jalur itu butuh perubahan components/pdf/*,
  // jadi listener dipertahankan dan pesannya dibersihkan saat Batal/Escape.
  useEffect(() => {
    const emptyMessage = 'Teks catatan tidak boleh kosong.';
    const showEmptyError = () => setPanelError(emptyMessage);
    const clearEmptyError = () => setPanelError((prev) => (prev === emptyMessage ? null : prev));
    const editTextarea = (target) => {
      if (!(target instanceof HTMLTextAreaElement)) return null;
      if (!target.matches('#workspace-cards .annotation-card__body textarea.annotation-field')) return null;
      return target;
    };
    const onKeyDown = (event) => {
      if (event.key === 'Escape') { clearEmptyError(); return; }
      if (event.key !== 'Enter' || event.shiftKey || event.isComposing) return;
      const ta = editTextarea(event.target);
      if (!ta || ta.value.trim() !== '') return;
      event.preventDefault();
      event.stopPropagation();
      showEmptyError();
    };
    const onAttempt = (event) => {
      const target = event.target;
      if (!(target instanceof HTMLButtonElement)) return;
      if (target.textContent.trim() === 'Batal') { clearEmptyError(); return; }
      if (target.textContent.trim() !== 'Simpan') return;
      const body = target.closest('.annotation-card__body');
      const ta = body?.querySelector('textarea.annotation-field');
      if (!ta || ta.value.trim() !== '') return;
      event.preventDefault();
      event.stopPropagation();
      showEmptyError();
    };
    document.addEventListener('keydown', onKeyDown, true);
    document.addEventListener('pointerdown', onAttempt, true);
    document.addEventListener('click', onAttempt, true);
    return () => {
      document.removeEventListener('keydown', onKeyDown, true);
      document.removeEventListener('pointerdown', onAttempt, true);
      document.removeEventListener('click', onAttempt, true);
    };
  }, []);

  const applyConfig = useCallback((next) => {
    if (!next) return;
    entryVersions.adopt(next.entry || next);
    setConfig(next);
    setAnnotations((next.annotations || []).map(toAnnotation));
    setRows(next.rows || []);
    setPoints(next.points || []);
    setSummary(next.summary || {});
    setEntry(next.entry || {});
    setFormData(next.form || {});
  }, [entryVersions]);

  const refresh = useCallback(async () => {
    if (!urls.workspaceData) return null;
    try {
      const res = await fetch(urls.workspaceData, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
      });
      if (!res.ok) return null;
      const data = await res.json();
      applyConfig(data);
      return data;
    } catch (e) {
      return null;
    }
  }, [urls.workspaceData, applyConfig]);

  const handleConflict = useCallback(async (message, serverPayload) => {
    conflictSeqRef.current += 1;
    dispatch({ type: 'CONFLICT', server: serverPayload || { message } });
    setConflictNote(message || 'Data di server lebih baru. Muat ulang untuk melanjutkan.');
  }, [dispatch]);

  const reloadFromServer = useCallback(() => {
    if (reloadInFlightRef.current) return reloadInFlightRef.current;
    dispatchReload({ type: 'RELOAD_START' });
    const startedConflictSeq = conflictSeqRef.current;
    const task = (async () => {
      let ok = false;
      let failureMessage = '';
      try {
        const latest = await refresh();
        if (!latest) {
          failureMessage = 'Gagal memuat data terbaru. Periksa koneksi, lalu coba lagi.';
          dispatchReload({ type: 'RELOAD_FAIL', error: failureMessage });
        } else {
          ok = true;
          dispatchReload({ type: 'RELOAD_OK' });
          const plan = reloadSuccessPlan({
            saveState: saveStateRef.current,
            conflictSeq: conflictSeqRef.current,
            startedConflictSeq,
          });
          if (plan.clearConflictBanner) setConflictNote(null);
          if (plan.clearSaveConflict) dispatch({ type: 'SAVE_OK' });
        }
      } catch (e) {
        failureMessage = 'Gagal memuat data terbaru. Periksa koneksi, lalu coba lagi.';
        dispatchReload({ type: 'RELOAD_FAIL', error: failureMessage });
      } finally {
        reloadInFlightRef.current = null;
        // Satu sumber hasil untuk tombol ruang PDF maupun langkah 4.
        window.dispatchEvent(new CustomEvent('lb-workspace-reload-done', {
          detail: { ok, message: ok ? '' : failureMessage },
        }));
      }
      return ok;
    })();
    reloadInFlightRef.current = task;
    return task;
  }, [refresh, dispatch]);

  // Balasan diskusi & status selesai/buka kembali pada anotasi (endpoint lama).
  const saveReply = useCallback(async (card, text, meta = null) => {
    if (!card?.id) return false;
    const trimmed = String(text || '').trim();
    if (!trimmed) return false;
    const url = String(urls.replyComment || '').replace('{id}', card.id);
    if (!url) return false;
    const beforeAnnotation = annotationsRef.current.find((a) => String(a.id) === String(card.id)) || null;
    const viewerId = meta && Object.prototype.hasOwnProperty.call(meta, 'userId') ? meta.userId : userId;
    const baseline = meta?.baseline || replyTextSnapshot(beforeAnnotation, trimmed, viewerId);
    const persistSuccess = () => {
      clearRetry();
      setPanelError(null);
      dispatch({ type: 'SAVE_OK' });
    };
    const registerFailure = (verify) => {
      rememberRetry('saveReply', [card, trimmed, { baseline, userId: viewerId, verify }], null, {
        afterSuccess: (invokeArgs) => {
          const targetCardId = invokeArgs?.[0]?.id ?? card.id;
          const sent = invokeArgs?.[1] ?? trimmed;
          const plan = retryDraftCleanup('reply', noteDraftsRef.current.get(targetCardId), sent);
          if (plan.clearReply) noteDraftsRef.current.clearReply(targetCardId);
        },
      });
    };
    clearRetry();
    dispatch({ type: 'SAVE_START' });
    if (meta?.verify) {
      const latest = await refresh();
      if (!latest) {
        const msg = 'Gagal memeriksa balasan terbaru. Coba lagi.';
        setPanelError(msg);
        dispatch({ type: 'SAVE_FAIL', error: msg });
        registerFailure(true);
        return false;
      }
      const afterAnn = (latest.annotations || []).find((a) => String(a.id) === String(card.id)) || null;
      if (replyPersistedAfterReload(afterAnn, trimmed, baseline, viewerId)) {
        persistSuccess();
        return true;
      }
    }
    const result = await requestJson(url, { method: 'POST', body: JSON.stringify({ reply: trimmed }) });
    const { res, data } = result;
    if (res.status === 409) { await handleConflict(data?.message, data); return false; }
    if (isUncertainNoteResult(result)) {
      const latest = await refresh();
      if (latest) {
        const afterAnn = (latest.annotations || []).find((a) => String(a.id) === String(card.id)) || null;
        if (replyPersistedAfterReload(afterAnn, trimmed, baseline, viewerId)) {
          persistSuccess();
          return true;
        }
      }
      const msg = data?.message || 'Gagal mengirim balasan.';
      setPanelError(msg);
      dispatch({ type: 'SAVE_FAIL', error: msg });
      registerFailure(!latest);
      return false;
    }
    if (!res.ok) {
      const msg = data?.message || (data?.errors ? Object.values(data.errors)[0]?.[0] : null) || 'Gagal mengirim balasan.';
      setPanelError(msg);
      dispatch({ type: 'SAVE_FAIL', error: msg });
      registerFailure(false);
      return false;
    }
    setAnnotations((prev) => prev.map((a) => (String(a.id) === String(card.id) ? {
      ...a,
      reply: data?.reply ?? a.reply,
      replies: data?.replies || a.replies || [],
      resolutionStatus: data?.resolution_status || a.resolutionStatus,
      resolved: (data?.resolution_status || a.resolutionStatus) === 'resolved',
    } : a)));
    await refresh();
    persistSuccess();
    return true;
  }, [urls.replyComment, handleConflict, clearRetry, refresh, rememberRetry, userId]);

  const toggleResolveAnnotation = useCallback(async (card, desiredStatus = null, meta = null) => {
    if (!card?.id) return false;
    const url = String(urls.resolveComment || '').replace('{id}', card.id);
    if (!url) return false;
    const currentAnn = annotationsRef.current.find((a) => String(a.id) === String(card.id)) || null;
    const beforeStatus = resolutionStatusOf(currentAnn || card);
    const desired = desiredStatus || requestedResolutionStatus(beforeStatus);
    const persistSuccess = () => {
      clearRetry();
      setPanelError(null);
      dispatch({ type: 'SAVE_OK' });
    };
    const registerFailure = (verify) => {
      rememberRetry('toggleResolveAnnotation', [card, desired, { verify }]);
    };
    // Retry tidak boleh menjadi toggle buta: bila status server/state sudah
    // sesuai permintaan, anggap selesai tanpa POST kedua.
    if (desiredStatus && resolutionStatusOf(currentAnn || card) === desired) {
      persistSuccess();
      return true;
    }
    clearRetry();
    dispatch({ type: 'SAVE_START' });
    if (meta?.verify) {
      const latest = await refresh();
      if (!latest) {
        const msg = 'Gagal memeriksa status terbaru. Coba lagi.';
        setPanelError(msg);
        dispatch({ type: 'SAVE_FAIL', error: msg });
        registerFailure(true);
        return false;
      }
      const afterAnn = (latest.annotations || []).find((a) => String(a.id) === String(card.id)) || null;
      if (afterAnn && resolutionStatusOf(afterAnn) === desired) {
        persistSuccess();
        return true;
      }
    }
    const result = await requestJson(url, { method: 'POST' });
    const { res, data } = result;
    if (res.status === 409) { await handleConflict(data?.message, data); return false; }
    if (isUncertainNoteResult(result)) {
      const latest = await refresh();
      if (latest) {
        const afterAnn = (latest.annotations || []).find((a) => String(a.id) === String(card.id)) || null;
        if (resolvePersistedAfterReload(afterAnn, beforeStatus)) {
          persistSuccess();
          return true;
        }
      }
      const msg = data?.message || 'Gagal mengubah status anotasi.';
      setPanelError(msg);
      dispatch({ type: 'SAVE_FAIL', error: msg });
      registerFailure(!latest);
      return false;
    }
    if (!res.ok) {
      const msg = data?.message || 'Gagal mengubah status anotasi.';
      setPanelError(msg);
      dispatch({ type: 'SAVE_FAIL', error: msg });
      registerFailure(false);
      return false;
    }
    setAnnotations((prev) => prev.map((a) => (String(a.id) === String(card.id) ? {
      ...a,
      resolutionStatus: data?.resolution_status || a.resolutionStatus,
      resolved: data?.resolution_status === 'resolved' || !!data?.is_resolved,
    } : a)));
    await refresh();
    persistSuccess();
    return true;
  }, [urls.resolveComment, handleConflict, clearRetry, refresh, rememberRetry]);

  const pullAnnotations = useCallback(async () => {
    if (!canPullAnnotations({ url: urls.pull, canEdit, busy: pullState.busy })) return;
    setPullState((prev) => ({ busy: true, message: '', count: prev.count }));
    try {
      const res = await fetch(urls.pull, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrf,
        },
        body: JSON.stringify(versionPayload()),
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok) throw new Error(data?.message || `HTTP ${res.status}`);
      const applied = applyPullResponse({ rows, entry }, data);
      if (Array.isArray(data?.rows)) setRows(applied.rows);
      if (Object.keys(applied.versions).length) adoptVersions(data);
      setPullState({
        busy: false,
        count: applied.pulled,
        message: pullMessage({ mode, pulled: applied.pulled, skippedEmpty: applied.skippedEmpty }),
      });
    } catch (e) {
      setPullState((prev) => ({ busy: false, count: prev.count, message: 'Gagal. Coba lagi.' }));
    }
  }, [urls.pull, canEdit, pullState.busy, csrf, mode, versionPayload, rows, entry, adoptVersions]);

  // Sinkronkan data daftar & gerbang ke Blade (langkah 4 + ringkasan).
  useEffect(() => {
    window.dispatchEvent(new CustomEvent('lb-workspace-state', {
      detail: {
        rows,
        summary,
        entry,
        saveStatus: save.status,
        localDirty,
        legacyRequest,
        requiredItems: requiredItemsPayload(requiredItems),
        list: listView,
        summaryText: formatSummary(summary),
        contentGate,
      },
    }));
  }, [rows, summary, entry, save.status, localDirty, legacyRequest, requiredItems, listView, contentGate]);

  // Reload dipicu dari luar (mis. 409 pada submit Blade).
  useEffect(() => {
    const onReload = () => { handleConflict('Data di server lebih baru. Muat ulang halaman bila perlu.'); };
    window.addEventListener('lb-workspace-reload', onReload);
    return () => window.removeEventListener('lb-workspace-reload', onReload);
  }, [handleConflict]);

  // Tombol "Muat ulang dari server" langkah 4 meminta React memuat data segar.
  // Hasil (berhasil/gagal) diumumkan sekali oleh reloadFromServer.
  useEffect(() => {
    const onReloadRequest = () => { reloadFromServer(); };
    window.addEventListener('lb-workspace-reload-request', onReloadRequest);
    return () => window.removeEventListener('lb-workspace-reload-request', onReloadRequest);
  }, [reloadFromServer]);

  // Ingat poin terakhir per akun+entri+versi.
  const version = entry?.file_version ?? 1;
  const { spreadOn, setSpreadOn } = useSpreadMode({
    getUtils: () => utilsRef.current,
    ready: utilsReady && hasFile && !!urls.pdf,
    docKey: `${entryId ?? 'entry'}-${version}-${mode}`,
    enabled: !isMobile,
  });
  const rememberKey = entryId ? lastPointKey({ userId, entryId, version }) : null;
  useEffect(() => {
    if (!rememberKey) return;
    const stored = loadLastPoint(window.localStorage, rememberKey);
    if (mode === 'revision') {
      const restored = restoredActiveRequestId({
        items: requiredItemsRef.current,
        storedId: stored,
      });
      setActiveRequestId(restored);
    } else if (stored) {
      setActiveId(stored);
    }
  }, [rememberKey, mode]);
  const rememberPoint = useCallback((id) => {
    if (rememberKey) saveLastPoint(window.localStorage, rememberKey, id);
  }, [rememberKey]);

  const selectActiveRequest = useCallback((requestId) => {
    setActiveRequestId(requestId);
    rememberPoint(requestId);
  }, [rememberPoint]);

  const scrollToAnnotation = useCallback((id) => {
    const ann = annotationsById[String(id)];
    setActiveId(Number(id));
    rememberPoint(Number(id));
    try {
      if (utilsRef.current && ann?.highlight) scrollHighlightToCenter(utilsRef.current, ann.highlight);
    } catch (e) { /* abaikan */ }
  }, [annotationsById, rememberPoint]);

  const goToAnnotation = useCallback((id) => {
    if (id === null || id === undefined || id === '') return;
    scrollToAnnotation(id);
    if (isMobile) setPanelOpen(false);
  }, [scrollToAnnotation, isMobile]);

  const fetchJson = useCallback(async (url, options) => {
    const res = await fetch(url, {
      credentials: 'same-origin',
      ...options,
      headers: {
        Accept: 'application/json',
        ...(options?.body && !(options.body instanceof FormData) ? { 'Content-Type': 'application/json' } : {}),
        'X-CSRF-TOKEN': csrf,
        ...(options?.headers || {}),
      },
    });
    let data = null;
    try { data = await res.json(); } catch (e) { data = null; }
    return { res, data };
  }, [csrf]);

  const requestJson = useCallback(async (url, options) => {
    try {
      return await fetchJson(url, options);
    } catch (e) {
      return {
        res: { ok: false, status: 0 },
        data: { message: e?.message || 'Jaringan gagal — periksa koneksi lalu coba lagi.' },
        networkError: true,
      };
    }
  }, [fetchJson]);

  const putRowsSafeResult = useCallback(async (nextRows) => {
    const url = urls.update || `/logbook/${entryId}`;
    const payload = {
      ...versionPayload(),
      riwayat_perbaikan: rowPayloads(nextRows),
      progres_kendala: formField('progres_kendala', formData.progres_kendala),
    };
    if (mode === 'revision') {
      payload.tanggal_pengiriman = formField('tanggal_pengiriman', formData.tanggal_pengiriman);
    } else {
      payload.tanggal_bimbingan = formField('tanggal_bimbingan', formData.tanggal_bimbingan);
      payload.topik = formField('topik', formData.topik);
    }
    const result = await requestJson(url, { method: 'PUT', body: JSON.stringify(payload) });
    const { res, data } = result;
    if (res.status === 409) {
      await handleConflict(data?.message, data);
      return { ok: false, conflict: true, uncertain: false, res, data };
    }
    if (!res.ok) {
      const msg = data?.message || (data?.errors ? Object.values(data.errors)[0]?.[0] : null) || 'Gagal menyimpan tanggapan.';
      setPanelError(msg);
      dispatch({ type: 'SAVE_FAIL', error: msg });
      return { ok: false, conflict: false, uncertain: isUncertainNoteResult(result), res, data };
    }
    adoptVersions(data);
    clearRetry();
    const latest = await refresh();
    return { ok: true, conflict: false, uncertain: false, res, data, latest };
  }, [urls.update, entryId, versionPayload, formData, mode, requestJson, handleConflict, adoptVersions, clearRetry, refresh]);

  const putRowsSafe = useCallback(async (nextRows) => {
    const outcome = await putRowsSafeResult(nextRows);
    return outcome.ok;
  }, [putRowsSafeResult]);

  // Buat anotasi baru (kartu otomatis dari server).
  const createAnnotation = useCallback(async (selection, commentText, presetOpId = null) => {
    if (!canEdit) {
      setPanelError('Entri sudah terkirim — anotasi tidak dapat ditambah.');
      return false;
    }
    const retry = resolveAnnotationAttempt(selection);
    const retryIdentity = retry && selection && typeof selection === 'object'
      ? selection.__targetIdentity || null
      : null;
    let text;
    let targetRequest;
    let reason;
    let categoryValue;
    let rowId;
    let corrected;
    let payload;
    let opId;
    let versions;
    let sentDraftText = null;
    let targetIdentity = null;
    if (retry) {
      text = retry.commentText;
      targetRequest = retry.targetRequest;
      reason = retry.reason;
      categoryValue = retry.category;
      rowId = retry.rowId;
      corrected = retry.selection;
      payload = retry.payload;
      opId = retry.opId;
      versions = retry.versions || versionPayload();
      sentDraftText = retry.sentDraftText ?? null;
      targetIdentity = retryIdentity || {
        rowToken: null,
        rowId: rowId ?? null,
        requestToken: null,
        requestId: targetRequest?.requestId ?? null,
        presetOpId: presetOpId ?? null,
      };
    } else {
      text = String(commentText || '');
      // Tip/seleksi bisa berasal dari closure lama elemen yang disimpan pustaka:
      // baca target dan draf kartu terkini lewat ref saat simpan.
      targetRequest = pendingRequestRef.current;
      const liveDraft = resolveLiveResponseDraft({
        targetRequest,
        draftResponses: draftResponsesRef.current,
      });
      const draftResp = liveDraft.draft;
      sentDraftText = liveDraft.sentDraftText;
      const resolved = annotationContentText({
        targetRequest,
        draft: draftResp,
        commentText: text,
      });
      if (targetRequest && !resolved.ok) {
        setPanelError(resolved.message);
        return false;
      }
      reason = resolved.reason ?? resolved.text;
      categoryValue = category || null;
      rowId = rowIdForRequestTarget(pendingRowTargetRef.current, targetRequest);
      corrected = correctAreaSelection(selection, utilsRef.current?.getViewer());
      targetIdentity = {
        rowToken: pendingRowTargetRef.current ? pendingRowTargetRef.current.token : null,
        rowId: rowId ?? null,
        requestToken: targetRequest ? pendingRequestTokenRef.current : null,
        requestId: targetRequest ? targetRequest.requestId : null,
        presetOpId: presetOpId ?? null,
      };
    }
    let attempt = retry ? selection : null;
    const advanceAfterSave = (latest) => {
      const items = latest && Array.isArray(latest.points)
        ? revisionItems({
          entry: latest.entry || {},
          summary: latest.summary || {},
          points: latest.points || [],
        })
        : requiredItemsRef.current;
      const nextId = nextRequestAfterSave({ items, savedId: targetRequest.requestId });
      setActiveRequestId(nextId);
      rememberPoint(nextId);
    };
    clearRetry();
    dispatch({ type: 'EDIT' });
    dispatch({ type: 'SAVE_START' });
    let workingRows = rowsRef.current;
    const needsDetach = !!rowId && (!retry || payload === null);
    if (needsDetach) {
      const detach = detachRowAnnotationLink(workingRows, rowId);
      if (detach.changed) {
        const detachOutcome = await putRowsSafeResult(detach.rows);
        let detached = detachOutcome.ok;
        if (!detached && detachOutcome.uncertain) {
          const latest = await refresh();
          const expected = detach.rows.find((r) => String(r.row_id || '') === String(rowId));
          if (latest && expected && reconcileRowSaveOutcome(latest.rows, expected) === 'saved') {
            detached = true;
            setPanelError(null);
            dispatch({ type: 'SAVE_START' });
          }
        }
        if (!detached) {
          if (!attempt) {
            attempt = createAnnotationAttempt({
              selection: corrected,
              commentText: text,
              reason,
              targetRequest,
              category: categoryValue,
              rowId,
              opId: null,
              payload: null,
              versions: null,
              sentDraftText,
            });
            attempt.__targetIdentity = targetIdentity;
          }
          rememberRetry('createAnnotation', [attempt]);
          return false;
        }
        workingRows = detach.rows;
        rowsRef.current = workingRows;
        setRows(workingRows);
      }
    }
    if (!retry || payload === null) {
      payload = buildPayloadFromSelection(entryId, 'draft', corrected, reason);
      const page = corrected?.position?.boundingRect?.pageNumber ?? 1;
      opId = targetIdentity?.presetOpId || presetOpId || makeOperationId('annotation-create', {
        entryId,
        page,
        text: reason,
        kategori: categoryValue,
        requestId: targetRequest?.requestId ?? null,
        contentVersion: versionPayload().content_version,
      });
      versions = versionPayload();
      const nextAttempt = createAnnotationAttempt({
        selection: corrected,
        commentText: text,
        reason,
        targetRequest,
        category: categoryValue,
        rowId,
        opId,
        payload,
        versions,
        sentDraftText,
      });
      nextAttempt.__targetIdentity = targetIdentity;
      attempt = nextAttempt;
    }
    const { res, data } = await requestJson(urls.storeComment, {
      method: 'POST',
      body: JSON.stringify({
        file_type: 'draft',
        payload,
        comment: reason,
        kategori: categoryValue || undefined,
        ...(rowId ? { row_id: rowId } : {}),
        operation_id: opId,
        ...versions,
      }),
    });
    if (res.status === 409) {
      await handleConflict(data?.message, data);
      return false;
    }
    if (!res.ok) {
      const msg = data?.message || (data?.errors ? Object.values(data.errors)[0]?.[0] : null) || 'Gagal menyimpan anotasi.';
      setPanelError(msg);
      dispatch({ type: 'SAVE_FAIL', error: msg });
      rememberRetry('createAnnotation', [attempt]);
      return false;
    }
    // Wajib sinkron sebelum request berantai (PUT) agar tidak memakai versi basi.
    adoptVersions(data);
    if (targetRequest) {
      // Ikat baris otomatis ke point/request dan simpan tanggapan.
      const savedRow = data.row || (data.id ? { anotasi_comment_id: data.id, perbaikan: reason } : null);
      if (savedRow) {
        const linked = {
          ...savedRow,
          perbaikan: reason,
          point_id: targetRequest.pointId,
          review_request_id: targetRequest.requestId,
        };
        const nextRows = replaceRequestRow(workingRows, linked, {
          requestId: targetRequest.requestId,
          pointId: targetRequest.pointId,
        });
        const finishRequestSave = (latest) => {
          clearRetry();
          setPanelError(null);
          clearConsumedPendingTargets(targetIdentity);
          clearSentResponseDraft(targetRequest.requestId, sentDraftText);
          setDraftResponses((prev) => ({
            ...prev,
            [targetRequest.requestId]: { reason: String(reason ?? '') },
          }));
          setOpenResponses((prev) => ({ ...prev, [targetRequest.requestId]: true }));
          advanceAfterSave(latest);
          requestPanelTab('second');
          dispatch({ type: 'SAVE_OK' });
          return true;
        };
        const putOutcome = await putRowsSafeResult(nextRows);
        if (putOutcome.ok) return finishRequestSave(putOutcome.latest);
        const retryPut = async () => {
          const retried = await actionRefs.current.putRowsSafeResult(nextRows);
          if (retried && retried.ok) return finishRequestSave(retried.latest);
          storeRetry(retryPut);
          return false;
        };
        storeRetry(retryPut);
        return false;
      }
    }
    await refresh();
    clearRetry();
    setPanelError(null);
    clearConsumedPendingTargets(targetIdentity);
    requestPanelTab('catatan');
    dispatch({ type: 'SAVE_OK' });
    return true;
  }, [canEdit, category, entryId, versionPayload, requestJson, urls.storeComment, handleConflict, adoptVersions, putRowsSafeResult, rememberPoint, refresh, clearRetry, rememberRetry, storeRetry, requestPanelTab, clearSentResponseDraft, clearConsumedPendingTargets]);

  const saveCardText = useCallback(async (card, text) => {
    if (!card.id || !canEdit) return false;
    const trimmed = String(text || '').trim();
    if (!trimmed) { setPanelError('Teks catatan tidak boleh kosong.'); return false; }
    setPanelError(null);
    clearRetry();
    dispatch({ type: 'SAVE_START' });
    const closeMissing = () => {
      clearRetry();
      noteDraftsRef.current.cancelEdit(card.id);
      setPanelError('Anotasi ini sudah tidak ada.');
      dispatch({ type: 'RESET' });
      return false;
    };
    const registerRetry = () => rememberRetry('saveCardText', [card, text], null, {
      retryArgs: () => [card, resolveRetryEditText(noteDraftsRef.current.get(card.id), text)],
      shouldCancel: () => {
        const decision = retryEditDecision(noteDraftsRef.current.get(card.id));
        return decision.action === 'cancel' ? decision.reason : null;
      },
      onCancel: (reason) => {
        clearRetry();
        setPanelError(reason === 'empty' ? 'Teks catatan tidak boleh kosong.' : null);
        dispatch({ type: 'RESET' });
      },
      afterSuccess: (invokeArgs) => {
        const sent = invokeArgs[1];
        const plan = retryDraftCleanup('edit', noteDraftsRef.current.get(card.id), sent);
        if (plan.clearEdit) noteDraftsRef.current.clearEdit(card.id);
      },
    });
    const result = await requestJson(urls.updateComment.replace('{id}', card.id), {
      method: 'PATCH',
      body: JSON.stringify({ comment: trimmed, ...versionPayload() }),
    });
    const { res, data } = result;
    if (res.status === 409) { await handleConflict(data?.message, data); return false; }
    if (res.status === 404) {
      await refresh();
      return closeMissing();
    }
    if (isUncertainNoteResult(result)) {
      const latest = await refresh();
      if (latest && annotationGoneAfterReload(latest.annotations, card.id)) {
        return closeMissing();
      }
      if (latest && reconcileEditOutcome(latest.annotations, card.id, trimmed) === 'saved') {
        clearRetry();
        const plan = retryDraftCleanup('edit', noteDraftsRef.current.get(card.id), trimmed);
        if (plan.clearEdit) noteDraftsRef.current.clearEdit(card.id);
        setPanelError(null);
        dispatch({ type: 'SAVE_OK' });
        return true;
      }
    }
    if (!res.ok) {
      const msg = data?.message || 'Gagal menyimpan perubahan teks.';
      setPanelError(msg);
      dispatch({ type: 'SAVE_FAIL', error: msg });
      registerRetry();
      return false;
    }
    adoptVersions(data);
    const applied = applySavedCommentLocally(annotationsRef.current, rowsRef.current, card.id, data);
    setAnnotations(applied.annotations);
    setRows(applied.rows);
    rowsRef.current = applied.rows;
    const latest = await refresh();
    if (latest && annotationGoneAfterReload(latest.annotations, card.id)) {
      return closeMissing();
    }
    clearRetry();
    dispatch({ type: 'SAVE_OK' });
    return true;
  }, [canEdit, requestJson, urls.updateComment, versionPayload, handleConflict, adoptVersions, refresh, clearRetry, rememberRetry]);

  const deleteCard = useCallback(async (card, confirmed = false) => {
    if (!card.id || !canEdit) return false;
    if (!confirmed) {
      const okConfirm = window.confirm(deleteCardConfirmation(card));
      if (!okConfirm) return false;
    }
    clearRetry();
    dispatch({ type: 'SAVE_START' });
    const finishSuccess = () => {
      noteDraftsRef.current.clear(card.id);
      if (String(activeId) === String(card.id)) setActiveId(null);
      clearRetry();
      setPanelError(null);
      dispatch({ type: 'SAVE_OK' });
    };
    const registerFailure = (data) => {
      const msg = data?.message || 'Gagal menghapus anotasi.';
      setPanelError(msg);
      dispatch({ type: 'SAVE_FAIL', error: msg });
      rememberRetry('deleteCard', [card, true], null, {
        afterSuccess: () => {
          const plan = retryDraftCleanup('delete');
          if (plan.clearAll) noteDraftsRef.current.clear(card.id);
        },
      });
      return false;
    };
    const result = await requestJson(urls.deleteComment.replace('{id}', card.id), {
      method: 'DELETE',
      body: JSON.stringify(versionPayload()),
    });
    const { res, data } = result;
    if (res.status === 409) { await handleConflict(data?.message, data); return false; }
    if (res.status === 404) {
      const latest = await refresh();
      const decision = deleteCard404Decision(latest, card.id);
      if (decision.drop) {
        const cleaned = dropAnnotationAfterGone(annotationsRef.current, rows, card.id);
        setAnnotations(cleaned.annotations);
        setRows(cleaned.rows);
        if (String(activeId) === String(card.id)) setActiveId(null);
      }
      if (decision.message) {
        clearRetry();
        setPanelError(decision.message);
        dispatch({ type: 'RESET' });
        return false;
      }
      finishSuccess();
      return true;
    }
    if (isUncertainNoteResult(result)) {
      const latest = await refresh();
      if (latest && reconcileDeleteOutcome(latest.annotations, card.id) === 'deleted') {
        finishSuccess();
        return true;
      }
    }
    if (!res.ok) return registerFailure(data);
    adoptVersions(data);
    const latest = await refresh();
    if (!latest) {
      const cleaned = dropAnnotationAfterGone(annotationsRef.current, rows, card.id);
      setAnnotations(cleaned.annotations);
      setRows(cleaned.rows);
      if (String(activeId) === String(card.id)) setActiveId(null);
    }
    finishSuccess();
    return true;
  }, [canEdit, requestJson, urls.deleteComment, versionPayload, handleConflict, adoptVersions, refresh, activeId, rows, clearRetry, rememberRetry]);

  const resolveTextConflict = useCallback(async (card, choice) => {
    if (!card.row?.row_id || !canEdit) return false;
    clearRetry();
    dispatch({ type: 'SAVE_START' });
    const nextRows = markResolveConflict(rows, card.row.row_id, choice);
    const ok = await putRowsSafe(nextRows);
    if (ok) {
      clearRetry();
      dispatch({ type: 'SAVE_OK' });
    } else {
      rememberRetry('resolveTextConflict', [card, choice]);
    }
    return ok;
  }, [rows, canEdit, putRowsSafe, clearRetry, rememberRetry]);

  const saveResponse = useCallback(async (item) => {
    const draft = resolveResponseDraft(item, draftResponses[item.requestId]);
    const check = validateResponse({ reason: draft.reason });
    if (!check.ok) { setPanelError(check.message); return false; }
    const text = String(draft.reason || '').trim();
    const matchRow = rows.find((r) => String(r.review_request_id || '') === String(item.requestId)
      || (item.annotationId && String(r.anotasi_comment_id || '') === String(item.annotationId)));
    if (!matchRow || !matchRow.anotasi_comment_id) {
      setPanelError('Tandai bagian terkait di PDF baru terlebih dahulu (satu anotasi untuk tanggapan ini).');
      return false;
    }
    const finishSaved = () => {
      clearRetry();
      setPanelError(null);
      setActiveRequestId(item.requestId);
      rememberPoint(item.requestId);
      clearResponseDraftIfUnchanged(item.requestId, text);
      dispatch({ type: 'SAVE_OK' });
      return true;
    };
    clearRetry();
    dispatch({ type: 'SAVE_START' });
    const commentId = matchRow.anotasi_comment_id;
    let baseRows = rows;
    if (text && text !== String(matchRow.perbaikan || '')) {
      const patch = await requestJson(urls.updateComment.replace('{id}', commentId), {
        method: 'PATCH',
        body: JSON.stringify({ comment: text, ...versionPayload() }),
      });
      const { res, data } = patch;
      if (res.status === 409) { await handleConflict(data?.message, data); return false; }
      if (res.status === 404) {
        const latest = await refresh();
        const decision = saveResponse404Decision(latest, commentId);
        if (decision.drop) {
          const cleaned = dropAnnotationAfterGone(annotationsRef.current, rows, commentId);
          setAnnotations(cleaned.annotations);
          setRows(cleaned.rows);
          if (String(activeId) === String(commentId)) setActiveId(null);
        }
        clearRetry();
        setPanelError(decision.message);
        dispatch({ type: 'RESET' });
        return false;
      }
      if (isUncertainNoteResult(patch)) {
        const latest = await refresh();
        if (latest && reconcileEditOutcome(latest.annotations, commentId, text) === 'saved') {
          baseRows = Array.isArray(latest.rows) ? latest.rows : baseRows;
        } else {
          setPanelError(data?.message || 'Gagal menyimpan teks tanggapan.');
          dispatch({ type: 'SAVE_FAIL', error: 'Gagal menyimpan' });
          rememberRetry('saveResponse', [item]);
          return false;
        }
      } else if (!res.ok) {
        setPanelError(data?.message || 'Gagal menyimpan teks tanggapan.');
        dispatch({ type: 'SAVE_FAIL', error: 'Gagal menyimpan' });
        rememberRetry('saveResponse', [item]);
        return false;
      } else {
        // Adopsi versi hasil PATCH sebelum PUT berantai.
        adoptVersions(data);
      }
    }
    const nextRows = baseRows.map((r) => (rowMatches(r, matchRow)
      ? { ...r, perbaikan: text, point_id: item.pointId, review_request_id: item.requestId }
      : r));
    const expectedRow = nextRows.find((r) => rowMatches(r, matchRow)) || null;
    const putOutcome = await putRowsSafeResult(nextRows);
    if (putOutcome.ok) return finishSaved();
    if (putOutcome.uncertain) {
      const latest = await refresh();
      if (latest && expectedRow && reconcileRowSaveOutcome(latest.rows, expectedRow) === 'saved') {
        return finishSaved();
      }
    }
    rememberRetry('saveResponse', [item]);
    return false;
  }, [draftResponses, rows, requestJson, urls.updateComment, versionPayload, handleConflict, adoptVersions, putRowsSafeResult, rememberPoint, clearRetry, rememberRetry, refresh, activeId, clearResponseDraftIfUnchanged]);

  createAnnotationRef.current = createAnnotation;
  actionRefs.current = {
    createAnnotation,
    saveCardText,
    deleteCard,
    resolveTextConflict,
    saveResponse,
    saveReply,
    toggleResolveAnnotation,
    putRowsSafe,
    putRowsSafeResult,
  };

  const retryLastAction = useCallback(async () => {
    if (reloadInFlightRef.current) return;
    const action = retrySlotRef.current.take();
    syncRetryReady();
    if (!action) {
      dispatch({ type: 'SAVE_FAIL', error: 'Tidak ada aksi tersimpan untuk diulang.' });
      return;
    }
    try {
      await action();
    } catch (e) {
      const msg = e?.message || 'Gagal menyimpan.';
      setPanelError(msg);
      dispatch({ type: 'SAVE_FAIL', error: msg });
    } finally {
      syncRetryReady();
    }
  }, [dispatch, syncRetryReady]);

  // Pintasan keyboard (diabaikan saat mengetik di input/textarea/contenteditable).
  useEffect(() => {
    const onKey = (event) => {
      const action = resolveShortcut(event, { hasSelectableText });
      if (!action) return;
      if (action === 'mode-text') { event.preventDefault(); setAreaMode(false); }
      if (action === 'mode-area') { event.preventDefault(); setAreaMode(true); }
      if (action === 'next-point' || action === 'prev-point') {
        const list = mode === 'revision' ? requiredItems.map((i) => i.requestId) : flatCards.map((c) => c.id).filter(Boolean);
        if (!list.length) return;
        event.preventDefault();
        const cur = mode === 'revision' ? selectedRequestId : activeId;
        const idx = list.findIndex((id) => String(id) === String(cur));
        const nextIdx = action === 'next-point'
          ? (idx < 0 ? 0 : (idx + 1) % list.length)
          : (idx <= 0 ? list.length - 1 : idx - 1);
        const nextId = list[nextIdx];
        if (mode === 'revision') selectActiveRequest(nextId);
        else scrollToAnnotation(nextId);
      }
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [mode, requiredItems, flatCards, selectedRequestId, activeId, scrollToAnnotation, selectActiveRequest, hasSelectableText]);

  const pinItems = useMemo(
    () => sidebarAnnotations
      .filter((a) => a && a.highlight)
      .map(({ id, page, x1, y1, x2, y2 }) => ({ id, page, x1, y1, x2, y2 })),
    [sidebarAnnotations],
  );
  const openPin = useCallback((item) => goToAnnotation(item.id), [goToAnnotation]);
  useMarkerPins({ scopeSelector: '[data-room-stage] [data-room-main-pane]', items: pinItems, onOpen: openPin });
  useMarkerPins({
    scopeSelector: '[data-room-stage] [data-compare-old-pane]',
    items: parentPinItems,
    onOpen: openParentPin,
    ariaLabelFor: parentPinAriaLabel,
    focusable: true,
  });

  if (!config) return null;

  const summaryText = formatSummary(summary);
  const saveText = saveLabel(save, localDirty);
  const saveTone = save.status === 'error' || save.status === 'conflict'
    ? 'text-status-danger'
    : (save.status === 'saved' && !localDirty) ? 'text-status-success' : 'text-text-secondary';
  const anyBusy = busy || save.status === 'saving';

  const renderCardExtra = (a) => {
    const card = cardsById[String(a.id)];
    if (!card) return null;
    const draft = noteDrafts.get(a.id);
    return (
      <CardExtra
        card={card}
        annotation={a}
        busy={anyBusy}
        canEdit={permissions.canEdit(a)}
        canRelink={canEdit && a.hasAnnotation === false && !!card.row?.row_id}
        editing={!!draft.editing}
        onEditStart={() => noteDrafts.startEdit(a.id, card.text || a.comment || '')}
        onRelink={() => relinkRow(card.row?.row_id)}
        onResolveConflict={resolveTextConflict}
      />
    );
  };
  const cardProps = (a) => {
    const card = cardsById[String(a.id)];
    const needs = !!(a.needsAnnotation || card?.needsAnnotation);
    return {
      'data-workspace-card': a.id,
      'data-row-id': card?.row?.row_id || '',
      'data-annotation-status': a.resolutionStatus || '',
      ...(needs ? { 'data-needs-annotation': '1' } : {}),
      ...(needs && a.hasAnnotation === false ? { 'data-annotation-missing': '1' } : {}),
    };
  };

  const listHeader = relinkCards.length > 0 ? (
    <section aria-label="Perlu ditandai ulang" className="space-y-2">
      <div className="flex items-center justify-between gap-2 px-1">
        <span className="text-xs font-semibold text-text-primary">Perlu ditandai ulang</span>
        <span className="badge badge-neutral">{relinkCards.length}</span>
      </div>
      {relinkCards.map((card, index) => {
        const ann = card.ann || null;
        const row = card.row || null;
        const key = String(card.id ?? row?.row_id ?? `relink-${index}`);
        return (
          <div key={key} className="annotation-card" data-workspace-card={card.id || ''} data-row-id={row?.row_id || ''} data-annotation-status={ann?.resolutionStatus || ''}>
            <div className="annotation-card__head">
              <span className={`annotation-avatar annotation-avatar--${ann?.isDosen ? 'd' : 'm'}`} aria-hidden="true">
                {String(ann?.user || (ann?.isDosen ? 'Dosen' : 'Catatan')).trim().slice(0, 2).toUpperCase()}
              </span>
              {ann?.user && <span className="annotation-card__author">{ann.user}</span>}
              <span className="annotation-card__meta">· {card.page ? `Hal. ${card.page}` : 'Tanpa halaman'}</span>
              {card.category && <span className="badge badge-neutral">{card.category}</span>}
              {ann?.isDosen && <span className="badge badge-info">Dosen</span>}
              <span className="badge badge-pending">Perlu anotasi</span>
              {row && !isCardComplete(row) && <span className="badge badge-pending">Belum lengkap</span>}
            </div>
            {ann?.quote ? <p className="annotation-card__quote">“{String(ann.quote).slice(0, 240)}”</p> : null}
            <p className="annotation-card__text">{card.text || 'Belum ada teks catatan'}</p>
            {row?.konflik_teks && (
              <div className="mt-2 rounded-md border border-status-pending/40 bg-status-pending/10 p-2 text-xs" role="alert">
                <p className="font-semibold">Teks kartu dan teks anotasi berbeda</p>
                <p className="mt-1">Teks kartu: {row.perbaikan}</p>
                <p>Teks anotasi: {row.anotasi_text}</p>
                <div className="mt-1.5 flex flex-wrap gap-1.5">
                  <button type="button" disabled={anyBusy} onClick={() => resolveTextConflict(card, 'card')}
                    className="min-h-11 rounded-md bg-brand px-2 py-1 text-xs font-semibold text-on-accent disabled:opacity-50">Pakai teks kartu</button>
                  <button type="button" disabled={anyBusy} onClick={() => resolveTextConflict(card, 'annotation')}
                    className="min-h-11 rounded-md bg-bg-surface px-2 py-1 text-xs font-semibold disabled:opacity-50">Pakai teks anotasi</button>
                </div>
              </div>
            )}
            <div className="annotation-card__acts">
              {!card.id && row?.row_id && canEdit && (
                <button type="button" disabled={anyBusy} data-card-relink
                  onClick={() => relinkRow(row.row_id)}
                  className="annotation-room__btn annotation-room__btn--primary min-h-11 disabled:opacity-50">
                  Tandai untuk baris ini
                </button>
              )}
              <span className="text-xs text-text-secondary">Tandai lokasi pada PDF untuk melengkapi.</span>
            </div>
          </div>
        );
      })}
    </section>
  ) : null;

  const currentHref = () => (typeof window !== 'undefined' ? window.location.href : '');
  const sourceUrlFor = (item) => {
    const doc = (config.documents || []).find((d) => Number(d.entry_id) === Number(item.source?.source_entry_id));
    return withReturnTo(doc?.viewer_url || null, currentHref());
  };

  const legacyDone = rows.some(isCardComplete);
  const requestProgressState = requestProgress({
    items: requiredItems,
    legacy: !!legacyRequest,
    legacyDone,
  });
  const requestCountText = requestCountLabel(requestProgressState);
  const showRequestFooter = mode === 'revision' && (requiredItems.length > 0 || !!legacyRequest);

  const startMarkingForRequest = (item) => {
    if (!canEdit || !item) return;
    selectActiveRequest(item.requestId);
    const pendingRow = pendingRowTargetRef.current;
    if (pendingRow && String(pendingRow.requestId ?? '') !== String(item.requestId)) {
      pendingRowTargetRef.current = null;
    }
    setPendingRequest(item);
    setPanelError(null);
    setAreaMode(true);
    if (isMobile) setPanelOpen(false);
  };

  const startMarkingLegacy = () => {
    if (!canEdit) return;
    setPendingRequest(null);
    setPanelError(null);
    setAreaMode(true);
    if (isMobile) setPanelOpen(false);
  };

  const requestPanel = (
    <div className="sr-requests" id="workspace-request-list-panel" data-workspace-request-panel>
      {mode === 'revision' ? (
        <>
          <div id="workspace-request-list" className="sr-requests__list">
            {requiredItems.length === 0 && legacyRequest && (
              <div
                data-workspace-legacy-request={String(legacyRequest.source_entry_id ?? '')}
                aria-current="true"
                className="sr-card sr-legacy"
              >
                <p className="whitespace-pre-wrap break-words text-sm font-medium text-text-primary">
                  {legacyRequest.text}
                </p>
                <p className="text-xs text-text-secondary">
                  {legacyRequestAttribution(legacyRequest)}
                </p>
                {(legacyRequest.viewer_url || canEdit) && (
                  <div className="flex flex-wrap items-center gap-1.5">
                    {legacyRequest.viewer_url && (
                      <a href={withReturnTo(legacyRequest.viewer_url, currentHref())} target="_blank" rel="noopener noreferrer"
                        className="annotation-text-btn min-h-11">
                        Buka PDF sebelumnya ↗
                      </a>
                    )}
                    {canEdit && (
                      <button
                        type="button"
                        onClick={startMarkingLegacy}
                        disabled={anyBusy}
                        className="sr-action-btn min-h-11 sr-action-btn--mark sr-legacy__mark"
                      >
                        <MapPin className="h-4 w-4" aria-hidden="true" />
                        <span>Tandai di PDF</span>
                      </button>
                    )}
                  </div>
                )}
              </div>
            )}
            {requiredItems.length === 0 && !legacyRequest && (
              <p className="rounded-lg border border-dashed border-border bg-bg-panel p-3 text-xs text-text-secondary">
                Tidak ada permintaan wajib terstruktur. Bila dosen hanya mengirim pesan revisi umum, tandai PDF baru dan tulis satu tanggapan beranotasi.
              </p>
            )}
            {requiredItems.map((item) => {
              const draft = resolveResponseDraft(item, draftResponses[item.requestId]);
              const active = String(selectedRequestId) === String(item.requestId);
              const expanded = !!openResponses[item.requestId];
              const sourceUrl = sourceUrlFor(item);
              const instruction = visibleInstruction(item);
              const status = requestCardStatus(item);
              const commentNumber = parentNumberByRequest[String(item.requestId)] ?? null;
              const answer = String(item.reason ?? '').trim();
              const answerPage = item.page !== null && item.page !== undefined && String(item.page).trim() !== ''
                ? item.page
                : null;
              const contextLabel = requestContextLabel(item);
              return (
                <div
                  key={item.requestId}
                  data-workspace-request={item.requestId}
                  data-point-id={item.pointId ?? ''}
                  aria-current={active ? 'true' : undefined}
                  onClick={() => selectActiveRequest(item.requestId)}
                  className={`sr-card${active ? ' sr-card--active annotation-card--sel' : ''}`}
                >
                  <header className="sr-head">
                    <span className="sr-avatar" aria-hidden="true">D</span>
                    <div className="sr-id">
                      <p className="sr-who">
                        <b>Dosen</b>
                        <span
                          data-permintaan-status
                          data-status={status.key}
                          className={`sr-status sr-status--${status.tone}`}
                        >
                          {status.label}
                        </span>
                        {status.showNeedsAnnotation && (
                          <span className="sr-status-note">Perlu anotasi</span>
                        )}
                      </p>
                      {contextLabel && (
                        <p className="sr-meta" title={contextLabel}>{contextLabel}</p>
                      )}
                    </div>
                    {commentNumber != null && (
                      <span className="sr-comment-num" data-comment-number={commentNumber}>
                        <span aria-hidden="true">{commentNumber}</span>
                        <span className="sr-only">Nomor komentar {commentNumber}</span>
                      </span>
                    )}
                  </header>

                  <p className="sr-text">{item.text}</p>

                  <div className="sr-thread">
                    {instruction && (
                      <div className="sr-reply">
                        <span className="sr-avatar sr-avatar--sm" aria-hidden="true">D</span>
                        <div className="sr-reply__body">
                          <p className="sr-reply__head"><b>Balasan dosen</b></p>
                          <p className="sr-text" data-workspace-instruction>{instruction}</p>
                        </div>
                      </div>
                    )}
                    {answer !== '' && !expanded && (
                      <div className="sr-reply">
                        <span className="sr-avatar sr-avatar--sm sr-avatar--student" aria-hidden="true">M</span>
                        <div className="sr-reply__body">
                          <p className="sr-reply__head">
                            <b>Anda</b>
                            {answerPage != null && (
                              <span className="sr-meta">Hal. {answerPage}</span>
                            )}
                          </p>
                          <p className="sr-text">{answer}</p>
                        </div>
                      </div>
                    )}
                    {!item.isGeneral && (
                      <div className="sr-actions">
                        <button
                          type="button"
                          onClick={(event) => {
                            selectActiveRequest(item.requestId);
                            openContext(item, event.currentTarget);
                            if (isMobile) setPanelOpen(false);
                          }}
                          className="annotation-text-btn annotation-text-btn--pos min-h-11"
                        >
                          Lihat konteks lama (hanya baca)
                        </button>
                        {item.source.source_link_valid && sourceUrl && (
                          <a
                            href={sourceUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="annotation-text-btn min-h-11"
                          >
                            Buka di tab baru ↗
                          </a>
                        )}
                      </div>
                    )}
                    <div className="sr-response">
                      <div className="sr-action-row">
                        <button
                          type="button"
                          onClick={(event) => {
                            event.stopPropagation();
                            startMarkingForRequest(item);
                          }}
                          disabled={!canEdit || anyBusy}
                          aria-pressed={pendingRequest && String(pendingRequest.requestId) === String(item.requestId) ? 'true' : undefined}
                          className={`sr-action-btn min-h-11 sr-action-btn--mark${pendingRequest && String(pendingRequest.requestId) === String(item.requestId) ? ' is-active' : ''}`}
                        >
                          <MapPin className="h-4 w-4" aria-hidden="true" />
                          <span>Tandai di PDF</span>
                        </button>
                        <button
                          type="button"
                          onClick={(event) => {
                            event.stopPropagation();
                            selectActiveRequest(item.requestId);
                            toggleResponseOpen(item.requestId);
                          }}
                          aria-expanded={expanded ? 'true' : 'false'}
                          aria-controls={`response-panel-${item.requestId}`}
                          className="sr-action-btn min-h-11 sr-action-btn--response"
                        >
                          <MessageSquare className="h-4 w-4" aria-hidden="true" />
                          <span>Tanggapan</span>
                          <ChevronDown className="sr-action-btn__chevron h-4 w-4" aria-hidden="true" />
                        </button>
                      </div>
                      {expanded && (
                        <div id={`response-panel-${item.requestId}`} className="sr-response__panel">
                          <label className="sr-only" htmlFor={`reason-${item.requestId}`}>
                            Tanggapan
                          </label>
                          <textarea
                            id={`reason-${item.requestId}`}
                            rows={2}
                            value={draft.reason}
                            maxLength={2000}
                            readOnly={!canEdit}
                            autoFocus={String(selectedRequestId) === String(item.requestId)}
                            onFocus={() => selectActiveRequest(item.requestId)}
                            onChange={(e) => setDraftResponses((prev) => ({ ...prev, [item.requestId]: { ...draft, reason: e.target.value } }))}
                            className="sr-textarea min-h-11 w-full rounded-md border border-border bg-bg-surface px-2 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand"
                            placeholder="Tulis tanggapan…"
                          />
                          {!item.annotationId && (
                            <p className="sr-response__hint">Tulis tanggapan, atau tandai lokasi di PDF.</p>
                          )}
                          {item.annotationId && (
                            <div className="sr-response__actions">
                              <button
                                type="button"
                                disabled={anyBusy}
                                onClick={() => saveResponse(item)}
                                className="annotation-text-btn min-h-11 disabled:opacity-50"
                              >
                                <Save className="h-4 w-4" /> Simpan tanggapan
                              </button>
                              <button
                                type="button"
                                onClick={() => goToAnnotation(item.annotationId)}
                                className="annotation-text-btn min-h-11"
                              >
                                Lihat di PDF
                              </button>
                            </div>
                          )}
                        </div>
                      )}
                    </div>
                  </div>
                </div>
              );
            })}
          </div>
          {showRequestFooter && (
            <div className="sr-requests__footer" data-permintaan-kaki>
              <p className={`sr-requests__count${requestProgressState.allDone ? ' sr-requests__count--done' : ''}`}>
                {requestCountText}
              </p>
            </div>
          )}
        </>
      ) : (
        <p className="rounded-lg border border-dashed border-border bg-bg-panel p-3 text-xs text-text-secondary">
          Belum ada permintaan perbaikan dari dosen untuk logbook baru. Tandai bagian PDF di tab Catatan.
        </p>
      )}
    </div>
  );

  const panel = (
    <div className="flex min-h-0 flex-1 flex-col gap-3" id="workspace-panel-aside">
      <p className="text-xs text-text-secondary">{summaryText}</p>

      {mode === 'logbook' && (
        <div>
          <label htmlFor="workspace-category" className="mb-1 block text-xs text-text-secondary">
            Kategori catatan baru (opsional)
          </label>
          <select
            id="workspace-category"
            value={category}
            onChange={(e) => setCategory(e.target.value)}
            className="w-full rounded-md border border-border bg-bg-surface px-2 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand"
          >
            <option value="">Tanpa kategori</option>
            {CATEGORIES.map((c) => <option key={c} value={c}>{c}</option>)}
          </select>
        </div>
      )}

      <div id="workspace-cards" className="min-h-0 flex-1">
        <AnnotationSidebar
          annotations={sidebarAnnotations}
          scrolledId={activeId}
          canReview={false}
          canReply={false}
          canDiscuss={false}
          currentUserId={userId}
          unrespondedCount={unrespondedCount}
          onOpen={(a) => { if (a?.id !== null && a?.id !== undefined) goToAnnotation(a.id); }}
          onReply={(id, text) => {
            const card = cardsById[String(id)];
            return card ? saveReply(card, text) : false;
          }}
          onToggleResolve={(id) => {
            const card = cardsById[String(id)];
            return card ? toggleResolveAnnotation(card) : false;
          }}
          onDelete={(id) => {
            const card = cardsById[String(id)];
            return card ? deleteCard(card) : false;
          }}
          onEdit={(id, text) => {
            const card = cardsById[String(id)];
            return card ? saveCardText(card, text) : false;
          }}
          permissions={permissions}
          renderCardExtra={renderCardExtra}
          cardProps={cardProps}
          listHeader={listHeader}
          emptyHint="Belum ada catatan — tandai bagian PDF untuk membuat kartu beranotasi."
          noteDrafts={noteDrafts}
          busy={anyBusy}
        />
      </div>
    </div>
  );
  const panelTabs = shellTabs('mahasiswa', { catatanCount: validCards.length, secondCount: requestCount }).map((tab) => ({
    ...tab,
    buttonLabel: tab.id === 'second' ? 'Permintaan' : 'Catatan',
    buttonLabelOnMobile: tab.id === 'second',
    content: tab.id === 'catatan' ? panel : requestPanel,
  }));

  const closeComparePane = useCallback(() => {
    setCompareOpen(false);
    setParentTip(null);
    window.requestAnimationFrame(() => {
      const toggle = document.querySelector('[data-tool="toggle-compare"]');
      if (toggle && typeof toggle.focus === 'function') toggle.focus({ preventScroll: true });
    });
  }, []);

  const revisionParentPane = (parentPdfUrl && compareOpen && roomWide) ? (
    <div
      className="relative hidden min-h-0 min-w-0 flex-1 flex-col overflow-hidden rounded-lg border border-border bg-bg-surface xl:flex"
      data-compare-old-pane
      onMouseOver={(event) => showParentTipFrom(event.target)}
      onMouseOut={(event) => hideParentTipFrom(event.target, event.relatedTarget)}
      onFocus={(event) => showParentTipFrom(event.target)}
      onBlur={(event) => hideParentTipFrom(event.target, event.relatedTarget)}
    >
      <div className="compare-pane-head compare-pane-head--old" data-compare-old-head>
        <span className="compare-pane-head__label">
          Berkas sebelumnya{config?.parentFileName ? ` · ${config.parentFileName}` : ''}
        </span>
        <button
          type="button"
          onClick={closeComparePane}
          data-tool="close-compare-old"
          data-compare-old-close
          aria-label="Tutup berkas sebelumnya"
          title="Tutup berkas sebelumnya"
          className="annotation-room__icon-btn annotation-room__icon-btn--ghost"
        >
          <X className="h-4 w-4" aria-hidden="true" />
        </button>
      </div>
      <div className="relative min-h-0 flex-1">
        <PdfLoader
          key={`parent-${config?.parentPdf || ''}`}
          document={parentPdfUrl}
          beforeLoad={() => (
            <div className="flex items-center justify-center p-8 text-sm text-text-secondary">Memuat berkas sebelumnya…</div>
          )}
          errorMessage={() => (
            <div className="flex items-center justify-center p-8 text-sm text-status-danger">Gagal memuat berkas sebelumnya.</div>
          )}
        >
          {(parentDoc) => (
            <PdfHighlighter
              pdfDocument={parentDoc}
              highlights={parentHighlights}
              annotationsById={parentById}
              enableAreaSelection={() => false}
              areaSelectionMode={false}
              pdfScaleValue={scale}
              utilsRef={() => {}}
              style={{ height: '100%' }}
            >
              <ParentRequestHighlightBody annotationsById={parentById} />
            </PdfHighlighter>
          )}
        </PdfLoader>
      </div>
    </div>
  ) : null;

  const parentTooltipMeta = parentTip ? parentById[parentTip.id] : null;
  const parentTooltip = parentTip && parentTooltipMeta ? (
    <div
      role="tooltip"
      data-parent-comment-tooltip
      className="parent-comment-tooltip"
      style={{ left: parentTip.left, top: parentTip.top, bottom: parentTip.bottom, maxWidth: parentTip.maxWidth }}
    >
      <div className="parent-comment-tooltip__head">
        {parentNumbers[parentTip.id] != null ? (
          <span className="parent-comment-tooltip__num" aria-hidden="true">{parentNumbers[parentTip.id]}</span>
        ) : null}
        <span className="parent-comment-tooltip__eyebrow">
          Komentar dosen{parentTooltipMeta.page ? ` · Hal. ${parentTooltipMeta.page}` : ''}
        </span>
      </div>
      <p className="parent-comment-tooltip__text">{parentTooltipMeta.comment || ''}</p>
    </div>
  ) : null;

  const pdfPane = (
    <div className="flex h-full min-h-0 min-w-0 flex-1 gap-6">
      {revisionParentPane}
      {parentTooltip}
      <div className="relative flex h-full min-h-0 min-w-0 flex-1 flex-col overflow-hidden rounded-lg border border-border bg-bg-surface" data-room-main-pane>
      {compareOpen && roomWide && parentPdfUrl ? (
        <p className="compare-pane-head compare-pane-head--new">
          <span className="compare-pane-head__label">
            Berkas revisi{config?.display?.fileName ? ` · ${config.display.fileName}` : ''}
          </span>
        </p>
      ) : null}
      {!hasFile || !urls.pdf ? (
        <div className="flex h-full items-center justify-center p-6 text-center text-sm text-text-secondary">
          PDF belum tersedia — unggah PDF di langkah 2 lalu buka ruang kerja ini.
        </div>
      ) : (
        <PdfLoader
          key={`${entryId}-${version}`}
          document={urls.pdf}
          beforeLoad={() => (
            <div className="flex items-center justify-center p-8 text-sm text-text-secondary">Memuat PDF…</div>
          )}
          errorMessage={() => (
            <div className="flex items-center justify-center p-8 text-sm text-status-danger">Gagal memuat PDF.</div>
          )}
        >
          {(pdfDocument) => (
            <>
              <PdfReadyProbe
                pdfDocument={pdfDocument}
                onPages={setNumPages}
                onTextDetect={(hasText) => {
                  setHasSelectableText(hasText);
                  if (!hasText) setAreaMode(true);
                }}
              />
              <div className="relative flex h-full w-full">
                <OutlinePane
                  pdfDocument={pdfDocument}
                  utilsRef={utilsRef}
                  open={leftOpen}
                  onOpenChange={setLeftOpen}
                  isMobile={isMobile}
                />
                <div className="relative min-w-0 flex-1">
                  <PdfHighlighter
                    pdfDocument={pdfDocument}
                    highlights={highlights}
                    enableAreaSelection={() => canEdit && areaMode}
                    areaSelectionMode={canEdit && areaMode}
                    pdfScaleValue={scale}
                    onPageChange={(p) => setPdfPage(Number(p) || 1)}
                    onZoomChange={(value) => setScale(Math.min(4, Math.max(0.1, Math.round(value * 100) / 100)))}
                    onScrollAway={() => { if (document.location.hash) document.location.hash = ''; }}
                    utilsRef={(u) => {
                      utilsRef.current = u;
                      if (u) setUtilsReady(true);
                    }}
                    selectionTip={canEdit ? (
                      <SelectionTip
                        onSave={saveSelection}
                        getInitialComment={getSelectionInitialComment}
                        initialComment={pendingRequest
                          ? resolveResponseDraft(pendingRequest, draftResponses[pendingRequest.requestId]).reason
                          : ''}
                      />
                    ) : null}
                    style={{ height: '100%' }}
                  >
                    <HighlightBody annotationsById={annotationsById} onOpen={scrollToAnnotation} />
                  </PdfHighlighter>
                </div>
              </div>
            </>
          )}
        </PdfLoader>
      )}
      </div>
    </div>
  );

  const contextDialog = contextItem ? (
    <SourceContextDialog config={config} contextItem={contextItem} onClose={closeContext} />
  ) : null;

  // Saat ruang ditutup, daftar tanggapan tetap tampil dan formulir asal utuh.
  const closedCard = (
    <div className="min-w-0 space-y-3" data-room-closed>
      {listView.isEmpty ? (
        <div className="min-w-0 rounded-xl border border-border bg-bg-surface p-4">
          <div className="flex min-w-0 flex-wrap items-center justify-between gap-2">
            <h3 className="min-w-0 break-words text-xs font-semibold uppercase tracking-widest text-text-secondary">{listView.heading}</h3>
          </div>
          <p className="mt-2 min-w-0 break-words text-sm text-text-secondary">{listView.emptyMessage}</p>
          <p className={`mt-2 text-xs ${saveTone}`} data-save-status={save.status}>{saveText}</p>
        </div>
      ) : (
        <>
          <div className="min-w-0 rounded-xl border border-border bg-bg-surface p-4" data-room-closed-list>
            <h3 className="min-w-0 break-words text-xs font-semibold uppercase tracking-widest text-text-secondary">{listView.heading}</h3>
            <div className="mt-3 min-w-0 break-words" dangerouslySetInnerHTML={{ __html: listView.bodyHtml || listView.html }} />
          </div>
        </>
      )}
    </div>
  );

  const closeRoom = () => {
    setRoomOpen(false);
    setPanelTabRequest(null);
    window.requestAnimationFrame(() => {
      const button = document.getElementById('workspace-open-room-btn');
      if (button) button.focus({ preventScroll: true });
    });
  };

  const panelTitle = mode === 'revision' ? 'Jawaban' : 'Tandaan';
  const panelCount = mode === 'revision' ? requiredItems.length : validCards.length;

  const headerActions = (
    <>
      <span role="status" aria-live="polite" className={`annotation-room__header-status px-2 text-xs ${saveTone}`} data-save-status={save.status}>
        {saveText}
      </span>
      {save.status === 'error' && retryReady && (
        <button type="button" onClick={retryLastAction} disabled={reloading}
          className="annotation-room__btn" data-tool="retry-save">
          <RefreshCw className="h-4 w-4" aria-hidden="true" /> Coba lagi
        </button>
      )}
      {mode === 'revision' && !canEdit && <span className="text-xs text-text-secondary">Sudah dikirim — hanya baca.</span>}
    </>
  );

  const banners = (
    <>
      {!hasSelectableText && hasFile && (
        <div className="rounded-lg border border-status-pending/40 bg-status-pending/10 px-3 py-2 text-xs" role="status">
          PDF pindaian terdeteksi — teks tidak bisa diblok, mode Area aktif otomatis. Seret kotak pada halaman untuk menandai.
        </div>
      )}
      {pendingRequest && (
        <div className="rounded-lg border border-brand/40 bg-brand/10 px-3 py-2 text-xs" role="status">
          Menanggapi permintaan: {requestCommentSnippet(pendingRequest.text, 60)} — tandai bagian terkait di PDF baru, lalu tulis tanggapan pada tip.
          <button type="button" onClick={() => setPendingRequest(null)} className="ml-2 font-semibold underline">Batal</button>
        </div>
      )}
      {(panelError || error) && (
        <p role="alert" className="rounded-lg border border-status-danger/40 bg-status-danger/10 px-3 py-2 text-xs text-status-danger">
          {panelError || error}
        </p>
      )}
      {reloadError && (
        <p role="alert" className="rounded-lg border border-status-danger/40 bg-status-danger/10 px-3 py-2 text-xs text-status-danger">
          {reloadError}
        </p>
      )}
      {conflictNote && (
        <div role="alert" className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-status-pending/40 bg-status-pending/10 px-3 py-2 text-xs">
          <span>{conflictNote}</span>
          <button type="button" onClick={reloadFromServer} disabled={reloading}
            aria-busy={reloading ? 'true' : undefined}
            className="rounded-md bg-brand px-2.5 py-1 font-semibold text-text-primary disabled:cursor-not-allowed disabled:opacity-50">Muat ulang dari server</button>
        </div>
      )}
      {pullState.message && (
        <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-brand/30 bg-brand/10 px-3 py-2 text-xs" role="status">
          <span>{pullState.message}</span>
          {pullState.count > 0 && (
            <button type="button" onClick={closeRoom}
              className="rounded-md bg-brand px-2.5 py-1 font-semibold text-text-primary">
              Kembali &amp; lengkapi
            </button>
          )}
        </div>
      )}
    </>
  );

  const toolbar = (
    <PdfTools
      getUtils={() => utilsRef.current}
      utilsReady={utilsReady && hasFile && !!urls.pdf}
      activeKey={`${entryId}-${version}-${mode}`}
      page={pdfPage}
      onPageChange={setPdfPage}
      numPages={numPages}
      scale={scale}
      onScaleChange={setScale}
      areaMode={areaMode}
      onAreaModeChange={setAreaMode}
      canEdit={canEdit}
      hasSelectableText={hasSelectableText}
      searchDisabled={!hasFile || !urls.pdf}
    />
  );

  const primarySpec = resolvePrimaryAction({ role: 'mahasiswa', finishLabel: 'Selesai menandai' });
  const primaryAction = primarySpec ? {
    ...primarySpec,
    state: finishButtonState(requestProgressState),
    icon: <CheckCheck className="h-4 w-4" aria-hidden="true" />,
    onClick: closeRoom,
  } : null;
  const menuItems = [
    ...viewMenuItems({
      leftOpen,
      onToggleOutline: () => setLeftOpen((v) => !v),
      spreadOn,
      onToggleSpread: () => setSpreadOn((v) => !v),
      isMobile,
      spreadDisabled: false,
    }),
  ];
  if (urls.pull && canEdit) {
    menuItems.push({
      key: 'pull',
      label: pullState.busy ? 'Menyalin…' : `Salin ke Jawaban${pullState.count > 0 ? ` (${pullState.count})` : ''}`,
      tool: 'pull-annotations',
      icon: <ListTree className="h-4 w-4" aria-hidden="true" />,
      onClick: pullAnnotations,
      disabled: pullState.busy,
    });
  }

  return (
    <>
      {roomVisible ? (
        <AnnotationRoom
          variant="mahasiswa"
          title={mode === 'revision' ? 'Revisi' : `Logbook${config?.entry?.revision_round ? ` · ${config.entry.revision_round}` : ''}`}
          subtitle={`${summaryText}${canEdit ? '' : ' · hanya baca'}`}
          version={`Versi ${config?.entry?.file_version ?? 1}${canEdit ? '' : ' · hanya baca'}`}
          fileName={config?.display?.fileName || (mode === 'revision' ? 'Revisi.pdf' : 'Logbook.pdf')}
          onBack={closeRoom}
          backLabel="Kembali ke logbook"
          primaryAction={primaryAction}
          headerActions={headerActions}
          banners={banners}
          panelTitle="Catatan"
          panelCount={validCards.length}
          panelTabs={panelTabs}
          defaultPanelTab={defaultPanelTab}
          panelTabRequest={panelTabRequest}
          panelOpen={panelOpen}
          onPanelOpenChange={setPanelOpen}
          compare={parentPdfUrl ? {
            available: true,
            active: compareOpen && roomWide,
            label: 'Bandingkan dengan versi lama',
            onToggle: () => setCompareOpen((value) => !value),
          } : null}
          download={urls.burn ? { href: String(urls.burn).replace('__TYPE__', 'draft'), label: 'Unduh PDF bertanda' } : null}
          menuItems={menuItems}
          shortcuts={shortcutsFor('mahasiswa')}
          toolbar={toolbar}
          overlay={contextDialog}
        >
          {pdfPane}
        </AnnotationRoom>
      ) : (roomStepActive ? closedCard : null)}
      {!roomVisible && roomStepActive ? contextDialog : null}
    </>
  );
}

const rootEl = document.getElementById('student-workspace-root');
if (rootEl) {
  const config = readConfig();
  if (config) {
    rootEl.querySelectorAll('[data-server-fallback]').forEach((el) => el.remove());
    const mount = document.createElement('div');
    mount.className = 'student-workspace-mount';
    rootEl.appendChild(mount);
    createRoot(mount).render(<StudentWorkspaceApp initialConfig={config} />);
  }
}
