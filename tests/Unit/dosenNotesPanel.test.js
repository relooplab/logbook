import assert from 'node:assert/strict';
import test from 'node:test';

import {
  pointSelectionKey,
  annotationSelectionKey,
  activeAnnotationIdFor,
  encodeStoredSelection,
  decodeStoredSelection,
  mergeActiveHighlights,
} from '../../resources/js/review/notesModel.js';
import {
  isUncertainNoteError,
  replyTextSnapshot,
  replyPersistedAfterReload,
  resolutionStatusOf,
  requestedResolutionStatus,
  resolvePersistedAfterReload,
  annotationGoneAfterReload,
  noteFailureMessage,
  createCommentsSequence,
} from '../../resources/js/review/noteReconcile.js';

test('kunci pilihan poin: point_id untuk poin terstruktur, id anotasi untuk poin lama', () => {
  assert.equal(pointSelectionKey({ point_id: 12, legacy: false }), 'p:12');
  assert.equal(annotationSelectionKey(9), 'a:9');
  assert.equal(pointSelectionKey({
    point_id: null,
    legacy: true,
    responses: [{ annotation_id: 7 }],
  }), 'a:7');
  assert.equal(pointSelectionKey({
    point_id: null,
    legacy: true,
    source_comment_id: 8,
    responses: [],
  }), 'a:8');
  // Stabil untuk data lama tanpa id.
  const legacy = { point_id: null, legacy: true, origin_entry_id: 3, text: 'Catatan lama', responses: [] };
  assert.equal(pointSelectionKey(legacy), pointSelectionKey(legacy));
});

test('ingatan pilihan: format lama angka tetap terbaca dan data rusak tidak melempar galat', () => {
  const points = [{ point_id: 12, legacy: false }, { point_id: null, legacy: true, responses: [{ annotation_id: 7 }] }];
  const annotations = [{ id: 7 }, { id: 9 }];
  assert.equal(encodeStoredSelection('p:12'), '12');
  assert.equal(encodeStoredSelection('a:7'), 'a:7');
  assert.equal(decodeStoredSelection('12', points, annotations), 'p:12');
  assert.equal(decodeStoredSelection('a:9', points, annotations), 'a:9');
  assert.equal(decodeStoredSelection('999', points, annotations), null);
  assert.equal(decodeStoredSelection('rusak', points, annotations), null);
  assert.equal(decodeStoredSelection(null, points, annotations), null);
  assert.equal(decodeStoredSelection('', points, annotations), null);
});

test('sorotan aktif menggabungkan catatan dan poin tanpa dobel serta mempertahankan status poin', () => {
  const annotations = [
    { id: 5, page: 2, x1: 0.1, y1: 0.2, x2: 0.3, y2: 0.4, comment: 'Catatan dosen', resolutionStatus: 'open' },
    { id: 6, page: 3, x1: 0.2, y1: 0.3, x2: 0.4, y2: 0.5, comment: 'Catatan mahasiswa', resolutionStatus: 'addressed' },
  ];
  const points = [
    { point_id: 3, source_comment_id: 5, legacy: false, verification: 'blocked' },
    { point_id: 4, source_comment_id: null, legacy: false, verification: 'accepted' },
  ];
  const descriptors = [
    { id: 'req-1-0', source: 'request', page: 2, location: { x1: 0.1, y1: 0.2, x2: 0.3, y2: 0.4 }, text: 'Catatan dosen', pointId: 3, pointKey: 'p:3', sourceCommentId: 5 },
    { id: 'pt-4-8', source: 'origin', page: 4, location: { x1: 0.2, y1: 0.2, x2: 0.3, y2: 0.3 }, text: 'Poin tanpa komentar', pointId: 4, pointKey: 'p:4', sourceCommentId: null },
  ];
  const merged = mergeActiveHighlights({ annotations, pointDescriptors: descriptors, points });
  const forComment5 = merged.filter((h) => h.annotationId === 5);
  assert.equal(forComment5.length, 1);
  assert.equal(forComment5[0].id, 'ann-5');
  assert.equal(forComment5[0].pointStatus, 'blocked');
  assert.equal(forComment5[0].selectionKey, 'p:3');
  assert.equal(merged.filter((h) => h.annotationId === 6).length, 1);
  assert.equal(merged.filter((h) => h.source === 'origin' && h.pointKey === 'p:4').length, 1);
  assert.equal(merged.length, 3);
});

test('kartu catatan aktif mengikuti pilihan poin yang tertaut', () => {
  const points = [{ point_id: 3, source_comment_id: 5, legacy: false }];
  assert.equal(activeAnnotationIdFor('p:3', points), 5);
  assert.equal(activeAnnotationIdFor('a:9', points), 9);
  assert.equal(activeAnnotationIdFor(null, points), null);
});

