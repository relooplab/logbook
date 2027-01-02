import React, { useMemo, useRef, useState, useEffect } from 'react';
import {
  CheckCheck, ChevronDown, FileText, MessageSquare, MoreHorizontal, Pencil, Reply, RotateCcw, Search,
  SlidersHorizontal, Square, Trash2,
} from 'lucide-react';
import { STATUS_META, resolveButtonLabel } from './HighlightToolbar.jsx';
import AnnotationConversation from './AnnotationConversation.jsx';
import { markerNumbers } from './shellModel.js';
import useNoteDrafts from './useNoteDrafts.js';

/**
 * Panel daftar catatan anotasi (isi panel Catatan pada shell ruang anotasi).
 * Kepala panel (tab + tombol tutup) disediakan AnnotationRoom; komponen ini
 * hanya pencarian, filter ringkas (satu baris chip + menu opsi lanjutan),
 * daftar kartu per halaman, dan aksi kartu yang tenang.
 */

const TYPE_META = {
  text: { icon: FileText, label: 'Teks' },
  area: { icon: Square, label: 'Area' },
};

const STATUS_CLASS = {
  open: 'annotation-pill annotation-pill--baru',
  addressed: 'annotation-pill annotation-pill--dibalas',
  resolved: 'annotation-pill annotation-pill--ditinjau',
};

function initials(name) {
  const parts = String(name || '').trim().split(/\s+/).filter(Boolean);
  if (!parts.length) return '?';
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
  return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
}

function PageGroup({ pageNumber, highlightCount, forceOpen = false, children }) {
  const [isOpen, setIsOpen] = useState(true);
  const open = forceOpen || isOpen;
  return (
    <div className="annotation-group">
      <button
        type="button"
        onClick={() => setIsOpen((v) => !v)}
        aria-expanded={open}
        className="annotation-group__head"
      >
        <span>Halaman {pageNumber}</span>
        <span className="annotation-group__count">{highlightCount}</span>
        <ChevronDown className={`h-4 w-4 annotation-group__chev${open ? '' : ' annotation-group__chev--closed'}`} aria-hidden="true" />
      </button>
      {open ? <div className="annotation-group__cards">{children}</div> : null}
    </div>
  );
}

