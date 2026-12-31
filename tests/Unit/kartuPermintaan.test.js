import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

import {
  requestCardStatus,
  requestCommentSnippet,
  requestCountLabel,
  requestProgress,
  finishButtonState,
  resolveActiveRequest,
} from '../../resources/js/student/requestCards.js';
import * as requestCards from '../../resources/js/student/requestCards.js';
import * as reviewLogic from '../../resources/js/student/reviewLogic.js';

function item(overrides = {}) {
  return {
    requestId: 1,
    text: 'Bandingkan COD dengan baku mutu.',
    answered: false,
    annotationId: null,
    needsAnnotation: false,
    done: false,
    ...overrides,
  };
}

test('status kartu: belum ada tanggapan dan anotasi = Perlu diperbaiki (kuning)', () => {
  const status = requestCardStatus(item());
  assert.equal(status.key, 'todo');
  assert.equal(status.label, 'Perlu diperbaiki');
  assert.equal(status.tone, 'pending');
  assert.equal(status.showNeedsAnnotation, false);
});

test('status kartu: sebagian = Belum lengkap (kuning) + Perlu anotasi bila needsAnnotation', () => {
  const withAnnotationNeeded = requestCardStatus(item({ answered: true, needsAnnotation: true }));
  assert.equal(withAnnotationNeeded.key, 'partial');
  assert.equal(withAnnotationNeeded.label, 'Belum lengkap');
  assert.equal(withAnnotationNeeded.tone, 'pending');
  assert.equal(withAnnotationNeeded.showNeedsAnnotation, true);

  const answeredWithAnnotation = requestCardStatus(item({
    answered: true,
    annotationId: 12,
    needsAnnotation: false,
  }));
  assert.equal(answeredWithAnnotation.key, 'partial');
  assert.equal(answeredWithAnnotation.label, 'Belum lengkap');
  assert.equal(answeredWithAnnotation.showNeedsAnnotation, false);

  const annotationOnly = requestCardStatus(item({ answered: false, annotationId: 12 }));
  assert.equal(annotationOnly.key, 'partial');
  assert.equal(annotationOnly.label, 'Belum lengkap');
});

test('status kartu: lengkap ditentukan item.done = Ditanggapi (hijau)', () => {
  const done = requestCardStatus(item({
    answered: true,
    annotationId: 12,
    needsAnnotation: true,
    done: true,
  }));
  assert.equal(done.key, 'done');
  assert.equal(done.label, 'Ditanggapi');
  assert.equal(done.tone, 'success');
  assert.equal(done.showNeedsAnnotation, false);

  // needsAnnotation/answered tidak menimpa penentu lengkap item.done.
  assert.equal(requestCardStatus(item({ done: true })).label, 'Ditanggapi');
  assert.equal(requestCardStatus(item({ answered: true, annotationId: 12, done: false })).label, 'Belum lengkap');
});

test('pemilihan aktif: pilihan pengguna yang sah dipertahankan', () => {
  const items = [
    item({ requestId: 10, done: true }),
    item({ requestId: 11 }),
    item({ requestId: 12 }),
  ];
  assert.equal(resolveActiveRequest({ items, chosenId: 12 }).requestId, 12);
  assert.equal(resolveActiveRequest({ items, chosenId: '11' }).requestId, 11);
  assert.equal(resolveActiveRequest({ items, chosenId: '10' }).requestId, 10);
});

test('pemilihan aktif: tanpa pilihan sah memilih permintaan pertama yang belum lengkap', () => {
  const items = [
    item({ requestId: 10, done: true }),
    item({ requestId: 11, done: false }),
    item({ requestId: 12, done: false }),
  ];
  assert.equal(resolveActiveRequest({ items }).requestId, 11);
  assert.equal(resolveActiveRequest({ items, chosenId: null }).requestId, 11);
  assert.equal(resolveActiveRequest({ items, chosenId: 'tidak-ada' }).requestId, 11);
});

test('pemulihan pilihan eksplisit: kartu lengkap tetap dipulihkan bila masih ada', () => {
  const restoredActiveRequestId = requestCards.restoredActiveRequestId;
  assert.equal(typeof restoredActiveRequestId, 'function');
  const items = [
    item({ requestId: 10, done: true }),
    item({ requestId: 11, done: false }),
  ];
  assert.equal(restoredActiveRequestId({ items, storedId: 10 }), 10);
  assert.equal(restoredActiveRequestId({ items, storedId: '11' }), 11);
  assert.equal(restoredActiveRequestId({ items, storedId: 99 }), null);
  assert.equal(restoredActiveRequestId({ items, storedId: null }), null);
  assert.equal(restoredActiveRequestId({ items: [], storedId: 10 }), null);
});

