/**
 * Logika murni alur mahasiswa (tanpa React/DOM):
 * - ringkasan dari payload server `summary` (bukan hitungan lokal).
 * - daftar permintaan wajib putaran aktif dan kelengkapan tanggapannya.
 * - validasi teks tanggapan dan gerbang kirim.
 * Server tetap sumber kebenaran kelengkapan; fungsi di sini hanya menampilkan
 * dan memblokir kirim lebih awal dengan tautan ke bagian yang kurang.
 */

function nonEmptyId(value) {
  return value !== null && value !== undefined && String(value).trim() !== '';
}

/**
 * Cocokkan satu baris dengan identitas target: row_id bila ada, bila tidak
 * anotasi_comment_id. Target boleh row_id (string/angka), baris, atau
 * {rowId, annotationId}.
 */
export function rowMatches(row, target) {
  if (!row || typeof row !== 'object' || target === null || target === undefined) return false;
  if (typeof target === 'string' || typeof target === 'number') {
    return nonEmptyId(target) && nonEmptyId(row.row_id)
      && String(row.row_id) === String(target);
  }
  if (typeof target !== 'object') return false;
  const rowId = target.row_id ?? target.rowId;
  if (nonEmptyId(rowId)) {
    return nonEmptyId(row.row_id) && String(row.row_id) === String(rowId);
  }
  const annotationId = target.anotasi_comment_id ?? target.annotationId;
  if (nonEmptyId(annotationId)) {
    return nonEmptyId(row.anotasi_comment_id)
      && String(row.anotasi_comment_id) === String(annotationId);
  }
  return false;
}

/** Baris lengkap: tautan anotasi sah pada versi aktif + teks tidak kosong. */
export function isRowComplete(row) {
  if (!row || typeof row !== 'object') return false;
  const annotationId = row.anotasi_comment_id ?? row.komentar_comment_id;
  if (!nonEmptyId(annotationId)) return false;
  if (row.tautan_valid !== true) return false;
  if (['basi', 'tidak_sah', 'hilang'].includes(row.tautan_status)) return false;
  if (String(row.perbaikan ?? '').trim() === '') return false;
  return true;
}

export function rowsIncomplete(rows) {
  return (Array.isArray(rows) ? rows : [])
    .filter((row) => row && typeof row === 'object' && !isRowComplete(row));
}

/** Payload event lb-workspace-state untuk ringkasan permintaan wajib. */
export function requiredItemsPayload(items) {
  return (Array.isArray(items) ? items : []).map((item) => ({
    requestId: item.requestId,
    text: item.text,
    isGeneral: item.isGeneral === true,
    response: item.answered ? {
      reason: item.reason,
      valid: item.done === true,
    } : null,
  }));
}

export function requestContextLabel(item) {
  const text = String(item?.text ?? '');
  if (item?.isGeneral === true) return 'Pesan umum dosen';
  const source = item?.source || {};
  if (source.source_link_valid) {
    return `Konteks lama: Hal. ${source.page_number ?? '—'} · versi berkas ${source.source_file_version ?? '—'}`;
  }
  return `Bukti lama tidak tersedia — teks tersimpan: ${text}`;
}

export function formatSummary(summary) {
  const s = summary || {};
  if (s.mode === 'revision') {
    const required = Number(s.required || 0);
    const answered = Number(s.answered || 0);
    if (required > 0) {
      return `${answered} dari ${required} ditanggapi`;
    }
    return `${Number(s.notes_count || 0)} tanggapan`;
  }
  return `${Number(s.notes_count || 0)} catatan`;
}

export function validateResponse({ reason, text } = {}) {
  const value = reason !== undefined ? reason : text;
  if (!String(value ?? '').trim()) {
    return { ok: false, message: 'Tulis tanggapan terlebih dahulu.' };
  }
  return { ok: true };
}

/** Draf tanggapan: hanya teks; teks tersimpan tidak boleh hilang oleh draf lokal. */
export function resolveResponseDraft(item, storedDraft = null) {
  const stored = storedDraft && typeof storedDraft === 'object' ? storedDraft : null;
  const hasStoredText = stored
    && Object.prototype.hasOwnProperty.call(stored, 'reason')
    && stored.reason !== undefined
    && stored.reason !== null;
  const reason = hasStoredText ? String(stored.reason) : String(item?.reason ?? '');
  return { reason };
}

/**
 * Sumber draf kartu terkini saat tip/seleksi dibuka atau disimpan. Tip PDF
 * dapat berasal dari elemen yang disimpan pustaka saat seleksi, jadi pemanggil
 * membaca peta draf terbaru lewat fungsi ini alih-alih closure lama.
 * `sentDraftText` adalah komit draf kartu yang dibandingkan saat cleanup.
 */
