import test from 'node:test';
import assert from 'node:assert/strict';

import {
  REVIEW_FILTERS,
  formatReviewSummary,
  reviewProgressText,
  filterPoints,
  pointStatusKey,
  pointBadgeLabel,
  visibleFilters,
  verificationLabel,
} from '../../resources/js/review/summary.js';
import {
  approvalState,
  approvePayload,
  blockingPoints,
  pendingPoints,
  composeRevisiSummary,
  validateRevisiMessage,
  revisiPayload,
  archivePayload,
  normalizeDecisionOutcome,
  appendRevisiText,
} from '../../resources/js/review/decisionBar.js';
import {
  noteRequired,
  validateAssessment,
  buildAssessmentPayload,
  adoptAssessmentResult,
  mergePointAssessment,
  savingLabel,
} from '../../resources/js/review/assessment.js';
import {
  findDocument,
  compareAvailable,
  compareTargets,
} from '../../resources/js/review/compare.js';

const points = [
  {
    legacy: false, point_id: 11, text: 'Perbaiki satuan konsentrasi.', page_number: 12,
    location: { x1: 0.3, y1: 0.1, x2: 0.45, y2: 0.14 }, location_available: true,
    requests: [{
      id: 101, point_id: 11, source_entry_id: 1, source_file_version: 1,
      source_link_valid: true, source_file_available: true, location_available: true,
      page_number: 12, location: { x1: 0.3, y1: 0.1, x2: 0.45, y2: 0.14 },
      text: 'Perbaiki satuan konsentrasi.', instruction: 'Jadikan mol/L.', author_name: 'Dosen Satu',
      published_at: '2026-12-20T10:00:00+07:00', is_current_round: true, required: true,
    }],
    responses: [{
      entry_id: 2, is_current_entry: true, valid: true, status: 'Sudah', reason: 'Diubah ke mol/L.',
      review_request_id: 101, point_id: 11, location: { page: 16, x1: 0.2, y1: 0.3, x2: 0.4, y2: 0.34 },
      location_available: true, evidence_available: true,
    }],
    verification: 'accepted',
    own_assessment: { decision: 'terima', note: null, point_id: 11 },
  },
  {
    legacy: false, point_id: 12, text: 'Cantumkan sumber data tabel.', page_number: 12,
    requests: [{
      id: 102, point_id: 12, source_entry_id: 1, source_file_version: 1,
      source_link_valid: true, source_file_available: true, location_available: true,
      page_number: 12, location: { x1: 0.3, y1: 0.16, x2: 0.52, y2: 0.2 },
      text: 'Cantumkan sumber data tabel.', instruction: 'Sumber tiap kolom.', author_name: 'Dosen Satu',
      is_current_round: true, required: true,
    }],
    responses: [{
      entry_id: 2, is_current_entry: true, valid: true, status: 'Sebagian', reason: 'Sumber sebagian sampel.',
      review_request_id: 102, point_id: 12,
      location: { page: 16, x1: 0.2, y1: 0.36, x2: 0.5, y2: 0.42 }, location_available: true,
    }],
    verification: 'blocked',
    own_assessment: { decision: 'perlu_perbaikan', note: 'Lengkapi seluruh kolom.', point_id: 12 },
  },
  {
    legacy: false, point_id: 13, text: 'Tinjau nanti poin ini.', page_number: 5,
    requests: [], responses: [], verification: 'pending',
    own_assessment: { decision: 'tinjau_nanti', note: null, point_id: 13 },
  },
  {
    legacy: false, point_id: 14, text: 'Poin belum dinilai.', page_number: 6,
    requests: [], responses: [], verification: 'pending',
  },
  {
    legacy: true, point_id: null, text: 'Catatan lama tanpa anotasi.', page_number: null,
    requests: [], responses: [{ valid: false, reason: 'Catatan lama.' }],
    verification: 'pending', origin: 'legacy',
  },
];

const review = {
  points: 4, accepted: 1, pending: 1, blocked: 1,
  blocking_point_ids: [12], pending_point_ids: [13, 14], accepted_point_ids: [11],
  can_approve: false, requires_confirmation: false, approval_blocked: true,
};

