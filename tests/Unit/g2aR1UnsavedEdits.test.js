import assert from 'node:assert/strict';
import test from 'node:test';
import { hasUnsavedEdits } from '../../resources/js/student/reviewLogic.js';

test('edit teks kartu yang belum disimpan terdeteksi', () => {
  assert.equal(hasUnsavedEdits({
    cards: [{ editing: true, text: 'Teks baru', original: 'Teks lama' }],
    items: [],
    draftResponses: {},
  }), true);
  assert.equal(hasUnsavedEdits({
    cards: [{ text: 'Teks baru', original: 'Teks lama' }],
    items: [],
    draftResponses: {},
  }), true);
  // Teks sama dengan aslinya atau sudah tidak dalam mode edit -> bersih.
  assert.equal(hasUnsavedEdits({
    cards: [{ editing: true, text: 'Teks lama', original: 'Teks lama' }],
    items: [],
    draftResponses: {},
  }), false);
  assert.equal(hasUnsavedEdits({
    cards: [{ editing: false, text: 'Teks baru', original: 'Teks lama' }],
    items: [],
    draftResponses: {},
  }), false);
});

test('teks tanggapan revisi yang belum disimpan terdeteksi tanpa membandingkan status', () => {
  const items = [{ requestId: 5, status: 'Sudah', reason: 'Selesai.' }];
  assert.equal(hasUnsavedEdits({
    cards: [],
    items,
    draftResponses: { 5: { status: 'Sebagian', reason: 'Selesai.' } },
  }), false);
  assert.equal(hasUnsavedEdits({
    cards: [],
    items,
    draftResponses: { 5: { status: 'Sudah', reason: 'Alasan baru.' } },
  }), true);
  assert.equal(hasUnsavedEdits({
    cards: [],
    items,
    draftResponses: { 5: { reason: 'Selesai.' } },
  }), false);
  assert.equal(hasUnsavedEdits({ cards: [], items, draftResponses: {} }), false);
});

test('kondisi bersih tanpa edit kartu maupun respons', () => {
  assert.equal(hasUnsavedEdits({}), false);
  assert.equal(hasUnsavedEdits({ cards: [], items: [], draftResponses: {} }), false);
});
