/**
 * Logika murni alur mahasiswa (tanpa React/DOM):
 * - ringkasan dari payload server `summary` (bukan hitungan lokal).
 * - daftar permintaan wajib putaran aktif dan status tanggapannya.
 * - validasi status/alasan dan gerbang kirim.
 * Server tetap sumber kebenaran kelengkapan; fungsi di sini hanya menampilkan
 * dan memblokir kirim lebih awal dengan tautan ke bagian yang kurang.
 */

export const RESPONSE_STATUSES = ['Sudah', 'Sebagian', 'Belum'];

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

export function submitGate({ mode = 'logbook', projection = null, cards = [], hasFile = false, saveStatus = 'saved' } = {}) {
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
