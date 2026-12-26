import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

import {
  MAX_CACHED_DOCUMENTS,
  MAX_LIVE_CANVASES,
  MAX_PDF_WIDTH,
  MAX_PIXEL_RATIO,
  PDF_MESSAGES,
  computeRenderSize,
  mapPdfError,
  selectCanvasesToRelease,
  selectDocumentsToRelease,
} from '../../resources/js/finalization/pdfPreviewModel.js';

test('mapPdfError: 404, 401/403, halaman login, PDF rusak, kata sandi, dan galat lain', () => {
  assert.deepEqual(mapPdfError({ kind: 'not-found', status: 404 }), {
    kind: 'not-found',
    message: PDF_MESSAGES.notFound,
    retry: true,
  });
  assert.equal(
    mapPdfError({ kind: 'not-found', status: 404 }).message,
    'Berkas tidak ditemukan di server.',
  );

  for (const status of [401, 403]) {
    const mapped = mapPdfError({ status });
    assert.equal(mapped.kind, 'forbidden');
    assert.equal(
      mapped.message,
      'Anda tidak dapat membuka berkas ini. Muat ulang halaman lalu coba lagi.',
    );
    assert.equal(mapped.retry, true);
  }

  // Halaman login yang dialihkan berstatus 200 tetapi bertipe HTML.
  const login = mapPdfError({ kind: 'login-html', status: 200, contentType: 'text/html; charset=UTF-8' });
  assert.equal(login.kind, 'forbidden');
  assert.equal(login.message, PDF_MESSAGES.forbidden);
  assert.equal(login.retry, true);

  const password = mapPdfError({ name: 'PasswordException', code: 1 });
  assert.equal(password.kind, 'password');
  assert.equal(password.message, 'PDF ini memakai kata sandi. Buka di tab baru untuk membacanya.');
  assert.equal(password.retry, false);

  const corrupt = mapPdfError({ name: 'InvalidPDFException' });
  assert.equal(corrupt.kind, 'corrupt');
  assert.equal(corrupt.message, 'PDF tidak dapat dibaca. Coba buka di tab baru.');
  assert.equal(corrupt.retry, true);

  for (const error of [
    new TypeError('Failed to fetch'),
    { kind: 'http', status: 500 },
    { kind: 'network' },
    null,
  ]) {
    const mapped = mapPdfError(error);
    assert.equal(mapped.kind, 'unknown');
    assert.equal(mapped.message, 'PDF gagal dimuat. Periksa koneksi lalu coba lagi.');
    assert.equal(mapped.retry, true);
  }
});

test('mapPdfError: status HTTP menang atas nama galat pdf.js', () => {
  assert.equal(mapPdfError({ name: 'UnexpectedResponseException', status: 404 }).kind, 'not-found');
  assert.equal(mapPdfError({ name: 'UnexpectedResponseException', status: 403 }).kind, 'forbidden');
  assert.equal(mapPdfError({ kind: 'forbidden', status: 403 }).message, PDF_MESSAGES.forbidden);
});

test('mapPdfError: UnknownErrorException dengan details FormatError dipetakan ke PDF rusak', () => {
  const wrapped = mapPdfError({
    name: 'UnknownErrorException',
    message: 'UnknownErrorException: PDF format error',
    details: 'FormatError: Invalid PDF structure.',
  });
  assert.equal(wrapped.kind, 'corrupt');
  assert.equal(wrapped.message, 'PDF tidak dapat dibaca. Coba buka di tab baru.');
  assert.equal(wrapped.retry, true);

  const other = mapPdfError({
    name: 'UnknownErrorException',
    message: 'UnknownErrorException: boom',
    details: 'Error: something else',
  });
  assert.equal(other.kind, 'unknown');
  assert.equal(other.message, 'PDF gagal dimuat. Periksa koneksi lalu coba lagi.');
  assert.equal(other.retry, true);
});

test('selectCanvasesToRelease: delapan canvas hidup dipertahankan, yang terjauh dilepas', () => {
  assert.equal(MAX_LIVE_CANVASES, 8);
  const eight = Array.from({ length: 8 }, (_, index) => ({ pageNumber: index + 1, distance: index + 1 }));
  assert.deepEqual(selectCanvasesToRelease(eight), []);

  const entries = [
    { pageNumber: 1, distance: 900 },
    { pageNumber: 2, distance: 100 },
    { pageNumber: 3, distance: 700 },
    { pageNumber: 4, distance: 200 },
    { pageNumber: 5, distance: 300 },
    { pageNumber: 6, distance: 800 },
    { pageNumber: 7, distance: 400 },
    { pageNumber: 8, distance: 500 },
    { pageNumber: 9, distance: 50 },
    { pageNumber: 10, distance: 600 },
  ];
  const released = selectCanvasesToRelease(entries);
  assert.deepEqual(
    released.map((entry) => entry.pageNumber).sort((a, b) => a - b),
    [1, 6],
  );
  // Semua yang tersisa adalah delapan yang paling dekat.
  const releasedSet = new Set(released);
  const kept = entries.filter((entry) => !releasedSet.has(entry));
  assert.equal(kept.length, 8);
  assert.ok(kept.every((entry) => entry.distance <= 700));
  assert.ok(released.every((entry) => entry.distance >= 800));
});