test('formatReviewSummary memakai angka server untuk revisi dan logbook', () => {
  const summary = {
    mode: 'revision', required: 2, answered: 2,
    claims: { Sudah: 1, Sebagian: 1, Belum: 0 },
    claims_sudah: 1, claims_sebagian: 1, claims_belum: 0,
    verified_accepted: 1, notes_count: 0,
  };
  assert.equal(
    formatReviewSummary(summary, review),
    '2 dari 2 ditanggapi · 1 Sudah · 1 Sebagian · 0 Belum · 1 diterima dosen',
  );
  // review.accepted adalah sumber yang sama bila verified_accepted berbeda (server refresh).
  assert.match(
    formatReviewSummary({ ...summary, verified_accepted: 0 }, review),
    /1 diterima dosen$/,
  );
  assert.equal(formatReviewSummary({ mode: 'logbook', notes_count: 3 }, null), '3 catatan');
  assert.equal(formatReviewSummary(null, null), '0 catatan');
});

test('reviewProgressText menyebut diterima/pending/blokir dari matriks server', () => {
  assert.equal(reviewProgressText(review), '1 dari 4 diterima · 1 perlu ditinjau · 1 terblokir');
  assert.equal(reviewProgressText({ points: 0, accepted: 0, pending: 0, blocked: 0 }), '0 dari 0 diterima');
});

test('filter hanya menyaring tampilan dan mempertahankan total ringkasan', () => {
  const keys = REVIEW_FILTERS.map((f) => f.key);
  assert.deepEqual(keys, ['semua', 'pending', 'accepted', 'blocked', 'tinjau_nanti', 'legacy']);
  assert.deepEqual(REVIEW_FILTERS.map((f) => f.label), ['Semua', 'Perlu ditinjau', 'Diterima', 'Perlu perbaikan', 'Tinjau nanti', 'Catatan mahasiswa']);

  const all = filterPoints(points, 'semua');
  assert.equal(all.length, 5);
  assert.equal(filterPoints(points, 'accepted').map((p) => p.point_id).join(','), '11');
  assert.equal(filterPoints(points, 'blocked').map((p) => p.point_id).join(','), '12');
  // Tinjau nanti terpisah dari "perlu ditinjau" agar konsisten dengan 3 keadaan bilah.
  assert.equal(filterPoints(points, 'tinjau_nanti').map((p) => p.point_id).join(','), '13');
  assert.equal(filterPoints(points, 'pending').map((p) => p.point_id).join(','), '14');
  assert.equal(filterPoints(points, 'legacy').length, 1);
  assert.equal(points.length, 5, 'filterPoints tidak memutasi array masukan');

  // Total objek review & summary tidak berubah oleh filter apa pun.
  const before = JSON.stringify({ review, total: points.length });
  for (const key of keys) filterPoints(points, key);
  assert.equal(JSON.stringify({ review, total: points.length }), before);
});

test('chip filter hanya menampilkan status yang punya poin, kecuali Semua dan chip aktif', () => {
  const one = [points[0]];
  assert.deepEqual(visibleFilters(one, 'semua').map((f) => f.key), ['semua', 'accepted']);
  assert.deepEqual(visibleFilters(one, 'pending').map((f) => f.key), ['semua', 'pending', 'accepted']);
  assert.deepEqual(visibleFilters([], 'semua').map((f) => f.key), ['semua']);
  assert.deepEqual(visibleFilters([], 'legacy').map((f) => f.key), ['semua', 'legacy']);
  const allKeys = visibleFilters(points, 'semua').map((f) => f.key);
  assert.deepEqual(allKeys, ['semua', 'pending', 'accepted', 'blocked', 'tinjau_nanti', 'legacy']);
});

