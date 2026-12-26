import assert from 'node:assert/strict';
import test from 'node:test';

import {
  annotationGoneAfterReload,
  applySavedCommentLocally,
  dropAnnotationAfterGone,
  editPersistedAfterReload,
  isUncertainNoteResult,
  reconcileDeleteOutcome,
  reconcileEditOutcome,
  reconcileRowSaveOutcome,
  replyPersistedAfterReload,
  replyTextSnapshot,
  requestedResolutionStatus,
  resolutionStatusOf,
  resolvePersistedAfterReload,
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


test('balasan baru milik pengguna dengan teks sama terdeteksi dari baseline sebelum kirim', () => {
  const before = {
    id: 5,
    replies: [
      { id: 1, user_id: 10, body: 'Teks sama' },
      { id: 2, user_id: 11, body: 'Teks sama' },
    ],
  };
  const baseline = replyTextSnapshot(before, 'Teks sama', 10);
  assert.deepEqual(baseline, { count: 1, ids: ['1'] });
  assert.equal(replyPersistedAfterReload(before, 'Teks sama', baseline, 10), false);
  const after = {
    id: 5,
    replies: [
      ...before.replies,
      { id: 3, user_id: 10, body: 'Teks sama' },
    ],
  };
  assert.equal(replyPersistedAfterReload(after, 'Teks sama', baseline, 10), true);
  const otherUserOnly = {
    id: 5,
    replies: [...before.replies, { id: 4, user_id: 11, body: 'Teks sama' }],
  };
  assert.equal(replyPersistedAfterReload(otherUserOnly, 'Teks sama', baseline, 10), false);
  const otherText = {
    id: 5,
    replies: [...before.replies, { id: 5, user_id: 10, body: 'Teks lain' }],
  };
  assert.equal(replyPersistedAfterReload(otherText, 'Teks sama', baseline, 10), false);
  assert.equal(replyPersistedAfterReload(null, 'Teks sama', baseline, 10), false);
});

test('status permintaan toggle mahasiswa dibandingkan dengan status server', () => {
  assert.equal(resolutionStatusOf({ resolutionStatus: 'open' }), 'open');
  assert.equal(resolutionStatusOf({ resolution_status: 'addressed' }), 'addressed');
  assert.equal(resolutionStatusOf({ resolved: true }), 'resolved');
  assert.equal(resolutionStatusOf(null), 'open');

  assert.equal(requestedResolutionStatus('open'), 'addressed');
  assert.equal(requestedResolutionStatus('addressed'), 'open');
  assert.equal(requestedResolutionStatus('resolved'), 'open');

  assert.equal(resolvePersistedAfterReload({ resolution_status: 'addressed' }, 'open'), true);
  assert.equal(resolvePersistedAfterReload({ resolution_status: 'open' }, 'open'), false);
  assert.equal(resolvePersistedAfterReload({ resolutionStatus: 'open' }, 'addressed'), true);
  assert.equal(resolvePersistedAfterReload({ resolutionStatus: 'addressed' }, 'addressed'), false);
  assert.equal(resolvePersistedAfterReload(null, 'open'), false);
});

test('hapus lokal membuang anotasi target tetapi mempertahankan baris dan mengosongkan tautannya', () => {
  const annOther = { id: 7, comment: 'Lain' };
  const annTarget = { id: 8, comment: 'Target' };
  const rowOther = { row_id: 'r1', anotasi_comment_id: 7, perbaikan: 'Baris lain' };
  const rowTarget = { row_id: 'r2', anotasi_comment_id: 8, perbaikan: 'Baris target', status: 'Sudah' };
  const rowLegacy = { row_id: 'r3', perbaikan: 'Tanpa anotasi' };
  const dropped = dropAnnotationAfterGone([annOther, annTarget], [rowOther, rowTarget, rowLegacy], 8);
  assert.deepEqual(dropped.annotations.map((a) => a.id), [7]);
  assert.deepEqual(dropped.rows.map((r) => r.row_id), ['r1', 'r2', 'r3']);
  assert.equal(dropped.rows[0], rowOther);
  assert.deepEqual(dropped.rows[1], { ...rowTarget, anotasi_comment_id: null });
  assert.equal(dropped.rows[2], rowLegacy);
  assert.equal(rowTarget.anotasi_comment_id, 8);
  assert.equal(dropped.annotations[0], annOther);
});

test('PUT baris dianggap tersimpan bila data server memuat nilai yang dikirim', () => {
  const expected = {
    row_id: 'r1',
    perbaikan: 'Tanggapan baru',
    status: 'Sebagian',
    point_id: 3,
    review_request_id: 7,
    anotasi_comment_id: 5,
  };
  const saved = [{
    row_id: 'r1',
    perbaikan: 'Tanggapan baru',
    status: 'Sebagian',
    point_id: 3,
    review_request_id: 7,
    anotasi_comment_id: 5,
  }];
  assert.equal(reconcileRowSaveOutcome(saved, expected), 'saved');
  assert.equal(reconcileRowSaveOutcome([{ ...saved[0], perbaikan: 'Lama' }], expected), 'failed');
  // Sisa status di baris diabaikan; kelengkapan hanya dari teks/tautan.
  assert.equal(reconcileRowSaveOutcome([{ ...saved[0], status: 'Sudah' }], expected), 'saved');
  assert.equal(reconcileRowSaveOutcome([{ ...saved[0], point_id: 4 }], expected), 'failed');
  assert.equal(reconcileRowSaveOutcome([], expected), 'failed');
  assert.equal(reconcileRowSaveOutcome(saved, null), 'failed');
});

test('respons PATCH sukses diterapkan ke anotasi dan baris lokal tanpa mengubah yang lain', () => {
  const annotations = [
    {
      id: 5,
      comment: 'Lama',
      highlight: { id: '5', content: { text: 'Lama' } },
    },
    { id: 6, comment: 'Lain', highlight: null },
  ];
  const rows = [
    { row_id: 'r1', anotasi_comment_id: 5, perbaikan: 'Lama', status: 'Sudah' },
    { row_id: 'r2', anotasi_comment_id: 6, perbaikan: 'Baris lain', status: 'Sudah' },
  ];
  const data = {
    comment: 'Baru',
    row: { row_id: 'r1', anotasi_comment_id: 5, perbaikan: 'Baru', status: 'Sebagian' },
  };
  const out = applySavedCommentLocally(annotations, rows, 5, data);
  assert.equal(out.annotations[0].comment, 'Baru');
  assert.equal(out.annotations[0].highlight.content.text, 'Baru');
  assert.equal(out.annotations[1], annotations[1]);
  assert.equal(out.rows[0].perbaikan, 'Baru');
  assert.equal(out.rows[0].status, 'Sebagian');
  assert.equal(out.rows[1], rows[1]);
});