function HighlightCard({
  annotation: a, isActive, canReview, canDiscuss, currentUserId, markerNumber, onOpen, onReply,
  onToggleResolve, onDelete, onEdit, permissions, renderCardExtra, cardProps, drafts, globalBusy = false,
  readOnly = false, statusLabels = null,
}) {
  const [menuOpen, setMenuOpen] = useState(false);
  const menuRef = useRef(null);
  const menuBtnRef = useRef(null);
  const menuListRef = useRef(null);
  const downRef = useRef(null);

  const restoreMenuFocus = () => {
    window.requestAnimationFrame(() => menuBtnRef.current?.focus?.({ preventScroll: true }));
  };
  const closeMenu = (restoreFocus = false) => {
    setMenuOpen(false);
    if (restoreFocus) restoreMenuFocus();
  };

  useEffect(() => {
    if (!menuOpen) return undefined;
    const onDown = (e) => { if (!menuRef.current?.contains(e.target)) setMenuOpen(false); };
    document.addEventListener('mousedown', onDown, true);
    return () => document.removeEventListener('mousedown', onDown, true);
  }, [menuOpen]);

  // Fokus ke butir pertama saat menu dibuka.
  useEffect(() => {
    if (!menuOpen) return undefined;
    const raf = window.requestAnimationFrame(() => {
      const items = menuListRef.current
        ? Array.from(menuListRef.current.querySelectorAll('[role="menuitem"]')).filter((el) => !el.disabled)
        : [];
      (items[0] || menuListRef.current)?.focus?.({ preventScroll: true });
    });
    return () => window.cancelAnimationFrame(raf);
  }, [menuOpen]);

  // Escape menutup menu kartu saja (tidak diteruskan ke panel/room).
  useEffect(() => {
    if (!menuOpen) return undefined;
    const onKey = (e) => {
      if (e.key !== 'Escape' || e.defaultPrevented || e.isComposing) return;
      e.preventDefault();
      e.stopPropagation();
      closeMenu(true);
    };
    document.addEventListener('keydown', onKey, true);
    return () => document.removeEventListener('keydown', onKey, true);
  }, [menuOpen]);

  const type = TYPE_META[a.type] || TYPE_META.area;
  const Icon = type.icon;
  const status = STATUS_META[a.resolutionStatus] || STATUS_META.open;
  const locked = !!readOnly;
  const showReply = !locked && (typeof permissions?.canReply === 'function' ? !!permissions.canReply(a) : canDiscuss);
  const defaultCanEdit = !locked && currentUserId != null && a.userId != null && String(currentUserId) === String(a.userId);
  const canEdit = !locked && (typeof permissions?.canEdit === 'function' ? !!permissions.canEdit(a) : defaultCanEdit);
  const canResolve = !locked && (typeof permissions?.canResolve === 'function' ? !!permissions.canResolve(a) : true);
  const canDelete = !locked && (typeof permissions?.canDelete === 'function' ? !!permissions.canDelete(a) : true);
  const showMore = canEdit || canDelete;
  const author = a.user || (a.isDosen ? 'Dosen' : 'Mahasiswa');
  const who = a.isDosen ? 'd' : 'm';
  const draft = drafts.get(a.id);
  const actionBusy = (key) => (typeof drafts.isBusy === 'function' ? drafts.isBusy(a.id, key) : false);
  const anyBusy = typeof drafts.isBusy === 'function' ? drafts.isBusy(a.id) : false;
  const busy = !!anyBusy || !!globalBusy;

  async function sendReply() {
    const text = drafts.get(a.id).replyText.trim();
    if (!text || busy) return;
    if (typeof drafts.begin !== 'function' || !drafts.begin(a.id, 'reply')) return;
    try {
      const ok = await onReply(a.id, text);
      if (ok) {
        const latest = drafts.get(a.id).replyText.trim();
        if (latest === text) drafts.clearReply(a.id);
      }
    } finally {
      drafts.end(a.id, 'reply');
    }
  }

  async function run(fn, key) {
    if (busy || typeof fn !== 'function') return;
    if (typeof drafts.begin !== 'function' || !drafts.begin(a.id, key)) return;
    try {
      const ok = await fn(a.id);
      if (ok && key === 'delete') drafts.clear(a.id);
    } finally {
      drafts.end(a.id, key);
    }
  }

  async function saveEdit() {
    const text = drafts.get(a.id).editText.trim();
    if (!text || busy) return;
    if (typeof drafts.begin !== 'function' || !drafts.begin(a.id, 'edit')) return;
    try {
      const ok = await onEdit(a.id, text);
      if (ok) {
        const latest = drafts.get(a.id).editText.trim();
        if (latest === text) drafts.clearEdit(a.id);
      }
    } finally {
      drafts.end(a.id, 'edit');
    }
  }

  function onMenuKeyDown(event) {
    const items = menuListRef.current
      ? Array.from(menuListRef.current.querySelectorAll('[role="menuitem"]')).filter((el) => !el.disabled)
      : [];
    if (!items.length) return;
    const idx = items.indexOf(document.activeElement);
    let next = null;
    if (event.key === 'ArrowDown') next = idx < 0 ? 0 : (idx + 1) % items.length;
    else if (event.key === 'ArrowUp') next = idx <= 0 ? items.length - 1 : idx - 1;
    else if (event.key === 'Home') next = 0;
    else if (event.key === 'End') next = items.length - 1;
    else if (event.key === 'Escape') {
      event.preventDefault();
      event.stopPropagation();
      closeMenu(true);
      return;
    } else return;
    event.preventDefault();
    event.stopPropagation();
    items[next]?.focus?.({ preventScroll: true });
  }

  function handleCardClick(e) {
    const selection = typeof window !== 'undefined' && window.getSelection ? window.getSelection() : null;
    if (selection && !selection.isCollapsed && String(selection).trim()) return;
    const down = downRef.current;
    downRef.current = null;
    if (down && e && typeof e.clientX === 'number' && typeof e.clientY === 'number'
      && Math.hypot(e.clientX - down.x, e.clientY - down.y) > 4) return;
    const target = e.target && typeof e.target.closest === 'function' ? e.target : null;
    if (target?.closest('button, a, textarea, input, select, [role="menu"], [contenteditable="true"]')) return;
    onOpen(a);
  }

  const rawCardProps = typeof cardProps === 'function' ? (cardProps(a) || {}) : {};
  const {
    onClick: _ignoredOnClick,
    onKeyDown: _ignoredOnKeyDown,
    className: _ignoredClassName,
    role: _ignoredRole,
    ...restCardProps
  } = rawCardProps;

  return (
    <div
      {...restCardProps}
      onMouseDown={(e) => { downRef.current = { x: e.clientX, y: e.clientY }; }}
      onClick={handleCardClick}
      className={`annotation-card group${isActive ? ' annotation-card--sel' : ''}`}
      data-annotation-card={a.id}
    >
      <button
        type="button"
        className="annotation-card__head"
        aria-label={`Buka catatan ${author} halaman ${a.page}`}
        onClick={(e) => { e.stopPropagation(); onOpen(a); }}
      >
        <span className={`annotation-avatar annotation-avatar--${who}`} aria-hidden="true">{initials(author)}</span>
        <span className="annotation-card__author">{author}</span>
        <span className="annotation-card__meta">· {type.label} #{markerNumber ?? a.id}</span>
        <span className={STATUS_CLASS[a.resolutionStatus] || STATUS_CLASS.open}>{statusLabels?.[a.resolutionStatus] || status.label}</span>
      </button>

      {a.type === 'text' && a.quote && (
        <p className="annotation-card__quote">“{a.quote}”</p>
      )}

      <div className="annotation-card__body">
        {draft.editing && !locked ? (
          <div onClick={(e) => e.stopPropagation()}>
            <textarea
              rows={3}
              autoFocus
              value={draft.editText}
              maxLength={2000}
              onChange={(e) => drafts.setEdit(a.id, e.target.value)}
              onKeyDown={(e) => {
                if (e.isComposing) return;
                if (e.key === 'Enter' && !e.shiftKey) {
                  e.preventDefault();
                  saveEdit();
                } else if (e.key === 'Escape') {
                  drafts.cancelEdit(a.id);
                }
              }}
              placeholder="Ubah catatan… lalu Enter"
              className="annotation-field"
            />
            <p className="annotation-card__hint">Enter = simpan · Shift+Enter = baris baru · Esc = batal</p>
            <div className="annotation-card__form-actions">
              <button
                type="button"
                onClick={saveEdit}
                disabled={busy || !draft.editText.trim()}
                className="annotation-text-btn annotation-text-btn--pos"
              >
                {actionBusy('edit') ? 'Menyimpan…' : 'Simpan'}
              </button>
              <button
                type="button"
                onClick={() => drafts.cancelEdit(a.id)}
                disabled={actionBusy('edit')}
                className="annotation-text-btn"
              >
                Batal
              </button>
            </div>
          </div>
        ) : (
          <p className="annotation-card__text">{a.comment}</p>
        )}
      </div>

      {renderCardExtra ? (
        <div className="annotation-card__extra" onClick={(e) => e.stopPropagation()}>
          {renderCardExtra(a)}
        </div>
      ) : null}

      <AnnotationConversation annotation={a} currentUserId={currentUserId} />

      {draft.replying && !locked ? (
        <div className="annotation-card__reply-form" onClick={(e) => e.stopPropagation()}>
          <textarea
            rows={2}
            autoFocus
            value={draft.replyText}
            maxLength={2000}
            onChange={(e) => drafts.setReply(a.id, e.target.value)}
            onKeyDown={(e) => {
              if (e.isComposing) return;
              if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                sendReply();
              } else if (e.key === 'Escape') {
                drafts.cancelReply(a.id);
              }
            }}
            placeholder="Tulis tanggapan… lalu Enter"
            className="annotation-field"
          />
          <div className="annotation-card__form-actions">
            <button
              type="button"
              onClick={sendReply}
              disabled={busy || !draft.replyText.trim()}
              className="annotation-text-btn annotation-text-btn--pos"
            >
              {actionBusy('reply') ? 'Mengirim…' : 'Kirim tanggapan'}
            </button>
            <button
              type="button"
              onClick={() => drafts.cancelReply(a.id)}
              className="annotation-text-btn"
            >
              Batal
            </button>
          </div>
        </div>
      ) : !locked ? (
        <div className="annotation-card__acts" onClick={(e) => e.stopPropagation()}>
          {showReply && (
            <button
              type="button"
              onClick={() => drafts.startReply(a.id)}
              className="annotation-text-btn annotation-text-btn--pos annotation-text-btn--icon"
              aria-label="Beri tanggapan"
              data-reply-icon
            >
              <Reply className="h-4 w-4" aria-hidden="true" />
              <span className="annotation-tip" aria-hidden="true">Beri tanggapan</span>
            </button>
          )}
          {canResolve && (
            <button
              type="button"
              onClick={() => run(onToggleResolve, 'resolve')}
              disabled={busy}
              title={resolveButtonLabel(a, canReview)}
              className="annotation-text-btn"
            >
              {a.resolutionStatus === 'open' ? <CheckCheck className="h-4 w-4" aria-hidden="true" /> : <RotateCcw className="h-4 w-4" aria-hidden="true" />}
              {actionBusy('resolve') ? '…' : resolveButtonLabel(a, canReview)}
            </button>
          )}
          {showMore ? (
            <span className="annotation-card__more" ref={menuRef}>
              <button
                ref={menuBtnRef}
                type="button"
                aria-label="Lainnya: sunting atau hapus"
                aria-haspopup="menu"
                aria-expanded={menuOpen}
                onClick={() => setMenuOpen((v) => !v)}
                className="annotation-text-btn annotation-text-btn--icon"
              >
                <MoreHorizontal className="h-4 w-4" aria-hidden="true" />
              </button>
              {menuOpen ? (
                <span
                  ref={menuListRef}
                  className="annotation-card__menu"
                  role="menu"
                  onKeyDown={onMenuKeyDown}
                >
                  {canEdit && (
                    <button
                      type="button"
                      role="menuitem"
                      onClick={() => { closeMenu(); drafts.startEdit(a.id, a.comment || ''); }}
                      disabled={busy}
                      className="annotation-card__menu-item"
                    >
                      <Pencil className="h-4 w-4" aria-hidden="true" /> Ubah
                    </button>
                  )}
                  {canDelete && (
                    <button
                      type="button"
                      role="menuitem"
                      onClick={() => { closeMenu(); run(onDelete, 'delete'); }}
                      disabled={busy}
                      className="annotation-card__menu-item annotation-card__menu-item--danger"
                    >
                      <Trash2 className="h-4 w-4" aria-hidden="true" /> {actionBusy('delete') ? '…' : 'Hapus'}
                    </button>
                  )}
                </span>
              ) : null}
            </span>
          ) : null}
        </div>
      ) : null}
    </div>
  );
}

