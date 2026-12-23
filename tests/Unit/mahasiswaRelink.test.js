import assert from 'node:assert/strict';
import test from 'node:test';

import { detachRowAnnotationLink } from '../../resources/js/student/relinkRow.js';

test('relink melepas anotasi_comment_id baris target saja', () => {
  const rows = [
    { row_id: 'r1', anotasi_comment_id: 11, perbaikan: 'Target' },
    { row_id: 'r2', anotasi_comment_id: 12, perbaikan: 'Lain' },
    { row_id: 'r3', perbaikan: 'Tanpa tautan' },
  ];
  const result = detachRowAnnotationLink(rows, 'r1');
  assert.equal(result.changed, true);
  assert.equal(result.rows[0].anotasi_comment_id, null);
  assert.equal(result.rows[0].perbaikan, 'Target');
  assert.equal(result.rows[1], rows[1]);
  assert.equal(result.rows[2], rows[2]);
  assert.equal(rows[0].anotasi_comment_id, 11);
});

test('relink baris tanpa tautan atau row_id tidak berubah', () => {
  const rows = [{ row_id: 'r1', anotasi_comment_id: null }];
  assert.deepEqual(detachRowAnnotationLink(rows, 'r1'), { rows, changed: false });
  assert.deepEqual(detachRowAnnotationLink(rows, 'unknown'), { rows, changed: false });
  assert.deepEqual(detachRowAnnotationLink(null, 'r1'), { rows: null, changed: false });
});
