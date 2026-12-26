import assert from 'node:assert/strict';
import test from 'node:test';

import * as reviewLogic from '../../resources/js/student/reviewLogic.js';
import { sourceContext } from '../../resources/js/student/sourceContext.js';
import { reconcileRowSaveOutcome } from '../../resources/js/student/noteReconcile.js';

function doneRevisionProjection(overrides = {}) {
  return {
    entry: { content_version: 2, file_version: 1 },
    summary: { mode: 'revision', required: 1, answered: 1, legacy_request: false, notes_count: 1 },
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

test('baris tanggapan lengkap hanya butuh tautan sah dan teks non-kosong tanpa status', () => {
  const { isRowComplete, rowsIncomplete } = reviewLogic;
  assert.equal(typeof isRowComplete, 'function');
  assert.equal(isRowComplete({ anotasi_comment_id: 1, tautan_valid: true, perbaikan: 'Isi', status: 'Draf' }), true);
  assert.equal(isRowComplete({ anotasi_comment_id: 1, tautan_valid: true, perbaikan: 'Isi', status: null }), true);
  assert.equal(isRowComplete({ anotasi_comment_id: 1, tautan_valid: false, perbaikan: 'Isi', status: 'Sudah' }), false);
  assert.equal(isRowComplete({ anotasi_comment_id: 1, tautan_valid: true, perbaikan: '   ', status: 'Sudah' }), false);
  assert.equal(isRowComplete({ anotasi_comment_id: null, tautan_valid: true, perbaikan: 'Isi' }), false);

  const rows = [
    { row_id: 'a', anotasi_comment_id: 1, tautan_valid: true, perbaikan: 'Isi', status: null },
    { row_id: 'b', anotasi_comment_id: null, tautan_valid: false, perbaikan: 'Isi', status: 'Draf' },
    { row_id: 'c', anotasi_comment_id: 2, tautan_valid: true, perbaikan: ' ', status: 'Sudah' },
  ];
  assert.deepEqual(rowsIncomplete(rows).map((row) => row.row_id), ['b', 'c']);
  assert.deepEqual(rowsIncomplete(null), []);
});

test('gerbang kirim menahan baris belum lengkap dengan pesan yang bisa ditindak', () => {
  const p = doneRevisionProjection();
  assert.equal(typeof reviewLogic.submitGate, 'function');
  const rows = [
    { row_id: 'r1', status: 'Sudah', anotasi_comment_id: 21, tautan_valid: true, perbaikan: 'Lengkap' },
    { row_id: 'r2', status: null, anotasi_comment_id: null, tautan_valid: false, perbaikan: 'Tanpa anotasi' },
    { row_id: 'r3', status: 'Draf', anotasi_comment_id: 43, tautan_valid: true, perbaikan: '   ' },
  ];
  const blocked = reviewLogic.submitGate({
    mode: 'revision',
    projection: p,
    rows,
    hasFile: true,
    saveStatus: 'saved',
  });
  assert.equal(blocked.ok, false);
  const reason = blocked.reasons.find((r) => r.message.includes('2 tanggapan belum lengkap'));
  assert.ok(reason, JSON.stringify(blocked.reasons));
  assert.deepEqual(reason.rowIds, ['r2', 'r3']);
  assert.equal(reason.firstRowId, 'r2');
  assert.equal(reason.firstAnnotationId, null);
  assert.equal(reason.linkSection, 'workspace-cards');
  assert.equal(blocked.reasons[blocked.reasons.length - 1].message, '2 tanggapan belum lengkap');

  const passed = reviewLogic.submitGate({
    mode: 'revision',
    projection: p,
    rows: [{ row_id: 'r1', status: 'Sudah', anotasi_comment_id: 21, tautan_valid: true, perbaikan: 'Lengkap' }],
    hasFile: true,
    saveStatus: 'saved',
  });
  assert.equal(passed.ok, true);

  // Baris dari proyeksi juga dihitung bila rows tidak dikirim terpisah.
  const fromProjection = reviewLogic.submitGate({
    mode: 'revision',
    projection: { ...p, rows: [{ row_id: 'px', anotasi_comment_id: null, tautan_valid: false, perbaikan: 'x' }] },
    hasFile: true,
    saveStatus: 'saved',
  });
  assert.equal(fromProjection.ok, false);
  assert.ok(fromProjection.reasons.some((r) => r.message === '1 tanggapan belum lengkap'));
});

test('kode pilihan status sudah dihapus dari logika mahasiswa', () => {
  for (const name of [
    'RESPONSE_STATUSES',
    'isSubmitStatus',
    'rowsMissingStatus',
    'canSetCardStatus',
    'updateRowStatus',
    'statusNeedsReason',
  ]) {
    assert.equal(name in reviewLogic, false, name);
  }
});

test('rowMatches mencocokkan row_id atau anotasi_comment_id tanpa status', () => {
  const { rowMatches } = reviewLogic;
  assert.equal(typeof rowMatches, 'function');
  const withRowId = { row_id: 'r1', anotasi_comment_id: 41, review_request_id: null };
  const legacy = { row_id: null, anotasi_comment_id: 42, review_request_id: null };
  assert.equal(rowMatches(withRowId, 'r1'), true);
  assert.equal(rowMatches(withRowId, 'r2'), false);
  assert.equal(rowMatches(legacy, { row_id: null, anotasi_comment_id: 42 }), true);
  assert.equal(rowMatches(legacy, { rowId: '', annotationId: 42 }), true);
  assert.equal(rowMatches(legacy, { annotationId: 41 }), false);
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

test('rekonsiliasi mengenali baris lama tanpa row_id setelah server memberinya row_id', () => {
  const expected = {
    row_id: null,
    anotasi_comment_id: 77,
    perbaikan: 'Tanggapan lama',
    point_id: null,
    review_request_id: null,
  };
  const saved = [{
    row_id: 'uuid-baru',
    anotasi_comment_id: 77,
    perbaikan: 'Tanggapan lama',
    status: 'Belum',
    point_id: null,
    review_request_id: null,
  }];
  // Status sisa di baris diabaikan oleh rekonsiliasi.
  assert.equal(reconcileRowSaveOutcome(saved, expected), 'saved');
  assert.equal(reconcileRowSaveOutcome([{ ...saved[0], perbaikan: 'Berubah' }], expected), 'failed');
  assert.equal(reconcileRowSaveOutcome([{ ...saved[0], anotasi_comment_id: 78 }], expected), 'failed');
});

test('pembentuk payload requiredItems mempertahankan isGeneral dan ringkasan tanggapan tanpa status', () => {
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
