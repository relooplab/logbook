import test from 'node:test';
import assert from 'node:assert/strict';

import {
  READINESS,
  summarizePreview,
  entriesForIds,
  approvePlan,
  buildApprovePayload,
  buildArchivePayload,
  buildRevisiPayload,
  validateRevisiFeedback,
  rejectionReasons,
  summarizeResults,
} from '../../resources/js/review/batch.js';

const preview = {
  ok: true,
  summary: { siap: 2, perlu_konfirmasi: 1, terblokir: 1, dilewati: 1 },
  entries: [
    { id: 1, status: 'siap', review_token: 't1', review_state_version: 1 },
    { id: 2, status: 'siap', review_token: 't2', review_state_version: 1 },
    { id: 3, status: 'perlu_konfirmasi', review_token: 't3', pending_point_ids: [30, 31], alasan: '2 poin belum ditinjau.' },
    { id: 4, status: 'terblokir', review_token: 't4', blocking_point_ids: [40], alasan: '1 poin perlu perbaikan.' },
    { id: 5, status: 'dilewati', review_token: 't5', alasan: 'sudah diproses atau bukan kewenangan Anda' },
  ],
};

test('summarizePreview menyusun teks n siap · n perlu konfirmasi · n terblokir · n dilewati', () => {
  assert.deepEqual(READINESS, ['siap', 'perlu_konfirmasi', 'terblokir', 'dilewati']);
  const s = summarizePreview(preview);
  assert.equal(s.text, '2 siap · 1 perlu konfirmasi · 1 terblokir · 1 dilewati');
  assert.equal(s.siap, 2);
  assert.equal(s.perlu_konfirmasi, 1);
  assert.equal(s.terblokir, 1);
  assert.equal(s.dilewati, 1);
  assert.equal(summarizePreview({ entries: [] }).text, '0 siap · 0 perlu konfirmasi · 0 terblokir · 0 dilewati');
});

test('entriesForIds menjaga urutan pilihan dan mengabaikan id tanpa klasifikasi', () => {
  const list = entriesForIds(preview, [4, 2, 99, 3]);
  assert.deepEqual(list.map((e) => e.id), [4, 2, 3]);
  assert.deepEqual(entriesForIds(preview, []).map((e) => e.id), []);
});

test('approvePlan: hanya siap diproses langsung; perlu_konfirmasi butuh konfirmasi eksplisit per entri', () => {
  const plan = approvePlan(preview, [1, 3, 4, 5]);
  assert.deepEqual(plan.processNow, [1]);
  assert.deepEqual(plan.needConfirmation, [3]);
  assert.deepEqual(plan.blocked, [4]);
  assert.deepEqual(plan.skipped, [5]);

  const confirmed = approvePlan(preview, [1, 3, 4, 5], [3, 4, 5]);
  assert.deepEqual(confirmed.processNow, [1, 3], 'konfirmasi hanya membuka perlu_konfirmasi, bukan terblokir/dilewati');
  assert.deepEqual(confirmed.needConfirmation, []);
  assert.deepEqual(confirmed.blocked, [4]);
  assert.deepEqual(confirmed.skipped, [5]);
});

test('buildApprovePayload mengirim confirmations hanya untuk entri terkonfirmasi + versions token', () => {
  const payload = buildApprovePayload({ preview, selectedIds: [1, 3, 4, 5], confirmedIds: [] });
  assert.equal(payload.aksi, 'approve');
  assert.deepEqual(payload.ids, [1]);
  assert.deepEqual(payload.confirmations, {});
  assert.deepEqual(payload.versions, { 1: 't1' });

  const withConfirm = buildApprovePayload({ preview, selectedIds: [1, 2, 3, 4, 5], confirmedIds: [3] });
  assert.deepEqual(withConfirm.ids, [1, 2, 3]);
  assert.deepEqual(withConfirm.confirmations, { 3: true });
  assert.deepEqual(withConfirm.versions, { 1: 't1', 2: 't2', 3: 't3' });
  // Entri lain tidak ikut terkonfirmasi walau konfirmasi global/pernah ada.
  assert.equal('4' in withConfirm.confirmations, false);
  assert.equal('5' in withConfirm.confirmations, false);
  assert.equal('4' in withConfirm.versions, false);

  // Tidak ada yang siap/terkonfirmasi → payload kosong (UI tidak mengirim).
  const empty = buildApprovePayload({ preview, selectedIds: [4, 5], confirmedIds: [] });
  assert.deepEqual(empty.ids, []);
  assert.equal(empty.empty, true);
});

test('buildArchivePayload & buildRevisiPayload melewati entri yang sudah diproses, bukan memblokir batch', () => {
  const archive = buildArchivePayload({ preview, selectedIds: [1, 3, 4, 5], reason: ' Sudah dibahas. ' });
  assert.equal(archive.aksi, 'archive');
  assert.deepEqual(archive.ids, [1, 3, 4], 'arsip bukan approval: terblokir tetap boleh diarsipkan');
  assert.equal(archive.archive_reason, 'Sudah dibahas.');
  assert.deepEqual(archive.versions, { 1: 't1', 3: 't3', 4: 't4' });
  assert.equal('5' in archive.versions, false);

  const revisi = buildRevisiPayload({
    preview,
    selectedIds: [1, 3, 4, 5],
    feedback: '  Silakan perbaiki bagian yang ditandai dan lengkapi data.  ',
  });
  assert.equal(revisi.aksi, 'revisi');
  assert.deepEqual(revisi.ids, [1, 3, 4]);
  assert.equal(revisi.feedback_dosen, 'Silakan perbaiki bagian yang ditandai dan lengkapi data.');
  assert.deepEqual(revisi.versions, { 1: 't1', 3: 't3', 4: 't4' });
  assert.equal('5' in revisi.ids, false);
  assert.equal('revisi' in preview.summary, false);
});

test('validateRevisiFeedback menegakkan min 20 huruf (aturan server)', () => {
  assert.equal(validateRevisiFeedback('Terlalu pendek.').ok, false);
  assert.equal(validateRevisiFeedback('   ').ok, false);
  assert.equal(validateRevisiFeedback('  Perbaiki metodologi dan lengkapi data hasil uji.  ').ok, true);
  assert.equal(validateRevisiFeedback(null).ok, false);
});

test('rejectionReasons menampilkan alasan entri yang tidak diproses (terblokir & dilewati)', () => {
  const reasons = rejectionReasons(preview, [1, 3, 4, 5]);
  assert.deepEqual(reasons.map((r) => r.id), [4, 5]);
  assert.equal(reasons[0].status, 'terblokir');
  assert.equal(reasons[0].alasan, '1 poin perlu perbaikan.');
  assert.deepEqual(reasons[0].pointIds, [40]);
  assert.equal(reasons[1].status, 'dilewati');
  assert.match(reasons[1].alasan, /bukan kewenangan|diproses/);
  assert.deepEqual(rejectionReasons(preview, [1, 2]), []);
});

test('summarizeResults menghitung hasil per entri dari server', () => {
  const rincian = {
    1: { status: 'diproses' },
    3: { status: 'diproses' },
    4: { status: 'diblokir', alasan: 'poin perlu perbaikan' },
    5: { status: 'dilewati', alasan: 'sudah diproses' },
  };
  assert.deepEqual(summarizeResults(rincian), { diproses: 2, diblokir: 1, perlu_konfirmasi: 0, dilewati: 1 });
  assert.deepEqual(summarizeResults({}), { diproses: 0, diblokir: 0, perlu_konfirmasi: 0, dilewati: 0 });
});