export default function AnnotationSidebar({
  annotations,
  scrolledId,
  canReview,
  canReply,
  canDiscuss,
  currentUserId,
  unrespondedCount,
  onOpen,
  onReply,
  onToggleResolve,
  onDelete,
  onEdit,
  permissions,
  renderCardExtra,
  cardProps,
  listHeader,
  emptyHint,
  noteDrafts,
  busy = false,
  readOnly = false,
  statusLabels = null,
  statusFilters = null,
}) {
  const [query, setQuery] = useState('');
  const [typeFilter, setTypeFilter] = useState('all'); // all | text | area
  const [statusFilter, setStatusFilter] = useState('all'); // all | open | addressed | resolved | unresponded | mine
  const [sortBy, setSortBy] = useState('page'); // page | newest
  const [filterOpen, setFilterOpen] = useState(false);
  const internalDrafts = useNoteDrafts();
  const drafts = noteDrafts || internalDrafts;
  const allowReply = !readOnly && canReply;

  const numbers = useMemo(() => markerNumbers(annotations), [annotations]);

  const filtered = useMemo(() => {
    let list = [...annotations];
    const q = query.trim().toLowerCase();
    if (q) {
      list = list.filter(
        (a) =>
          (a.comment || '').toLowerCase().includes(q) ||
          (a.user || '').toLowerCase().includes(q) ||
          (a.reply || '').toLowerCase().includes(q) ||
          (a.replies || []).some((message) => (message.body || '').toLowerCase().includes(q)),
      );
    }
    if (typeFilter !== 'all') list = list.filter((a) => (a.type || 'area') === typeFilter);
    if (statusFilter === 'unresponded') {
      list = list.filter((a) => a.isDosen && a.resolutionStatus === 'open' && !a.reply);
    } else if (statusFilter === 'mine') {
      list = list.filter((a) => currentUserId != null && String(a.userId) === String(currentUserId));
    } else if (statusFilter !== 'all') {
      list = list.filter((a) => a.resolutionStatus === statusFilter);
    }
    if (sortBy === 'newest') list.reverse();
    else list.sort((x, y) => x.page - y.page || x.y1 - y.y1 || x.x1 - y.x1);
    return list;
  }, [annotations, query, typeFilter, statusFilter, sortBy, currentUserId]);

  const byPage = useMemo(() => {
    const groups = {};
    filtered.forEach((a) => {
      const p = a.page || 0;
      if (!groups[p]) groups[p] = [];
      groups[p].push(a);
    });
    return groups;
  }, [filtered]);
  const pages = Object.keys(byPage).map(Number).sort((x, y) => x - y);

  const chip = (active) => `annotation-chip${active ? ' annotation-chip--on' : ''}`;

  // Jumlah filter non-bawaan yang aktif; 0 = Semua + Per halaman (bawaan).
  const activeFilterCount = (statusFilter !== 'all' ? 1 : 0) + (typeFilter !== 'all' ? 1 : 0) + (sortBy !== 'page' ? 1 : 0);
  const filterActive = activeFilterCount > 0;
  // Mode seminar mengganti daftar status (Pribadi/Terkirim) lewat prop statusFilters.
  const statusOptions = statusFilters || [
    ['all', 'Semua'],
    ['open', 'Baru'],
    ['addressed', 'Dibalas'],
    ['resolved', 'Ditinjau'],
  ];
  const quickStatusLabel = (statusOptions.find(([v]) => v === 'open') || [null, null])[1];
  const resetFilters = () => {
    setStatusFilter('all');
    setTypeFilter('all');
    setSortBy('page');
  };

  const renderCard = (a) => (
    <HighlightCard
      key={a.id}
      annotation={a}
      isActive={String(a.id) === String(scrolledId)}
      canReview={canReview}
      canReply={canReply}
      canDiscuss={canDiscuss}
      currentUserId={currentUserId}
      markerNumber={numbers[String(a.id)]}
      onOpen={onOpen}
      onReply={onReply}
      onToggleResolve={onToggleResolve}
      onDelete={onDelete}
      onEdit={onEdit}
      permissions={permissions}
      renderCardExtra={renderCardExtra}
      cardProps={cardProps}
      drafts={drafts}
      globalBusy={busy}
      readOnly={readOnly}
      statusLabels={statusLabels}
    />
  );

  return (
    <div className="annotation-sidebar" data-annotation-sidebar>
      <div className="annotation-sidebar__filters">
        <div className="annotation-sidebar__filter-row">
          <div className="annotation-sidebar__search">
            <Search className="h-4 w-4 shrink-0" aria-hidden="true" />
            <input
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              placeholder="Cari catatan…"
              aria-label="Cari catatan"
              className="annotation-sidebar__search-input"
            />
          </div>
          {quickStatusLabel ? (
            <button
              type="button"
              aria-pressed={statusFilter === 'open'}
              onClick={() => setStatusFilter((v) => (v === 'open' ? 'all' : 'open'))}
              className={chip(statusFilter === 'open')}
              data-filter-quick="open"
            >
              {quickStatusLabel}
            </button>
          ) : null}
          <button
            type="button"
            aria-label="Opsi filter lanjutan"
            aria-expanded={filterOpen}
            onClick={() => setFilterOpen((v) => !v)}
            className={`${chip(filterActive)} annotation-sidebar__filter-toggle`}
            data-filter-toggle
          >
            <SlidersHorizontal className="h-4 w-4" aria-hidden="true" />
            {filterActive ? <span className="annotation-sidebar__filter-dot" aria-hidden="true" /> : null}
          </button>
        </div>
        {filterOpen ? (
          <div className="annotation-sidebar__filter-menu annotation-sidebar__filter-menu--pop" role="group" aria-label="Opsi filter">
            <span className="annotation-sidebar__filter-label">Status</span>
            <div className="annotation-sidebar__chips">
              {statusOptions.map(([v, label]) => (
                <button key={v} type="button" aria-pressed={statusFilter === v} onClick={() => setStatusFilter(v)} className={chip(statusFilter === v)}>
                  {label}
                </button>
              ))}
              {allowReply && unrespondedCount > 0 && (
                <button type="button" aria-pressed={statusFilter === 'unresponded'} onClick={() => setStatusFilter('unresponded')} className={chip(statusFilter === 'unresponded')}>
                  Belum dibalas
                </button>
              )}
            </div>
            <span className="annotation-sidebar__filter-label">Jenis</span>
            <div className="annotation-sidebar__chips">
              {[['all', 'Semua'], ['text', 'Teks'], ['area', 'Area']].map(([v, label]) => (
                <button key={v} type="button" aria-pressed={typeFilter === v} onClick={() => setTypeFilter(v)} className={chip(typeFilter === v)}>
                  {label}
                </button>
              ))}
            </div>
            <span className="annotation-sidebar__filter-label">Urutan</span>
            <div className="annotation-sidebar__chips">
              {[['page', 'Per halaman'], ['newest', 'Terbaru']].map(([v, label]) => (
                <button key={v} type="button" aria-pressed={sortBy === v} onClick={() => setSortBy(v)} className={chip(sortBy === v)}>
                  {label}
                </button>
              ))}
            </div>
            {filterActive ? (
              <div className="annotation-sidebar__filter-foot">
                <span className="annotation-sidebar__filter-count">{activeFilterCount} filter aktif di luar bawaan</span>
                <button type="button" onClick={resetFilters} className="annotation-sidebar__filter-reset">Reset</button>
              </div>
            ) : null}
          </div>
        ) : null}
      </div>

      <div className="annotation-sidebar__list">
        {listHeader ? <div className="annotation-sidebar__list-header">{listHeader}</div> : null}
        {filtered.length === 0 ? (
          <div className="annotation-empty">
            <div className="annotation-empty__icon"><MessageSquare className="h-5 w-5" aria-hidden="true" /></div>
            <b>{annotations.length === 0 ? 'Belum ada catatan' : 'Tidak ada yang cocok'}</b>
            <p>
              {annotations.length === 0
                ? (emptyHint || (readOnly ? 'Belum ada catatan pada dokumen ini.' : 'Blok tulisan atau seret kotak di PDF untuk menandai.'))
                : 'Coba ubah kata kunci atau filter.'}
            </p>
          </div>
        ) : sortBy === 'page' ? (
          pages.map((p) => (
            <PageGroup
              key={p}
              pageNumber={p}
              highlightCount={byPage[p].length}
              forceOpen={byPage[p].some((a) => String(a.id) === String(scrolledId))}
            >
              {byPage[p].map(renderCard)}
            </PageGroup>
          ))
        ) : (
          <div className="annotation-sidebar__cards">{filtered.map(renderCard)}</div>
        )}
      </div>
    </div>
  );
}
