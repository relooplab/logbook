import 'pdfjs-dist/web/pdf_viewer.css';
import 'react-pdf-highlighter-plus/style/style.css';

import React, { useCallback, useEffect, useMemo, useReducer, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import {
  AreaHighlight,
  PdfHighlighter,
  PdfLoader,
  TextHighlight,
  useHighlightContainerContext,
} from 'react-pdf-highlighter-plus';
import {
  AlertTriangle,
  Check,
  FileText,
  Maximize2,
  MessageSquare,
  Minimize2,
  PanelLeft,
  RefreshCw,
  Save,
  Send,
  Square,
  Trash2,
  Type,
} from 'lucide-react';

import SelectionTip from './components/pdf/SelectionTip.jsx';
import {
  buildPayloadFromSelection,
  statusColor,
  toAnnotation,
} from './components/pdf/annotationAdapter.js';
import { correctAreaSelection } from './components/pdf/areaPosition.js';
import {
  createSaveState,
  saveReducer,
  saveLabel,
  canSubmitSave,
  makeOperationId,
} from './student/saveState.js';
import {
  formatSummary,
  revisionItems,
  validateResponse,
} from './student/reviewLogic.js';
import { isCardComplete } from './student/cardSync.js';
import {
  lastPointKey,
  loadLastPoint,
  saveLastPoint,
  resolveShortcut,
} from './student/shortcuts.js';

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

function rowPayload(row) {
  return {
    row_id: row.row_id ?? undefined,
    anotasi_comment_id: row.anotasi_comment_id ?? null,
    komentar_comment_id: row.komentar_comment_id ?? null,
    halaman: row.halaman ?? null,
    komentar_dosen: row.komentar_dosen ?? '',
    perbaikan: row.perbaikan ?? '',
    status: row.status ?? null,
    kategori: row.kategori ?? null,
    point_id: row.point_id ?? null,
    review_request_id: row.review_request_id ?? null,
  };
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
      <AreaHighlight highlight={highlight} isScrolledTo={isScrolledTo} highlightColor={color} />
    </div>
  );
}

function CardItem({ card, active, canEdit, onOpen, onSaveText, onDelete, onRelink, onResolveConflict, busy }) {
  const [editing, setEditing] = useState(false);
  const [text, setText] = useState(card.text || '');
  useEffect(() => { setText(card.text || ''); }, [card.text]);
  const needAnnotation = card.needsAnnotation;
  return (
    <div
      className={`rounded-lg border border-border bg-bg-surface p-3 ${active ? 'ring-2 ring-brand' : ''}`}
      data-workspace-card={card.id || ''}
    >
      <div className="mb-1 flex flex-wrap items-center gap-1.5">
        <span className="rounded bg-bg-panel px-1.5 py-0.5 text-[11px] text-text-secondary">
          {card.page ? `Hal. ${card.page}` : 'Tanpa halaman'}
        </span>
        {card.category && <span className="badge badge-neutral">{card.category}</span>}
        {needAnnotation && <span className="badge badge-pending">Perlu anotasi</span>}
        {!needAnnotation && !isCardComplete(card.row || {}) && card.row && (
          <span className="badge badge-pending">Belum lengkap</span>
        )}
      </div>
      {editing ? (
        <div>
          <textarea
            rows={3}
            autoFocus
            value={text}
            maxLength={2000}
            onChange={(e) => setText(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); onSaveText(card, text); }
              if (e.key === 'Escape') { setEditing(false); setText(card.text || ''); }
            }}
            aria-label="Ubah teks catatan"
            className="w-full rounded-md border border-border bg-bg-surface px-2 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand"
          />
          <div className="mt-1 flex gap-2">
            <button type="button" disabled={busy} onClick={() => onSaveText(card, text)}
              className="rounded-md bg-brand px-2.5 py-1 text-xs font-semibold text-white disabled:opacity-50">Simpan</button>
            <button type="button" onClick={() => { setEditing(false); setText(card.text || ''); }}
              className="rounded-md bg-bg-panel px-2.5 py-1 text-xs">Batal</button>
          </div>
        </div>
      ) : (
        <button type="button" onClick={() => onOpen(card)} className="block w-full text-left">
          <p className="whitespace-pre-wrap break-words text-sm text-text-primary">
            {card.text || <span className="text-text-secondary">Belum ada teks catatan</span>}
          </p>
        </button>
      )}
      {card.row?.konflik_teks && (
        <div className="mt-2 rounded-md border border-status-pending/40 bg-status-pending/10 p-2 text-xs" role="alert">
          <p className="font-semibold">Teks kartu dan teks anotasi berbeda</p>
          <p className="mt-1">Teks kartu: {card.row.perbaikan}</p>
          <p>Teks anotasi: {card.row.anotasi_text}</p>
          <div className="mt-1.5 flex flex-wrap gap-1.5">
            <button type="button" disabled={busy} onClick={() => onResolveConflict(card, 'card')}
              className="rounded-md bg-brand px-2 py-1 text-xs font-semibold text-white disabled:opacity-50">Pakai teks kartu</button>
            <button type="button" disabled={busy} onClick={() => onResolveConflict(card, 'annotation')}
              className="rounded-md bg-bg-surface px-2 py-1 text-xs font-semibold disabled:opacity-50">Pakai teks anotasi</button>
          </div>
        </div>
      )}
      <div className="mt-2 flex flex-wrap items-center gap-1.5">
        {card.id && canEdit && !editing && (
          <button type="button" onClick={() => setEditing(true)} disabled={busy}
            className="rounded-md bg-bg-panel px-2 py-1 text-xs font-semibold disabled:opacity-50">Ubah teks</button>
        )}
        {card.id && canEdit && (
          <button type="button" onClick={() => onDelete(card)} disabled={busy}
            className="flex items-center gap-1 rounded-md bg-status-danger px-2 py-1 text-xs font-semibold text-white disabled:opacity-50">
            <Trash2 className="h-3 w-3" /> Hapus
          </button>
        )}
        {!card.id && card.row?.row_id && canEdit && (
          <button type="button" onClick={() => onRelink(card)} disabled={busy}
            className="rounded-md bg-brand px-2 py-1 text-xs font-semibold text-white disabled:opacity-50">
            Tandai untuk baris ini
          </button>
        )}
        {!card.id && <span className="text-[11px] text-text-secondary">Tandai lokasi pada PDF untuk melengkapi.</span>}
      </div>
    </div>
  );
}

