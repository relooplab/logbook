import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

import { popupTop, popupViewBottom, shiftInto } from '../../resources/js/components/pdf/popupPosition.js';
import { actionErrorMessage, formatShortDate, nextUnrespondedNote, unrespondedNotes } from '../../resources/js/components/pdf/feedbackModel.js';

test('popup di bawah sorotan, pindah ke atas bila tidak muat', () => {
  const view = { viewTop: 0, viewBottom: 600 };
  assert.equal(popupTop({ height: 100, anchorTop: 100, anchorBottom: 120, ...view }), 128);
  assert.equal(popupTop({ height: 100, anchorTop: 550, anchorBottom: 570, ...view }), 442);
  assert.equal(shiftInto(350, 590, 8, 392), -198);
});

test('kapsul alat mengalah hanya pada layar yang sangat pendek', () => {
  assert.deepEqual(popupViewBottom({ viewTop: 66, viewBottom: 900, capsuleTop: 820 }), { bottom: 820, hideCapsule: false });
  assert.deepEqual(popupViewBottom({ viewTop: 66, viewBottom: 256, capsuleTop: 150 }), { bottom: 256, hideCapsule: true });
  assert.deepEqual(popupViewBottom({ viewTop: 66, viewBottom: 600, capsuleTop: undefined }), { bottom: 600, hideCapsule: false });
});

test('setiap pesan gagal menyebut langkah berikutnya', () => {
  for (const status of [null, 401, 403, 404, 419, 422, 429, 500]) {
    const message = actionErrorMessage('menyimpan catatan', status);
    assert.match(message, /^Gagal menyimpan catatan\. /);
    assert.match(message, /(coba lagi|muat ulang)/, String(status));
    assert.doesNotMatch(message, /Status:|\d{3}/);
  }
});

test('tanggal pesan DD/MM', () => {
  assert.equal(formatShortDate('2027-01-05T10:00:00'), '05/01');
  assert.equal(formatShortDate('bukan tanggal'), '');
});

const note = (id, page, y1, extra = {}) => ({ id, page, y1, x1: 0.1, isDosen: true, resolutionStatus: 'open', reply: '', ...extra });

test('catatan belum ditanggapi diurutkan dari atas ke bawah', () => {
  const list = [note(1, 2, 0.1), note(2, 1, 0.8), note(3, 1, 0.2), note(4, 1, 0.5, { reply: 'sudah' }), note(5, 1, 0.4, { isDosen: false })];
  assert.deepEqual(unrespondedNotes(list).map((a) => a.id), [3, 2, 1]);
});

test('Lewati maju satu per satu lalu kembali ke awal', () => {
  const list = [note(1, 1, 0.1), note(2, 1, 0.5), note(3, 2, 0.1)];
  assert.equal(nextUnrespondedNote(list, 1).id, 2);
  assert.equal(nextUnrespondedNote(list, 2).id, 3);
  assert.equal(nextUnrespondedNote(list, 3).id, 1);
  assert.equal(nextUnrespondedNote([note(1, 1, 0.1)], 1), null);
  // Dari catatan yang baru dibalas, lanjut ke yang di bawahnya.
  assert.equal(nextUnrespondedNote([note(1, 1, 0.1), note(2, 1, 0.5, { reply: 'sudah' }), note(3, 2, 0.1)], 2).id, 3);
});

test('teks yang diblok di popup tidak dianggap sorotan PDF', () => {
  const toolbar = readFileSync(new URL('../../resources/js/components/pdf/HighlightToolbar.jsx', import.meta.url), 'utf8');
  assert.match(toolbar, /onPointerUp=\{\(e\) => e\.stopPropagation\(\)\}/);
});
