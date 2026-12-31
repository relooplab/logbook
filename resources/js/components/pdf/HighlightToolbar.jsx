import React, { useState } from 'react';
import { MessageSquare } from 'lucide-react';
import AnnotationConversation from './AnnotationConversation.jsx';
import { ANNOTATION_STATUS_LABELS, feedbackToggleLabel } from './feedbackModel.js';

/**
 * Kontrol komentar ala example-app yang menempel pada toolbar bawaan
 * highlight via slot `extraButtons` / `extraPanel` (TextHighlight & AreaHighlight).
 *
 * Panel berisi detail anotasi kampus: penulis, komentar dosen, tanggapan
 * mahasiswa, form tanggapan (pemilik), tombol Tandai sebagai ditinjau/Buka kembali & Hapus.
 */

export const STATUS_META = {
  open: { label: ANNOTATION_STATUS_LABELS.open, bg: '#C9A97E' },
  addressed: { label: ANNOTATION_STATUS_LABELS.addressed, bg: '#D97706' },
  resolved: { label: ANNOTATION_STATUS_LABELS.resolved, bg: '#7C9473' },
};

export function resolveButtonLabel(meta, canReview) {
  return feedbackToggleLabel(meta, canReview);
}

export function useAnnotationControls(highlight, meta, { canReview, canReply, canDiscuss, currentUserId, onReply, onToggleResolve, onDelete, onEdit, onSkipNext, hasNext }) {
  const [open, setOpen] = useState(false);
  const [draft, setDraft] = useState('');
  const [busy, setBusy] = useState(null); // 'reply' | 'resolve' | 'delete' | 'edit' | null
  const [editing, setEditing] = useState(false);
  const [editText, setEditText] = useState('');

  const status = STATUS_META[meta?.resolutionStatus] || STATUS_META.open;
  const showReplyBox = canDiscuss;
  const canEdit = currentUserId != null && meta?.userId != null && String(currentUserId) === String(meta.userId);

  async function handleReply() {
    const text = draft.trim();
    if (!text || busy || !meta) return;
    setBusy('reply');
    const ok = await onReply(meta.id, text);
    setBusy(null);
    if (ok) {
      setDraft('');
      setOpen(false);
    }
  }

  async function handleResolve() {
    if (busy || !meta) return;
    setBusy('resolve');
    await onToggleResolve(meta.id);
    setBusy(null);
  }

  async function handleDelete() {
    if (busy || !meta) return;
    setBusy('delete');
    await onDelete(meta.id);
    setBusy(null);
  }

  function startEdit() {
    if (!meta || !canEdit) return;
    setEditText(meta.comment || '');
    setEditing(true);
  }

  async function handleEditSave() {
    const text = editText.trim();
    if (!text || busy || !meta) return;
    setBusy('edit');
    const ok = await onEdit(meta.id, text);
    setBusy(null);
    if (ok) setEditing(false);
  }

  const button = (
    <button
      type="button"
      aria-label="Tanggapan pada tandaan"
      
      onClick={(e) => {
        e.stopPropagation();
        setOpen((v) => !v);
      }}
      className="relative flex items-center justify-center rounded p-1 hover:bg-black/10"
    >
      <MessageSquare width={16} height={16} aria-hidden="true" />
      {meta?.resolutionStatus === 'open' && (
        <span className="absolute top-0.5 right-0.5 h-1.5 w-1.5 rounded-full" style={{ backgroundColor: '#D97706' }} aria-hidden="true" />
      )}
    </button>
  );

  const panel = open && meta ? (
    <div
      className="min-w-72 max-w-[85vw] max-h-[min(70vh,36rem)] overflow-y-auto rounded-md border border-border bg-bg-surface p-3 text-left shadow-lg"
      onClick={(e) => e.stopPropagation()}
    >
      <div className="mb-1.5 flex items-center justify-between gap-2">
        <span className="text-xs font-semibold text-text-primary">
          Tandaan #{meta.id} · Hal. {meta.page}
        </span>
        <span className="text-xs px-1.5 py-0.5 rounded text-white shrink-0" style={{ backgroundColor: status.bg }}>
          {status.label}
        </span>
      </div>
      {meta.user && <p className="text-xs text-text-secondary mb-1">{meta.user}</p>}
      {editing ? (
        <div className="mb-2">
          <textarea
            rows={3}
            autoFocus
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
            placeholder="Ubah komentar… lalu Enter"
            className="w-full resize max-h-48 max-w-full rounded-md border border-border bg-bg-surface px-2.5 py-1.5 text-sm placeholder:text-text-secondary focus:outline-none focus:ring-2 focus:ring-brand"
          />
          <p className="text-xs text-text-secondary">Enter = simpan · Shift+Enter = baris baru · Esc = batal</p>
          <div className="mt-1 flex gap-2">
            <button
              type="button"
              onClick={handleEditSave}
              disabled={busy === 'edit' || !editText.trim()}
              className="px-2.5 py-1 rounded-md bg-brand text-on-accent text-xs font-semibold disabled:opacity-50"
            >
              {busy === 'edit' ? 'Menyimpan…' : 'Simpan'}
            </button>
            <button
              type="button"
              onClick={() => setEditing(false)}
              disabled={busy === 'edit'}
              className="px-2.5 py-1 rounded-md bg-bg-panel text-xs disabled:opacity-50"
            >
              Batal
            </button>
          </div>
        </div>
      ) : (
        <p className="text-sm mb-2 break-words [overflow-wrap:anywhere] whitespace-pre-wrap">{meta.comment}</p>
      )}

      <AnnotationConversation annotation={meta} currentUserId={currentUserId} />

      {showReplyBox && (
        <div className="mb-2">
          <textarea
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
                    placeholder="Tulis tanggapan… lalu Enter"
                    className="w-full resize max-h-48 max-w-full rounded-md border border-border bg-bg-surface px-2.5 py-1.5 text-sm placeholder:text-text-secondary focus:outline-none focus:ring-2 focus:ring-brand"
          />
          <div className="mt-1 flex items-center gap-2">
            <button
              type="button"
              onClick={handleReply}
              disabled={busy === 'reply' || !draft.trim()}
              className="px-2.5 py-1 rounded-md bg-brand text-on-accent text-xs font-semibold disabled:opacity-50"
            >
              {busy === 'reply' ? 'Mengirim…' : 'Kirim tanggapan'}
            </button>
            {hasNext && (
              <button type="button" onClick={() => onSkipNext?.(meta.id)} className="text-xs text-text-secondary hover:underline">
                Lewati →
              </button>
            )}
          </div>
        </div>
      )}

      <div className="flex items-center gap-1.5">
        <button
          type="button"
          onClick={handleResolve}
          disabled={busy === 'resolve'}
          className="px-2.5 py-1 rounded-md bg-sand text-on-accent text-xs font-semibold disabled:opacity-50"
        >
          {busy === 'resolve' ? '…' : resolveButtonLabel(meta, canReview)}
        </button>
        {canEdit && !editing && (
          <button
            type="button"
            onClick={startEdit}
            disabled={!!busy}
            className="px-2.5 py-1 rounded-md bg-bg-panel text-xs font-semibold disabled:opacity-50"
          >
            Ubah
          </button>
        )}
        <button
          type="button"
          onClick={handleDelete}
          disabled={busy === 'delete'}
          className="px-2.5 py-1 rounded-md bg-status-danger text-on-accent text-xs font-semibold disabled:opacity-50"
        >
          {busy === 'delete' ? '…' : 'Hapus'}
        </button>
        <button
          type="button"
          onClick={() => setOpen(false)}
          className="ml-auto px-2.5 py-1 rounded-md bg-bg-panel text-xs"
        >
          Tutup
        </button>
      </div>
    </div>
  ) : null;

  return { button, panel };
}
