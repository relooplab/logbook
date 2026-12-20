import test from 'node:test';
import assert from 'node:assert/strict';

import { docHighlights, targetForDoc, originBelongsToDoc } from '../../resources/js/review/evidenceMap.js';
import { compareTargets } from '../../resources/js/review/compare.js';
import { draftMatchesSent, unsavedWorkReasons, shouldGuardNavigation } from '../../resources/js/review/draftGuard.js';

const loc = (page) => ({ page, x1: 0.1, y1: 0.2, x2: 0.3, y2: 0.4 });

const points = [
  {
    // Poin lama tanpa bukti baru (origin entri 15) tidak boleh muncul di entri 16.
    legacy: false, point_id: 27, origin_entry_id: 15, text: 'Catatan lama.',
    page_number: 1, location: loc(1), location_available: true, requests: [], responses: [],
  },
  {
    // Permintaan dosen dari entri 15, tanggapan mahasiswa di entri 16 halaman 3.
    legacy: false, point_id: 30, origin_entry_id: 15, text: 'Perbaiki satuan tabel.',
    page_number: 2, location: loc(2), location_available: true,
    requests: [{
      id: 7, source_entry_id: 15, source_file_version: 1, source_link_valid: true,
      source_file_available: true, location_available: true, page_number: 2,
      location: loc(2), text: 'Perbaiki satuan tabel.',
    }],
    responses: [{
      entry_id: 16, location: loc(3), location_available: true, evidence_available: true,
      annotation_id: 32, reason: 'Sudah diubah ke mmol/L.',
    }],
  },
  {
    // Dua komentar berbunyi sama, salah satunya tanpa bukti baru.
    legacy: false, point_id: 31, origin_entry_id: 16, text: 'Perbaiki satuan tabel.',
    page_number: 3, location: loc(3), location_available: true,
    requests: [{
      id: 8, source_entry_id: 15, source_file_version: 1, source_link_valid: false,
      source_file_available: false, location_available: false, page_number: 2,
      location: null, text: 'Perbaiki satuan tabel.',
    }],
    responses: [],
  },
];

test('sorotan entri 16 tidak memuat koordinat poin lama entri 15', () => {
  const hs = docHighlights(points, 16, 16);
  assert.equal(hs.filter((h) => h.source === 'origin').length, 0);
  assert.ok(hs.some((h) => h.source === 'response' && h.page === 3));
  // Sumber tidak valid (tautan usang) tidak menghasilkan sorotan.
  assert.ok(!hs.some((h) => h.source === 'request'));
  assert.equal(originBelongsToDoc(points[0], 15), true);
  assert.equal(originBelongsToDoc(points[0], 16), false);
});

test('sorotan versi lama memakai sumber eksplisit dokumennya sendiri', () => {
  const oldHs = docHighlights(points, 15, 16);
  assert.equal(oldHs.length, 2);
  assert.ok(oldHs.some((h) => h.source === 'request' && h.page === 2 && h.pointId === 30));
  assert.ok(oldHs.some((h) => h.source === 'origin' && h.page === 1 && h.pointId === 27));
  // Komentar kembar tanpa bukti baru tidak dipasangkan.
  assert.ok(!oldHs.some((h) => h.pointId === 31));
});

test('target tiap panel tidak meminjam bukti versi lain', () => {
  const docs = [
    { entry_id: 15, has_file: true, file_version: 1 },
    { entry_id: 16, has_file: true, file_version: 1 },
  ];
  const targetOld = targetForDoc(points[1], 15, 16);
  const targetNew = targetForDoc(points[1], 16, 16);
  assert.equal(targetOld.source, 'request');
  assert.equal(targetOld.page, 2);
  assert.equal(targetNew.source, 'response');
  assert.equal(targetNew.page, 3);
  assert.equal(targetForDoc(points[2], 16, 16), null);

  const cmp = compareTargets(points[2], docs, 16);
  assert.equal(cmp.old.available, false);
  assert.equal(cmp.new.available, false);
});

