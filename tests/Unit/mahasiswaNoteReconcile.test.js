import assert from 'node:assert/strict';
import test from 'node:test';

import {
  annotationGoneAfterReload,
  editPersistedAfterReload,
  isUncertainNoteResult,
  reconcileDeleteOutcome,
  reconcileEditOutcome,
} from '../../resources/js/student/noteReconcile.js';

test('hasil tidak pasti mencakup networkError, timeout, dan status 0', () => {
  assert.equal(isUncertainNoteResult({ res: { status: 0 }, networkError: true }), true);
  assert.equal(isUncertainNoteResult({ res: { status: 0 } }), true);
  assert.equal(isUncertainNoteResult({ timeout: true, res: { status: 503 } }), true);
  assert.equal(isUncertainNoteResult({ res: { status: 503 } }), false);
  assert.equal(isUncertainNoteResult({ res: { status: 409 } }), false);
  assert.equal(isUncertainNoteResult({ res: { status: 404 } }), false);
  assert.equal(isUncertainNoteResult(null), false);
});

test('ubah teks dianggap sukses bila teks anotasi di server sama dengan teks terkirim', () => {
  const annotations = [
    { id: 12, comment: 'Catatan lain' },
    { id: 5, comment: '  Teks terkirim  ' },
  ];
  assert.equal(editPersistedAfterReload(annotations, 5, 'Teks terkirim'), true);
  assert.equal(editPersistedAfterReload(annotations, '5', 'Teks terkirim'), true);
  assert.equal(editPersistedAfterReload(annotations, 5, 'Teks lain'), false);
  assert.equal(editPersistedAfterReload(annotations, 99, 'Teks terkirim'), false);
  assert.equal(editPersistedAfterReload(null, 5, 'Teks terkirim'), false);
  assert.equal(reconcileEditOutcome(annotations, 5, 'Teks terkirim'), 'saved');
  assert.equal(reconcileEditOutcome(annotations, 5, 'Teks lain'), 'failed');
});

test('hapus dianggap sukses bila anotasi sudah tidak ada di data server', () => {
  const annotations = [{ id: 5, comment: 'Masih ada' }];
  assert.equal(annotationGoneAfterReload(annotations, 5), false);
  assert.equal(annotationGoneAfterReload(annotations, 6), true);
  assert.equal(annotationGoneAfterReload([], 5), true);
  assert.equal(annotationGoneAfterReload(null, 5), false);
  assert.equal(reconcileDeleteOutcome(annotations, 5), 'failed');
  assert.equal(reconcileDeleteOutcome(annotations, 6), 'deleted');
});
