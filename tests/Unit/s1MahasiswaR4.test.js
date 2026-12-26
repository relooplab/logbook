import assert from 'node:assert/strict';
import test from 'node:test';

import { resolveResponseDraft, validateResponse } from '../../resources/js/student/reviewLogic.js';

test('draf tanggapan hanya berisi teks dan validasi mewajibkan teks tidak kosong', () => {
  assert.equal(typeof resolveResponseDraft, 'function');
  for (const item of [
    { requestId: 1, status: null, reason: '' },
    { requestId: 2, status: '', reason: 'Alasan lama' },
    { requestId: 3 },
  ]) {
    const draft = resolveResponseDraft(item);
    assert.equal('status' in draft, false);
    assert.equal(draft.reason, item.reason || '');
  }
  assert.equal(validateResponse({ reason: '   ' }).ok, false);
  assert.equal(validateResponse({ reason: 'Isi tanggapan' }).ok, true);
});

test('draf tanggapan tidak menghilangkan teks tersimpan dan mengabaikan status sisa', () => {
  assert.deepEqual(
    resolveResponseDraft({ requestId: 7, status: 'Sebagian', reason: 'Lama' }),
    { reason: 'Lama' },
  );
  assert.deepEqual(
    resolveResponseDraft(
      { requestId: 7, status: 'Sebagian', reason: 'Lama' },
      { status: '', reason: 'Baru' },
    ),
    { reason: 'Baru' },
  );
  // Draf lokal tanpa field reason tidak menghapus teks tersimpan.
  assert.deepEqual(
    resolveResponseDraft(
      { requestId: 7, status: 'Sebagian', reason: 'Lama' },
      { status: 'Sudah' },
    ),
    { reason: 'Lama' },
  );
  assert.deepEqual(
    resolveResponseDraft(
      { requestId: 7, status: 'Sebagian', reason: 'Lama' },
      { status: 'Sudah', reason: 'Baru' },
    ),
    { reason: 'Baru' },
  );
});
