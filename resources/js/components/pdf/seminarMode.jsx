/**
 * Mode materi seminar pada viewer anotasi (PdfViewerApp).
 *
 * Catatan dosen bersifat pribadi sampai dipilih lalu dikirim lewat
 * "Minta Revisi". Aktif hanya bila halaman mengirim `PDF_VIEWER_DATA.seminar`;
 * tanpa itu seluruh nilai di sini tidak dipakai viewer logbook.
 */
import React, { useCallback, useEffect, useRef, useState } from 'react';
import { FileText, Send, Trash2, X } from 'lucide-react';

const STATUS_LABELS = { open: 'Pribadi', resolved: 'Terkirim' };
const STATUS_FILTERS = [['all', 'Semua'], ['open', 'Pribadi'], ['resolved', 'Terkirim']];

const isSent = (annotation) => annotation?.resolutionStatus === 'resolved';

function Dialog({ label, icon, onClose, children }) {
  useEffect(() => {
    const onKey = (event) => {
      if (event.key !== 'Escape') return;
      event.preventDefault();
      event.stopPropagation();
      onClose();
    };
    document.addEventListener('keydown', onKey, true);
    return () => document.removeEventListener('keydown', onKey, true);
  }, [onClose]);

  return (
    <div className="annotation-room__dialog-scrim" role="dialog" aria-modal="true" aria-label={label} data-room-overlay tabIndex={-1}>
      <div className="annotation-room__dialog">
        <div className="annotation-room__dialog-head">
          <h2>{icon} {label}</h2>
          <button type="button" onClick={onClose} aria-label="Tutup" className="annotation-room__icon-btn">
            <X className="h-4 w-4" aria-hidden="true" />
          </button>
        </div>
        <div className="annotation-room__dialog-body">{children}</div>
      </div>
    </div>
  );
}

