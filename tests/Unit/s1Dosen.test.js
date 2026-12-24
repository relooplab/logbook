import assert from 'node:assert/strict';
import test from 'node:test';

import {
  ANNOTATION_SAVED_NOTICE,
  ANNOTATION_SAVED_NOTE_ONLY_NOTICE,
  NOTE_ONLY_LABEL,
  NOTE_REQUEST_LABEL,
  GREEN_REVISI_GENERAL_HINT,
  PROJECTION_RELOAD_MESSAGE,
  annotationNoteState,
  approveConfirmationState,
  approveStartPlan,
  clearSavedAnnotationNoticeAfterResolve,
  clearSavedAnnotationNoticeFor,
  markSavedAnnotationNotice,
  noteRequestsFrom,
  noteStatePayload,
  requestCountFrom,
  revisionRequestItems,
  revisiDialogModel,
  savedAnnotationNoticeHeading,
  shouldClearNewPointAfterSave,
} from '../../resources/js/review/noteRequests.js';

const entrySubmitted = { id: 10, status: 'submitted' };
const viewerId = 7;

test('label keadaan catatan dan pemberitahuan anotasi tersimpan sesuai spesifikasi', () => {
  assert.equal(ANNOTATION_SAVED_NOTICE, 'Catatan tersimpan dan masuk permintaan revisi.');
  assert.equal(NOTE_REQUEST_LABEL, 'Masuk permintaan revisi');
  assert.equal(NOTE_ONLY_LABEL, 'Catatan saja');
});

test('keadaan kartu catatan dosen mengikuti proyeksi server dan hanya untuk pemilik saat bisa direview', () => {
  const note = { id: 21, isDosen: true, userId: viewerId, comment: 'Perbaiki tabel.' };
  const review = { note_requests: [{ comment_id: 21, page_number: 3, text: 'Perbaiki tabel.' }] };

  const request = annotationNoteState(note, {
    review, points: [], viewerId, entry: entrySubmitted, canReview: true,
  });
  assert.equal(request.state, 'request');
  assert.equal(request.label, NOTE_REQUEST_LABEL);
  assert.equal(request.targetState, 'note');
  assert.equal(request.targetLabel, NOTE_ONLY_LABEL);
  assert.equal(request.inNoteRequests, true);

  const otherViewer = annotationNoteState(note, {
    review, points: [], viewerId: 99, entry: entrySubmitted, canReview: true,
  });
  assert.equal(otherViewer, null);

  const studentNote = annotationNoteState({ ...note, isDosen: false }, {
    review, points: [], viewerId, entry: entrySubmitted, canReview: true,
  });
  assert.equal(studentNote, null);

  const closedEntry = annotationNoteState(note, {
    review, points: [], viewerId, entry: { id: 10, status: 'approved' }, canReview: true,
  });
  assert.equal(closedEntry, null);

  const nonReviewer = annotationNoteState(note, {
    review, points: [], viewerId, entry: entrySubmitted, canReview: false,
  });
  assert.equal(nonReviewer, null);
});

test('penilaian perlu_perbaikan membuat catatan masuk permintaan; catatan saja tidak', () => {
  const note = { id: 22, isDosen: true, userId: viewerId, comment: 'Tambahkan sumber.' };
  const pointsNeed = [{
    point_id: 5,
    source_comment_id: 22,
    legacy: false,
    own_assessment: { decision: 'perlu_perbaikan', source_comment_id: 22 },
  }];
  const stateNeed = annotationNoteState(note, {
    review: { note_requests: [] }, points: pointsNeed, viewerId, entry: entrySubmitted, canReview: true,
  });
  assert.equal(stateNeed.state, 'request');
  assert.equal(stateNeed.inNoteRequests, false);
  assert.equal(stateNeed.pointId, 5);

  const pointsNote = [{
    point_id: 6,
    source_comment_id: 22,
    legacy: false,
    own_assessment: { decision: 'catatan', source_comment_id: 22 },
  }];
  const stateNote = annotationNoteState(note, {
    review: { note_requests: [] }, points: pointsNote, viewerId, entry: entrySubmitted, canReview: true,
  });
  assert.equal(stateNote.state, 'note');
  assert.equal(stateNote.label, NOTE_ONLY_LABEL);
  assert.equal(stateNote.targetState, 'request');

  // Tanpa penilaian dan tidak di note_requests = Catatan saja.
  const auto = annotationNoteState(note, {
    review: { note_requests: [] }, points: [], viewerId, entry: entrySubmitted, canReview: true,
  });
  assert.equal(auto.state, 'note');
});

