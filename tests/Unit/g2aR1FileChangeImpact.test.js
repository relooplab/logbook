import assert from 'node:assert/strict';
import test from 'node:test';
import { fileChangeImpact } from '../../resources/js/student/cardSync.js';

test('dampak ganti PDF tanpa baris tersimpan tetap menjelaskan konfirmasi', () => {
  const impact = fileChangeImpact([], 'kosong.pdf');
  assert.equal(impact.requiresConfirm, true);
  assert.equal(impact.affectedRows, 0);
  assert.match(impact.message, /kosong\.pdf/);
  assert.match(impact.message, /belum ada kartu/i);
});

test('dampak unggah berkas pertama tidak meminta konfirmasi penggantian', () => {
  const impact = fileChangeImpact([{ perbaikan: 'A' }], 'pertama.pdf', false);
  assert.equal(impact.requiresConfirm, false);
  assert.equal(impact.affectedRows, 1);
  assert.match(impact.message, /pertama\.pdf/);
  assert.match(impact.message, /PDF pertama/i);
});

test('dampak ganti PDF dengan baris menyebut teks, tautan/koordinat dilepas, dan Perlu anotasi', () => {
  const impact = fileChangeImpact([{ perbaikan: 'A' }, { perbaikan: 'B' }], 'baru.pdf');
  assert.equal(impact.requiresConfirm, true);
  assert.equal(impact.affectedRows, 2);
  assert.match(impact.message, /mempertahankan teks 2 kartu/);
  assert.match(impact.message, /melepas tautan serta koordinat lama/);
  assert.match(impact.message, /Perlu anotasi/);
  assert.match(impact.message, /ditandai ulang|Tandai ulang/);
});
