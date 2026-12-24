import assert from 'node:assert/strict';
import test from 'node:test';

import * as reviewLogic from '../../resources/js/student/reviewLogic.js';
import { sourceContext } from '../../resources/js/student/sourceContext.js';
import { reconcileRowSaveOutcome } from '../../resources/js/student/noteReconcile.js';

function doneRevisionProjection(overrides = {}) {
  return {
    entry: { content_version: 2, file_version: 1 },
    summary: { mode: 'revision', required: 1, answered: 1, claims_sudah: 1 },
    points: [
      {
        point_id: 10,
        text: 'Perbaiki tabel',
        requests: [
          {
            id: 100,
            point_id: 10,
            text: 'Perbaiki tabel',
            required: true,
            source_entry_id: 5,
            source_file_version: 1,
            source_link_valid: true,
            page_number: 12,
          },
        ],
        responses: [
          {
            review_request_id: 100,
            point_id: 10,
            status: 'Sudah',
            reason: 'Tabel sudah diperbaiki',
            valid: true,
            annotation_id: 21,
          },
        ],
      },
    ],
    ...overrides,
  };
}

test('status baris revisi hanya Sudah, Sebagian, atau Belum yang dianggap terpilih', () => {
  const { isSubmitStatus, rowsMissingStatus } = reviewLogic;
  assert.equal(typeof isSubmitStatus, 'function');
  assert.equal(isSubmitStatus('Sudah'), true);
  assert.equal(isSubmitStatus('Sebagian'), true);
  assert.equal(isSubmitStatus('Belum'), true);
  assert.equal(isSubmitStatus('Draf'), false);
  assert.equal(isSubmitStatus(null), false);
  assert.equal(isSubmitStatus(''), false);

  assert.equal(typeof rowsMissingStatus, 'function');
  const rows = [
    { row_id: 'a', status: null },
    { row_id: 'b', status: 'Draf' },
    { row_id: 'c', status: 'Sebagian' },
    { row_id: 'd', status: 'Belum' },
    { row_id: 'e', status: 'Sudah' },
  ];
  assert.deepEqual(rowsMissingStatus(rows).map((row) => row.row_id), ['a', 'b']);
  assert.deepEqual(rowsMissingStatus(null), []);
});

test('gerbang kirim menahan baris tanpa status dengan pesan yang bisa ditindak', () => {
  const p = doneRevisionProjection();
  assert.equal(typeof reviewLogic.submitGate, 'function');
  const rows = [
    { row_id: 'r1', status: 'Sudah', anotasi_comment_id: 21 },
    { row_id: 'r2', status: null, anotasi_comment_id: 42 },
    { row_id: 'r3', status: 'Draf', anotasi_comment_id: 43 },
  ];
  const blocked = reviewLogic.submitGate({
    mode: 'revision',
    projection: p,
    rows,
    hasFile: true,
    saveStatus: 'saved',
  });
  assert.equal(blocked.ok, false);
  const reason = blocked.reasons.find((r) => r.message.includes('2 tanggapan belum diberi status'));
  assert.ok(reason, JSON.stringify(blocked.reasons));
  assert.deepEqual(reason.rowIds, ['r2', 'r3']);
  assert.equal(reason.firstRowId, 'r2');
  assert.equal(reason.firstAnnotationId, 42);
  assert.equal(reason.linkSection, 'workspace-cards');

  const passed = reviewLogic.submitGate({
    mode: 'revision',
    projection: p,
    rows: [{ row_id: 'r1', status: 'Sudah', anotasi_comment_id: 21 }],
    hasFile: true,
    saveStatus: 'saved',
  });
  assert.equal(passed.ok, true);

  // Baris dari proyeksi juga dihitung bila rows tidak dikirim terpisah.
  const fromProjection = reviewLogic.submitGate({
    mode: 'revision',
    projection: { ...p, rows: [{ row_id: 'px', status: null }] },
    hasFile: true,
    saveStatus: 'saved',
  });
  assert.equal(fromProjection.ok, false);
  assert.ok(fromProjection.reasons.some((r) => r.message === '1 tanggapan belum diberi status'));
});