test('label badge kartu membedakan catatan mahasiswa beranotasi dan tanpa lokasi', () => {
  assert.equal(pointBadgeLabel({ legacy: true, origin: 'catatan' }), 'Catatan mahasiswa');
  assert.equal(pointBadgeLabel({ legacy: true, origin: 'legacy' }), 'Tanpa lokasi');
  assert.equal(pointBadgeLabel({ legacy: true }), 'Tanpa lokasi');
  assert.equal(pointBadgeLabel({ legacy: false, verification: 'pending' }), 'Perlu ditinjau');
  assert.equal(pointBadgeLabel({ legacy: false, verification: 'accepted' }), 'Diterima');
  assert.equal(pointBadgeLabel({ legacy: false, verification: 'blocked' }), 'Perlu perbaikan');
});

test('status poin dan label verifikasi tidak hanya bergantung warna', () => {
  assert.equal(pointStatusKey(points[0]), 'accepted');
  assert.equal(pointStatusKey(points[1]), 'blocked');
  assert.equal(pointStatusKey(points[2]), 'tinjau_nanti');
  assert.equal(pointStatusKey(points[3]), 'pending');
  assert.equal(pointStatusKey(points[4]), 'legacy');
  assert.equal(verificationLabel('pending'), 'Perlu ditinjau');
  assert.equal(verificationLabel('accepted'), 'Diterima');
  assert.equal(verificationLabel('blocked'), 'Perlu perbaikan');
});

test('approvalState mengikuti matriks server: blocked, confirmation, ready, unavailable', () => {
  assert.equal(approvalState(null), 'unavailable');
  assert.equal(approvalState({ approval_blocked: true, requires_confirmation: false, can_approve: false }), 'blocked');
  assert.equal(approvalState({ approval_blocked: false, requires_confirmation: true, can_approve: false }), 'confirmation');
  assert.equal(approvalState({ approval_blocked: false, requires_confirmation: false, can_approve: true }), 'ready');
  // blocked menang bila kedua flag tidak konsisten.
  assert.equal(approvalState({ approval_blocked: true, requires_confirmation: true, can_approve: false }), 'blocked');
});

test('approvePayload: blocked tidak mengirim; konfirmasi butuh confirm eksplisit + token', () => {
  const blocked = { ...review };
  const a = approvePayload({ review: blocked, token: 'tok' });
  assert.equal(a.ok, false);
  assert.equal(a.reason, 'blocked');

  const confirm = { ...review, approval_blocked: false, requires_confirmation: true, blocked: 0, pending: 1 };
  const b = approvePayload({ review: confirm, token: 'tok' });
  assert.equal(b.ok, false);
  assert.equal(b.reason, 'confirmation_required');
  assert.equal(b.pendingCount, 1);

  const c = approvePayload({ review: confirm, token: 'tok', confirmed: true });
  assert.equal(c.ok, true);
  assert.deepEqual(c.payload, { review_token: 'tok', confirm_unreviewed: 1 });
  assert.equal('feedback_dosen' in c.payload, false);

  const ready = { ...review, approval_blocked: false, requires_confirmation: false, can_approve: true, blocked: 0, pending: 0 };
  const d = approvePayload({ review: ready, token: 'tok', feedback: '  Baik.  ' });
  assert.equal(d.ok, true);
  assert.deepEqual(d.payload, { review_token: 'tok', feedback_dosen: 'Baik.' });
  assert.equal('confirm_unreviewed' in approvePayload({ review: ready, token: 'tok' }).payload, false);
});

test('blockingPoints & pendingPoints memetakan id matriks ke poin terkait', () => {
  assert.deepEqual(blockingPoints(points, review).map((p) => p.point_id), [12]);
  assert.deepEqual(pendingPoints(points, review).map((p) => p.point_id), [13, 14]);
});

test('composeRevisiSummary hanya dari poin perlu_perbaikan/catatan yang ditandai, bisa disunting', () => {
  const withCatatan = [
    ...points,
    {
      legacy: false, point_id: 15, text: 'Tata letak sudah baik.', page_number: 2,
      requests: [], responses: [], verification: 'pending',
      own_assessment: { decision: 'catatan', note: 'Pertahankan format.', point_id: 15 },
    },
  ];
  const text = composeRevisiSummary(withCatatan);
  assert.match(text, /^1\. Cantumkan sumber data tabel\. — Lengkapi seluruh kolom\./);
  assert.match(text, /2\. Tata letak sudah baik\. — Pertahankan format\./);
  assert.equal(text.includes('Perbaiki satuan konsentrasi'), false, 'Poin diterima tidak masuk ringkasan.');
  assert.equal(text.includes('Tinjau nanti poin ini'), false, 'Tinjau nanti bukan tugas.');
  assert.equal(composeRevisiSummary(points.filter((p) => p.verification !== 'blocked')).includes('Perlu perbaikan'), false);
  assert.equal(composeRevisiSummary([]), '');
});

