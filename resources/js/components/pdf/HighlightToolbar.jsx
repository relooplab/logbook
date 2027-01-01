import React, { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Check, CheckCheck, Loader2, Pencil, Reply, RotateCcw, SkipForward, Trash2, X } from 'lucide-react';
import AnnotationConversation from './AnnotationConversation.jsx';
import { ANNOTATION_STATUS_LABELS, feedbackToggleLabel } from './feedbackModel.js';
import { placePopup, releasePopup } from './popupPosition.js';

/**
 * Popup catatan pada sorotan. Toolbar bawaan library tidak dipakai: popup dan
 * tombol fokus keyboard digambar sendiri di lapisan konfigurasi halaman (di atas
 * lapisan teks PDF), pada koordinat kotak sorotan.
 *
 * Dibuka lewat klik/ketuk sorotan atau Enter pada tombol fokusnya; ditutup lewat
 * klik di luar, tombol tutup, atau Esc.
 */

export const STATUS_META = {
  open: { label: ANNOTATION_STATUS_LABELS.open, bg: '#C9A97E' },
  addressed: { label: ANNOTATION_STATUS_LABELS.addressed, bg: '#D97706' },
  resolved: { label: ANNOTATION_STATUS_LABELS.resolved, bg: '#7C9473' },
};

export function resolveButtonLabel(meta, canReview) {
  return feedbackToggleLabel(meta, canReview);
}

/** Sisipkan wadah sesuai letak sorotan, agar urutan Tab mengikuti halaman. */
function insertByPosition(layer, host, top, left) {
  host.dataset.markTop = String(top);
  host.dataset.markLeft = String(left);
  const next = Array.from(layer.children).find((el) => el !== host && el.dataset.markTop !== undefined
    && (Number(el.dataset.markTop) > top || (Number(el.dataset.markTop) === top && Number(el.dataset.markLeft) > left)));
  layer.insertBefore(host, next || null);
}

/** Lapisan yang sama dengan yang dipakai library untuk toolbar sorotan. */
function findOrCreateConfigLayer(anchor) {
  const page = anchor?.closest('.page');
  if (!page) return null;
  let layer = Array.from(page.children).find((el) => el.classList.contains('PdfHighlighter__config-layer'));
  if (!layer) {
    layer = page.ownerDocument.createElement('div');
    layer.className = 'PdfHighlighter__config-layer';
    page.appendChild(layer);
  }
  return layer;
}

/** Tombol ikon dengan tooltip yang muncul saat hover dan fokus keyboard. */
function IconAction({ label, tip = label, align = 'end', className = '', children, ...props }) {
  return (
    <button
      type="button"
      aria-label={label}
      className={`annotation-popup__icon annotation-room__tip-host ${className}`}
      {...props}
    >
      {children}
      <span className={`annotation-room__tip annotation-room__tip--${align}`} aria-hidden="true">{tip}</span>
    </button>
  );
}

/** Kolom ketik yang tingginya mengikuti isi. */
function AutoField({ value, fieldRef, ...props }) {
  const ref = useRef(null);
  useLayoutEffect(() => {
    const el = ref.current;
    if (!el) return;
    el.style.height = 'auto';
    el.style.height = `${el.scrollHeight + el.offsetHeight - el.clientHeight}px`;
  }, [value]);
  return (
    <textarea
      ref={(el) => { ref.current = el; fieldRef?.(el); }}
      rows={1}
      value={value}
      maxLength={2000}
      className="annotation-popup__field"
      {...props}
    />
  );
}