test('compareTargets tidak menganggap versi sebelumnya selalu induk langsung', () => {
  const docs = [
    { entry_id: 15, has_file: true, file_version: 1 },
    { entry_id: 16, has_file: true, file_version: 2 },
  ];
  const point = {
    legacy: false, point_id: 40, text: 'Sumber lama.',
    page_number: 1, location: loc(1), location_available: true,
    requests: [{
      id: 9, source_entry_id: 14, source_file_version: 1, source_link_valid: true,
      source_file_available: true, location_available: true, page_number: 1,
      location: loc(1), text: 'Sumber lama.',
    }],
    responses: [{ entry_id: 16, location: loc(2), location_available: true, evidence_available: true, reason: 'Tanggapan.' }],
  };
  const cmp = compareTargets(point, docs, 16);
  assert.equal(cmp.old.available, false);
  assert.match(cmp.old.reason, /versi lain/i);
  assert.equal(cmp.old.text, 'Sumber lama.');
  assert.equal(cmp.new.available, true);
  assert.equal(cmp.new.page, 2);
});

test('draf Quick mendeteksi perubahan yang akan hilang dan tidak', () => {
  const base = {
    points: [{ legacy: false, point_id: 10, own_assessment: { decision: 'terima', note: 'Lama' } }],
    drafts: { 10: { decision: 'perlu_perbaikan', note: 'Catatan baru' } },
    pendingAnnotation: null,
    newPoint: { decision: 'perlu_perbaikan', note: '' },
    revisiMessage: 'Pesan awal',
    revisiBaseline: 'Pesan awal',
    archiveReason: '',
    archiveBaseline: '',
  };
  const reasons = unsavedWorkReasons(base);
  assert.equal(reasons.length, 1);
  assert.equal(reasons[0].type, 'assessment');
  assert.equal(reasons[0].pointIds[0], 10);

  assert.equal(unsavedWorkReasons({ ...base, drafts: {}, points: [{ ...base.points[0], own_assessment: { decision: 'perlu_perbaikan', note: 'Catatan baru' } }] }).length, 0);
  assert.equal(unsavedWorkReasons({ ...base, drafts: {}, pendingAnnotation: { id: 9, text: 'x' }, newPoint: { decision: 'perlu_perbaikan', note: 'Poin baru' } }).length, 1);
  assert.equal(unsavedWorkReasons({ ...base, drafts: {}, revisiMessage: 'Pesan diubah', revisiBaseline: 'Pesan awal' }).length, 1);
  assert.equal(unsavedWorkReasons({ ...base, drafts: {}, archiveReason: 'Alasan', archiveBaseline: '' }).length, 1);
  assert.equal(unsavedWorkReasons({ ...base, drafts: {}, revisiMessage: 'Pesan awal', revisiBaseline: 'Pesan awal' }).length, 0);
});

test('guard navigasi hanya untuk tujuan berbeda dan draf kotor', () => {
  assert.equal(shouldGuardNavigation(true, 'http://x/quick-review?item=10', 'http://x/quick-review?item=16'), true);
  assert.equal(shouldGuardNavigation(false, 'http://x/quick-review?item=10', 'http://x/quick-review?item=16'), false);
  assert.equal(shouldGuardNavigation(true, 'http://x/quick-review?item=16', 'http://x/quick-review?item=16'), false);
  assert.equal(shouldGuardNavigation(true, '#', 'http://x/quick-review?item=16'), false);
});

test('respons sukses basi tidak cocok dengan edit baru', () => {
  const sent = { decision: 'terima', note: 'Lama' };
  assert.equal(draftMatchesSent({ decision: 'terima', note: 'Lama' }, sent), true);
  assert.equal(draftMatchesSent({ decision: 'terima', note: 'Lama diubah' }, sent), false);
  assert.equal(draftMatchesSent({ decision: 'catatan', note: 'Lama' }, sent), false);
});