export default function useSeminarMode(config, { annotations, setAnnotations, fromItem, csrf, enqueueMutation, hasUnsavedEdits }) {
  const enabled = !!config;
  const [picked, setPicked] = useState(() => new Set());
  const [sendOpen, setSendOpen] = useState(false);
  const [message, setMessage] = useState('');
  const [sending, setSending] = useState(false);
  const [sendError, setSendError] = useState('');
  const [sentUrl, setSentUrl] = useState('');
  const [tipDirty, setTipDirty] = useState(false);
  const [deleting, setDeleting] = useState(null); // { id, resolve }
  const deletingRef = useRef(null);
  deletingRef.current = deleting;

  const blockedReason = config?.sendBlockedReason || null;
  const pickable = annotations.filter((a) => !isSent(a));
  const pickedIds = blockedReason ? [] : pickable.filter((a) => picked.has(a.id)).map((a) => a.id);

  // Teks yang belum tersimpan hilang bila halaman ditutup.
  const dirty = enabled && (tipDirty || hasUnsavedEdits || message.trim() !== '');
  useEffect(() => {
    if (!dirty) return undefined;
    const warn = (event) => {
      event.preventDefault();
      event.returnValue = '';
    };
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, [dirty]);

  const closeSend = useCallback(() => {
    setSendOpen(false);
    setSendError('');
  }, []);

  const answerDelete = useCallback((confirmed) => {
    deletingRef.current?.resolve(confirmed);
    setDeleting(null);
  }, []);
  const cancelDelete = useCallback(() => answerDelete(false), [answerDelete]);
  const confirmDelete = useCallback((id) => new Promise((resolve) => setDeleting({ id, resolve })), []);

  function send() {
    if (sending || !pickedIds.length) return;
    setSending(true);
    setSendError('');
    enqueueMutation(async () => {
      try {
        const res = await fetch(config.sendUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
          credentials: 'same-origin',
          body: JSON.stringify({ note_ids: pickedIds, message: message.trim() }),
        });
        const data = await res.json().catch(() => null);
        if (res.status === 401 || res.status === 419) throw new Error('Sesi berakhir. Muat ulang halaman, lalu login kembali.');
        if (!res.ok) {
          const first = data?.errors ? Object.values(data.errors)[0]?.[0] : null;
          throw new Error(first || data?.message || `Gagal mengirim (HTTP ${res.status}).`);
        }
        setAnnotations(data.notes.map(fromItem));
        setPicked(new Set());
        setMessage('');
        setSentUrl(data.entry_url);
        setSendOpen(false);
      } catch (e) {
        setSendError(e.message);
      } finally {
        setSending(false);
      }
    });
  }

  if (!enabled) return { enabled: false };

  const studentName = config.studentName || 'mahasiswa';
  const toggle = (id) => setPicked((current) => {
    const next = new Set(current);
    if (next.has(id)) next.delete(id);
    else next.add(id);
    return next;
  });

  const primary = {
    label: `Minta Revisi (${pickedIds.length})`,
    icon: <Send className="h-4 w-4" aria-hidden="true" />,
    disabled: pickedIds.length === 0,
    title: blockedReason || (pickedIds.length ? undefined : 'Pilih catatan yang akan dikirim'),
    tool: 'seminar-send',
    onClick: () => setSendOpen(true),
  };

  const sidebarProps = {
    statusLabels: STATUS_LABELS,
    statusFilters: STATUS_FILTERS,
    permissions: {
      canReply: () => false,
      canResolve: () => false,
      canEdit: (a) => !isSent(a),
      canDelete: (a) => !isSent(a),
    },
    emptyHint: 'Blok tulisan atau seret kotak di PDF untuk menandai. Catatan hanya terlihat oleh Anda sampai dikirim.',
    listHeader: annotations.length ? (
      <div className="annotation-seminar__head">
        {pickable.length && !blockedReason ? (
          <label className="annotation-seminar__check">
            <input
              type="checkbox"
              checked={pickedIds.length === pickable.length}
              onChange={(e) => setPicked(new Set(e.target.checked ? pickable.map((a) => a.id) : []))}
            />
            Pilih semua yang belum dikirim ({pickable.length})
          </label>
        ) : null}
        <p className="annotation-card__hint">Catatan hanya terlihat oleh Anda sampai dikirim.</p>
      </div>
    ) : null,
    renderCardExtra: (a) => {
      if (isSent(a)) {
        return a.entryUrl ? <a href={a.entryUrl} className="annotation-seminar__link">Lihat entri revisi</a> : null;
      }
      if (blockedReason) return null;
      return (
        <label className="annotation-seminar__check">
          <input type="checkbox" checked={picked.has(a.id)} onChange={() => toggle(a.id)} />
          Kirim ke mahasiswa
        </label>
      );
    },
  };

  // Versi materi mengikuti pola "ganti berkas" di menu ⋯.
  const versions = config.versions || [];
  const menuItems = versions.length > 1
    ? [
      ...versions.map((version) => ({
        key: `version-${version.id}`,
        label: version.label,
        tool: 'seminar-version',
        pressed: !!version.active,
        on: !!version.active,
        onClick: () => { if (!version.active) window.location.assign(version.url); },
        icon: <FileText className="h-4 w-4" aria-hidden="true" />,
      })),
      { type: 'separator' },
    ]
    : [];

  const banners = (
    <>
      {config.hasNewerVersion && (
        <div className="annotation-banner annotation-banner--pending" role="status">
          <span>Mahasiswa sudah mengganti materi. Anda melihat versi lama.</span>
          <a href={config.currentUrl} className="annotation-seminar__link">Buka versi terbaru</a>
        </div>
      )}
      {config.answerUrl && (
        <div className="annotation-banner annotation-banner--info" role="status">
          <span>Jawaban mahasiswa atas catatan Anda sudah masuk.</span>
          <a href={config.answerUrl} className="annotation-seminar__link">Review jawaban</a>
        </div>
      )}
      {blockedReason && pickable.length > 0 && (
        <div className="annotation-banner annotation-banner--pending" role="status">
          <span>{blockedReason}</span>
        </div>
      )}
      {sentUrl && (
        <div className="annotation-banner annotation-banner--success" role="status">
          <span>Permintaan revisi terkirim.</span>
          <a href={sentUrl} className="annotation-seminar__link">Lihat entri revisi</a>
        </div>
      )}
    </>
  );

  let overlay = null;
  if (deleting) {
    overlay = (
      <Dialog label="Hapus catatan" icon={<Trash2 className="h-4 w-4" aria-hidden="true" />} onClose={cancelDelete}>
        <p>Catatan ini dihapus permanen.</p>
        <div className="annotation-room__dialog-actions">
          <button type="button" autoFocus onClick={cancelDelete} className="annotation-room__btn annotation-room__btn--outline">Batal</button>
          <button type="button" onClick={() => answerDelete(true)} className="annotation-room__btn annotation-room__btn--danger">Hapus</button>
        </div>
      </Dialog>
    );
  } else if (sendOpen) {
    overlay = (
      <Dialog label="Minta revisi" icon={<Send className="h-4 w-4" aria-hidden="true" />} onClose={closeSend}>
        <p>
          {pickedIds.length} catatan dikirim ke <strong>{studentName}</strong> sebagai permintaan revisi.
          Catatan yang terkirim tidak dapat diubah.
        </p>
        <label className="annotation-seminar__label" htmlFor="seminar-message">Pesan untuk mahasiswa (opsional)</label>
        <textarea
          id="seminar-message"
          rows={3}
          maxLength={2000}
          value={message}
          onChange={(e) => setMessage(e.target.value)}
          className="annotation-field"
        />
        {sendError && <p role="alert" className="annotation-seminar__error">{sendError}</p>}
        <div className="annotation-room__dialog-actions">
          <button type="button" autoFocus onClick={closeSend} className="annotation-room__btn annotation-room__btn--outline">Batal</button>
          <button type="button" onClick={send} disabled={sending || !pickedIds.length} className="annotation-room__btn annotation-room__btn--primary">
            <Send className="h-4 w-4" aria-hidden="true" /> {sending ? 'Mengirim…' : `Kirim ${pickedIds.length} catatan`}
          </button>
        </div>
      </Dialog>
    );
  }

  return {
    enabled: true,
    primary,
    sidebarProps,
    menuItems,
    banners,
    overlay,
    confirmDelete,
    onDirtyChange: setTipDirty,
  };
}
