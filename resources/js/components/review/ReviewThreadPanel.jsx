import React, { useEffect, useMemo, useRef, useState } from 'react';
import { visibleInstruction } from '../../student/reviewLogic.js';
import {
  ChevronDown, ChevronRight, Circle, CircleCheck, MapPin, MoreHorizontal, Reply,
} from 'lucide-react';

import {
  GROUP_LABELS,
  GROUP_ORDER,
  MAX_NOTE_LENGTH,
  canSendDraft,
  closeDraft,
  draftAfterSuccess,
  draftFor,
  footerStatusText,
  formatSummary,
  groupKeyFor,
  groupThreads,
  messageMeta,
  nextAssessableKey,
  nextButtonLabel,
  nextTarget,
  openNoteDraft,
  openReplyDraft,
  otherDecisionLabel,
  progressFraction,
  requestAuthor,
} from '../../review/threadsModel.js';

function isElement(value) {
  return value && typeof value === 'object' && value.nodeType === 1;
}

function initialOpenGroups(threads) {
  const list = Array.isArray(threads) ? threads : [];
  const allDone = list.length > 0 && list.every((t) => t && t.status === 'selesai');
  return { perlu: true, revisi: true, catatan: true, selesai: allDone };
}

function InitialBadge({ letter, tone, small = false }) {
  return (
    <span
      className={`review-threads__avatar review-threads__avatar--${tone}${small ? ' review-threads__avatar--sm' : ''}`}
      data-utas-inisial
      aria-hidden="true"
    >
      {letter}
    </span>
  );
}