test('payload tulis dari kartu: Catatan saja memakai decision catatan dan teks anotasi', () => {
  const note = { id: 31, isDosen: true, userId: viewerId, comment: '  Lengkapi pembahasan.  ' };
  const payload = noteStatePayload(note, 'note', 'tok-1');
  assert.deepEqual(payload, {
    decision: 'catatan',
    note: 'Lengkapi pembahasan.',
    source_comment_id: 31,
    review_token: 'tok-1',
  });

  const requestPayload = noteStatePayload(note, 'request', 'tok-2');
  assert.deepEqual(requestPayload, {
    decision: 'perlu_perbaikan',
    note: 'Lengkapi pembahasan.',
    source_comment_id: 31,
    review_token: 'tok-2',
  });
});

test('request_count dari server dan daftar ringkas catatan halaman + teks', () => {
  const review = {
    request_count: 2,
    note_requests: [
      { comment_id: 41, page_number: 4, text: 'Perbaiki grafik.' },
      { comment_id: 42, page_number: 7, text: 'Tambahkan referensi.' },
    ],
  };
  assert.equal(requestCountFrom(review), 2);
  assert.equal(requestCountFrom({}), 0);
  assert.equal(requestCountFrom({ request_count: '3' }), 3);

  const items = revisionRequestItems(review, [], []);
  assert.deepEqual(items.map((item) => [item.page_number, item.text]), [
    [4, 'Perbaiki grafik.'],
    [7, 'Tambahkan referensi.'],
  ]);
});

test('daftar Minta Revisi memuat penilaian perlu_perbaikan tanpa dobel dan mengabaikan catatan', () => {
  const review = {
    request_count: 3,
    note_requests: [{ comment_id: 51, page_number: 2, text: 'Catatan otomatis.' }],
  };
  const points = [
    {
      point_id: 8,
      source_comment_id: 51,
      legacy: false,
      text: 'Catatan otomatis.',
      page_number: 2,
      own_assessment: { decision: 'perlu_perbaikan', note: 'Instruksi' },
    },
    {
      point_id: 9,
      source_comment_id: 52,
      legacy: false,
      text: 'Catatan terstruktur.',
      page_number: 5,
      own_assessment: { decision: 'perlu_perbaikan', note: 'Instruksi kedua' },
    },
    {
      point_id: 10,
      source_comment_id: 53,
      legacy: false,
      text: 'Hanya informasi.',
      page_number: 9,
      own_assessment: { decision: 'catatan', note: 'Info' },
    },
  ];
  const annotations = [{ id: 52, comment: 'Teks catatan terbaru.' }];
  const items = revisionRequestItems(review, points, annotations);
  assert.deepEqual(items.map((item) => [item.page_number, item.text]), [
    [2, 'Catatan otomatis.'],
    [5, 'Teks catatan terbaru.'],
  ]);

  const zero = revisiDialogModel({ review: { request_count: 0, note_requests: [] } });
  assert.equal(zero.count, 0);
  assert.equal(zero.zero, true);
  assert.equal(zero.explanation, GREEN_REVISI_GENERAL_HINT);
  assert.match(zero.explanation, /Pesan umum/);
  assert.match(zero.explanation, /satu permintaan/);
});

test('konfirmasi Setujui membaca note_requests milik viewer dan konfirmasi poin sekaligus', () => {
  const model = approveConfirmationState({
    pending: 2,
    pending_point_ids: [5, 6],
    note_requests: [{ comment_id: 71, page_number: 8, text: 'Belum dikirim.' }],
  });
  assert.equal(model.pendingCount, 2);
  assert.deepEqual(model.pendingIds, [5, 6]);
  assert.equal(model.noteCount, 1);
  assert.deepEqual(model.noteRequests, [{ comment_id: 71, page_number: 8, text: 'Belum dikirim.' }]);
  assert.equal(model.requiresPointConfirm, true);
  assert.equal(model.requiresNoteConfirm, true);

  const readyWithNotes = approveConfirmationState({
    pending: 0,
    pending_point_ids: [],
    note_requests: [{ comment_id: 72, page_number: 1, text: 'Hanya catatan.' }],
  });
  assert.equal(readyWithNotes.pendingCount, 0);
  assert.equal(readyWithNotes.requiresPointConfirm, false);
  assert.equal(readyWithNotes.requiresNoteConfirm, true);

  const noNotes = approveConfirmationState({ pending: 0, note_requests: [] });
  assert.equal(noNotes.noteCount, 0);
  assert.equal(noNotes.requiresNoteConfirm, false);
  assert.deepEqual(noteRequestsFrom({ note_requests: null }), []);
});