test('validateRevisiMessage menegakkan min 20 huruf seperti server', () => {
  assert.equal(validateRevisiMessage('Terlalu pendek.').ok, false);
  assert.equal(validateRevisiMessage('   Terlalu pendek.   ').ok, false);
  assert.equal(validateRevisiMessage('  Perbaiki metodologi dan lengkapi data hasil pengujian.  ').ok, true);
  assert.equal(validateRevisiMessage('').ok, false);
  assert.equal(validateRevisiMessage(null).ok, false);
});

test('validateRevisiMessage: pesan opsional bila sudah ada permintaan', () => {
  assert.equal(validateRevisiMessage('', 1).ok, true);
  assert.equal(validateRevisiMessage('Cek lagi.', 2).ok, true);
  assert.equal(validateRevisiMessage('', 0).ok, false);
});

test('appendRevisiText menambah tanpa menimpa dan menolak yang terlalu panjang', () => {
  assert.deepEqual(appendRevisiText('', ' Template. '), { ok: true, text: 'Template.' });
  assert.deepEqual(appendRevisiText('Tulisan saya.', 'Template.'), { ok: true, text: 'Tulisan saya.\n\nTemplate.' });
  assert.equal(appendRevisiText('a'.repeat(4995), 'Template.').ok, false);
});

test('revisiPayload dan archivePayload membawa token terkini', () => {
  assert.deepEqual(revisiPayload({ message: '  Perbaiki metodologi dan lengkapi data hasil uji.  ', token: 'tok' }), {
    feedback_dosen: 'Perbaiki metodologi dan lengkapi data hasil uji.',
    review_token: 'tok',
  });
  assert.deepEqual(archivePayload({ reason: ' Sudah dibahas. ', token: 'tok' }), {
    archive_reason: 'Sudah dibahas.',
    review_token: 'tok',
  });
  assert.deepEqual(archivePayload({ reason: '   ', token: 'tok' }), { review_token: 'tok' });
});

test('normalizeDecisionOutcome memisahkan sukses, konfirmasi, blokir, dan basi', () => {
  const ok = normalizeDecisionOutcome({ ok: true, entry_id: 2, review_token: 'new' }, 200);
  assert.equal(ok.ok, true);
  assert.equal(ok.reviewToken, 'new');

  const blocked = normalizeDecisionOutcome({
    ok: false, error: 'blocked', blocked: true, message: 'Masih ada 1 poin.',
    blocking_point_ids: [12], review_token: 'new', entry_id: 2, status: 'submitted',
  }, 409);
  assert.equal(blocked.ok, false);
  assert.equal(blocked.error, 'blocked');
  assert.deepEqual(blocked.blockingPointIds, [12]);
  assert.equal(blocked.keepItem, true);

  const confirm = normalizeDecisionOutcome({
    ok: false, error: 'confirmation_required', confirmation_required: true,
    pending_count: 2, pending_point_ids: [13, 14], review_token: 'tok2',
  }, 409);
  assert.equal(confirm.error, 'confirmation_required');
  assert.equal(confirm.pendingCount, 2);
  assert.deepEqual(confirm.pendingPointIds, [13, 14]);
  assert.equal(confirm.reviewToken, 'tok2');
  assert.equal(confirm.keepItem, true);

  const stale = normalizeDecisionOutcome({ ok: false, message: 'Keadaan review sudah berubah.' }, 409);
  assert.equal(stale.ok, false);
  assert.equal(stale.error, 'conflict');

  const quick = normalizeDecisionOutcome({ ok: true, next: { id: 9, url: '/quick-review?item=9' } }, 200);
  assert.equal(quick.ok, true);
  assert.equal(quick.next.id, 9);
  assert.equal(normalizeDecisionOutcome({ ok: true, next: null }, 200).next, null);
});

