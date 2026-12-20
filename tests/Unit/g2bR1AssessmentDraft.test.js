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

test('wiring JSX H2: onDraftChange dirty + guard draf + dialog + confirmApprove pesan', () => {
  assert.match(jsx, /setSaveStates\(\(prev\) => \(\{ \.\.\.prev, \[pointId\]: 'dirty' \}\)\)/);
  assert.match(jsx, /delete retryRef\.current\[pointId\]/);
  assert.match(jsx, /setPointErrors\(\(prev\) => \(\{ \.\.\.prev, \[pointId\]: null \}\)\)/);
  assert.match(jsx, /unsavedDraftPointIds\(points, drafts\)/);
  assert.match(jsx, /type: 'unsaved'/);
  assert.match(jsx, /Tetap lanjutkan tanpa menyimpan/);
  assert.match(jsx, /data-unsaved-cancel/);
  assert.match(jsx, /guardUnsavedDrafts\('approve'/);
  assert.match(jsx, /guardUnsavedDrafts\('confirm'/);
  assert.match(jsx, /guardUnsavedDrafts\('revisi'/);
  assert.match(jsx, /guardUnsavedDrafts\('archive'/);
  // confirmApprove (sendConfirmApprove) menampilkan built.message saat ok:false.
  const sendConfirm = jsx.slice(jsx.indexOf('const sendConfirmApprove'), jsx.indexOf('const sendRevisi'));
  assert.match(sendConfirm, /setDecisionError\(built\.message\)/);
});

test('wiring JSX H1: nav antrean internal dihapus, tombol memakai meta quick', () => {
  assert.doesNotMatch(jsx, /Navigasi antrean Quick Review/);
  assert.doesNotMatch(jsx, /quick\.previousUrl \?/);
  assert.match(jsx, /mode === 'quick' && quick\?\.nextUrl \? 'Simpan & Berikutnya'/);
});