test('Setujui memakai proyeksi terbaru dan menolak saat muat ulang gagal', () => {
  const failed = approveStartPlan(null);
  assert.equal(failed.ok, false);
  assert.equal(failed.reason, 'reload_failed');
  assert.match(failed.message, /Coba lagi/);
  assert.equal(approveStartPlan({}).ok, false);
  assert.equal(approveStartPlan({ review: null }).ok, false);

  // State lokal lama kosong tidak dipakai: note_requests dari proyeksi baru memaksa dialog.
  const fresh = approveStartPlan({
    review: {
      can_approve: true,
      requires_confirmation: false,
      pending: 0,
      pending_point_ids: [],
      note_requests: [{ comment_id: 81, page_number: 3, text: 'Catatan tab kedua.' }],
    },
  });
  assert.equal(fresh.ok, true);
  assert.equal(fresh.action, 'confirm');
  assert.deepEqual(fresh.pendingIds, []);
  assert.equal(fresh.count, 0);
  assert.equal(fresh.noteRequests.length, 1);
  assert.equal(fresh.noteRequests[0].comment_id, 81);

  const confirmPending = approveStartPlan({
    review: {
      can_approve: false,
      requires_confirmation: true,
      pending: 2,
      pending_point_ids: [4, 5],
      note_requests: [{ comment_id: 82, page_number: 1, text: 'Catatan.' }],
    },
  });
  assert.equal(confirmPending.action, 'confirm');
  assert.deepEqual(confirmPending.pendingIds, [4, 5]);
  assert.equal(confirmPending.count, 2);
  assert.equal(confirmPending.noteRequests.length, 1);

  const blocked = approveStartPlan({
    review: {
      approval_blocked: true,
      blocking_point_ids: [9],
      note_requests: [],
    },
  });
  assert.equal(blocked.action, 'blocked');
  assert.deepEqual(blocked.blockingIds, [9]);

  const ready = approveStartPlan({
    review: { can_approve: true, requires_confirmation: false, note_requests: [] },
  });
  assert.equal(ready.action, 'approve');
  assert.equal(PROJECTION_RELOAD_MESSAGE, 'Ringkasan belum diperbarui; muat ulang halaman untuk memperbarui ringkasan.');
});

test('notice anotasi hanya dibersihkan atau ditandai untuk id yang cocok', () => {
  const notice = { id: 12, text: 'Catatan.' };
  assert.equal(clearSavedAnnotationNoticeFor(null, 12), null);
  assert.equal(clearSavedAnnotationNoticeFor(notice, 12), null);
  assert.equal(clearSavedAnnotationNoticeFor(notice, '12'), null);
  const other = { id: 13, text: 'Lain.' };
  assert.equal(clearSavedAnnotationNoticeFor(notice, 13), notice);
  assert.equal(clearSavedAnnotationNoticeFor(other, 12), other);

  const marked = markSavedAnnotationNotice(notice, 12);
  assert.equal(marked.saved, true);
  assert.equal(marked.text, 'Catatan.');
  assert.notEqual(marked, notice);
  assert.equal(notice.saved, undefined);
  assert.equal(markSavedAnnotationNotice(notice, 13), notice);
  assert.equal(markSavedAnnotationNotice(null, 12), null);
});

test('draf poin hanya dikosongkan bila isi saat ini sama dengan yang dikirim', () => {
  const sent = { decision: 'perlu_perbaikan', note: '  Perbaiki tabel.  ' };
  assert.equal(shouldClearNewPointAfterSave({ decision: 'perlu_perbaikan', note: 'Perbaiki tabel.' }, sent), true);
  assert.equal(shouldClearNewPointAfterSave({ decision: 'perlu_perbaikan', note: 'Perbaiki tabel. Tambah.' }, sent), false);
  assert.equal(shouldClearNewPointAfterSave({ decision: 'catatan', note: 'Perbaiki tabel.' }, sent), false);
  assert.equal(shouldClearNewPointAfterSave(null, sent), false);
});

test('pemberitahuan Catatan saja tersimpan memakai teks baru tanpa aksi kirim ulang', () => {
  assert.equal(ANNOTATION_SAVED_NOTE_ONLY_NOTICE, 'Tersimpan sebagai catatan saja.');
  const notice = { id: 91, text: 'Lengkapi pembahasan.' };
  assert.equal(savedAnnotationNoticeHeading(null), ANNOTATION_SAVED_NOTICE);
  assert.equal(savedAnnotationNoticeHeading(notice), ANNOTATION_SAVED_NOTICE);
  const saved = markSavedAnnotationNotice(notice, 91);
  assert.equal(savedAnnotationNoticeHeading(saved), ANNOTATION_SAVED_NOTE_ONLY_NOTICE);
  assert.equal(saved.saved, true);
  assert.equal(saved.text, 'Lengkapi pembahasan.');
});

test('notice resolve hanya dibersihkan bila penyelesaian terbukti tersimpan', () => {
  const notice = { id: 92, text: 'Catatan.' };
  assert.equal(clearSavedAnnotationNoticeAfterResolve(notice, 92, false), notice);
  assert.equal(clearSavedAnnotationNoticeAfterResolve(notice, 93, false), notice);
  assert.equal(clearSavedAnnotationNoticeAfterResolve(notice, 93, true), notice);
  assert.equal(clearSavedAnnotationNoticeAfterResolve(notice, 92, true), null);
  assert.equal(clearSavedAnnotationNoticeAfterResolve(null, 92, true), null);
});
