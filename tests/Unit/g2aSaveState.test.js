import assert from 'node:assert/strict';
import test from 'node:test';
import {
  createSaveState,
  saveReducer,
  canSubmitSave,
  saveLabel,
  makeOperationId,
  resolveConflict,
} from '../../resources/js/student/saveState.js';

test('state machine simpan: dirty -> saving -> saved, error bisa di-retry', () => {
  let s = createSaveState();
  assert.equal(s.status, 'idle');
  s = saveReducer(s, { type: 'EDIT' });
  assert.equal(s.status, 'dirty');
  s = saveReducer(s, { type: 'SAVE_START' });
  assert.equal(s.status, 'saving');
  s = saveReducer(s, { type: 'SAVE_OK', savedAt: '2026-12-20T10:00:00Z' });
  assert.equal(s.status, 'saved');
  assert.equal(s.lastSavedAt, '2026-12-20T10:00:00Z');
  s = saveReducer(s, { type: 'EDIT' });
  s = saveReducer(s, { type: 'SAVE_FAIL', error: 'Jaringan putus' });
  assert.equal(s.status, 'error');
  assert.equal(s.error, 'Jaringan putus');
  s = saveReducer(s, { type: 'RETRY' });
  assert.equal(s.status, 'saving');
  s = saveReducer(s, { type: 'SAVE_OK' });
  assert.equal(s.status, 'saved');
});

test('edit saat penyimpanan berjalan tidak diturunkan menjadi tersimpan', () => {
  let s = saveReducer(createSaveState(), { type: 'EDIT' });
  s = saveReducer(s, { type: 'SAVE_START' });
  s = saveReducer(s, { type: 'EDIT' });
  assert.equal(s.status, 'saving');
  assert.equal(s.queued, true);
  s = saveReducer(s, { type: 'SAVE_OK' });
  assert.equal(s.status, 'dirty');
  assert.equal(s.queued, false);
});

test('kirim diblokir selama belum tersimpan, gagal, konflik, atau sedang menyimpan', () => {
  assert.equal(canSubmitSave(createSaveState()), true);
  assert.equal(canSubmitSave({ status: 'saved' }), true);
  for (const status of ['dirty', 'saving', 'error', 'conflict']) {
    assert.equal(canSubmitSave({ status }), false, status);
  }
  const labelError = saveLabel({ status: 'error' });
  assert.match(labelError, /Gagal menyimpan/);
  assert.match(labelError, /Coba lagi/);
  assert.equal(saveLabel({ status: 'saving' }), 'Menyimpan…');
  assert.equal(saveLabel({ status: 'saved' }), 'Tersimpan');
});

test('409 tidak menimpa perubahan server dengan versi lokal basi', () => {
  let s = saveReducer(createSaveState(), { type: 'EDIT' });
  s = saveReducer(s, { type: 'SAVE_START' });
  s = saveReducer(s, { type: 'CONFLICT', server: { content_version: 7, file_version: 2, message: 'Versi berubah' } });
  assert.equal(s.status, 'conflict');
  assert.equal(canSubmitSave(s), false);
  const local = { content_version: 5, file_version: 2, topik: 'Draf saya', cards: [{ text: 'Lokal' }] };
  const server = { content_version: 7, file_version: 2, topik: 'Diubah server', cards: [{ text: 'Server' }], review_cycle: 2 };
  const out = resolveConflict({ local, server });
  assert.equal(out.conflict, true);
  assert.equal(out.autoRetry, false);
  assert.equal(out.merged.content_version, 7);
  assert.equal(out.merged.topik, 'Diubah server');
  assert.equal(out.merged.file_version, 2);
  assert.deepEqual(out.localOnly.cards, [{ text: 'Lokal' }]);
  assert.match(out.message, /lebih baru/);
});

test('operation_id stabil untuk aksi logis yang sama dan berbeda untuk aksi berbeda', () => {
  const a = makeOperationId('annotation-create', { entryId: 5, page: 2, x1: 0.1, y1: 0.2, x2: 0.3, y2: 0.4, text: 'Halo' });
  const b = makeOperationId('annotation-create', { text: 'Halo', y2: 0.4, x2: 0.3, y1: 0.2, x1: 0.1, page: 2, entryId: 5 });
  assert.equal(a, b);
  assert.match(a, /^lb-annotation-create-[a-z0-9]+$/);
  const c = makeOperationId('annotation-create', { entryId: 5, page: 2, x1: 0.1, y1: 0.2, x2: 0.3, y2: 0.4, text: 'Halo!' });
  assert.notEqual(a, c);
  const d = makeOperationId('draft-save', { entryId: 5, contentVersion: 3, text: 'Halo' });
  assert.notEqual(a, d);
  assert.ok(a.length <= 100);
});
