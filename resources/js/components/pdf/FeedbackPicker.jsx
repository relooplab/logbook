import React, { useCallback, useEffect, useId, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { Check, RefreshCw, Reply, RotateCcw, X } from 'lucide-react';
import {
  annotationStatusLabel,
  toggleSelectedSource,
  orderedSelectedSourceIds,
  buildSelectionPreview,
  DRAFT_UNCERTAIN_MESSAGE,
  DRAFT_BLOCK_MISSING_MESSAGE,
  createOperationId,
  classifyDraftOutcome,
  idsAfterMissing,
} from './feedbackModel.js';
import { applyBackgroundInert, getFocusableElements, trapTargetIndex } from './annotationFocus.js';
import { DRAFT_REQUEST_TIMEOUT_MS } from './draftConflict.js';
import {
  NOTE_ACTION_TIMEOUT_MS,
  LOCKED_NOTE_MESSAGE,
  isNoteLocked,
  lockNote,
  isUncertainNoteError,
  feedbackNoteForReconcile,
  feedbackNoteReplyPersisted,
  replyDraftAfterPersist,
  replyTextSnapshot,
  resolutionStatusOf,
  resolvePersistedAfterReload,
  noteFailureMessage,
} from '../../review/noteReconcile.js';

// Operasi tambah ke draf yang belum pasti, bertahan selama halaman yang sama
// hidup (tutup-buka atau remount komponen). Kunci: draftUrl.
const pendingOperations = new Map();

function pendingKey(draftUrl) {
  return String(draftUrl || '');
}

/**
 * Pemilih sumber umpan balik dosen.
 *
 * - Menampilkan checkbox catatan dosen (selesai maupun belum) dan tanggapan
 *   dosen pada catatan mahasiswa; catatan mahasiswa hanya konteks beratribusi.
 * - Hanya pilihan yang dikirim ke server; server memvalidasi & menambahkan ke
 *   draf tanpa menimpa teks manual. Tidak pernah mengirim keputusan.
 * - Batal/Escape menutup tanpa mengubah draf; fokus kembali ke tombol pembuka.
 * - Bila hanya ada catatan mahasiswa tanpa tanggapan dosen, tampil arahan dan
 *   aksi langsung "Beri tanggapan" / "Buka kembali".
 */
export default function FeedbackPicker({
  open = false,
  onClose,
  optionsUrl,
  draftUrl,
  resolveUrl,
  replyUrl,
  csrf = '',
  viewerId = undefined,
  currentDraft = '',
  onAppended,
  onNotesChanged,
  onDraftVersion,
  onBeginRequest,
  onEndRequest,
}) {
  const [loading, setLoading] = useState(false);
  const [catalog, setCatalog] = useState({ sources: [], student_notes: [], guidance: null });
  const [catalogLoaded, setCatalogLoaded] = useState(false);
  const [selected, setSelected] = useState([]);
  const [error, setError] = useState(null);
  const [actionError, setActionError] = useState(null);
  const [notice, setNotice] = useState(null);
  const [submitting, setSubmitting] = useState(false);
  const [busyNote, setBusyNote] = useState(null);
  const [replyNoteId, setReplyNoteId] = useState(null);
  const [replyDrafts, setReplyDrafts] = useState({});
  const [reloadTick, setReloadTick] = useState(0);
  const [pending, setPendingState] = useState(null);
  const [lockedNotes, setLockedNotes] = useState([]);
  const [reloadingLockedNotes, setReloadingLockedNotes] = useState(false);
  const lockedNotesRef = useRef([]);
  const pendingNoteRef = useRef({});
  const replyDraftsRef = useRef({});
  const replyNoteIdRef = useRef(null);
  const dialogRef = useRef(null);
  const openerRef = useRef(null);
  const requestSeq = useRef(0);
  const pendingRef = useRef(null);
  const addButtonRef = useRef(null);
  const errorRef = useRef(null);
  const restoreFocusRef = useRef(false);
  const errorId = `feedback-picker-error-${useId()}`;

  const setPending = useCallback((next) => {
    pendingRef.current = next;
    if (next) {
      pendingOperations.set(pendingKey(draftUrl), next);
    } else {
      pendingOperations.delete(pendingKey(draftUrl));
    }
    setPendingState(next);
  }, [draftUrl]);

  const activeSelected = pending ? pending.ids : selected;
  const sources = catalog.sources || [];
  const studentNotes = catalog.student_notes || [];
  const selectedCount = pending
    ? pending.ids.length
    : orderedSelectedSourceIds(sources, activeSelected).length;
  const previewSources = pending ? (pending.sources || []) : sources;
  const previewText = useMemo(
    () => buildSelectionPreview(previewSources, activeSelected),
    [previewSources, activeSelected]
  );

  const reload = useCallback(() => setReloadTick((v) => v + 1), []);
  const applyLockedNotes = useCallback((next) => {
    lockedNotesRef.current = next;
    setLockedNotes(next);
  }, []);
  const updateReplyDraft = useCallback((id, text) => {
    const key = String(id);
    const next = { ...replyDraftsRef.current };
    if (text == null) delete next[key];
    else next[key] = String(text);
    replyDraftsRef.current = next;
    setReplyDrafts(next);
  }, []);
  const setActiveReplyNote = useCallback((id) => {
    replyNoteIdRef.current = id;
    setReplyNoteId(id);
  }, []);
  const clearReplyDraftForNote = useCallback((id) => {
    const key = String(id);
    updateReplyDraft(key, null);
    if (replyNoteIdRef.current != null && String(replyNoteIdRef.current) === key) {
      setActiveReplyNote(null);
    }
  }, [updateReplyDraft, setActiveReplyNote]);
  const settlePersistedReplyDraft = useCallback((id, sentText) => {
    const key = String(id);
    const current = replyDraftsRef.current[key] ?? '';
    const remaining = replyDraftAfterPersist(current, sentText);
    if (remaining === '') clearReplyDraftForNote(key);
    else updateReplyDraft(key, remaining);
  }, [clearReplyDraftForNote, updateReplyDraft]);

  const requestCatalog = useCallback(async ({ apply = true, silent = false } = {}) => {
    if (!open || !optionsUrl) return null;
    const seq = ++requestSeq.current;
    if (apply && !silent) {
      setLoading(true);
      setError(null);
    }
    try {
      const res = await fetch(optionsUrl, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
      });
      const data = await res.json().catch(() => ({}));
      if (seq !== requestSeq.current) return null;
      if (!res.ok) throw new Error(data?.message || `HTTP ${res.status}`);
      const nextSources = Array.isArray(data.sources) ? data.sources : [];
      const nextCatalog = {
        sources: nextSources,
        student_notes: Array.isArray(data.student_notes) ? data.student_notes : [],
        guidance: data.guidance || null,
      };
      if (apply) {
        setCatalog(nextCatalog);
        setCatalogLoaded(true);
        setSelected((prev) => {
          const locked = pendingRef.current;
          if (locked) return locked.ids;
          return prev.filter((id) => nextSources.some((s) => s.id === id));
        });
      }
      return nextCatalog;
    } catch (e) {
      if (seq !== requestSeq.current) return null;
      if (apply && !silent) setError('Gagal memuat pilihan umpan balik. Periksa koneksi lalu coba lagi.');
      return null;
    } finally {
      if (seq === requestSeq.current && apply && !silent) setLoading(false);
    }
  }, [open, optionsUrl]);

  const fetchOptions = useCallback(async () => {
    if (!open || !optionsUrl) return;
    await requestCatalog({ apply: true });
  }, [open, optionsUrl, requestCatalog]);

  useEffect(() => {
    if (!open) return undefined;
    openerRef.current = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    const stored = draftUrl ? pendingOperations.get(pendingKey(draftUrl)) || null : null;
    pendingRef.current = stored;
    setPendingState(stored);
    setSelected(stored ? stored.ids : []);
    setActionError(stored ? (stored.message || DRAFT_UNCERTAIN_MESSAGE) : null);
    setNotice(null);
    replyNoteIdRef.current = null;
    setReplyNoteId(null);
    replyDraftsRef.current = {};
    setReplyDrafts({});
    setBusyNote(null);
    setSubmitting(false);
    pendingNoteRef.current = {};
    applyLockedNotes([]);
    setReloadingLockedNotes(false);
    restoreFocusRef.current = false;
    return () => {
      requestSeq.current += 1;
      openerRef.current?.focus?.({ preventScroll: true });
    };
  }, [open, draftUrl, applyLockedNotes]);

  // Tombol kirim menjadi disabled selama menunggu; setelah hasil gagal/belum
  // pasti/blok hilang, kembalikan fokus ke tombol itu bila fokus jatuh ke body.
  useEffect(() => {
    if (submitting || !restoreFocusRef.current) return;
    restoreFocusRef.current = false;
    const dialog = dialogRef.current;
    if (!dialog) return;
    const active = document.activeElement;
    if (active && dialog.contains(active)) return;
    const add = addButtonRef.current;
    if (add && !add.disabled) {
      add.focus?.({ preventScroll: true });
    } else {
      errorRef.current?.focus?.({ preventScroll: true });
    }
  }, [submitting, actionError, pending, catalogLoaded, sources.length]);

  useEffect(() => {
    if (!open) return;
    fetchOptions();
  }, [open, fetchOptions, reloadTick]);

  // Fokus awal di dalam dialog setelah dirender.
  useEffect(() => {
    if (!open) return undefined;
    const timer = window.setTimeout(() => {
      const el = dialogRef.current;
      if (!el) return;
      const target = el.querySelector('[data-picker-close]') || getFocusableElements(el)[0];
      target?.focus?.({ preventScroll: true });
    }, 0);
    return () => window.clearTimeout(timer);
  }, [open]);

  // Latar tidak dapat difokus/dioperasikan selama pemilih terbuka.
  useLayoutEffect(() => {
    if (!open) return undefined;
    const dialog = dialogRef.current;
    if (!dialog) return undefined;
    return applyBackgroundInert(dialog);
  }, [open]);

  // Trap fokus + Escape menutup pemilih (bukan panel ruang di belakangnya).
  useEffect(() => {
    if (!open) return undefined;
    const onKeyDown = (event) => {
      if (event.defaultPrevented || event.isComposing) return;
      if (event.key === 'Escape') {
        if (event.ctrlKey || event.metaKey || event.altKey) return;
        event.preventDefault();
        event.stopPropagation();
        if (typeof event.stopImmediatePropagation === 'function') event.stopImmediatePropagation();
        if (!submitting) onClose?.();
        return;
      }
      if (event.key !== 'Tab' || event.altKey || event.ctrlKey || event.metaKey) return;
      const dialog = dialogRef.current;
      if (!dialog) return;
      const list = getFocusableElements(dialog);
      if (!list.length) {
        event.preventDefault();
        dialog.focus?.({ preventScroll: true });
        return;
      }
      const active = document.activeElement;
      const idx = dialog.contains(active) ? list.indexOf(active) : -1;
      const target = trapTargetIndex(list.length, idx, event.shiftKey);
      if (target === null) return;
      event.preventDefault();
      (list[target] || dialog).focus?.({ preventScroll: true });
    };
    const onFocusIn = (event) => {
      const dialog = dialogRef.current;
      if (!dialog || dialog.contains(event.target)) return;
      const first = getFocusableElements(dialog)[0] || dialog;
      first.focus?.({ preventScroll: true });
    };
    document.addEventListener('keydown', onKeyDown, true);
    document.addEventListener('focusin', onFocusIn, true);
    return () => {
      document.removeEventListener('keydown', onKeyDown, true);
      document.removeEventListener('focusin', onFocusIn, true);
    };
  }, [open, submitting, onClose]);

  function closeIfIdle() {
    if (submitting) return;
    onClose?.();
  }

  function toggle(id) {
    if (pendingRef.current) return;
    setSelected((prev) => toggleSelectedSource(prev, id));
    setActionError(null);
  }

  async function addToDraft() {
    if (submitting) return;
    let operation = pendingRef.current;
    let ids;
    if (operation) {
      ids = operation.ids;
    } else {
      ids = orderedSelectedSourceIds(sources, selected);
      if (!ids.length) {
        setActionError('Belum ada pilihan. Centang minimal satu catatan atau tanggapan di atas.');
        return;
      }
    }
    if (typeof onBeginRequest === 'function' && !onBeginRequest()) {
      setActionError('Draf sedang diproses. Coba lagi sebentar lagi.');
      return;
    }
    try {
      let operationId;
      if (operation) {
        operationId = operation.operationId;
      } else {
        let newOperationId;
        try {
          newOperationId = createOperationId();
        } catch (e) {
          setActionError('Peramban ini tidak dapat membuat penanda operasi. Muat ulang halaman atau gunakan peramban lain.');
          return;
        }
        operationId = newOperationId;
        const sourcesById = new Map(sources.map((source) => [source.id, source]));
        const snapshotSources = ids.map((id) => {
          const source = sourcesById.get(id);
          return { id, preview: source?.preview || source?.body || '' };
        });
        operation = { operationId, ids, sources: snapshotSources, message: '' };
        // Simpan operasi tertunda SEBELUM fetch agar remount/retry memakai id yang sama.
        setPending(operation);
        setSelected(ids);
      }
      setSubmitting(true);
      setActionError(null);
      setNotice(null);

      let status = 0;
      let ok = false;
      let parsed = false;
      let data = null;
      let networkError = false;
      let controller = null;
      let timer = null;
      let timedOut = false;
      try {
        controller = new AbortController();
        timer = window.setTimeout(() => {
          timedOut = true;
          controller.abort();
        }, DRAFT_REQUEST_TIMEOUT_MS);
        const res = await fetch(draftUrl, {
          method: 'POST',
          credentials: 'same-origin',
          signal: controller.signal,
          headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrf,
          },
          body: JSON.stringify({ source_ids: ids, operation_id: operationId }),
        });
        status = res.status;
        ok = res.ok;
        try {
          data = await res.json();
          parsed = true;
        } catch (e) {
          if (timedOut) networkError = true;
          parsed = false;
        }
      } catch (e) {
        networkError = true;
      } finally {
        if (timer !== null) window.clearTimeout(timer);
      }
      const outcome = classifyDraftOutcome({ networkError, status, ok, parsed, data });
      if (outcome.kind !== 'success') restoreFocusRef.current = true;
      setSubmitting(false);

      if (outcome.kind === 'success') {
        setPending(null);
        onAppended?.(outcome.data);
        onClose?.();
        return;
      }
      if (outcome.kind === 'missing') {
        setPending(null);
        const catalogIds = sources.map((source) => source.id);
        setSelected(idsAfterMissing(catalogLoaded, ids, catalogIds));
        onDraftVersion?.({
          feedback_dosen: outcome.data && typeof outcome.data.feedback_dosen === 'string'
            ? outcome.data.feedback_dosen
            : null,
          draft_version: outcome.data ? outcome.data.draft_version : null,
          ...(outcome.data && Object.prototype.hasOwnProperty.call(outcome.data, 'archive_reason')
            ? { archive_reason: outcome.data.archive_reason }
            : {}),
        });
        setActionError(outcome.message || DRAFT_BLOCK_MISSING_MESSAGE);
        return;
      }
      if (outcome.kind === 'definite') {
        setPending(null);
        setActionError(outcome.serverMessage || 'Gagal menambahkan ke draf. Coba lagi.');
        return;
      }
      const nextPending = { ...(pendingRef.current || operation), message: outcome.message };
      setPending(nextPending);
      setActionError(outcome.message);
    } finally {
      if (typeof onEndRequest === 'function') onEndRequest();
    }
  }

  async function postNote(url, body) {
    let controller = null;
    let timer = null;
    let timedOut = false;
    try {
      controller = new AbortController();
      timer = window.setTimeout(() => {
        timedOut = true;
        controller.abort();
      }, NOTE_ACTION_TIMEOUT_MS);
      const res = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        signal: controller.signal,
        headers: {
          Accept: 'application/json',
          ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
          'X-CSRF-TOKEN': csrf,
        },
        ...(body !== undefined ? { body: JSON.stringify(body) } : {}),
      });
      const data = await res.json().catch(() => ({}));
      return { res, data };
    } catch (e) {
      if (timedOut) {
        return {
          res: { ok: false, status: 0 },
          data: { message: 'Waktu tunggu habis — periksa koneksi lalu coba lagi.' },
          timeout: true,
        };
      }
      return {
        res: { ok: false, status: 0 },
        data: { message: 'Jaringan gagal — periksa koneksi lalu coba lagi.' },
        networkError: true,
      };
    } finally {
      if (timer !== null) window.clearTimeout(timer);
    }
  }

  function findStudentNote(catalogData, id) {
    return (catalogData?.student_notes || []).find((item) => String(item.id) === String(id)) || null;
  }

  function resolveLockedNotesAfterCatalog(catalogData) {
    const ownerId = viewerId == null ? undefined : viewerId;
    const ids = lockedNotesRef.current;
    let nextError = null;
    let nextNotice = null;
    for (const id of ids) {
      const key = String(id);
      const pending = pendingNoteRef.current[key];
      if (!pending) continue;
      delete pendingNoteRef.current[key];
      const afterNote = findStudentNote(catalogData, id);
      if (pending.kind === 'reply') {
        const afterAnnotation = feedbackNoteForReconcile(catalogData, afterNote, ownerId);
        const persisted = afterNote
          ? feedbackNoteReplyPersisted(
            pending.beforeNote,
            pending.baseline,
            afterNote,
            afterAnnotation,
            pending.text,
            ownerId,
          )
          : false;
        if (persisted) {
          settlePersistedReplyDraft(id, pending.text);
          nextNotice = 'Tanggapan tersimpan. Centang tanggapan Anda untuk dimasukkan ke draf.';
          if (typeof onNotesChanged === 'function') onNotesChanged();
        } else {
          nextError = noteFailureMessage(
            pending.message || 'Gagal menyimpan tanggapan. Periksa koneksi lalu coba lagi.',
            false,
          );
        }
      } else if (pending.kind === 'reopen') {
        const afterAnnotation = feedbackNoteForReconcile(catalogData, afterNote, ownerId);
        const persisted = resolvePersistedAfterReload(afterAnnotation, pending.beforeStatus);
        if (persisted) {
          nextNotice = 'Catatan dibuka kembali.';
          if (typeof onNotesChanged === 'function') onNotesChanged();
        } else {
          nextError = noteFailureMessage(
            pending.message || 'Gagal membuka kembali catatan. Periksa koneksi lalu coba lagi.',
            false,
          );
        }
      }
    }
    pendingNoteRef.current = {};
    applyLockedNotes([]);
    if (nextNotice) setNotice(nextNotice);
    if (nextError) setActionError(nextError);
  }

  async function reloadLockedNotes() {
    if (reloadingLockedNotes) return;
    setReloadingLockedNotes(true);
    setActionError(null);
    setNotice(null);
    try {
      const loaded = await requestCatalog({ apply: true });
      if (!loaded) {
        setActionError(noteFailureMessage(
          'Gagal memuat ulang catatan. Periksa koneksi lalu coba lagi.',
          true,
        ));
        return;
      }
      resolveLockedNotesAfterCatalog(loaded);
    } finally {
      setReloadingLockedNotes(false);
    }
  }

  async function sendReply(note) {
    const key = String(note.id);
    const text = String(replyDraftsRef.current[key] ?? '').trim();
    if (!text) {
      setActionError('Tulis tanggapan terlebih dahulu.');
      return;
    }
    if (!replyUrl) return;
    if (isNoteLocked(lockedNotesRef.current, note.id)) {
      setActionError(`${LOCKED_NOTE_MESSAGE}.`);
      return;
    }
    const ownerId = viewerId == null ? undefined : viewerId;
    const beforeNote = findStudentNote(catalog, note.id) || note;
    const beforeAnnotation = feedbackNoteForReconcile(catalog, beforeNote, ownerId);
    const baseline = replyTextSnapshot(beforeAnnotation, text, ownerId);
    setBusyNote(note.id);
    setActionError(null);
    setNotice(null);
    try {
      const result = await postNote(replyUrl.replace('{id}', String(note.id)), { reply: text });
      const { res, data } = result;
      if (isUncertainNoteError(result)) {
        const loaded = await requestCatalog({ apply: true, silent: true });
        if (!loaded) {
          pendingNoteRef.current[String(note.id)] = {
            kind: 'reply',
            beforeNote,
            baseline,
            text,
            message: data?.message,
          };
          applyLockedNotes(lockNote(lockedNotesRef.current, note.id));
          setActionError(noteFailureMessage(data?.message, true));
          return;
        }
        const afterNote = findStudentNote(loaded, note.id);
        const afterAnnotation = feedbackNoteForReconcile(loaded, afterNote, ownerId);
        const persisted = afterNote
          ? feedbackNoteReplyPersisted(beforeNote, baseline, afterNote, afterAnnotation, text, ownerId)
          : false;
        if (persisted) {
          settlePersistedReplyDraft(key, text);
          setNotice('Tanggapan tersimpan. Centang tanggapan Anda untuk dimasukkan ke draf.');
          if (typeof onNotesChanged === 'function') onNotesChanged();
        } else {
          setActionError(noteFailureMessage(
            data?.message || 'Gagal menyimpan tanggapan. Periksa koneksi lalu coba lagi.',
            false,
          ));
        }
        return;
      }
      if (!res.ok || data?.ok === false) {
        setActionError(data?.message || 'Gagal menyimpan tanggapan. Coba lagi.');
      } else {
        settlePersistedReplyDraft(key, text);
        setNotice('Tanggapan tersimpan. Centang tanggapan Anda untuk dimasukkan ke draf.');
        reload();
        if (typeof onNotesChanged === 'function') onNotesChanged();
      }
    } finally {
      setBusyNote(null);
    }
  }

  async function reopenNote(note) {
    if (!resolveUrl) return;
    if (isNoteLocked(lockedNotesRef.current, note.id)) {
      setActionError(`${LOCKED_NOTE_MESSAGE}.`);
      return;
    }
    const ownerId = viewerId == null ? undefined : viewerId;
    const beforeNote = findStudentNote(catalog, note.id) || note;
    const beforeStatus = resolutionStatusOf(feedbackNoteForReconcile(catalog, beforeNote, ownerId));
    setBusyNote(note.id);
    setActionError(null);
    setNotice(null);
    try {
      const result = await postNote(resolveUrl.replace('{id}', String(note.id)), undefined);
      const { res, data } = result;
      if (isUncertainNoteError(result)) {
        const loaded = await requestCatalog({ apply: true, silent: true });
        if (!loaded) {
          pendingNoteRef.current[String(note.id)] = {
            kind: 'reopen',
            beforeNote,
            beforeStatus,
            message: data?.message,
          };
          applyLockedNotes(lockNote(lockedNotesRef.current, note.id));
          setActionError(noteFailureMessage(
            data?.message || 'Gagal membuka kembali catatan. Periksa koneksi lalu coba lagi.',
            true,
          ));
          return;
        }
        const afterNote = findStudentNote(loaded, note.id);
        const afterAnnotation = feedbackNoteForReconcile(loaded, afterNote, ownerId);
        const persisted = resolvePersistedAfterReload(afterAnnotation, beforeStatus);
        if (persisted) {
          setNotice('Catatan dibuka kembali.');
          if (typeof onNotesChanged === 'function') onNotesChanged();
        } else {
          setActionError(noteFailureMessage(
            data?.message || 'Gagal membuka kembali catatan. Periksa koneksi lalu coba lagi.',
            false,
          ));
        }
        return;
      }
      if (!res.ok || data?.ok === false) {
        setActionError(data?.message || 'Gagal membuka kembali catatan. Coba lagi.');
      } else {
        setNotice('Catatan dibuka kembali.');
        reload();
        if (typeof onNotesChanged === 'function') onNotesChanged();
      }
    } finally {
      setBusyNote(null);
    }
  }

  if (!open) return null;

  const noteCard = (note) => {
    const locked = isNoteLocked(lockedNotes, note.id);
    return (
      <div key={note.id} className="rounded-lg border border-border bg-bg-panel p-2.5" data-student-note={note.id}
        data-note-locked={locked ? '1' : undefined}>
        <div className="flex flex-wrap items-center gap-1.5 text-[11px] text-text-secondary">
          <span className="rounded bg-bg-surface px-1.5 py-0.5">{note.page_label || 'Tanpa halaman'}</span>
          <span>versi {note.version ?? 1}</span>
          <span className="rounded bg-bg-surface px-1.5 py-0.5">Status: {note.status_label || annotationStatusLabel(note.status)}</span>
        </div>
        <p className="mt-1 whitespace-pre-wrap break-words text-sm text-text-primary">{note.body}</p>
        <div className="mt-2 flex flex-wrap gap-1.5">
          {note.can_reply !== false && (
            <button
              type="button"
              onClick={() => { setActiveReplyNote(note.id); setActionError(null); }}
              disabled={busyNote === note.id || !replyUrl || locked}
              className="inline-flex min-h-9 items-center gap-1 rounded-md bg-brand px-2.5 py-1 text-xs font-semibold text-white disabled:opacity-50"
            >
              <Reply className="h-3 w-3" aria-hidden="true" /> Beri tanggapan
            </button>
          )}
          {(note.can_reopen === true || (note.can_reopen == null && note.status === 'resolved')) && (
            <button
              type="button"
              onClick={() => reopenNote(note)}
              disabled={busyNote === note.id || !resolveUrl || locked}
              className="inline-flex min-h-9 items-center gap-1 rounded-md border border-border bg-bg-surface px-2.5 py-1 text-xs font-semibold disabled:opacity-50"
            >
              <RotateCcw className="h-3 w-3" aria-hidden="true" />
              {busyNote === note.id ? '…' : 'Buka kembali'}
            </button>
          )}
        </div>
        {replyNoteId === note.id && (
          <div className="mt-2" onClick={(e) => e.stopPropagation()}>
            <label htmlFor={`feedback-reply-${note.id}`} className="block text-[11px] text-text-secondary">
              Tanggapan Anda
            </label>
            <textarea
              id={`feedback-reply-${note.id}`}
              rows={2}
              maxLength={2000}
              autoFocus
              disabled={locked}
              value={replyDrafts[String(note.id)] ?? ''}
              onChange={(e) => updateReplyDraft(note.id, e.target.value)}
              onKeyDown={(e) => {
                if (e.key === 'Enter' && !e.shiftKey) {
                  e.preventDefault();
                  sendReply(note);
                }
              }}
              placeholder="Tulis tanggapan…"
              className="mt-1 w-full rounded-md border border-border bg-bg-surface px-2 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand disabled:opacity-70"
            />
            <div className="mt-1 flex flex-wrap gap-1.5">
              <button
                type="button"
                onClick={() => sendReply(note)}
                disabled={busyNote === note.id || !String(replyDrafts[String(note.id)] ?? '').trim() || locked}
                className="min-h-9 rounded-md bg-brand px-2.5 py-1 text-xs font-semibold text-white disabled:opacity-50"
              >
                {busyNote === note.id ? 'Menyimpan…' : 'Kirim tanggapan'}
              </button>
              <button
                type="button"
                onClick={() => { clearReplyDraftForNote(note.id); }}
                disabled={busyNote === note.id || locked}
                className="min-h-9 rounded-md bg-bg-surface px-2.5 py-1 text-xs font-semibold disabled:opacity-50"
              >
                Batal
              </button>
            </div>
          </div>
        )}
      </div>
    );
  };

  return (
    <div className="fixed inset-0 z-[90] flex items-end justify-center bg-black/50 p-0 sm:items-center sm:p-3" data-feedback-picker data-room-overlay
      onClick={(e) => { if (e.target === e.currentTarget) closeIfIdle(); }}>
      <div ref={dialogRef} role="dialog" aria-modal="true" aria-labelledby="feedback-picker-title" tabIndex={-1}
        className="flex max-h-[94vh] w-full max-w-2xl flex-col overflow-hidden rounded-t-xl border border-border bg-bg-surface shadow-xl sm:rounded-xl">
        <div className="flex items-start justify-between gap-2 border-b border-border p-3 sm:p-4">
          <div className="min-w-0">
            <h2 id="feedback-picker-title" className="font-heading text-base font-semibold text-text-primary">Susun umpan balik</h2>
            <p className="mt-1 text-xs text-text-secondary">
              Pilih catatan atau tanggapan Anda yang akan ditambahkan ke draf pesan. Catatan mahasiswa hanya konteks dan tidak dimasukkan otomatis.
            </p>
          </div>
          <button type="button" onClick={closeIfIdle} disabled={submitting}
            aria-label="Tutup pemilih umpan balik" data-picker-close="1"
            className="inline-flex min-h-9 shrink-0 items-center gap-1 rounded-md border border-border bg-bg-panel px-2.5 py-1 text-xs font-semibold disabled:opacity-50">
            <X className="h-3.5 w-3.5" aria-hidden="true" /> Tutup
          </button>
        </div>

        <div className="min-h-0 flex-1 space-y-3 overflow-y-auto p-3 sm:p-4">
          {notice && (
            <p role="status" className="rounded-lg border border-status-success/40 bg-status-success/10 px-3 py-2 text-xs text-status-success">{notice}</p>
          )}
          {error && (
            <div role="alert" className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-status-danger/40 bg-status-danger/10 px-3 py-2 text-xs text-status-danger">
              <span>{error}</span>
              <button type="button" onClick={reload} className="inline-flex min-h-9 items-center gap-1 rounded-md bg-brand px-2.5 py-1 font-semibold text-white">
                <RefreshCw className="h-3 w-3" aria-hidden="true" /> Coba lagi
              </button>
            </div>
          )}
          {actionError && (
            <div id={errorId} ref={errorRef} tabIndex={-1} role="alert" data-picker-error
              className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-status-danger/40 bg-status-danger/10 px-3 py-2 text-xs text-status-danger focus:outline-none">
              <span>{actionError}</span>
              {lockedNotes.length > 0 && (
                <button
                  type="button"
                  onClick={reloadLockedNotes}
                  disabled={reloadingLockedNotes}
                  data-tool="reload-locked-picker-notes"
                  className="inline-flex min-h-9 items-center gap-1 rounded-md bg-brand px-2.5 py-1 font-semibold text-white disabled:opacity-50"
                >
                  <RefreshCw className="h-3 w-3" aria-hidden="true" />
                  {reloadingLockedNotes ? 'Memuat…' : 'Muat ulang catatan'}
                </button>
              )}
            </div>
          )}

          {loading ? (
            <p role="status" className="text-sm text-text-secondary">Memuat pilihan…</p>
          ) : (
            <>
              {sources.length === 0 && (
                <div className="rounded-lg border border-status-pending/40 bg-status-pending/10 p-3 text-sm" role="status" data-feedback-guidance>
                  <p className="font-medium text-text-primary">
                    {catalog.guidance || 'Anda belum menulis catatan atau tanggapan. Tambahkan catatan pada PDF atau tanggapi catatan mahasiswa untuk menyusun umpan balik.'}
                  </p>
                  {studentNotes.length > 0 && (
                    <p className="mt-1 text-xs text-text-secondary">Gunakan tombol di bawah untuk menanggapi catatan mahasiswa atau membukanya kembali.</p>
                  )}
                </div>
              )}

              {sources.length > 0 && (
                <div className="space-y-2" role="group" aria-label="Pilihan sumber umpan balik" aria-describedby={actionError ? errorId : undefined}>
                  {sources.map((source) => {
                    const checked = activeSelected.includes(source.id);
                    return (
                      <label key={source.id} data-feedback-source={source.id}
                        className={`block rounded-lg border p-2.5 transition-colors ${checked ? 'border-brand bg-brand/5' : 'border-border bg-bg-panel'} ${pending ? 'cursor-not-allowed opacity-80' : 'cursor-pointer'}`}>
                        <div className="flex items-start gap-2">
                          <input type="checkbox" checked={checked} disabled={!!pending} onChange={() => toggle(source.id)}
                            className="mt-0.5 h-4 w-4 accent-brand" data-feedback-checkbox={source.id} />
                          <div className="min-w-0 flex-1">
                            <div className="flex flex-wrap items-center gap-1.5 text-[11px] text-text-secondary">
                              <span className="font-semibold text-text-primary">{source.label || 'Sumber'}</span>
                              <span className="rounded bg-bg-surface px-1.5 py-0.5">{source.page_label || 'Tanpa halaman'}</span>
                              {source.version != null && <span>versi {source.version}</span>}
                              <span className="rounded bg-bg-surface px-1.5 py-0.5">Status: {source.status_label || annotationStatusLabel(source.status)}</span>
                            </div>
                            <p className="mt-1 whitespace-pre-wrap break-words text-sm text-text-primary">{source.body}</p>
                            {source.context && (
                              <p className="mt-1 whitespace-pre-wrap break-words text-[11px] text-text-secondary">{source.context}</p>
                            )}
                          </div>
                        </div>
                      </label>
                    );
                  })}
                </div>
              )}

              {(pending || sources.length > 0) && selectedCount > 0 && (
                <div className="rounded-lg border border-border bg-bg-panel p-3" data-selection-preview>
                  <p className="text-xs font-semibold text-text-primary">Pratinjau {selectedCount} pilihan</p>
                  <pre className="mt-1 max-h-40 overflow-y-auto whitespace-pre-wrap break-words font-sans text-xs text-text-secondary">{previewText}</pre>
                </div>
              )}

              {studentNotes.length > 0 && (
                <div className="space-y-2" data-student-notes>
                  <div>
                    <h3 className="text-xs font-semibold text-text-primary">Catatan mahasiswa (konteks)</h3>
                    <p className="text-[11px] text-text-secondary">Tidak otomatis menjadi masukan Anda. Balas atau buka kembali untuk menanggapi.</p>
                  </div>
                  {studentNotes.map(noteCard)}
                </div>
              )}
            </>
          )}
        </div>

        <div className="flex flex-wrap items-center justify-end gap-2 border-t border-border p-3 sm:p-4">
          <span className="mr-auto text-[11px] text-text-secondary" role="status" aria-live="polite">
            {pending
              ? `${selectedCount} pilihan dikunci menunggu konfirmasi.`
              : (sources.length === 0 ? 'Belum ada sumber umpan balik.' : `${selectedCount} dari ${sources.length} pilihan dipilih.`)}
          </span>
          <button type="button" onClick={closeIfIdle} disabled={submitting}
            className="min-h-10 rounded-md border border-border bg-bg-panel px-3 py-1.5 text-sm font-semibold disabled:opacity-50">
            Batal
          </button>
          <button type="button" ref={addButtonRef} onClick={addToDraft} disabled={submitting || (!pending && sources.length === 0)}
            data-picker-add aria-describedby={actionError ? errorId : undefined}
            className="inline-flex min-h-10 items-center gap-1.5 rounded-md bg-brand px-3 py-1.5 text-sm font-semibold text-white disabled:opacity-50">
            <Check className="h-4 w-4" aria-hidden="true" />
            {submitting ? 'Menambahkan…' : (pending ? 'Coba lagi' : 'Tambahkan ke draf')}
          </button>
        </div>
      </div>
    </div>
  );
}
