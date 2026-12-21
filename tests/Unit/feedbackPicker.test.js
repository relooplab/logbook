import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

import {
  ANNOTATION_STATUS_LABELS,
  annotationStatusLabel,
  feedbackToggleLabel,
  toggleSelectedSource,
  orderedSelectedSourceIds,
  buildSelectionPreview,
  appendDraftText,
  DRAFT_UNCERTAIN_MESSAGE,
  createOperationId,
  classifyDraftOutcome,
  idsAfterMissing,
  missingDraftVersion,
} from '../../resources/js/components/pdf/feedbackModel.js';

const picker = readFileSync(new URL('../../resources/js/components/pdf/FeedbackPicker.jsx', import.meta.url), 'utf8');
const sidebar = readFileSync(new URL('../../resources/js/components/pdf/AnnotationSidebar.jsx', import.meta.url), 'utf8');
const toolbar = readFileSync(new URL('../../resources/js/components/pdf/HighlightToolbar.jsx', import.meta.url), 'utf8');
const review = readFileSync(new URL('../../resources/js/review-workspace.jsx', import.meta.url), 'utf8');
const viewer = readFileSync(new URL('../../resources/js/components/PdfViewerApp.jsx', import.meta.url), 'utf8');

test('label status anotasi: Baru, Dibalas, Ditinjau (bukan Selesai)', () => {
  assert.equal(ANNOTATION_STATUS_LABELS.open, 'Baru');
  assert.equal(ANNOTATION_STATUS_LABELS.addressed, 'Dibalas');
  assert.equal(ANNOTATION_STATUS_LABELS.resolved, 'Ditinjau');
  assert.equal(annotationStatusLabel('open'), 'Baru');
  assert.equal(annotationStatusLabel('addressed'), 'Dibalas');
  assert.equal(annotationStatusLabel('resolved'), 'Ditinjau');
  assert.equal(annotationStatusLabel('lain'), 'Baru');
});

test('tombol tinjau: Tandai sebagai ditinjau, Buka kembali, klaim mahasiswa dibedakan', () => {
  assert.equal(feedbackToggleLabel({ resolutionStatus: 'open' }, true), 'Tandai sebagai ditinjau');
  assert.equal(feedbackToggleLabel({ resolutionStatus: 'addressed' }, true), 'Tandai sebagai ditinjau');
  assert.equal(feedbackToggleLabel({ resolutionStatus: 'resolved' }, true), 'Buka kembali');
  assert.equal(feedbackToggleLabel({ resolutionStatus: 'open' }, false), 'Tandai sudah ditanggapi');
  assert.equal(feedbackToggleLabel({ resolutionStatus: 'addressed' }, false), 'Buka kembali');
  assert.equal(feedbackToggleLabel({ resolutionStatus: 'resolved' }, false), 'Buka kembali');
});

test('pilihan sumber: toggle mempertahankan urutan, buang duplikat, abaikan id kosong', () => {
  let selected = [];
  selected = toggleSelectedSource(selected, 'comment:2');
  selected = toggleSelectedSource(selected, 'reply:9');
  selected = toggleSelectedSource(selected, 'comment:2');
  assert.deepEqual(selected, ['reply:9']);
  selected = toggleSelectedSource(selected, 'reply:9');
  selected = toggleSelectedSource(selected, '');
  assert.deepEqual(selected, []);
  const dup = toggleSelectedSource(['row:1:abc'], 'row:1:abc');
  assert.deepEqual(dup, []);
});