test('kontrol status kartu hanya untuk anotasi mahasiswa tak terikat permintaan di revisi yang dapat diedit', () => {
  const { canSetCardStatus } = reviewLogic;
  assert.equal(typeof canSetCardStatus, 'function');
  const annotation = { id: 5, userId: 10, isDosen: false, hasAnnotation: true };
  const row = { row_id: 'r1', review_request_id: null, status: 'Draf' };

  assert.equal(canSetCardStatus({ mode: 'revision', canEdit: true, annotation, row }), true);
  assert.equal(canSetCardStatus({ mode: 'logbook', canEdit: true, annotation, row }), false);
  assert.equal(canSetCardStatus({ mode: 'revision', canEdit: false, annotation, row }), false);
  assert.equal(canSetCardStatus({
    mode: 'revision',
    canEdit: true,
    annotation: { ...annotation, isDosen: true },
    row,
  }), false);
  assert.equal(canSetCardStatus({
    mode: 'revision',
    canEdit: true,
    annotation,
    row: { ...row, review_request_id: 7 },
  }), false);
  assert.equal(canSetCardStatus({
    mode: 'revision',
    canEdit: true,
    annotation,
    row: { ...row, row_id: '' },
  }), false);
  assert.equal(canSetCardStatus({
    mode: 'revision',
    canEdit: true,
    annotation: { ...annotation, hasAnnotation: false },
    row,
  }), false);
});

test('ubah status baris hanya mengubah baris target tanpa memutasi daftar lama', () => {
  const { updateRowStatus } = reviewLogic;
  assert.equal(typeof updateRowStatus, 'function');
  const rows = [
    { row_id: 'r1', status: 'Draf', perbaikan: 'Satu' },
    { row_id: 'r2', status: 'Draf', perbaikan: 'Dua' },
  ];
  const next = updateRowStatus(rows, 'r1', 'Sudah');
  assert.equal(next[0].status, 'Sudah');
  assert.equal(next[0].perbaikan, 'Satu');
  assert.equal(next[1], rows[1]);
  assert.equal(rows[0].status, 'Draf');
});

test('permintaan pesan umum berlabel Pesan umum dosen dan tidak memakai teks bukti lama', () => {
  const p = doneRevisionProjection();
  p.points[0].requests[0].is_general = true;
  p.points[0].requests[0].source_link_valid = false;
  p.points[0].requests[0].source_comment_id = null;
  const item = reviewLogic.revisionItems(p)[0];
  assert.equal(item.isGeneral, true);
  assert.equal(typeof reviewLogic.requestContextLabel, 'function');
  assert.equal(reviewLogic.requestContextLabel(item), 'Pesan umum dosen');
  assert.ok(!reviewLogic.requestContextLabel(item).includes('Bukti lama tidak tersedia'));

  const ctx = sourceContext({ entry: {}, documents: [] }, item);
  assert.ok(!String(ctx.reason || '').includes('Bukti lama tidak tersedia'));
  assert.match(String(ctx.reason || ''), /Pesan umum dosen/i);

  // Field tidak ada: perilaku lama tetap menampilkan bukti lama tidak tersedia.
  const legacy = doneRevisionProjection();
  legacy.points[0].requests[0].source_link_valid = false;
  delete legacy.points[0].requests[0].is_general;
  const oldItem = reviewLogic.revisionItems(legacy)[0];
  assert.equal(oldItem.isGeneral, false);
  assert.match(reviewLogic.requestContextLabel(oldItem), /Bukti lama tidak tersedia/);
  const oldCtx = sourceContext({ entry: {}, documents: [] }, oldItem);
  assert.match(String(oldCtx.reason || ''), /Bukti lama tidak tersedia/);
});

test('baris lama tanpa row_id tetap bisa diberi status lewat anotasi_comment_id', () => {
  const { canSetCardStatus, rowsMissingStatus, updateRowStatus, submitGate, rowMatches } = reviewLogic;
  assert.equal(typeof rowMatches, 'function');
  const annotation = { id: 5, userId: 10, isDosen: false, hasAnnotation: true };
  const legacy = { row_id: null, anotasi_comment_id: 42, review_request_id: null, status: null };

  assert.equal(canSetCardStatus({ mode: 'revision', canEdit: true, annotation, row: legacy }), true);
  assert.deepEqual(rowsMissingStatus([legacy]), [legacy]);

  const rows = [
    { row_id: null, anotasi_comment_id: 41, status: null, perbaikan: 'Satu' },
    { row_id: null, anotasi_comment_id: 42, status: null, perbaikan: 'Dua' },
    { row_id: 'r3', anotasi_comment_id: 43, status: 'Draf', perbaikan: 'Tiga' },
  ];
  assert.equal(rowMatches(rows[1], legacy), true);
  assert.equal(rowMatches(rows[0], legacy), false);

  const next = updateRowStatus(rows, legacy, 'Sudah');
  assert.equal(next[0], rows[0]);
  assert.equal(next[1].status, 'Sudah');
  assert.equal(next[1].perbaikan, 'Dua');
  assert.equal(next[2], rows[2]);
  assert.equal(rows[1].status, null);

  const byRef = updateRowStatus(rows, { row_id: null, anotasi_comment_id: 41 }, 'Sebagian');
  assert.equal(byRef[0].status, 'Sebagian');
  assert.equal(byRef[1], rows[1]);
  assert.equal(byRef[2], rows[2]);

  const blocked = submitGate({
    mode: 'revision',
    projection: doneRevisionProjection(),
    rows: [
      { row_id: null, anotasi_comment_id: 51, status: null },
      { row_id: null, anotasi_comment_id: 52, status: 'Draf' },
    ],
    hasFile: true,
    saveStatus: 'saved',
  });
  assert.equal(blocked.ok, false);
  const reason = blocked.reasons.find((r) => r.message.includes('2 tanggapan belum diberi status'));
  assert.ok(reason, JSON.stringify(blocked.reasons));
  assert.deepEqual(reason.rowIds, []);
  assert.equal(reason.firstRowId, null);
  assert.equal(reason.firstAnnotationId, 51);
});