test('pemilihan aktif: semua lengkap memilih yang pertama; daftar kosong null', () => {
  const allDone = [
    item({ requestId: 21, done: true }),
    item({ requestId: 22, done: true }),
  ];
  assert.equal(resolveActiveRequest({ items: allDone }).requestId, 21);
  assert.equal(resolveActiveRequest({ items: allDone, chosenId: 99 }).requestId, 21);
  assert.equal(resolveActiveRequest({ items: [] }), null);
  assert.equal(resolveActiveRequest(), null);
  assert.equal(resolveActiveRequest({ items: null, chosenId: 1 }), null);
});

test('pemilihan aktif tidak mengubah daftar masukan', () => {
  const items = [item({ requestId: 1, done: true }), item({ requestId: 2, done: false })];
  const snapshot = JSON.stringify(items);
  resolveActiveRequest({ items, chosenId: 1 });
  assert.equal(JSON.stringify(items), snapshot);
});

test('progres kaki menghitung ditanggapi dari item.done, termasuk permintaan lama', () => {
  const items = [
    item({ requestId: 1, done: true }),
    item({ requestId: 2, done: false }),
  ];
  const progress = requestProgress({ items });
  assert.deepEqual(progress, { answered: 1, total: 2, allDone: false });
  assert.equal(requestCountLabel(progress), '1 dari 2 permintaan ditanggapi');

  assert.deepEqual(
    requestProgress({ items: [item({ requestId: 1, done: true })] }),
    { answered: 1, total: 1, allDone: true },
  );
  assert.equal(
    requestCountLabel(requestProgress({ items: [], legacy: true, legacyDone: false })),
    '0 dari 1 permintaan ditanggapi',
  );
  assert.equal(
    requestCountLabel(requestProgress({ items: [], legacy: true, legacyDone: true })),
    '1 dari 1 permintaan ditanggapi',
  );
  assert.equal(requestCountLabel(requestProgress({ items: [] })), '0 dari 0 permintaan ditanggapi');
});

test('potongan komentar satu baris, dipotong dengan elipsis bila panjang', () => {
  assert.equal(requestCommentSnippet('  Baris satu\n  baris dua  '), 'Baris satu baris dua');
  assert.equal(
    requestCommentSnippet('Bandingkan COD dengan baku mutu.'),
    'Bandingkan COD dengan baku mutu.',
  );
  const long = 'a'.repeat(120);
  const snippet = requestCommentSnippet(long, 20);
  assert.equal(snippet.length <= 20, true);
  assert.equal(snippet.endsWith('…'), true);
  assert.equal(requestCommentSnippet(null), '');
  assert.equal(requestCommentSnippet('   '), '');
});

test('isi kotak PDF yang tidak kosong selalu menang atas teks kartu', () => {
  const { annotationContentText } = reviewLogic;
  assert.equal(typeof annotationContentText, 'function');

  const fromBox = annotationContentText({
    targetRequest: { requestId: 7 },
    draft: { reason: 'Teks kartu.' },
    commentText: '  Teks kotak PDF.  ',
  });
  assert.deepEqual(fromBox, { ok: true, reason: 'Teks kotak PDF.', text: 'Teks kotak PDF.' });

  // Kotak dikosongkan: kembali memakai teks kartu.
  const fromCard = annotationContentText({
    targetRequest: { requestId: 7 },
    draft: { reason: 'Teks kartu.' },
    commentText: '   ',
  });
  assert.deepEqual(fromCard, { ok: true, reason: 'Teks kartu.', text: 'Teks kartu.' });

  const empty = annotationContentText({
    targetRequest: { requestId: 7 },
    draft: { reason: '' },
    commentText: '',
  });
  assert.equal(empty.ok, false);

  // Tanpa permintaan yang dituju, teks kotak dipertahankan apa adanya.
  assert.deepEqual(
    annotationContentText({ commentText: '  bebas  ' }),
    { ok: true, reason: null, text: '  bebas  ' },
  );
});

test('draf kartu terkini dibaca saat simpan, bukan closure seleksi', () => {
  const resolveLiveResponseDraft = reviewLogic.resolveLiveResponseDraft;
  assert.equal(typeof resolveLiveResponseDraft, 'function');
  const target = item({ requestId: 7 });
  const responses = { 7: { reason: 'Versi ketiga dari kartu.' } };
  const live = resolveLiveResponseDraft({ targetRequest: target, draftResponses: responses });
  assert.equal(live.draft.reason, 'Versi ketiga dari kartu.');
  assert.equal(live.sentDraftText, 'Versi ketiga dari kartu.');

  const noDraft = resolveLiveResponseDraft({
    targetRequest: { ...target, reason: 'Tersimpan.' },
    draftResponses: {},
  });
  assert.equal(noDraft.draft.reason, 'Tersimpan.');
  assert.equal(noDraft.sentDraftText, null);

  assert.deepEqual(
    resolveLiveResponseDraft({ targetRequest: null, draftResponses: responses }),
    { draft: null, sentDraftText: null },
  );
});