test('galat tidak pasti dibedakan dari penolakan pasti', () => {
  assert.equal(isUncertainNoteError({ networkError: true, res: { ok: false, status: 0 } }), true);
  assert.equal(isUncertainNoteError({ timeout: true, res: { ok: false, status: 0 } }), true);
  assert.equal(isUncertainNoteError({ res: { ok: false, status: 0 } }), true);
  assert.equal(isUncertainNoteError({ res: { ok: false, status: 409 } }), false);
  assert.equal(isUncertainNoteError({ res: { ok: false, status: 422 } }), false);
  assert.equal(isUncertainNoteError({ res: { ok: false, status: 500 } }), false);
  assert.equal(isUncertainNoteError({ res: { ok: true, status: 200 } }), false);
  assert.equal(isUncertainNoteError(null), false);
});

test('balasan baru dikenali dari balasan tambahan berteks sama persis', () => {
  const existing = { id: 3, replies: [{ id: 11, body: 'Sudah sama.' }] };
  const baseline = replyTextSnapshot(existing, 'Sudah sama.');
  assert.deepEqual(baseline, { count: 1, ids: ['11'] });
  assert.equal(replyPersistedAfterReload(existing, 'Sudah sama.', baseline), false);
  assert.equal(replyPersistedAfterReload(
    { id: 3, replies: [{ id: 11, body: 'Sudah sama.' }, { id: 12, body: 'Sudah sama.' }] },
    'Sudah sama.',
    baseline,
  ), true);
  assert.equal(replyPersistedAfterReload(
    { id: 3, replies: [{ id: 11, body: 'Sudah sama.' }, { id: 13, body: 'Teks lain.' }] },
    'Sudah sama.',
    baseline,
  ), false);
  assert.equal(replyPersistedAfterReload(
    { id: 3, replies: [{ id: 12, body: 'Sudah sama.' }] },
    'Sudah sama.',
    baseline,
  ), true);
  const emptyBaseline = replyTextSnapshot({ id: 3, replies: [] }, 'Baru.');
  assert.deepEqual(emptyBaseline, { count: 0, ids: [] });
  assert.equal(replyPersistedAfterReload(
    { id: 3, replies: [{ id: 20, body: 'Baru.' }] },
    'Baru.',
    emptyBaseline,
  ), true);
  assert.equal(replyPersistedAfterReload({ id: 3, replies: [] }, 'Baru.', emptyBaseline), false);
  assert.equal(replyPersistedAfterReload(null, 'Baru.', emptyBaseline), false);
});

test('status selesai dianggap berhasil hanya bila berubah ke arah yang diminta', () => {
  assert.equal(resolutionStatusOf({ resolutionStatus: 'addressed' }), 'addressed');
  assert.equal(resolutionStatusOf({ resolution_status: 'resolved' }), 'resolved');
  assert.equal(resolutionStatusOf({ is_resolved: true }), 'resolved');
  assert.equal(resolutionStatusOf({}), 'open');
  assert.equal(resolutionStatusOf(null), null);
  assert.equal(requestedResolutionStatus('open'), 'resolved');
  assert.equal(requestedResolutionStatus('addressed'), 'resolved');
  assert.equal(requestedResolutionStatus('resolved'), 'open');
  assert.equal(resolvePersistedAfterReload({ resolutionStatus: 'resolved' }, 'open'), true);
  assert.equal(resolvePersistedAfterReload({ resolutionStatus: 'resolved' }, 'addressed'), true);
  assert.equal(resolvePersistedAfterReload({ resolutionStatus: 'open' }, 'resolved'), true);
  assert.equal(resolvePersistedAfterReload({ resolutionStatus: 'open' }, 'open'), false);
  assert.equal(resolvePersistedAfterReload({ resolutionStatus: 'addressed' }, 'open'), false);
  assert.equal(resolvePersistedAfterReload({ resolutionStatus: 'resolved' }, 'resolved'), false);
  assert.equal(resolvePersistedAfterReload(null, 'open'), false);
});

test('hapus berhasil hanya bila data terbaru tidak lagi memuat catatan', () => {
  assert.equal(annotationGoneAfterReload([{ id: 2 }, { id: 7 }], 2), false);
  assert.equal(annotationGoneAfterReload([{ id: 2 }, { id: 7 }], 9), true);
  assert.equal(annotationGoneAfterReload([{ id: 2 }, { id: 7 }], 7), false);
  assert.equal(annotationGoneAfterReload([], 2), true);
  assert.equal(annotationGoneAfterReload(null, 2), false);
  assert.equal(annotationGoneAfterReload(undefined, 2), false);
});