function StudentWorkspaceApp({ initialConfig }) {
  const [config, setConfig] = useState(initialConfig);
  const [annotations, setAnnotations] = useState(() => (initialConfig?.annotations || []).map(toAnnotation));
  const [rows, setRows] = useState(initialConfig?.rows || []);
  const [points, setPoints] = useState(initialConfig?.points || []);
  const [summary, setSummary] = useState(initialConfig?.summary || {});
  const [entry, setEntry] = useState(initialConfig?.entry || {});
  const [formData, setFormData] = useState(initialConfig?.form || {});
  const [save, dispatch] = useReducer(saveReducer, undefined, createSaveState);
  const [error, setError] = useState(null);
  const [panelError, setPanelError] = useState(null);
  const [conflictNote, setConflictNote] = useState(null);
  const [pendingReload, setPendingReload] = useState(null);
  const [activeId, setActiveId] = useState(null);
  const [activeRequestId, setActiveRequestId] = useState(null);
  const [pendingRequest, setPendingRequest] = useState(null);
  const [pendingRowId, setPendingRowId] = useState(null);
  const [draftResponses, setDraftResponses] = useState({});
  const [category, setCategory] = useState('');
  const [areaMode, setAreaMode] = useState(false);
  const [focusMode, setFocusMode] = useState(false);
  const [panelOpen, setPanelOpen] = useState(true);
  const [busy, setBusy] = useState(false);
  const utilsRef = useRef(null);
  const saveRef = useRef(save);
  saveRef.current = save;
  const entryRef = useRef(entry);
  entryRef.current = entry;

  const mode = config?.mode === 'revision' ? 'revision' : 'logbook';
  const canEdit = !!config?.canEdit;
  const urls = config?.viewer?.urls || {};
  const csrf = csrfFrom(config);
  const hasFile = !!config?.hasFile;
  const userId = config?.viewer?.userId ?? null;
  const entryId = config?.entryId ?? entry?.id ?? null;

  const annotationsById = useMemo(() => {
    const map = {};
    annotations.forEach((a) => { map[String(a.id)] = a; });
    return map;
  }, [annotations]);
  const highlights = useMemo(() => annotations.map((a) => a.highlight), [annotations]);

  const requiredItems = useMemo(() => (mode === 'revision'
    ? revisionItems({ entry, summary, points })
    : []), [mode, entry, summary, points]);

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
        text: row.perbaikan || ann?.comment || row.anotasi_text || '',
        page: ann?.page || (String(row.halaman || '').match(/(\d+)/)?.[1] ?? null),
        category: row.kategori || null,
        needsAnnotation: !row.tautan_valid || !row.anotasi_comment_id,
      };
    };
    const cards = fromRows.filter((row) => row.anotasi_comment_id || String(row.perbaikan || '').trim() !== '').map(cardFromRow);
    const orphans = annotations.filter((a) => !linkedIds.has(String(a.id))).map((a) => ({
      id: Number(a.id),
      row: { anotasi_comment_id: a.id, tautan_valid: true, perbaikan: a.comment, halaman: a.page ? `Hal. ${a.page}` : null },
      text: a.comment,
      page: a.page,
      category: null,
      needsAnnotation: false,
    }));
    return [...cards, ...orphans];
  }, [rows, annotations, annotationsById]);

  const applyConfig = useCallback((next) => {
    if (!next) return;
    setConfig(next);
    setAnnotations((next.annotations || []).map(toAnnotation));
    setRows(next.rows || []);
    setPoints(next.points || []);
    setSummary(next.summary || {});
    setEntry(next.entry || {});
    setFormData(next.form || {});
  }, []);

  const refresh = useCallback(async () => {
    if (!urls.workspaceData) return false;
    try {
      const res = await fetch(urls.workspaceData, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
      });
      if (!res.ok) return false;
      const data = await res.json();
      applyConfig(data);
      return true;
    } catch (e) {
      return false;
    }
  }, [urls.workspaceData, applyConfig]);

  const handleConflict = useCallback(async (message, serverPayload) => {
    dispatch({ type: 'CONFLICT', server: serverPayload || { message } });
    setConflictNote(message || 'Data di server lebih baru. Muat ulang untuk melanjutkan.');
    if (urls.workspaceData) {
      try {
        const res = await fetch(urls.workspaceData, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (res.ok) setPendingReload(await res.json());
      } catch (e) { /* abaikan */ }
    }
  }, [urls.workspaceData]);

  const reloadFromServer = useCallback(async () => {
    if (pendingReload) {
      applyConfig(pendingReload);
      setPendingReload(null);
    } else {
      await refresh();
    }
    setConflictNote(null);
    dispatch({ type: 'SAVE_OK' });
  }, [pendingReload, applyConfig, refresh]);

  // Sinkronkan status ke Blade (gerbang kirim + ringkasan).
  useEffect(() => {
    window.dispatchEvent(new CustomEvent('lb-workspace-state', {
      detail: {
        rows,
        summary,
        entry,
        saveStatus: save.status,
        requiredItems: requiredItems.map((item) => ({
          requestId: item.requestId,
          text: item.text,
          response: item.answered ? {
            status: item.status,
            reason: item.reason,
            valid: item.done,
          } : null,
        })),
      },
    }));
  }, [rows, summary, entry, save.status, requiredItems]);

  // Reload dipicu dari luar (mis. 409 pada submit Blade).
  useEffect(() => {
    const onReload = () => { handleConflict('Data di server lebih baru. Muat ulang halaman bila perlu.'); };
    window.addEventListener('lb-workspace-reload', onReload);
    return () => window.removeEventListener('lb-workspace-reload', onReload);
  }, [handleConflict]);

  // Ingat poin terakhir per akun+entri+versi.
  const version = entry?.file_version ?? 1;
  const rememberKey = entryId ? lastPointKey({ userId, entryId, version }) : null;
  useEffect(() => {
    if (!rememberKey) return;
    const stored = loadLastPoint(window.localStorage, rememberKey);
    if (stored) {
      if (mode === 'revision') setActiveRequestId(stored);
      else setActiveId(stored);
    }
  }, [rememberKey, mode]);
  const rememberPoint = useCallback((id) => {
    if (rememberKey) saveLastPoint(window.localStorage, rememberKey, id);
  }, [rememberKey]);

  const scrollToAnnotation = useCallback((id) => {
    const ann = annotationsById[String(id)];
    setActiveId(Number(id));
    rememberPoint(Number(id));
    try {
      if (utilsRef.current && ann?.highlight) utilsRef.current.scrollToHighlight(ann.highlight);
    } catch (e) { /* abaikan */ }
  }, [annotationsById, rememberPoint]);

  const versionPayload = useCallback(() => ({
    content_version: entryRef.current?.content_version ?? 1,
    file_version: entryRef.current?.file_version ?? 1,
  }), []);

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

  const putRowsSafe = useCallback(async (nextRows) => {
    const url = urls.edit || `/logbook/${entryId}`;
    const payload = {
      ...versionPayload(),
      riwayat_perbaikan: nextRows.map(rowPayload),
      progres_kendala: formField('progres_kendala', formData.progres_kendala),
    };
    if (mode === 'revision') {
      payload.tanggal_pengiriman = formField('tanggal_pengiriman', formData.tanggal_pengiriman);
    } else {
      payload.tanggal_bimbingan = formField('tanggal_bimbingan', formData.tanggal_bimbingan);
      payload.topik = formField('topik', formData.topik);
    }
    const { res, data } = await fetchJson(url, { method: 'PUT', body: JSON.stringify(payload) });
    if (res.status === 409) {
      await handleConflict(data?.message, data);
      return false;
    }
    if (!res.ok) {
      const msg = data?.message || (data?.errors ? Object.values(data.errors)[0]?.[0] : null) || 'Gagal menyimpan tanggapan.';
      setPanelError(msg);
      dispatch({ type: 'SAVE_FAIL', error: msg });
      return false;
    }
    if (data?.content_version) setEntry((prev) => ({ ...prev, content_version: data.content_version, file_version: data.file_version ?? prev.file_version }));
    await refresh();
    return true;
  }, [urls.edit, entryId, versionPayload, formData, mode, fetchJson, handleConflict, refresh]);

  // Buat anotasi baru (kartu otomatis dari server).
  const createAnnotation = useCallback(async (selection, commentText) => {
    if (!canEdit) {
      setPanelError('Entri sudah terkirim — anotasi tidak dapat ditambah.');
      return false;
    }
    const text = String(commentText || '');
    const targetRequest = pendingRequest;
    const draftResp = targetRequest ? (draftResponses[targetRequest.requestId] || {}) : null;
    const status = draftResp?.status || 'Sudah';
    const reason = String(draftResp?.reason || '').trim() || text.trim();
    if (targetRequest) {
      const check = validateResponse({ status, reason });
      if (!check.ok) {
        setPanelError(check.message);
        return false;
      }
    }
    dispatch({ type: 'EDIT' });
    dispatch({ type: 'SAVE_START' });
    const corrected = correctAreaSelection(selection, utilsRef.current?.getViewer());
    const payload = buildPayloadFromSelection(entryId, 'draft', corrected, text);
    const page = corrected?.position?.boundingRect?.pageNumber ?? 1;
    const opId = makeOperationId('annotation-create', {
      entryId,
      page,
      text,
      kategori: category || null,
      requestId: targetRequest?.requestId ?? null,
      contentVersion: versionPayload().content_version,
    });
    const { res, data } = await fetchJson(urls.storeComment, {
      method: 'POST',
      body: JSON.stringify({
        file_type: 'draft',
        payload,
        comment: text,
        kategori: category || undefined,
        ...(pendingRowId ? { row_id: pendingRowId } : {}),
        operation_id: opId,
        ...versionPayload(),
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
      return false;
    }
    if (data?.content_version) setEntry((prev) => ({ ...prev, content_version: data.content_version }));
    if (targetRequest) {
      // Ikat baris otomatis ke point/request dan simpan status + tanggapan.
      const savedRow = data.row || (data.id ? { anotasi_comment_id: data.id, perbaikan: text } : null);
      if (savedRow) {
        const baseRows = rows.filter((r) => String(r.row_id || '') !== String(savedRow.row_id || '__none__'));
        const linked = {
          ...savedRow,
          perbaikan: reason || text,
          status,
          point_id: targetRequest.pointId,
          review_request_id: targetRequest.requestId,
        };
        const ok = await putRowsSafe([...baseRows, linked]);
        if (ok) {
          setPendingRequest(null);
          setActiveRequestId(targetRequest.requestId);
          rememberPoint(targetRequest.requestId);
        }
        dispatch({ type: 'SAVE_OK' });
        return true;
      }
    }
    await refresh();
    if (pendingRowId) setPendingRowId(null);
    dispatch({ type: 'SAVE_OK' });
    return true;
  }, [canEdit, pendingRequest, pendingRowId, draftResponses, category, entryId, versionPayload, fetchJson, urls.storeComment, handleConflict, rows, putRowsSafe, rememberPoint, refresh]);

  const saveCardText = useCallback(async (card, text) => {
    if (!card.id || !canEdit) return false;
    const trimmed = String(text || '').trim();
    if (!trimmed) { setPanelError('Teks catatan tidak boleh kosong.'); return false; }
    dispatch({ type: 'SAVE_START' });
    const { res, data } = await fetchJson(urls.updateComment.replace('{id}', card.id), {
      method: 'PATCH',
      body: JSON.stringify({ comment: trimmed, ...versionPayload() }),
    });
    if (res.status === 409) { await handleConflict(data?.message, data); return false; }
    if (!res.ok) {
      const msg = data?.message || 'Gagal menyimpan perubahan teks.';
      setPanelError(msg);
      dispatch({ type: 'SAVE_FAIL', error: msg });
      return false;
    }
    if (data?.content_version) setEntry((prev) => ({ ...prev, content_version: data.content_version }));
    await refresh();
    dispatch({ type: 'SAVE_OK' });
    return true;
  }, [canEdit, fetchJson, urls.updateComment, versionPayload, handleConflict, refresh]);

  const deleteCard = useCallback(async (card) => {
    if (!card.id || !canEdit) return false;
    const label = card.text ? `Kartu "${String(card.text).slice(0, 60)}"` : 'Kartu catatan';
    const okConfirm = window.confirm(`${label} juga terdampak dan akan kehilangan anotasinya. Hapus anotasi ini? Tindakan ini tidak dapat dibatalkan.`);
    if (!okConfirm) return false;
    dispatch({ type: 'SAVE_START' });
    const { res, data } = await fetchJson(urls.deleteComment.replace('{id}', card.id), {
      method: 'DELETE',
      body: JSON.stringify(versionPayload()),
    });
    if (res.status === 409) { await handleConflict(data?.message, data); return false; }
    if (!res.ok) {
      const msg = data?.message || 'Gagal menghapus anotasi.';
      setPanelError(msg);
      dispatch({ type: 'SAVE_FAIL', error: msg });
      return false;
    }
    if (data?.content_version) setEntry((prev) => ({ ...prev, content_version: data.content_version }));
    if (String(activeId) === String(card.id)) setActiveId(null);
    await refresh();
    dispatch({ type: 'SAVE_OK' });
    return true;
  }, [canEdit, fetchJson, urls.deleteComment, versionPayload, handleConflict, refresh, activeId]);

  const resolveTextConflict = useCallback(async (card, choice) => {
    if (!card.row?.row_id || !canEdit) return false;
    dispatch({ type: 'SAVE_START' });
    const nextRows = rows.map((r) => (String(r.row_id || '') === String(card.row.row_id)
      ? { ...r, resolve_conflict: choice }
      : r));
    const ok = await putRowsSafe(nextRows);
    if (ok) dispatch({ type: 'SAVE_OK' });
    return ok;
  }, [rows, canEdit, putRowsSafe]);

  const saveResponse = useCallback(async (item) => {
    const draft = draftResponses[item.requestId] || { status: item.status || 'Sudah', reason: item.reason || '' };
    const check = validateResponse({ status: draft.status, reason: draft.reason });
    if (!check.ok) { setPanelError(check.message); return false; }
    const matchRow = rows.find((r) => String(r.review_request_id || '') === String(item.requestId)
      || (item.annotationId && String(r.anotasi_comment_id || '') === String(item.annotationId)));
    if (!matchRow || !matchRow.anotasi_comment_id) {
      setPanelError('Tandai bagian terkait di PDF baru terlebih dahulu (satu anotasi untuk tanggapan ini).');
      return false;
    }
    dispatch({ type: 'SAVE_START' });
    const text = String(draft.reason || '').trim();
    const commentId = matchRow.anotasi_comment_id;
    if (text && text !== String(matchRow.perbaikan || '')) {
      const patch = await fetchJson(urls.updateComment.replace('{id}', commentId), {
        method: 'PATCH',
        body: JSON.stringify({ comment: text, ...versionPayload() }),
      });
      if (patch.res.status === 409) { await handleConflict(patch.data?.message, patch.data); return false; }
      if (!patch.res.ok) {
        setPanelError(patch.data?.message || 'Gagal menyimpan teks tanggapan.');
        dispatch({ type: 'SAVE_FAIL', error: 'Gagal menyimpan' });
        return false;
      }
      if (patch.data?.content_version) setEntry((prev) => ({ ...prev, content_version: patch.data.content_version }));
    }
    const nextRows = rows.map((r) => (String(r.row_id || '') === String(matchRow.row_id || '')
      ? { ...r, perbaikan: text, status: draft.status, point_id: item.pointId, review_request_id: item.requestId }
      : r));
    const ok = await putRowsSafe(nextRows);
    if (ok) {
      setActiveRequestId(item.requestId);
      rememberPoint(item.requestId);
      dispatch({ type: 'SAVE_OK' });
    }
    return ok;
  }, [draftResponses, rows, fetchJson, urls.updateComment, versionPayload, handleConflict, putRowsSafe, rememberPoint]);

  // Pintasan keyboard (diabaikan saat mengetik di input/textarea/contenteditable).
  useEffect(() => {
    const onKey = (event) => {
      const action = resolveShortcut(event, { hasSelectableText: true });
      if (!action) return;
      if (action === 'mode-text') { event.preventDefault(); setAreaMode(false); }
      if (action === 'mode-area') { event.preventDefault(); setAreaMode(true); }
      if (action === 'toggle-focus') { event.preventDefault(); setFocusMode((v) => !v); }
      if (action === 'next-point' || action === 'prev-point') {
        const list = mode === 'revision' ? requiredItems.map((i) => i.requestId) : flatCards.map((c) => c.id).filter(Boolean);
        if (!list.length) return;
        event.preventDefault();
        const cur = mode === 'revision' ? activeRequestId : activeId;
        const idx = list.findIndex((id) => String(id) === String(cur));
        const nextIdx = action === 'next-point'
          ? (idx < 0 ? 0 : (idx + 1) % list.length)
          : (idx <= 0 ? list.length - 1 : idx - 1);
        const nextId = list[nextIdx];
        if (mode === 'revision') { setActiveRequestId(nextId); rememberPoint(nextId); }
        else scrollToAnnotation(nextId);
      }
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [mode, requiredItems, flatCards, activeRequestId, activeId, scrollToAnnotation, rememberPoint]);

  if (!config) return null;

  const summaryText = formatSummary(summary);
  const saveText = saveLabel(save);
  const saveTone = save.status === 'error' || save.status === 'conflict'
    ? 'text-status-danger'
    : save.status === 'saved' ? 'text-status-success' : 'text-text-secondary';
  const anyBusy = busy || save.status === 'saving';

  const sourceUrlFor = (item) => {
    const doc = (config.documents || []).find((d) => Number(d.entry_id) === Number(item.source?.source_entry_id));
    return doc?.viewer_url || null;
  };

  const panel = (
    <aside
      aria-label="Panel catatan dan permintaan"
      id="workspace-panel-aside"
      className={`${panelOpen ? 'flex' : 'hidden'} flex-col overflow-hidden rounded-lg border border-border bg-bg-surface md:flex md:w-80 md:shrink-0`}
    >
      <div className="flex items-center justify-between gap-2 border-b border-border p-3">
        <div className="min-w-0">
          <h3 className="truncate text-sm font-semibold">{mode === 'revision' ? 'Tanggapi Permintaan' : 'Catatan'}</h3>
          <p className="text-xs text-text-secondary">{summaryText}</p>
        </div>
        <button type="button" onClick={() => setPanelOpen(false)} aria-label="Tutup panel"
          className="rounded-md bg-bg-panel px-2 py-1 text-xs md:hidden">Tutup</button>
      </div>

      {mode === 'logbook' && (
        <div className="border-b border-border p-3">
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

      <div className="min-h-0 flex-1 space-y-3 overflow-y-auto p-3" id="workspace-request-list-panel">
        {mode === 'revision' && (
          <div id="workspace-request-list">
            {requiredItems.length === 0 && (
              <p className="rounded-lg border border-dashed border-border bg-bg-panel p-3 text-xs text-text-secondary">
                Tidak ada permintaan wajib terstruktur. Bila dosen hanya mengirim pesan revisi umum, tandai PDF baru dan tulis satu tanggapan beranotasi.
              </p>
            )}
            {requiredItems.map((item) => {
              const draft = draftResponses[item.requestId] || { status: item.status || '', reason: item.reason || '' };
              const active = String(activeRequestId) === String(item.requestId);
              const sourceUrl = sourceUrlFor(item);
              return (
                <div
                  key={item.requestId}
                  data-workspace-request={item.requestId}
                  data-point-id={item.pointId ?? ''}
                  className={`mb-3 rounded-lg border border-border bg-bg-panel p-3 ${active ? 'ring-2 ring-brand' : ''}`}
                >
                  <button type="button" onClick={() => { setActiveRequestId(item.requestId); rememberPoint(item.requestId); }}
                    className="block w-full text-left">
                    <p className="text-sm font-medium text-text-primary">{item.text}</p>
                  </button>
                  <p className="mt-1 text-[11px] text-text-secondary">
                    {item.source.source_link_valid
                      ? `Konteks lama: Hal. ${item.source.page_number ?? '—'} · versi berkas ${item.source.source_file_version ?? '—'}`
                      : `Bukti lama tidak tersedia — teks tersimpan: ${item.text}`}
                  </p>
                  {item.source.source_link_valid && sourceUrl && (
                    <a href={sourceUrl} target="_blank" rel="noopener noreferrer"
                      className="text-[11px] font-semibold text-brand hover:underline">
                      Buka konteks lama (read-only) →
                    </a>
                  )}
                  <div className="mt-2 flex flex-wrap items-center gap-1.5">
                    {item.done ? (
                      <span className="badge badge-success">{item.status}</span>
                    ) : (
                      <span className="badge badge-pending">Belum lengkap</span>
                    )}
                    {item.needsAnnotation && <span className="badge badge-pending">Perlu anotasi</span>}
                  </div>
                  <div className="mt-2 space-y-1.5">
                    <label className="block text-xs text-text-secondary" htmlFor={`status-${item.requestId}`}>Status tanggapan</label>
                    <select
                      id={`status-${item.requestId}`}
                      value={draft.status}
                      onChange={(e) => setDraftResponses((prev) => ({ ...prev, [item.requestId]: { ...draft, status: e.target.value } }))}
                      className="w-full rounded-md border border-border bg-bg-surface px-2 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand"
                    >
                      <option value="">— Pilih status —</option>
                      <option value="Sudah">Sudah</option>
                      <option value="Sebagian">Sebagian</option>
                      <option value="Belum">Belum</option>
                    </select>
                    <label className="block text-xs text-text-secondary" htmlFor={`reason-${item.requestId}`}>
                      {draft.status === 'Sebagian' || draft.status === 'Belum'
                        ? 'Alasan (wajib untuk Sebagian/Belum)'
                        : 'Tanggapan'}
                    </label>
                    <textarea
                      id={`reason-${item.requestId}`}
                      rows={2}
                      value={draft.reason}
                      maxLength={2000}
                      onChange={(e) => setDraftResponses((prev) => ({ ...prev, [item.requestId]: { ...draft, reason: e.target.value } }))}
                      className="w-full rounded-md border border-border bg-bg-surface px-2 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand"
                      placeholder={draft.status === 'Sebagian' || draft.status === 'Belum' ? 'Jelaskan alasan…' : 'Tulis tanggapan…'}
                    />
                    <div className="flex flex-wrap gap-1.5">
                      <button type="button"
                        onClick={() => { setPendingRequest(item); setPanelError(null); setAreaMode(true); }}
                        className="rounded-md bg-brand px-2.5 py-1 text-xs font-semibold text-white">
                        Tandai di PDF baru
                      </button>
                      {item.annotationId && (
                        <button type="button" disabled={anyBusy} onClick={() => saveResponse(item)}
                          className="flex items-center gap-1 rounded-md bg-bg-surface px-2.5 py-1 text-xs font-semibold disabled:opacity-50">
                          <Save className="h-3 w-3" /> Simpan tanggapan
                        </button>
                      )}
                      {item.annotationId && (
                        <button type="button" onClick={() => scrollToAnnotation(item.annotationId)}
                          className="rounded-md bg-bg-surface px-2.5 py-1 text-xs font-semibold">Lihat di PDF</button>
                      )}
                    </div>
                  </div>
                </div>
              );
            })}
          </div>
        )}

        <div id="workspace-cards">
          {flatCards.length === 0 && (
            <p className="rounded-lg border border-dashed border-border bg-bg-panel p-3 text-xs text-text-secondary">
              Belum ada catatan — tandai bagian PDF untuk membuat kartu beranotasi.
            </p>
          )}
          {flatCards.map((card) => (
            <div key={card.id || card.row?.row_id} className="mb-2">
              <CardItem
                card={card}
                active={String(activeId) === String(card.id)}
                canEdit={canEdit}
                busy={anyBusy}
                onOpen={(c) => { if (c.id) scrollToAnnotation(c.id); }}
                onSaveText={saveCardText}
                onDelete={deleteCard}
                onRelink={(c) => { setPendingRowId(c.row?.row_id || null); setPanelError(null); setAreaMode(true); }}
                onResolveConflict={resolveTextConflict}
              />
            </div>
          ))}
        </div>
      </div>
    </aside>
  );

  const pdfPane = (
    <div className="relative flex min-h-[60vh] min-w-0 flex-1 flex-col overflow-hidden rounded-lg border border-border bg-bg-surface">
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
            <PdfHighlighter
              pdfDocument={pdfDocument}
              highlights={highlights}
              enableAreaSelection={() => canEdit && areaMode}
              areaSelectionMode={canEdit && areaMode}
              pdfScaleValue="page-width"
              onScrollAway={() => { if (document.location.hash) document.location.hash = ''; }}
              utilsRef={(u) => { utilsRef.current = u; }}
              selectionTip={canEdit ? <SelectionTip onSave={createAnnotation} /> : null}
              style={{ height: '100%' }}
            >
              <HighlightBody annotationsById={annotationsById} onOpen={scrollToAnnotation} />
            </PdfHighlighter>
          )}
        </PdfLoader>
      )}
    </div>
  );

  return (
    <div className={focusMode ? 'fixed inset-0 z-50 flex flex-col gap-2 bg-bg-base p-2' : 'flex flex-col gap-2'}>
      <div className="flex flex-wrap items-center gap-1.5 rounded-lg border border-border bg-bg-surface px-2 py-1.5">
        <button type="button" onClick={() => setPanelOpen((v) => !v)}
          aria-pressed={panelOpen} aria-label="Tampilkan atau sembunyikan panel catatan"
          className={`flex items-center gap-1 rounded-md px-2 py-1 text-xs font-semibold ${panelOpen ? 'bg-brand text-white' : 'bg-bg-panel hover:bg-bg-hover'}`}>
          <PanelLeft className="h-3.5 w-3.5" /> Panel ({mode === 'revision' ? requiredItems.length : flatCards.length})
        </button>
        <div className="flex items-center gap-0.5 rounded-md bg-bg-panel p-0.5" role="group" aria-label="Mode tandai">
          <button type="button" onClick={() => setAreaMode(false)} disabled={!canEdit}
            aria-pressed={!areaMode} aria-keyshortcuts="t"
            className={`flex items-center gap-1 rounded px-2 py-1 text-xs font-semibold disabled:opacity-40 ${!areaMode ? 'bg-brand text-white' : 'hover:bg-bg-hover'}`}>
            <Type className="h-3.5 w-3.5" /> Teks
          </button>
          <button type="button" onClick={() => setAreaMode(true)} disabled={!canEdit}
            aria-pressed={areaMode} aria-keyshortcuts="a"
            className={`flex items-center gap-1 rounded px-2 py-1 text-xs font-semibold disabled:opacity-40 ${areaMode ? 'bg-brand text-white' : 'hover:bg-bg-hover'}`}>
            <Square className="h-3.5 w-3.5" /> Area
          </button>
        </div>
        <button type="button" onClick={() => setFocusMode((v) => !v)}
          aria-pressed={focusMode} aria-keyshortcuts="f"
          className={`flex items-center gap-1 rounded-md px-2 py-1 text-xs font-semibold ${focusMode ? 'bg-brand text-white' : 'bg-bg-panel hover:bg-bg-hover'}`}>
          {focusMode ? <Minimize2 className="h-3.5 w-3.5" /> : <Maximize2 className="h-3.5 w-3.5" />} Fokus
        </button>
        <span role="status" aria-live="polite" className={`text-xs ${saveTone}`} data-save-status={save.status}>
          {saveText}
        </span>
        {save.status === 'error' && (
          <button type="button" onClick={() => dispatch({ type: 'RETRY' })}
            className="flex items-center gap-1 rounded-md bg-bg-panel px-2 py-1 text-xs font-semibold">
            <RefreshCw className="h-3 w-3" /> Coba lagi
          </button>
        )}
        {mode === 'revision' && !canEdit && <span className="text-xs text-text-secondary">Sudah dikirim — hanya baca.</span>}
      </div>

      {(panelError || error) && (
        <p role="alert" className="rounded-lg border border-status-danger/40 bg-status-danger/10 px-3 py-2 text-xs text-status-danger">
          {panelError || error}
        </p>
      )}

      {conflictNote && (
        <div role="alert" className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-status-pending/40 bg-status-pending/10 px-3 py-2 text-xs">
          <span className="flex items-center gap-1.5"><AlertTriangle className="h-3.5 w-3.5" /> {conflictNote}</span>
          <button type="button" onClick={reloadFromServer}
            className="rounded-md bg-brand px-2.5 py-1 font-semibold text-white">Muat ulang dari server</button>
        </div>
      )}

      {pendingRequest && (
        <div className="rounded-lg border border-brand/40 bg-brand/10 px-3 py-2 text-xs" role="status">
          Menanggapi permintaan #{pendingRequest.requestId}: tandai bagian terkait di PDF baru, lalu tulis tanggapan pada tip.
          <button type="button" onClick={() => setPendingRequest(null)} className="ml-2 font-semibold underline">Batal</button>
        </div>
      )}

      <div className={`flex min-h-[60vh] flex-1 gap-2 overflow-hidden ${focusMode ? '' : ''}`}>
        {panel}
        {pdfPane}
      </div>
    </div>
  );
}

const rootEl = document.getElementById('student-workspace-root');
const host = rootEl;
if (host) {
  const config = readConfig();
  const mount = document.createElement('div');
  mount.className = 'student-workspace-mount';
  host.appendChild(mount);
  if (config) {
    createRoot(mount).render(<StudentWorkspaceApp initialConfig={config} />);
  }
}
