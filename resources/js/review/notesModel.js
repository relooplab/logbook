import { pointStatusKey } from './summary.js';

/**
 * Logika murni panel Catatan ruang dosen: kunci pilihan stabil per poin
 * (termasuk poin lama tanpa point_id), ingatan pilihan format lama, dan
 * penggabungan sorotan catatan + poin tanpa dobel.
 */

export function annotationSelectionKey(id) {
  return `a:${id}`;
}

/** ID anotasi yang menjadi sumber/tanggapan poin (identitas eksplisit). */
export function pointLinkedAnnotationId(point) {
  if (!point) return null;
  if (point.source_comment_id != null) return Number(point.source_comment_id);
  const responses = Array.isArray(point.responses) ? point.responses : [];
  for (let i = responses.length - 1; i >= 0; i -= 1) {
    const id = responses[i]?.annotation_id;
    if (id != null) return Number(id);
  }
  const requests = Array.isArray(point.requests) ? point.requests : [];
  for (let i = requests.length - 1; i >= 0; i -= 1) {
    const id = requests[i]?.source_comment_id;
    if (id != null) return Number(id);
  }
  return null;
}

/** Kunci stabil: point_id untuk poin terstruktur, id anotasi untuk poin lama. */
export function pointSelectionKey(point) {
  if (!point) return null;
  if (point.point_id != null) return `p:${point.point_id}`;
  const annId = pointLinkedAnnotationId(point);
  if (annId != null) return annotationSelectionKey(annId);
  const origin = point.origin_entry_id ?? 'x';
  const text = String(point.text ?? '').slice(0, 40);
  return `l:${origin}:${text}`;
}

/** Apakah kartu poin ini yang sedang dipilih (termasuk tautan ke catatan). */
export function pointIsActive(point, activeKey) {
  if (!point || !activeKey) return false;
  if (pointSelectionKey(point) === activeKey) return true;
  const linked = pointLinkedAnnotationId(point);
  return linked != null && annotationSelectionKey(linked) === activeKey;
}

/** ID anotasi aktif untuk menyorot kartu di panel Catatan. */
export function activeAnnotationIdFor(activeKey, points) {
  if (!activeKey) return null;
  if (String(activeKey).startsWith('a:')) {
    const n = Number(String(activeKey).slice(2));
    return Number.isInteger(n) && n >= 1 ? n : null;
  }
  const point = (Array.isArray(points) ? points : []).find((p) => pointSelectionKey(p) === activeKey);
  return point ? pointLinkedAnnotationId(point) : null;
}

/** Format simpan: p:<id> ditulis sebagai angka agar kompatibel data lama. */
export function encodeStoredSelection(key) {
  if (typeof key !== 'string' || key === '') return '';
  if (key.startsWith('p:')) {
    const n = Number(key.slice(2));
    return Number.isInteger(n) && n >= 1 ? String(n) : key;
  }
  return key;
}

/** Baca simpanan lama (angka point_id) maupun kunci baru tanpa melempar galat. */
export function decodeStoredSelection(raw, points, annotations) {
  if (raw == null) return null;
  const value = String(raw).trim();
  if (value === '') return null;
  const list = Array.isArray(points) ? points : [];
  const anns = Array.isArray(annotations) ? annotations : [];

  if (/^\d+$/.test(value)) {
    const n = Number(value);
    if (!Number.isInteger(n) || n < 1) return null;
    const point = list.find((p) => p && p.point_id != null && Number(p.point_id) === n);
    return point ? pointSelectionKey(point) : null;
  }
  if (value.startsWith('p:')) {
    const n = Number(value.slice(2));
    if (!Number.isInteger(n) || n < 1) return null;
    const point = list.find((p) => p && p.point_id != null && Number(p.point_id) === n);
    return point ? value : null;
  }
  if (value.startsWith('a:')) {
    const n = Number(value.slice(2));
    if (!Number.isInteger(n) || n < 1) return null;
    const hasAnn = anns.some((a) => Number(a.id) === n);
    const hasPoint = list.some((p) => pointSelectionKey(p) === value || pointLinkedAnnotationId(p) === n);
    return hasAnn || hasPoint ? value : null;
  }
  if (value.startsWith('l:')) {
    return list.some((p) => pointSelectionKey(p) === value) ? value : null;
  }
  return null;
}

/**
 * Sorotan dokumen aktif: semua catatan versi aktif + sorotan poin dari
 * evidenceMap, tanpa menggambar dua kali untuk komentar yang sama. Warna
 * status poin dipertahankan pada sorotan yang tertaut ke poin.
 */
export function mergeActiveHighlights({ annotations = [], pointDescriptors = [], points = [] } = {}) {
  const list = Array.isArray(points) ? points : [];
  const byKey = new Map();
  list.forEach((p) => {
    const key = pointSelectionKey(p);
    if (key) byKey.set(key, p);
  });

  const highlights = (Array.isArray(annotations) ? annotations : []).map((a) => ({
    id: `ann-${a.id}`,
    source: 'annotation',
    annotationId: a.id,
    pointKey: null,
    pointId: null,
    page: a.page,
    location: { x1: a.x1, y1: a.y1, x2: a.x2, y2: a.y2 },
    text: a.comment || '',
    resolutionStatus: a.resolutionStatus || 'open',
    pointStatus: null,
    selectionKey: annotationSelectionKey(a.id),
  }));
  const byAnnotation = new Map();
  highlights.forEach((h) => {
    if (h.annotationId != null) byAnnotation.set(String(h.annotationId), h);
  });

  const extra = [];
  (Array.isArray(pointDescriptors) ? pointDescriptors : []).forEach((d) => {
    if (!d) return;
    const point = (d.pointKey && byKey.get(d.pointKey))
      || (d.pointId != null
        ? list.find((p) => p && p.point_id != null && Number(p.point_id) === Number(d.pointId))
        : null)
      || null;
    const linkedId = d.sourceCommentId ?? d.annotationId ?? null;
    const target = linkedId != null ? byAnnotation.get(String(linkedId)) : null;
    if (target) {
      if (point) {
        target.pointKey = pointSelectionKey(point);
        target.pointId = point.point_id ?? target.pointId;
        target.pointStatus = pointStatusKey(point);
        target.selectionKey = target.pointKey;
      }
      return;
    }
    const pointKey = d.pointKey ?? (point ? pointSelectionKey(point) : null);
    extra.push({
      id: d.id,
      source: d.source,
      annotationId: d.annotationId ?? null,
      pointKey,
      pointId: d.pointId ?? (point?.point_id ?? null),
      page: d.page,
      location: d.location,
      text: d.text || '',
      resolutionStatus: null,
      pointStatus: point ? pointStatusKey(point) : 'pending',
      selectionKey: pointKey,
    });
  });

  return [...highlights, ...extra];
}
