import assert from 'node:assert/strict';
import test from 'node:test';

import {
  editDraftMatchesSent,
  resolveRetryEditText,
  retryDraftCleanup,
  retryEditDecision,
} from '../../resources/js/student/draftRetry.js';

const draft = (over = {}) => ({
  replying: false,
  replyText: '',
  editing: false,
  editText: '',
  editOriginal: '',
  ...over,
});

test('retry ubah teks mengirim isi terkini bila draf berubah sejak gagal', () => {
  const current = draft({ editing: true, editText: 'ketikan baru', editOriginal: 'awal' });
  assert.equal(resolveRetryEditText(current, 'teks lama yang gagal'), 'ketikan baru');
  const plan = retryDraftCleanup('edit', current, 'teks lama yang gagal');
  assert.equal(plan.clearEdit, false);
  assert.equal(plan.clearAll, false);
});

test('retry ubah teks tidak mengirim teks lama bila editor dikosongkan', () => {
  const current = draft({ editing: true, editText: '   ', editOriginal: 'awal' });
  assert.equal(resolveRetryEditText(current, 'teks lama yang gagal'), '   ');
  assert.equal(retryDraftCleanup('edit', current, 'teks lama yang gagal').clearEdit, false);
});

test('sukses ubah teks hanya membersihkan edit yang masih sama dengan teks terkirim, bukan draf tanggapan', () => {
  const current = draft({
    editing: true,
    editText: '  catatan baru  ',
    editOriginal: 'lama',
    replying: true,
    replyText: 'draf tanggapan',
  });
  assert.equal(editDraftMatchesSent(current, 'catatan baru'), true);
  const plan = retryDraftCleanup('edit', current, 'catatan baru');
  assert.deepEqual(plan, { clearEdit: true, clearAll: false });
  assert.equal(resolveRetryEditText(current, 'teks lama'), '  catatan baru  ');
  // Draf tanggapan tetap ada: rencana tidak pernah menghapus seluruh entri.
  assert.equal(current.replyText, 'draf tanggapan');
});

test('sukses tanggapan tidak menghapus draf ubah atau balasan kartu mana pun', () => {
  const current = draft({
    editing: true,
    editText: 'draf ubahan kartu',
    editOriginal: 'awal',
    replying: true,
    replyText: 'draf balasan',
  });
  const plan = retryDraftCleanup('response', current, 'draf ubahan kartu');
  assert.deepEqual(plan, { clearEdit: false, clearAll: false });
});

test('sukses hapus kartu boleh membersihkan seluruh draf kartu itu', () => {
  const current = draft({
    editing: true,
    editText: 'draf ubahan',
    replying: true,
    replyText: 'draf balasan',
  });
  assert.deepEqual(retryDraftCleanup('delete', current, 'apa saja'), { clearEdit: false, clearAll: true });
});

test('retry balas sukses membersihkan draf hanya saat teks masih sama', () => {
  const current = draft({
    replying: true,
    replyText: '  balasan baru  ',
    editing: true,
    editText: 'draf ubahan',
    editOriginal: 'awal',
  });
  assert.deepEqual(retryDraftCleanup('reply', current, 'balasan baru'), {
    clearEdit: false,
    clearAll: false,
    clearReply: true,
  });
  const changed = draft({ replying: true, replyText: 'draf lain' });
  assert.equal(retryDraftCleanup('reply', changed, 'balasan baru').clearReply, false);
  const closed = draft({ replying: false, replyText: '' });
  assert.equal(retryDraftCleanup('reply', closed, 'balasan baru').clearReply, false);
});

test('retry ubah teks dibatalkan bila draf tidak lagi editing, tanpa fallback ke teks lama', () => {
  const cancelled = draft({ editing: false, editText: '', editOriginal: '' });
  assert.equal(resolveRetryEditText(cancelled, 'teks lama yang gagal'), null);
  assert.deepEqual(retryEditDecision(cancelled), { action: 'cancel', reason: 'not-editing', text: null });
});

test('retry ubah teks dengan editor kosong ditandai validasi, bukan dikirim', () => {
  const empty = draft({ editing: true, editText: '   ', editOriginal: 'awal' });
  assert.equal(resolveRetryEditText(empty, 'teks lama yang gagal'), '   ');
  assert.deepEqual(retryEditDecision(empty), { action: 'cancel', reason: 'empty', text: '   ' });
});

test('retry ubah teks siap dikirim saat draf editing berisi teks terkini', () => {
  const current = draft({ editing: true, editText: 'ketikan terkini', editOriginal: 'awal' });
  assert.deepEqual(retryEditDecision(current), { action: 'send', reason: 'editing', text: 'ketikan terkini' });
});
