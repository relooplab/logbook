import React, { useCallback, useEffect, useId, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Check, CheckCheck, Copy, Loader2, Pencil, RotateCcw, Trash2, X } from 'lucide-react';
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

async function copyPlainText(text) {
  try {
    await navigator.clipboard.writeText(text);
    return true;
  } catch (e) {
    // Halaman tanpa HTTPS tidak punya Clipboard API.
    const area = document.createElement('textarea');
    area.value = text;
    area.style.position = 'fixed';
    area.style.opacity = '0';
    document.body.appendChild(area);
    area.select();
    const ok = document.execCommand('copy');
    area.remove();
    return ok;
  }
}

/** Tombol ikon dengan tooltip yang muncul saat hover dan fokus keyboard. */
function IconAction({ label, align = 'end', className = '', children, ...props }) {
  return (
    <button
      type="button"
      aria-label={label}
      className={`annotation-popup__icon annotation-room__tip-host ${className}`}
      {...props}
    >
      {children}
      <span className={`annotation-room__tip annotation-room__tip--${align}`} aria-hidden="true">{label}</span>
    </button>
  );
}

function HighlightPopup({ anchorRef, label, onClose, header, footer, children }) {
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
  const [copied, setCopied] = useState(null); // null | 'ok' | 'gagal'
  const [anchor, setAnchor] = useState(null);
  const [host] = useState(() => document.createElement('div'));
  const wasEditing = useRef(false);
  const triggerRef = useRef(null);
  const busyRef = useRef(false);
  const fieldId = useId();

  useEffect(() => {
    if (!copied) return undefined;
    const timer = window.setTimeout(() => setCopied(null), 2000);
    return () => window.clearTimeout(timer);
  }, [copied]);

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
    setOpen(true);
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

  async function handleCopy() {
    const text = (highlight.type === 'text' ? highlight.content?.text : null) || meta?.comment || highlight.content?.text || '';
    setCopied((await copyPlainText(text)) ? 'ok' : 'gagal');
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

    const footer = (
      <div className="annotation-popup__foot">
        {editingNow ? (
          <div className="annotation-popup__row">
            <button type="button" className="annotation-popup__text-btn" onClick={() => setEditing(false)}>
              Batal
            </button>
            <button
              type="button"
              className="annotation-popup__text-btn annotation-popup__text-btn--primary"
              onClick={handleEditSave}
              disabled={!editText.trim()}
              aria-busy={busy === 'edit'}
            >
              {busy === 'edit' ? 'Menyimpan…' : 'Simpan'}
            </button>
          </div>
        ) : (
          <div className="annotation-popup__row">
            <IconAction label={copied === 'ok' ? 'Disalin' : 'Salin teks'} align="start" className="annotation-popup__copy" onClick={handleCopy}>
              {copied === 'ok' ? <Check width={15} height={15} aria-hidden="true" /> : <Copy width={15} height={15} aria-hidden="true" />}
            </IconAction>
            {canResolve && (
              <IconAction
                label={busy === 'resolve' ? 'Memproses…' : resolveButtonLabel(meta, canReview)}
                aria-busy={busy === 'resolve'}
                onClick={handleResolve}
              >
                {busy === 'resolve' && <Loader2 width={15} height={15} className="animate-spin" aria-hidden="true" />}
                {busy !== 'resolve' && (resolveButtonLabel(meta, canReview) === 'Buka kembali'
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
                {busy === 'delete'
                  ? <Loader2 width={15} height={15} className="animate-spin" aria-hidden="true" />
                  : <Trash2 width={15} height={15} aria-hidden="true" />}
              </IconAction>
            )}
          </div>
        )}
        <span className="sr-only" role="status">
          {copied === 'ok' ? 'Teks disalin.' : ''}
        </span>
        {copied === 'gagal' && (
          <p className="annotation-popup__hint" role="alert">Gagal menyalin. Blok teksnya, lalu salin manual.</p>
        )}
      </div>
    );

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
          onClick={() => setOpen((v) => !v)}
        />
        {open && (
          <HighlightPopup
            anchorRef={triggerRef}
            label={`Catatan #${title}, halaman ${meta.page}`}
            onClose={close}
            header={header}
            footer={footer}
          >
            {editingNow ? (
              <div>
                <label htmlFor={`${fieldId}-ubah`} className="annotation-popup__label">Catatan</label>
                <textarea
                  id={`${fieldId}-ubah`}
                  rows={3}
                  autoFocus
                  data-escape="cancel"
                  value={editText}
                  maxLength={2000}
                  onChange={(e) => setEditText(e.target.value)}
                  onKeyDown={(e) => {
                    if (e.key === 'Enter' && !e.shiftKey) {
                      e.preventDefault();
                      handleEditSave();
                    } else if (e.key === 'Escape') {
                      setEditing(false);
                    }
                  }}
                  className="annotation-popup__field"
                />
                <p className="annotation-popup__hint">Enter = simpan · Shift+Enter = baris baru · Esc = batal</p>
              </div>
            ) : (
              <p className="annotation-popup__comment">{meta.comment || highlight.content?.text || ''}</p>
            )}

            <AnnotationConversation annotation={meta} currentUserId={currentUserId} />

            {showReplyBox && !editingNow && (
              <div>
                <label htmlFor={`${fieldId}-balas`} className="annotation-popup__label">Tanggapan</label>
                <textarea
                  id={`${fieldId}-balas`}
                  rows={2}
                  value={draft}
                  maxLength={2000}
                  onChange={(e) => setDraft(e.target.value)}
                  onKeyDown={(e) => {
                    if (e.key === 'Enter' && !e.shiftKey) {
                      e.preventDefault();
                      handleReply();
                    }
                  }}
                  className="annotation-popup__field"
                />
                <p className="annotation-popup__hint">Enter = kirim · Shift+Enter = baris baru</p>
                <div className="annotation-popup__row">
                  {hasNext && (
                    <button type="button" className="annotation-popup__text-btn" onClick={() => { close(true); onSkipNext?.(meta.id); }}>
                      Lewati →
                    </button>
                  )}
                  <button
                    type="button"
                    onClick={handleReply}
                    disabled={!draft.trim()}
                    aria-busy={busy === 'reply'}
                    className="annotation-popup__text-btn annotation-popup__text-btn--primary"
                  >
                    {busy === 'reply' ? 'Mengirim…' : 'Kirim tanggapan'}
                  </button>
                </div>
              </div>
            )}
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