export function resolveLiveResponseDraft({ targetRequest = null, draftResponses = null } = {}) {
  if (!targetRequest) return { draft: null, sentDraftText: null };
  const key = targetRequest.requestId ?? targetRequest.id ?? null;
  if (key === null || key === undefined || String(key).trim() === '') {
    return { draft: null, sentDraftText: null };
  }
  const map = draftResponses && typeof draftResponses === 'object' ? draftResponses : {};
  const hasCardDraft = Object.prototype.hasOwnProperty.call(map, key);
  const draft = resolveResponseDraft(targetRequest, hasCardDraft ? map[key] : null);
  return {
    draft,
    sentDraftText: hasCardDraft ? String(map[key]?.reason ?? '') : null,
  };
}

/** Hapus draf lokal hanya bila isinya masih sama (setelah trim) dengan yang dikirim. */
export function cleanupResponseDraft(draftResponses, requestId, sentText) {
  if (!draftResponses || typeof draftResponses !== 'object') return draftResponses;
  if (!Object.prototype.hasOwnProperty.call(draftResponses, requestId)) return draftResponses;
  const draft = draftResponses[requestId];
  const currentText = String(draft?.reason ?? '').trim();
  if (currentText !== String(sentText ?? '').trim()) return draftResponses;
  const next = { ...draftResponses };
  delete next[requestId];
  return next;
}

/**
 * Hapus draf kartu yang dipakai saat mengirim (snapshot), walaupun teks yang
 * tersimpan berbeda (mis. mahasiswa menulis di kotak PDF). Bila kartu diubah
 * lagi selama penyimpanan, ketikan baru (bukan snapshot) dipertahankan.
 * `sentDraftText` null/undefined berarti tidak ada draf kartu saat mengirim.
 */
export function cleanupSentResponseDraft(draftResponses, requestId, sentDraftText) {
  if (!draftResponses || typeof draftResponses !== 'object') return draftResponses;
  if (sentDraftText === null || sentDraftText === undefined) return draftResponses;
  if (!Object.prototype.hasOwnProperty.call(draftResponses, requestId)) return draftResponses;
  const draft = draftResponses[requestId];
  const currentText = String(draft?.reason ?? '').trim();
  if (currentText !== String(sentDraftText).trim()) return draftResponses;
  const next = { ...draftResponses };
  delete next[requestId];
  return next;
}

/**
 * Teks untuk menandai PDF. Bila kotak PDF berisi, teksnya selalu menang;
 * bila kotak dikosongkan, pakai teks kartu tanggapan (`reason`). Teks yang
 * sama dipakai untuk comment, payload, dan operation_id. Tanpa permintaan
 * yang dituju, teks kotak PDF dipertahankan apa adanya.
 */
export function annotationContentText({ targetRequest = null, draft = null, commentText = '' } = {}) {
  const raw = String(commentText || '');
  if (!targetRequest) return { ok: true, reason: null, text: raw };
  const reason = raw.trim() || String(draft?.reason ?? '').trim();
  const check = validateResponse({ reason });
  if (!check.ok) return { ok: false, message: check.message };
  return { ok: true, reason, text: reason };
}

function isCurrentEntryResponse(response) {
  return !!response && response.is_current_entry !== false;
}

function validResponses(point) {
  return (point?.responses || []).filter((r) => isCurrentEntryResponse(r) && r.valid === true);
}

function responsePage(response) {
  if (!response || typeof response !== 'object') return null;
  const locationPage = response.location?.page ?? response.location?.pageNumber;
  const numeric = Number(locationPage);
  if (Number.isFinite(numeric) && numeric > 0) return numeric;
  const match = String(response.halaman ?? response.page ?? '').match(/(\d+)/);
  return match ? Number(match[1]) : null;
}

/**
 * Teks balasan dosen yang tampil di kartu permintaan: kosong, hanya spasi,
 * atau sama persis (setelah trim) dengan komentar awal tidak ditampilkan.
 */
export function visibleInstruction(item) {
  let trimmed = String(item?.instruction ?? '').trim();
  if (trimmed === '') return '';
  while (/^Instruksi\s*:/i.test(trimmed)) {
    trimmed = trimmed.replace(/^Instruksi\s*:\s*/i, '').trim();
  }
  if (trimmed === '') return '';
  if (trimmed === String(item?.text ?? '').trim()) return '';
  return trimmed;
}

/**
 * Permintaan wajib putaran aktif (dari data server) beserta tanggapan valid.
 * Permintaan informatif / non-wajib tidak pernah masuk daftar.
 */
