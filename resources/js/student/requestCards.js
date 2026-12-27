/**
 * Logika murni kartu permintaan perbaikan mahasiswa (tanpa React/DOM):
 * - status kartu (utama + Perlu anotasi) dengan penentu lengkap item.done;
 * - pemilihan permintaan aktif: pilihan pengguna, lalu yang pertama belum
 *   lengkap, lalu yang pertama saat semua lengkap;
 * - progres kaki panel dan potongan komentar satu baris.
 */

function nonEmpty(value) {
  return value !== null && value !== undefined && String(value).trim() !== '';
}

export function requestCardStatus(item) {
  if (item?.done === true) {
    return { key: 'done', label: 'Ditanggapi', tone: 'success', showNeedsAnnotation: false };
  }
  const hasAnnotation = nonEmpty(item?.annotationId);
  const hasResponse = item?.answered === true || (item?.response !== null && item?.response !== undefined);
  if (!hasResponse && !hasAnnotation) {
    return { key: 'todo', label: 'Perlu diperbaiki', tone: 'pending', showNeedsAnnotation: false };
  }
  return {
    key: 'partial',
    label: 'Belum lengkap',
    tone: 'pending',
    showNeedsAnnotation: item?.needsAnnotation === true,
  };
}

export function resolveActiveRequest({ items = [], chosenId = null } = {}) {
  const list = (Array.isArray(items) ? items : [])
    .filter((entry) => entry && nonEmpty(entry.requestId));
  if (list.length === 0) return null;
  if (nonEmpty(chosenId)) {
    const chosen = list.find((entry) => String(entry.requestId) === String(chosenId));
    if (chosen) return chosen;
  }
  return list.find((entry) => entry.done !== true) || list[0];
}

export function requestProgress({ items = [], legacy = false, legacyDone = false } = {}) {
  const list = (Array.isArray(items) ? items : []).filter(Boolean);
  if (list.length > 0) {
    const answered = list.filter((entry) => entry.done === true).length;
    return { answered, total: list.length, allDone: answered === list.length };
  }
  if (legacy) {
    const answered = legacyDone ? 1 : 0;
    return { answered, total: 1, allDone: answered === 1 };
  }
  return { answered: 0, total: 0, allDone: false };
}

export function requestCountLabel(progress) {
  const answered = Number(progress?.answered ?? 0);
  const total = Number(progress?.total ?? 0);
  return `${answered} dari ${total} permintaan ditanggapi`;
}

export function requestCommentSnippet(text, maxLength = 60) {
  const single = String(text ?? '').replace(/\s+/g, ' ').trim();
  if (!single) return '';
  const limit = Number.isFinite(maxLength) && maxLength > 1 ? Math.floor(maxLength) : 60;
  if (single.length <= limit) return single;
  return `${single.slice(0, limit - 1).trimEnd()}…`;
}
