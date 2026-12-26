import assert from 'node:assert/strict';
import test from 'node:test';

import {
  draftReducer,
  draftEntry,
  draftIsUnsaved,
  hasUnsavedDrafts,
  EMPTY_DRAFT,
} from '../../resources/js/components/pdf/noteDraftsModel.js';

function run(actions, initial = {}) {
  return actions.reduce((state, action) => draftReducer(state, action), initial);
}

test('draf kosong: get mengembalikan bentuk lengkap dan tidak ada yang belum disimpan', () => {
  assert.deepEqual(draftEntry({}, 7), EMPTY_DRAFT);
  assert.deepEqual(EMPTY_DRAFT, {
    replying: false,
    replyText: '',
    editing: false,
    editText: '',
    editOriginal: '',
  });
  assert.equal(hasUnsavedDrafts({}), false);
});

test('balasan: mulai, ketik, batal membuang teks, dan hasUnsaved mengikuti isi', () => {
  let state = draftReducer({}, { type: 'startReply', id: 5 });
  assert.equal(draftEntry(state, 5).replying, true);
  assert.equal(draftEntry(state, 5).replyText, '');
  assert.equal(hasUnsavedDrafts(state), false);

  state = draftReducer(state, { type: 'setReply', id: 5, text: 'tangga' });
  assert.equal(draftEntry(state, 5).replyText, 'tangga');
  assert.equal(hasUnsavedDrafts(state), true);

  state = draftReducer(state, { type: 'cancelReply', id: 5 });
  assert.equal(draftEntry(state, 5).replying, false);
  assert.equal(draftEntry(state, 5).replyText, '');
  assert.equal(hasUnsavedDrafts(state), false);
});

test('ubahan: bawa teks asal, ubah, batal mengembalikan teks asal; spaasi saja balasan bukan teks', () => {
  let state = draftReducer({}, { type: 'startEdit', id: 'a', original: 'Teks awal' });
  assert.equal(draftEntry(state, 'a').editing, true);
  assert.equal(draftEntry(state, 'a').editText, 'Teks awal');
  assert.equal(draftEntry(state, 'a').editOriginal, 'Teks awal');
  assert.equal(hasUnsavedDrafts(state), false);

  state = draftReducer(state, { type: 'setEdit', id: 'a', text: 'Teks baru' });
  assert.equal(draftIsUnsaved(draftEntry(state, 'a')), true);

  state = draftReducer(state, { type: 'cancelEdit', id: 'a' });
  assert.equal(draftEntry(state, 'a').editing, false);
  assert.equal(draftEntry(state, 'a').editText, '');
  assert.equal(draftEntry(state, 'a').editOriginal, '');
  assert.equal(hasUnsavedDrafts(state), false);

  state = draftReducer(state, { type: 'startReply', id: 'a' });
  state = draftReducer(state, { type: 'setReply', id: 'a', text: '   ' });
  assert.equal(hasUnsavedDrafts(state), false);
});

test('clear menghapus draf id saja dan mempertahankan draf lain', () => {
  let state = run([
    { type: 'startReply', id: 1 },
    { type: 'setReply', id: 1, text: 'satu' },
    { type: 'startEdit', id: 2, original: 'dua' },
    { type: 'setEdit', id: 2, text: 'dua baru' },
  ]);
  assert.equal(hasUnsavedDrafts(state), true);
  state = draftReducer(state, { type: 'clear', id: 1 });
  assert.equal(draftEntry(state, 1), EMPTY_DRAFT);
  assert.equal(draftEntry(state, 2).editText, 'dua baru');
  assert.equal(hasUnsavedDrafts(state), true);
  state = draftReducer(state, { type: 'clear', id: 2 });
  assert.equal(hasUnsavedDrafts(state), false);
});

test('id angka dan string merujuk draf yang sama', () => {
  let state = draftReducer({}, { type: 'startReply', id: 9 });
  state = draftReducer(state, { type: 'setReply', id: '9', text: 'sama' });
  assert.equal(draftEntry(state, 9).replyText, 'sama');
  assert.equal(draftEntry(state, '9').replyText, 'sama');
});