export function revisionItems(projection) {
  const items = [];
  for (const point of projection?.points || []) {
    const pointId = point.point_id ?? null;
    for (const req of point.requests || []) {
      if (!req || req.required !== true) continue;
      const matching = (point.responses || []).filter(
        (r) => isCurrentEntryResponse(r)
          && r.review_request_id != null && Number(r.review_request_id) === Number(req.id)
          && (r.point_id == null || pointId == null || Number(r.point_id) === Number(pointId)),
      );
      const validMatch = matching.find((r) => r.valid === true);
      const best = validMatch || matching[matching.length - 1] || null;
      const answered = !!best;
      const reason = String(best?.reason ?? best?.perbaikan ?? '');
      const annotationId = best?.annotation_id ?? best?.anotasi_comment_id ?? null;
      const hasAnnotation = annotationId !== null && annotationId !== undefined && String(annotationId).trim() !== '';
      const hasText = reason.trim() !== '';
      const validFlag = best
        ? (best.valid === true || (best.valid === undefined && hasAnnotation && hasText))
        : false;
      const done = answered && validFlag && hasAnnotation && hasText;
      const needsAnnotation = answered && !hasAnnotation;
      const emptyText = answered && !hasText;
      items.push({
        requestId: Number(req.id),
        pointId: pointId != null ? Number(pointId) : null,
        text: req.text || point.text || '',
        instruction: req.instruction || null,
        isGeneral: req.is_general === true,
        source: {
          source_entry_id: req.source_entry_id ?? point.origin_entry_id ?? null,
          source_file_version: req.source_file_version ?? null,
          source_link_valid: req.source_link_valid !== false,
          page_number: req.page_number ?? point.page_number ?? null,
          location: req.location || point.location || null,
          source_author_name: req.source_author_name || null,
        },
        reason,
        annotationId: hasAnnotation ? annotationId : null,
        page: responsePage(best),
        answered,
        needsAnnotation,
        emptyText,
        done,
        response: best,
      });
    }
  }
  return items;
}

function pointHasCompleteResponse(projection) {
  return (projection?.points || []).some((point) =>
    validResponses(point).some((r) => {
      const annotationId = r.annotation_id ?? r.anotasi_comment_id;
      const text = String(r.reason ?? r.perbaikan ?? '').trim();
      return nonEmptyId(annotationId) && text !== '';
    }));
}

/**
 * Kelengkapan revisi dari proyeksi server.
 * - Permintaan terstruktur: setiap permintaan wajib harus selesai.
 * - Permintaan lama (`legacy_request`, required=1 tanpa items): minimal satu
 *   tanggapan lengkap.
 * - Tanpa permintaan (`required=0`): minimal satu tanggapan lengkap.
 */
export function revisionCompletion(projection, { hasFile = true } = {}) {
  const items = revisionItems(projection);
  const summary = projection?.summary || {};
  const mode = summary.mode || (projection?.entry?.parent_entry_id ? 'revision' : 'logbook');
  if (mode !== 'revision') {
    return { revision: false, complete: false, items, pending: [], remainingRequests: 0 };
  }
  const required = Number(summary.required ?? items.length);
  const legacy = items.length === 0 && required > 0
    && (summary.legacy_request === true || !!projection?.legacyRequest || required === 1);
  const generic = items.length === 0 && !legacy && required === 0;
  const rowsProvided = Array.isArray(projection?.rows);
  const rows = rowsProvided ? projection.rows : [];
  const hasCompleteResponse = rowsProvided
    ? rows.some(isRowComplete)
    : pointHasCompleteResponse(projection);
  const genericSatisfied = generic ? hasCompleteResponse : false;
  const legacySatisfied = legacy ? hasCompleteResponse : false;
  const pending = items.filter((item) => !item.done);
  const remainingRequests = generic
    ? (genericSatisfied ? 0 : 1)
    : legacy
      ? (legacySatisfied ? 0 : 1)
      : pending.length;
  const complete = !!hasFile && (generic
    ? genericSatisfied
    : legacy
      ? legacySatisfied
      : items.length > 0 && pending.length === 0);
  return {
    revision: true,
    legacy,
    generic,
    genericSatisfied,
    legacySatisfied,
    missingGeneric: generic && !genericSatisfied,
    missingLegacy: legacy && !legacySatisfied,
    complete,
    items,
    pending,
    remainingRequests,
  };
}

export function logbookCompletion({ cards = [], rows = null, hasFile = false } = {}) {
  const rowList = Array.isArray(rows) ? rows : null;
  const cardList = Array.isArray(cards) ? cards : [];
  const count = rowList ? rowList.length : cardList.length;
  const validCount = rowList
    ? rowList.filter(isRowComplete).length
    : cardList.filter((c) => String(c?.text || '').trim() !== '').length;
  return {
    revision: false,
    complete: !!hasFile && validCount > 0,
    count,
    validCount,
  };
}

/**
 * Apakah ada perubahan lokal yang belum disimpan:
 * (a) kartu dalam mode edit dengan teks berbeda dari teks tersimpan;
 * (b) teks tanggapan permintaan revisi berbeda dari item tersimpan.
 */