function HighlightPopup({ anchorRef, label, onClose, header, composer, footer, children }) {
  const ref = useRef(null);
  const bodyRef = useRef(null);
  const closeRef = useRef(onClose);
  closeRef.current = onClose;
  const [scroll, setScroll] = useState({ scrollable: false, more: false });

  useLayoutEffect(() => {
    const popup = ref.current;
    if (!popup) return undefined;
    const stage = popup.closest('.annotation-room__stage');
    const viewer = popup.closest('.PdfHighlighter');
    const place = () => placePopup(popup, anchorRef.current);
    place();
    // Isi popup berubah tinggi saat membalas atau mengubah catatan.
    const observer = typeof ResizeObserver === 'function' ? new ResizeObserver(place) : null;
    observer?.observe(popup);
    window.addEventListener('resize', place);
    // Klik pada mode baca juga menggulir ke sorotan; ikuti selama guliran itu.
    viewer?.addEventListener('scroll', place, true);
    const settle = window.setTimeout(() => viewer?.removeEventListener('scroll', place, true), 800);
    // Ke tombol pertama, bukan wadahnya: perangkap fokus ruang anotasi
    // menganggap wadah di luar daftar dan Tab akan melompat ke bilah atas.
    if (!popup.contains(document.activeElement)) {
      (popup.querySelector('button') || popup).focus({ preventScroll: true });
    }
    return () => {
      window.clearTimeout(settle);
      observer?.disconnect();
      window.removeEventListener('resize', place);
      viewer?.removeEventListener('scroll', place, true);
      releasePopup(stage);
    };
  }, [anchorRef]);

  // Petunjuk bahwa isi masih berlanjut di bawah.
  useLayoutEffect(() => {
    const body = bodyRef.current;
    if (!body) return undefined;
    const update = () => {
      const scrollable = body.scrollHeight > body.clientHeight + 1;
      const more = body.scrollTop + body.clientHeight < body.scrollHeight - 1;
      setScroll((s) => (s.scrollable === scrollable && s.more === more ? s : { scrollable, more }));
    };
    update();
    body.addEventListener('scroll', update);
    const observer = typeof ResizeObserver === 'function' ? new ResizeObserver(update) : null;
    observer?.observe(body);
    if (body.firstElementChild) observer?.observe(body.firstElementChild);
    return () => {
      body.removeEventListener('scroll', update);
      observer?.disconnect();
    };
  }, []);

  useEffect(() => {
    // Dialog konfirmasi menangani klik dan Esc-nya sendiri.
    const inDialog = () => !!document.querySelector('[data-room-overlay]');
    const inside = (target) => !!ref.current?.contains(target) || !!anchorRef.current?.contains(target);
    let startedInside = false;
    const onPointerDown = (e) => { startedInside = inside(e.target); };
    // `click`, bukan `pointerdown`: menggulir halaman di ponsel tidak menutup popup.
    const onClick = (e) => {
      const fromInside = startedInside || inside(e.target);
      startedInside = false;
      if (inDialog() || fromInside) return;
      closeRef.current(false);
    };
    const onKey = (e) => {
      if (e.key !== 'Escape' || inDialog()) return;
      // Esc di kolom ubah catatan membatalkan ubahan, bukan menutup popup.
      if (inside(e.target) && e.target.dataset?.escape === 'cancel') return;
      e.preventDefault();
      const active = document.activeElement;
      closeRef.current(inside(active) || active === document.body);
    };
    document.addEventListener('pointerdown', onPointerDown, true);
    document.addEventListener('click', onClick, true);
    document.addEventListener('keydown', onKey, true);
    return () => {
      document.removeEventListener('pointerdown', onPointerDown, true);
      document.removeEventListener('click', onClick, true);
      document.removeEventListener('keydown', onKey, true);
    };
  }, [anchorRef]);

  return (
    <div
      ref={ref}
      role="dialog"
      aria-label={label}
      tabIndex={-1}
      className="annotation-popup"
      onClick={(e) => e.stopPropagation()}
      // Memblok teks catatan bukan sorotan PDF: jangan sampai pustaka memunculkan "Tambah komentar".
      onPointerUp={(e) => e.stopPropagation()}
    >
      {header}
      <div
        ref={bodyRef}
        className="annotation-popup__body"
        data-more={scroll.more ? 'true' : undefined}
        {...(scroll.scrollable ? { tabIndex: 0, role: 'region', 'aria-label': 'Isi catatan' } : {})}
      >
        <div>{children}</div>
      </div>
      {composer}
      {footer}
    </div>
  );
}