test('rekonsiliasi mengenali baris lama tanpa row_id setelah server memberinya row_id', () => {
  const expected = {
    row_id: null,
    anotasi_comment_id: 77,
    perbaikan: 'Tanggapan lama',
    status: 'Sudah',
    point_id: null,
    review_request_id: null,
  };
  const saved = [{
    row_id: 'uuid-baru',
    anotasi_comment_id: 77,
    perbaikan: 'Tanggapan lama',
    status: 'Sudah',
    point_id: null,
    review_request_id: null,
  }];
  assert.equal(reconcileRowSaveOutcome(saved, expected), 'saved');
  assert.equal(reconcileRowSaveOutcome([{ ...saved[0], status: 'Belum' }], expected), 'failed');
  assert.equal(reconcileRowSaveOutcome([{ ...saved[0], anotasi_comment_id: 78 }], expected), 'failed');
});

test('kontrol status kartu Catatan muncul untuk baris terikat permintaan yang tidak punya kartu Jawaban', () => {
  const { canSetCardStatus, updateRowStatus } = reviewLogic;
  const annotation = { id: 5, userId: 10, isDosen: false, hasAnnotation: true };
  const bound = {
    row_id: 'r1',
    review_request_id: 7,
    point_id: 70,
    anotasi_comment_id: 5,
    status: null,
  };

  assert.equal(canSetCardStatus({
    mode: 'revision',
    canEdit: true,
    annotation,
    row: bound,
    rows: [bound],
    requestCardIds: [100],
  }), true);
  assert.equal(canSetCardStatus({
    mode: 'revision',
    canEdit: true,
    annotation,
    row: bound,
    rows: [bound],
    requestCardIds: [7],
  }), false);

  const next = updateRowStatus([bound], bound, 'Sudah');
  assert.equal(next[0].status, 'Sudah');
  assert.equal(next[0].review_request_id, 7);
  assert.equal(next[0].point_id, 70);
  assert.equal(next[0].row_id, 'r1');
});

test('kontrol status kartu anotasi yatim tidak muncul bila tidak ada baris nyata di rows', () => {
  const { canSetCardStatus } = reviewLogic;
  const annotation = { id: 5, userId: 10, isDosen: false, hasAnnotation: true };
  const realRows = [{ row_id: 'lain', anotasi_comment_id: 9, review_request_id: null, status: null }];
  const synthetic = {
    anotasi_comment_id: 5,
    tautan_valid: true,
    perbaikan: 'Teks catatan',
    status: null,
  };
  assert.equal(canSetCardStatus({
    mode: 'revision',
    canEdit: true,
    annotation,
    row: synthetic,
    rows: realRows,
    requestCardIds: [],
  }), false);

  const legacy = { row_id: null, anotasi_comment_id: 5, review_request_id: null, status: null };
  assert.equal(canSetCardStatus({
    mode: 'revision',
    canEdit: true,
    annotation,
    row: legacy,
    rows: [legacy],
    requestCardIds: [],
  }), true);
});

test('pembentuk payload requiredItems mempertahankan isGeneral dan ringkasan tanggapan', () => {
  const { requiredItemsPayload } = reviewLogic;
  assert.equal(typeof requiredItemsPayload, 'function');
  const p = doneRevisionProjection();
  p.points[0].requests[0].is_general = true;
  const payload = requiredItemsPayload(reviewLogic.revisionItems(p));
  assert.deepEqual(payload, [{
    requestId: 100,
    text: 'Perbaiki tabel',
    isGeneral: true,
    response: {
      status: 'Sudah',
      reason: 'Tabel sudah diperbaiki',
      valid: true,
    },
  }]);

  const unanswered = doneRevisionProjection();
  unanswered.points[0].responses = [];
  delete unanswered.points[0].requests[0].is_general;
  const plain = requiredItemsPayload(reviewLogic.revisionItems(unanswered));
  assert.deepEqual(plain, [{
    requestId: 100,
    text: 'Perbaiki tabel',
    isGeneral: false,
    response: null,
  }]);
});