test('penilaian per poin: catatan wajib untuk perlu_perbaikan & catatan', () => {
  assert.equal(noteRequired('perlu_perbaikan'), true);
  assert.equal(noteRequired('catatan'), true);
  assert.equal(noteRequired('terima'), false);
  assert.equal(noteRequired('tinjau_nanti'), false);

  assert.equal(validateAssessment({ decision: 'terima', note: '' }).ok, true);
  assert.equal(validateAssessment({ decision: 'tinjau_nanti', note: '' }).ok, true);
  assert.equal(validateAssessment({ decision: 'perlu_perbaikan', note: '   ' }).ok, false);
  assert.equal(validateAssessment({ decision: 'catatan', note: '' }).ok, false);
  assert.equal(validateAssessment({ decision: 'perlu_perbaikan', note: 'Perbaiki sumber.' }).ok, true);
  assert.equal(validateAssessment({ decision: 'hapus', note: 'x' }).ok, false);
  assert.equal(validateAssessment({ decision: 'terima', note: 'x'.repeat(2001) }).ok, false);
});

test('buildAssessmentPayload membawa token, point_id/request_id, atau source_comment_id', () => {
  assert.deepEqual(
    buildAssessmentPayload({ decision: 'terima', pointId: 11 }, 'tok'),
    { decision: 'terima', review_token: 'tok', point_id: 11 },
  );
  assert.deepEqual(
    buildAssessmentPayload({ decision: 'catatan', note: '  Format baik.  ', pointId: 11 }, 'tok'),
    { decision: 'catatan', note: 'Format baik.', review_token: 'tok', point_id: 11 },
  );
  assert.deepEqual(
    buildAssessmentPayload({ decision: 'perlu_perbaikan', note: 'Lanjut.', reviewRequestId: 102 }, 'tok'),
    { decision: 'perlu_perbaikan', note: 'Lanjut.', review_token: 'tok', review_request_id: 102 },
  );
  assert.deepEqual(
    buildAssessmentPayload({ decision: 'perlu_perbaikan', note: 'Tambahkan batasan.', sourceCommentId: 77 }, 'tok'),
    { decision: 'perlu_perbaikan', note: 'Tambahkan batasan.', review_token: 'tok', source_comment_id: 77 },
  );
});

test('adoptAssessmentResult mengadopsi token & versi seketika, mergePointAssessment hanya menyentuh poin target', () => {
  const entry = { review_token: 'old', review_state_version: 3, status: 'submitted' };
  const adopted = adoptAssessmentResult(entry, { review_token: 'new', review_state_version: 4 });
  assert.deepEqual(adopted, { review_token: 'new', review_state_version: 4 });
  // Respons tanpa token (mis. retry) tidak menghapus nilai lama dan tidak memundurkan versi.
  assert.deepEqual(adoptAssessmentResult(adopted, { review_state_version: 2 }), {
    review_token: 'new', review_state_version: 4,
  });

  const next = mergePointAssessment(points, {
    point_id: 11, decision: 'perlu_perbaikan', note: 'Ubah lagi.', review_request_id: null,
  });
  assert.deepEqual(next.find((p) => p.point_id === 11).own_assessment.decision, 'perlu_perbaikan');
  assert.deepEqual(next.find((p) => p.point_id === 12).own_assessment, points[1].own_assessment);
  assert.equal(points.find((p) => p.point_id === 11).own_assessment.decision, 'terima', 'tidak memutasi masukan');

  assert.equal(savingLabel('saving'), 'Menyimpan…');
  assert.equal(savingLabel('saved'), 'Tersimpan');
  assert.equal(savingLabel('error'), 'Gagal — Coba lagi');
  assert.equal(savingLabel('idle'), '');
});

