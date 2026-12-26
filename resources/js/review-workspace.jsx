import 'pdfjs-dist/web/pdf_viewer.css';
import 'react-pdf-highlighter-plus/style/style.css';

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import {
  PdfHighlighter,
  PdfLoader,
  TextHighlight,
  useHighlightContainerContext,
} from 'react-pdf-highlighter-plus';
import {
  AlertTriangle,
  Archive,
  Check,
  Download,
  FileText,
  RefreshCw,
  Save,
  Send,
  Trash2,
} from 'lucide-react';

import SelectionTip from './components/pdf/SelectionTip.jsx';
import LockedAreaHighlight from './components/pdf/LockedAreaHighlight.jsx';
import AnnotationRoom from './components/pdf/AnnotationRoom.jsx';
import { getFocusableElements, trapTargetIndex } from './components/pdf/annotationFocus.js';
import AnnotationSidebar from './components/pdf/AnnotationSidebar.jsx';
import OutlinePane from './components/pdf/OutlinePane.jsx';
import FeedbackPicker from './components/pdf/FeedbackPicker.jsx';
import PdfTools from './components/pdf/PdfTools.jsx';
import useNoteDrafts from './components/pdf/useNoteDrafts.js';
import useSpreadMode from './components/pdf/useSpreadMode.js';
import { viewMenuItems } from './components/pdf/viewMenu.jsx';
import {
  STALE_DRAFT_MESSAGE,
  DRAFT_REQUEST_TIMEOUT_MS,
  DRAFT_TIMEOUT_MESSAGE,
  acceptMissingDraftVersion,
  appendBlockIfMissing,
  classifyAppendedResponse,
  classifySaveConflict,
  classifyTimedOutDraftRetry,
  conflictFromResponse,
  isDraftVersionConflict,
  isStaleDraftVersion,
  isStaleResponseVersion,
  latestKnownDraftVersion,
  mergeDraftVersion,
  shouldShowConflictArchive,
  useServerResult,
} from './components/pdf/draftConflict.js';
import { primaryAction as resolvePrimaryAction, markerNumbers, shellTabs, shortcutsFor } from './components/pdf/shellModel.js';
import { useMarkerPins } from './components/pdf/useMarkerPins.js';
import useCompareSync from './components/pdf/useCompareSync.js';
import {
  buildPayloadFromSelection,
  statusColor,
  toAnnotation,
} from './components/pdf/annotationAdapter.js';
import { correctAreaSelection } from './components/pdf/areaPosition.js';
import {
  formatReviewSummary,
  reviewProgressText,
  filterPoints,
  pointStatusKey,
  pointBadgeLabel,
  visibleFilters,
} from './review/summary.js';
import {
  ASSESSMENT_DECISIONS,
  noteRequired,
  validateAssessment,
  buildAssessmentPayload,
  adoptAssessmentResult,
  mergePointAssessment,
  savingLabel,
  unsavedDraftPointIds,
} from './review/assessment.js';
import {
  APPROVAL_CONFIRMATION_FALLBACK,
  approvalState,
  approveConfirmationReason,
  blockingPoints,
  pendingPoints,
  composeRevisiSummary,
  validateRevisiMessage,
  revisiPayload,
  archivePayload,
  approvePayload,
  normalizeDecisionOutcome,
} from './review/decisionBar.js';
import { compareAvailable, compareDocForSelectedPoint, compareTargets } from './review/compare.js';
import {
  NAV_SYNC_PAUSE_MAX_MS,
  NAV_SYNC_SETTLE_MS,
  NAV_SYNC_START_GRACE_MS,
  shouldPauseCompareSync,
  shouldRunNavigation,
  shouldStopCompareSyncPause,
} from './review/compareNav.js';
import {
  NOTE_ACTION_TIMEOUT_MS,
  NOTE_ACTION_TIMEOUT_MESSAGE,
  DELETE_STILL_PRESENT_MESSAGE,
  LOCKED_NOTE_MESSAGE,
  annotationGoneAfterReload,
  createCommentsSequence,
  delete404Decision,
  draftEntryForLockedNote,
  isNoteLocked,
  isUncertainNoteError,
  lockNote,
  noteFailureMessage,
  replyDraftAfterPersist,
  replyPersistedAfterReload,
  replyDraftDecisionAfterReload,
  replyTextSnapshot,
  resolutionStatusOf,
  resolvePersistedAfterReload,
} from './review/noteReconcile.js';
import { docHighlights, targetForDoc } from './review/evidenceMap.js';
import { draftMatchesSent, unsavedWorkReasons, shouldGuardNavigation } from './review/draftGuard.js';
import {
  activeAnnotationIdFor,
  annotationSelectionKey,
  decodeStoredSelection,
  encodeStoredSelection,
  mergeActiveHighlights,
  pointIsActive,
  pointLinkedAnnotationId,
  pointSelectionKey,
} from './review/notesModel.js';
import {
  PROJECTION_RELOAD_MESSAGE,
  annotationNoteState,
  approveStartPlan,
  clearSavedAnnotationNoticeAfterResolve,
  clearSavedAnnotationNoticeFor,
  markSavedAnnotationNotice,
  noteRequestsFrom,
  noteStatePayload,
  revisiDialogModel,
  savedAnnotationNoticeHeading,
  shouldClearNewPointAfterSave,
} from './review/noteRequests.js';
import { lastPointKey } from './student/shortcuts.js';

const NATIVE = 100;

function readConfig() {
  const el = document.getElementById('review-workspace-config');
  if (!el) return null;
  try {
    return JSON.parse(el.textContent || 'null');
  } catch (e) {
    return null;
  }
}

function isDecisionDialogOpen(dialog) {
  return !!(dialog && dialog.type !== 'delete-note');
}

function space(value) {
  const v = Number(value);
  if (!Number.isFinite(v)) return 0;
  return Math.min(Math.max(v, 0), 1) * NATIVE;
}

/** Highlight lib dari lokasi ternormalisasi (0-1) pada satu halaman. */
function highlightFromLocation(id, page, location, text) {
  if (page == null) return null;
  const loc = location || {};
  const rect = {
    x1: space(loc.x1 ?? 0),
    y1: space(loc.y1 ?? 0),
    x2: space(loc.x2 ?? (loc.x1 != null ? loc.x1 + 0.01 : 0.01)),
    y2: space(loc.y2 ?? (loc.y1 != null ? loc.y1 + 0.01 : 0.01)),
    width: NATIVE,
    height: NATIVE,
  };
  return {
    id: String(id),
    type: 'area',
    position: {
      boundingRect: { ...rect, pageNumber: Number(page) },
      rects: [{ ...rect, pageNumber: Number(page) }],
    },
    content: { text: text || '' },
  };
}

