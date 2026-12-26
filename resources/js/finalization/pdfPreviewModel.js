export const MAX_LIVE_CANVASES = 8;
export const MAX_CACHED_DOCUMENTS = 2;
export const MAX_PDF_WIDTH = 820;
export const MAX_PIXEL_RATIO = 2;

export const PDF_MESSAGES = {
  notFound: 'Berkas tidak ditemukan di server.',
  forbidden: 'Anda tidak dapat membuka berkas ini. Muat ulang halaman lalu coba lagi.',
  password: 'PDF ini memakai kata sandi. Buka di tab baru untuk membacanya.',
  corrupt: 'PDF tidak dapat dibaca. Coba buka di tab baru.',
  generic: 'PDF gagal dimuat. Periksa koneksi lalu coba lagi.',
};

const CORRUPT_ERROR_NAMES = new Set([
  'InvalidPDFException',
  'FormatError',
  'MissingPDFException',
  'UnexpectedResponseException',
]);

/**
 * Memetakan galat pengambilan/pembacaan PDF ke pesan K5.
 * Status HTTP diperiksa lebih dulu karena pdf.js dapat membungkusnya
 * dalam UnexpectedResponseException.
 */
export function mapPdfError(error) {
  const info = error && typeof error === 'object' ? error : {};
  const status = Number(info.status);
  const kind = typeof info.kind === 'string' ? info.kind : '';
  const name = typeof info.name === 'string' ? info.name : '';
  const details = typeof info.details === 'string' ? info.details.trim() : '';

  if (status === 404 || kind === 'not-found') {
    return { kind: 'not-found', message: PDF_MESSAGES.notFound, retry: true };
  }

  if (
    status === 401
    || status === 403
    || kind === 'forbidden'
    || kind === 'login-html'
  ) {
    return { kind: 'forbidden', message: PDF_MESSAGES.forbidden, retry: true };
  }

  if (kind === 'password' || name === 'PasswordException') {
    return { kind: 'password', message: PDF_MESSAGES.password, retry: false };
  }

  if (
    kind === 'corrupt'
    || CORRUPT_ERROR_NAMES.has(name)
    || (name === 'UnknownErrorException' && /^FormatError\b/.test(details))
  ) {
    return { kind: 'corrupt', message: PDF_MESSAGES.corrupt, retry: true };
  }

  return { kind: 'unknown', message: PDF_MESSAGES.generic, retry: true };
}

function distanceOf(entry) {
  const value = Number(entry?.distance);
  return Number.isFinite(value) ? Math.abs(value) : Number.POSITIVE_INFINITY;
}

/**
 * Memilih canvas yang harus dilepas agar paling banyak `maxLive` tetap hidup.
 * Entri dengan jarak terkecil ke layar dipertahankan; sisanya dilepas.
 */
export function selectCanvasesToRelease(entries, maxLive = MAX_LIVE_CANVASES) {
  const list = Array.isArray(entries) ? entries.filter(Boolean) : [];
  const limit = Number.isFinite(maxLive) ? Math.max(0, Math.floor(maxLive)) : MAX_LIVE_CANVASES;
  if (list.length <= limit) return [];
  if (limit === 0) return list.slice();

  const ranked = list
    .map((entry, index) => ({ entry, index, distance: distanceOf(entry) }))
    .sort((a, b) => (a.distance - b.distance) || (a.index - b.index));
  const keep = new Set(ranked.slice(0, limit).map((item) => item.entry));

  return list.filter((entry) => !keep.has(entry));
}

/**
 * Memilih dokumen cache yang harus dilepas agar paling banyak `maxDocuments`
 * tetap disimpan. `lastUsed` lebih besar berarti lebih baru dipakai.
 */
export function selectDocumentsToRelease(entries, maxDocuments = MAX_CACHED_DOCUMENTS) {
  const list = Array.isArray(entries) ? entries.filter(Boolean) : [];
  const limit = Number.isFinite(maxDocuments)
    ? Math.max(0, Math.floor(maxDocuments))
    : MAX_CACHED_DOCUMENTS;
  if (list.length <= limit) return [];
  if (limit === 0) return list.slice();

  const ranked = list
    .map((entry, index) => {
      const value = Number(entry.lastUsed);
      return {
        entry,
        index,
        lastUsed: Number.isFinite(value) ? value : Number.NEGATIVE_INFINITY,
      };
    })
    .sort((a, b) => (b.lastUsed - a.lastUsed) || (b.index - a.index));
  const keep = new Set(ranked.slice(0, limit).map((item) => item.entry));

  return list.filter((entry) => !keep.has(entry));
}

/**
 * Menghitung ukuran render PDF dalam CSS px dan piksel perangkat.
 * `pageWidth`/`pageHeight` adalah ukuran halaman pada skala 1.
 */
export function computeRenderSize({
  containerWidth,
  pageWidth,
  pageHeight,
  devicePixelRatio = 1,
} = {}) {
  const rawWidth = Number(containerWidth);
  const cssWidth = Number.isFinite(rawWidth) && rawWidth > 0
    ? Math.min(MAX_PDF_WIDTH, rawWidth)
    : 1;
  const safeCssWidth = Math.max(1, cssWidth);

  const rawRatio = Number(devicePixelRatio);
  const pixelRatio = Math.min(
    MAX_PIXEL_RATIO,
    Math.max(1, Number.isFinite(rawRatio) && rawRatio > 0 ? rawRatio : 1),
  );

  const baseWidth = Number(pageWidth) > 0 ? Number(pageWidth) : 1;
  const baseHeight = Number(pageHeight) > 0 ? Number(pageHeight) : 1;
  const scale = (safeCssWidth / baseWidth) * pixelRatio;

  return {
    cssWidth: safeCssWidth,
    pixelRatio,
    scale,
    pixelWidth: Math.max(1, Math.round(safeCssWidth * pixelRatio)),
    pixelHeight: Math.max(
      1,
      Math.round(safeCssWidth * (baseHeight / baseWidth) * pixelRatio),
    ),
  };
}