test('dua tautan konteks: wrap fallback, satu baris bila cukup, target 44 px', () => {
  const css = readFileSync(new URL('../../resources/css/student-requests.css', import.meta.url), 'utf8')
    .replace(/\/\*[\s\S]*?\*\//g, '');
  const rule = (selector) => {
    const escaped = selector.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const match = css.match(new RegExp(`(?:^|\\})\\s*${escaped}\\s*\\{([^}]*)\\}`));
    return match ? match[1] : '';
  };
  const actions = rule('.sr-actions');
  assert.match(actions, /flex-wrap:\s*wrap/);
  assert.match(actions, /min-width:\s*0/);
  const button = rule('.sr-actions .annotation-text-btn');
  assert.match(button, /min-height:\s*44px/);
  assert.match(button, /white-space:\s*normal/);
  assert.match(button, /max-width:\s*100%/);
});

test('draf kartu yang dipakai saat mengirim dihapus walau beda dari teks tersimpan', () => {
  const { cleanupSentResponseDraft } = reviewLogic;
  assert.equal(typeof cleanupSentResponseDraft, 'function');

  const drafts = { 7: { reason: 'Ketikan kartu.' }, 8: { reason: 'Lain' } };
  assert.deepEqual(
    cleanupSentResponseDraft(drafts, 7, 'Ketikan kartu.'),
    { 8: { reason: 'Lain' } },
  );
  assert.deepEqual(
    cleanupSentResponseDraft({ 7: { reason: '  Ketikan kartu. ' } }, '7', 'Ketikan kartu.'),
    {},
  );

  // Diubah lagi selama penyimpanan: ketikan baru dipertahankan.
  const changed = { 7: { reason: 'Ketikan kartu. tambahan' } };
  assert.equal(cleanupSentResponseDraft(changed, 7, 'Ketikan kartu.'), changed);
  assert.deepEqual(changed, { 7: { reason: 'Ketikan kartu. tambahan' } });

  // Tidak ada draf snapshot: tidak menghapus ketikan baru yang muncul.
  const created = { 7: { reason: 'Baru diketik' } };
  assert.equal(cleanupSentResponseDraft(created, 7, null), created);
  assert.deepEqual(created, { 7: { reason: 'Baru diketik' } });

  // Draf request lain tidak disentuh.
  const other = { 9: { reason: 'Ketikan kartu.' } };
  assert.equal(cleanupSentResponseDraft(other, 7, 'Ketikan kartu.'), other);
});

test('pemilihan permintaan berikutnya setelah simpan: urut daftar lalu dari awal', () => {
  const nextRequestAfterSave = requestCards.nextRequestAfterSave;
  assert.equal(typeof nextRequestAfterSave, 'function');
  const items = [
    item({ requestId: 10, done: true }),
    item({ requestId: 11, done: false }),
    item({ requestId: 12, done: false }),
  ];
  assert.equal(nextRequestAfterSave({ items, savedId: 11 }), 12);
  assert.equal(nextRequestAfterSave({ items, savedId: 12 }), 11);

  // Item tersimpan dianggap lengkap walau daftar masih menandai belum.
  const stale = [
    item({ requestId: 21, done: false }),
    item({ requestId: 22, done: false }),
  ];
  assert.equal(nextRequestAfterSave({ items: stale, savedId: 22 }), 21);

  // Semua lengkap: tetap di yang baru disimpan.
  const allDone = [
    item({ requestId: 31, done: true }),
    item({ requestId: 32, done: true }),
  ];
  assert.equal(nextRequestAfterSave({ items: allDone, savedId: 31 }), 31);
  assert.equal(nextRequestAfterSave({ items: allDone, savedId: '32' }), 32);

  assert.equal(nextRequestAfterSave({ items: [], savedId: 44 }), 44);
  assert.equal(nextRequestAfterSave({ items: [], savedId: null }), null);

  // Tidak mengubah daftar masukan.
  const snapshot = JSON.stringify(items);
  nextRequestAfterSave({ items, savedId: 11 });
  assert.equal(JSON.stringify(items), snapshot);
});

test('target baris relink terikat identitas permintaan dan tidak dipakai permintaan lain', async () => {
  const { createRowTarget, rowIdForRequestTarget } = await import('../../resources/js/student/relinkRow.js');
  const target = createRowTarget('r-a', { row_id: 'r-a', review_request_id: 11 }, 5);
  assert.equal(target.rowId, 'r-a');
  assert.equal(target.requestId, '11');
  assert.equal(target.token, 5);
  assert.equal(rowIdForRequestTarget(target, { requestId: 11 }), 'r-a');
  assert.equal(rowIdForRequestTarget(target, { requestId: '11' }), 'r-a');
  assert.equal(rowIdForRequestTarget(target, { requestId: 12 }), null);
  // Tanpa jalur permintaan (tab Catatan), relink tetap dipakai.
  assert.equal(rowIdForRequestTarget(target, null), 'r-a');

  // Baris biasa tanpa permintaan tidak boleh menempel bila pengguna memilih permintaan.
  const common = createRowTarget('r-b', { row_id: 'r-b' }, 6);
  assert.equal(common.requestId, null);
  assert.equal(rowIdForRequestTarget(common, { requestId: 11 }), null);
  assert.equal(rowIdForRequestTarget(createRowTarget('', {}, 1), { requestId: 1 }), null);
  assert.equal(createRowTarget(null, {}, 1), null);
});

test('pembersihan target memakai identitas percobaan, pilihan lebih baru tidak dihapus', async () => {
  const { consumedTargetPlan } = await import('../../resources/js/student/relinkRow.js');
  const identity = { rowToken: 7, requestToken: 8, requestId: 11 };
  assert.deepEqual(consumedTargetPlan({
    identity,
    currentRowTarget: { rowId: 'r-a', token: 7 },
    currentRequestToken: 8,
    currentRequest: { requestId: 11 },
  }), { clearRow: true, clearRequest: true });

  // Pengguna memilih target lain saat operasi lama berjalan.
  assert.deepEqual(consumedTargetPlan({
    identity,
    currentRowTarget: { rowId: 'r-b', token: 9 },
    currentRequestToken: 10,
    currentRequest: { requestId: 12 },
  }), { clearRow: false, clearRequest: false });

  // Hanya baris yang belum punya target atau sudah dihapus.
  assert.deepEqual(consumedTargetPlan({
    identity,
    currentRowTarget: null,
    currentRequestToken: 8,
    currentRequest: { requestId: 11 },
  }), { clearRow: false, clearRequest: true });
  assert.deepEqual(consumedTargetPlan({ identity }), { clearRow: false, clearRequest: false });
  assert.deepEqual(consumedTargetPlan(), { clearRow: false, clearRequest: false });
});

test('status muat ulang terpisah dan tidak menghapus galat aksi lain', async () => {
  const state = await import('../../resources/js/student/saveState.js');
  assert.equal(typeof state.createReloadState, 'function');
  assert.equal(typeof state.reloadReducer, 'function');
  assert.equal(typeof state.reloadSuccessPlan, 'function');

  let r = state.createReloadState();
  r = state.reloadReducer(r, { type: 'RELOAD_START' });
  assert.equal(r.status, 'loading');
  r = state.reloadReducer(r, { type: 'RELOAD_FAIL', error: 'Gagal memuat.' });
  assert.equal(r.status, 'error');
  assert.equal(r.error, 'Gagal memuat.');
  r = state.reloadReducer(r, { type: 'RELOAD_START' });
  assert.equal(r.status, 'loading');
  assert.equal(r.error, null);
  r = state.reloadReducer(r, { type: 'RELOAD_OK' });
  assert.equal(r.status, 'idle');
  assert.equal(r.error, null);

  // Konflik A selesai bila tak ada perubahan; galat B tetap milik aksi B.
  assert.deepEqual(state.reloadSuccessPlan({ saveState: { status: 'conflict' }, conflictSeq: 3, startedConflictSeq: 3 }), {
    clearConflictBanner: true,
    clearSaveConflict: true,
  });
  assert.deepEqual(state.reloadSuccessPlan({ saveState: { status: 'error' }, conflictSeq: 3, startedConflictSeq: 3 }), {
    clearConflictBanner: true,
    clearSaveConflict: false,
  });
  // Konflik baru/aksi lain muncul selama fetch: jangan ditimpa.
  assert.deepEqual(state.reloadSuccessPlan({ saveState: { status: 'conflict' }, conflictSeq: 4, startedConflictSeq: 3 }), {
    clearConflictBanner: false,
    clearSaveConflict: false,
  });
  assert.deepEqual(state.reloadSuccessPlan({ saveState: null }), {
    clearConflictBanner: true,
    clearSaveConflict: false,
  });
});

test('finishButtonState emas bila belum semua ditanggapi, hijau bila semua selesai', () => {
  assert.equal(finishButtonState({ answered: 0, total: 2, allDone: false }), 'pending');
  assert.equal(finishButtonState({ answered: 1, total: 2, allDone: false }), 'pending');
  assert.equal(finishButtonState({ answered: 2, total: 2, allDone: true }), 'done');
  assert.equal(finishButtonState({ answered: 0, total: 0, allDone: false }), 'done');
});