function HighlightBody({ metaById, onOpen }) {
  const { highlight, isScrolledTo } = useHighlightContainerContext();
  const meta = metaById[String(highlight.id)];
  const color = meta?.color || statusColor('addressed');
  const open = () => {
    try {
      if (window.getSelection && !window.getSelection().isCollapsed) return;
    } catch (e) { /* abaikan */ }
    if (meta) onOpen?.(meta);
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

function PdfPane({
  docKey, url, highlights, metaById, readOnly, areaMode, utilsRefs, paneRefs, onOpenHighlight, selectionTip,
  scale, onScaleChange, onPageChange, onUtilsReady, leftOpen, onLeftOpenChange, isNarrow, activePane,
}) {
  const readyRef = useRef(null);
  const utilsRef = useRef(null);
  return (
    <div
      ref={(el) => { if (paneRefs) paneRefs.current[docKey] = el; }}
      data-pane-doc={docKey}
      className="relative flex h-full min-h-0 min-w-0 flex-1 flex-col overflow-hidden rounded-lg border border-border bg-bg-surface"
    >
      {!url ? (
        <div className="flex h-full items-center justify-center p-6 text-center text-sm text-text-secondary">
          PDF versi ini tidak tersedia.
        </div>
      ) : (
        <PdfLoader
          key={`${docKey}-${url}`}
          document={url}
          beforeLoad={() => (
            <div className="flex items-center justify-center p-8 text-sm text-text-secondary">Memuat PDF…</div>
          )}
          errorMessage={() => (
            <div className="flex items-center justify-center p-8 text-sm text-status-danger">Gagal memuat PDF.</div>
          )}
          onError={(error) => {
            // eslint-disable-next-line no-console
            console.error('Gagal memuat PDF review:', error);
          }}
        >
          {(pdfDocument) => (
            <>
              <PdfPagesProbe pdfDocument={pdfDocument} onPages={(n) => onPageChange?.(docKey, 1, n)} />
              <div className="relative flex h-full w-full">
                <OutlinePane
                  pdfDocument={pdfDocument}
                  utilsRef={utilsRef}
                  open={!!leftOpen && !!activePane}
                  onOpenChange={onLeftOpenChange}
                  isMobile={!!isNarrow}
                />
                <div className="relative min-w-0 flex-1">
                  <PdfHighlighter
                    pdfDocument={pdfDocument}
                    highlights={highlights}
                    enableAreaSelection={() => !readOnly && !!areaMode}
                    areaSelectionMode={!readOnly && !!areaMode}
                    pdfScaleValue={scale}
                    onPageChange={(p) => onPageChange?.(docKey, Number(p) || 1, pdfDocument.numPages || 0)}
                    onZoomChange={(value) => onScaleChange?.(Math.min(4, Math.max(0.1, Math.round(value * 100) / 100)))}
                    onScrollAway={() => { if (document.location.hash) document.location.hash = ''; }}
                    utilsRef={(u) => {
                      if (utilsRefs) utilsRefs.current[docKey] = u;
                      utilsRef.current = u;
                      if (u && readyRef.current !== u) {
                        readyRef.current = u;
                        onUtilsReady?.(docKey);
                      }
                    }}
                    selectionTip={readOnly ? null : selectionTip}
                    style={{ height: '100%' }}
                  >
                    <HighlightBody metaById={metaById} onOpen={onOpenHighlight} />
                  </PdfHighlighter>
                </div>
              </div>
            </>
          )}
        </PdfLoader>
      )}
      {readOnly && (
        <span className="pointer-events-none absolute left-2 top-2 rounded-full bg-bg-panel/90 px-2 py-0.5 text-[11px] font-semibold text-text-secondary">
          Versi lama · hanya baca
        </span>
      )}
    </div>
  );
}

function PdfPagesProbe({ pdfDocument, onPages }) {
  useEffect(() => {
    if (pdfDocument) onPages?.(pdfDocument.numPages || 0);
  }, [pdfDocument]);
  return null;
}

function PointCard({
  point, active, draft, onSelect, onDraftChange, onSave, onRetry, saveState, error,
}) {
  const legacy = point.legacy === true;
  const statusKey = pointStatusKey(point);
  const own = point.own_assessment || null;
  const chosen = draft?.decision ?? null;
  const noteValue = draft?.note ?? '';
  const busy = saveState === 'saving';

  return (
    <article
      data-point-card={point.point_id ?? 'legacy'}
      data-status={statusKey}
      className={`rounded-lg border border-border bg-bg-panel p-3 ${active ? 'ring-2 ring-brand' : ''}`}
    >
      <button
        type="button"
        onClick={() => onSelect(point)}
        className="block w-full text-left focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand"
        aria-label={`Buka lokasi poin: ${point.text || 'tanpa teks'}`}
      >
        <span className="mb-1 flex flex-wrap items-center gap-1.5 text-[11px] text-text-secondary">
          {point.point_id != null && <span>Poin #{point.point_id}</span>}
          <span>{point.page_number != null ? `Hal. ${point.page_number}` : 'Tanpa halaman'}</span>
          <span className={`badge ${legacy ? 'badge-neutral' : statusKey === 'accepted' ? 'badge-success' : statusKey === 'blocked' ? 'badge-danger' : 'badge-pending'}`}>
            {pointBadgeLabel(point)}
          </span>
          {own?.decision === 'tinjau_nanti' && <span className="badge badge-neutral">Tinjau nanti</span>}
          {own?.decision === 'catatan' && <span className="badge badge-info">Catatan</span>}
        </span>
        <p className="whitespace-pre-wrap break-words text-sm text-text-primary">{point.text || 'Tanpa teks tersimpan.'}</p>
      </button>

      {point.requests && point.requests.length > 0 && (
        <ul className="mt-2 space-y-1 text-[11px] text-text-secondary">
          {point.requests.map((req) => (
            <li key={`req-${req.id}`}>
              <span className="font-semibold text-text-primary">{req.author_name || 'Dosen'}</span>
              {req.published_at ? ` · ${new Date(req.published_at).toLocaleString('id-ID')}` : ''}
              {' — '}
              {req.text}
              {req.kind === 'informatif' ? ' (informatif)' : ''}
              {req.source_link_valid === false ? ' · bukti lama tidak tersedia' : ''}
            </li>
          ))}
        </ul>
      )}

      {point.responses && point.responses.length > 0 && (
        <ul className="mt-2 space-y-1 text-[11px] text-text-secondary">
          {point.responses.map((resp, idx) => (
            <li key={`resp-${resp.entry_id ?? idx}-${idx}`}>
              <span className="font-semibold text-text-primary">Tanggapan{resp.status && resp.status !== 'Draf' ? ` · ${resp.status}` : ''}</span>
              {resp.is_current_entry ? '' : ' (versi lama)'}
              {' — '}
              {resp.reason || resp.anotasi_text || 'Tanpa teks'}
              {resp.tautan_valid === false || resp.evidence_available === false ? ' · bukti tidak tersedia' : ''}
            </li>
          ))}
        </ul>
      )}

      {legacy || point.point_id == null ? (
        <p className="mt-2 text-[11px] text-text-secondary">
          {point.origin !== 'catatan' ? 'Lokasinya di PDF tidak tersedia. ' : ''}
          Catatan ini tidak dinilai per poin. Gunakan Setujui atau Minta Revisi untuk seluruh entri.
        </p>
      ) : (
        <div className="mt-2 space-y-2">
          <div className="flex flex-wrap gap-1.5" role="group" aria-label={`Penilaian poin ${point.point_id}`}>
            {ASSESSMENT_DECISIONS.map((d) => (
              <button
                key={d.key}
                type="button"
                data-assessment={d.key}
                aria-pressed={chosen === d.key || (!chosen && own?.decision === d.key)}
                disabled={busy}
                onClick={() => onDraftChange(point, { decision: d.key, note: noteValue })}
                className={`rounded-md px-2 py-1 text-xs font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand disabled:opacity-50 ${
                  (chosen || own?.decision) === d.key ? 'bg-brand text-white' : 'bg-bg-surface hover:bg-bg-hover'
                }`}
              >
                {d.label}
              </button>
            ))}
          </div>
          {(chosen != null || own?.decision === 'perlu_perbaikan' || own?.decision === 'catatan') && (
            <div>
              <label htmlFor={`note-${point.point_id}`} className="block text-[11px] text-text-secondary">
                Catatan / instruksi {noteRequired(chosen || own?.decision) ? '(wajib)' : '(opsional)'}
              </label>
              <textarea
                id={`note-${point.point_id}`}
                rows={2}
                maxLength={2000}
                value={noteValue}
                disabled={busy}
                onChange={(e) => onDraftChange(point, { decision: chosen || own?.decision || 'terima', note: e.target.value })}
                className="mt-1 w-full rounded-md border border-border bg-bg-surface px-2 py-1.5 text-xs focus:outline-none focus:ring-2 focus:ring-brand"
                placeholder={noteRequired(chosen || own?.decision) ? 'Jelaskan apa yang harus dilakukan…' : 'Catatan tambahan (opsional)…'}
              />
            </div>
          )}
          <div className="flex flex-wrap items-center gap-2">
            <button
              type="button"
              disabled={busy || !chosen}
              onClick={() => onSave(point)}
              className="flex items-center gap-1 rounded-md bg-brand px-2.5 py-1 text-xs font-semibold text-white disabled:opacity-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand"
            >
              <Save className="h-3 w-3" /> Simpan penilaian
            </button>
            {saveState === 'error' && (
              <button
                type="button"
                onClick={() => onRetry(point)}
                className="flex items-center gap-1 rounded-md bg-bg-surface px-2.5 py-1 text-xs font-semibold"
              >
                <RefreshCw className="h-3 w-3" /> Coba lagi
              </button>
            )}
            <span role="status" aria-live="polite" data-save-state={saveState || 'idle'} className="text-[11px] text-text-secondary">
              {savingLabel(saveState)}
            </span>
          </div>
          {error && (
            <p role="alert" className="text-[11px] text-status-danger">{error}</p>
          )}
          {own && (
            <p className="text-[11px] text-text-secondary">
              Penilaian tersimpan Anda: <strong>{own.decision}</strong>{own.note ? ` — ${own.note}` : ''} (draf internal, bukan keputusan akhir)
            </p>
          )}
        </div>
      )}
    </article>
  );
}

function ReviewWorkspaceApp({ initialConfig }) {
  const config = initialConfig;
  const mode = config.mode === 'quick' ? 'quick' : 'detail';
  const urls = config.urls || {};
  const csrf = config.csrf || document.querySelector('input[name="_token"]')?.value || '';
  const entryId = Number(config.entryId);
  const quick = config.quick || null;

  const initialProj = config.projection || {};
  const [points, setPoints] = useState(initialProj.points || []);
  const [summary, setSummary] = useState(initialProj.summary || {});
  const [review, setReview] = useState(initialProj.review || null);
  const [entry, setEntry] = useState(initialProj.entry || {});
  const [documents, setDocuments] = useState(initialProj.documents || []);
  const [token, setToken] = useState(initialProj.entry?.review_token || '');
  const [stateVersion, setStateVersion] = useState(Number(initialProj.entry?.review_state_version || 0));
  const commentsUrl = urls.comments
    || ((initialProj.documents || []).find((d) => Number(d.entry_id) === Number(entryId))?.comments_url || '');

  const [filter, setFilter] = useState('semua');
  const [activeKey, setActiveKey] = useState(null);
  const [annotations, setAnnotations] = useState([]);
  const [commentsLoading, setCommentsLoading] = useState(true);
  const [commentsError, setCommentsError] = useState(null);
  const [commentActionError, setCommentActionError] = useState(null);
  const [lockedNotes, setLockedNotes] = useState([]);
  const [projectionNotice, setProjectionNotice] = useState(null);
  const [noteBusy, setNoteBusy] = useState(false);
  const [locationNotice, setLocationNotice] = useState(null);
  const commentsSeqRef = useRef(null);
  if (commentsSeqRef.current === null) commentsSeqRef.current = createCommentsSequence();
  const commentsPendingRef = useRef(0);
  const commentsLoadedRef = useRef(false);
  const noteDrafts = useNoteDrafts();
  const noteDraftsRef = useRef(noteDrafts);
  noteDraftsRef.current = noteDrafts;
  const [preservedReplyDrafts, setPreservedReplyDrafts] = useState({});
  const preservedReplyDraftsRef = useRef({});
  const pendingReplyChecksRef = useRef({});
  const preserveReplyDraft = useCallback((id, text) => {
    const key = String(id);
    preservedReplyDraftsRef.current = { ...preservedReplyDraftsRef.current, [key]: String(text ?? '') };
    setPreservedReplyDrafts(preservedReplyDraftsRef.current);
  }, []);
  const takePreservedReplyDraft = useCallback((id) => {
    const key = String(id);
    if (!Object.prototype.hasOwnProperty.call(preservedReplyDraftsRef.current, key)) return null;
    const text = preservedReplyDraftsRef.current[key];
    const next = { ...preservedReplyDraftsRef.current };
    delete next[key];
    preservedReplyDraftsRef.current = next;
    setPreservedReplyDrafts(next);
    return text;
  }, []);
  const [leftOpen, setLeftOpen] = useState(false);
  const [drafts, setDrafts] = useState({});
  const [saveStates, setSaveStates] = useState({});
  const [pointErrors, setPointErrors] = useState({});
  const retryRef = useRef({});
  const [reloadNote, setReloadNote] = useState(null);
  const [panelOpen, setPanelOpen] = useState(false);
  const [roomOpen, setRoomOpen] = useState(() => mode === 'quick');
  const roomWasOpenRef = useRef(roomOpen);
  const [scale, setScale] = useState('page-width');
  const [pageMeta, setPageMeta] = useState({});
  const [utilsTick, setUtilsTick] = useState(0);
  const [showOldMarks, setShowOldMarks] = useState(true);
  const [syncOn, setSyncOn] = useState(true);
  const [navSyncPaused, setNavSyncPaused] = useState(false);
  const [lockInputA, setLockInputA] = useState('');
  const [lockInputB, setLockInputB] = useState('');
  const [flowBusy] = useState(false);
  const [feedbackPickerOpen, setFeedbackPickerOpen] = useState(false);
  const reopenRef = useRef(null);
  const dialogReturnRef = useRef(null);
  const dialogTriggerExplicitRef = useRef(false);
  const dialogRef = useRef(null);
  const [isNarrow, setIsNarrow] = useState(() => {
    try { return window.matchMedia('(max-width: 767px)').matches; } catch (e) { return false; }
  });
  const [areaMode, setAreaMode] = useState(false);
  const [activeDoc, setActiveDoc] = useState(entryId);
  const [compareOpen, setCompareOpen] = useState(false);
  const [docReadyTick, setDocReadyTick] = useState(0);
  const [pendingAnnotation, setPendingAnnotation] = useState(null);
  const [savedAnnotationNotice, setSavedAnnotationNotice] = useState(null);
  const [savedAnnotationBusy, setSavedAnnotationBusy] = useState(false);
  const [savedAnnotationError, setSavedAnnotationError] = useState(null);
  const [noteStateBusyId, setNoteStateBusyId] = useState(null);
  const [newPoint, setNewPoint] = useState({ decision: 'perlu_perbaikan', note: '' });
  const [newPointError, setNewPointError] = useState(null);
  const [newPointBusy, setNewPointBusy] = useState(false);
  const [annotationBusy, setAnnotationBusy] = useState(false);
  const [approvePreparing, setApprovePreparing] = useState(false);

  const [dialog, setDialog] = useState(null);
  const dialogLatestRef = useRef(dialog);
  dialogLatestRef.current = dialog;
  const [navIntent, setNavIntent] = useState(null);
  const bypassUnloadRef = useRef(false);
  const navTokenRef = useRef(0);
  const navTickRef = useRef(0);
  const [navTick, setNavTick] = useState(0);
  const draftsRef = useRef({});
  draftsRef.current = drafts;
  const [decisionBusy, setDecisionBusy] = useState(false);
  const [decisionError, setDecisionError] = useState(null);
  const [revisiMessage, setRevisiMessage] = useState(config.draft?.feedback_dosen || '');
  const [archiveReason, setArchiveReason] = useState(config.draft?.archive_reason || '');
  const [approveFeedback, setApproveFeedback] = useState('');
  const [templates, setTemplates] = useState(config.templates || []);
  const [templateTitle, setTemplateTitle] = useState('');
  const [templateChoice, setTemplateChoice] = useState('');
  const [draftVersion, setDraftVersion] = useState(Number(config.draft?.draft_version || 0));
  const [draftStatus, setDraftStatus] = useState(config.draft?.exists ? 'Draf tersimpan' : 'Belum ada draf');
  const [revisiSaved, setRevisiSaved] = useState(config.draft?.feedback_dosen || '');
  const [archiveSaved, setArchiveSaved] = useState(config.draft?.archive_reason || '');
  const [draftConflict, setDraftConflict] = useState(null);
  const [draftRequestBusy, setDraftRequestBusy] = useState(false);
  const [annotationDirty, setAnnotationDirty] = useState(false);
  const annotationDirtyRef = useRef(false);

  const utilsRefs = useRef({});
  const focusConflictUseRef = useRef(false);
  const dialogFromDraftConflictRef = useRef(false);
  const paneRefs = useRef({});
  const pointsRef = useRef(points);
  pointsRef.current = points;
  const annotationsRef = useRef(annotations);
  annotationsRef.current = annotations;
  const navSyncPausedRef = useRef(false);
  const navPauseCancelRef = useRef(null);
  const navIntentRef = useRef({ activeKey: null, navTick: 0 });
  const tokenRef = useRef(token);
  tokenRef.current = token;
  const entryRef = useRef(entry);
  entryRef.current = entry;
  const revisiMessageRef = useRef(revisiMessage);
  revisiMessageRef.current = revisiMessage;
  const archiveReasonRef = useRef(archiveReason);
  archiveReasonRef.current = archiveReason;
  const revisiSavedRef = useRef(revisiSaved);
  revisiSavedRef.current = revisiSaved;
  const archiveSavedRef = useRef(archiveSaved);
  archiveSavedRef.current = archiveSaved;
  const draftVersionRef = useRef(draftVersion);
  draftVersionRef.current = draftVersion;
  const draftConflictRef = useRef(draftConflict);
  draftConflictRef.current = draftConflict;
  const draftRequestBusyRef = useRef(false);
  const timedOutDraftRef = useRef(null);
  const reviewRef = useRef(review);
  reviewRef.current = review;
  const newPointRef = useRef(newPoint);
  newPointRef.current = newPoint;
  const annotationSavePromiseRef = useRef(null);
  const approvePreparingRef = useRef(false);
  const decisionBusyRef = useRef(false);
  const newPointBusyRef = useRef(false);
  const savedAnnotationBusyRef = useRef(false);

  const onAnnotationDirtyChange = useCallback((dirty) => {
    const next = dirty === true;
    annotationDirtyRef.current = next;
    setAnnotationDirty(next);
  }, []);

  const rememberTimedOutDraft = useCallback((kind, text, archive, version) => {
    timedOutDraftRef.current = {
      kind,
      version,
      text: text == null ? '' : String(text),
      archive: archive == null ? '' : String(archive),
    };
  }, []);

  const clearTimedOutDraft = useCallback(() => {
    timedOutDraftRef.current = null;
  }, []);

  const updateDraftConflict = useCallback((next) => {
    draftConflictRef.current = next;
    setDraftConflict(next);
  }, []);

  const acceptDraftVersion = useCallback((incoming) => {
    const next = mergeDraftVersion(draftVersionRef.current, incoming);
    draftVersionRef.current = next;
    setDraftVersion(next);
    return next;
  }, []);

  const focusRevisiMessage = useCallback(() => {
    window.requestAnimationFrame(() => {
      document.getElementById('revisi-message')?.focus?.({ preventScroll: true });
    });
  }, []);

  const focusDraftUseServer = useCallback(() => {
    window.requestAnimationFrame(() => {
      document.querySelector('[data-draft-use-server]')?.focus?.({ preventScroll: true });
    });
  }, []);

  const compare = useMemo(() => compareAvailable(documents, entryId), [documents, entryId]);
  const currentDoc = documents.find((d) => Number(d.entry_id) === Number(entryId)) || null;
  const oldDoc = compare.oldDoc || null;
  // Versi lama tetap ditampilkan walau mode Bandingkan ditutup.
  const showingOld = compare.available && oldDoc != null && Number(activeDoc) !== Number(entryId);
  const activePoint = useMemo(() => {
    if (!activeKey) return null;
    const exact = points.find((p) => pointSelectionKey(p) === activeKey);
    if (exact) return exact;
    return points.find((p) => pointIsActive(p, activeKey)) || null;
  }, [points, activeKey]);
  const activeTargets = useMemo(
    () => (activePoint ? compareTargets(activePoint, documents, entryId) : null),
    [activePoint, documents, entryId],
  );
  const oldId = oldDoc ? Number(oldDoc.entry_id) : null;
  const comparePaneVisible = compareOpen && compare.available;
  const compareEnabled = comparePaneVisible && !isNarrow;
  const sync = useCompareSync({
    enabled: compareEnabled,
    syncOn: syncOn && !navSyncPaused,
    onSyncChange: setSyncOn,
    getNewViewer: () => utilsRefs.current[Number(entryId)]?.getViewer?.(),
    getOldViewer: () => (oldId != null ? utilsRefs.current[oldId]?.getViewer?.() : null),
    readyNew: utilsTick + docReadyTick,
    readyOld: utilsTick + docReadyTick,
    rebaseKey: scale,
  });
  const activeKeyDoc = showingOld ? oldId : (compareOpen && !isNarrow ? Number(entryId) : Number(activeDoc));
  const { spreadOn, setSpreadOn } = useSpreadMode({
    getUtils: () => (activeKeyDoc != null ? utilsRefs.current[activeKeyDoc] : utilsRefs.current[Number(entryId)]),
    ready: utilsTick + docReadyTick,
    docKey: activeKeyDoc,
    enabled: !isNarrow && !comparePaneVisible,
  });
  const activeUtils = activeKeyDoc != null ? utilsRefs.current[activeKeyDoc] : utilsRefs.current[Number(entryId)];
  const activePage = pageMeta[activeKeyDoc]?.page || 1;
  const activeNumPages = pageMeta[activeKeyDoc]?.numPages || 0;
  const pageA = pageMeta[Number(entryId)]?.page || 1;
  const pageB = oldId != null ? (pageMeta[oldId]?.page || 1) : 1;

  const summaryText = useMemo(() => formatReviewSummary(summary, review), [summary, review]);
  const progressText = useMemo(() => reviewProgressText(review), [review]);
  const approveHint = mode === 'quick' && quick?.nextUrl
    ? 'Setujui entri ini dan lanjut ke berikutnya'
    : 'Setujui entri ini';
  const shownFilters = useMemo(() => visibleFilters(points, filter), [points, filter]);
  useEffect(() => {
    if (!shownFilters.some((f) => f.key === filter)) setFilter('semua');
  }, [shownFilters, filter]);
  const visiblePoints = useMemo(() => filterPoints(points, filter), [points, filter]);
  const unsavedDraftIds = useMemo(() => unsavedDraftPointIds(points, drafts), [points, drafts]);
  const guardReasons = useMemo(() => {
    const reasons = unsavedWorkReasons({
      points,
      drafts,
      pendingAnnotation,
      newPoint,
      revisiMessage,
      revisiBaseline: revisiSaved,
      archiveReason,
      archiveBaseline: archiveSaved,
    });
    if (draftConflict && !reasons.some((r) => r.type === 'revisi_message' || r.type === 'archive_reason')) {
      reasons.push({ type: 'revisi_message', count: 1 });
    }
    return reasons;
  }, [points, drafts, pendingAnnotation, newPoint, revisiMessage, revisiSaved, archiveReason, archiveSaved, draftConflict]);
  const hasUnsavedChanges = guardReasons.length > 0;

  const fetchJson = useCallback(async (url, options = {}) => {
    const { timeoutMs = 0, timeoutMessage = '', ...fetchOptions } = options;
    let controller = null;
    let timer = null;
    let timedOut = false;
    if (timeoutMs > 0) {
      controller = new AbortController();
      timer = window.setTimeout(() => {
        timedOut = true;
        controller.abort();
      }, timeoutMs);
    }
    try {
      const res = await fetch(url, {
        credentials: 'same-origin',
        ...fetchOptions,
        ...(controller ? { signal: controller.signal } : {}),
        headers: {
          Accept: 'application/json',
          ...(fetchOptions.body && !(fetchOptions.body instanceof FormData) ? { 'Content-Type': 'application/json' } : {}),
          'X-CSRF-TOKEN': csrf,
          ...(fetchOptions.headers || {}),
        },
      });
      let data = null;
      try {
        data = await res.json();
      } catch (e) {
        if (timedOut) throw e;
        data = null;
      }
      return { res, data };
    } catch (e) {
      if (timedOut) {
        return {
          res: { ok: false, status: 0 },
          data: { message: timeoutMessage || DRAFT_TIMEOUT_MESSAGE },
          timeout: true,
        };
      }
      return { res: { ok: false, status: 0 }, data: { message: 'Jaringan gagal — periksa koneksi lalu coba lagi.' }, networkError: true };
    } finally {
      if (timer !== null) window.clearTimeout(timer);
    }
  }, [csrf]);

  const applyProjection = useCallback((next) => {
    if (!next || typeof next !== 'object') return;
    if (Array.isArray(next.points)) setPoints(next.points);
    if (next.summary) setSummary(next.summary);
    if (next.review !== undefined) setReview(next.review);
    if (next.entry) {
      setEntry((prev) => ({ ...prev, ...next.entry }));
      const adopted = adoptAssessmentResult(
        { review_token: tokenRef.current, review_state_version: stateVersion },
        { review_token: next.entry.review_token, review_state_version: next.entry.review_state_version },
      );
      tokenRef.current = adopted.review_token;
      setToken(adopted.review_token);
      setStateVersion(adopted.review_state_version);
    }
    if (Array.isArray(next.documents)) setDocuments(next.documents);
    setProjectionNotice(null);
  }, [stateVersion]);

  const refreshProjection = useCallback(async (options = {}) => {
    const apply = options.apply !== false;
    if (!urls.reviewData) return null;
    const { res, data } = await fetchJson(urls.reviewData, { method: 'GET' });
    if (!res.ok || !data) return null;
    if (apply) applyProjection(data);
    return data;
  }, [urls.reviewData, fetchJson, applyProjection]);

  const resolvePendingReplyChecks = useCallback((nextAnnotations) => {
    const pending = pendingReplyChecksRef.current;
    const keys = Object.keys(pending);
    if (!keys.length) return;
    const viewerId = config.viewerId ?? null;
    const list = Array.isArray(nextAnnotations) ? nextAnnotations : [];
    const drafts = noteDraftsRef.current;
    for (const key of keys) {
      const item = pending[key];
      delete pending[key];
      const annotation = list.find((a) => Number(a.id) === Number(key)) || null;
      const current = drafts.get(key);
      if (replyDraftDecisionAfterReload(annotation, item.text, item.baseline, viewerId) === 'clear') {
        const remaining = replyDraftAfterPersist(current.replyText, item.text);
        if (remaining === '') {
          drafts.clearReply(key);
          continue;
        }
        if (current.replying || current.replyText) drafts.cancelReply(key);
        preserveReplyDraft(key, remaining);
        continue;
      }
      const text = current.replyText || item.text;
      if (current.replying || current.replyText) drafts.cancelReply(key);
      preserveReplyDraft(key, text);
    }
  }, [preserveReplyDraft, config.viewerId]);

  const loadComments = useCallback(async (options = {}) => {
    const apply = options.apply !== false;
    const reconcile = options.reconcile === true;
    if (!commentsUrl) {
      if (apply) {
        setCommentsError('Gagal memuat catatan.');
        setCommentsLoading(false);
      }
      return null;
    }
    const sequence = commentsSeqRef.current;
    const seq = sequence.next();
    if (!reconcile && apply) {
      setCommentsLoading(true);
      setCommentsError(null);
    }
    const startedSeq = seq;
    commentsPendingRef.current += 1;
    try {
      const { res, data } = await fetchJson(commentsUrl, { method: 'GET' });
      if (!reconcile && !sequence.isCurrent(seq)) {
        return null;
      }
      if (!res.ok || !Array.isArray(data)) {
        if (apply) setCommentsError(data?.message || 'Gagal memuat catatan.');
        return null;
      }
      const next = data.map(toAnnotation);
      if (apply) {
        setAnnotations(next);
        commentsLoadedRef.current = true;
        setCommentsError(null);
        setLockedNotes([]);
        setCommentActionError((prev) => (prev && String(prev).includes(LOCKED_NOTE_MESSAGE) ? null : prev));
        resolvePendingReplyChecks(next);
      }
      return {
        annotations: next,
        contentVersion: res.headers?.get?.('X-Content-Version') ?? null,
        fileVersion: res.headers?.get?.('X-File-Version') ?? null,
        seq,
        stale: reconcile ? !sequence.isCurrent(startedSeq) : false,
      };
    } finally {
      commentsPendingRef.current = Math.max(0, commentsPendingRef.current - 1);
      if (commentsPendingRef.current === 0) setCommentsLoading(false);
    }
  }, [commentsUrl, fetchJson, resolvePendingReplyChecks]);

  const applyReconcileComments = useCallback((loaded) => {
    if (loaded && commentsSeqRef.current.isCurrent(loaded.seq)) {
      setAnnotations(loaded.annotations);
      setCommentsError(null);
      setLockedNotes([]);
      setCommentActionError((prev) => (prev && String(prev).includes(LOCKED_NOTE_MESSAGE) ? null : prev));
      resolvePendingReplyChecks(loaded.annotations);
      return true;
    }
    loadComments();
    return false;
  }, [loadComments, resolvePendingReplyChecks]);

  // Muat catatan sekali saat mount (walau ruang tertutup), lalu tiap ruang dibuka.
  useEffect(() => {
    loadComments();
  }, [loadComments]);

  useEffect(() => {
    const wasOpen = roomWasOpenRef.current;
    roomWasOpenRef.current = roomOpen;
    // Muat ulang saat ruang dibuka bila catatan sudah pernah termuat atau muat
    // awal sudah selesai (termasuk gagal); bila muat awal masih tertunda,
    // biarkan proses yang ada yang selesai.
    if (roomOpen && !wasOpen && (commentsLoadedRef.current || commentsPendingRef.current === 0)) loadComments();
  }, [roomOpen, loadComments]);

  const handleConflict = useCallback(async (data, message) => {
    setDecisionError(message || data?.message || 'Keadaan review sudah berubah. Muat ulang halaman lalu coba lagi.');
    if (data?.review_token) {
      const adopted = adoptAssessmentResult({ review_token: tokenRef.current, review_state_version: stateVersion }, data);
      setToken(adopted.review_token);
      setStateVersion(adopted.review_state_version);
    }
    const refreshed = await refreshProjection();
    if (!refreshed) setReloadNote('Data server lebih baru — muat ulang halaman untuk melanjutkan.');
    loadComments();
  }, [refreshProjection, stateVersion, loadComments]);

  // --------------------------------------------------------------- penilaian
  const sendAssessment = useCallback(async (point, payload) => {
    const pointId = point.point_id;
    const sentDraft = draftsRef.current[pointId]
      ? { decision: draftsRef.current[pointId].decision, note: draftsRef.current[pointId].note }
      : null;
    setSaveStates((prev) => ({ ...prev, [pointId]: 'saving' }));
    setPointErrors((prev) => ({ ...prev, [pointId]: null }));
    const { res, data } = await fetchJson(urls.assessments, { method: 'POST', body: JSON.stringify(payload) });
    if (res.status === 409) {
      await handleConflict(data);
      setSaveStates((prev) => ({ ...prev, [pointId]: 'error' }));
      setPointErrors((prev) => ({ ...prev, [pointId]: data?.message || 'Keadaan review berubah — data server dimuat ulang.' }));
      return false;
    }
    if (!res.ok || !data?.ok) {
      const msg = data?.message || (data?.errors ? Object.values(data.errors)[0]?.[0] : null) || 'Gagal menyimpan penilaian.';
      retryRef.current[pointId] = payload;
      setSaveStates((prev) => ({ ...prev, [pointId]: 'error' }));
      setPointErrors((prev) => ({ ...prev, [pointId]: msg }));
      return false;
    }
    // Adopsi token & review_state_version seketika sebelum refresh proyeksi.
    const adopted = adoptAssessmentResult({ review_token: tokenRef.current, review_state_version: stateVersion }, data);
    tokenRef.current = adopted.review_token;
    setToken(adopted.review_token);
    setStateVersion(adopted.review_state_version);
    setPoints((prev) => mergePointAssessment(prev, data.assessment));
    // Respons sukses yang basi tidak boleh menandai/menghapus edit baru:
    // draf hanya dibersihkan bila isinya masih sama dengan yang dikirim.
    const currentDraft = draftsRef.current[pointId];
    const unchanged = !currentDraft || (sentDraft != null && draftMatchesSent(currentDraft, sentDraft));
    if (unchanged) {
      setDrafts((prev) => {
        if (!(pointId in prev)) return prev;
        const next = { ...prev };
        delete next[pointId];
        return next;
      });
    }
    delete retryRef.current[pointId];
    setSaveStates((prev) => ({ ...prev, [pointId]: unchanged ? 'saved' : 'dirty' }));
    await refreshProjection();
    loadComments();
    return true;
  }, [urls.assessments, fetchJson, handleConflict, stateVersion, refreshProjection, loadComments]);

  const savePointAssessment = useCallback(async (point) => {
    const draft = drafts[point.point_id] || {};
    const decision = draft.decision;
    const note = draft.note ?? '';
    const check = validateAssessment({ decision, note });
    if (!check.ok) {
      setPointErrors((prev) => ({ ...prev, [point.point_id]: check.message }));
      return false;
    }
    const payload = buildAssessmentPayload({ decision, note, pointId: point.point_id }, tokenRef.current);
    return sendAssessment(point, payload);
  }, [drafts, sendAssessment]);

  const retryPointAssessment = useCallback(async (point) => {
    const payload = retryRef.current[point.point_id];
    if (!payload) return false;
    return sendAssessment(point, { ...payload, review_token: tokenRef.current });
  }, [sendAssessment]);

  const onDraftChange = useCallback((point, next) => {
    const pointId = point.point_id;
    setDrafts((prev) => ({ ...prev, [pointId]: next }));
    if (pointId != null) {
      delete retryRef.current[pointId];
      setSaveStates((prev) => ({ ...prev, [pointId]: 'dirty' }));
      setPointErrors((prev) => ({ ...prev, [pointId]: null }));
    }
  }, []);

  // --------------------------------------------------------------- anotasi -> poin baru
  const createReviewAnnotation = useCallback((selection, commentText) => {
    const text = String(commentText || '').trim();
    if (!text) return Promise.resolve(false);
    const run = (async () => {
      setAnnotationBusy(true);
      setNewPointError(null);
      setProjectionNotice(null);
      try {
        const corrected = correctAreaSelection(selection, utilsRefs.current[entryId]?.getViewer?.());
        const payload = buildPayloadFromSelection(entryId, 'draft', corrected, text);
        const page = corrected?.position?.boundingRect?.pageNumber ?? 1;
        const { res, data } = await fetchJson(urls.storeComment, {
          method: 'POST',
          body: JSON.stringify({
            file_type: 'draft',
            payload,
            comment: text,
            content_version: Number(entry.content_version || 1),
            file_version: Number(entry.file_version || 1),
            operation_id: `g2b-review-${entryId}-${page}-${Date.now()}`,
          }),
        });
        setAnnotationBusy(false);
        if (!res.ok || !data?.id) {
          setNewPointError(data?.message || 'Gagal menyimpan anotasi pada PDF.');
          return false;
        }
        if (data.content_version) setEntry((prev) => ({ ...prev, content_version: data.content_version }));
        // Formulir poin tidak dibuka otomatis dan tidak dihitung draf belum
        // tersimpan; cukup pemberitahuan dengan dua pilihan aksi.
        setSavedAnnotationNotice({ id: Number(data.id), text });
        setSavedAnnotationError(null);
        setPendingAnnotation(null);
        setNewPointError(null);
        setNewPoint({ decision: 'perlu_perbaikan', note: '' });
        loadComments();
        const projection = await refreshProjection();
        if (!projection) setProjectionNotice(PROJECTION_RELOAD_MESSAGE);
        return true;
      } catch (e) {
        setAnnotationBusy(false);
        setNewPointError('Gagal menyimpan anotasi pada PDF.');
        return false;
      }
    })();
    annotationSavePromiseRef.current = run;
    run.finally(() => {
      if (annotationSavePromiseRef.current === run) annotationSavePromiseRef.current = null;
    });
    return run;
  }, [entryId, entry.content_version, entry.file_version, fetchJson, urls.storeComment, loadComments, refreshProjection]);

  const openPointFormForNotice = useCallback((notice) => {
    if (!notice) return;
    setSavedAnnotationNotice(null);
    setSavedAnnotationError(null);
    setNewPointError(null);
    setPendingAnnotation({ id: notice.id, text: notice.text });
    setNewPoint({ decision: 'perlu_perbaikan', note: notice.text });
  }, []);

  const saveAnnotationAsNote = useCallback(async (notice) => {
    if (!notice?.id || notice.saved || savedAnnotationBusyRef.current) return false;
    savedAnnotationBusyRef.current = true;
    setSavedAnnotationBusy(true);
    setSavedAnnotationError(null);
    setProjectionNotice(null);
    const payload = noteStatePayload(
      { id: notice.id, comment: notice.text },
      'note',
      tokenRef.current,
    );
    try {
      const { res, data } = await fetchJson(urls.assessments, {
        method: 'POST',
        body: JSON.stringify(payload),
      });
      if (res.status === 409) {
        await handleConflict(data);
        setSavedAnnotationError(data?.message || 'Keadaan review berubah — data server dimuat ulang.');
        return false;
      }
      if (!res.ok || !data?.ok) {
        setSavedAnnotationError(data?.message || (data?.errors ? Object.values(data.errors)[0]?.[0] : null) || 'Gagal menyimpan catatan.');
        return false;
      }
      const adopted = adoptAssessmentResult({ review_token: tokenRef.current, review_state_version: stateVersion }, data);
      tokenRef.current = adopted.review_token;
      setToken(adopted.review_token);
      setStateVersion(adopted.review_state_version);
      setNewPoint({ decision: 'perlu_perbaikan', note: '' });
      const projection = await refreshProjection();
      loadComments();
      if (!projection) {
        setProjectionNotice(PROJECTION_RELOAD_MESSAGE);
        setSavedAnnotationNotice((prev) => markSavedAnnotationNotice(prev, notice.id));
        return true;
      }
      setSavedAnnotationNotice((prev) => clearSavedAnnotationNoticeFor(prev, notice.id));
      return true;
    } finally {
      savedAnnotationBusyRef.current = false;
      setSavedAnnotationBusy(false);
    }
  }, [urls.assessments, fetchJson, handleConflict, stateVersion, refreshProjection, loadComments]);

  const toggleAnnotationNoteState = useCallback(async (annotation, targetState) => {
    if (!annotation?.id || !urls.assessments) return false;
    const note = String(annotation.comment ?? '').trim();
    if (!note) {
      setCommentActionError('Teks catatan kosong tidak dapat dinilai.');
      return false;
    }
    setNoteStateBusyId(annotation.id);
    setCommentActionError(null);
    setProjectionNotice(null);
    const payload = noteStatePayload(annotation, targetState, tokenRef.current);
    try {
      const { res, data } = await fetchJson(urls.assessments, {
        method: 'POST',
        body: JSON.stringify(payload),
      });
      if (res.status === 409) {
        await handleConflict(data, data?.message);
        return false;
      }
      if (!res.ok || !data?.ok) {
        setCommentActionError(data?.message || (data?.errors ? Object.values(data.errors)[0]?.[0] : null) || 'Gagal mengubah keadaan catatan.');
        return false;
      }
      const adopted = adoptAssessmentResult({ review_token: tokenRef.current, review_state_version: stateVersion }, data);
      tokenRef.current = adopted.review_token;
      setToken(adopted.review_token);
      setStateVersion(adopted.review_state_version);
      setSavedAnnotationNotice((prev) => clearSavedAnnotationNoticeFor(prev, annotation.id));
      const projection = await refreshProjection();
      if (!projection) setProjectionNotice(PROJECTION_RELOAD_MESSAGE);
      loadComments();
      return true;
    } finally {
      setNoteStateBusyId(null);
    }
  }, [urls.assessments, fetchJson, handleConflict, stateVersion, refreshProjection, loadComments]);

  const saveNewPoint = useCallback(async () => {
    if (!pendingAnnotation || newPointBusyRef.current) return;
    const currentPoint = newPointRef.current || newPoint;
    const check = validateAssessment(currentPoint);
    if (!check.ok) {
      setNewPointError(check.message);
      return;
    }
    const sentPoint = { decision: currentPoint.decision, note: currentPoint.note };
    const payload = buildAssessmentPayload({
      decision: sentPoint.decision,
      note: sentPoint.note,
      sourceCommentId: pendingAnnotation.id,
    }, tokenRef.current);
    newPointBusyRef.current = true;
    setNewPointBusy(true);
    setNewPointError(null);
    try {
      const { res, data } = await fetchJson(urls.assessments, { method: 'POST', body: JSON.stringify(payload) });
      if (res.status === 409) {
        await handleConflict(data);
        setNewPointError(data?.message || 'Keadaan review berubah — data server dimuat ulang.');
        return;
      }
      if (!res.ok || !data?.ok) {
        setNewPointError(data?.message || (data?.errors ? Object.values(data.errors)[0]?.[0] : null) || 'Gagal menyimpan poin baru.');
        return;
      }
      const adopted = adoptAssessmentResult({ review_token: tokenRef.current, review_state_version: stateVersion }, data);
      tokenRef.current = adopted.review_token;
      setToken(adopted.review_token);
      setStateVersion(adopted.review_state_version);
      if (shouldClearNewPointAfterSave(newPointRef.current, sentPoint)) {
        setPendingAnnotation(null);
        setNewPoint({ decision: 'perlu_perbaikan', note: '' });
      }
      await refreshProjection();
      loadComments();
    } finally {
      newPointBusyRef.current = false;
      setNewPointBusy(false);
    }
  }, [pendingAnnotation, newPoint, fetchJson, urls.assessments, handleConflict, stateVersion, refreshProjection, loadComments]);

  // --------------------------------------------------------------- keputusan
  const finishSuccess = useCallback((outcome) => {
    bypassUnloadRef.current = true;
    if (mode === 'quick') {
      const nextUrl = outcome?.next?.url || quick?.nextUrl || quick?.finishUrl || urls.quickReview;
      if (nextUrl) window.location.href = nextUrl;
      return;
    }
    window.location.reload();
  }, [mode, quick, urls.quickReview]);

  const handleDecisionOutcome = useCallback(async (outcome) => {
    if (outcome.ok) {
      setDecisionError(null);
      finishSuccess(outcome);
      return false;
    }
    if (outcome.reviewToken) {
      const adopted = adoptAssessmentResult({ review_token: tokenRef.current, review_state_version: stateVersion }, outcome);
      tokenRef.current = adopted.review_token;
      setToken(adopted.review_token);
      setStateVersion(adopted.review_state_version);
    }
    setDecisionError(outcome.message);
    const refreshed = await refreshProjection();
    const currentReview = refreshed?.review ?? reviewRef.current ?? review;
    reviewRef.current = currentReview;
    if (outcome.error === 'confirmation_required') {
      const pendingIds = outcome.pendingPointIds || [];
      const pendingCount = outcome.pendingCount;
      const notes = noteRequestsFrom({
        ...(currentReview || {}),
        ...(pendingCount != null ? { pending: pendingCount } : {}),
        ...(pendingIds.length ? { pending_point_ids: pendingIds } : {}),
      });
      setDialog({
        type: 'confirm',
        pendingIds,
        count: pendingCount,
        noteRequests: notes,
      });
      return true;
    } else if (outcome.error === 'blocked') {
      setDialog({ type: 'blocked', blockingIds: outcome.blockingPointIds });
      return true;
    }
    // Semua 409/403 tetap di item yang sama; tidak ada pindah otomatis.
    return false;
  }, [finishSuccess, stateVersion, refreshProjection, review]);

  const postDecision = useCallback(async (url, payload) => {
    if (decisionBusyRef.current) return;
    decisionBusyRef.current = true;
    setDecisionBusy(true);
    setDecisionError(null);
    let openedDialog = false;
    try {
      const { res, data } = await fetchJson(url, { method: 'POST', body: JSON.stringify(payload) });
      openedDialog = await handleDecisionOutcome(normalizeDecisionOutcome(data, res.status));
    } finally {
      decisionBusyRef.current = false;
      setDecisionBusy(false);
      if (!openedDialog && !dialogLatestRef.current) {
        dialogReturnRef.current = null;
        dialogTriggerExplicitRef.current = false;
      }
    }
  }, [fetchJson, handleDecisionOutcome]);

  const sendApprove = useCallback(() => {
    const currentReview = reviewRef.current ?? review;
    const built = approvePayload({ review: currentReview, token: tokenRef.current, feedback: approveFeedback });
    if (!built.ok) {
      setDecisionError(built.message);
      if (built.reason === 'blocked') {
        setDialog({ type: 'blocked', blockingIds: built.blockingPointIds || [] });
      } else if (built.reason === 'confirmation_required') {
        setDialog({
          type: 'confirm',
          pendingIds: built.pendingPointIds || [],
          count: built.pendingCount,
          noteRequests: noteRequestsFrom(currentReview),
        });
      } else if (!dialogLatestRef.current) {
        dialogReturnRef.current = null;
        dialogTriggerExplicitRef.current = false;
      }
      return;
    }
    postDecision(urls.approve, built.payload);
  }, [review, approveFeedback, postDecision, urls.approve]);

  const sendConfirmApprove = useCallback(() => {
    const currentReview = reviewRef.current ?? review;
    const built = approvePayload({ review: currentReview, token: tokenRef.current, confirmed: true, feedback: approveFeedback });
    if (!built.ok) {
      // Mis. state berubah menjadi blocked: tampilkan pesan dan perbarui/tutup dialog.
      setDecisionError(built.message);
      if (built.reason === 'blocked') {
        setDialog({ type: 'blocked', blockingIds: built.blockingPointIds || [] });
      } else if (built.reason === 'confirmation_required') {
        setDialog({
          type: 'confirm',
          pendingIds: built.pendingPointIds || [],
          count: built.pendingCount,
          noteRequests: noteRequestsFrom(currentReview),
        });
      } else {
        setDialog(null);
      }
      return;
    }
    postDecision(urls.approve, built.payload);
  }, [review, approveFeedback, postDecision, urls.approve]);

  const sendRevisi = useCallback(() => {
    const check = validateRevisiMessage(revisiMessage);
    if (!check.ok) {
      setDecisionError(check.message);
      return;
    }
    postDecision(urls.revisi, revisiPayload({ message: revisiMessage, token: tokenRef.current }));
  }, [revisiMessage, postDecision, urls.revisi]);

  const sendArchive = useCallback(() => {
    postDecision(urls.archive, archivePayload({ reason: archiveReason, token: tokenRef.current }));
  }, [archiveReason, postDecision, urls.archive]);

  const guardUnsavedDrafts = useCallback((action, run) => {
    if (unsavedDraftIds.length > 0) {
      setDialog({
        type: 'unsaved',
        action,
        pointIds: unsavedDraftIds,
        count: unsavedDraftIds.length,
      });
      return;
    }
    run();
  }, [unsavedDraftIds]);

  const startApprove = useCallback(async () => {
    if (approvePreparingRef.current || decisionBusyRef.current
      || isDecisionDialogOpen(dialogLatestRef.current)) return;
    const trigger = document.activeElement instanceof HTMLElement && document.activeElement !== document.body
      ? document.activeElement
      : document.querySelector('[data-decision="approve"]');
    if (trigger instanceof HTMLElement && trigger.isConnected) {
      dialogReturnRef.current = trigger;
      dialogTriggerExplicitRef.current = true;
    } else {
      dialogReturnRef.current = null;
      dialogTriggerExplicitRef.current = false;
    }
    approvePreparingRef.current = true;
    setApprovePreparing(true);
    setDecisionError(null);
    try {
      // Tunggu penyimpanan anotasi yang masih berjalan sebelum memuat proyeksi.
      while (annotationSavePromiseRef.current) {
        const pending = annotationSavePromiseRef.current;
        try {
          await pending;
        } catch (e) {
          // Hasil muat ulang proyeksi di bawah tetap menentukan keputusan.
        }
        if (annotationSavePromiseRef.current === pending) annotationSavePromiseRef.current = null;
      }
      const fresh = await refreshProjection();
      const plan = approveStartPlan(fresh);
      if (!plan.ok) {
        setDecisionError(plan.message);
        if (!dialogLatestRef.current) {
          dialogReturnRef.current = null;
          dialogTriggerExplicitRef.current = false;
        }
        return;
      }
      reviewRef.current = plan.review;
      if (plan.action === 'blocked') {
        setDialog({ type: 'blocked', blockingIds: plan.blockingIds });
        return;
      }
      // Konfirmasi poin yang belum ditinjau dan catatan yang belum pernah
      // dikirim digabung menjadi satu dialog (tidak beruntun).
      if (plan.action === 'confirm') {
        setDialog({
          type: 'confirm',
          pendingIds: plan.pendingIds,
          count: plan.count,
          noteRequests: plan.noteRequests,
        });
        return;
      }
      guardUnsavedDrafts('approve', sendApprove);
    } finally {
      approvePreparingRef.current = false;
      setApprovePreparing(false);
    }
  }, [refreshProjection, guardUnsavedDrafts, sendApprove]);

  const confirmApprove = useCallback(() => {
    guardUnsavedDrafts('confirm', sendConfirmApprove);
  }, [guardUnsavedDrafts, sendConfirmApprove]);

  const submitRevisi = useCallback(() => {
    const check = validateRevisiMessage(revisiMessage);
    if (!check.ok) {
      setDecisionError(check.message);
      return;
    }
    guardUnsavedDrafts('revisi', sendRevisi);
  }, [revisiMessage, guardUnsavedDrafts, sendRevisi]);

  const submitArchive = useCallback(() => {
    guardUnsavedDrafts('archive', sendArchive);
  }, [guardUnsavedDrafts, sendArchive]);

  const continueWithoutSaving = useCallback(() => {
    const action = dialog?.action;
    setDialog(null);
    if (action === 'approve') sendApprove();
    else if (action === 'confirm') sendConfirmApprove();
    else if (action === 'revisi') sendRevisi();
    else if (action === 'archive') sendArchive();
  }, [dialog, sendApprove, sendConfirmApprove, sendRevisi, sendArchive]);

  const buildDraftPayload = useCallback((version, sentRevisi, sentArchive) => ({
    logbook_entry_id: entryId,
    feedback_dosen: sentRevisi || null,
    review_decision: sentRevisi && sentRevisi.trim().length > 0 ? 'revisi' : null,
    archive_reason: sentArchive || null,
    review_token: tokenRef.current,
    review_cycle: Number(entry.review_cycle || 1),
    draft_version: version,
  }), [entryId, entry.review_cycle]);

  const beginDraftRequest = useCallback(() => {
    if (draftRequestBusyRef.current) return false;
    draftRequestBusyRef.current = true;
    setDraftRequestBusy(true);
    return true;
  }, []);

  const endDraftRequest = useCallback(() => {
    draftRequestBusyRef.current = false;
    setDraftRequestBusy(false);
  }, []);

  const isStaleResponse = useCallback((data) => isStaleResponseVersion(
    draftVersionRef.current,
    draftConflictRef.current?.version ?? 0,
    data?.draft_version,
  ), []);

  const applySaveSuccess = useCallback((sentRevisi, sentArchive, data) => {
    if (isStaleResponse(data)) {
      setDraftStatus(STALE_DRAFT_MESSAGE);
      return false;
    }
    const incoming = data?.draft_version;
    if (incoming != null) acceptDraftVersion(incoming);
    // Simpan versi yang benar-benar dikirim; ketikan sesudah request tetap dirty.
    revisiSavedRef.current = sentRevisi;
    setRevisiSaved(sentRevisi);
    archiveSavedRef.current = sentArchive;
    setArchiveSaved(sentArchive);
    setDraftStatus('Draf tersimpan');
    updateDraftConflict(null);
    return true;
  }, [acceptDraftVersion, isStaleResponse, updateDraftConflict]);

  const saveDraft = useCallback(async () => {
    if (!beginDraftRequest()) return;
    try {
      let sentRevisi = revisiMessageRef.current || '';
      let sentArchive = archiveReasonRef.current || '';
      let version = draftVersionRef.current;
      let allowSafeRetry = true;
      setDraftStatus('Menyimpan draf…');
      for (let attempt = 0; attempt < 2; attempt += 1) {
        const payload = buildDraftPayload(version, sentRevisi, sentArchive);
        const { res, data, timeout, networkError } = await fetchJson(urls.draftStore, {
          method: 'POST',
          body: JSON.stringify(payload),
          timeoutMs: DRAFT_REQUEST_TIMEOUT_MS,
        });
        if (timeout) {
          rememberTimedOutDraft('save', sentRevisi, sentArchive, version);
          setDraftStatus(DRAFT_TIMEOUT_MESSAGE);
          return;
        }
        if (networkError) {
          setDraftStatus(data?.message || 'Gagal menyimpan draf.');
          return;
        }
        const remembered = timedOutDraftRef.current;
        clearTimedOutDraft();
        if (isStaleResponse(data)) {
          setDraftStatus(STALE_DRAFT_MESSAGE);
          return;
        }
        if (res.ok && data?.ok) {
          applySaveSuccess(sentRevisi, sentArchive, data);
          return;
        }
        if (res.status === 409 && isDraftVersionConflict(res.status, data)) {
          const ownRetry = classifyTimedOutDraftRetry({ kind: 'save', remembered, data });
          if (ownRetry.match && allowSafeRetry && attempt === 0) {
            acceptDraftVersion(ownRetry.version);
            version = ownRetry.version;
            allowSafeRetry = false;
            revisiSavedRef.current = ownRetry.text;
            setRevisiSaved(ownRetry.text);
            archiveSavedRef.current = ownRetry.archive;
            setArchiveSaved(ownRetry.archive);
            updateDraftConflict(null);
            sentRevisi = revisiMessageRef.current || '';
            sentArchive = archiveReasonRef.current || '';
            setDraftStatus('Menyimpan draf…');
            continue;
          }
          const latestKnown = latestKnownDraftVersion(
            draftVersionRef.current,
            draftConflictRef.current?.version ?? 0,
          );
          const decision = classifySaveConflict({
            currentVersion: latestKnown,
            data,
            baselineText: revisiSavedRef.current ?? '',
            baselineArchive: archiveSavedRef.current ?? '',
          });
          if (decision.kind === 'stale') {
            setDraftStatus(STALE_DRAFT_MESSAGE);
            return;
          }
          if (decision.kind === 'safe_retry') {
            if (allowSafeRetry && attempt === 0) {
              acceptDraftVersion(decision.version);
              version = decision.version;
              allowSafeRetry = false;
              sentRevisi = revisiMessageRef.current || '';
              sentArchive = archiveReasonRef.current || '';
              continue;
            }
            updateDraftConflict({ ...conflictFromResponse(data), source: 'save' });
            setDraftStatus(data?.message || 'Gagal menyimpan draf.');
            return;
          }
          if (decision.kind === 'conflict') {
            updateDraftConflict({ ...decision.conflict, source: 'save' });
            setDraftStatus(data?.message || 'Gagal menyimpan draf.');
            return;
          }
        }
        setDraftStatus(data?.message || 'Gagal menyimpan draf.');
        return;
      }
    } finally {
      endDraftRequest();
    }
  }, [beginDraftRequest, endDraftRequest, buildDraftPayload, applySaveSuccess, acceptDraftVersion, isStaleResponse, fetchJson, urls.draftStore, updateDraftConflict, rememberTimedOutDraft, clearTimedOutDraft]);

  const overwriteWithLocalDraft = useCallback(async () => {
    const conflict = draftConflictRef.current;
    if (!conflict || !beginDraftRequest()) return;
    let sentRevisi = revisiMessageRef.current || '';
    let sentArchive = archiveReasonRef.current || '';
    let version = conflict.version;
    let allowOwnRetry = true;
    try {
      setDraftStatus('Menyimpan draf…');
      for (let attempt = 0; attempt < 2; attempt += 1) {
        const payload = buildDraftPayload(version, sentRevisi, sentArchive);
        const { res, data, timeout, networkError } = await fetchJson(urls.draftStore, {
          method: 'POST',
          body: JSON.stringify(payload),
          timeoutMs: DRAFT_REQUEST_TIMEOUT_MS,
        });
        if (timeout) {
          rememberTimedOutDraft('save', sentRevisi, sentArchive, version);
          setDraftStatus(DRAFT_TIMEOUT_MESSAGE);
          return;
        }
        if (networkError) {
          setDraftStatus(data?.message || 'Gagal menyimpan draf.');
          focusRevisiMessage();
          return;
        }
        const remembered = timedOutDraftRef.current;
        clearTimedOutDraft();
        if (isStaleResponse(data)) {
          setDraftStatus(STALE_DRAFT_MESSAGE);
          focusRevisiMessage();
          return;
        }
        if (res.ok && data?.ok) {
          applySaveSuccess(sentRevisi, sentArchive, data);
          focusRevisiMessage();
          return;
        }
        if (res.status === 409 && isDraftVersionConflict(res.status, data)) {
          const ownRetry = classifyTimedOutDraftRetry({ kind: 'save', remembered, data });
          if (ownRetry.match && allowOwnRetry && attempt === 0) {
            acceptDraftVersion(ownRetry.version);
            version = ownRetry.version;
            allowOwnRetry = false;
            revisiSavedRef.current = ownRetry.text;
            setRevisiSaved(ownRetry.text);
            archiveSavedRef.current = ownRetry.archive;
            setArchiveSaved(ownRetry.archive);
            updateDraftConflict(null);
            sentRevisi = revisiMessageRef.current || '';
            sentArchive = archiveReasonRef.current || '';
            setDraftStatus('Menyimpan draf…');
            continue;
          }
          const latestKnown = latestKnownDraftVersion(
            draftVersionRef.current,
            draftConflictRef.current?.version ?? 0,
          );
          if (!isStaleDraftVersion(latestKnown, data?.draft_version)) {
            updateDraftConflict({ ...conflictFromResponse(data), source: 'save' });
          }
          setDraftStatus(data?.message || 'Gagal menyimpan draf.');
          focusRevisiMessage();
          return;
        }
        setDraftStatus(data?.message || 'Gagal menyimpan draf.');
        focusRevisiMessage();
        return;
      }
    } finally {
      endDraftRequest();
    }
  }, [beginDraftRequest, endDraftRequest, buildDraftPayload, applySaveSuccess, acceptDraftVersion, fetchJson, focusRevisiMessage, isStaleResponse, urls.draftStore, updateDraftConflict, rememberTimedOutDraft, clearTimedOutDraft]);

  const useServerDraft = useCallback(() => {
    const conflict = draftConflictRef.current;
    if (!conflict || draftRequestBusyRef.current) return;
    clearTimedOutDraft();
    if (isStaleDraftVersion(draftVersionRef.current, conflict.version)) {
      setDraftStatus(STALE_DRAFT_MESSAGE);
      updateDraftConflict(null);
      focusRevisiMessage();
      return;
    }
    const chosen = useServerResult(conflict, archiveReasonRef.current || '');
    revisiMessageRef.current = chosen.text;
    setRevisiMessage(chosen.text);
    revisiSavedRef.current = chosen.text;
    setRevisiSaved(chosen.text);
    if (chosen.archiveChanged) {
      archiveReasonRef.current = chosen.archiveReason;
      setArchiveReason(chosen.archiveReason);
      archiveSavedRef.current = chosen.archiveReason;
      setArchiveSaved(chosen.archiveReason);
    }
    if (conflict.version != null) acceptDraftVersion(conflict.version);
    setDraftStatus(chosen.status);
    updateDraftConflict(null);
    focusRevisiMessage();
  }, [acceptDraftVersion, clearTimedOutDraft, focusRevisiMessage, updateDraftConflict]);

  const discardDraft = useCallback(async () => {
    if (!beginDraftRequest()) return;
    const sentVersion = draftVersionRef.current;
    try {
      const { res, data, timeout, networkError } = await fetchJson(urls.draftDestroy, {
        method: 'DELETE',
        body: JSON.stringify({
          review_token: tokenRef.current,
          review_cycle: Number(entry.review_cycle || 1),
          draft_version: sentVersion,
        }),
        timeoutMs: DRAFT_REQUEST_TIMEOUT_MS,
      });
      if (timeout) {
        rememberTimedOutDraft('discard', null, null, sentVersion);
        setDraftStatus(DRAFT_TIMEOUT_MESSAGE);
        return;
      }
      if (networkError) {
        setDraftStatus(data?.message || 'Gagal membuang draf.');
        return;
      }
      const remembered = timedOutDraftRef.current;
      clearTimedOutDraft();
      if (isStaleResponse(data)) {
        setDraftStatus(STALE_DRAFT_MESSAGE);
        return;
      }
      const ownDiscard = res.status === 409 && isDraftVersionConflict(res.status, data)
        ? classifyTimedOutDraftRetry({ kind: 'discard', remembered, data })
        : { match: false };
      if (res.ok || res.status === 404 || ownDiscard.match) {
        if (data?.draft_version != null) acceptDraftVersion(data.draft_version);
        revisiSavedRef.current = '';
        setRevisiSaved('');
        archiveSavedRef.current = '';
        setArchiveSaved('');
        setDraftStatus('Belum ada draf');
        updateDraftConflict(null);
      } else if (res.status === 409 && isDraftVersionConflict(res.status, data)) {
        updateDraftConflict({ ...conflictFromResponse(data), source: 'discard' });
        setDraftStatus(data?.message || 'Gagal membuang draf.');
      } else {
        setDraftStatus(data?.message || 'Gagal membuang draf.');
      }
    } finally {
      endDraftRequest();
    }
  }, [beginDraftRequest, endDraftRequest, fetchJson, urls.draftDestroy, entry.review_cycle, acceptDraftVersion, isStaleResponse, updateDraftConflict, rememberTimedOutDraft, clearTimedOutDraft]);

  const discardLatestDraft = useCallback(async () => {
    const conflict = draftConflictRef.current;
    if (!conflict || conflict.exists !== true || !beginDraftRequest()) return;
    const sentVersion = conflict.version;
    try {
      const { res, data, timeout, networkError } = await fetchJson(urls.draftDestroy, {
        method: 'DELETE',
        body: JSON.stringify({
          review_token: tokenRef.current,
          review_cycle: Number(entry.review_cycle || 1),
          draft_version: sentVersion,
        }),
        timeoutMs: DRAFT_REQUEST_TIMEOUT_MS,
      });
      if (timeout) {
        rememberTimedOutDraft('discard', null, null, sentVersion);
        setDraftStatus(DRAFT_TIMEOUT_MESSAGE);
        return;
      }
      if (networkError) {
        setDraftStatus(data?.message || 'Gagal membuang draf.');
        return;
      }
      const remembered = timedOutDraftRef.current;
      clearTimedOutDraft();
      if (isStaleResponse(data)) {
        setDraftStatus(STALE_DRAFT_MESSAGE);
        return;
      }
      const ownDiscard = res.status === 409 && isDraftVersionConflict(res.status, data)
        ? classifyTimedOutDraftRetry({ kind: 'discard', remembered, data })
        : { match: false };
      if (res.ok || res.status === 404 || ownDiscard.match) {
        if (data?.draft_version != null) acceptDraftVersion(data.draft_version);
        revisiSavedRef.current = '';
        setRevisiSaved('');
        archiveSavedRef.current = '';
        setArchiveSaved('');
        setDraftStatus('Belum ada draf');
        updateDraftConflict(null);
        focusRevisiMessage();
      } else if (res.status === 409 && isDraftVersionConflict(res.status, data)) {
        const nextConflict = { ...conflictFromResponse(data), source: 'discard' };
        updateDraftConflict(nextConflict);
        setDraftStatus(data?.message || 'Gagal membuang draf.');
        if (nextConflict.exists !== true) focusDraftUseServer();
      } else {
        setDraftStatus(data?.message || 'Gagal membuang draf.');
      }
    } finally {
      endDraftRequest();
    }
  }, [beginDraftRequest, endDraftRequest, fetchJson, urls.draftDestroy, entry.review_cycle, acceptDraftVersion, isStaleResponse, updateDraftConflict, focusRevisiMessage, focusDraftUseServer, rememberTimedOutDraft, clearTimedOutDraft]);

  const saveTemplate = useCallback(async () => {
    const body = revisiMessage.trim();
    if (!body) return;
    const { res, data } = await fetchJson(urls.templateStore, {
      method: 'POST',
      body: JSON.stringify({ title: templateTitle.trim() || null, body }),
    });
    if (res.ok && data?.id) {
      setTemplates((prev) => [...prev, { id: data.id, title: data.title, body: data.body }]);
      setTemplateTitle('');
    } else {
      setDecisionError(data?.message || 'Gagal menyimpan template.');
    }
  }, [revisiMessage, templateTitle, fetchJson, urls.templateStore]);

  const deleteTemplate = useCallback(async (id) => {
    const url = String(urls.templateDestroy || '').replace('__ID__', String(id));
    const { res } = await fetchJson(url, { method: 'DELETE' });
    if (res.ok) setTemplates((prev) => prev.filter((t) => Number(t.id) !== Number(id)));
  }, [fetchJson, urls.templateDestroy]);

  // --------------------------------------------------------------- izin & aksi catatan
  const permissionFlags = config.permissions || {};
  const canReviewNotes = permissionFlags.isReviewer !== undefined ? !!permissionFlags.isReviewer : true;
  const canReplyNotes = canReviewNotes && (permissionFlags.canReply !== undefined ? !!permissionFlags.canReply : true);
  const canResolveNotes = canReviewNotes && (permissionFlags.canResolve !== undefined ? !!permissionFlags.canResolve : true);
  const canDeleteNotes = canReviewNotes && (permissionFlags.canDelete !== undefined ? !!permissionFlags.canDelete : true);
  const notePermissions = useMemo(() => ({
    canReply: (a) => canReplyNotes && !isNoteLocked(lockedNotes, a?.id),
    canResolve: (a) => canResolveNotes && !isNoteLocked(lockedNotes, a?.id),
    // LogbookEntryPolicy::update hanya untuk pemilik entri: Ubah pasti 403 bagi dosen.
    canEdit: () => false,
    canDelete: (a) => canDeleteNotes && !!(a && a.isDosen),
  }), [canReplyNotes, canResolveNotes, canDeleteNotes, lockedNotes]);

  const replyAnnotation = useCallback(async (id, text) => {
    if (isNoteLocked(lockedNotes, id)) {
      setCommentActionError(`${LOCKED_NOTE_MESSAGE}.`);
      return false;
    }
    const trimmed = String(text || '').trim();
    if (!trimmed || !urls.commentReply) return false;
    const viewerId = config.viewerId ?? null;
    const beforeAnnotation = annotationsRef.current.find((a) => Number(a.id) === Number(id)) || null;
    const beforeReplies = replyTextSnapshot(beforeAnnotation, trimmed, viewerId);
    setNoteBusy(true);
    setCommentActionError(null);
    setProjectionNotice(null);
    try {
      const url = String(urls.commentReply).replace('{id}', String(id));
      const result = await fetchJson(url, {
        method: 'POST',
        timeoutMs: NOTE_ACTION_TIMEOUT_MS,
        timeoutMessage: NOTE_ACTION_TIMEOUT_MESSAGE,
        body: JSON.stringify({ reply: trimmed }),
      });
      const { res, data } = result;
      if (res.status === 409) {
        await handleConflict(data, data?.message);
        return false;
      }
      if (isUncertainNoteError(result)) {
        const loaded = await loadComments({ apply: false, reconcile: true });
        if (!loaded) {
          pendingReplyChecksRef.current[String(id)] = { text: trimmed, baseline: beforeReplies };
          setLockedNotes((prev) => lockNote(prev, id));
          setCommentActionError(noteFailureMessage(data?.message, true));
          return false;
        }
        const afterAnnotation = loaded.annotations.find((a) => Number(a.id) === Number(id)) || null;
        const persisted = replyPersistedAfterReload(afterAnnotation, trimmed, beforeReplies, viewerId);
        applyReconcileComments(loaded);
        if (persisted) return true;
        setCommentActionError(noteFailureMessage(data?.message, false));
        return false;
      }
      if (!res.ok) {
        setCommentActionError(data?.message || 'Gagal menyimpan tanggapan.');
        return false;
      }
      const status = data?.resolution_status;
      setAnnotations((prev) => prev.map((a) => (Number(a.id) === Number(id) ? {
        ...a,
        reply: data?.reply ?? a.reply,
        replies: Array.isArray(data?.replies) ? data.replies : a.replies,
        resolutionStatus: status || a.resolutionStatus,
        resolved: status ? status === 'resolved' : a.resolved,
      } : a)));
      loadComments();
      return true;
    } finally {
      setNoteBusy(false);
    }
  }, [urls.commentReply, fetchJson, handleConflict, loadComments, applyReconcileComments, config.viewerId, lockedNotes]);

  const toggleResolveAnnotation = useCallback(async (id) => {
    if (!urls.commentResolve) return false;
    if (isNoteLocked(lockedNotes, id)) {
      setCommentActionError(`${LOCKED_NOTE_MESSAGE}.`);
      return false;
    }
    const beforeAnnotation = annotationsRef.current.find((a) => Number(a.id) === Number(id)) || null;
    const beforeStatus = resolutionStatusOf(beforeAnnotation);
    setNoteBusy(true);
    setCommentActionError(null);
    setProjectionNotice(null);
    try {
      const url = String(urls.commentResolve).replace('{id}', String(id));
      const result = await fetchJson(url, {
        method: 'POST',
        timeoutMs: NOTE_ACTION_TIMEOUT_MS,
        timeoutMessage: NOTE_ACTION_TIMEOUT_MESSAGE,
      });
      const { res, data } = result;
      if (res.status === 409) {
        await handleConflict(data, data?.message);
        return false;
      }
      if (isUncertainNoteError(result)) {
        const loaded = await loadComments({ apply: false, reconcile: true });
        if (!loaded) {
          setLockedNotes((prev) => lockNote(prev, id));
          setCommentActionError(noteFailureMessage(data?.message, true));
          return false;
        }
        const afterAnnotation = loaded.annotations.find((a) => Number(a.id) === Number(id)) || null;
        const persisted = resolvePersistedAfterReload(afterAnnotation, beforeStatus);
        applyReconcileComments(loaded);
        const projection = await refreshProjection({ apply: false });
        if (projection) applyProjection(projection);
        else setProjectionNotice(PROJECTION_RELOAD_MESSAGE);
        setSavedAnnotationNotice((prev) => clearSavedAnnotationNoticeAfterResolve(prev, id, persisted));
        if (persisted) return true;
        setCommentActionError(noteFailureMessage(data?.message, false));
        return false;
      }
      if (!res.ok) {
        setCommentActionError(data?.message || 'Gagal mengubah status catatan.');
        return false;
      }
      const status = data?.resolution_status;
      setAnnotations((prev) => prev.map((a) => (Number(a.id) === Number(id) ? {
        ...a,
        resolutionStatus: status || a.resolutionStatus,
        resolved: data?.is_resolved ?? (status === 'resolved'),
      } : a)));
      setSavedAnnotationNotice((prev) => clearSavedAnnotationNoticeFor(prev, id));
      loadComments();
      await refreshProjection();
      return true;
    } finally {
      setNoteBusy(false);
    }
  }, [urls.commentResolve, fetchJson, handleConflict, refreshProjection, loadComments, applyReconcileComments, applyProjection, lockedNotes]);

  const finalizeDeletedAnnotation = useCallback((id, versionSources = []) => {
    const entryPatches = [];
    const versions = {};
    for (const source of versionSources) {
      if (!source || typeof source !== 'object') continue;
      if (source.entry && typeof source.entry === 'object') entryPatches.push(source.entry);
      const contentVersion = source.contentVersion ?? source.content_version ?? source.entry?.content_version;
      const fileVersion = source.fileVersion ?? source.file_version ?? source.entry?.file_version;
      if (contentVersion != null && Number.isFinite(Number(contentVersion))) {
        versions.content_version = Number(contentVersion);
      }
      if (fileVersion != null && Number.isFinite(Number(fileVersion))) {
        versions.file_version = Number(fileVersion);
      }
    }
    if (entryPatches.length || Object.keys(versions).length) {
      setEntry((prev) => {
        let nextEntry = { ...(prev || {}) };
        for (const patch of entryPatches) nextEntry = { ...nextEntry, ...patch };
        nextEntry = { ...nextEntry, ...versions };
        entryRef.current = nextEntry;
        return nextEntry;
      });
    }
    setAnnotations((prev) => prev.filter((a) => Number(a.id) !== Number(id)));
    setSavedAnnotationNotice((prev) => clearSavedAnnotationNoticeFor(prev, id));
    noteDrafts.clear(id);
    setActiveKey((prev) => (prev === annotationSelectionKey(id) ? null : prev));
    window.requestAnimationFrame(() => {
      const active = document.activeElement;
      if (active instanceof HTMLElement && active !== document.body && active.isConnected && active.closest('[data-review-notes]')) return;
      const cards = Array.from(document.querySelectorAll('[data-review-notes] [data-annotation-card]'));
      const nextCard = cards.find((card) => Number(card.getAttribute('data-annotation-card')) > Number(id)) || cards[0] || null;
      const fallback = nextCard?.querySelector('button, [href], input, [tabindex]')
        || document.querySelector('[data-review-notes] input[aria-label="Cari catatan"]')
        || document.querySelector('[data-annotation-sidebar] button');
      fallback?.focus?.({ preventScroll: true });
    });
  }, [noteDrafts]);

  const requestDeleteAnnotation = useCallback((id) => {
    const ann = annotations.find((a) => Number(a.id) === Number(id));
    if (!ann) return;
    const cards = Array.from(document.querySelectorAll('[data-annotation-card]'));
    const card = cards.find((el) => Number(el.getAttribute('data-annotation-card')) === Number(id)) || null;
    const trigger = card?.querySelector('button[aria-label="Lainnya: sunting atau hapus"]') || null;
    dialogReturnRef.current = trigger instanceof HTMLElement
      ? trigger
      : (document.activeElement instanceof HTMLElement ? document.activeElement : null);
    dialogTriggerExplicitRef.current = false;
    setDialog({ type: 'delete-note', id: ann.id, text: ann.comment || '' });
  }, [annotations]);

  const confirmDeleteAnnotation = useCallback(async () => {
    const id = dialog?.id;
    if (id == null) return false;
    setDialog(null);
    setNoteBusy(true);
    setCommentActionError(null);
    setProjectionNotice(null);
    try {
      const url = String(urls.commentDelete || '').replace('{id}', String(id));
      if (!url) {
        setCommentActionError('Gagal menghapus catatan.');
        return false;
      }
      const result = await fetchJson(url, {
        method: 'DELETE',
        timeoutMs: NOTE_ACTION_TIMEOUT_MS,
        timeoutMessage: NOTE_ACTION_TIMEOUT_MESSAGE,
        body: JSON.stringify({
          content_version: Number(entryRef.current?.content_version ?? 1),
          file_version: Number(entryRef.current?.file_version ?? 1),
        }),
      });
      const { res, data } = result;
      if (res.status === 409) {
        await handleConflict(data, data?.message);
        return false;
      }
      if (res.status === 404) {
        const loaded = await loadComments({ apply: false, reconcile: true });
        const outcome = delete404Decision(loaded, id);
        if (outcome === 'present') {
          applyReconcileComments(loaded);
          const projection = await refreshProjection({ apply: false });
          if (projection) applyProjection(projection);
          else setProjectionNotice('Ringkasan belum diperbarui; muat ulang halaman untuk memperbarui ringkasan.');
          setCommentActionError(DELETE_STILL_PRESENT_MESSAGE);
          return false;
        }
        if (outcome === 'gone') {
          applyReconcileComments(loaded);
          finalizeDeletedAnnotation(id, [loaded]);
        } else {
          finalizeDeletedAnnotation(id);
        }
        const projection = await refreshProjection({ apply: false });
        if (projection) applyProjection(projection);
        else setProjectionNotice('Ringkasan belum diperbarui; muat ulang halaman untuk memperbarui ringkasan.');
        return true;
      }
      if (isUncertainNoteError(result)) {
        const loaded = await loadComments({ apply: false, reconcile: true });
        if (!loaded) {
          setLockedNotes((prev) => lockNote(prev, id));
          setCommentActionError(noteFailureMessage(data?.message, true));
          return false;
        }
        const gone = annotationGoneAfterReload(loaded.annotations, id);
        if (!gone) {
          applyReconcileComments(loaded);
          const projection = await refreshProjection({ apply: false });
          if (projection) applyProjection(projection);
          else setProjectionNotice('Ringkasan belum diperbarui; muat ulang halaman untuk memperbarui ringkasan.');
          setCommentActionError(noteFailureMessage(data?.message, false));
          return false;
        }
        applyReconcileComments(loaded);
        finalizeDeletedAnnotation(id, [loaded]);
        const projection = await refreshProjection({ apply: false });
        if (projection) applyProjection(projection);
        else setProjectionNotice('Ringkasan belum diperbarui; muat ulang halaman untuk memperbarui ringkasan.');
        return true;
      }
      if (!res.ok) {
        setCommentActionError(data?.message || 'Gagal menghapus catatan.');
        return false;
      }
      finalizeDeletedAnnotation(id, [data]);
      loadComments();
      await refreshProjection();
      return true;
    } finally {
      setNoteBusy(false);
    }
  }, [dialog, urls.commentDelete, fetchJson, handleConflict, refreshProjection, loadComments, applyReconcileComments, applyProjection, finalizeDeletedAnnotation]);

  // --------------------------------------------------------------- navigasi PDF & poin
  const requestScroll = useCallback(() => {
    navTickRef.current += 1;
    setNavTick(navTickRef.current);
  }, []);

  const stopNavSyncPause = useCallback(() => {
    const cancel = navPauseCancelRef.current;
    navPauseCancelRef.current = null;
    if (cancel) cancel();
    if (navSyncPausedRef.current) {
      navSyncPausedRef.current = false;
      setNavSyncPaused(false);
    }
  }, []);

  const selectKey = useCallback((key) => {
    if (!key) return;
    setActiveKey(key);
    // Selalu minta navigasi ulang, termasuk saat memilih ulang poin yang sama.
    requestScroll();
    if (isNarrow) setPanelOpen(false);
  }, [requestScroll, isNarrow]);

  const selectPoint = useCallback((point) => {
    if (!point) return;
    const docKeys = comparePaneVisible
      ? [oldId, Number(entryId)]
      : [showingOld ? oldId : Number(entryId)];
    const hasTarget = docKeys.some((key) => {
      if (key == null) return false;
      const target = targetForDoc(point, key, entryId);
      return !!(target && target.page != null);
    });
    const oldHasTarget = oldId != null && targetForDoc(point, oldId, entryId)?.page != null;
    const newHasTarget = targetForDoc(point, Number(entryId), entryId)?.page != null;
    const nextDoc = compareDocForSelectedPoint({
      isNarrow,
      compareAvailable: compare.available,
      showingOld,
      oldId,
      entryId: Number(entryId),
      oldHasTarget,
      newHasTarget,
    });
    if (nextDoc != null) setActiveDoc(nextDoc);
    setLocationNotice(hasTarget ? null : 'Lokasi catatan ini tidak tersedia pada dokumen.');
    selectKey(pointSelectionKey(point));
  }, [comparePaneVisible, compare.available, oldId, showingOld, entryId, selectKey, isNarrow]);

  const selectAnnotation = useCallback((a) => {
    if (!a) return;
    if (showingOld) setActiveDoc(Number(entryId));
    const hasTarget = a.page != null;
    setLocationNotice(hasTarget ? null : 'Lokasi catatan ini tidak tersedia pada dokumen.');
    selectKey(annotationSelectionKey(a.id));
  }, [showingOld, entryId, selectKey]);

  const selectPointByKey = useCallback((key) => {
    if (!key) return;
    const point = points.find((p) => pointSelectionKey(p) === key)
      || points.find((p) => pointIsActive(p, key));
    if (point) selectPoint(point);
  }, [points, selectPoint]);

  const openHighlightMeta = useCallback((meta) => {
    if (!meta) return;
    if (meta.annotationId != null) {
      const ann = annotations.find((a) => Number(a.id) === Number(meta.annotationId));
      if (ann) {
        selectAnnotation(ann);
        return;
      }
    }
    if (meta.selectionKey) selectPointByKey(meta.selectionKey);
  }, [annotations, selectAnnotation, selectPointByKey]);

  // Sorot versi mana pun yang terlihat ke lokasi bukti miliknya sendiri.
  // Menunggu viewer + halaman + layout siap; intent usang dibatalkan.
  useEffect(() => {
    const previousIntent = navIntentRef.current;
    const currentIntent = { activeKey, navTick };
    navIntentRef.current = currentIntent;
    if (!activeKey) {
      stopNavSyncPause();
      return undefined;
    }
    if (!shouldRunNavigation(previousIntent, currentIntent)) return undefined;

    const point = pointsRef.current.find((p) => pointSelectionKey(p) === activeKey)
      || pointsRef.current.find((p) => pointIsActive(p, activeKey))
      || null;
    const ann = annotationsRef.current.find((a) => annotationSelectionKey(a.id) === activeKey) || null;
    if (!point && !ann) {
      stopNavSyncPause();
      return undefined;
    }

    const token = ++navTokenRef.current;
    const docKeys = point
      ? (compareOpen && compare.available
        ? [Number(oldDoc.entry_id), Number(entryId)]
        : [showingOld ? Number(oldDoc.entry_id) : Number(entryId)])
      : [Number(entryId)];

    const pending = [];
    for (const key of docKeys) {
      let target = point ? targetForDoc(point, key, entryId) : null;
      if ((!target || target.page == null) && ann && Number(key) === Number(entryId) && ann.page != null) {
        target = {
          id: `ann-${ann.id}`,
          page: Number(ann.page),
          location: { x1: ann.x1, y1: ann.y1, x2: ann.x2, y2: ann.y2 },
          text: ann.comment || '',
        };
      }
      if (!target || target.page == null) continue;
      pending.push({ docKey: key, target, done: false });
    }
    if (!pending.length) {
      stopNavSyncPause();
      return undefined;
    }

    const pauseSync = shouldPauseCompareSync({
      compareOpen,
      compareAvailable: compare.available,
      syncOn,
    });
    let pauseStartedAt = 0;
    let hardTimer = null;
    let settleTimer = null;
    let pauseFinished = !pauseSync;
    let cancelPause = null;
    let settleArmed = false;
    const scrollListeners = [];
    const clearPauseTimers = () => {
      if (hardTimer != null) { window.clearTimeout(hardTimer); hardTimer = null; }
      if (settleTimer != null) { window.clearTimeout(settleTimer); settleTimer = null; }
      while (scrollListeners.length) {
        const entry = scrollListeners.pop();
        try { entry.container.removeEventListener('scroll', entry.onScroll); } catch (e) { /* abaikan */ }
      }
    };
    const finishPause = () => {
      if (!pauseSync || pauseFinished) return;
      pauseFinished = true;
      clearPauseTimers();
      if (navPauseCancelRef.current === cancelPause) navPauseCancelRef.current = null;
      if (navSyncPausedRef.current) {
        navSyncPausedRef.current = false;
        setNavSyncPaused(false);
      }
    };
    if (pauseSync) {
      const previousCancel = navPauseCancelRef.current;
      navPauseCancelRef.current = null;
      if (previousCancel) previousCancel();
      if (!navSyncPausedRef.current) {
        navSyncPausedRef.current = true;
        setNavSyncPaused(true);
      }
      pauseStartedAt = Date.now();
      cancelPause = () => {
        pauseFinished = true;
        clearPauseTimers();
      };
      navPauseCancelRef.current = cancelPause;
      hardTimer = window.setTimeout(finishPause, NAV_SYNC_PAUSE_MAX_MS);
    } else {
      stopNavSyncPause();
    }
    const scheduleSettle = (delay) => {
      if (pauseFinished) return;
      if (settleTimer != null) window.clearTimeout(settleTimer);
      const remaining = Math.max(0, NAV_SYNC_PAUSE_MAX_MS - (Date.now() - pauseStartedAt));
      settleTimer = window.setTimeout(finishPause, Math.min(delay, remaining));
    };
    const watchContainer = (docKey) => {
      if (!pauseSync || pauseFinished) return;
      const utils = utilsRefs.current[docKey];
      const container = utils?.getViewer?.()?.container || paneRefs.current[docKey];
      if (!container) return;
      if (scrollListeners.some((entry) => entry.container === container)) return;
      const onScroll = () => {
        if (pauseFinished) return;
        scheduleSettle(NAV_SYNC_SETTLE_MS);
      };
      try {
        container.addEventListener('scroll', onScroll, { passive: true });
        scrollListeners.push({ container, onScroll });
      } catch (e) { /* abaikan */ }
    };

    let timer = null;
    let raf1 = null;
    let raf2 = null;
    const started = Date.now();
    const isPaneVisible = (docKey) => {
      const el = paneRefs.current[docKey];
      if (!el) return false;
      if (el.offsetParent === null) return false;
      return el.clientWidth > 0 && el.clientHeight > 0;
    };
    const pageReady = (docKey, page) => {
      const el = paneRefs.current[docKey];
      if (!el) return false;
      return !!el.querySelector(`.page[data-page-number="${page}"]`);
    };
    const attempt = () => {
      if (navTokenRef.current !== token) return;
      let remaining = false;
      for (const item of pending) {
        if (item.done) continue;
        const { docKey, target } = item;
        if (!isPaneVisible(docKey) || !pageReady(docKey, target.page)) {
          remaining = true;
          continue;
        }
        const utils = utilsRefs.current[docKey];
        if (!utils || typeof utils.scrollToHighlight !== 'function') {
          remaining = true;
          continue;
        }
        const highlight = highlightFromLocation(`nav-${docKey}-${target.page}-${target.id}`, target.page, target.location, '');
        if (!highlight) { item.done = true; continue; }
        try {
          watchContainer(docKey);
          utils.scrollToHighlight(highlight);
          item.done = true;
          if (pauseSync) {
            settleArmed = true;
            scheduleSettle(NAV_SYNC_START_GRACE_MS);
          }
        } catch (e) {
          // Panel belum siap; coba lagi pada frame berikutnya.
          remaining = true;
        }
      }
      if (!remaining && !settleArmed) finishPause();
      if (remaining && Date.now() - started < 9000) {
        timer = window.setTimeout(attempt, 120);
      } else if (remaining) {
        finishPause();
      }
    };
    // Tunggu dua frame agar layout/remount selesai sebelum percobaan pertama.
    raf1 = window.requestAnimationFrame(() => {
      raf2 = window.requestAnimationFrame(attempt);
    });
    return () => {
      navTokenRef.current += 1;
      if (raf1 != null) window.cancelAnimationFrame(raf1);
      if (raf2 != null) window.cancelAnimationFrame(raf2);
      if (timer != null) window.clearTimeout(timer);
      clearPauseTimers();
    };
    // Sengaja tidak bergantung pada drafts/ketikan/data komentar agar posisi
    // tidak direset saat pengguna mengetik, menggulir manual, atau data dimuat ulang.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [activeKey, navTick]);

  useEffect(() => {
    if (shouldStopCompareSyncPause({ syncOn, comparePaneVisible })) stopNavSyncPause();
  }, [syncOn, comparePaneVisible, stopNavSyncPause]);

  // Di ponsel hanya pane versi aktif yang dipasang: pane tersembunyi tidak
  // memicu ResizeObserver/pdf.js scroll pada elemen tanpa offsetParent.
  useEffect(() => {
    let mq = null;
    try { mq = window.matchMedia('(max-width: 767px)'); } catch (e) { return undefined; }
    const onChange = (ev) => setIsNarrow(!!ev.matches);
    setIsNarrow(!!mq.matches);
    if (mq.addEventListener) mq.addEventListener('change', onChange);
    else if (mq.addListener) mq.addListener(onChange);
    return () => {
      if (mq.removeEventListener) mq.removeEventListener('change', onChange);
      else if (mq.removeListener) mq.removeListener(onChange);
    };
  }, []);

  // Saat ukuran berubah, tata ulang target poin aktif ke lokasi yang tepat.
  useEffect(() => {
    if (!activeKey) return undefined;
    let resizeTimer = null;
    const onResize = () => {
      window.clearTimeout(resizeTimer);
      resizeTimer = window.setTimeout(() => {
        if (activeKey) requestScroll();
      }, 220);
    };
    window.addEventListener('resize', onResize);
    return () => {
      window.removeEventListener('resize', onResize);
      window.clearTimeout(resizeTimer);
    };
  }, [activeKey, requestScroll]);

  // Kembali ke poin terakhir untuk akun + entri + versi yang sama.
  const rememberKey = lastPointKey({
    userId: config.viewerId ?? null,
    entryId,
    version: entry.file_version ?? 1,
  });
  useEffect(() => {
    if (!rememberKey || activeKey != null) return;
    let raw = null;
    try { raw = window.localStorage.getItem(rememberKey); } catch (e) { raw = null; }
    if (raw == null) return;
    const restored = decodeStoredSelection(raw, points, annotations);
    if (restored) setActiveKey(restored);
  }, [rememberKey, points, annotations, activeKey]);
  useEffect(() => {
    if (!rememberKey || activeKey == null) return;
    const encoded = encodeStoredSelection(activeKey);
    if (!encoded) return;
    try { window.localStorage.setItem(rememberKey, encoded); } catch (e) { /* abaikan */ }
  }, [rememberKey, activeKey]);

  // Pintasan navigasi poin (tidak mengganggu pengetikan).
  useEffect(() => {
    const onKey = (event) => {
      if (event.defaultPrevented || event.isComposing || event.ctrlKey || event.metaKey) return;
      if (!event.altKey || (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft')) return;
      const target = event.target;
      if (target instanceof HTMLElement && (target.isContentEditable || target.closest('input, textarea, select, [role="textbox"]'))) return;
      const list = visiblePoints.filter((p) => pointSelectionKey(p) != null);
      if (!list.length) return;
      event.preventDefault();
      const idx = list.findIndex((p) => activePoint && pointSelectionKey(p) === pointSelectionKey(activePoint));
      const nextIdx = event.key === 'ArrowRight'
        ? (idx < 0 ? 0 : (idx + 1) % list.length)
        : (idx <= 0 ? list.length - 1 : idx - 1);
      selectPoint(list[nextIdx]);
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [visiblePoints, activeKey, activePoint, selectPoint]);

  // --------------------------------------------------------------- penjaga draf Quick / keluar
  useEffect(() => {
    const onClick = (event) => {
      if (bypassUnloadRef.current) return;
      if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      const anchor = event.target instanceof Element ? event.target.closest('a[href]') : null;
      if (!anchor || anchor.target === '_blank' || anchor.hasAttribute('download')) return;
      const isQueueNav = anchor.classList.contains('quick-review-navigation')
        || /\/quick-review(\?|$|\/)/.test(anchor.pathname || '');
      if (!isQueueNav) return;
      if (approvePreparingRef.current || decisionBusyRef.current) {
        event.preventDefault();
        event.stopPropagation();
        return;
      }
      if (!hasUnsavedChanges) return;
      const href = anchor.href;
      if (!shouldGuardNavigation(true, href, window.location.href)) return;
      event.preventDefault();
      event.stopPropagation();
      dialogReturnRef.current = null;
      dialogTriggerExplicitRef.current = false;
      setNavIntent({ href, label: (anchor.textContent || '').trim() });
      setDialog({ type: 'leave', target: { href, label: (anchor.textContent || '').trim() } });
    };
    document.addEventListener('click', onClick, true);
    return () => document.removeEventListener('click', onClick, true);
  }, [hasUnsavedChanges]);

  useEffect(() => {
    if (!hasUnsavedChanges) return undefined;
    const onBeforeUnload = (event) => {
      if (bypassUnloadRef.current) return undefined;
      event.preventDefault();
      event.returnValue = '';
      return '';
    };
    window.addEventListener('beforeunload', onBeforeUnload);
    return () => window.removeEventListener('beforeunload', onBeforeUnload);
  }, [hasUnsavedChanges]);

  const leaveWithoutSaving = useCallback(() => {
    const href = navIntent?.href || dialog?.target?.href || null;
    setDialog(null);
    setNavIntent(null);
    if (!href) return;
    bypassUnloadRef.current = true;
    window.location.href = href;
  }, [navIntent, dialog]);

  // --------------------------------------------------------------- highlight per dokumen
  const buildPointHighlights = useCallback((docId) => {
    const descriptors = docHighlights(points, docId, entryId);
    const out = [];
    const meta = {};
    for (const item of descriptors) {
      const h = highlightFromLocation(item.id, item.page, item.location, item.text);
      if (!h) continue;
      out.push(h);
      const point = points.find((p) => (item.pointKey && pointSelectionKey(p) === item.pointKey)
        || (item.pointId != null && p.point_id != null && Number(p.point_id) === Number(item.pointId)));
      const tone = point ? pointStatusKey(point) : 'pending';
      meta[String(item.id)] = {
        selectionKey: item.pointKey || (point ? pointSelectionKey(point) : null),
        pointId: item.pointId,
        annotationId: item.annotationId ?? null,
        color: statusColor(tone === 'accepted' ? 'resolved' : tone === 'blocked' ? 'open' : 'addressed'),
      };
    }
    return { highlights: out, metaById: meta };
  }, [points, entryId]);

  const currentHighlights = useMemo(() => {
    const descriptors = mergeActiveHighlights({
      annotations,
      pointDescriptors: docHighlights(points, entryId, entryId),
      points,
    });
    const out = [];
    const meta = {};
    for (const item of descriptors) {
      const h = highlightFromLocation(item.id, item.page, item.location, item.text);
      if (!h) continue;
      out.push(h);
      const color = item.pointStatus
        ? statusColor(item.pointStatus === 'accepted' ? 'resolved' : item.pointStatus === 'blocked' ? 'open' : 'addressed')
        : statusColor(item.resolutionStatus || 'open');
      meta[String(item.id)] = {
        selectionKey: item.selectionKey,
        pointId: item.pointId,
        annotationId: item.annotationId,
        color,
      };
    }
    return { highlights: out, metaById: meta };
  }, [annotations, points, entryId]);
  const oldHighlights = useMemo(
    () => (oldDoc ? buildPointHighlights(oldDoc.entry_id) : { highlights: [], metaById: {} }),
    [buildPointHighlights, oldDoc],
  );

  const state = approvalState(review);
  const blocking = useMemo(() => blockingPoints(points, review), [points, review]);
  const pending = useMemo(() => pendingPoints(points, review), [points, review]);
  const revisionableCount = useMemo(
    () => points.filter((p) => ['perlu_perbaikan', 'catatan'].includes(p.own_assessment?.decision)).length,
    [points],
  );
  const revisiModel = useMemo(
    () => revisiDialogModel({ review, points, annotations }),
    [review, points, annotations],
  );

  const selectionTip = (
    <SelectionTip onSave={createReviewAnnotation} onDirtyChange={onAnnotationDirtyChange} />
  );

  const updatePageMeta = useCallback((docKey, page, numPages) => {
    setPageMeta((prev) => {
      const key = Number(docKey);
      const current = prev[key] || {};
      const next = {
        ...current,
        page: Number.isFinite(Number(page)) ? Number(page) : (current.page || 1),
        numPages: numPages || current.numPages || 0,
      };
      if (current.page === next.page && current.numPages === next.numPages) return prev;
      return { ...prev, [key]: next };
    });
  }, []);
  const onUtilsReady = useCallback(() => setUtilsTick((v) => v + 1), []);

  const closeRoom = useCallback(() => {
    setRoomOpen(false);
    window.requestAnimationFrame(() => reopenRef.current?.focus?.({ preventScroll: true }));
  }, []);

  const openDraftConflictFromRoom = useCallback(() => {
    if (annotationDirtyRef.current) return;
    dialogReturnRef.current = null;
    dialogTriggerExplicitRef.current = false;
    dialogFromDraftConflictRef.current = true;
    focusConflictUseRef.current = true;
    closeRoom();
    setDecisionError(null);
    setDialog({ type: 'revisi' });
  }, [closeRoom]);

  const buildFeedbackFlow = useCallback(() => {
    if (!urls.feedbackSources || !urls.feedbackDraft) return;
    setDecisionError(null);
    setFeedbackPickerOpen(true);
  }, [urls.feedbackSources, urls.feedbackDraft]);

  const onFeedbackAppended = useCallback((data) => {
    if (!data) return;
    clearTimedOutDraft();
    loadComments();
    const incomingVersion = data.draft_version != null && Number.isFinite(Number(data.draft_version))
      ? Number(data.draft_version)
      : null;
    const latestKnown = latestKnownDraftVersion(
      draftVersionRef.current,
      draftConflictRef.current?.version ?? 0,
    );
    const stale = incomingVersion != null && isStaleDraftVersion(latestKnown, incomingVersion);
    const currentLocal = revisiMessageRef.current ?? '';

    if (stale) {
      // Respons basi: jangan ubah baseline/versi/panel; blok baru tetap diselamatkan ke teks lokal.
      const addition = typeof data.appended === 'string' ? data.appended : '';
      const nextLocal = appendBlockIfMissing(currentLocal, addition);
      if (nextLocal !== currentLocal) {
        revisiMessageRef.current = nextLocal;
        setRevisiMessage(nextLocal);
      }
      setDraftStatus('Draf belum tersimpan (teks lokal dipertahankan)');
      setDecisionError(null);
      return;
    }

    const result = classifyAppendedResponse({
      data,
      localText: currentLocal,
      baselineText: revisiSavedRef.current ?? '',
      localArchive: archiveReasonRef.current ?? '',
      baselineArchive: archiveSavedRef.current ?? '',
    });

    if (result.nextLocal !== currentLocal) {
      revisiMessageRef.current = result.nextLocal;
      setRevisiMessage(result.nextLocal);
    }
    if (result.adoptVersion) {
      if (result.nextBaseline !== null) {
        revisiSavedRef.current = result.nextBaseline;
        setRevisiSaved(result.nextBaseline);
      }
      if (result.adoptArchive) {
        archiveReasonRef.current = result.nextArchive;
        setArchiveReason(result.nextArchive);
        archiveSavedRef.current = result.nextArchive;
        setArchiveSaved(result.nextArchive);
      }
      setDraftStatus(result.localDirty
        ? 'Draf belum tersimpan (teks lokal dipertahankan)'
        : 'Draf tersimpan');
      updateDraftConflict(null);
      if (incomingVersion != null) acceptDraftVersion(incomingVersion);
      setDecisionError(null);
      return;
    }
    if (result.conflict) {
      const conflict = { ...result.conflict, source: 'append' };
      if (incomingVersion != null) conflict.version = incomingVersion;
      updateDraftConflict(conflict);
      setDraftStatus('Draf belum tersimpan (teks lokal dipertahankan)');
      setDecisionError(null);
      return;
    }
    // Alasan arsip tidak diketahui: teks boleh diperbarui, tetapi versi/baseline tidak diambil.
    setDraftStatus('Draf belum tersimpan (teks lokal dipertahankan)');
    setDecisionError(null);
  }, [acceptDraftVersion, clearTimedOutDraft, updateDraftConflict, loadComments]);

  const onDraftVersion = useCallback((data) => {
    if (!data) return;
    clearTimedOutDraft();
    const incomingVersion = data?.draft_version != null && Number.isFinite(Number(data.draft_version))
      ? Number(data.draft_version)
      : null;
    const latestKnown = latestKnownDraftVersion(
      draftVersionRef.current,
      draftConflictRef.current?.version ?? 0,
    );
    if (incomingVersion != null && isStaleDraftVersion(latestKnown, incomingVersion)) return;
    const nextVersion = acceptMissingDraftVersion(
      data,
      revisiSavedRef.current ?? '',
      draftVersionRef.current,
      archiveSavedRef.current ?? '',
    );
    if (nextVersion !== draftVersionRef.current) acceptDraftVersion(nextVersion);
  }, [acceptDraftVersion, clearTimedOutDraft]);

  // Dialog: simpan fokus asal, fokuskan kontrol pertama, Esc menutup (kecuali dialog
  // yang butuh pilihan eksplisit — Esc sama dengan Batal/Tutup), lalu kembalikan fokus.
  useEffect(() => {
    if (!dialog) return undefined;
    const focusConflictUse = dialog.type === 'revisi' && focusConflictUseRef.current;
    focusConflictUseRef.current = false;
    const fromDraftConflict = dialog.type === 'revisi' && dialogFromDraftConflictRef.current;
    dialogFromDraftConflictRef.current = false;
    const hasNoteConfirm = dialog.type === 'confirm'
      && Array.isArray(dialog.noteRequests) && dialog.noteRequests.length > 0;
    if (!dialogTriggerExplicitRef.current && (dialog.type !== 'delete-note' || !dialogReturnRef.current)) {
      const active = document.activeElement instanceof HTMLElement && document.activeElement !== document.body
        ? document.activeElement
        : null;
      if (active || !dialogReturnRef.current) dialogReturnRef.current = active;
    }
    const timer = window.setTimeout(() => {
      const el = dialogRef.current;
      if (!el) return;
      const focusable = (focusConflictUse && el.querySelector('[data-draft-use-server]'))
        || (hasNoteConfirm && el.querySelector('[data-confirm-back]'))
        || el.querySelector('textarea, button, input, select, [tabindex]');
      focusable?.focus?.({ preventScroll: true });
    }, 0);
    const onKey = (event) => {
      if (event.key === 'Escape') {
        event.preventDefault();
        if (decisionBusyRef.current) return;
        setDialog(null);
        setNavIntent(null);
        return;
      }
      if (event.key !== 'Tab' || dialog.type === 'delete-note') return;
      if (event.defaultPrevented || event.isComposing || event.altKey || event.ctrlKey || event.metaKey) return;
      const scope = dialogRef.current;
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
    document.addEventListener('keydown', onKey);
    return () => {
      window.clearTimeout(timer);
      document.removeEventListener('keydown', onKey);
      if (dialogLatestRef.current) return;
      const origin = dialogReturnRef.current;
      if (dialog.type === 'delete-note') {
        if (origin && origin !== document.body && origin.isConnected) {
          origin.focus?.({ preventScroll: true });
        } else {
          const cards = Array.from(document.querySelectorAll('[data-review-notes] [data-annotation-card]'));
          const fallback = cards[0]?.querySelector('button, [href], input, [tabindex]')
            || document.querySelector('[data-review-notes] input[aria-label="Cari catatan"]')
            || document.querySelector('[data-annotation-sidebar] button');
          fallback?.focus?.({ preventScroll: true });
        }
      } else if (fromDraftConflict && (!origin || origin === document.body || !origin.isConnected)) {
        reopenRef.current?.focus?.({ preventScroll: true });
      } else if (origin && origin.isConnected) {
        origin.focus?.({ preventScroll: true });
      }
      if (!decisionBusyRef.current) {
        dialogReturnRef.current = null;
        dialogTriggerExplicitRef.current = false;
      }
    };
  }, [dialog]);

  const activeHighlightCount = (showOldMarks ? oldHighlights.highlights.length : 0) + currentHighlights.highlights.length;
  const compareSingleVisible = isNarrow && comparePaneVisible;

  const pointPanel = (
    <div className="space-y-2">
      <div className="flex flex-wrap gap-1" role="group" aria-label="Filter poin">
        {shownFilters.map((f) => (
          <button
            key={f.key}
            type="button"
            data-filter={f.key}
            aria-pressed={filter === f.key}
            onClick={() => setFilter(f.key)}
            className={`rounded-full border px-2 py-0.5 text-[11px] font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand ${
              filter === f.key ? 'border-brand bg-brand text-white' : 'border-border bg-bg-panel hover:bg-bg-hover'
            }`}
          >
            {f.label}
          </button>
        ))}
      </div>
      <p className="text-[11px] text-text-secondary">
        Menampilkan {visiblePoints.length} dari {points.length} poin.
      </p>
      {visiblePoints.length === 0 && (
        <p className="rounded-lg border border-dashed border-border bg-bg-panel p-3 text-xs text-text-secondary">
          Tidak ada poin pada filter ini.
        </p>
      )}
      {visiblePoints.map((point, idx) => (
        <PointCard
          key={point.point_id ?? `legacy-${idx}`}
          point={point}
          active={!!activePoint && pointSelectionKey(point) === pointSelectionKey(activePoint)}
          draft={point.point_id != null ? drafts[point.point_id] : null}
          onSelect={selectPoint}
          onDraftChange={onDraftChange}
          onSave={savePointAssessment}
          onRetry={retryPointAssessment}
          saveState={point.point_id != null ? (saveStates[point.point_id] || 'idle') : 'idle'}
          error={point.point_id != null ? pointErrors[point.point_id] : null}
        />
      ))}
    </div>
  );

  const pointFlowNotice = (
    <>
      {savedAnnotationNotice && !pendingAnnotation && (
        <div className="rounded-lg border border-brand/40 bg-brand/10 p-3" role="status" data-saved-annotation-notice>
          <p className="text-xs font-semibold text-text-primary">{savedAnnotationNoticeHeading(savedAnnotationNotice)}</p>
          <p className="mt-1 break-words text-xs text-text-secondary">{savedAnnotationNotice.text}</p>
          {!savedAnnotationNotice.saved && (
            <div className="mt-2 flex flex-wrap gap-1.5">
              <button
                type="button"
                data-annotation-only
                disabled={savedAnnotationBusy}
                onClick={() => saveAnnotationAsNote(savedAnnotationNotice)}
                className="rounded-md bg-brand px-2.5 py-1 text-xs font-semibold text-white disabled:opacity-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand"
              >
                {savedAnnotationBusy ? 'Menyimpan…' : 'Catatan saja'}
              </button>
              <button
                type="button"
                data-annotation-assess
                disabled={savedAnnotationBusy}
                onClick={() => openPointFormForNotice(savedAnnotationNotice)}
                className="rounded-md bg-bg-surface px-2.5 py-1 text-xs font-semibold disabled:opacity-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand"
              >
                Atur penilaian
              </button>
            </div>
          )}
          {savedAnnotationError && (
            <p role="alert" data-annotation-notice-error className="mt-1 text-[11px] text-status-danger">{savedAnnotationError}</p>
          )}
        </div>
      )}
      {pendingAnnotation && (
        <div className="rounded-lg border border-brand/40 bg-brand/10 p-3" role="status" data-new-point-panel>
          <p className="text-xs font-semibold text-text-primary">Poin baru dari anotasi Anda</p>
          <p className="mt-1 text-xs text-text-secondary">Teks anotasi: {pendingAnnotation.text}</p>
          <div className="mt-2 flex flex-wrap gap-1.5" role="group" aria-label="Jenis poin baru">
            {['perlu_perbaikan', 'catatan'].map((d) => (
              <button
                key={d}
                type="button"
                disabled={newPointBusy}
                aria-pressed={newPoint.decision === d}
                onClick={() => setNewPoint((prev) => ({ ...prev, decision: d }))}
                className={`rounded-md px-2 py-1 text-xs font-semibold disabled:opacity-50 ${newPoint.decision === d ? 'bg-brand text-white' : 'bg-bg-surface'}`}
              >
                {d === 'perlu_perbaikan' ? 'Perlu perbaikan' : 'Catatan (informatif)'}
              </button>
            ))}
          </div>
          <label htmlFor="new-point-note" className="mt-2 block text-[11px] text-text-secondary">
            Catatan / instruksi (wajib) — Tinjau nanti tidak menerbitkan tugas.
          </label>
          <textarea
            id="new-point-note"
            rows={2}
            maxLength={2000}
            disabled={newPointBusy}
            value={newPoint.note}
            onChange={(e) => setNewPoint((prev) => ({ ...prev, note: e.target.value }))}
            className="mt-1 w-full rounded-md border border-border bg-bg-surface px-2 py-1.5 text-xs focus:outline-none focus:ring-2 focus:ring-brand disabled:opacity-60"
          />
          <div className="mt-2 flex flex-wrap gap-1.5">
            <button type="button" disabled={annotationBusy || newPointBusy} onClick={saveNewPoint}
              aria-busy={newPointBusy || undefined}
              className="rounded-md bg-brand px-2.5 py-1 text-xs font-semibold text-white disabled:opacity-50">
              Simpan poin
            </button>
            <button type="button" disabled={newPointBusy}
              onClick={() => { setPendingAnnotation(null); setNewPointError(null); setNewPoint({ decision: 'perlu_perbaikan', note: '' }); }}
              className="rounded-md bg-bg-surface px-2.5 py-1 text-xs font-semibold disabled:opacity-50">
              Batal
            </button>
          </div>
          {newPointError && <p role="alert" className="mt-1 text-[11px] text-status-danger">{newPointError}</p>}
        </div>
      )}
    </>
  );

  // Bilah keputusan (dipakai saat ruang anotasi ditutup = kembali ke review ringkas).
  const approvalReason = approveConfirmationReason(review);
  const confirmationBarText = approvalReason === APPROVAL_CONFIRMATION_FALLBACK
    ? approvalReason
    : `${approvalReason} Persetujuan memerlukan konfirmasi eksplisit.`;
  const decisionBar = (
    <section className="space-y-3 rounded-lg border border-border bg-bg-surface p-3" aria-label="Keputusan peninjauan" data-decision-bar>
      <div className="flex flex-wrap items-center gap-2">
        <h3 className="font-heading text-sm font-semibold text-text-primary">Keputusan Peninjauan</h3>
        <span className="text-[11px] text-text-secondary">{progressText}</span>
      </div>

      {state === 'blocked' && (
        <div className="rounded-lg border border-status-danger/40 bg-status-danger/10 p-2 text-xs" role="alert">
          <p className="font-semibold text-text-primary">Persetujuan diblokir: {blocking.length} poin berstatus Perlu perbaikan.</p>
          <ul className="mt-1 list-disc pl-4">
            {blocking.map((p) => <li key={p.point_id}>Poin #{p.point_id}: {p.text}</li>)}
          </ul>
        </div>
      )}
      {state === 'confirmation' && (
        <p className="text-xs text-text-secondary" role="status">
          {confirmationBarText}
        </p>
      )}

      <div className="flex flex-wrap gap-2">
        <button
          type="button"
          data-decision="approve"
          disabled={decisionBusy || approvePreparing || state === 'unavailable'}
          aria-busy={approvePreparing || undefined}
          onClick={startApprove}
          title={approveHint}
          aria-label={approveHint}
          className="flex items-center gap-1 rounded-md bg-status-success/15 px-3 py-1.5 text-xs font-semibold text-status-success disabled:opacity-40 focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand"
        >
          <Check className="h-3.5 w-3.5" /> {mode === 'quick' && quick?.nextUrl ? 'Simpan & Berikutnya' : (mode === 'quick' ? 'Selesai' : 'Setujui')}
        </button>
        <button
          type="button"
          data-decision="revisi"
          disabled={decisionBusy || approvePreparing}
          aria-label={`Minta Revisi (${revisiModel.count} permintaan)`}
          onClick={(event) => {
            if (approvePreparingRef.current || decisionBusyRef.current
              || isDecisionDialogOpen(dialogLatestRef.current)) return;
            dialogReturnRef.current = event.currentTarget;
            dialogTriggerExplicitRef.current = true;
            setDecisionError(null);
            setDialog({ type: 'revisi' });
          }}
          className="flex items-center gap-1 rounded-md border border-border bg-bg-panel px-3 py-1.5 text-xs font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand"
        >
          <Send className="h-3.5 w-3.5" /> Minta Revisi (<span data-request-count>{revisiModel.count}</span>)
        </button>
        <button
          type="button"
          data-decision="archive"
          disabled={decisionBusy || approvePreparing}
          onClick={(event) => {
            if (approvePreparingRef.current || decisionBusyRef.current
              || isDecisionDialogOpen(dialogLatestRef.current)) return;
            dialogReturnRef.current = event.currentTarget;
            dialogTriggerExplicitRef.current = true;
            setDecisionError(null);
            setDialog({ type: 'archive' });
          }}
          className="flex items-center gap-1 rounded-md border border-border bg-bg-panel px-3 py-1.5 text-xs font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand"
        >
          <Archive className="h-3.5 w-3.5" /> Arsipkan
        </button>
        <span className="text-[11px] text-text-secondary">Simpan penilaian poin bukan keputusan akhir dan tidak mengubah status entri.</span>
      </div>
    </section>
  );

  const activeStatusKey = showingOld ? 'lama' : 'baru';
  const currentFileLabel = currentDoc?.file_name || `dokumen v${currentDoc?.file_version ?? 1}`;
  const activeDocLabel = (activeKeyDoc === oldId && oldId != null ? (oldDoc?.file_name || `Versi lama v${oldDoc?.file_version ?? 1}`) : currentFileLabel);

  const headerActions = (
    <>
      <span className="annotation-room__header-status text-xs text-text-secondary" role="status" aria-live="polite" data-review-summary-text>{summaryText}</span>
      <span className="hidden text-xs text-text-secondary xl:inline">{progressText}</span>
      {flowBusy && <span className="text-xs text-text-secondary" role="status">Menyiapkan umpan balik…</span>}
    </>
  );

  const toolbar = (
    <PdfTools
      getUtils={() => (activeKeyDoc != null ? utilsRefs.current[activeKeyDoc] : null)}
      utilsReady={!!activeUtils && utilsTick >= 0}
      activeKey={activeKeyDoc}
      page={activePage}
      onPageChange={(p) => updatePageMeta(activeKeyDoc, p, activeNumPages)}
      numPages={activeNumPages}
      scale={scale}
      onScaleChange={setScale}
      areaMode={areaMode}
      onAreaModeChange={setAreaMode}
      canEdit={!showingOld}
      hasSelectableText
      searchDisabled={!activeUtils}
      extra={(
        <>
          {compare.available && compareOpen && (
            <div className="pdf-tools__group pdf-compare-tools" role="group" aria-label="Kontrol perbandingan">
              {isNarrow ? (
                <>
                  <button type="button" data-tool="show-old"
                    aria-pressed={showingOld}
                    onClick={() => { setActiveDoc(oldId); requestScroll(); }}
                    className={`annotation-room__btn ${showingOld ? 'annotation-room__btn--on' : ''}`}>Versi lama</button>
                  <button type="button" data-tool="show-new"
                    aria-pressed={!showingOld}
                    onClick={() => { setActiveDoc(entryId); requestScroll(); }}
                    className={`annotation-room__btn ${!showingOld ? 'annotation-room__btn--on' : ''}`}>Versi baru</button>
                </>
              ) : (
                <>
                  <button type="button" data-tool="toggle-old-marks"
                    aria-pressed={showOldMarks}
                    onClick={() => setShowOldMarks((v) => !v)}
                    className={`annotation-room__btn ${showOldMarks ? 'annotation-room__btn--on' : ''}`}
                    title="Tampilkan anotasi lama">Tandai lama</button>
                  <button type="button" data-tool="toggle-sync"
                    aria-pressed={syncOn}
                    onClick={sync.toggleSync}
                    className={`annotation-room__btn ${syncOn ? 'annotation-room__btn--on' : ''}`}
                    title="Gulir sinkron dua arah">Sinkron</button>
                  <span className="pdf-tools__total" aria-live="off">
                    Hal. {pageA} ↔ {pageB}
                  </span>
                  {sync.pageLock ? (
                    <>
                      <span className="pdf-tools__total" data-lock-label title="Halaman terkunci">
                        Terkunci: {sync.pageLock.aPage} ↔ {sync.pageLock.bPage}{sync.lockLoose ? ' · longgar' : ''}
                      </span>
                      <button type="button" data-tool="unlock-pair" onClick={sync.unlock}
                        className="annotation-room__btn">Buka</button>
                    </>
                  ) : (
                    <>
                      <button type="button" data-tool="lock-current"
                        onClick={() => sync.lockCurrent(pageA, pageB)}
                        className="annotation-room__btn"
                        title="Kunci pasangan halaman yang tampil">Kunci pasangan ini</button>
                      <input
                        value={lockInputA}
                        onChange={(e) => setLockInputA(e.target.value.replace(/[^0-9]/g, '').slice(0, 4))}
                        onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); lockManual(); } }}
                        aria-label="Halaman baru"
                        placeholder={String(pageA)}
                        inputMode="numeric"
                        className="pdf-tools__num"
                        data-tool="pair-new"
                      />
                      <span className="pdf-tools__total">↔</span>
                      <input
                        value={lockInputB}
                        onChange={(e) => setLockInputB(e.target.value.replace(/[^0-9]/g, '').slice(0, 4))}
                        onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); lockManual(); } }}
                        aria-label="Halaman lama"
                        placeholder={String(pageB)}
                        inputMode="numeric"
                        className="pdf-tools__num"
                        data-tool="pair-old"
                      />
                      <button type="button" data-tool="lock-manual"
                        onClick={lockManual}
                        className="annotation-room__btn">Kunci</button>
                    </>
                  )}
                </>
              )}
            </div>
          )}
        </>
      )}
    />
  );

  function lockManual() {
    const a = lockInputA ? Number(lockInputA) : pageA;
    const b = lockInputB ? Number(lockInputB) : pageB;
    const maxA = pageMeta[Number(entryId)]?.numPages || 0;
    const maxB = oldId != null ? (pageMeta[oldId]?.numPages || 0) : 0;
    if (!Number.isInteger(a) || a < 1 || (maxA > 0 && a > maxA) || !Number.isInteger(b) || b < 1 || (maxB > 0 && b > maxB)) {
      setDecisionError(`Nomor halaman tidak valid. Baru: 1–${maxA || '?'} · Lama: 1–${maxB || '?'}`);
      return;
    }
    sync.lockManual(a, b);
    setLockInputA('');
    setLockInputB('');
  }

  const banners = (
    <>
      {draftConflict && (
        <div data-draft-conflict-banner role="status"
          className="flex min-w-0 flex-wrap items-center justify-between gap-2 rounded-lg border border-status-pending/40 bg-status-pending/10 px-3 py-2 text-xs text-text-primary">
          <span className="min-w-0 flex-1 break-words">
            Draf pesan revisi belum tersimpan karena berubah di tab atau perangkat lain.
          </span>
          {annotationDirty && (
            <p data-draft-conflict-hold role="alert"
              className="w-full text-xs font-semibold text-status-danger">
              Simpan atau batalkan komentar anotasi yang sedang ditulis dulu.
            </p>
          )}
          <button type="button" data-draft-conflict-open onClick={openDraftConflictFromRoom}
            className="min-h-9 shrink-0 rounded-md bg-brand px-2.5 py-1 text-xs font-semibold text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">
            Lihat draf
          </button>
        </div>
      )}
      {(decisionError) && (
        <div role="alert" className="rounded-lg border border-status-danger/40 bg-status-danger/10 px-3 py-2 text-xs text-status-danger" data-decision-error>
          {decisionError}
        </div>
      )}
      {reloadNote && (
        <div role="alert" className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-status-pending/40 bg-status-pending/10 px-3 py-2 text-xs">
          <span className="flex items-center gap-1.5"><AlertTriangle className="h-3.5 w-3.5" /> {reloadNote}</span>
          <button type="button" onClick={() => window.location.reload()} className="rounded-md bg-brand px-2.5 py-1 font-semibold text-text-primary">Muat ulang halaman</button>
        </div>
      )}
      {!compare.available && (entry.parent_entry_id != null || entry.jenis === 'revisi' || documents.length > 1) && (
        <p className="text-[11px] text-text-secondary">{compare.reason}</p>
      )}
      {locationNotice && (
        <p role="status" data-location-notice className="rounded-lg border border-status-pending/40 bg-status-pending/10 px-3 py-2 text-xs text-text-primary">
          {locationNotice}
        </p>
      )}
      {projectionNotice && (
        <div role="status" data-projection-notice className="rounded-lg border border-border bg-bg-panel px-3 py-2 text-xs text-text-secondary">
          {projectionNotice}
        </div>
      )}
      {pointFlowNotice}
      {!pendingAnnotation && annotationBusy && (
        <p className="text-[11px] text-text-secondary" role="status">Menyimpan anotasi…</p>
      )}
    </>
  );

  const commentPinItems = useMemo(() => annotations.map(({ id, page, x1, y1, x2, y2 }) => ({
    id, page, x1, y1, x2, y2,
  })), [annotations]);
  const openCommentPin = useCallback((item) => {
    const ann = annotations.find((a) => Number(a.id) === Number(item.id));
    if (ann) selectAnnotation(ann);
  }, [annotations, selectAnnotation]);
  useMarkerPins({
    scopeSelector: `[data-pane-doc="${Number(entryId)}"]`,
    items: commentPinItems,
    onOpen: openCommentPin,
  });

  const oldPinItems = useMemo(() => points
    .filter((pt) => pt && pt.point_id != null && pt.page_number != null && pt.location && pt.location_available !== false)
    .map((pt) => ({
      id: pt.point_id,
      page: Number(pt.page_number),
      x1: pt.location.x1, y1: pt.location.y1, x2: pt.location.x2, y2: pt.location.y2,
      point: pt,
    })), [points]);
  const openOldPin = useCallback((item) => selectPoint(item.point), [selectPoint]);
  const oldPinLabel = useCallback((item) => item.id, []);
  useMarkerPins({
    scopeSelector: oldDoc && compare.available ? `[data-pane-doc="${Number(oldId)}"]` : null,
    items: oldPinItems,
    onOpen: openOldPin,
    labelFor: oldPinLabel,
  });

  const activeAnnotationId = useMemo(() => activeAnnotationIdFor(activeKey, points), [activeKey, points]);
  const unrespondedCount = useMemo(() => annotations.filter((a) => (
    a.isDosen && a.resolutionStatus === 'open' && !a.reply && !(Array.isArray(a.replies) && a.replies.length > 0)
  )).length, [annotations]);
  const sidebarNoteDrafts = useMemo(() => {
    const hasLocked = lockedNotes.length > 0;
    const preservedKeys = Object.keys(preservedReplyDrafts);
    if (!hasLocked && !preservedKeys.length) return noteDrafts;
    return {
      ...noteDrafts,
      get: (id) => {
        const entry = noteDrafts.get(id);
        const key = String(id);
        if (hasLocked && isNoteLocked(lockedNotes, id)) return draftEntryForLockedNote(entry, true);
        if (!entry.replying && Object.prototype.hasOwnProperty.call(preservedReplyDrafts, key)) {
          return { ...entry, replyText: preservedReplyDrafts[key] };
        }
        return entry;
      },
      startReply: (id) => {
        const key = String(id);
        if (Object.prototype.hasOwnProperty.call(preservedReplyDrafts, key)) {
          const text = preservedReplyDrafts[key];
          takePreservedReplyDraft(id);
          noteDrafts.setReply(id, text);
          return;
        }
        noteDrafts.startReply(id);
      },
      hasUnsaved: noteDrafts.hasUnsaved || preservedKeys.length > 0,
    };
  }, [noteDrafts, lockedNotes, preservedReplyDrafts, takePreservedReplyDraft]);

  const commentsErrorBlock = commentsError ? (
    <div role="alert" className="rounded-lg border border-status-danger/40 bg-status-danger/10 p-3 text-xs text-status-danger">
      <p className="font-semibold">Gagal memuat catatan.</p>
      <p className="mt-1 break-words text-text-secondary">
        {commentsError === 'Gagal memuat catatan.' ? 'Periksa koneksi lalu coba lagi.' : commentsError}
      </p>
      <button
        type="button"
        data-tool="retry-comments"
        onClick={() => loadComments()}
        className="mt-2 rounded-md bg-brand px-2.5 py-1 text-xs font-semibold text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand"
      >
        Coba lagi
      </button>
    </div>
  ) : null;

  const notesPanel = (
    <div className="space-y-2" data-review-notes>
      {commentsErrorBlock}
      {commentActionError && (
        <div role="alert" className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-status-danger/40 bg-status-danger/10 p-2 text-xs text-status-danger" data-comment-action-error>
          <span>{commentActionError}</span>
          {lockedNotes.length > 0 && (
            <button
              type="button"
              data-tool="reload-locked-notes"
              onClick={() => loadComments()}
              className="rounded-md bg-brand px-2.5 py-1 text-xs font-semibold text-white"
            >
              Muat ulang catatan
            </button>
          )}
        </div>
      )}
      {commentsLoading && annotations.length === 0 && !commentsError && (
        <p role="status" className="rounded-lg border border-dashed border-border bg-bg-panel p-3 text-xs text-text-secondary">
          Memuat catatan…
        </p>
      )}
      {(!commentsLoading || annotations.length > 0) && !(commentsError && annotations.length === 0) && (
        <AnnotationSidebar
          annotations={annotations}
          scrolledId={activeAnnotationId}
          canReview={canReviewNotes}
          canReply={canReplyNotes}
          canDiscuss={canReplyNotes}
          currentUserId={config.viewerId}
          unrespondedCount={unrespondedCount}
          onOpen={selectAnnotation}
          onReply={replyAnnotation}
          onToggleResolve={toggleResolveAnnotation}
          onDelete={requestDeleteAnnotation}
          onEdit={() => false}
          onBuildFeedback={buildFeedbackFlow}
          buildFeedbackUrl={null}
          permissions={notePermissions}
          cardProps={(a) => (isNoteLocked(lockedNotes, a?.id) ? { 'data-note-locked': '1' } : {})}
          renderCardExtra={(a) => {
            const locked = lockedNotes.length > 0 && isNoteLocked(lockedNotes, a?.id);
            const stateInfo = annotationNoteState(a, {
              review,
              points,
              viewerId: config.viewerId,
              entry,
              canReview: canReviewNotes,
            });
            if (!locked && !stateInfo) return null;
            const stateBusy = noteStateBusyId != null && String(noteStateBusyId) === String(a?.id);
            return (
              <>
                {locked && (
                  <div className="flex flex-wrap items-center gap-2 text-[11px] text-status-danger" data-note-lock={a.id}>
                    <span>{LOCKED_NOTE_MESSAGE}</span>
                    <button
                      type="button"
                      data-tool="reload-locked-note"
                      onClick={() => loadComments()}
                      className="rounded-md bg-brand px-2.5 py-1 text-xs font-semibold text-white"
                    >
                      Muat ulang catatan
                    </button>
                  </div>
                )}
                {stateInfo && (
                  <div className="flex flex-wrap items-center gap-2 text-[11px]" data-note-state-for={a.id}>
                    <button
                      type="button"
                      data-note-state-toggle={stateInfo.state}
                      data-note-state-label={stateInfo.label}
                      disabled={locked || stateBusy}
                      aria-label={`Keadaan catatan: ${stateInfo.label}. Klik untuk menukar menjadi ${stateInfo.targetLabel}.`}
                      onClick={() => toggleAnnotationNoteState(a, stateInfo.targetState)}
                      className="min-h-8 inline-flex flex-wrap items-center gap-1 rounded-md border border-border bg-bg-panel px-2 py-1 text-left font-semibold text-text-primary disabled:opacity-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand"
                    >
                      <span data-note-state={stateInfo.state}>{stateInfo.label}</span>
                      <span className="font-normal text-text-secondary">
                        · {stateBusy ? 'Menyimpan…' : `Tukar ke: ${stateInfo.targetLabel}`}
                      </span>
                    </button>
                  </div>
                )}
              </>
            );
          }}
          emptyHint="Belum ada catatan anotasi pada entri ini."
          noteDrafts={sidebarNoteDrafts}
          busy={noteBusy}
        />
      )}
    </div>
  );
  const panelTabs = shellTabs('dosen', { catatanCount: annotations.length, secondCount: points.length }).map((tab) => ({
    ...tab,
    content: tab.id === 'catatan' ? notesPanel : pointPanel,
  }));
  const primarySpec = resolvePrimaryAction({ role: 'dosen', hasFeedback: !!(urls.feedbackSources && urls.feedbackDraft) });
  const primaryAction = primarySpec ? {
    ...primarySpec,
    label: flowBusy ? 'Menyiapkan…' : 'Susun umpan balik',
    icon: <FileText className="h-4 w-4" aria-hidden="true" />,
    disabled: flowBusy,
    onClick: buildFeedbackFlow,
  } : null;
  const backLabel = 'Kembali ke peninjauan';

  const roomContent = (
    <>
      {comparePaneVisible ? (
        <div className={`min-h-0 flex-1 grid gap-2 overflow-hidden ${isNarrow ? 'grid-cols-1' : 'grid-cols-2'}`} data-compare-mode={isNarrow ? 'single' : 'dual'}>
          {(!isNarrow || showingOld) && (
            <div className="flex min-h-0 min-w-0 flex-col">
              <p className="mb-1 text-[11px] font-semibold text-text-secondary">Versi lama (hanya baca) · {oldDoc?.file_name || `berkas v${oldDoc?.file_version ?? 1}`}</p>
              <PdfPane
                docKey={oldId}
                url={oldDoc.has_file ? oldDoc.pdf_url : null}
                highlights={showOldMarks ? oldHighlights.highlights : []}
                metaById={showOldMarks ? oldHighlights.metaById : {}}
                readOnly
                areaMode={false}
                utilsRefs={utilsRefs}
                paneRefs={paneRefs}
                scale={scale}
                onScaleChange={setScale}
                onPageChange={updatePageMeta}
                onUtilsReady={onUtilsReady}
                onOpenHighlight={openHighlightMeta}
                leftOpen={leftOpen}
                onLeftOpenChange={setLeftOpen}
                isNarrow={isNarrow}
                activePane={activeKeyDoc === oldId}
              />
            </div>
          )}
          {(!isNarrow || !showingOld) && (
            <div className="flex min-h-0 min-w-0 flex-col">
              <p className="mb-1 text-[11px] font-semibold text-text-secondary">Versi baru · {currentDoc?.file_name || `berkas v${currentDoc?.file_version ?? 1}`}</p>
              <PdfPane
                docKey={Number(entryId)}
                url={currentDoc?.has_file ? currentDoc.pdf_url : null}
                highlights={currentHighlights.highlights}
                metaById={currentHighlights.metaById}
                readOnly={false}
                areaMode={areaMode}
                utilsRefs={utilsRefs}
                paneRefs={paneRefs}
                scale={scale}
                onScaleChange={setScale}
                onPageChange={updatePageMeta}
                onUtilsReady={onUtilsReady}
                onOpenHighlight={openHighlightMeta}
                leftOpen={leftOpen}
                onLeftOpenChange={setLeftOpen}
                isNarrow={isNarrow}
                activePane={activeKeyDoc === Number(entryId)}
                selectionTip={selectionTip}
              />
            </div>
          )}
        </div>
      ) : (
        <div className="flex min-h-0 flex-1 flex-col" data-single-mode>
          {showingOld && (
            <p className="mb-1 text-[11px] text-text-secondary">Versi lama · hanya baca</p>
          )}
          <PdfPane
            docKey={showingOld ? oldId : Number(entryId)}
            url={showingOld ? (oldDoc.has_file ? oldDoc.pdf_url : null) : (currentDoc?.has_file ? currentDoc.pdf_url : null)}
            highlights={showingOld ? (showOldMarks ? oldHighlights.highlights : []) : currentHighlights.highlights}
            metaById={showingOld ? (showOldMarks ? oldHighlights.metaById : {}) : currentHighlights.metaById}
            readOnly={showingOld}
            areaMode={showingOld ? false : areaMode}
            utilsRefs={utilsRefs}
            paneRefs={paneRefs}
            scale={scale}
            onScaleChange={setScale}
            onPageChange={updatePageMeta}
            onUtilsReady={onUtilsReady}
            onOpenHighlight={openHighlightMeta}
            leftOpen={leftOpen}
            onLeftOpenChange={setLeftOpen}
            isNarrow={isNarrow}
            activePane={activeKeyDoc === (showingOld ? oldId : Number(entryId))}
            selectionTip={showingOld ? null : selectionTip}
          />
        </div>
      )}

      {activeTargets && comparePaneVisible && (
        <div className="shrink-0 rounded-lg border border-border bg-bg-panel p-2 text-[11px] text-text-secondary" role="status">
          <p className="font-semibold text-text-primary">Arah tiap versi untuk poin aktif</p>
          <p>Versi lama: {activeTargets.old.available ? `Hal. ${activeTargets.old.page ?? '—'} · v${activeTargets.old.doc?.file_version ?? '—'}` : `tidak tersedia — ${activeTargets.old.reason} · teks tersimpan: ${activeTargets.old.text}`}</p>
          <p>Versi baru: {activeTargets.new.available ? `Hal. ${activeTargets.new.page ?? '—'} · v${activeTargets.new.doc?.file_version ?? '—'}` : `belum tersedia — ${activeTargets.new.reason} · teks tersimpan: ${activeTargets.new.text}`}</p>
        </div>
      )}
    </>
  );

  const feedbackPicker = (
    <FeedbackPicker
      open={feedbackPickerOpen}
      onClose={() => setFeedbackPickerOpen(false)}
      optionsUrl={urls.feedbackSources}
      draftUrl={urls.feedbackDraft}
      resolveUrl={urls.commentResolve}
      replyUrl={urls.commentReply}
      csrf={csrf}
      currentDraft={revisiMessage}
      onAppended={onFeedbackAppended}
      onNotesChanged={loadComments}
      viewerId={config.viewerId}
      onDraftVersion={onDraftVersion}
      onBeginRequest={beginDraftRequest}
      onEndRequest={endDraftRequest}
    />
  );

  const deleteNoteDialog = dialog?.type === 'delete-note' ? (
    <div className="fixed inset-0 z-[95] flex items-center justify-center bg-black/50 p-2" role="dialog" aria-modal="true" aria-label="Hapus catatan" data-room-overlay>
      <div ref={dialogRef} tabIndex={-1} className="flex max-h-[90vh] w-full max-w-lg flex-col gap-2 overflow-y-auto rounded-xl border border-border bg-bg-surface p-4 shadow-xl">
        <h3 className="font-heading text-base font-semibold text-text-primary">Hapus Catatan</h3>
        <p className="text-sm text-text-secondary">
          Catatan berikut akan dihapus dari PDF dan tidak dapat dikembalikan.
        </p>
        <p className="break-words [overflow-wrap:anywhere] whitespace-pre-wrap rounded-md border border-border bg-bg-panel p-2 text-sm text-text-primary">
          {dialog.text || 'Tanpa teks tersimpan.'}
        </p>
        <div className="flex flex-wrap gap-2">
          <button type="button" data-cancel-delete-note onClick={() => setDialog(null)}
            className="rounded-md bg-bg-panel px-3 py-1.5 text-xs font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">
            Batal
          </button>
          <button type="button" data-confirm-delete-note onClick={confirmDeleteAnnotation}
            className="rounded-md bg-status-danger/15 px-3 py-1.5 text-xs font-semibold text-status-danger focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">
            Hapus catatan
          </button>
        </div>
      </div>
    </div>
  ) : null;

  const menuItems = viewMenuItems({
    leftOpen,
    onToggleOutline: () => setLeftOpen((v) => !v),
    spreadOn,
    onToggleSpread: () => { if (!spreadOn) setCompareOpen(false); setSpreadOn((v) => !v); },
    isMobile: isNarrow,
    spreadDisabled: comparePaneVisible,
    spreadDisabledTitle: 'Matikan mode banding dulu untuk memakai dua halaman',
  });
  const confirmDialogNotes = dialog?.type === 'confirm' && Array.isArray(dialog.noteRequests)
    ? dialog.noteRequests
    : [];
  const confirmDialogPendingCount = dialog?.type === 'confirm'
    ? Number(dialog.count ?? dialog.pendingIds?.length ?? 0)
    : 0;

  return (
    <>
      {roomOpen ? (
        <AnnotationRoom
          variant="dosen"
          title={mode === 'quick' ? 'Quick Review' : (entry.jenis === 'revisi' ? 'Revisi' : 'Logbook')}
          subtitle={(compareOpen && compare.available)
            ? 'Bandingkan versi · lama ↔ baru'
            : `${mode === 'quick' ? 'Quick Review' : (entry.jenis === 'revisi' ? 'Revisi' : 'Logbook')} · ${showingOld ? 'versi lama · hanya baca' : 'versi aktif'}`}
          version={showingOld
            ? `Versi ${oldDoc?.file_version ?? 1} · versi lama`
            : `Versi ${currentDoc?.file_version ?? entry.file_version ?? 1}${compareOpen && compare.available ? ' · bandingkan' : ''}`}
          fileName={activeDocLabel}
          onBack={closeRoom}
          backLabel={backLabel}
          primaryAction={primaryAction}
          headerActions={headerActions}
          banners={banners}
          panelTitle="Catatan"
          panelCount={annotations.length}
          panelTabs={panelTabs}
          defaultPanelTab="second"
          panelOpen={panelOpen}
          onPanelOpenChange={setPanelOpen}
          compare={compare.available ? {
            available: true,
            active: compareOpen,
            label: 'Bandingkan dengan versi lama',
            onToggle: () => {
              const next = !compareOpen;
              setCompareOpen(next);
              if (!next) setActiveDoc(entryId);
              requestScroll();
            },
          } : null}
          shortcuts={shortcutsFor('dosen')}
          download={urls.burn ? { href: String(urls.burn).replace('__TYPE__', 'draft'), label: 'Unduh PDF bertanda' } : null}
          menuItems={menuItems}
          toolbar={toolbar}
          overlay={<>{feedbackPicker}{deleteNoteDialog}</>}
        >
          {roomContent}
        </AnnotationRoom>
      ) : (
        <div className="space-y-3" data-review-workspace data-mode={mode}>
          <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-bg-surface p-4" data-room-closed>
            <div className="min-w-0">
              <h3 className="font-heading text-sm font-semibold text-text-primary">{mode === 'quick' ? 'Ruang anotasi PDF ditutup' : 'Dokumen PDF'}</h3>
              <p className="mt-1 text-xs text-text-secondary" data-review-summary-text>{summaryText} · {progressText}</p>
              <p className="mt-1 text-[11px] text-text-secondary">Tidak ada penilaian, draf, atau keputusan yang dikirim karena membuka/menutup ruang.</p>
            </div>
            <button
              ref={reopenRef}
              type="button"
              disabled={decisionBusy || approvePreparing}
              onClick={() => {
                if (approvePreparingRef.current || decisionBusyRef.current
                  || isDecisionDialogOpen(dialogLatestRef.current)) return;
                setRoomOpen(true);
                if (activeKey) requestScroll();
              }}
              className="rounded-lg bg-brand px-3 py-2 text-sm font-semibold text-text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand"
            >
              Buka Ruang Anotasi
            </button>
          </div>

          {reloadNote && (
            <div role="alert" className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-status-pending/40 bg-status-pending/10 px-3 py-2 text-xs">
              <span className="flex items-center gap-1.5"><AlertTriangle className="h-3.5 w-3.5" /> {reloadNote}</span>
              <button type="button" onClick={() => window.location.reload()} className="rounded-md bg-brand px-2.5 py-1 font-semibold text-text-primary">Muat ulang halaman</button>
            </div>
          )}

          {projectionNotice && (
            <div role="status" data-projection-notice className="rounded-lg border border-border bg-bg-panel px-3 py-2 text-xs text-text-secondary">
              {projectionNotice}
            </div>
          )}

          {decisionError && (
            <div role="alert" className="rounded-lg border border-status-danger/40 bg-status-danger/10 px-3 py-2 text-xs text-status-danger" data-decision-error>
              {decisionError}
            </div>
          )}

          {commentsErrorBlock}

          {decisionBar}
        </div>
      )}

      {/* Dialog konfirmasi / blokir / revisi / arsip */}
      {dialog && dialog.type !== 'delete-note' && (
        <div className="fixed inset-0 z-[95] flex items-center justify-center bg-black/50 p-2" role="dialog" aria-modal="true"
          aria-label={dialog.type === 'blocked' ? 'Persetujuan diblokir' : dialog.type === 'confirm' ? 'Konfirmasi persetujuan' : dialog.type === 'revisi' ? 'Minta revisi' : dialog.type === 'unsaved' ? 'Draf penilaian belum disimpan' : dialog.type === 'leave' ? 'Draf belum tersimpan' : dialog.type === 'delete-note' ? 'Hapus catatan' : 'Arsipkan entri'}>
          <div ref={dialogRef} tabIndex={-1} className="flex max-h-[90vh] w-full max-w-lg flex-col gap-2 overflow-y-auto rounded-xl border border-border bg-bg-surface p-4 shadow-xl">
            {dialog.type === 'leave' && (
              <>
                <h3 className="font-heading text-base font-semibold text-text-primary">Draf Belum Tersimpan</h3>
                <p className="text-sm text-text-secondary">
                  Ada perubahan yang belum disimpan dan akan hilang bila Anda meninggalkan item ini menuju {dialog.target?.label ? <strong>{dialog.target.label}</strong> : 'tujuan tersebut'}.
                </p>
                <ul className="list-disc pl-5 text-xs text-text-secondary">
                  {guardReasons.map((reason) => (
                    <li key={reason.type}>
                      {reason.type === 'assessment' && `${reason.count} draf penilaian poin belum disimpan`}
                      {reason.type === 'new_point' && 'Poin baru dari anotasi belum disimpan'}
                      {reason.type === 'revisi_message' && 'Pesan revisi yang diubah belum disimpan sebagai draf'}
                      {reason.type === 'archive_reason' && 'Alasan arsip yang diubah belum disimpan sebagai draf'}
                    </li>
                  ))}
                </ul>
                <p className="text-xs text-text-secondary">Pilih <strong>Batal</strong> untuk kembali mengedit tanpa kehilangan isi, atau <strong>Lanjut tanpa menyimpan</strong> untuk pindah tanpa mengirim/menyimpan apa pun.</p>
                <div className="flex flex-wrap gap-2">
                  <button type="button" autoFocus data-leave-cancel disabled={decisionBusy}
                    onClick={() => { if (decisionBusyRef.current) return; setDialog(null); setNavIntent(null); }}
                    className="rounded-md bg-brand px-3 py-1.5 text-xs font-semibold text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50">Batal, kembali mengedit</button>
                  <button type="button" data-leave-continue onClick={leaveWithoutSaving}
                    className="rounded-md bg-status-danger/15 px-3 py-1.5 text-xs font-semibold text-status-danger focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">Lanjut tanpa menyimpan</button>
                </div>
              </>
            )}

            {dialog.type === 'unsaved' && (
              <>
                <h3 className="font-heading text-base font-semibold text-text-primary">Draf Penilaian Belum Disimpan</h3>
                <p className="text-sm text-text-secondary">
                  Ada {Number(dialog.count ?? dialog.pointIds?.length ?? 0)} draf penilaian poin yang belum disimpan (belum ditekan Simpan penilaian).
                  Bila Anda lanjutkan keputusan ini, draf tersebut tidak ikut terkirim dan dapat hilang setelah halaman dimuat ulang.
                </p>
                <ul className="list-disc pl-5 text-xs text-text-secondary">
                  {(dialog.pointIds || []).map((id) => {
                    const p = points.find((x) => Number(x.point_id) === Number(id));
                    return <li key={id}>Poin #{id}{p?.text ? `: ${p.text}` : ''}</li>;
                  })}
                </ul>
                <div className="flex flex-wrap gap-2">
                  <button type="button" data-unsaved-cancel disabled={decisionBusy}
                    onClick={() => { if (decisionBusyRef.current) return; setDialog(null); }}
                    className="rounded-md bg-bg-panel px-3 py-1.5 text-xs font-semibold disabled:opacity-50">Batal</button>
                  <button type="button" data-unsaved-continue onClick={continueWithoutSaving}
                    className="rounded-md bg-status-danger/15 px-3 py-1.5 text-xs font-semibold text-status-danger">Tetap lanjutkan tanpa menyimpan</button>
                </div>
              </>
            )}

            {dialog.type === 'blocked' && (
              <>
                <h3 className="font-heading text-base font-semibold text-text-primary">Persetujuan Diblokir</h3>
                <p className="text-sm text-text-secondary">
                  Masih ada {Math.max(dialog.blockingIds?.length || 0, review?.blocked || 0)} poin berstatus Perlu perbaikan pada putaran aktif.
                </p>
                <ul className="list-disc pl-5 text-xs text-text-secondary">
                  {(dialog.blockingIds || []).map((id) => {
                    const p = points.find((x) => Number(x.point_id) === Number(id));
                    return <li key={id}>Poin #{id}{p?.text ? `: ${p.text}` : ''}</li>;
                  })}
                </ul>
                <div className="flex flex-wrap gap-2">
                  <button type="button" onClick={() => { setDialog(null); const first = (dialog.blockingIds || [])[0]; const p = points.find((x) => Number(x.point_id) === Number(first)); if (p) selectPoint(p); }}
                    className="whitespace-nowrap rounded-md bg-brand px-3 py-1.5 text-xs font-semibold text-white">Tinjau ulang poin</button>
                  <button type="button" onClick={() => {
                    const revisiTrigger = document.querySelector('[data-decision="revisi"]');
                    dialogReturnRef.current = revisiTrigger instanceof HTMLElement ? revisiTrigger : null;
                    dialogTriggerExplicitRef.current = revisiTrigger instanceof HTMLElement;
                    setDialog({ type: 'revisi' });
                  }}
                    className="whitespace-nowrap rounded-md bg-bg-panel px-3 py-1.5 text-xs font-semibold">Minta Revisi ({revisiModel.count})</button>
                  <button type="button" disabled={decisionBusy}
                    onClick={() => { if (decisionBusyRef.current) return; setDialog(null); }}
                    className="whitespace-nowrap rounded-md bg-bg-panel px-3 py-1.5 text-xs font-semibold disabled:opacity-50">Tutup</button>
                </div>
              </>
            )}

            {dialog.type === 'confirm' && (
              <>
                <h3 className="font-heading text-base font-semibold text-text-primary">Konfirmasi Persetujuan</h3>
                {confirmDialogPendingCount > 0 && (
                  <p className="text-sm text-text-secondary">
                    Masih ada {confirmDialogPendingCount} poin belum ditinjau atau ditunda.
                    Menyetujui sekarang berarti poin tersebut <strong>tidak</strong> ditandai diterima satu per satu.
                  </p>
                )}
                {(dialog.pendingIds || []).length > 0 && (
                  <ul className="list-disc pl-5 text-xs text-text-secondary">
                    {(dialog.pendingIds || []).map((id) => {
                      const p = points.find((x) => Number(x.point_id) === Number(id));
                      return <li key={id}>Poin #{id}{p?.text ? `: ${p.text}` : ''}</li>;
                    })}
                  </ul>
                )}
                {confirmDialogNotes.length > 0 && (
                  <>
                    <p className="text-sm text-text-secondary" data-confirm-notes>
                      Ada <strong>{confirmDialogNotes.length}</strong> catatan yang belum pernah dikirim ke mahasiswa dan akan ditutup bila Anda menyetujui entri ini.
                    </p>
                    <ul className="list-disc pl-5 text-xs text-text-secondary">
                      {confirmDialogNotes.map((note, idx) => (
                        <li key={note.comment_id ?? idx}>
                          Hal. {note.page_number != null ? note.page_number : '—'} — {note.text || 'Tanpa teks'}
                        </li>
                      ))}
                    </ul>
                  </>
                )}
                <label htmlFor="approve-feedback" className="text-xs text-text-secondary">Pesan untuk mahasiswa (opsional)</label>
                <textarea id="approve-feedback" rows={2} maxLength={5000} value={approveFeedback}
                  onChange={(e) => setApproveFeedback(e.target.value)}
                  className="w-full rounded-md border border-border bg-bg-panel px-2 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand" />
                <div className="flex flex-wrap gap-2">
                  {confirmDialogNotes.length > 0 ? (
                    <>
                      <button type="button" data-confirm-back disabled={decisionBusy}
                        onClick={() => { if (decisionBusyRef.current) return; setDialog(null); }}
                        className="rounded-md bg-bg-panel px-3 py-1.5 text-xs font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand disabled:opacity-50">
                        Kembali
                      </button>
                      <button type="button" data-confirm-approve disabled={decisionBusy} onClick={confirmApprove}
                        className="rounded-md bg-status-success px-3 py-1.5 text-xs font-semibold text-white disabled:opacity-50">
                        Tetap setujui
                      </button>
                    </>
                  ) : (
                    <>
                      <button type="button" data-confirm-approve disabled={decisionBusy} onClick={confirmApprove}
                        className="rounded-md bg-status-success px-3 py-1.5 text-xs font-semibold text-white disabled:opacity-50">
                        Ya, setujui tanpa meninjau {confirmDialogPendingCount} poin
                      </button>
                      <button type="button" disabled={decisionBusy}
                        onClick={() => { if (decisionBusyRef.current) return; setDialog(null); }}
                        className="rounded-md bg-bg-panel px-3 py-1.5 text-xs font-semibold disabled:opacity-50">Batal</button>
                    </>
                  )}
                </div>
              </>
            )}

            {dialog.type === 'revisi' && (
              <>
                <h3 className="font-heading text-base font-semibold text-text-primary">Minta Revisi</h3>
                <div className="rounded-lg border border-border bg-bg-panel p-2.5 text-xs" data-revisi-request-summary>
                  <p className="font-semibold text-text-primary">
                    Permintaan yang akan dikirim: <span data-revisi-request-count>{revisiModel.count}</span>
                  </p>
                  {revisiModel.items.length > 0 ? (
                    <ul className="mt-1 list-disc pl-4 text-text-secondary">
                      {revisiModel.items.map((item, idx) => (
                        <li key={item.key ?? idx} data-revisi-request-item>
                          Hal. {item.page_number != null ? item.page_number : '—'} — {item.text || 'Tanpa teks'}
                        </li>
                      ))}
                    </ul>
                  ) : (
                    <p className="mt-1 text-text-secondary" data-revisi-empty>
                      {revisiModel.zero
                        ? revisiModel.explanation
                        : 'Permintaan berasal dari penilaian poin Anda.'}
                    </p>
                  )}
                </div>
                <p className="text-xs text-text-secondary">
                  Hanya poin berstatus Perlu perbaikan/Catatan milik Anda yang diterbitkan ({revisionableCount} poin ditandai); bila kosong, pesan umum dikirim ke mahasiswa.
                </p>
                <label htmlFor="revisi-message" className="text-xs text-text-secondary">Pesan untuk mahasiswa (wajib, min. 20 huruf)</label>
                <textarea id="revisi-message" rows={4} maxLength={5000} value={revisiMessage}
                  onChange={(e) => { revisiMessageRef.current = e.target.value; setRevisiMessage(e.target.value); }}
                  className="w-full rounded-md border border-border bg-bg-panel px-2 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand" />
                <div className="flex flex-wrap gap-1.5">
                  <button type="button" data-compose-revisi
                    onClick={() => {
                      const composed = composeRevisiSummary(points);
                      if (composed) setRevisiMessage(composed);
                    }}
                    className="rounded-md bg-bg-panel px-2.5 py-1 text-xs font-semibold">
                    Susun dari poin aktif
                  </button>
                  <button type="button" onClick={() => saveDraft()} aria-disabled={draftRequestBusy}
                    className={`flex items-center gap-1 rounded-md bg-bg-panel px-2.5 py-1 text-xs font-semibold ${draftRequestBusy ? 'opacity-50' : ''}`}>
                    <Save className="h-3 w-3" /> Simpan Draf
                  </button>
                  <button type="button" onClick={() => discardDraft()} aria-disabled={draftRequestBusy}
                    className={`flex items-center gap-1 rounded-md bg-status-danger/10 px-2.5 py-1 text-xs font-semibold text-status-danger ${draftRequestBusy ? 'opacity-50' : ''}`}>
                    <Trash2 className="h-3 w-3" /> Buang Draf
                  </button>
                  <span className="text-[11px] text-text-secondary" role="status">{draftStatus}</span>
                </div>
                {draftConflict && (
                  <div data-draft-conflict role="group" aria-labelledby="draft-conflict-title"
                    className="space-y-2 rounded-lg border border-status-pending/50 bg-status-pending/10 p-2.5 text-xs">
                    <p id="draft-conflict-title" role="alert" className="font-semibold text-text-primary">Draf ini sudah diubah di tab atau perangkat lain.</p>
                    {draftConflict.exists === false ? (
                      <p className="text-text-secondary">Draf di tab lain sudah dibuang.</p>
                    ) : (
                      <div data-draft-conflict-text tabIndex={0} aria-label="Isi draf terbaru di server"
                        className="max-h-40 overflow-y-auto whitespace-pre-wrap break-words rounded-md border border-border bg-bg-panel p-2 text-text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">
                        {draftConflict.feedback_dosen}
                      </div>
                    )}
                    {shouldShowConflictArchive(draftConflict, archiveReason) && (
                      <div data-draft-conflict-archive className="space-y-1">
                        <p className="text-text-secondary">
                          Alasan arsip di server:{draftConflict.archive_reason === '' ? ' (kosong)' : ''}
                        </p>
                        {draftConflict.archive_reason !== '' && (
                          <div tabIndex={0} aria-label="Alasan arsip di server"
                            className="max-h-24 overflow-y-auto whitespace-pre-wrap break-words rounded-md border border-border bg-bg-panel p-2 text-text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">
                            {draftConflict.archive_reason}
                          </div>
                        )}
                      </div>
                    )}
                    <div className="flex flex-wrap gap-1.5">
                      <button type="button" data-draft-use-server aria-disabled={draftRequestBusy} onClick={useServerDraft}
                        className={`min-h-9 rounded-md bg-brand px-2.5 py-1 text-xs font-semibold text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand ${draftRequestBusy ? 'opacity-50' : ''}`}>
                        Pakai draf terbaru
                      </button>
                      <button type="button" data-draft-overwrite aria-disabled={draftRequestBusy} onClick={overwriteWithLocalDraft}
                        className={`min-h-9 rounded-md bg-bg-panel px-2.5 py-1 text-xs font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand ${draftRequestBusy ? 'opacity-50' : ''}`}>
                        Timpa dengan teks saya
                      </button>
                      {draftConflict.source === 'discard' && draftConflict.exists === true && (
                        <button type="button" data-draft-discard-latest aria-disabled={draftRequestBusy} onClick={discardLatestDraft}
                          className={`min-h-9 rounded-md bg-status-danger/10 px-2.5 py-1 text-xs font-semibold text-status-danger focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand ${draftRequestBusy ? 'opacity-50' : ''}`}>
                          Buang draf terbaru
                        </button>
                      )}
                    </div>
                    <p className="text-[11px] text-text-secondary">Memakai draf terbaru akan mengganti teks dan alasan arsip yang belum Anda simpan.</p>
                  </div>
                )}
                {templates.length > 0 && (
                  <div className="flex flex-wrap items-center gap-1.5">
                    <label htmlFor="template-select" className="text-xs text-text-secondary">Template</label>
                    <select id="template-select" value={templateChoice}
                      onChange={(e) => {
                        const id = e.target.value;
                        setTemplateChoice(id);
                        const tpl = templates.find((t) => String(t.id) === String(id));
                        if (tpl?.body) setRevisiMessage(tpl.body);
                      }}
                      className="rounded-md border border-border bg-bg-panel px-2 py-1 text-xs">
                      <option value="">Pilih template…</option>
                      {templates.map((t) => <option key={t.id} value={t.id}>{t.title || t.body.slice(0, 40)}</option>)}
                    </select>
                    {templateChoice && (
                      <button type="button" onClick={() => deleteTemplate(templateChoice)} className="text-[11px] text-status-danger">Hapus template</button>
                    )}
                  </div>
                )}
                <div className="flex flex-wrap items-center gap-1.5">
                  <input type="text" value={templateTitle} maxLength={100} onChange={(e) => setTemplateTitle(e.target.value)}
                    placeholder="Judul template baru (opsional)" aria-label="Judul template"
                    className="rounded-md border border-border bg-bg-panel px-2 py-1 text-xs" />
                  <button type="button" onClick={() => saveTemplate()} className="rounded-md bg-bg-panel px-2.5 py-1 text-xs font-semibold">Simpan sebagai Template</button>
                </div>
                <div className="flex flex-wrap gap-2">
                  <button type="button" data-submit-revisi disabled={decisionBusy} onClick={submitRevisi}
                    className="rounded-md bg-brand px-3 py-1.5 text-xs font-semibold text-white disabled:opacity-50">
                    {decisionBusy ? 'Mengirim…' : 'Kirim Permintaan Revisi'}
                  </button>
                  <button type="button" disabled={decisionBusy}
                    onClick={() => { if (decisionBusyRef.current) return; setDialog(null); }}
                    className="rounded-md bg-bg-panel px-3 py-1.5 text-xs font-semibold disabled:opacity-50">Batal</button>
                </div>
              </>
            )}

            {dialog.type === 'archive' && (
              <>
                <h3 className="font-heading text-base font-semibold text-text-primary">Arsipkan Entri</h3>
                <p className="text-xs text-text-secondary">Arsip bukan persetujuan. Entri tidak dihapus dan tidak dinilai.</p>
                <label htmlFor="archive-reason" className="text-xs text-text-secondary">Alasan arsip (opsional)</label>
                <textarea id="archive-reason" rows={2} maxLength={5000} value={archiveReason}
                  onChange={(e) => { archiveReasonRef.current = e.target.value; setArchiveReason(e.target.value); }}
                  className="w-full rounded-md border border-border bg-bg-panel px-2 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand" />
                <div className="flex flex-wrap gap-2">
                  <button type="button" data-submit-archive disabled={decisionBusy} onClick={submitArchive}
                    className="rounded-md bg-status-danger/15 px-3 py-1.5 text-xs font-semibold text-status-danger disabled:opacity-50">
                    Arsipkan
                  </button>
                  <button type="button" disabled={decisionBusy}
                    onClick={() => { if (decisionBusyRef.current) return; setDialog(null); }}
                    className="rounded-md bg-bg-panel px-3 py-1.5 text-xs font-semibold disabled:opacity-50">Batal</button>
                </div>
              </>
            )}
          </div>
        </div>
      )}
    </>
  );
}

const host = document.getElementById('review-workspace-root');
if (host) {
  const config = readConfig();
  if (config) {
    // Ganti fallback server-rendered dengan komponen React.
    host.innerHTML = '';
    const mount = document.createElement('div');
    mount.className = 'review-workspace-mount';
    host.appendChild(mount);
    createRoot(mount).render(<ReviewWorkspaceApp initialConfig={config} />);
  }
}
