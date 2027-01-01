import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { ArrowLeft, Download, ListChecks, Lock, Minus, Pencil, Plus, Send, Square, Trash2 } from 'lucide-react';
import {
  PdfHighlighter,
  PdfLoader,
  TextHighlight,
  useHighlightContainerContext,
} from 'react-pdf-highlighter-plus';

import SelectionTip from './pdf/SelectionTip.jsx';
import LockedAreaHighlight from './pdf/LockedAreaHighlight.jsx';
import { buildPayloadFromSelection, statusColor, toAnnotation } from './pdf/annotationAdapter.js';
import { scrollHighlightToCenter } from './pdf/scrollHighlightCenter.js';

/**
 * Anotasi pribadi dosen pada materi seminar. Catatan tersimpan satu per satu
 * dan baru sampai ke mahasiswa bila dipilih lalu dikirim lewat "Minta Revisi".
 */

const CONFIG = window.SEMINAR_ANNOTATOR || {};
const SENT_COLOR = statusColor('resolved');
const OPEN_COLOR = statusColor('open');

async function api(url, method, body) {
  const response = await fetch(url, {
    method,
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
    },
    body: body ? JSON.stringify(body) : undefined,
  });
  const data = await response.json().catch(() => null);
  if (!response.ok) {
    if (response.status === 401 || response.status === 419) {
      throw new Error('Sesi berakhir. Muat ulang halaman, lalu login kembali.');
    }
    const first = data?.errors ? Object.values(data.errors)[0]?.[0] : null;
    throw new Error(first || data?.message || `Gagal (HTTP ${response.status}).`);
  }
  return data;
}

function NoteHighlight({ byId, onSelect }) {
  const { highlight, isScrolledTo } = useHighlightContainerContext();
  const meta = byId[highlight.id];
  if (!meta) return null;
  const Highlight = highlight.type === 'text' ? TextHighlight : LockedAreaHighlight;

  return (
    <div onClick={() => onSelect(meta.id)} title={meta.comment}>
      <Highlight
        highlight={highlight}
        isScrolledTo={isScrolledTo}
        highlightColor={meta.sent ? SENT_COLOR : OPEN_COLOR}
        extraButtons={<span className="annotation-pin" aria-hidden="true">{meta.number}</span>}
      />
    </div>
  );
}

function Viewer({ pdfDocument, highlights, byId, areaMode, scale, onScaleChange, utilsRef, onSave, onSelect, onDirtyChange, onNoText }) {
  useEffect(() => {
    let cancelled = false;
    // PDF hasil pindaian tidak punya lapisan teks: pakai mode kotak.
    (async () => {
      try {
        const pages = Math.min(pdfDocument.numPages || 0, 3);
        for (let number = 1; number <= pages; number++) {
          const content = await (await pdfDocument.getPage(number)).getTextContent();
          if (cancelled || (content.items || []).some((item) => (item.str || '').trim())) return;
        }
        if (!cancelled) onNoText();
      } catch (e) {
        /* anggap teks tersedia */
      }
    })();
    return () => {
      cancelled = true;
    };
  }, [pdfDocument, onNoText]);

  return (
    <PdfHighlighter
      pdfDocument={pdfDocument}
      highlights={highlights}
      enableAreaSelection={() => areaMode}
      areaSelectionMode={areaMode}
      pdfScaleValue={scale}
      onZoomChange={(value) => onScaleChange(Math.min(4, Math.max(0.1, Math.round(value * 100) / 100)))}
      utilsRef={(utils) => {
        utilsRef.current = utils;
      }}
      selectionTip={<SelectionTip onSave={onSave} onDirtyChange={onDirtyChange} />}
      style={{ height: '100%' }}
    >
      <NoteHighlight byId={byId} onSelect={onSelect} />
    </PdfHighlighter>
  );
}

