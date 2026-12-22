/**
 * Pemetaan bukti ke dokumen berdasarkan ID eksplisit: ID dokumen (entry_id),
 * versi berkas, dan ID sumber/anotasi yang sah. Tidak pernah mencocokkan teks,
 * urutan array, atau meminjam koordinat poin dari versi lain.
 */

import { pointSelectionKey } from './notesModel.js';

function sameId(a, b) {
  if (a == null || b == null) return false;
  return Number(a) === Number(b);
}

/** Apakah poin memiliki lokasi asal yang sah pada dokumen docId? */
export function originBelongsToDoc(point, docId) {
  if (!point || point.legacy === true) return false;
  if (!sameId(point.origin_entry_id, docId)) return false;
  if (point.location_available === false) return false;
  return point.page_number != null || point.location != null;
}

/** Permintaan (sumber dosen) yang sah untuk dokumen docId. */
export function requestHighlightsForDoc(point, docId) {
  const out = [];
  const requests = Array.isArray(point?.requests) ? point.requests : [];
  requests.forEach((req, idx) => {
    if (!req || !sameId(req.source_entry_id, docId)) return;
    if (req.source_link_valid === false) return;
    if (req.source_file_available === false) return;
    if (req.location_available === false) return;
    const page = req.page_number ?? req.location?.page ?? null;
    if (page == null) return;
    out.push({
      id: `req-${req.id ?? idx}-${idx}`,
      page: Number(page),
      location: req.location || null,
      text: req.text || point.text || '',
      pointId: point.point_id ?? null,
      pointKey: pointSelectionKey(point),
      sourceCommentId: req.source_comment_id ?? null,
      source: 'request',
    });
  });
  return out;
}

/** Tanggapan (bukti mahasiswa) yang sah untuk dokumen docId. */
export function responseHighlightsForDoc(point, docId) {
  const out = [];
  const responses = Array.isArray(point?.responses) ? point.responses : [];
  responses.forEach((resp, idx) => {
    if (!resp) return;
    if (!sameId(resp.entry_id, docId)) return;
    if (resp.location_available === false || resp.evidence_available === false) return;
    const page = resp.location?.page ?? null;
    if (page == null) return;
    out.push({
      id: `resp-${point.point_id ?? 'x'}-${resp.entry_id ?? idx}-${resp.annotation_id ?? idx}`,
      page: Number(page),
      location: resp.location,
      text: resp.reason || point.text || '',
      pointId: point.point_id ?? null,
      pointKey: pointSelectionKey(point),
      annotationId: resp.annotation_id ?? null,
      source: 'response',
    });
  });
  return out;
}

/**
 * Semua sorotan untuk satu dokumen. Poin tanpa permintaan/tanggapan hanya
 * ditampilkan pada dokumen asalnya sendiri (origin_entry_id); tidak pernah
 * dipindahkan ke dokumen versi lain.
 */
export function docHighlights(points, docId, entryId) {
  const out = [];
  const list = Array.isArray(points) ? points : [];
  for (const point of list) {
    if (!point) continue;
    const requests = requestHighlightsForDoc(point, docId);
    const responses = responseHighlightsForDoc(point, docId);
    out.push(...requests, ...responses);

    const hasRequests = Array.isArray(point.requests) && point.requests.length > 0;
    const hasResponses = Array.isArray(point.responses) && point.responses.length > 0;
    if (!hasRequests && !hasResponses && originBelongsToDoc(point, docId)) {
      out.push({
        id: `pt-${point.point_id ?? 'x'}-${docId}`,
        page: Number(point.page_number ?? point.location?.page),
        location: point.location || null,
        text: point.text || '',
        pointId: point.point_id ?? null,
        pointKey: pointSelectionKey(point),
        sourceCommentId: point.source_comment_id ?? null,
        source: 'origin',
      });
    }
  }
  return out;
}

/** Target navigasi untuk satu dokumen tampil, berdasarkan identitas eksplisit. */
export function targetForDoc(point, docId, entryId) {
  if (!point) return null;
  const requests = requestHighlightsForDoc(point, docId);
  if (requests.length) return requests[requests.length - 1];
  const responses = responseHighlightsForDoc(point, docId);
  if (responses.length) return responses[responses.length - 1];
  const hasAnyEvidence = (Array.isArray(point.requests) && point.requests.length > 0)
    || (Array.isArray(point.responses) && point.responses.length > 0);
  if (!hasAnyEvidence && originBelongsToDoc(point, docId)) {
    return {
      id: `pt-${point.point_id ?? 'x'}-${docId}`,
      page: Number(point.page_number ?? point.location?.page),
      location: point.location || null,
      text: point.text || '',
      pointId: point.point_id ?? null,
      pointKey: pointSelectionKey(point),
      sourceCommentId: point.source_comment_id ?? null,
      source: 'origin',
    };
  }
  return null;
}