test('P1: clearReply hanya menghapus balasan dan mempertahankan ubahan', () => {
  let state = run([
    { type: 'startEdit', id: 1, original: 'Teks awal' },
    { type: 'setEdit', id: 1, text: 'Ubahan belum disimpan' },
    { type: 'startReply', id: 1 },
    { type: 'setReply', id: 1, text: 'Balasan terkirim' },
  ]);
  state = draftReducer(state, { type: 'clearReply', id: 1 });
  const entry = draftEntry(state, 1);
  assert.equal(entry.replying, false);
  assert.equal(entry.replyText, '');
  assert.equal(entry.editing, true);
  assert.equal(entry.editText, 'Ubahan belum disimpan');
  assert.equal(entry.editOriginal, 'Teks awal');
});

test('P1: clearEdit hanya menghapus ubahan dan mempertahankan balasan', () => {
  let state = run([
    { type: 'startEdit', id: 1, original: 'Teks awal' },
    { type: 'setEdit', id: 1, text: 'Ubahan terkirim' },
    { type: 'startReply', id: 1 },
    { type: 'setReply', id: 1, text: 'Balasan belum disimpan' },
  ]);
  state = draftReducer(state, { type: 'clearEdit', id: 1 });
  const entry = draftEntry(state, 1);
  assert.equal(entry.editing, false);
  assert.equal(entry.editText, '');
  assert.equal(entry.editOriginal, '');
  assert.equal(entry.replying, true);
  assert.equal(entry.replyText, 'Balasan belum disimpan');
});

test('P2: startEdit saat ubahan berjalan mempertahankan ketikan yang belum disimpan', () => {
  let state = run([
    { type: 'startEdit', id: 1, original: 'Teks awal' },
    { type: 'setEdit', id: 1, text: 'Ketikan baru yang belum disimpan' },
  ]);
  state = draftReducer(state, { type: 'startEdit', id: 1, original: 'Teks awal' });
  const entry = draftEntry(state, 1);
  assert.equal(entry.editing, true);
  assert.equal(entry.editText, 'Ketikan baru yang belum disimpan');
  assert.equal(entry.editOriginal, 'Teks awal');

  state = draftReducer(state, { type: 'cancelEdit', id: 1 });
  state = draftReducer(state, { type: 'startEdit', id: 1, original: 'Teks awal' });
  assert.equal(draftEntry(state, 1).editText, 'Teks awal');
});

test('R2 spasi awal/akhir saat menyunting kartu bukan perubahan dan teks ketikan tidak diubah', () => {
  for (const raw of ['  Teks awal  ', '\nTeks awal\n', '\t Teks awal \t']) {
    let state = draftReducer({}, { type: 'startEdit', id: 3, original: 'Teks awal' });
    state = draftReducer(state, { type: 'setEdit', id: 3, text: raw });
    const entry = draftEntry(state, 3);
    assert.equal(entry.editText, raw, 'teks yang sedang diketik tidak boleh diubah');
    assert.equal(draftIsUnsaved(entry), false);
    assert.equal(hasUnsavedDrafts(state), false);
  }
});

test('R2 beda isi termasuk spasi atau baris baru di tengah kartu tetap perubahan', () => {
  let state = draftReducer({}, { type: 'startEdit', id: 4, original: 'Teks  awal' });
  state = draftReducer(state, { type: 'setEdit', id: 4, text: 'Teks  awal' });
  assert.equal(draftIsUnsaved(draftEntry(state, 4)), false);

  state = draftReducer(state, { type: 'setEdit', id: 4, text: 'Teks awal' });
  assert.equal(draftIsUnsaved(draftEntry(state, 4)), true);

  state = draftReducer(state, { type: 'setEdit', id: 4, text: '  Teks awal  ' });
  assert.equal(draftIsUnsaved(draftEntry(state, 4)), true);

  let multiline = draftReducer({}, { type: 'startEdit', id: 5, original: 'baris satu baris dua' });
  multiline = draftReducer(multiline, { type: 'setEdit', id: 5, text: 'baris satu\nbaris dua' });
  assert.equal(multiline[5].editText, 'baris satu\nbaris dua');
  assert.equal(draftIsUnsaved(draftEntry(multiline, 5)), true);
  assert.equal(hasUnsavedDrafts(multiline), true);
});