export function useAnnotationControls(highlight, meta, {
  canReview, canReply, canDiscuss, currentUserId, onReply, onToggleResolve, onDelete, onEdit, onSkipNext, hasNext,
  permissions = null, statusLabels = null, number = null, readOnly = false,
}) {
  const [open, setOpen] = useState(false);
  const [draft, setDraft] = useState('');
  const [busy, setBusy] = useState(null); // 'reply' | 'resolve' | 'delete' | 'edit' | null
  const [editing, setEditing] = useState(false);
  const [editText, setEditText] = useState('');
  const [replyOpen, setReplyOpen] = useState(false);
  const [anchor, setAnchor] = useState(null);
  const [host] = useState(() => document.createElement('div'));
  const wasEditing = useRef(false);
  const focusReplyRef = useRef(false);
  const triggerRef = useRef(null);
  const busyRef = useRef(false);

  const statusKey = STATUS_META[meta?.resolutionStatus] ? meta.resolutionStatus : 'open';
  const status = { ...STATUS_META[statusKey], label: statusLabels?.[statusKey] || STATUS_META[statusKey].label };
  // Aksi popup mengikuti kartu di panel (AnnotationSidebar), agar keduanya tidak berbeda.
  const may = (name, fallback) => {
    if (readOnly) return false;
    return typeof permissions?.[name] === 'function' ? !!permissions[name](meta) : fallback;
  };
  const isAuthor = currentUserId != null && meta?.userId != null && String(currentUserId) === String(meta.userId);
  const showReplyBox = may('canReply', canDiscuss);
  const canEdit = may('canEdit', isAuthor);
  const canResolve = may('canResolve', true);
  const canDelete = may('canDelete', true);

  // Kolom ubah hilang setelah simpan/batal; fokus kembali ke tombol Ubah.
  useEffect(() => {
    const lost = !document.activeElement || document.activeElement === document.body;
    if (wasEditing.current && !editing && lost) host.querySelector('[data-popup-edit]')?.focus({ preventScroll: true });
    wasEditing.current = editing;
  }, [editing, host]);

  const close = useCallback((restoreFocus) => {
    setOpen(false);
    if (restoreFocus) triggerRef.current?.focus({ preventScroll: true });
  }, []);

  // Klik pada sorotan; dilewati bila pengguna sedang memblok teks.
  function openFromHighlight() {
    if (window.getSelection && !window.getSelection().isCollapsed) return;
    openPopup();
  }

  // Draf yang belum terkirim langsung tampil lagi.
  function openPopup() {
    if (!open) setReplyOpen(draft.trim() !== '');
    setOpen(true);
  }

  function toggleReply() {
    focusReplyRef.current = !replyOpen;
    setReplyOpen(!replyOpen);
  }

  function focusReply(el) {
    if (!el || !focusReplyRef.current) return;
    focusReplyRef.current = false;
    el.focus({ preventScroll: true });
  }

  /** Satu aksi pada satu waktu; tombol tidak di-disable agar fokus tidak hilang. */
  async function run(kind, action) {
    if (busyRef.current || !meta) return false;
    busyRef.current = true;
    if (kind !== 'delete') setBusy(kind);
    try {
      return await action();
    } finally {
      busyRef.current = false;
      setBusy(null);
    }
  }

  async function handleReply() {
    const text = draft.trim();
    if (!text) return;
    if (await run('reply', () => onReply(meta.id, text))) {
      setDraft('');
      close(true);
    }
  }

  const handleResolve = () => run('resolve', () => onToggleResolve(meta.id));

  async function handleDelete() {
    const host = triggerRef.current?.closest('[tabindex]');
    // Status "memproses" baru dipasang setelah dialog dikonfirmasi.
    if (await run('delete', () => onDelete(meta.id, () => setBusy('delete')))) {
      host?.focus({ preventScroll: true });
    }
  }

  function startEdit() {
    if (!meta || !canEdit) return;
    setEditText(meta.comment || '');
    setEditing(true);
  }

  async function handleEditSave() {
    const text = editText.trim();
    if (!text) return;
    if (await run('edit', () => onEdit(meta.id, text))) setEditing(false);
  }

  const rect = highlight?.position?.boundingRect;
  const markTop = rect?.top;
  const markLeft = rect?.left;
  // Diperiksa setiap render (seperti library): saat zoom, PDF.js membangun ulang
  // halaman dan lapisannya.
  useEffect(() => {
    const attach = () => {
      const layer = findOrCreateConfigLayer(anchor);
      if (layer && host.parentNode !== layer) insertByPosition(layer, host, markTop, markLeft);
      return !!layer;
    };
    if (attach()) return undefined;
    const frame = window.requestAnimationFrame(attach);
    return () => window.cancelAnimationFrame(frame);
  });
  useEffect(() => () => host.remove(), [host]);

  const title = number ?? meta?.id;
  const editingNow = editing && canEdit;

  let mark = null;
  if (meta && rect) {
    const author = meta.user || (readOnly ? (meta.isDosen ? 'Dosen' : 'Mahasiswa') : '');
    const snippet = String(meta.comment || '').slice(0, 60);

    const header = (
      <div className="annotation-popup__head">
        <span className="annotation-popup__dot" style={{ backgroundColor: status.bg }} aria-hidden="true" />
        <p className="annotation-popup__title">
          {status.label} · #{title}{author ? ` · ${author}` : ''}
        </p>
        <IconAction label="Tutup" onClick={() => close(true)}>
          <X width={15} height={15} aria-hidden="true" />
        </IconAction>
      </div>
    );

    const replyShown = showReplyBox && replyOpen && !editingNow;
    const skipShown = showReplyBox && hasNext;
    const resolveLabel = resolveButtonLabel(meta, canReview);
    const spinner = <Loader2 width={15} height={15} className="animate-spin" aria-hidden="true" />;

    const footer = !editingNow && (showReplyBox || canResolve || canEdit || canDelete) ? (
      <div className="annotation-popup__row">
        {skipShown && (
          <IconAction
            label="Lewati"
            align="start"
            className="annotation-popup__skip"
            onClick={() => { close(true); onSkipNext?.(meta.id); }}
          >
            <SkipForward width={15} height={15} aria-hidden="true" />
          </IconAction>
        )}
        {showReplyBox && (
          <IconAction
            label={busy === 'reply' ? 'Mengirim…' : 'Beri tanggapan'}
            tip={busy === 'reply' ? 'Mengirim…' : 'Beri tanggapan (Enter = kirim)'}
            aria-expanded={replyShown}
            aria-busy={busy === 'reply'}
            onClick={toggleReply}
          >
            {busy === 'reply' ? spinner : <Reply width={15} height={15} aria-hidden="true" />}
          </IconAction>
        )}
        {canResolve && (
          <IconAction
            label={busy === 'resolve' ? 'Memproses…' : resolveLabel}
            aria-busy={busy === 'resolve'}
            onClick={handleResolve}
          >
            {busy === 'resolve' && spinner}
            {busy !== 'resolve' && (resolveLabel === 'Buka kembali'
              ? <RotateCcw width={15} height={15} aria-hidden="true" />
              : <CheckCheck width={15} height={15} aria-hidden="true" />)}
          </IconAction>
        )}
        {canEdit && (
          <IconAction label="Ubah" onClick={startEdit} data-popup-edit>
            <Pencil width={15} height={15} aria-hidden="true" />
          </IconAction>
        )}
        {canDelete && (
          <IconAction
            label={busy === 'delete' ? 'Memproses…' : 'Hapus'}
            aria-busy={busy === 'delete'}
            className="annotation-popup__icon--danger"
            onClick={handleDelete}
          >
            {busy === 'delete' ? spinner : <Trash2 width={15} height={15} aria-hidden="true" />}
          </IconAction>
        )}
      </div>
    ) : null;

    let composer = null;
    if (editingNow) {
      composer = (
        <div className="annotation-popup__composer">
          <AutoField
            aria-label="Catatan"
            autoFocus
            data-escape="cancel"
            enterKeyHint="done"
            value={editText}
            onChange={(e) => setEditText(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) {
                e.preventDefault();
                handleEditSave();
              } else if (e.key === 'Escape') {
                setEditing(false);
              }
            }}
          />
          <IconAction label="Batal" onClick={() => setEditing(false)}>
            <X width={15} height={15} aria-hidden="true" />
          </IconAction>
          <IconAction
            label={busy === 'edit' ? 'Menyimpan…' : 'Simpan'}
            className="annotation-popup__icon--primary"
            disabled={!editText.trim()}
            aria-busy={busy === 'edit'}
            onClick={handleEditSave}
          >
            {busy === 'edit' ? spinner : <Check width={15} height={15} aria-hidden="true" />}
          </IconAction>
        </div>
      );
    } else if (replyShown) {
      composer = (
        <div className="annotation-popup__composer">
          <AutoField
            aria-label="Tanggapan"
            aria-keyshortcuts="Enter"
            enterKeyHint="send"
            placeholder="Tulis…"
            fieldRef={focusReply}
            readOnly={busy === 'reply'}
            aria-busy={busy === 'reply'}
            value={draft}
            onChange={(e) => setDraft(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) {
                e.preventDefault();
                handleReply();
              }
            }}
          />
        </div>
      );
    }

    mark = (
      <div
        className="annotation-mark"
        style={{ left: rect.left, top: rect.top, width: rect.width, height: rect.height }}
      >
        <button
          ref={triggerRef}
          type="button"
          className="annotation-mark__key"
          aria-haspopup="dialog"
          aria-expanded={open}
          aria-label={`Buka catatan ${title} (${status.label})${snippet ? `: ${snippet}` : ''}`}
          onClick={() => (open ? setOpen(false) : openPopup())}
        />
        {open && (
          <HighlightPopup
            anchorRef={triggerRef}
            label={`Catatan #${title}, halaman ${meta.page}`}
            onClose={close}
            header={header}
            composer={composer}
            footer={footer}
          >
            {!editingNow && (
              <p className="annotation-popup__comment">{meta.comment || highlight.content?.text || ''}</p>
            )}
            <AnnotationConversation annotation={meta} currentUserId={currentUserId} />
          </HighlightPopup>
        )}
      </div>
    );
  }

  return {
    openFromHighlight,
    mark: (
      <>
        <span ref={setAnchor} hidden />
        {mark ? createPortal(mark, host) : null}
      </>
    ),
  };
}
