/**
 * Keputusan murni untuk respons yang hilang/tidak pasti pada ubah teks dan
 * hapus kartu: hasil nyata ditentukan dari data server yang dimuat ulang.
 */

export function isUncertainNoteResult(result) {
  if (!result) return false;
  if (result.networkError || result.timeout) return true;
  return Number(result.res?.status) === 0;
}

export function findAnnotationById(annotations, id) {
  if (!Array.isArray(annotations)) return null;
  const key = String(id);
  for (const annotation of annotations) {
    if (annotation && String(annotation.id) === key) return annotation;
  }
  return null;
}

export function editPersistedAfterReload(annotations, id, sentText) {
  const annotation = findAnnotationById(annotations, id);
  if (!annotation) return false;
  return String(annotation.comment ?? '').trim() === String(sentText ?? '').trim();
}

export function annotationGoneAfterReload(annotations, id) {
  if (!Array.isArray(annotations)) return false;
  return findAnnotationById(annotations, id) === null;
}

export function reconcileEditOutcome(annotations, id, sentText) {
  return editPersistedAfterReload(annotations, id, sentText) ? 'saved' : 'failed';
}

export function reconcileDeleteOutcome(annotations, id) {
  return annotationGoneAfterReload(annotations, id) ? 'deleted' : 'failed';
}