export default function ReviewThreadPanel({
  threads = [],
  requestCount = 0,
  activeKey = null,
  drafts = {},
  onDraftChange,
  locked = false,
  onSelect,
  onAssess,
  onUndo,
  onNext,
  cardErrors = null,
  noticeErrors = null,
}) {
  const list = Array.isArray(threads) ? threads : [];

  const [savingKeys, setSavingKeys] = useState({});
  const [errors, setErrors] = useState({});
  const [optimisticDone, setOptimisticDone] = useState({});
  const [notice, setNotice] = useState(null);
  const [openGroups, setOpenGroups] = useState(() => initialOpenGroups(list));
  const [historyOpen, setHistoryOpen] = useState({});
  const [answersOpen, setAnswersOpen] = useState({});
  const [menuOpenKey, setMenuOpenKey] = useState(null);

  const panelRef = useRef(null);
  const nextBtnRef = useRef(null);
  const menuRef = useRef(null);
  const menuTriggerRefs = useRef(new Map());
  const textareaRefs = useRef(new Map());
  const threadsRef = useRef(list);
  const draftsRef = useRef(drafts || {});
  const busyRef = useRef(new Set());
  const mountedRef = useRef(true);
  const timersRef = useRef([]);
  const activeCleanupsRef = useRef(new Set());
  const typingAtRef = useRef({});
  const noticeRef = useRef(null);
  const noticeSeqRef = useRef(0);
  const noticeUndoRef = useRef(null);
  const menuInitialFocusRef = useRef(0);

  threadsRef.current = list;
  draftsRef.current = drafts || {};

  const applyNotice = (updater) => {
    const prev = noticeRef.current;
    const next = typeof updater === 'function' ? updater(prev) : updater;
    if (next === prev) return prev;
    noticeRef.current = next;
    noticeSeqRef.current += 1;
    if (mountedRef.current) setNotice(next);
    return next;
  };

  const scheduleCheck = (fn, attempts = 20) => {
    const run = (left) => {
      if (!mountedRef.current) return;
      let ok = false;
      try {
        ok = fn() === true;
      } catch {
        ok = false;
      }
      if (ok || left <= 0) return;
      const id = setTimeout(() => run(left - 1), 16);
      timersRef.current.push(id);
    };
    const id = setTimeout(() => run(attempts), 0);
    timersRef.current.push(id);
  };

  const findCard = (key) => {
    const panel = panelRef.current;
    if (!panel || key == null) return null;
    const cards = panel.querySelectorAll('[data-utas]');
    for (const card of cards) {
      if (card.getAttribute('data-utas') === String(key)) return card;
    }
    return null;
  };

  const focusCardControl = (key) => {
    const card = findCard(key);
    if (!card) return false;
    const control = card.querySelector('[data-utas-selesai]')
      || card.querySelector('[data-utas-balas]')
      || card.querySelector('button, input, textarea, [tabindex]');
    if (!control || control.disabled) return false;
    control.focus();
    return document.activeElement === control;
  };

  const focusNextOrButton = (candidateKey) => {
    if (candidateKey != null) {
      const current = threadsRef.current || [];
      const target = current.find((t) => t && t.key === candidateKey);
      if (target && target.assessable === true && groupKeyFor(target) === 'perlu') {
        const card = findCard(candidateKey);
        if (card) {
          const control = card.querySelector('[data-utas-selesai]')
            || card.querySelector('[data-utas-balas]')
            || card.querySelector('button, input, textarea, [tabindex]');
          if (control && !control.disabled && control.getClientRects().length > 0) {
            control.focus();
            if (document.activeElement === control) return true;
          }
        }
        return false;
      }
    }
    const nextBtn = nextBtnRef.current || panelRef.current?.querySelector('[data-utas-lanjut]');
    if (nextBtn && !nextBtn.disabled && nextBtn.getClientRects().length > 0) {
      nextBtn.focus();
      return document.activeElement === nextBtn;
    }
    return false;
  };

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
      for (const id of timersRef.current) clearTimeout(id);
      timersRef.current = [];
      for (const cleanup of activeCleanupsRef.current) {
        try {
          cleanup();
        } catch {
          // abaikan pembersihan listener yang sudah lepas
        }
      }
      activeCleanupsRef.current.clear();
      busyRef.current.clear();
    };
  }, []);

  useEffect(() => {
    if (activeKey == null) return undefined;
    const target = threadsRef.current.find((t) => t && t.key === activeKey);
    if (target) {
      const group = groupKeyFor(target);
      setOpenGroups((prev) => (prev[group] ? prev : { ...prev, [group]: true }));
    }
    scheduleCheck(() => {
      const card = findCard(activeKey);
      if (!card || card.getClientRects().length === 0) return false;
      if (typeof card.scrollIntoView === 'function') {
        card.scrollIntoView({ block: 'nearest' });
      }
      return true;
    });
    return undefined;
  }, [activeKey]);

  const groups = useMemo(() => groupThreads(list), [list]);
  const summaryText = useMemo(() => formatSummary(list), [list]);
  const progress = useMemo(() => progressFraction(list), [list]);
  const footerText = useMemo(() => footerStatusText(list), [list]);

  const isBusy = (key) => Boolean(savingKeys[key]);

  const setBusyState = (key, busy) => {
    if (busy) busyRef.current.add(key);
    else busyRef.current.delete(key);
    if (!mountedRef.current) return;
    setSavingKeys((prev) => {
      if (busy) {
        if (prev[key]) return prev;
        return { ...prev, [key]: true };
      }
      if (!(key in prev)) return prev;
      const next = { ...prev };
      delete next[key];
      return next;
    });
  };

  const clearError = (key) => {
    if (!mountedRef.current) return;
    setErrors((prev) => {
      if (!(key in prev)) return prev;
      const next = { ...prev };
      delete next[key];
      return next;
    });
  };

  const revertOptimistic = (key) => {
    if (!mountedRef.current) return;
    setOptimisticDone((prev) => {
      if (!(key in prev)) return prev;
      const next = { ...prev };
      delete next[key];
      return next;
    });
  };

  const focusNoticeUndo = () => {
    scheduleCheck(() => {
      const button = panelRef.current?.querySelector('[data-utas-urung]');
      if (!button || button.disabled || button.getClientRects().length === 0) return false;
      button.focus();
      return document.activeElement === button;
    });
  };

  const focusMenuTrigger = (key) => {
    scheduleCheck(() => {
      const trigger = menuTriggerRefs.current.get(key)
        || findCard(key)?.querySelector('[data-utas-menu]');
      if (!trigger || trigger.disabled || trigger.getClientRects().length === 0) return false;
      trigger.focus();
      return document.activeElement === trigger;
    });
  };

  const beginSave = (key, options = {}) => {
    if (locked || busyRef.current.has(key)) return false;
    busyRef.current.add(key);
    if (mountedRef.current) {
      setSavingKeys((prev) => ({ ...prev, [key]: true }));
      setErrors((prev) => {
        if (!(key in prev)) return prev;
        const next = { ...prev };
        delete next[key];
        return next;
      });
    }
    if (!options.keepNotice && !noticeUndoRef.current) {
      applyNotice(null);
    }
    return true;
  };

  const runSave = async (key, actionFn, options = {}) => {
    if (!beginSave(key, { keepNotice: Boolean(options.fromNotice), fromNotice: Boolean(options.fromNotice) })) return;
    const undoToken = options.fromNotice ? {} : null;
    if (undoToken) noticeUndoRef.current = undoToken;
    const startNoticeSeq = noticeSeqRef.current;
    const startTime = Date.now();
    const nextCandidate = options.focus === 'next'
      ? nextAssessableKey(threadsRef.current, key)
      : null;

    let moved = false;
    let movedAny = false;
    const onFocusIn = (event) => {
      const target = isElement(event.target) ? event.target : null;
      if (!target || target === document.body || target === document.documentElement) return;
      movedAny = true;
      const card = target.closest('[data-utas]');
      const cardKey = card ? card.getAttribute('data-utas') : null;
      if (cardKey !== String(key)) moved = true;
    };
    const onPointerDown = (event) => {
      const target = isElement(event.target) ? event.target : null;
      movedAny = true;
      const card = target ? target.closest('[data-utas]') : null;
      const cardKey = card ? card.getAttribute('data-utas') : null;
      if (cardKey !== String(key)) moved = true;
    };
    document.addEventListener('focusin', onFocusIn, true);
    document.addEventListener('pointerdown', onPointerDown, true);
    const cleanupListeners = () => {
      document.removeEventListener('focusin', onFocusIn, true);
      document.removeEventListener('pointerdown', onPointerDown, true);
      activeCleanupsRef.current.delete(cleanupListeners);
    };
    activeCleanupsRef.current.add(cleanupListeners);

    const failSave = (message, result = null) => {
      revertOptimistic(key);
      const controlled = options.fromNotice ? noticeErrors != null : cardErrors != null;
      const writeLocal = !controlled || Boolean(result && result.conflict);
      if (options.fromNotice) {
        if (writeLocal) {
          applyNotice((prev) => (prev
            ? { ...prev, error: message, errorSeq: noticeSeqRef.current + 1 }
            : prev));
        }
        if (!movedAny) focusNoticeUndo();
      } else {
        if (writeLocal) setErrors((prev) => ({ ...prev, [key]: message }));
        if (options.focus === 'menu' && !movedAny) focusMenuTrigger(key);
      }
    };

    try {
      let result;
      try {
        result = await actionFn();
      } catch {
        if (!mountedRef.current) return;
        failSave('Gagal menyimpan. Coba lagi.');
        return;
      }
      if (!mountedRef.current) return;
      if (!result || result.ok !== true) {
        const message = result && typeof result.message === 'string' && result.message.trim() !== ''
          ? result.message
          : 'Gagal menyimpan. Coba lagi.';
        failSave(message, result);
        return;
      }

      if (options.kind === 'reply' || options.kind === 'note') {
        const currentDraft = draftFor(draftsRef.current, key);
        const sentText = options.sentText ?? '';
        if (currentDraft && draftAfterSuccess(draftsRef.current, key, sentText) === null) {
          onDraftChange?.(key, null);
        }
      }

      revertOptimistic(key);
      clearError(key);
      if (options.fromNotice) {
        applyNotice({ message: options.notice });
      } else if (options.notice) {
        const currentNotice = noticeRef.current;
        const errorAfterStart = Boolean(
          currentNotice
          && currentNotice.error
          && typeof currentNotice.errorSeq === 'number'
          && currentNotice.errorSeq > startNoticeSeq,
        );
        if (!noticeUndoRef.current && !errorAfterStart) {
          const nextNotice = { message: options.notice };
          if (options.undo) nextNotice.undoKey = key;
          applyNotice(nextNotice);
        }
      }

      const typedDuringWait = (typingAtRef.current[key] || 0) > startTime;
      const stillOnCard = !moved && !typedDuringWait;
      if (options.focus === 'menu') {
        if (!movedAny && !typedDuringWait) focusMenuTrigger(key);
      } else if (stillOnCard) {
        if (options.focus === 'next') {
          scheduleCheck(() => focusNextOrButton(nextCandidate));
        } else if (options.focus === 'card') {
          scheduleCheck(() => focusCardControl(key));
        }
      }
    } finally {
      cleanupListeners();
      if (undoToken && noticeUndoRef.current === undoToken) {
        noticeUndoRef.current = null;
      }
      setBusyState(key, false);
    }
  };

  const closeComposer = (key, returnFocus = true) => {
    const existing = draftFor(draftsRef.current, key);
    if (existing) {
      onDraftChange?.(key, closeDraft(existing));
    }
    if (returnFocus) {
      scheduleCheck(() => {
        const card = findCard(key);
        if (!card) return false;
        const target = card.querySelector('[data-utas-balas]') || card.querySelector('[data-utas-menu]');
        if (!target || target.disabled) return false;
        target.focus();
        return document.activeElement === target;
      });
    }
  };

  const handleReplyClick = (thread) => {
    if (locked || busyRef.current.has(thread.key)) return;
    const existing = draftFor(draftsRef.current, thread.key);
    onDraftChange?.(thread.key, openReplyDraft(thread, existing));
    openTextarea(thread.key);
  };

  const openTextarea = (key) => {
    scheduleCheck(() => {
      const card = findCard(key);
      const textarea = card?.querySelector('textarea[data-utas-teks]');
      if (!textarea) return false;
      textarea.focus();
      return document.activeElement === textarea;
    });
  };

  const handleTextChange = (thread, value) => {
    typingAtRef.current[thread.key] = Date.now();
    const existing = draftFor(draftsRef.current, thread.key);
    const next = {
      ...(existing || { mode: 'balas', open: true, text: '' }),
      open: true,
      text: value,
    };
    onDraftChange?.(thread.key, next);
  };

  const submitComposer = (thread) => {
    if (locked || busyRef.current.has(thread.key)) return;
    const draft = draftFor(draftsRef.current, thread.key);
    if (!draft) return;
    const raw = String(draft.text ?? '');
    if (!canSendDraft(raw)) return;
    const text = raw.trim();
    const isNote = draft.mode === 'catatan';
    const decision = isNote ? 'catatan' : 'perlu_perbaikan';
    runSave(thread.key, () => onAssess?.(thread, decision, text), {
      kind: isNote ? 'note' : 'reply',
      sentText: text,
      notice: isNote ? 'Catatan disimpan.' : 'Balasan masuk permintaan revisi.',
      focus: 'next',
    });
  };

  const handleTextareaKeyDown = (thread, event) => {
    if (event.key === 'Escape') {
      event.preventDefault();
      event.stopPropagation();
      closeComposer(thread.key, true);
      return;
    }
    if (event.key === 'Enter' && !event.shiftKey) {
      const composing = Boolean(
        event.nativeEvent?.isComposing
        || event.nativeEvent?.keyCode === 229
        || event.isComposing,
      );
      if (composing) return;
      event.preventDefault();
      event.stopPropagation();
      submitComposer(thread);
    }
  };

  const handleDoneChange = (thread, checked) => {
    if (locked || busyRef.current.has(thread.key)) return;
    setOptimisticDone((prev) => ({ ...prev, [thread.key]: checked }));
    runSave(
      thread.key,
      () => (checked ? onAssess?.(thread, 'terima', null) : onUndo?.(thread, 'card')),
      {
        kind: checked ? 'done' : 'undo',
        notice: checked ? 'Tanggapan ditandai selesai.' : 'Penilaian diurungkan.',
        undo: checked,
        focus: checked ? 'next' : 'card',
      },
    );
  };

  const handleUndoFromNotice = () => {
    const currentNotice = noticeRef.current;
    if (!currentNotice?.undoKey || locked) return;
    const key = currentNotice.undoKey;
    if (busyRef.current.has(key)) return;
    const thread = (threadsRef.current || []).find((t) => t && t.key === key);
    if (!thread) return;
    runSave(key, () => onUndo?.(thread, 'notice'), {
      kind: 'undo',
      notice: 'Penilaian diurungkan.',
      focus: 'card',
      fromNotice: true,
    });
  };

  const openMenu = (key, initialIndex = 0) => {
    if (locked || busyRef.current.has(key)) return;
    menuInitialFocusRef.current = initialIndex;
    setMenuOpenKey(key);
  };

  const closeMenu = (returnFocus) => {
    const key = menuOpenKey;
    setMenuOpenKey(null);
    if (!returnFocus || key == null) return;
    scheduleCheck(() => {
      const trigger = menuTriggerRefs.current.get(key)
        || findCard(key)?.querySelector('[data-utas-menu]');
      if (!trigger || trigger.disabled) return false;
      trigger.focus();
      return document.activeElement === trigger;
    });
  };

  const toggleMenu = (key) => {
    if (locked || busyRef.current.has(key)) return;
    if (menuOpenKey === key) {
      setMenuOpenKey(null);
    } else {
      openMenu(key, 0);
    }
  };

  const menuItems = () => {
    if (!menuRef.current) return [];
    return Array.from(menuRef.current.querySelectorAll('[role="menuitem"]'));
  };

  const focusMenuItem = (index) => {
    scheduleCheck(() => {
      const items = menuItems();
      if (items.length === 0) return false;
      const item = items[(index + items.length) % items.length];
      item.focus();
      return document.activeElement === item;
    });
  };

  const handleMenuTriggerKeyDown = (event, key) => {
    if (event.key === 'Escape' && menuOpenKey === key) {
      event.preventDefault();
      event.stopPropagation();
      closeMenu(true);
      return;
    }
    if (event.key === 'ArrowDown') {
      event.preventDefault();
      event.stopPropagation();
      if (menuOpenKey !== key) {
        openMenu(key, 0);
      } else {
        focusMenuItem(0);
      }
    } else if (event.key === 'ArrowUp') {
      event.preventDefault();
      event.stopPropagation();
      if (menuOpenKey !== key) {
        openMenu(key, -1);
      } else {
        focusMenuItem(-1);
      }
    }
  };

  const handleMenuKeyDown = (event) => {
    const items = menuItems();
    const currentIndex = items.indexOf(document.activeElement);
    if (event.key === 'Escape') {
      event.preventDefault();
      event.stopPropagation();
      closeMenu(true);
      return;
    }
    if (event.key === 'ArrowDown') {
      event.preventDefault();
      event.stopPropagation();
      if (items.length) items[(currentIndex + 1 + items.length) % items.length].focus();
    } else if (event.key === 'ArrowUp') {
      event.preventDefault();
      event.stopPropagation();
      if (items.length) items[(currentIndex - 1 + items.length) % items.length].focus();
    } else if (event.key === 'Home') {
      event.preventDefault();
      event.stopPropagation();
      if (items.length) items[0].focus();
    } else if (event.key === 'End') {
      event.preventDefault();
      event.stopPropagation();
      if (items.length) items[items.length - 1].focus();
    }
  };

  const chooseLater = (thread) => {
    setMenuOpenKey(null);
    runSave(thread.key, () => onAssess?.(thread, 'tinjau_nanti', null), {
      kind: 'later',
      notice: 'Ditandai tinjau nanti.',
      focus: 'menu',
    });
  };

  const chooseNote = (thread) => {
    setMenuOpenKey(null);
    if (locked || busyRef.current.has(thread.key)) return;
    const existing = draftFor(draftsRef.current, thread.key);
    onDraftChange?.(thread.key, openNoteDraft(existing));
    openTextarea(thread.key);
  };

  useEffect(() => {
    if (!menuOpenKey) return;
    const initialIndex = menuInitialFocusRef.current;
    menuInitialFocusRef.current = 0;
    scheduleCheck(() => {
      const items = menuItems();
      if (items.length === 0) return false;
      const item = items[(initialIndex + items.length) % items.length];
      item.focus();
      return document.activeElement === item;
    });
    const onDocPointerDown = (event) => {
      const target = isElement(event.target) ? event.target : null;
      if (!target) return;
      if (menuRef.current && menuRef.current.contains(target)) return;
      const trigger = menuTriggerRefs.current.get(menuOpenKey);
      if (trigger && trigger.contains(target)) return;
      setMenuOpenKey(null);
    };
    document.addEventListener('pointerdown', onDocPointerDown, true);
    const cleanup = () => document.removeEventListener('pointerdown', onDocPointerDown, true);
    activeCleanupsRef.current.add(cleanup);
    return () => {
      cleanup();
      activeCleanupsRef.current.delete(cleanup);
    };
  }, [menuOpenKey]);

  const renderCard = (thread) => {
    const key = thread.key;
    const draft = draftFor(drafts, key);
    const composerOpen = Boolean(draft?.open);
    const saving = isBusy(key);
    const disabledForCard = Boolean(locked) || saving;
    const error = (cardErrors && cardErrors[key]) || errors[key];
    const doneChecked = Object.prototype.hasOwnProperty.call(optimisticDone, key)
      ? Boolean(optimisticDone[key])
      : thread.status === 'selesai';
    const isActive = activeKey != null && key === activeKey;
    const history = Array.isArray(thread.history) ? thread.history : [];
    const answers = Array.isArray(thread.answers) ? thread.answers : [];
    const historyVisible = Boolean(historyOpen[key]);
    const request = thread.request || null;
    const requestInstruction = visibleInstruction(request);
    const isStudentNote = thread.kind === 'catatan_mahasiswa';
    const menuOpen = menuOpenKey === key;
    const otherLabel = otherDecisionLabel(thread.other_decision);
    const tinjauNanti = thread.own_assessment?.decision === 'tinjau_nanti';
    const savedNote = typeof thread.own_assessment?.note === 'string' && thread.own_assessment.note.trim() !== ''
      ? thread.own_assessment.note
      : null;
    const requestPage = request?.page_number != null;
    const requestMeta = request
      ? messageMeta(request, { page: requestPage ? request.page_number : null })
      : '';
    const replyButtonLabel = thread.status === 'masuk_revisi' ? 'Ubah tanggapan' : 'Beri tanggapan';

    // Akar utas: permintaan dosen, atau catatan mahasiswa tunggal tanpa permintaan.
    const noteAnswer = !request && isStudentNote && answers.length === 1 ? answers[0] : null;
    const root = request ? {
      tone: 'dosen',
      who: requestAuthor(thread),
      meta: requestMeta,
      page: requestPage ? request.page_number : null,
      pdfLabel: 'Lihat di PDF: komentar dosen',
      onPdf: () => onSelect?.(thread),
      text: request.text,
      instruction: requestInstruction,
    } : (noteAnswer ? {
      tone: 'student',
      who: 'Catatan mahasiswa',
      meta: messageMeta(noteAnswer, {
        page: noteAnswer.page_number ?? null,
        pageFallback: 'bukti tidak tersedia',
      }),
      page: noteAnswer.page_number ?? null,
      pdfLabel: 'Lihat di PDF: jawaban mahasiswa',
      onPdf: () => onSelect?.(thread, noteAnswer),
      text: noteAnswer.text,
      instruction: '',
    } : null);
    const replies = noteAnswer ? [] : answers;

    // Lebih dari dua balasan: yang lama dilipat di balik simpul utas.
    const repliesOpen = Boolean(answersOpen[key]);
    const collapsibleReplies = replies.length > 2;
    const hiddenRepliesCount = collapsibleReplies ? replies.length - 1 : 0;
    const shownReplies = collapsibleReplies && !repliesOpen ? replies.slice(-1) : replies;
    const replyOffset = replies.length - shownReplies.length;
    const replyPdfLabel = (index) => (replies.length > 1
      ? `Lihat di PDF: jawaban mahasiswa ${index + 1}`
      : 'Lihat di PDF: jawaban mahasiswa');

    const renderReplyItem = (item, itemKey, options = {}) => {
      const fromDosen = options.role === 'dosen';
      const page = item?.page_number != null ? item.page_number : null;
      const meta = messageMeta(item, { page });
      const onPdf = options.onPdf;
      return (
        <li className="review-threads__reply" key={itemKey}>
          <InitialBadge letter={fromDosen ? 'D' : 'M'} tone={fromDosen ? 'dosen' : 'student'} small />
          <div className="review-threads__reply-body">
            <p className="review-threads__reply-head">
              <b>{options.who || (fromDosen ? 'Dosen' : 'Mahasiswa')}</b>
              {meta ? <span className="review-threads__msg-meta">{meta}</span> : null}
              {page != null && onPdf ? (
                <button
                  type="button"
                  className="review-threads__pin"
                  data-utas-lihat
                  aria-label={options.pdfLabel || (fromDosen ? 'Lihat di PDF: komentar dosen' : 'Lihat di PDF: jawaban mahasiswa')}
                  disabled={Boolean(locked)}
                  onClick={onPdf}
                >
                  <MapPin size={14} aria-hidden="true" />
                  <span className="review-threads__tip" aria-hidden="true">Lihat di PDF</span>
                </button>
              ) : null}
            </p>
            {options.quote ? (
              <p className="review-threads__quote">Menanggapi: {options.quote}</p>
            ) : null}
            <p className="review-threads__text">{item.text}</p>
          </div>
        </li>
      );
    };

    const showEmptyAnswer = Boolean(request) && replies.length === 0;
    const hasThread = history.length > 0
      || shownReplies.length > 0
      || Boolean(savedNote)
      || composerOpen
      || showEmptyAnswer
      || (thread.assessable && !composerOpen);
    const threadClassName = `review-threads__thread${root ? '' : ' review-threads__thread--plain'}`;

    return (
      <article
        key={key}
        className={`review-threads__card${isActive ? ' review-threads__card--active' : ''}`}
        data-utas={key}
        aria-current={isActive ? 'true' : undefined}
        tabIndex={-1}
      >
        {root ? (
          <header className="review-threads__head">
            <InitialBadge letter={root.tone === 'dosen' ? 'D' : 'M'} tone={root.tone} />
            <div className="review-threads__id">
              <p className="review-threads__who">
                <b>{root.who}</b>
                {otherLabel && <span className="review-threads__badge">{otherLabel}</span>}
                {tinjauNanti && <span className="review-threads__badge review-threads__badge--later">Tinjau nanti</span>}
              </p>
              {(root.meta || root.page != null) && (
                <p className="review-threads__meta">
                  {root.meta ? <span>{root.meta}</span> : null}
                  {root.page != null ? (
                    <button
                      type="button"
                      className="review-threads__pin"
                      data-utas-lihat
                      aria-label={root.pdfLabel}
                      disabled={Boolean(locked)}
                      onClick={root.onPdf}
                    >
                      <MapPin size={14} aria-hidden="true" />
                      <span className="review-threads__tip" aria-hidden="true">Lihat di PDF</span>
                    </button>
                  ) : null}
                </p>
              )}
            </div>
          </header>
        ) : null}

        {root ? <p className="review-threads__text">{root.text}</p> : null}
        {root?.instruction ? (
          <p className="review-threads__instruction">Instruksi: {root.instruction}</p>
        ) : null}

        {hasThread && (
          <div className={threadClassName}>
            {history.length > 0 && (
              <button
                type="button"
                className="review-threads__more"
                data-utas-riwayat
                aria-expanded={historyVisible}
                onClick={() => setHistoryOpen((prev) => ({ ...prev, [key]: !prev[key] }))}
              >
                {historyVisible
                  ? <ChevronDown size={14} aria-hidden="true" />
                  : <ChevronRight size={14} aria-hidden="true" />}
                <span>
                  {historyVisible
                    ? `Sembunyikan ${history.length} pesan sebelumnya`
                    : `Lihat ${history.length} pesan sebelumnya`}
                </span>
              </button>
            )}

            {historyVisible && (
              <ul className="review-threads__replies" role="list">
                {history.map((item, index) => renderReplyItem(item, `${key}-h-${index}`, {
                  role: item.role === 'dosen' ? 'dosen' : 'mahasiswa',
                  who: item.role === 'dosen' ? 'Dosen' : 'Mahasiswa',
                }))}
              </ul>
            )}

            {hiddenRepliesCount > 0 && (
              <button
                type="button"
                className="review-threads__more"
                data-utas-balasan-lipat
                aria-expanded={repliesOpen}
                onClick={() => setAnswersOpen((prev) => ({ ...prev, [key]: !prev[key] }))}
              >
                {repliesOpen
                  ? <ChevronDown size={14} aria-hidden="true" />
                  : <ChevronRight size={14} aria-hidden="true" />}
                <span>
                  {repliesOpen
                    ? `Sembunyikan ${hiddenRepliesCount} balasan lain`
                    : `${hiddenRepliesCount} balasan lain`}
                </span>
              </button>
            )}

            {shownReplies.length > 0 && (
              <ul className="review-threads__replies" role="list">
                {shownReplies.map((answer, position) => {
                  const index = replyOffset + position;
                  const hasAnswerPage = answer.page_number != null;
                  return renderReplyItem(answer, `${key}-a-${index}-${answer.row_id ?? 'baris'}`, {
                    role: 'mahasiswa',
                    who: isStudentNote ? 'Catatan mahasiswa' : 'Mahasiswa',
                    quote: answer.dosen_text || '',
                    pdfLabel: replyPdfLabel(index),
                    onPdf: hasAnswerPage ? () => onSelect?.(thread, answer) : null,
                  });
                })}
              </ul>
            )}

            {showEmptyAnswer && (
              <p className="review-threads__empty-answer">Mahasiswa belum menjawab.</p>
            )}

            {savedNote && (
              <div className="review-threads__reply">
                <InitialBadge letter="D" tone="dosen" small />
                <div className="review-threads__reply-body">
                  <p className="review-threads__reply-head">
                    <b>
                      {thread.own_assessment?.decision === 'catatan' ? 'Catatan tersimpan' : 'Balasan tersimpan'}
                      {thread.status === 'masuk_revisi' ? ' · masuk permintaan revisi' : ''}
                    </b>
                  </p>
                  <p className="review-threads__text">{savedNote}</p>
                </div>
              </div>
            )}

            {thread.assessable && !composerOpen && (
              <div className="review-threads__actions">
                <button
                  type="button"
                  className="review-threads__icon"
                  data-utas-selesai
                  aria-label="Selesai"
                  aria-pressed={doneChecked}
                  disabled={disabledForCard}
                  onClick={() => handleDoneChange(thread, !doneChecked)}
                >
                  {doneChecked
                    ? <CircleCheck size={16} aria-hidden="true" />
                    : <Circle size={16} aria-hidden="true" />}
                  <span className="review-threads__tip" aria-hidden="true">Selesai</span>
                </button>
                <button
                  type="button"
                  className="review-threads__icon"
                  data-utas-balas
                  aria-label={replyButtonLabel}
                  disabled={disabledForCard}
                  onClick={() => handleReplyClick(thread)}
                >
                  <Reply size={16} aria-hidden="true" />
                  <span className="review-threads__tip" aria-hidden="true">{replyButtonLabel}</span>
                </button>
                <div className="review-threads__menu-wrap">
                  <button
                    type="button"
                    ref={(element) => {
                      if (element) menuTriggerRefs.current.set(key, element);
                      else menuTriggerRefs.current.delete(key);
                    }}
                    className="review-threads__icon"
                    data-utas-menu
                    aria-label="Aksi lain"
                    aria-haspopup="menu"
                    aria-expanded={menuOpen}
                    disabled={disabledForCard}
                    onClick={() => toggleMenu(key)}
                    onKeyDown={(event) => handleMenuTriggerKeyDown(event, key)}
                  >
                    <MoreHorizontal size={16} aria-hidden="true" />
                    <span className="review-threads__tip" aria-hidden="true">Aksi lain</span>
                  </button>
                  {menuOpen && (
                    <div
                      className="review-threads__menu"
                      role="menu"
                      ref={menuRef}
                      aria-label="Aksi lainnya"
                      onKeyDown={handleMenuKeyDown}
                    >
                      <button
                        type="button"
                        role="menuitem"
                        className="review-threads__menu-item"
                        disabled={disabledForCard}
                        onClick={() => chooseLater(thread)}
                      >
                        Tinjau nanti
                      </button>
                      <button
                        type="button"
                        role="menuitem"
                        className="review-threads__menu-item"
                        disabled={disabledForCard}
                        onClick={() => chooseNote(thread)}
                      >
                        Simpan sebagai catatan
                      </button>
                    </div>
                  )}
                </div>
              </div>
            )}

            {composerOpen && (
              <div className="review-threads__composer">
                <textarea
                  ref={(element) => {
                    if (element) textareaRefs.current.set(key, element);
                    else textareaRefs.current.delete(key);
                  }}
                  className="review-threads__textarea"
                  data-utas-teks
                  aria-label={draft.mode === 'catatan' ? 'Catatan' : 'Tanggapan'}
                  placeholder={draft.mode === 'catatan' ? 'Tulis catatan…' : 'Tulis yang masih perlu diperbaiki…'}
                  value={String(draft.text ?? '')}
                  maxLength={MAX_NOTE_LENGTH}
                  disabled={Boolean(locked)}
                  onChange={(event) => handleTextChange(thread, event.target.value)}
                  onKeyDown={(event) => handleTextareaKeyDown(thread, event)}
                />
                <div className="review-threads__composer-row">
                  <span className="review-threads__hint review-threads__hint--grow">
                    {draft.mode === 'catatan'
                      ? 'Enter untuk menyimpan · Shift+Enter baris baru'
                      : 'Enter untuk mengirim · Shift+Enter baris baru'}
                  </span>
                  <button
                    type="button"
                    className="review-threads__btn"
                    data-utas-batal
                    disabled={disabledForCard}
                    onClick={() => closeComposer(key, true)}
                  >
                    Batal
                  </button>
                  <button
                    type="button"
                    className="review-threads__btn review-threads__btn--primary"
                    data-utas-kirim
                    disabled={disabledForCard || !canSendDraft(draft.text)}
                    onClick={() => submitComposer(thread)}
                  >
                    {draft.mode === 'catatan' ? 'Simpan catatan' : 'Kirim tanggapan'}
                  </button>
                </div>
              </div>
            )}
          </div>
        )}

        {error && (
          <p className="review-threads__error" role="alert">{error}</p>
        )}

        {!thread.assessable && (
          <p className="review-threads__hint">
            Tanggapan ini tidak tertaut ke PDF. Nilai lewat Setujui atau Minta Revisi.
          </p>
        )}
      </article>
    );
  };

  return (
    <aside
      className="review-threads"
      data-utas-panel
      aria-label="Tinjau tanggapan"
      ref={panelRef}
    >
      <header className="review-threads__header">
        <h2 className="review-threads__title">Tinjau tanggapan</h2>
        <p className="review-threads__summary" data-utas-ringkasan role="status">{summaryText}</p>
        <div
          className="review-threads__progress"
          role="progressbar"
          aria-label="Kemajuan peninjauan"
          aria-valuemin={0}
          aria-valuemax={100}
          aria-valuenow={Math.round(progress * 100)}
        >
          <i style={{ transform: `scaleX(${progress})` }} />
        </div>
      </header>

      <div className="review-threads__body">
        {list.length === 0 ? (
          <p className="review-threads__empty">Belum ada tanggapan yang perlu ditinjau.</p>
        ) : GROUP_ORDER.map((groupKey) => {
          const items = groups[groupKey];
          if (!items || items.length === 0) return null;
          const open = Boolean(openGroups[groupKey]);
          return (
            <section
              key={groupKey}
              className={`review-threads__group review-threads__group--${groupKey}`}
              data-utas-grup={groupKey}
              aria-label={GROUP_LABELS[groupKey]}
            >
              <h3 className="review-threads__group-heading">
                <button
                  type="button"
                  className="review-threads__group-toggle"
                  data-utas-lipat
                  aria-expanded={open}
                  onClick={() => setOpenGroups((prev) => ({ ...prev, [groupKey]: !prev[groupKey] }))}
                >
                  {open ? <ChevronDown size={16} aria-hidden="true" /> : <ChevronRight size={16} aria-hidden="true" />}
                  <span>{GROUP_LABELS[groupKey]}</span>
                  <span className="review-threads__count">{items.length}</span>
                </button>
              </h3>
              <div className="review-threads__group-body" hidden={!open}>
                {items.map((thread) => renderCard(thread))}
              </div>
            </section>
          );
        })}
      </div>

      {notice && (
        <div className="review-threads__notice" role="status" data-utas-notice={notice.undoKey != null ? String(notice.undoKey) : ''}>
          <div className="review-threads__notice-body">
            <span className="review-threads__notice-text">{notice.message}</span>
            {(noticeErrors?.[notice.undoKey] || notice.error) && (
              <p className="review-threads__error review-threads__notice-error" role="alert">{noticeErrors?.[notice.undoKey] || notice.error}</p>
            )}
          </div>
          {notice.undoKey && (
            <button
              type="button"
              className="review-threads__undo"
              data-utas-urung
              disabled={Boolean(locked) || isBusy(notice.undoKey)}
              onClick={handleUndoFromNotice}
            >
              Urungkan
            </button>
          )}
        </div>
      )}

      <footer className="review-threads__footer">
        <p className="review-threads__status">{footerText}</p>
        <button
          type="button"
          ref={nextBtnRef}
          className="review-threads__next"
          data-utas-lanjut
          disabled={Boolean(locked)}
          onClick={() => onNext?.(nextTarget(requestCount))}
        >
          {nextButtonLabel(requestCount)}
        </button>
      </footer>
    </aside>
  );
}
