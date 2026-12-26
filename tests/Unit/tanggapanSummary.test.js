import test from 'node:test';
import assert from 'node:assert/strict';

import { formatReviewSummary } from '../../resources/js/review/summary.js';

test('ringkasan revisi tanpa klaim status menghilangkan sufiks klaim', () => {
  const summary = {
    mode: 'revision', required: 2, answered: 2, notes_count: 0,
    claims: { Sudah: 0, Sebagian: 0, Belum: 0 },
    claims_sudah: 0, claims_sebagian: 0, claims_belum: 0,
    verified_accepted: 1,
  };
  assert.equal(formatReviewSummary(summary, { accepted: 1 }), '2 dari 2 ditanggapi · 1 diterima dosen');
  assert.equal(formatReviewSummary(summary, null, false), '2 dari 2 ditanggapi');
});

test('ringkasan revisi dengan klaim status tetap persis seperti sebelumnya', () => {
  const summary = {
    mode: 'revision', required: 2, answered: 2, notes_count: 0,
    claims: { Sudah: 1, Sebagian: 1, Belum: 0 },
    claims_sudah: 1, claims_sebagian: 1, claims_belum: 0,
    verified_accepted: 0,
  };
  assert.equal(formatReviewSummary(summary, { accepted: 0 }), '2 dari 2 ditanggapi · 1 Sudah · 1 Sebagian · 0 Belum · 0 diterima dosen');
});

test('ringkasan revisi tanpa permintaan wajib memakai jumlah tanggapan', () => {
  const summary = {
    mode: 'revision', required: 0, answered: 0, notes_count: 3,
    claims_sudah: 0, claims_sebagian: 0, claims_belum: 0,
    verified_accepted: 0,
  };
  assert.equal(formatReviewSummary(summary, { accepted: 0 }), '3 tanggapan · 0 diterima dosen');
  assert.equal(formatReviewSummary(summary, null, false), '3 tanggapan');
});

test('ringkasan logbook baru tetap jumlah catatan', () => {
  assert.equal(formatReviewSummary({ mode: 'logbook', notes_count: 4 }, null), '4 catatan');
});