function NoteCard({ note, selected, active, onToggle, onOpen, onEdit, onDelete, editing, editText, onEditText, onEditSave, onEditCancel, busy }) {
  return (
    <li
      id={`catatan-${note.id}`}
      className={`rounded-lg border p-3 ${active ? 'border-brand bg-bg-panel' : 'border-border bg-bg-surface'}`}
    >
      <div className="flex items-start gap-2">
        {!note.sent && (
          <input
            type="checkbox"
            className="mt-1 h-4 w-4 shrink-0"
            checked={selected}
            onChange={() => onToggle(note.id)}
            aria-label={`Pilih catatan ${note.number} untuk dikirim`}
          />
        )}
        <div className="min-w-0 flex-1">
          <button type="button" className="text-left text-xs font-semibold text-text-secondary hover:text-brand" onClick={() => onOpen(note)}>
            #{note.number} · Hal. {note.page}
          </button>
          {editing ? (
            <div className="mt-1 space-y-2">
              <textarea
                autoFocus
                rows={3}
                maxLength={2000}
                value={editText}
                onChange={(e) => onEditText(e.target.value)}
                className="w-full rounded-md border border-border bg-bg-surface px-2 py-1.5 text-sm"
              />
              <div className="flex gap-2">
                <button type="button" className="rounded-md bg-brand px-3 py-1 text-xs font-semibold text-on-accent disabled:opacity-50" disabled={busy || !editText.trim()} onClick={onEditSave}>Simpan</button>
                <button type="button" className="rounded-md bg-bg-panel px-3 py-1 text-xs" onClick={onEditCancel}>Batal</button>
              </div>
            </div>
          ) : (
            <p className="mt-1 cursor-pointer whitespace-pre-wrap break-words text-sm" onClick={() => onOpen(note)}>{note.comment}</p>
          )}
          {note.sent ? (
            <p className="mt-2 text-xs text-status-success">
              Terkirim · <a className="underline" href={note.entryUrl}>lihat revisi</a>
            </p>
          ) : !editing && (
            <div className="mt-2 flex gap-3">
              <button type="button" className="inline-flex items-center gap-1 text-xs text-text-secondary hover:text-brand" onClick={() => onEdit(note)}>
                <Pencil className="h-3.5 w-3.5" /> Ubah
              </button>
              <button type="button" className="inline-flex items-center gap-1 text-xs text-text-secondary hover:text-status-danger" onClick={() => onDelete(note)} disabled={busy}>
                <Trash2 className="h-3.5 w-3.5" /> Hapus
              </button>
            </div>
          )}
        </div>
      </div>
    </li>
  );
}

