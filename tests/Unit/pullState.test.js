import assert from 'node:assert/strict';
import test from 'node:test';
import { createEntryVersions } from '../../resources/js/student/entryVersions.js';
import {
  parsePullResponse,
  applyPullResponse,
  pullMessage,
  canPullAnnotations,
} from '../../resources/js/student/pullState.js';

test('applyPullResponse menerapkan rows, content_version, dan file_version dari respons pull', () => {
  const current = {
    rows: [{ row_id: 'lama', perbaikan: 'Sebelum pull' }],
    entry: { id: 3, content_version: 4, file_version: 2 },
  };
  const data = {
    ok: true,
    pulled: 2,
    skipped_resolved: 0,
    skipped_empty: 1,
    skipped_answered: 0,
    rows: [
      { row_id: 'lama', perbaikan: 'Sebelum pull' },
      { row_id: 'baru-1', anotasi_comment_id: 91, perbaikan: 'Poin legacy satu' },
      { row_id: 'baru-2', anotasi_comment_id: 92, perbaikan: 'Poin legacy dua' },
    ],
    content_version: 5,
    file_version: 2,
  };

  const parsed = parsePullResponse(data);
  assert.equal(parsed.pulled, 2);
  assert.equal(parsed.skippedEmpty, 1);
  assert.equal(parsed.rows.length, 3);

  const next = applyPullResponse(current, data);
  assert.deepEqual(next.rows, data.rows);
  assert.equal(next.entry.content_version, 5);
  assert.equal(next.entry.file_version, 2);
  assert.equal(next.entry.id, 3);

  // Store versi sinkron yang dipakai mutasi berikutnya ikut memakai versi baru (tidak 409).
  const store = createEntryVersions(current.entry);
  store.adopt(next.versions);
  assert.deepEqual(store.versions(), { content_version: 5, file_version: 2 });
});

test('applyPullResponse mempertahankan rows lama bila respons tanpa rows, tetapi tetap mengadopsi versi', () => {
  const current = {
    rows: [{ row_id: 'lama' }],
    entry: { content_version: 2, file_version: 1 },
  };
  const next = applyPullResponse(current, { pulled: 0, content_version: 3, file_version: 1 });
  assert.deepEqual(next.rows, [{ row_id: 'lama' }]);
  assert.equal(next.entry.content_version, 3);
  assert.equal(next.entry.file_version, 1);
});

test('pullMessage membedakan ada hasil vs belum ada yang baru, dan menyebut yang kosong dilewati', () => {
  assert.equal(
    pullMessage({ mode: 'revision', pulled: 2, skippedEmpty: 1 }),
    '2 jawaban sudah disalin. Kembali dan lengkapi. 1 yang kosong dilewati.',
  );
  assert.equal(
    pullMessage({ mode: 'logbook', pulled: 1, skippedEmpty: 0 }),
    '1 poin sudah disalin. Kembali dan lengkapi.',
  );
  assert.equal(
    pullMessage({ mode: 'revision', pulled: 0, skippedEmpty: 0 }),
    'Belum ada yang baru. Tandai dulu, lalu klik lagi.',
  );
});

test('canPullAnnotations hanya mengizinkan pull saat ada URL, canEdit, dan tidak sibuk', () => {
  assert.equal(canPullAnnotations({ url: '/pull', canEdit: true, busy: false }), true);
  assert.equal(canPullAnnotations({ url: '/pull', canEdit: false, busy: false }), false);
  assert.equal(canPullAnnotations({ url: '/pull', canEdit: true, busy: true }), false);
  assert.equal(canPullAnnotations({ url: null, canEdit: true, busy: false }), false);
  assert.equal(canPullAnnotations({}), false);
});