export function hasUnsavedEdits({ cards = [], items = [], draftResponses = {} } = {}) {
  const cardDirty = (Array.isArray(cards) ? cards : []).some((card) => {
    if (!card || typeof card !== 'object') return false;
    if (card.editing === false) return false;
    const text = String(card.text ?? '');
    const original = String(card.original ?? card.savedText ?? card.cardText ?? '');
    return text.trim() !== original.trim();
  });
  if (cardDirty) return true;
  return (Array.isArray(items) ? items : []).some((item) => {
    if (!item) return false;
    const key = item.requestId ?? item.id;
    const draft = draftResponses?.[key] ?? draftResponses?.[String(key)];
    if (!draft) return false;
    return String(draft.reason ?? '').trim() !== String(item.reason ?? '').trim();
  });
}

function incompleteRowReason(missingRows) {
  return {
    section: 'rows',
    message: `${missingRows.length} tanggapan belum lengkap`,
    rowIds: missingRows.map((row) => row.row_id).filter((id) => id !== null && id !== undefined && id !== ''),
    firstRowId: missingRows[0]?.row_id ?? null,
    firstAnnotationId: missingRows[0]?.anotasi_comment_id ?? missingRows[0]?.komentar_comment_id ?? null,
    firstRequestId: missingRows[0]?.review_request_id ?? null,
    linkSection: 'workspace-cards',
  };
}

export function submitGate({ mode = 'logbook', projection = null, cards = [], rows = null, hasFile = false, saveStatus = 'saved' } = {}) {
  const reasons = [];
  const savingOk = saveStatus === 'saved' || saveStatus === 'idle';
  if (!savingOk) {
    const msg = saveStatus === 'saving'
      ? 'Menyimpan… tunggu perubahan terakhir selesai disimpan.'
      : saveStatus === 'error'
        ? 'Perubahan terakhir belum tersimpan (gagal menyimpan) — coba lagi.'
        : saveStatus === 'conflict'
          ? 'Data di server lebih baru — muat ulang lalu periksa kembali.'
          : 'Perubahan terakhir belum tersimpan.';
    reasons.push({ section: 'draft', message: msg });
  }
  if (!hasFile) {
    reasons.push({ section: 'file', message: 'Unggah PDF terlebih dahulu.' });
  }
  const rowsArgProvided = Array.isArray(rows);
  const projectionRowsProvided = Array.isArray(projection?.rows);
  const rowList = rowsArgProvided
    ? rows
    : (projectionRowsProvided ? projection.rows : []);
  if (mode === 'revision') {
    const completionProjection = projection ? { ...projection } : { summary: { mode: 'revision' } };
    if (rowsArgProvided) {
      completionProjection.rows = rows;
    } else if (projectionRowsProvided) {
      completionProjection.rows = projection.rows;
    } else if ('rows' in completionProjection) {
      delete completionProjection.rows;
    }
    const completion = revisionCompletion(completionProjection, { hasFile });
    if (completion.legacy) {
      if (!completion.legacySatisfied) {
        reasons.push({
          section: 'requests',
          message: 'Tandai dan tanggapi permintaan dosen untuk melengkapi kiriman.',
          requestIds: [],
          linkSection: 'workspace-request-list',
        });
      }
    } else if (completion.generic) {
      if (!completion.genericSatisfied) {
        reasons.push({
          section: 'requests',
          message: 'Tandai dan tanggapi pesan revisi umum untuk melengkapi kiriman.',
          requestIds: [],
          linkSection: 'workspace-request-list',
        });
      }
    } else {
      const pendingIds = completion.pending.map((i) => i.requestId);
      if (pendingIds.length > 0) {
        reasons.push({
          section: 'requests',
          message: `${pendingIds.length} permintaan wajib belum ditanggapi lengkap.`,
          requestIds: pendingIds,
          linkSection: 'workspace-request-list',
        });
      }
      if (completion.items.length === 0) {
        reasons.push({
          section: 'requests',
          message: 'Belum ada tanggapan untuk permintaan revisi.',
          requestIds: [],
          linkSection: 'workspace-request-list',
        });
      }
    }
    const missingRows = rowsIncomplete(rowList);
    if (missingRows.length > 0) {
      reasons.push(incompleteRowReason(missingRows));
    }
  } else {
    const completion = logbookCompletion({ cards, rows, hasFile });
    if (!completion.complete) {
      reasons.push({
        section: 'catatan',
        message: 'Tandai PDF dan tulis sedikitnya satu catatan beranotasi.',
        linkSection: 'workspace-cards',
      });
    }
    const missingRows = rowsIncomplete(rowList);
    if (missingRows.length > 0) {
      reasons.push(incompleteRowReason(missingRows));
    }
  }
  return { ok: reasons.length === 0, reasons };
}
