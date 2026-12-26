import assert from 'node:assert/strict';
import test from 'node:test';

import { unsavedReplyDrafts, unsavedReplyKeys } from '../../resources/js/review/threadDrafts.js';

const threads = [
  {
    key: 'request-1',
    request: { text: 'Tambahkan peta.' },
    answers: [],
    own_assessment: { decision: 'perlu_perbaikan', note: 'Teks tersimpan.' },
  },
  {
    key: 'request-2',
    request: { text: 'Satuan belum ada.' },
    answers: [],
    own_assessment: null,
  },
];

test('draf belum terkirim: teks kosong atau sama dengan own_assessment.note tidak dihitung', () => {
  assert.deepEqual(unsavedReplyKeys(threads, {}), []);
  assert.deepEqual(unsavedReplyKeys(threads, {
    'request-1': { mode: 'balas', open: true, text: '  Teks tersimpan.  ' },
  }), []);
  assert.deepEqual(unsavedReplyKeys(threads, {
    'request-1': { mode: 'balas', open: true, text: 'Teks tersimpan.' },
    'request-2': { mode: 'balas', open: true, text: '   ' },
  }), []);
});

test('draf belum terkirim: teks berbeda dan kotak tertutup tetap dihitung', () => {
  const drafts = {
    'request-1': { mode: 'balas', open: true, text: 'Teks diubah.' },
    'request-2': { mode: 'balas', open: false, text: 'Balasan tertutup.' },
  };
  assert.deepEqual(unsavedReplyKeys(threads, drafts), ['request-1', 'request-2']);
  const items = unsavedReplyDrafts(threads, drafts);
  assert.equal(items[0].commentText, 'Tambahkan peta.');
  assert.equal(items[1].text, 'Balasan tertutup.');
  assert.equal(items[1].commentText, 'Satuan belum ada.');
  assert.equal(unsavedReplyKeys(threads, {
    'request-1': { mode: 'catatan', open: false, text: 'Catatan baru.' },
  }).length, 1);
});
