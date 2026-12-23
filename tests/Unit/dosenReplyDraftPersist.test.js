import assert from 'node:assert/strict';
import test from 'node:test';

import { replyDraftAfterPersist } from '../../resources/js/review/noteReconcile.js';

test('draf balasan dikosongkan hanya bila teks kotak sama persis setelah trim dengan teks tersimpan', () => {
  assert.equal(replyDraftAfterPersist('Balasan penting', 'Balasan penting'), '');
  assert.equal(replyDraftAfterPersist('  Balasan penting  ', 'Balasan penting'), '');
});

test('draf balasan mempertahankan ketikan yang berbeda dari teks tersimpan', () => {
  assert.equal(replyDraftAfterPersist('Balasan penting tambahan', 'Balasan penting'), 'Balasan penting tambahan');
  assert.equal(replyDraftAfterPersist('Balasan penting\nbaris dua', 'Balasan penting'), 'Balasan penting\nbaris dua');
  assert.equal(replyDraftAfterPersist('Balasan penting', 'balasan penting'), 'Balasan penting');
  assert.equal(replyDraftAfterPersist('  Balasan penting tambahan  ', 'Balasan penting'), '  Balasan penting tambahan  ');
});

test('kotak balasan kosong boleh dikosongkan saat pending tersimpan selesai', () => {
  assert.equal(replyDraftAfterPersist('', 'Balasan penting'), '');
  assert.equal(replyDraftAfterPersist('   ', 'Balasan penting'), '');
  assert.equal(replyDraftAfterPersist(null, 'Balasan penting'), '');
  assert.equal(replyDraftAfterPersist(undefined, 'Balasan penting'), '');
});

test('tanpa teks tersimpan, ketikan yang belum kosong tidak ikut terhapus', () => {
  assert.equal(replyDraftAfterPersist('Balasan penting', ''), 'Balasan penting');
  assert.equal(replyDraftAfterPersist('Balasan penting', null), 'Balasan penting');
});
