/**
 * Pemetaan kartu tanggapan ↔ anotasi/bukti PDF (murni, tanpa React/DOM).
 * Kartu dikenali dari `key` (bukan point_id); anotasi jawaban dan komentar
 * asal kartu dipetakan ke kartu yang sama.
 */

function listOf(value) {
  return Array.isArray(value) ? value.filter(Boolean) : [];
}

function idOf(value) {
  if (value == null || value === '') return null;
  const n = Number(value);
  return Number.isFinite(n) ? n : null;
}

function sameId(a, b) {
  const left = idOf(a);
  const right = idOf(b);
  return left != null && right != null && left === right;
}

export function threadForPointId(threads, pointId) {
  const id = idOf(pointId);
  if (id == null) return null;
  for (const thread of listOf(threads)) {
    if (sameId(thread.point_id, id) || sameId(thread.own_assessment?.point_id, id)) return thread;
  }
  return null;
}

/** Kartu yang memiliki anotasi jawaban atau komentar asal dengan id ini. */
export function threadForAnnotation(threads, annotationId, points = []) {
  const id = idOf(annotationId);
  if (id == null) return null;
  for (const thread of listOf(threads)) {
    if (sameId(thread.target?.source_comment_id, id)) return thread;
    if (sameId(thread.request?.source_comment_id, id)) return thread;
    if (sameId(thread.source_comment_id, id)) return thread;
    const answers = Array.isArray(thread.answers) ? thread.answers : [];
    if (answers.some((answer) => answer && sameId(answer.annotation_id, id))) return thread;
  }
  const point = listOf(points).find((item) => (
    sameId(item.source_comment_id, id)
    || sameId(item.own_assessment?.source_comment_id, id)
    || (Array.isArray(item.responses) && item.responses.some((r) => r && sameId(r.annotation_id, id)))
  ));
  return point ? threadForPointId(threads, point.point_id) : null;
}

/** Teks komentar utama kartu untuk dialog/penahan. */
export function threadCommentText(thread) {
  if (!thread) return '';
  const requestText = String(thread.request?.text ?? '').trim();
  if (requestText !== '') return requestText;
  const answers = Array.isArray(thread.answers) ? thread.answers : [];
  for (const answer of answers) {
    const text = String(answer?.text ?? '').trim();
    if (text !== '') return text;
  }
  return String(thread.own_assessment?.note ?? '').trim();
}

/** Target gulir PDF untuk satu kartu; `answer` kosong berarti lokasi permintaan. */
export function threadTargetForDoc(thread, answer, docId, entryId) {
  if (!thread) return null;
  const doc = idOf(docId);
  const current = idOf(entryId);
  if (doc == null) return null;

  if (answer) {
    if (current != null && doc !== current) return null;
    if (answer.page_number == null) return null;
    return {
      id: `answer-${thread.key}-${answer.annotation_id ?? answer.row_id ?? answer.page_number}`,
      page: Number(answer.page_number),
      location: answer.location || null,
      text: answer.text || '',
    };
  }

  const request = thread.request || null;
  if (!request) {
    // Kartu tanpa komentar dosen (mis. catatan mahasiswa): pakai jawaban
    // pertama yang punya halaman.
    if (current != null && doc !== current) return null;
    const answers = Array.isArray(thread.answers) ? thread.answers : [];
    const answer = answers.find((item) => item && item.page_number != null);
    if (!answer) return null;
    return {
      id: `answer-${thread.key}-${answer.annotation_id ?? answer.row_id ?? answer.page_number}`,
      page: Number(answer.page_number),
      location: answer.location || null,
      text: answer.text || '',
    };
  }
  if (request.page_number == null) return null;
  const sourceEntry = idOf(request.entry_id ?? request.source_entry_id);
  if (sourceEntry != null) {
    if (doc !== sourceEntry) return null;
  } else if (current != null && doc !== current) {
    return null;
  }
  return {
    id: `request-${thread.key}-${request.page_number}`,
    page: Number(request.page_number),
    location: request.location || null,
    text: request.text || '',
  };
}

/**
 * Baca ingatan kartu terakhir; nilai format lama (angka/p:/a:) tidak
 * menimbulkan galat dan dipetakan ke kartu bila dapat dikenali.
 */
export function decodeStoredThreadKey(raw, threads, points = []) {
  if (raw == null) return null;
  const value = String(raw).trim();
  if (value === '') return null;
  const list = listOf(threads);
  if (list.some((thread) => thread.key === value)) return value;

  const pointIdFrom = (id) => {
    const thread = threadForPointId(list, id);
    return thread ? thread.key : null;
  };
  const annotationIdFrom = (id) => {
    const thread = threadForAnnotation(list, id, points);
    return thread ? thread.key : null;
  };

  if (/^\d+$/.test(value)) {
    const n = Number(value);
    return Number.isInteger(n) && n >= 1 ? pointIdFrom(n) : null;
  }
  if (value.startsWith('p:')) {
    const n = Number(value.slice(2));
    return Number.isInteger(n) && n >= 1 ? pointIdFrom(n) : null;
  }
  if (value.startsWith('a:')) {
    const n = Number(value.slice(2));
    return Number.isInteger(n) && n >= 1 ? annotationIdFrom(n) : null;
  }
  return null;
}
