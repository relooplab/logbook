import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

import * as reviewLogic from '../../resources/js/student/reviewLogic.js';

const student = readFileSync(new URL('../../resources/js/student-workspace.jsx', import.meta.url), 'utf8');

test('R2 spasi awal/akhir bukan perubahan untuk tanggapan maupun kartu', () => {
  const { hasUnsavedEdits } = reviewLogic;
  const items = [{ requestId: 5, reason: 'Selesai.' }];
  assert.equal(hasUnsavedEdits({
    items,
    draftResponses: { 5: { reason: '  Selesai.  ' } },
  }), false);
  assert.equal(hasUnsavedEdits({
    items,
    draftResponses: { 5: { reason: 'Selesai.\n' } },
  }), false);
  assert.equal(hasUnsavedEdits({
    cards: [{ editing: true, text: '  Teks baru  ', original: 'Teks baru' }],
  }), false);
  assert.equal(hasUnsavedEdits({
    cards: [{ editing: true, text: '\nTeks baru\n', original: 'Teks baru' }],
  }), false);
});

test('R2 beda isi di tengah termasuk spasi atau baris baru tetap perubahan', () => {
  const { hasUnsavedEdits } = reviewLogic;
  assert.equal(hasUnsavedEdits({
    items: [{ requestId: 5, reason: 'a b' }],
    draftResponses: { 5: { reason: 'a  b' } },
  }), true);
  assert.equal(hasUnsavedEdits({
    items: [{ requestId: 5, reason: 'baris satu baris dua' }],
    draftResponses: { 5: { reason: 'baris satu\nbaris dua' } },
  }), true);
  assert.equal(hasUnsavedEdits({
    cards: [{ editing: true, text: 'Baru  lagi', original: 'Baru lagi' }],
  }), true);
});

test('R2 draf lokal dihapus hanya bila isinya masih sama setelah trim dengan yang dikirim', () => {
  assert.equal(typeof reviewLogic.cleanupResponseDraft, 'function');
  const sent = 'Jawaban tersimpan.';

  const same = { 5: { reason: '  Jawaban tersimpan.  ' } };
  assert.deepEqual(reviewLogic.cleanupResponseDraft(same, 5, sent), {});

  const otherKey = { 5: { reason: sent }, 6: { reason: 'Lain' } };
  assert.deepEqual(reviewLogic.cleanupResponseDraft(otherKey, 5, sent), { 6: { reason: 'Lain' } });

  const newlyTyped = { 5: { reason: 'Jawaban tersimpan. tambahan' } };
  assert.equal(reviewLogic.cleanupResponseDraft(newlyTyped, 5, sent), newlyTyped);
  assert.deepEqual(newlyTyped, { 5: { reason: 'Jawaban tersimpan. tambahan' } });
  assert.equal(reviewLogic.cleanupResponseDraft({ 6: { reason: sent } }, 5, sent).hasOwnProperty(5), false);
});

test('R2 simpan sukses memakai pembersih draf bersyarat di JSX', () => {
  assert.match(student, /setDraftResponses\(\(prev\) => cleanupResponseDraft\(prev, requestId, sentText\)\)/);
  assert.match(student, /cleanupResponseDraft/);
});
