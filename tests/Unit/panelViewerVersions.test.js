import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

import {
  CONFLICT_FALLBACK_MESSAGE,
  adoptVersions,
  conflictMessage,
  createMutationQueue,
  versionsFromConfig,
  versionsFromHeaders,
  versionsPayload,
} from '../../resources/js/components/pdf/viewerVersions.js';

test('versi awal dari konfigurasi viewer memakai contentVersion/fileVersion dan default 1', () => {
  assert.deepEqual(versionsFromConfig({ contentVersion: 4, fileVersion: 2 }), { content: 4, file: 2 });
  assert.deepEqual(versionsFromConfig({ content_version: '3', file_version: '5' }), { content: 3, file: 5 });
  assert.deepEqual(versionsFromConfig({}), { content: 1, file: 1 });
  assert.deepEqual(versionsFromConfig({ contentVersion: 0, fileVersion: 'x' }), { content: 1, file: 1 });
});

test('adoptVersions mengadopsi versi dari respons sebagian tanpa menimpa yang tidak ada', () => {
  const start = { content: 2, file: 3 };
  assert.equal(adoptVersions(start, {}), start);
  assert.equal(adoptVersions(start, null), start);
  assert.equal(adoptVersions(start, { content_version: 2, file_version: 3 }), start);

  const next = adoptVersions(start, { content_version: 5 });
  assert.deepEqual(next, { content: 5, file: 3 });
  const nextFile = adoptVersions(next, { file_version: 4 });
  assert.deepEqual(nextFile, { content: 5, file: 4 });
  assert.deepEqual(adoptVersions(nextFile, { content_version: '7', file_version: '6' }), { content: 7, file: 6 });
});

test('versionsPayload mengirim content_version dan file_version', () => {
  assert.deepEqual(versionsPayload({ content: 4, file: 2 }), { content_version: 4, file_version: 2 });
  assert.deepEqual(versionsPayload(null), { content_version: 1, file_version: 1 });
});

test('versionsFromHeaders membaca header versi daftar komentar', () => {
  const headers = { 'x-content-version': '6', 'x-file-version': '2' };
  const response = { headers: { get: (name) => headers[String(name).toLowerCase()] ?? null } };
  assert.deepEqual(versionsFromHeaders(response), { content_version: 6, file_version: 2 });
  assert.deepEqual(versionsFromHeaders({ headers: { get: () => null } }), {});
  assert.deepEqual(versionsFromHeaders(null), {});
});

test('conflictMessage memakai pesan server bila ada, fallback jelas bila kosong', () => {
  assert.equal(conflictMessage({ message: 'Data sudah berubah di tab lain.' }), 'Data sudah berubah di tab lain.');
  assert.equal(conflictMessage({ message: '   ' }), CONFLICT_FALLBACK_MESSAGE);
  assert.equal(conflictMessage(null), CONFLICT_FALLBACK_MESSAGE);
  assert.match(CONFLICT_FALLBACK_MESSAGE, /coba lagi/i);
});

test('createMutationQueue menjalankan mutasi berurutan dan tetap lanjut setelah gagal', async () => {
  const enqueue = createMutationQueue();
  const events = [];
  let version = 1;
  const first = enqueue(async () => {
    events.push('a-mulai');
    await Promise.resolve();
    version += 1;
    events.push('a-selesai');
    return version;
  });
  const second = enqueue(async () => {
    events.push('b-mulai');
    return version;
  });
  const failed = enqueue(async () => {
    events.push('c-gagal');
    throw new Error('uji gagal');
  });
  const fourth = enqueue(async () => {
    events.push('d-mulai');
    return version;
  });

  await assert.rejects(failed, /uji gagal/);
  assert.equal(await first, 2);
  assert.equal(await second, 2);
  assert.equal(await fourth, 2);
  assert.deepEqual(events, ['a-mulai', 'a-selesai', 'b-mulai', 'c-gagal', 'd-mulai']);
});

test('PdfViewerApp mengirim versi, antre mutasi, menangani 409, dan tidak mengimpor ZOOM_OPTIONS', () => {
  const source = readFileSync(new URL('../../resources/js/components/PdfViewerApp.jsx', import.meta.url), 'utf8');
  assert.ok(!/ZOOM_OPTIONS/.test(source), 'ZOOM_OPTIONS tidak lagi diimpor/dipakai di PdfViewerApp');
  assert.ok(/createMutationQueue/.test(source), 'mutasi memakai antrean berurutan');
  assert.ok(/versionsPayload\(versionsRef\.current\)/.test(source), 'payload mutasi membaca versi terbaru');
  assert.ok(/status === 409/.test(source), '409 ditangani khusus');
  assert.ok(/reloadComments/.test(source), '409 memuat ulang daftar catatan');
  assert.ok(/versionsFromHeaders/.test(source), 'header versi daftar komentar diadopsi');
  assert.ok(/versionsFromConfig/.test(source), 'versi awal diambil dari konfigurasi viewer');
});
