import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

import {
  hasUnsavedPointDrafts,
  unsavedDraftPointIds,
  savingLabel,
} from '../../resources/js/review/assessment.js';

const jsx = readFileSync(new URL('../../resources/js/review-workspace.jsx', import.meta.url), 'utf8');

const points = [
  {
    point_id: 11,
    text: 'Perbaiki satuan konsentrasi.',
    own_assessment: { decision: 'perlu_perbaikan', note: 'Lengkapi seluruh kolom.' },
  },
  {
    point_id: 12,
    text: 'Catatan tata letak.',
    own_assessment: { decision: 'terima', note: null },
  },
  {
    point_id: 13,
    text: 'Belum dinilai.',
  },
  {
    point_id: null,
    legacy: true,
    text: 'Catatan lama.',
  },
];

test('hasUnsavedPointDrafts: tanpa draf atau draf identik tidak dihitung', () => {
  assert.equal(hasUnsavedPointDrafts(points, {}), false);
  assert.deepEqual(unsavedDraftPointIds(points, {}), []);

  // Identik (termasuk trim spasi catatan) → bukan draf belum tersimpan.
  assert.equal(hasUnsavedPointDrafts(points, {
    11: { decision: 'perlu_perbaikan', note: '  Lengkapi seluruh kolom.  ' },
    12: { decision: 'terima', note: '' },
  }), false);
  assert.deepEqual(unsavedDraftPointIds(points, {
    11: { decision: 'perlu_perbaikan', note: 'Lengkapi seluruh kolom.' },
  }), []);
});

test('hasUnsavedPointDrafts: keputusan atau catatan berbeda → belum tersimpan', () => {
  // Decision berbeda.
  assert.equal(hasUnsavedPointDrafts(points, {
    11: { decision: 'terima', note: 'Lengkapi seluruh kolom.' },
  }), true);
  assert.deepEqual(unsavedDraftPointIds(points, {
    11: { decision: 'terima', note: 'Lengkapi seluruh kolom.' },
  }), [11]);

  // Note berbeda.
  assert.equal(hasUnsavedPointDrafts(points, {
    11: { decision: 'perlu_perbaikan', note: 'Perbaiki lagi.' },
  }), true);

  // Note hanya spasi/tidak sama setelah trim.
  assert.equal(hasUnsavedPointDrafts(points, {
    12: { decision: 'terima', note: 'Tambahan.' },
  }), true);

  // Poin tanpa own_assessment: draf baru apa pun dianggap belum tersimpan.
  assert.deepEqual(unsavedDraftPointIds(points, {
    13: { decision: 'tinjau_nanti', note: '' },
  }), [13]);

  // Draft yang gagal disimpan tetap ada di state → tetap dihitung.
  assert.deepEqual(unsavedDraftPointIds(points, {
    11: { decision: 'perlu_perbaikan', note: 'Lengkapi seluruh kolom.' },
    12: { decision: 'catatan', note: 'Gagal tersimpan.' },
  }), [12]);

  // Setelah sukses/hapus draf (key hilang) → false.
  assert.equal(hasUnsavedPointDrafts(points, { 12: undefined }), false);
  // Legacy tanpa point_id tidak dihitung.
  assert.equal(hasUnsavedPointDrafts(points, { null: { decision: 'terima', note: 'x' } }), false);
});

test('savingLabel memiliki label dirty "Belum disimpan" tanpa mengubah state lain', () => {
  assert.equal(savingLabel('dirty'), 'Belum disimpan');
  assert.equal(savingLabel('saving'), 'Menyimpan…');
  assert.equal(savingLabel('saved'), 'Tersimpan');
  assert.equal(savingLabel('error'), 'Gagal — Coba lagi');
  assert.equal(savingLabel('idle'), '');
});

test('wiring JSX H2: panel tanggapan memakai antrean, draf balasan, dan guard dialog', () => {
  assert.match(jsx, /import ReviewThreadPanel from '\.\/components\/review\/ReviewThreadPanel\.jsx'/);
  assert.match(jsx, /<ReviewThreadPanel/);
  assert.match(jsx, /threads=\{threads\}/);
  assert.match(jsx, /requestCount=\{requestCountFrom\(review\)\}/);
  assert.match(jsx, /drafts=\{drafts\}/);
  assert.match(jsx, /onDraftChange=\{handleThreadDraftChange\}/);
  assert.match(jsx, /onAssess=\{assessThread\}/);
  assert.match(jsx, /onUndo=\{undoThread\}/);
  assert.match(jsx, /onNext=\{handleNext\}/);
  assert.match(jsx, /unsavedReplyDrafts\(threads, drafts\)/);
  assert.match(jsx, /type: 'unsaved'/);
  assert.match(jsx, /Tetap lanjutkan tanpa menyimpan/);
  assert.match(jsx, /data-unsaved-cancel/);
  assert.match(jsx, /aria-label=\{dialog\.type === 'blocked' \? 'Persetujuan diblokir' : dialog\.type === 'confirm' \? 'Konfirmasi persetujuan' : dialog\.type === 'revisi' \? 'Minta revisi' : dialog\.type === 'unsaved' \? 'Balasan belum dikirim'/);
  assert.match(jsx, /guardUnsavedDrafts\('approve'/);
  assert.match(jsx, /guardUnsavedDrafts\('confirm'/);
  assert.match(jsx, /guardUnsavedDrafts\('revisi'/);
  assert.match(jsx, /guardUnsavedDrafts\('archive'/);
  assert.doesNotMatch(jsx, /function PointCard/);
  assert.doesNotMatch(jsx, /data-filter=/);
  assert.doesNotMatch(jsx, /savePointAssessment/);
  assert.doesNotMatch(jsx, /unsavedDraftPointIds\(points, drafts\)/);
  // confirmApprove (sendConfirmApprove) menampilkan built.message saat ok:false.
  const sendConfirm = jsx.slice(jsx.indexOf('const sendConfirmApprove'), jsx.indexOf('const sendRevisi'));
  assert.match(sendConfirm, /setDecisionError\(built\.message\)/);
});

test('wiring JSX H1: nav antrean internal dihapus, tombol memakai meta quick', () => {
  assert.doesNotMatch(jsx, /Navigasi antrean Quick Review/);
  assert.doesNotMatch(jsx, /quick\.previousUrl \?/);
  assert.match(jsx, /mode === 'quick' && quick\?\.nextUrl \? 'Simpan & Berikutnya'/);
});