test('selectCanvasesToRelease: batas dapat diubah dan jarak tidak valid dianggap terjauh', () => {
  const entries = [
    { pageNumber: 1, distance: 10 },
    { pageNumber: 2, distance: 20 },
    { pageNumber: 3, distance: 30 },
    { pageNumber: 4, distance: Number.NaN },
  ];
  const released = selectCanvasesToRelease(entries, 2);
  assert.deepEqual(released.map((entry) => entry.pageNumber).sort(), [3, 4]);
  assert.deepEqual(selectCanvasesToRelease(entries, 4), []);
  assert.deepEqual(selectCanvasesToRelease([], 0), []);
});

test('selectDocumentsToRelease: hanya dua dokumen terakhir dipakai yang disimpan', () => {
  assert.equal(MAX_CACHED_DOCUMENTS, 2);
  assert.deepEqual(
    selectDocumentsToRelease([
      { key: '/a', lastUsed: 1 },
      { key: '/b', lastUsed: 2 },
    ]),
    [],
  );

  const entries = [
    { key: '/a', lastUsed: 3 },
    { key: '/b', lastUsed: 1 },
    { key: '/c', lastUsed: 5 },
    { key: '/d', lastUsed: 2 },
  ];
  const released = selectDocumentsToRelease(entries);
  assert.deepEqual(released.map((entry) => entry.key).sort(), ['/b', '/d']);
  const releasedSet = new Set(released);
  const kept = entries.filter((entry) => !releasedSet.has(entry));
  assert.deepEqual(kept.map((entry) => entry.key).sort(), ['/a', '/c']);
});

test('selectDocumentsToRelease: batas dapat diubah dan lastUsed sama memakai urutan terakhir', () => {
  const entries = [
    { key: '/lama', lastUsed: 1 },
    { key: '/baru', lastUsed: 1 },
    { key: '/paling-baru', lastUsed: 1 },
  ];
  const released = selectDocumentsToRelease(entries, 2);
  assert.deepEqual(released.map((entry) => entry.key), ['/lama']);
  assert.deepEqual(selectDocumentsToRelease(entries, 3), []);
});

test('computeRenderSize: lebar mengikuti wadah, dibatasi 820 px, dan rasio piksel maksimal 2', () => {
  assert.equal(MAX_PDF_WIDTH, 820);
  assert.equal(MAX_PIXEL_RATIO, 2);

  const kecil = computeRenderSize({
    containerWidth: 360,
    pageWidth: 595,
    pageHeight: 842,
    devicePixelRatio: 1,
  });
  assert.equal(kecil.cssWidth, 360);
  assert.equal(kecil.pixelRatio, 1);
  assert.equal(kecil.pixelWidth, 360);
  assert.ok(Math.abs(kecil.scale - 360 / 595) < 1e-9);
  assert.ok(Math.abs(kecil.pixelHeight - Math.round(360 * 842 / 595)) <= 1);

  const besar = computeRenderSize({
    containerWidth: 1400,
    pageWidth: 595,
    pageHeight: 842,
    devicePixelRatio: 3,
  });
  assert.equal(besar.cssWidth, 820);
  assert.equal(besar.pixelRatio, 2);
  assert.equal(besar.pixelWidth, 1640);
  assert.ok(Math.abs(besar.scale - (820 / 595) * 2) < 1e-9);
});

test('computeRenderSize: devicePixelRatio pecahan diikuti dan masukan tidak wajar tidak menghasilkan nol', () => {
  const retina = computeRenderSize({
    containerWidth: 390,
    pageWidth: 600,
    pageHeight: 800,
    devicePixelRatio: 1.5,
  });
  assert.equal(retina.cssWidth, 390);
  assert.equal(retina.pixelRatio, 1.5);
  assert.equal(retina.pixelWidth, 585);

  const tanpaLebar = computeRenderSize({
    containerWidth: 0,
    pageWidth: 0,
    pageHeight: 0,
    devicePixelRatio: 0,
  });
  assert.equal(tanpaLebar.cssWidth, 1);
  assert.equal(tanpaLebar.pixelRatio, 1);
  assert.ok(tanpaLebar.pixelWidth >= 1);
  assert.ok(tanpaLebar.pixelHeight >= 1);
  assert.ok(tanpaLebar.scale > 0);
});

test('pdfPreview tidak menebak halaman dari byte mentah PDF', () => {
  const source = readFileSync(
    new URL('../../resources/js/finalization/pdfPreview.js', import.meta.url),
    'utf8',
  );
  assert.doesNotMatch(source, /\bisObjectPage\b/);
  assert.doesNotMatch(source, /bytes\.indexOf/);
  assert.doesNotMatch(source, /TextDecoder\(['"]latin1['"]\)/);
});

test('pdfPreview mengambil halaman 1 sekali saja saat memuat dokumen', () => {
  const source = readFileSync(
    new URL('../../resources/js/finalization/pdfPreview.js', import.meta.url),
    'utf8',
  );
  assert.equal((source.match(/\.getPage\(1\)/g) || []).length, 1);
});