test('pesan galat rekonsiliasi tetap jelas saat pemuatan ulang gagal', () => {
  assert.equal(noteFailureMessage('Jaringan gagal — periksa koneksi.', false), 'Jaringan gagal — periksa koneksi.');
  assert.equal(noteFailureMessage('', false), 'Jaringan gagal — periksa koneksi lalu coba lagi.');
  const failedReload = noteFailureMessage('Jaringan gagal — periksa koneksi.', true);
  assert.match(failedReload, /Jaringan gagal/);
  assert.match(failedReload, /gagal dimuat/i);
});

test('balasan berteks sama dari pengguna lain tidak dianggap tersimpan', () => {
  const before = { id: 3, replies: [] };
  const baseline = replyTextSnapshot(before, 'Siap, saya perbaiki.', 10);
  assert.deepEqual(baseline, { count: 0, ids: [] });
  const afterOther = { id: 3, replies: [{ id: 41, user_id: 11, body: 'Siap, saya perbaiki.' }] };
  assert.deepEqual(replyTextSnapshot(afterOther, 'Siap, saya perbaiki.', 10), { count: 0, ids: [] });
  assert.equal(replyPersistedAfterReload(afterOther, 'Siap, saya perbaiki.', baseline, 10), false);
  const afterOwn = { id: 3, replies: [{ id: 42, user_id: 10, body: 'Siap, saya perbaiki.' }] };
  assert.equal(replyPersistedAfterReload(afterOwn, 'Siap, saya perbaiki.', baseline, 10), true);
});

test('balasan berteks sama milik pengguna yang sudah ada sebelumnya tidak dianggap baru', () => {
  const before = { id: 3, replies: [{ id: 50, user_id: 10, body: 'Sudah sama.' }] };
  const baseline = replyTextSnapshot(before, 'Sudah sama.', 10);
  assert.deepEqual(baseline, { count: 1, ids: ['50'] });
  assert.equal(replyPersistedAfterReload(before, 'Sudah sama.', baseline, 10), false);
  const afterOwn = { id: 3, replies: [{ id: 50, user_id: 10, body: 'Sudah sama.' }, { id: 51, user_id: 10, body: 'Sudah sama.' }] };
  assert.equal(replyPersistedAfterReload(afterOwn, 'Sudah sama.', baseline, 10), true);
  const afterOther = { id: 3, replies: [{ id: 50, user_id: 10, body: 'Sudah sama.' }, { id: 52, user_id: 11, body: 'Sudah sama.' }] };
  assert.equal(replyPersistedAfterReload(afterOther, 'Sudah sama.', baseline, 10), false);
});

test('data balasan tanpa user_id tidak dianggap tersimpan', () => {
  const before = { id: 3, replies: [] };
  const baseline = replyTextSnapshot(before, 'Tanpa pemilik.', 10);
  const after = { id: 3, replies: [{ id: 60, body: 'Tanpa pemilik.' }] };
  assert.deepEqual(replyTextSnapshot(after, 'Tanpa pemilik.', 10), { count: 0, ids: [] });
  assert.equal(replyPersistedAfterReload(after, 'Tanpa pemilik.', baseline, 10), false);
  const afterNullOwner = { id: 3, replies: [{ id: 61, user_id: null, body: 'Tanpa pemilik.' }] };
  assert.equal(replyPersistedAfterReload(afterNullOwner, 'Tanpa pemilik.', baseline, 10), false);
});

test('keputusan Selesai dan Hapus tetap benar walau proyeksi gagal', () => {
  const resolveLoaded = {
    annotations: [{ id: 7, resolutionStatus: 'resolved' }],
    projection: null,
  };
  const resolved = resolveLoaded.annotations.find((a) => Number(a.id) === 7) || null;
  assert.equal(resolvePersistedAfterReload(resolved, 'open'), true);
  const deleteLoaded = {
    annotations: [{ id: 2 }],
    projection: null,
  };
  assert.equal(annotationGoneAfterReload(deleteLoaded.annotations, 9), true);
  assert.equal(annotationGoneAfterReload(deleteLoaded.annotations, 2), false);
});

test('pemuatan lama selesai setelah rekonsiliasi dibuang', () => {
  const sequence = createCommentsSequence();
  const oldLoad = sequence.next();
  const reconcile = sequence.next();
  assert.equal(sequence.isCurrent(oldLoad), false);
  assert.equal(sequence.isCurrent(reconcile), true);
});

test('snapshot rekonsiliasi tidak diterapkan bila pemuatan baru dimulai saat menunggu proyeksi', () => {
  const sequence = createCommentsSequence();
  const reconcile = sequence.next();
  assert.equal(sequence.isCurrent(reconcile), true);
  const newerLoad = sequence.next();
  assert.equal(sequence.isCurrent(reconcile), false);
  assert.equal(sequence.isCurrent(newerLoad), true);
});