function SeminarAnnotatorApp() {
  const [items, setItems] = useState(CONFIG.notes || []);
  const [selected, setSelected] = useState(() => new Set());
  const [activeId, setActiveId] = useState(null);
  const [editing, setEditing] = useState(null);
  const [editText, setEditText] = useState('');
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [sentUrl, setSentUrl] = useState('');
  const [tipDirty, setTipDirty] = useState(false);
  const [areaMode, setAreaMode] = useState(false);
  const [scale, setScale] = useState('page-width');
  const [panelOpen, setPanelOpen] = useState(false);
  const utilsRef = useRef(null);

  const annotations = useMemo(
    () => [...items]
      .map((item) => ({ ...toAnnotation(item), sent: item.sent, entryUrl: item.entry_url }))
      .sort((a, b) => a.page - b.page || a.y1 - b.y1 || a.x1 - b.x1 || a.id - b.id)
      .map((a, index) => ({ ...a, number: index + 1 })),
    [items],
  );
  const highlights = useMemo(() => annotations.map((a) => a.highlight), [annotations]);
  const byId = useMemo(() => Object.fromEntries(annotations.map((a) => [String(a.id), a])), [annotations]);
  const unsent = annotations.filter((a) => !a.sent);
  const selectedIds = unsent.filter((a) => selected.has(a.id)).map((a) => a.id);

  // Teks yang belum tersimpan hilang bila halaman ditutup.
  const dirty = tipDirty
    || (editing !== null && editText !== (byId[String(editing)]?.comment ?? ''))
    || message.trim() !== '';
  useEffect(() => {
    if (!dirty) return undefined;
    const warn = (event) => {
      event.preventDefault();
      event.returnValue = '';
    };
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, [dirty]);

  const run = useCallback(async (task) => {
    setBusy(true);
    setError('');
    try {
      await task();
      return true;
    } catch (e) {
      setError(e.message);
      return false;
    } finally {
      setBusy(false);
    }
  }, []);

  const save = useCallback((selection, comment) => {
    if (!comment) {
      setError('Tulis isi catatan terlebih dahulu.');
      return Promise.resolve(false);
    }
    return run(async () => {
      const payload = buildPayloadFromSelection(CONFIG.fileId, 'materi', selection, comment);
      const created = await api(CONFIG.storeUrl, 'POST', { payload, comment });
      setItems((list) => [...list, created]);
      setActiveId(created.id);
    });
  }, [run]);

  const noteUrl = (id) => CONFIG.noteUrl.replace(/\/0$/, `/${id}`);

  const saveEdit = () => run(async () => {
    const updated = await api(noteUrl(editing), 'PATCH', { comment: editText.trim() });
    setItems((list) => list.map((item) => (item.id === updated.id ? updated : item)));
    setEditing(null);
  });

  const remove = (note) => {
    if (!window.confirm(`Hapus catatan #${note.number}?`)) return;
    run(async () => {
      await api(noteUrl(note.id), 'DELETE');
      setItems((list) => list.filter((item) => item.id !== note.id));
    });
  };

  const send = () => {
    const count = selectedIds.length;
    const who = CONFIG.studentName || 'mahasiswa';
    if (!window.confirm(`Kirim ${count} catatan ke ${who} sebagai permintaan revisi? Catatan yang terkirim tidak dapat diubah.`)) return;
    run(async () => {
      const result = await api(CONFIG.sendUrl, 'POST', { note_ids: selectedIds, message: message.trim() });
      setItems(result.notes);
      setSelected(new Set());
      setMessage('');
      setEditing(null);
      setSentUrl(result.entry_url);
    });
  };

  const toggle = (id) => setSelected((current) => {
    const next = new Set(current);
    if (next.has(id)) next.delete(id);
    else next.add(id);
    return next;
  });

  const open = (note) => {
    setActiveId(note.id);
    setPanelOpen(false);
    scrollHighlightToCenter(utilsRef.current, note.highlight);
  };

  const selectFromPdf = useCallback((id) => {
    setActiveId(id);
    setPanelOpen(true);
    requestAnimationFrame(() => document.getElementById(`catatan-${id}`)?.scrollIntoView({ block: 'nearest' }));
  }, []);

  const zoom = (step) => {
    const current = utilsRef.current?.getViewer()?.currentScale || 1;
    setScale(Math.min(4, Math.max(0.3, Math.round((current + step) * 100) / 100)));
  };
  const useAreaMode = useCallback(() => setAreaMode(true), []);

  const toolButton = 'inline-flex h-9 min-w-9 items-center justify-center gap-1.5 rounded-lg border border-border px-2 text-sm hover:bg-bg-hover';

  return (
    <div className="flex h-full flex-col">
      <header className="flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-border bg-bg-surface px-3 py-2">
        <a href={CONFIG.backUrl} className={toolButton}>
          <ArrowLeft className="h-4 w-4" /> Kembali
        </a>
        <div className="min-w-0 flex-1">
          <h1 className="truncate font-heading text-sm font-semibold">{CONFIG.title} · {CONFIG.studentName}</h1>
          <p className="flex items-center gap-1 truncate text-xs text-text-secondary">
            <Lock className="h-3 w-3 shrink-0" /> Catatan hanya terlihat oleh Anda sampai dikirim · {CONFIG.fileName}
          </p>
        </div>
        {(CONFIG.versions || []).length > 1 && (
          <select
            className="h-9 rounded-lg border border-border bg-bg-surface px-2 text-sm"
            aria-label="Versi materi"
            value={(CONFIG.versions.find((v) => v.active) || {}).url}
            onChange={(e) => window.location.assign(e.target.value)}
          >
            {CONFIG.versions.map((v) => <option key={v.id} value={v.url}>{v.label}</option>)}
          </select>
        )}
        <div className="flex items-center gap-1">
          {annotations.length > 0 && (
            <a href={CONFIG.exportUrl} download className={toolButton} aria-label="Unduh PDF berisi catatan saya" title="Unduh PDF berisi catatan saya (termasuk yang belum dikirim)">
              <Download className="h-4 w-4" /> <span className="hidden sm:inline">Unduh</span>
            </a>
          )}
          <button type="button" className={`${toolButton} ${areaMode ? 'bg-brand text-on-accent' : ''}`} aria-pressed={areaMode} onClick={() => setAreaMode((v) => !v)} title="Tandai area dengan menyeret kotak">
            <Square className="h-4 w-4" /> Kotak
          </button>
          <button type="button" className={toolButton} onClick={() => zoom(-0.2)} aria-label="Perkecil"><Minus className="h-4 w-4" /></button>
          <button type="button" className={toolButton} onClick={() => setScale('page-width')}>Pas</button>
          <button type="button" className={toolButton} onClick={() => zoom(0.2)} aria-label="Perbesar"><Plus className="h-4 w-4" /></button>
          <button type="button" className={`${toolButton} md:hidden`} aria-expanded={panelOpen} onClick={() => setPanelOpen((v) => !v)}>
            <ListChecks className="h-4 w-4" /> {annotations.length}
          </button>
        </div>
      </header>

      {CONFIG.hasNewerVersion && (
        <p className="border-b border-status-pending/30 bg-status-pending/10 px-3 py-2 text-sm">
          Mahasiswa sudah mengganti materi. Anda melihat versi lama. <a className="font-semibold text-brand underline" href={CONFIG.currentUrl}>Buka versi terbaru</a>
        </p>
      )}
      {CONFIG.answerUrl && (
        <p className="border-b border-status-info/30 bg-status-info/10 px-3 py-2 text-sm">
          Jawaban mahasiswa atas catatan Anda sudah masuk. <a className="font-semibold text-brand underline" href={CONFIG.answerUrl}>Review jawaban</a>
        </p>
      )}
      {error && (
        <p role="alert" className="border-b border-status-danger/30 bg-status-danger/10 px-3 py-2 text-sm text-status-danger">{error}</p>
      )}
      {sentUrl && (
        <p role="status" className="border-b border-status-success/30 bg-status-success/10 px-3 py-2 text-sm text-status-success">
          Permintaan revisi terkirim. <a className="font-semibold underline" href={sentUrl}>Lihat entri revisi</a>
        </p>
      )}

      <div className="flex min-h-0 flex-1 flex-col md:flex-row">
        <main className="relative min-h-0 flex-1">
          <PdfLoader
            document={CONFIG.pdfUrl}
            beforeLoad={() => <div className="p-8 text-center text-sm text-text-secondary">Memuat PDF…</div>}
            errorMessage={() => <div className="p-8 text-center text-sm text-status-danger">PDF gagal dimuat. Muat ulang halaman.</div>}
          >
            {(pdfDocument) => (
              <Viewer
                pdfDocument={pdfDocument}
                highlights={highlights}
                byId={byId}
                areaMode={areaMode}
                scale={scale}
                onScaleChange={setScale}
                utilsRef={utilsRef}
                onSave={save}
                onSelect={selectFromPdf}
                onDirtyChange={setTipDirty}
                onNoText={useAreaMode}
              />
            )}
          </PdfLoader>
        </main>

        <aside className={`${panelOpen ? 'flex' : 'hidden'} max-h-[55%] min-h-0 flex-col border-t border-border bg-bg-surface md:flex md:max-h-none md:w-80 md:border-l md:border-t-0 lg:w-96`}>
          <div className="flex items-center justify-between gap-2 border-b border-border px-3 py-2">
            <h2 className="text-sm font-semibold">Catatan saya ({annotations.length})</h2>
            {unsent.length > 0 && (
              <label className="flex items-center gap-1.5 text-xs text-text-secondary">
                <input
                  type="checkbox"
                  checked={selectedIds.length === unsent.length}
                  onChange={(e) => setSelected(new Set(e.target.checked ? unsent.map((a) => a.id) : []))}
                />
                Pilih semua
              </label>
            )}
          </div>
          <ul className="min-h-0 flex-1 space-y-2 overflow-y-auto p-3">
            {annotations.length === 0 && (
              <li className="text-sm text-text-secondary">Blok teks pada PDF, atau pakai mode Kotak, lalu tulis catatan.</li>
            )}
            {annotations.map((note) => (
              <NoteCard
                key={note.id}
                note={note}
                selected={selected.has(note.id)}
                active={activeId === note.id}
                onToggle={toggle}
                onOpen={open}
                onEdit={(n) => { setEditing(n.id); setEditText(n.comment); }}
                onDelete={remove}
                editing={editing === note.id}
                editText={editText}
                onEditText={setEditText}
                onEditSave={saveEdit}
                onEditCancel={() => setEditing(null)}
                busy={busy}
              />
            ))}
          </ul>
          {unsent.length > 0 && (
            <div className="space-y-2 border-t border-border p-3">
              {CONFIG.sendBlockedReason ? (
                <p className="text-xs text-text-secondary">{CONFIG.sendBlockedReason}</p>
              ) : (
                <>
                  <textarea
                    rows={2}
                    maxLength={2000}
                    value={message}
                    onChange={(e) => setMessage(e.target.value)}
                    placeholder="Pesan untuk mahasiswa (opsional)"
                    className="w-full rounded-md border border-border bg-bg-surface px-2 py-1.5 text-sm"
                  />
                  <button
                    type="button"
                    className="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-brand px-3 py-2 text-sm font-semibold text-on-accent disabled:opacity-50"
                    disabled={busy || selectedIds.length === 0}
                    onClick={send}
                  >
                    <Send className="h-4 w-4" /> Minta Revisi ({selectedIds.length} catatan)
                  </button>
                </>
              )}
            </div>
          )}
        </aside>
      </div>
    </div>
  );
}

const root = document.getElementById('seminar-annotator-root');
if (root) createRoot(root).render(<SeminarAnnotatorApp />);
