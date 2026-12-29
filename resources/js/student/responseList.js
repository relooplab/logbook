/**
 * Pembentuk satu daftar tanggapan/catatan untuk langkah 3 (kartu ruang
 * tertutup) dan langkah 4/panel ringkasan (lewat event lb-workspace-state).
 * Murni, tanpa React/DOM; semua teks pengguna di-escape.
 */

import {
  isRowComplete,
  revisionItems,
  requestContextLabel,
} from './reviewLogic.js';
import { legacyRequestAttribution } from './workspaceTabs.js';

export function escapeHtml(value) {
  return String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function nonEmptyId(value) {
  return value !== null && value !== undefined && String(value).trim() !== '';
}

function annotationPageMap(annotations) {
  const map = {};
  for (const annotation of Array.isArray(annotations) ? annotations : []) {
    if (!annotation || annotation.id === null || annotation.id === undefined) continue;
    let page = annotation.page ?? null;
    if ((page === null || page === undefined || Number(page) <= 0)
      && annotation.payload?.target?.selector?.value) {
      const match = String(annotation.payload.target.selector.value).match(/page=(\d+)/);
      if (match) page = Number(match[1]);
    }
    const numeric = Number(page);
    if (Number.isFinite(numeric) && numeric > 0) map[String(annotation.id)] = numeric;
  }
  return map;
}

function pageLabel(value) {
  if (value === null || value === undefined) return '';
  const raw = String(value).trim();
  if (!raw) return '';
  const match = raw.match(/(\d+)/);
  if (match) return `Hal. ${match[1]}`;
  return raw;
}

function annotationIdOf(row) {
  return row?.anotasi_comment_id ?? row?.komentar_comment_id ?? null;
}

function hasValidLink(row) {
  if (!row || row.tautan_valid !== true) return false;
  if (['basi', 'tidak_sah', 'hilang'].includes(row.tautan_status)) return false;
  return nonEmptyId(annotationIdOf(row));
}

function rowPageLabel(row, pageById) {
  if (!row || typeof row !== 'object') return '';
  if (nonEmptyId(row.halaman)) return pageLabel(row.halaman);
  const annotationId = annotationIdOf(row);
  if (nonEmptyId(annotationId) && pageById[String(annotationId)]) {
    return `Hal. ${pageById[String(annotationId)]}`;
  }
  return '';
}

function responsePageLabel(item, row, pageById) {
  const page = Number(item?.page);
  if (Number.isFinite(page) && page > 0) return `Hal. ${page}`;
  return rowPageLabel(row, pageById);
}

function badgeHtml(label, tone) {
  return `<span class="badge ${tone}">${escapeHtml(label)}</span>`;
}

function sectionHeader(title, countText) {
  return '<div class="flex min-w-0 flex-wrap items-center justify-between gap-2">'
    + `<h4 class="min-w-0 break-words text-xs font-semibold uppercase tracking-widest text-text-secondary">${escapeHtml(title)}</h4>`
    + (countText ? `<span class="text-xs text-text-secondary">${escapeHtml(countText)}</span>` : '')
    + '</div>';
}

function renderStructuredItem(item, row, pageById) {
  const done = item.done === true;
  const badges = [badgeHtml(done ? 'Ditanggapi' : 'Belum lengkap', done ? 'badge-success' : 'badge-pending')];
  if (item.needsAnnotation) badges.push(badgeHtml('Perlu anotasi', 'badge-pending'));
  let responseHtml = '';
  if (item.answered) {
    const text = row ? String(row.perbaikan ?? '') : String(item.reason ?? '');
    const shown = text.trim() !== '' ? text : '—';
    const page = responsePageLabel(item, row, pageById);
    responseHtml = '<p class="mt-2 min-w-0 whitespace-pre-wrap break-words text-sm text-text-primary">'
      + `Tanggapan Anda: ${escapeHtml(shown)}${page ? ` · ${escapeHtml(page)}` : ''}`
      + '</p>';
  }
  return `<li class="min-w-0 rounded-lg border border-border bg-bg-panel p-3" data-list-request="${escapeHtml(item.requestId ?? '')}">`
    + '<div class="flex min-w-0 flex-wrap items-start justify-between gap-2">'
    + `<p class="min-w-0 flex-1 whitespace-pre-wrap break-words text-sm font-medium text-text-primary">${escapeHtml(item.text ?? '')}</p>`
    + `<span class="flex flex-wrap items-center gap-1.5">${badges.join('')}</span>`
    + '</div>'
    + `<p class="mt-1 min-w-0 break-words text-xs text-text-secondary">${escapeHtml(requestContextLabel(item))}</p>`
    + responseHtml
    + '</li>';
}

function renderReplyItem(row, pageById, { prefix = true } = {}) {
  const rawText = String(row?.perbaikan ?? '');
  const hasText = rawText.trim() !== '';
  const hasLink = hasValidLink(row);
  const complete = isRowComplete(row);
  let badgeLabel = 'Ditanggapi';
  let tone = 'badge-success';
  if (!hasLink) {
    badgeLabel = 'Perlu anotasi';
    tone = 'badge-pending';
  } else if (!hasText) {
    badgeLabel = 'Belum lengkap';
    tone = 'badge-pending';
  } else if (!complete) {
    badgeLabel = 'Belum lengkap';
    tone = 'badge-pending';
  }
  const page = rowPageLabel(row, pageById);
  const body = hasText
    ? `${prefix ? 'Tanggapan Anda: ' : ''}${rawText}${page ? ` · ${page}` : ''}`
    : `${prefix ? 'Tanggapan Anda: ' : ''}Belum ada teks tanggapan.${page ? ` · ${page}` : ''}`;
  const categories = nonEmptyId(row?.kategori) ? badgeHtml(row.kategori, 'badge-neutral') : '';
  return `<li class="min-w-0 rounded-lg border border-border bg-bg-surface px-3 py-2" data-list-row="${escapeHtml(row?.row_id ?? '')}">`
    + '<div class="flex min-w-0 flex-wrap items-start justify-between gap-2">'
    + `<p class="min-w-0 flex-1 whitespace-pre-wrap break-words text-sm text-text-primary">${escapeHtml(body)}</p>`
    + `<span class="flex flex-wrap items-center gap-1.5">${badgeHtml(badgeLabel, tone)}${categories}</span>`
    + '</div>'
    + '</li>';
}

function renderNoteItem(row, pageById) {
  const rawText = String(row?.perbaikan ?? '');
  const hasText = rawText.trim() !== '';
  const hasLink = hasValidLink(row);
  const page = rowPageLabel(row, pageById);
  const badges = [];
  if (nonEmptyId(row?.kategori)) badges.push(badgeHtml(row.kategori, 'badge-neutral'));
  if (!hasLink) badges.push(badgeHtml('Perlu anotasi', 'badge-pending'));
  else if (!hasText) badges.push(badgeHtml('Belum lengkap', 'badge-pending'));
  const body = hasText
    ? `${rawText}${page ? ` · ${page}` : ''}`
    : `Belum ada teks catatan.${page ? ` · ${page}` : ''}`;
  return `<li class="min-w-0 rounded-lg border border-border bg-bg-panel p-3" data-list-row="${escapeHtml(row?.row_id ?? '')}">`
    + '<div class="flex min-w-0 flex-wrap items-start justify-between gap-2">'
    + `<p class="min-w-0 flex-1 whitespace-pre-wrap break-words text-sm text-text-primary">${escapeHtml(body)}</p>`
    + `<span class="flex flex-wrap items-center gap-1.5">${badges.join('')}</span>`
    + '</div>'
    + '</li>';
}

function renderLegacyBlock(legacy, rows, pageById) {
  const answered = rows.some(isRowComplete);
  const badge = badgeHtml(answered ? 'Ditanggapi' : 'Belum lengkap', answered ? 'badge-success' : 'badge-pending');
  const answers = rows.length > 0
    ? `<ul class="mt-2 space-y-2">${rows.map((row) => renderReplyItem(row, pageById, { prefix: true })).join('')}</ul>`
    : '<p class="mt-2 min-w-0 break-words text-xs text-text-secondary">Belum ada tanggapan — tandai PDF baru lalu tulis jawaban untuk permintaan ini.</p>';
  return `<div class="min-w-0 rounded-lg border border-border bg-bg-panel p-3" data-workspace-legacy-request="${escapeHtml(legacy.source_entry_id ?? '')}">`
    + '<div class="flex min-w-0 flex-wrap items-start justify-between gap-2">'
    + `<p class="min-w-0 flex-1 whitespace-pre-wrap break-words text-sm font-medium text-text-primary">${escapeHtml(legacy.text ?? '')}</p>`
    + `<span class="flex flex-wrap items-center gap-1.5">${badge}</span>`
    + '</div>'
    + `<p class="mt-1 min-w-0 break-words text-[11px] text-text-secondary">${escapeHtml(legacyRequestAttribution(legacy))}</p>`
    + answers
    + '</div>';
}

export function buildResponseList({
  mode = null,
  summary = {},
  points = [],
  rows = [],
  annotations = [],
  legacyRequest = null,
} = {}) {
  const effectiveMode = mode || (summary?.mode === 'revision' ? 'revision' : 'logbook');
  const rowList = Array.isArray(rows) ? rows.filter(Boolean) : [];
  const pageById = annotationPageMap(annotations);

  if (effectiveMode !== 'revision') {
    const countText = `${rowList.length} catatan`;
    const isEmpty = rowList.length === 0;
    const emptyMessage = isEmpty
      ? 'Belum ada catatan — tandai PDF untuk membuat kartu beranotasi.'
      : '';
    const html = isEmpty
      ? ''
      : `<section class="min-w-0 space-y-2" data-list-section="notes">`
        + sectionHeader('Catatan', countText)
        + `<ul class="space-y-2">${rowList.map((row) => renderNoteItem(row, pageById)).join('')}</ul>`
        + '</section>';
    return {
      mode: 'logbook',
      heading: 'Catatan',
      countText,
      isEmpty,
      emptyMessage,
      html,
      requests: [],
      legacy: null,
      notes: rowList,
      additional: [],
    };
  }

  const items = revisionItems({ points, summary });
  const showLegacy = items.length === 0 && legacyRequest && typeof legacyRequest === 'object';
  const boundIds = new Set(items.map((item) => String(item.requestId)));
  const rowByRequest = new Map();
  for (const row of rowList) {
    if (!row || !nonEmptyId(row.review_request_id)) continue;
    const key = String(row.review_request_id);
    if (boundIds.has(key) && !rowByRequest.has(key)) rowByRequest.set(key, row);
  }

  if (items.length > 0) {
    const answered = items.filter((item) => item.done).length;
    const countText = `${answered} dari ${items.length} ditanggapi`;
    const additional = rowList.filter((row) => !(nonEmptyId(row?.review_request_id)
      && boundIds.has(String(row.review_request_id))));
    const requestItems = items.map((item) => renderStructuredItem(
      item,
      rowByRequest.get(String(item.requestId)) || null,
      pageById,
    )).join('');
    const requestListHtml = `<ul class="space-y-2">${requestItems}</ul>`;
    let additionalHtml = '';
    if (additional.length > 0) {
      additionalHtml = `<section class="min-w-0 space-y-2" data-list-section="additional">`
        + sectionHeader('Catatan tambahan')
        + `<ul class="space-y-2">${additional.map((row) => renderReplyItem(row, pageById, { prefix: false })).join('')}</ul>`
        + '</section>';
    }
    const bodyHtml = requestListHtml + additionalHtml;
    const html = `<section class="min-w-0 space-y-2" data-list-section="requests">`
      + sectionHeader('Permintaan dosen')
      + bodyHtml
      + '</section>';
    return {
      mode: 'revision',
      heading: 'Permintaan dosen',
      countText,
      isEmpty: false,
      emptyMessage: '',
      html,
      bodyHtml,
      requests: items,
      legacy: null,
      notes: [],
      additional,
    };
  }

  if (showLegacy) {
    const answered = rowList.some(isRowComplete) ? 1 : 0;
    const countText = `${answered} dari 1 ditanggapi`;
    const bodyHtml = renderLegacyBlock(legacyRequest, rowList, pageById);
    const html = `<section class="min-w-0 space-y-2" data-list-section="legacy">`
      + sectionHeader('Permintaan dosen')
      + bodyHtml
      + '</section>';
    return {
      mode: 'revision',
      heading: 'Permintaan dosen',
      countText,
      isEmpty: false,
      emptyMessage: '',
      html,
      bodyHtml,
      requests: [],
      legacy: { ...legacyRequest, attribution: legacyRequestAttribution(legacyRequest), responses: rowList },
      notes: [],
      additional: [],
    };
  }

  const countText = `${rowList.length} tanggapan`;
  const isEmpty = rowList.length === 0;
  const emptyMessage = isEmpty
    ? 'Belum ada tanggapan — tandai PDF baru dan tulis tanggapan untuk dosen.'
    : '';
  const html = isEmpty
    ? ''
    : `<section class="min-w-0 space-y-2" data-list-section="responses">`
      + sectionHeader('Tanggapan', countText)
      + `<ul class="space-y-2">${rowList.map((row) => renderReplyItem(row, pageById, { prefix: true })).join('')}</ul>`
      + '</section>';
  return {
    mode: 'revision',
    heading: 'Tanggapan',
    countText,
    isEmpty,
    emptyMessage,
    html,
    requests: [],
    legacy: null,
    notes: [],
    additional: [],
  };
}
