/**
 * Logika murni alur mahasiswa (tanpa React/DOM):
 * - ringkasan dari payload server `summary` (bukan hitungan lokal).
 * - daftar permintaan wajib putaran aktif dan status tanggapannya.
 * - validasi status/alasan dan gerbang kirim.
 * Server tetap sumber kebenaran kelengkapan; fungsi di sini hanya menampilkan
 * dan memblokir kirim lebih awal dengan tautan ke bagian yang kurang.
 */

export const RESPONSE_STATUSES = ['Sudah', 'Sebagian', 'Belum'];

export function isSubmitStatus(status) {
  return RESPONSE_STATUSES.includes(status);
}

/** Baris revisi yang statusnya belum dipilih sebagai Sudah/Sebagian/Belum. */
export function rowsMissingStatus(rows) {
  return (Array.isArray(rows) ? rows : [])
    .filter((row) => row && typeof row === 'object' && !isSubmitStatus(row.status));
}

function nonEmptyId(value) {
  return value !== null && value !== undefined && String(value).trim() !== '';
}

export function hasRowIdentity(row) {
  return !!(row && typeof row === 'object'
    && (nonEmptyId(row.row_id) || nonEmptyId(row.anotasi_comment_id)));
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

/**
 * Kontrol "Status tanggapan" di kartu anotasi hanya untuk anotasi mahasiswa
 * yang barisnya nyata (ada di rows), pada mode revisi yang dapat diedit.
 * Baris terikat permintaan hanya boleh memakai kartu Catatan bila permintaan
 * itu tidak punya kartu di tab Jawaban (requestCardIds adalah daftar
 * permintaan yang dirender di requiredItems).
 */
export function canSetCardStatus({
  mode = 'logbook',
  canEdit = false,
  annotation = null,
  row = null,
  rows = null,
  requestCardIds = null,
} = {}) {
  if (mode !== 'revision' || !canEdit) return false;
  if (!annotation || annotation.isDosen === true) return false;
  if (annotation.hasAnnotation === false) return false;
  if (!hasRowIdentity(row)) return false;
  if (Array.isArray(rows) && !rows.some((candidate) => rowMatches(candidate, row))) return false;
  if (row.review_request_id !== null && row.review_request_id !== undefined
    && String(row.review_request_id).trim() !== '' && Number(row.review_request_id) > 0) {
    if (!Array.isArray(requestCardIds)) return false;
    if (requestCardIds.some((id) => Number(id) === Number(row.review_request_id))) return false;
  }
  return true;
}

/** Payload event lb-workspace-state untuk ringkasan permintaan wajib. */
export function requiredItemsPayload(items) {
  return (Array.isArray(items) ? items : []).map((item) => ({
    requestId: item.requestId,
    text: item.text,
    isGeneral: item.isGeneral === true,
    response: item.answered ? {
      status: item.status,
      reason: item.reason,
      valid: item.done,
    } : null,
  }));
}

export function updateRowStatus(rows, rowId, status) {
  const list = Array.isArray(rows) ? rows : [];
  if (!isSubmitStatus(status)) return list;
  const key = rowId == null ? '' : String(rowId);
  if (!key.trim()) return list;
  const targetObject = typeof rowId === 'object' && rowId !== null;
  if (targetObject && !hasRowIdentity(rowId)) return list;
  return list.map((row) => {
    if (!row || typeof row !== 'object') return row;
    if (!rowMatches(row, rowId)) return row;
    return { ...row, status };
  });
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
    const claims = s.claims || {};
    const sudah = Number(s.claims_sudah ?? claims.Sudah ?? 0);
    const sebagian = Number(s.claims_sebagian ?? claims.Sebagian ?? 0);
    const belum = Number(s.claims_belum ?? claims.Belum ?? 0);
    return `${answered} dari ${required} ditanggapi · ${sudah} Sudah · ${sebagian} Sebagian · ${belum} Belum`;
  }
  return `${Number(s.notes_count || 0)} catatan`;
}

export function statusNeedsReason(status) {
  return status === 'Sebagian' || status === 'Belum';
}

export function validateResponse({ status, reason } = {}) {
  if (!RESPONSE_STATUSES.includes(status)) {
    return { ok: false, message: 'Pilih status Sudah, Sebagian, atau Belum.' };
  }
  if (statusNeedsReason(status) && !String(reason || '').trim()) {
    return { ok: false, message: 'Alasan wajib diisi untuk status Sebagian atau Belum.' };
  }
  return { ok: true };
}

/** Draf tanggapan: status/alasan tersimpan dipakai apa adanya, tanpa default Sudah. */
export function resolveResponseDraft(item, storedDraft = null) {
  const stored = storedDraft && typeof storedDraft === 'object' ? storedDraft : null;
  const status = stored ? stored.status : item?.status;
  const reason = stored ? stored.reason : item?.reason;
  return { status: status || '', reason: reason || '' };
}