test('urutan pilihan mengikuti katalog, preview hanya sumber terpilih dan bernomor', () => {
  const sources = [
    { id: 'comment:1', preview: 'Catatan saya | Hal. 2' },
    { id: 'reply:3', preview: 'Tanggapan Anda: Sumber cukup | Hal. 5\n   → catatan mahasiswa: Tambah sumber' },
    { id: 'row:4:abc', preview: 'Tambah sumber → Menambah dua sumber → Sumber cukup | Hal. Bab 5' },
  ];
  assert.deepEqual(orderedSelectedSourceIds(sources, ['row:4:abc', 'comment:1']), ['comment:1', 'row:4:abc']);
  assert.equal(buildSelectionPreview(sources, ['comment:1', 'row:4:abc']),
    '1. Catatan saya | Hal. 2\n2. Tambah sumber → Menambah dua sumber → Sumber cukup | Hal. Bab 5');
  assert.equal(buildSelectionPreview(sources, []), '');
});

test('tambah ke draf tidak menimpa teks manual', () => {
  assert.equal(appendDraftText('', '1. Catatan | Hal. 2'), '1. Catatan | Hal. 2');
  assert.equal(appendDraftText('Tulisan manual saya.', '1. Catatan | Hal. 2'), 'Tulisan manual saya.\n\n1. Catatan | Hal. 2');
  assert.equal(appendDraftText('Tulisan manual saya.\n', '1. Catatan | Hal. 2'), 'Tulisan manual saya.\n\n1. Catatan | Hal. 2');
  assert.equal(appendDraftText('Tulisan manual saya.', ''), 'Tulisan manual saya.');
  assert.equal(appendDraftText('   ', '1. A'), '1. A');
});

test('pemilih umpan balik: checkbox, petunjuk kosong, tanggapi/buka kembali, Escape/fokus, tanpa auto kirim', () => {
  assert.match(picker, /data-feedback-picker/);
  assert.match(picker, /data-room-overlay/);
  assert.match(picker, /role="dialog"[\s\S]*aria-modal="true"/);
  assert.match(picker, /type="checkbox"/);
  assert.match(picker, /Susun umpan balik/);
  assert.match(picker, /Tambahkan ke draf/);
  assert.match(picker, /Anda belum menulis catatan atau tanggapan\. Tambahkan catatan pada PDF atau tanggapi catatan mahasiswa untuk menyusun umpan balik\./);
  assert.match(picker, /Beri tanggapan/);
  assert.match(picker, /Buka kembali/);
  assert.match(picker, /Escape/);
  assert.match(picker, /applyBackgroundInert/);
  assert.match(picker, /getFocusableElements/);
  assert.doesNotMatch(picker, /\/submit|\/approve|\/revisi|\/archive/);
  assert.match(picker, /source_ids/);
});

test('wiring: tombol Susun umpan balik di workspace dan viewer, label lama tidak tampil', () => {
  assert.match(review, /Susun umpan balik/);
  assert.match(review, /Kembali ke peninjauan/);
  assert.doesNotMatch(review, /Jadikan Umpan Balik/);
  assert.doesNotMatch(review, /belum resolve/);
  assert.match(viewer, /FeedbackPicker/);
  assert.match(viewer, /Susun umpan balik/);
  assert.doesNotMatch(viewer, /Jadikan Umpan Balik/);
  assert.doesNotMatch(viewer, /Tidak ada komentar yang belum resolve/);
  assert.match(toolbar, /feedbackToggleLabel/);
  assert.match(toolbar, /Kirim tanggapan/);
  assert.match(sidebar, /Beri tanggapan/);
  assert.doesNotMatch(toolbar, /Selesai/);
  assert.doesNotMatch(toolbar, /Sudah dibetulkan/);
  assert.match(sidebar, /Ditinjau/);
  assert.match(sidebar, /Susun umpan balik/);
  assert.doesNotMatch(sidebar, /Jadikan Feedback/);
});

test('operation id: pakai crypto.randomUUID bila tersedia', () => {
  let fallbackCalled = false;
  const fake = {
    randomUUID: () => '11111111-2222-4333-8444-555555555555',
    getRandomValues: () => { fallbackCalled = true; },
  };
  assert.equal(createOperationId(fake), '11111111-2222-4333-8444-555555555555');
  assert.equal(fallbackCalled, false);
});

