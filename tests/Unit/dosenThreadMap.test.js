import assert from 'node:assert/strict';
import test from 'node:test';

import {
  threadForAnnotation,
  threadForPointId,
  threadCommentText,
  threadTargetForDoc,
  decodeStoredThreadKey,
} from '../../resources/js/review/threadMap.js';

const card = (key, extra = {}) => ({
  key,
  point_id: null,
  target: { review_request_id: 1 },
  request: { text: 'Komentar dosen.', page_number: 2, location: { x1: 0.1, y1: 0.2, x2: 0.3, y2: 0.4 }, entry_id: 9 },
  answers: [{ annotation_id: 21, text: 'Jawaban mahasiswa.', page_number: 3, location: { x1: 0.2, y1: 0.3, x2: 0.4, y2: 0.5 } }],
  own_assessment: null,
  ...extra,
});

test('pemetaan kartu: jawaban, komentar asal, dan point_id memakai key kartu', () => {
  const threads = [
    card('request-1', { point_id: 4 }),
    card('legacy-3', {
      point_id: null,
      target: { source_comment_id: 11 },
      request: { text: 'Permintaan lama.', page_number: null, location: null, entry_id: 3 },
      answers: [{ annotation_id: 12, text: 'Jawaban lama.', page_number: 1, location: null }],
    }),
  ];
  assert.equal(threadForAnnotation(threads, 21)?.key, 'request-1');
  assert.equal(threadForAnnotation(threads, 11)?.key, 'legacy-3');
  assert.equal(threadForAnnotation(threads, 12)?.key, 'legacy-3');
  assert.equal(threadForAnnotation(threads, 5, [{ point_id: 4, source_comment_id: 5 }])?.key, 'request-1');
  assert.equal(threadForAnnotation(threads, 99), null);
  assert.equal(threadForPointId(threads, 4)?.key, 'request-1');
  assert.equal(threadForPointId(threads, 999), null);
  assert.equal(threadCommentText(threads[0]), 'Komentar dosen.');
  assert.equal(threadCommentText({ request: null, answers: [{ text: 'Catatan mahasiswa.' }] }), 'Catatan mahasiswa.');
  assert.equal(threadCommentText({ request: null, answers: [], own_assessment: { note: 'Catatan saya.' } }), 'Catatan saya.');
});

test('target PDF kartu membedakan lokasi jawaban dan permintaan per dokumen', () => {
  const threads = [card('request-1', { point_id: 4 })];
  const answer = threads[0].answers[0];
  assert.equal(threadTargetForDoc(threads[0], answer, 10, 10)?.page, 3);
  assert.equal(threadTargetForDoc(threads[0], answer, 9, 10), null);
  assert.equal(threadTargetForDoc(threads[0], null, 9, 10)?.page, 2);
  assert.equal(threadTargetForDoc(threads[0], null, 10, 10), null);
  const legacy = {
    key: 'legacy-3',
    request: { text: 'Lama', page_number: null, location: null, entry_id: 3 },
    answers: [{ annotation_id: 12, text: 'Jawaban', page_number: 1, location: null }],
  };
  assert.equal(threadTargetForDoc(legacy, null, 3, 10), null);
  assert.equal(threadTargetForDoc(legacy, legacy.answers[0], 10, 10)?.page, 1);
});

test('ingatan kartu terakhir: format baru dan format lama tidak menimbulkan galat', () => {
  const threads = [
    card('request-1', { point_id: 4 }),
    card('legacy-3', { point_id: null, target: { source_comment_id: 11 } }),
  ];
  const points = [{ point_id: 4, source_comment_id: 5 }];
  assert.equal(decodeStoredThreadKey('request-1', threads), 'request-1');
  assert.equal(decodeStoredThreadKey('legacy-3', threads), 'legacy-3');
  assert.equal(decodeStoredThreadKey('4', threads), 'request-1');
  assert.equal(decodeStoredThreadKey('p:4', threads), 'request-1');
  assert.equal(decodeStoredThreadKey('a:21', threads), 'request-1');
  assert.equal(decodeStoredThreadKey('a:11', threads), 'legacy-3');
  assert.equal(decodeStoredThreadKey('a:5', threads, points), 'request-1');
  assert.equal(decodeStoredThreadKey('rusak', threads), null);
  assert.equal(decodeStoredThreadKey('999', threads), null);
  assert.equal(decodeStoredThreadKey(null, threads), null);
  assert.equal(decodeStoredThreadKey('', threads), null);
});
