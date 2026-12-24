import assert from 'node:assert/strict';
import test from 'node:test';

import * as reviewLogic from '../../resources/js/student/reviewLogic.js';
import { sourceContext } from '../../resources/js/student/sourceContext.js';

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