test('compareAvailable dan compareTargets mengarahkan tiap versi ke lokasinya sendiri', () => {
  const documents = [
    {
      entry_id: 1, file_version: 1, has_file: true,
      pdf_url: '/logbook/1/pdf?v=1', viewer_url: '/logbook/1/pdf/viewer?v=1', comments_url: '/logbook/1/pdf/comments?file_version=1',
    },
    {
      entry_id: 2, file_version: 2, has_file: true,
      pdf_url: '/logbook/2/pdf?v=2', viewer_url: '/logbook/2/pdf/viewer?v=2', comments_url: '/logbook/2/pdf/comments?file_version=2',
    },
  ];

  const ca = compareAvailable(documents, 2);
  assert.equal(ca.available, true);
  assert.equal(ca.oldDoc.entry_id, 1);
  assert.equal(ca.newDoc.entry_id, 2);

  assert.equal(compareAvailable([documents[1]], 2).available, false);
  assert.match(compareAvailable([documents[1]], 2).reason, /versi sebelumnya/i);
  assert.equal(compareAvailable([{ ...documents[0], has_file: false }, documents[1]], 2).available, false);
  assert.match(compareAvailable([{ ...documents[0], has_file: false }, documents[1]], 2).reason, /berkas/);

  const t = compareTargets(points[0], documents, 2);
  assert.equal(t.old.available, true);
  assert.equal(t.old.entryId, 1);
  assert.equal(t.old.page, 12);
  assert.equal(t.old.location.x1, 0.3);
  assert.equal(t.old.doc.entry_id, 1);
  assert.equal(t.new.available, true);
  assert.equal(t.new.entryId, 2);
  assert.equal(t.new.page, 16);
  assert.equal(t.new.location.x1, 0.2);
  assert.equal(t.new.doc.entry_id, 2);
  assert.notEqual(t.old.page, t.new.page, 'koordinat/halaman tidak diratakan');

  // Bukti lama hilang → alasan + teks tersimpan tetap tampil; versi baru tetap terbaca.
  const lost = {
    ...points[0],
    requests: [{ ...points[0].requests[0], source_link_valid: false, source_file_available: false, location: null, page_number: null, location_available: false }],
  };
  const tl = compareTargets(lost, documents, 2);
  assert.equal(tl.old.available, false);
  assert.match(tl.old.reason, /Bukti lama tidak tersedia/);
  assert.equal(tl.old.text, 'Perbaiki satuan konsentrasi.');
  assert.equal(tl.old.page, null);
  assert.equal(tl.new.available, true);
  assert.equal(tl.new.page, 16);

  // Dokumen lama tanpa berkas → tidak dipaksa tampil.
  const lostDoc = compareTargets(points[0], [{ ...documents[0], has_file: false }, documents[1]], 2);
  assert.equal(lostDoc.old.available, false);
  assert.match(lostDoc.old.reason, /Bukti lama tidak tersedia/);

  // Tanggapan tanpa bukti valid di versi baru → new tidak tersedia dengan alasan.
  const noNew = {
    ...points[0],
    responses: [{ ...points[0].responses[0], location: null, location_available: false }],
  };
  const tn = compareTargets(noNew, documents, 2);
  assert.equal(tn.new.available, false);
  assert.match(tn.new.reason, /belum memiliki bukti/i);

  // Tidak memasangkan dua komentar hanya karena bunyinya sama: poin tanpa permintaan
  // tidak menarik lokasi dari tanggapan sebagai bukti lama.
  const sameText = {
    legacy: false, point_id: 99, text: 'Sumber sama.', page_number: null,
    requests: [], responses: [{ ...points[0].responses[0], reason: 'Sumber sama.' }],
    verification: 'pending',
  };
  const ts = compareTargets(sameText, documents, 2);
  assert.equal(ts.old.available, false);
  assert.equal(ts.old.page, null);
  assert.equal(ts.new.available, true);
});

test('findDocument memilih dokumen berdasarkan entry_id', () => {
  const docs = [{ entry_id: 1 }, { entry_id: 2 }];
  assert.equal(findDocument(docs, 2).entry_id, 2);
  assert.equal(findDocument(docs, 3), null);
});
