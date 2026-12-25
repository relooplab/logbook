import assert from 'node:assert/strict';
import test from 'node:test';

import { resolveResponseDraft, validateResponse } from '../../resources/js/student/reviewLogic.js';

test('draf tanggapan tidak mengisi Sudah saat status kosong', () => {
  assert.equal(typeof resolveResponseDraft, 'function');
  for (const item of [
    { requestId: 1, status: null, reason: '' },
    { requestId: 2, status: '', reason: 'Alasan lama' },
    { requestId: 3 },
  ]) {
    const draft = resolveResponseDraft(item);
    assert.equal(draft.status, '');
    assert.notEqual(draft.status, 'Sudah');
    assert.equal(validateResponse({ status: draft.status, reason: draft.reason }).ok, false);
  }
});

test('draf tanggapan mempertahankan status tersimpan dan pilihan lokal', () => {
  assert.deepEqual(
    resolveResponseDraft({ requestId: 7, status: 'Sebagian', reason: 'Lama' }),
    { status: 'Sebagian', reason: 'Lama' },
  );
  assert.deepEqual(
    resolveResponseDraft(
      { requestId: 7, status: 'Sebagian', reason: 'Lama' },
      { status: '', reason: 'Baru' },
    ),
    { status: '', reason: 'Baru' },
  );
  assert.deepEqual(
    resolveResponseDraft(
      { requestId: 7, status: 'Sebagian', reason: 'Lama' },
      { status: 'Sudah', reason: 'Baru' },
    ),
    { status: 'Sudah', reason: 'Baru' },
  );
});
