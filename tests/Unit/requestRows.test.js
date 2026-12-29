import assert from 'node:assert/strict';
import test from 'node:test';

import { replaceRequestRow } from '../../resources/js/student/cardSync.js';

test('replaceRequestRow membuang baris lama untuk request/poin yang sama tanpa menghapus baris lain', () => {
  const rows = [
    { row_id: 'old-1', review_request_id: 1, point_id: 2, perbaikan: 'lama' },
    { row_id: 'other', review_request_id: 2, point_id: 3, perbaikan: 'lain' },
    { row_id: 'legacy', review_request_id: null, point_id: null, perbaikan: 'legacy' },
  ];
  const linked = { row_id: 'new-1', review_request_id: 1, point_id: 2, perbaikan: 'baru' };
  const next = replaceRequestRow(rows, linked, { requestId: 1, pointId: 2 });
  assert.deepEqual(next.map((r) => r.row_id), ['other', 'legacy', 'new-1']);
});

test('replaceRequestRow mempertahankan baris lama jika target tidak ditunjuk', () => {
  const rows = [{ row_id: 'a', review_request_id: 9, point_id: 9 }];
  const next = replaceRequestRow(rows, { row_id: 'b' }, { requestId: null, pointId: null });
  assert.equal(next.length, 2);
});
