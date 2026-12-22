/**
 * Logika murni versi data (content_version/file_version) untuk Buka PDF.
 * Dipisahkan dari React agar dapat diuji unit dan dipakai ulang oleh
 * mutasi yang berurutan.
 */

export const DEFAULT_VERSIONS = Object.freeze({ content: 1, file: 1 });

export const CONFLICT_FALLBACK_MESSAGE =
  'Catatan sudah berubah di tab lain. Daftar catatan sudah dimuat ulang; periksa lalu coba lagi.';

function positiveInt(value) {
  const n = Number(value);
  return Number.isInteger(n) && n >= 1 ? n : null;
}

/** Versi awal dari window.PDF_VIEWER_DATA (camelCase) atau payload snake_case. */
export function versionsFromConfig(data = {}) {
  const content = positiveInt(data?.contentVersion ?? data?.content_version ?? 1);
  const file = positiveInt(data?.fileVersion ?? data?.file_version ?? 1);
  return { content: content ?? 1, file: file ?? 1 };
}

/** Adopsi versi dari respons sukses/konflik; field yang tidak ada dipertahankan. */
export function adoptVersions(current, source) {
  const base = current || DEFAULT_VERSIONS;
  if (!source || typeof source !== 'object') return base;
  const content = positiveInt(source.content_version ?? source.contentVersion);
  const file = positiveInt(source.file_version ?? source.fileVersion);
  if (content === null && file === null) return base;
  const next = {
    content: content ?? base.content ?? 1,
    file: file ?? base.file ?? 1,
  };
  if (next.content === base.content && next.file === base.file) return base;
  return next;
}

/** Payload versi yang dikirim pada tambah, ubah, dan hapus. */
export function versionsPayload(current) {
  const v = current || DEFAULT_VERSIONS;
  return {
    content_version: positiveInt(v.content) ?? 1,
    file_version: positiveInt(v.file) ?? 1,
  };
}

/** Baca header versi dari respons daftar komentar (bila server menyertakannya). */
export function versionsFromHeaders(response) {
  if (!response || typeof response.headers?.get !== 'function') return {};
  const content = positiveInt(response.headers.get('X-Content-Version'));
  const file = positiveInt(response.headers.get('X-File-Version'));
  const out = {};
  if (content !== null) out.content_version = content;
  if (file !== null) out.file_version = file;
  return out;
}

/** Pesan 409: pakai pesan server bila ada, selain itu pesan jelas untuk pengguna. */
export function conflictMessage(body, fallback = CONFLICT_FALLBACK_MESSAGE) {
  if (body && typeof body === 'object' && typeof body.message === 'string' && body.message.trim()) {
    return body.message.trim();
  }
  return fallback;
}

/**
 * Antrean mutasi: setiap tugas menunggu tugas sebelumnya selesai (berhasil
 * maupun gagal), sehingga mutasi kedua membaca versi hasil mutasi pertama.
 */
export function createMutationQueue() {
  let tail = Promise.resolve();
  return (task) => {
    const run = tail.then(task, task);
    tail = run.then(() => undefined, () => undefined);
    return run;
  };
}