function validResponses(point) {
  return (point?.responses || []).filter((r) => r && r.valid === true);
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
        (r) => r && r.review_request_id != null && Number(r.review_request_id) === Number(req.id)
          && (r.point_id == null || pointId == null || Number(r.point_id) === Number(pointId)),
      );
      const validMatch = matching.find((r) => r.valid === true);
      const best = validMatch || matching[matching.length - 1] || null;
      const answered = !!best;
      const reasonMissing = answered && statusNeedsReason(best.status) && !String(best.reason || '').trim();
      const needsAnnotation = answered && !best.annotation_id;
      const done = answered && best.valid === true && !reasonMissing && !needsAnnotation;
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
        status: best?.status || null,
        reason: best?.reason || '',
        annotationId: best?.annotation_id ?? null,
        answered,
        reasonMissing,
        needsAnnotation,
        done,
        response: best,
      });
    }
  }
  return items;
}

/**
 * Kelengkapan revisi dari proyeksi server. Bila hanya ada pesan revisi umum
 * (tanpa permintaan terstruktur), satu tanggapan umum beranotasi sudah cukup.
 */
export function revisionCompletion(projection, { hasFile = true } = {}) {
  const items = revisionItems(projection);
  const summary = projection?.summary || {};
  const mode = summary.mode || (projection?.entry?.parent_entry_id ? 'revision' : 'logbook');
  if (mode !== 'revision') {
    return { revision: false, complete: false, items, pending: [], remainingRequests: 0 };
  }
  const required = Number(summary.required ?? items.length);
  const generic = required === 0 && items.length === 0;
  let genericSatisfied = false;
  if (generic) {
    genericSatisfied = (projection?.points || []).some((point) =>
      validResponses(point).some((r) => r.annotation_id && String(r.reason || '').trim() !== ''));
  }
  const pending = items.filter((item) => !item.done);
  const remainingRequests = generic ? (genericSatisfied ? 0 : 1) : pending.length;
  const complete = !!hasFile && (generic
    ? genericSatisfied
    : items.length > 0 && pending.length === 0);
  return {
    revision: true,
    generic,
    genericSatisfied,
    missingGeneric: generic && !genericSatisfied,
    complete,
    items,
    pending,
    remainingRequests,
  };
}

export function logbookCompletion({ cards = [], hasFile = false } = {}) {
  const list = Array.isArray(cards) ? cards : [];
  const nonEmpty = list.filter((c) => String(c?.text || '').trim() !== '');
  return {
    revision: false,
    complete: !!hasFile && nonEmpty.length > 0,
    count: list.length,
    validCount: nonEmpty.length,
  };
}

/**
 * Apakah ada perubahan lokal yang belum disimpan:
 * (a) kartu dalam mode edit dengan teks berbeda dari teks tersimpan;
 * (b) status/alasan tanggapan permintaan revisi berbeda dari item tersimpan.
 */
export function hasUnsavedEdits({ cards = [], items = [], draftResponses = {} } = {}) {
  const cardDirty = (Array.isArray(cards) ? cards : []).some((card) => {
    if (!card || typeof card !== 'object') return false;
    if (card.editing === false) return false;
    const text = String(card.text ?? '');
    const original = String(card.original ?? card.savedText ?? card.cardText ?? '');
    return text !== original;
  });
  if (cardDirty) return true;
  return (Array.isArray(items) ? items : []).some((item) => {
    if (!item) return false;
    const key = item.requestId ?? item.id;
    const draft = draftResponses?.[key] ?? draftResponses?.[String(key)];
    if (!draft) return false;
    return String(draft.status ?? '') !== String(item.status ?? '')
      || String(draft.reason ?? '') !== String(item.reason ?? '');
  });
}

export function submitGate({ mode = 'logbook', projection = null, cards = [], rows = [], hasFile = false, saveStatus = 'saved' } = {}) {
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
  if (mode === 'revision') {
    const completion = revisionCompletion(projection, { hasFile });
    if (!completion.complete) {
      if (completion.generic) {
        reasons.push({
          section: 'requests',
          message: 'Tandai dan tanggapi pesan revisi umum untuk melengkapi kiriman.',
          requestIds: [],
          linkSection: 'workspace-request-list',
        });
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
    }
    const rowList = Array.isArray(rows) && rows.length > 0
      ? rows
      : (Array.isArray(projection?.rows) ? projection.rows : (Array.isArray(rows) ? rows : []));
    const missingRows = rowsMissingStatus(rowList);
    if (missingRows.length > 0) {
      reasons.push({
        section: 'status',
        message: `${missingRows.length} tanggapan belum diberi status`,
        rowIds: missingRows.map((row) => row.row_id).filter((id) => id !== null && id !== undefined && id !== ''),
        firstRowId: missingRows[0]?.row_id ?? null,
        firstAnnotationId: missingRows[0]?.anotasi_comment_id ?? null,
        linkSection: 'workspace-cards',
      });
    }
  } else {
    const completion = logbookCompletion({ cards, hasFile });
    if (!completion.complete) {
      reasons.push({
        section: 'catatan',
        message: 'Tandai PDF dan tulis sedikitnya satu catatan beranotasi.',
        linkSection: 'workspace-cards',
      });
    }
  }
  return { ok: reasons.length === 0, reasons };
}