test('operation id: melempar bila crypto tidak tersedia', () => {
  assert.throws(() => createOperationId(null), /Crypto tidak tersedia/);
  assert.throws(() => createOperationId({}), /Crypto tidak tersedia/);
});

test('operation id: cadangan crypto.getRandomValues saat randomUUID tidak ada', () => {
  const bytes = [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15];
  let filled = null;
  const fake = {
    getRandomValues: (arr) => {
      for (let i = 0; i < arr.length; i += 1) arr[i] = bytes[i];
      filled = arr;
      return arr;
    },
  };
  const id = createOperationId(fake);
  assert.equal(filled.length, 16);
  assert.match(id, /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
  assert.equal(id, '00010203-0405-4607-8809-0a0b0c0d0e0f');
  assert.match(createOperationId(), /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
  assert.notEqual(createOperationId(), createOperationId());
});

test('klasifikasi hasil tambah draf: sukses ok, 409, 422 = pasti (hapus operasi tertunda)', () => {
  const ok = classifyDraftOutcome({
    status: 200, ok: true, parsed: true, data: { ok: true, feedback_dosen: 'x', appended: '1. x', reused: true },
  });
  assert.equal(ok.kind, 'success');
  assert.equal(ok.data.reused, true);
  for (const status of [409, 422]) {
    const outcome = classifyDraftOutcome({
      status, ok: false, parsed: true, data: { ok: false, message: status === 409 ? 'konflik' : 'tidak sah' },
    });
    assert.equal(outcome.kind, 'definite');
    assert.equal(outcome.status, status);
    assert.equal(outcome.serverMessage, status === 409 ? 'konflik' : 'tidak sah');
  }
});

test('klasifikasi hasil tambah draf: gagal jaringan, 5xx, body rusak, status lain = belum pasti (pertahankan)', () => {
  const network = classifyDraftOutcome({ networkError: true });
  assert.equal(network.kind, 'uncertain');
  assert.equal(network.message, DRAFT_UNCERTAIN_MESSAGE);

  const server = classifyDraftOutcome({
    status: 503, ok: false, parsed: true, data: { ok: false, message: 'Gagal server uji. Coba lagi.' },
  });
  assert.equal(server.kind, 'uncertain');
  assert.ok(server.message.includes(DRAFT_UNCERTAIN_MESSAGE));
  assert.ok(server.message.includes('Gagal server uji. Coba lagi.'));

  const badBody = classifyDraftOutcome({ status: 200, ok: true, parsed: false, data: null });
  assert.equal(badBody.kind, 'uncertain');
  assert.equal(badBody.message, DRAFT_UNCERTAIN_MESSAGE);

  const notOkBody = classifyDraftOutcome({ status: 200, ok: true, parsed: true, data: { ok: false } });
  assert.equal(notOkBody.kind, 'uncertain');

  const forbidden = classifyDraftOutcome({ status: 403, ok: false, parsed: true, data: { message: 'Terlarang' } });
  assert.equal(forbidden.kind, 'uncertain');

  const teapot = classifyDraftOutcome({ status: 418, ok: false, parsed: false, data: null });
  assert.equal(teapot.kind, 'uncertain');
});

test('klasifikasi hasil tambah draf: replay tanpa blok utuh = missing (pasti), blok ada = sukses', () => {
  const missing = classifyDraftOutcome({
    status: 200,
    ok: true,
    parsed: true,
    data: { ok: true, reused: true, block_present: false, appended: '1. x', feedback_dosen: 'manual' },
  });
  assert.equal(missing.kind, 'missing');
  assert.equal(
    missing.message,
    'Catatan ini sudah pernah ditambahkan, tetapi tidak ditemukan utuh di draf saat ini karena draf sudah diubah. Klik Tambahkan ke draf bila masih diperlukan.'
  );

  const present = classifyDraftOutcome({
    status: 200,
    ok: true,
    parsed: true,
    data: { ok: true, reused: true, block_present: true, appended: '1. x', feedback_dosen: 'manual\n\n1. x' },
  });
  assert.equal(present.kind, 'success');

  const fresh = classifyDraftOutcome({
    status: 200,
    ok: true,
    parsed: true,
    data: { ok: true, reused: false, appended: '1. x', feedback_dosen: 'manual\n\n1. x' },
  });
  assert.equal(fresh.kind, 'success');

  const uncertain = classifyDraftOutcome({
    status: 503,
    ok: false,
    parsed: true,
    data: { ok: false, reused: true, block_present: false },
  });
  assert.equal(uncertain.kind, 'uncertain');
});

test('pemilih umpan balik: missing tetap buka & tak panggil onAppended, crypto gagal tak kirim, aria-describedby', () => {
  assert.match(picker, /kind === 'missing'/);
  assert.match(picker, /onAppended/);
  assert.match(picker, /Peramban ini tidak dapat membuat penanda operasi\. Muat ulang halaman atau gunakan peramban lain\./);
  assert.match(picker, /aria-describedby=\{actionError \?/);
  assert.match(picker, /data-picker-error/);
  assert.match(picker, /focus\?\.\(\{ preventScroll: true \}\)|focus\(\)/);
});

test('klasifikasi hasil tambah draf: 409 retryable = belum pasti dengan pesan server, 409 lain pasti', () => {
  const retryable = classifyDraftOutcome({
    status: 409,
    ok: false,
    parsed: true,
    data: {
      ok: false,
      conflict: true,
      retryable: true,
      message: 'Permintaan yang sama sedang diproses. Coba lagi.',
    },
  });
  assert.equal(retryable.kind, 'uncertain');
  assert.equal(retryable.status, 409);
  assert.ok(retryable.message.includes(DRAFT_UNCERTAIN_MESSAGE));
  assert.ok(retryable.message.includes('Permintaan yang sama sedang diproses. Coba lagi.'));

  const definite = classifyDraftOutcome({
    status: 409,
    ok: false,
    parsed: true,
    data: { ok: false, conflict: true, message: 'operation_id sudah dipakai untuk operasi lain.' },
  });
  assert.equal(definite.kind, 'definite');
  assert.equal(definite.serverMessage, 'operation_id sudah dipakai untuk operasi lain.');
});

test('missing: id dipertahankan selama katalog belum dimuat; versi hanya bila teks server sama dengan tersimpan', () => {
  assert.deepEqual(idsAfterMissing(false, ['a', 'b'], []), ['a', 'b']);
  assert.deepEqual(idsAfterMissing(false, ['a', 'b'], ['a']), ['a', 'b']);
  assert.deepEqual(idsAfterMissing(true, ['a', 'b', 'x'], ['a', 'b']), ['a', 'b']);
  assert.deepEqual(idsAfterMissing(true, ['a'], []), []);

  assert.equal(missingDraftVersion({ feedback_dosen: 'manual', draft_version: 3 }, 'manual'), 3);
  assert.equal(missingDraftVersion({ feedback_dosen: 'manual', draft_version: '4' }, 'manual'), 4);
  assert.equal(missingDraftVersion({ feedback_dosen: 'tab lain', draft_version: 3 }, 'manual'), null);
  assert.equal(missingDraftVersion({ feedback_dosen: 'manual' }, 'manual'), null);
  assert.equal(missingDraftVersion(null, 'manual'), null);
  assert.equal(missingDraftVersion({ feedback_dosen: 'manual', draft_version: 3 }, ''), null);
});

test('pemilih umpan balik: kunci pilihan, tombol Coba lagi, operasi tertunda sebelum fetch', () => {
  assert.match(picker, /createOperationId/);
  assert.match(picker, /classifyDraftOutcome/);
  assert.match(picker, /operation_id/);
  assert.match(picker, /Coba lagi/);
  assert.match(picker, /data-picker-add/);
  assert.match(picker, /data-picker-error/);
  assert.match(picker, /DRAFT_UNCERTAIN_MESSAGE|Belum pasti tersimpan/);
});
