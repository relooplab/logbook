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

/**
 * Pilihan kartu eksplisit dari penyimpanan lokal untuk akun/entri/versi ini.
 * Dipulihkan bila kartu masih ada, termasuk kartu yang sudah lengkap; null
 * bila tidak valid sehingga pemanggil memakai resolveActiveRequest (utamakan
 * kartu belum lengkap).
 */
export function restoredActiveRequestId({ items = [], storedId = null } = {}) {
  if (!nonEmpty(storedId)) return null;
  const list = (Array.isArray(items) ? items : [])
    .filter((entry) => entry && nonEmpty(entry.requestId));
  const found = list.find((entry) => String(entry.requestId) === String(storedId));
  return found ? found.requestId : null;
}

/**
 * Permintaan yang dipilih setelah satu permintaan berhasil disimpan:
 * permintaan berikutnya yang belum lengkap menurut urutan daftar (memutar
 * ke awal). Bila semua sudah lengkap, tetap di permintaan yang baru disimpan.
 * `savedId` dianggap lengkap walau daftar masih memuat status lamanya.
 */
export function nextRequestAfterSave({ items = [], savedId = null } = {}) {
  const list = (Array.isArray(items) ? items : [])
    .filter((entry) => entry && nonEmpty(entry.requestId));
  if (list.length === 0) return nonEmpty(savedId) ? savedId : null;
  const savedIdx = nonEmpty(savedId)
    ? list.findIndex((entry) => String(entry.requestId) === String(savedId))
    : -1;
  const start = savedIdx >= 0 ? savedIdx : -1;
  for (let step = 1; step <= list.length; step += 1) {
    const candidate = list[(start + step + list.length) % list.length];
    if (!candidate) continue;
    const isSaved = nonEmpty(savedId) && String(candidate.requestId) === String(savedId);
    if (isSaved || candidate.done === true) continue;
    return candidate.requestId;
  }
  if (savedIdx >= 0) return list[savedIdx].requestId;
  return nonEmpty(savedId) ? savedId : null;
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

/** Warna tombol selesai: emas bila masih ada permintaan belum ditanggapi, hijau bila semua selesai. */
export function finishButtonState(progress = {}) {
  const total = Number(progress?.total ?? 0);
  const allDone = progress?.allDone === true;
  return total > 0 && !allDone ? 'pending' : 'done';
}

export function requestCommentSnippet(text, maxLength = 60) {
  const single = String(text ?? '').replace(/\s+/g, ' ').trim();
  if (!single) return '';
  const limit = Number.isFinite(maxLength) && maxLength > 1 ? Math.floor(maxLength) : 60;
  if (single.length <= limit) return single;
  return `${single.slice(0, limit - 1).trimEnd()}…`;
}
