import assert from 'node:assert/strict';
import test from 'node:test';

import {
  revisionCompletion,
  revisionItems,
  submitGate,
} from '../../resources/js/student/reviewLogic.js';

function revisionRow(overrides = {}) {
  return {
    row_id: 'r-1',
    anotasi_comment_id: 21,
    perbaikan: 'tanggapan entri ini',
    tautan_valid: true,
    tautan_status: 'sah',
    review_request_id: null,
    point_id: null,
    ...overrides,
  };
}

function parentOnlyPoint() {
  return {
    point_id: 10,
    text: 'Perbaiki',
    requests: [],
    responses: [{
      review_request_id: null,
      point_id: null,
      valid: true,
      reason: 'jawaban putaran sebelumnya',
      annotation_id: 11,
      is_current_entry: false,
    }],
  };
}

function currentPoint() {
  return {
    point_id: 10,
    text: 'Perbaiki',
    requests: [],
    responses: [{
      review_request_id: null,
      point_id: null,
      valid: true,
      reason: 'jawaban entri ini',
      annotation_id: 21,
      is_current_entry: true,
    }],
  };
}

const legacySummary = {
  mode: 'revision', required: 1, answered: 0, legacy_request: true, notes_count: 0,
};
const noRequestSummary = {
  mode: 'revision', required: 0, answered: 0, legacy_request: false, notes_count: 0,
};

function makeProjection(summary, points = [parentOnlyPoint()], overrides = {}) {
  return {
    entry: { content_version: 2, file_version: 1 },
    summary,
    points,
    ...overrides,
  };
}

test('R1 permintaan lama: jawaban induk saja ditolak, baris entri ini diterima, rows kosong ditolak', () => {
  const legacy = makeProjection(legacySummary);
  const parentOnly = revisionCompletion(legacy, { hasFile: true });
  assert.equal(parentOnly.legacy, true);
  assert.equal(parentOnly.legacySatisfied, false);
  assert.equal(parentOnly.complete, false);
  assert.equal(parentOnly.remainingRequests, 1);

  const gateParentOnly = submitGate({
    mode: 'revision', projection: legacy, hasFile: true, saveStatus: 'saved',
  });
  assert.equal(gateParentOnly.ok, false);
  assert.ok(gateParentOnly.reasons.some((reason) => reason.section === 'requests'));

  const withRow = revisionCompletion({ ...legacy, rows: [revisionRow()] }, { hasFile: true });
  assert.equal(withRow.legacySatisfied, true);
  assert.equal(withRow.complete, true);
  const gateWithRow = submitGate({
    mode: 'revision', projection: legacy, rows: [revisionRow()], hasFile: true, saveStatus: 'saved',
  });
  assert.equal(gateWithRow.ok, true, JSON.stringify(gateWithRow.reasons));

  const emptyRows = revisionCompletion({ ...legacy, rows: [] }, { hasFile: true });
  assert.equal(emptyRows.legacySatisfied, false);
  assert.equal(emptyRows.complete, false);
  const gateEmptyRows = submitGate({
    mode: 'revision', projection: legacy, rows: [], hasFile: true, saveStatus: 'saved',
  });
  assert.equal(gateEmptyRows.ok, false);
});

test('R1 tanpa permintaan: jawaban induk saja ditolak, baris entri ini diterima, rows kosong ditolak', () => {
  const noRequest = makeProjection(noRequestSummary);
  const parentOnly = revisionCompletion(noRequest, { hasFile: true });
  assert.equal(parentOnly.generic, true);
  assert.equal(parentOnly.genericSatisfied, false);
  assert.equal(parentOnly.complete, false);
  assert.equal(parentOnly.remainingRequests, 1);

  const gateParentOnly = submitGate({
    mode: 'revision', projection: noRequest, hasFile: true, saveStatus: 'saved',
  });
  assert.equal(gateParentOnly.ok, false);
  assert.ok(gateParentOnly.reasons.some((reason) => reason.section === 'requests'));

  const withRow = revisionCompletion({ ...noRequest, rows: [revisionRow()] }, { hasFile: true });
  assert.equal(withRow.genericSatisfied, true);
  assert.equal(withRow.complete, true);
  const gateWithRow = submitGate({
    mode: 'revision', projection: noRequest, rows: [revisionRow()], hasFile: true, saveStatus: 'saved',
  });
  assert.equal(gateWithRow.ok, true, JSON.stringify(gateWithRow.reasons));

  const emptyRows = revisionCompletion({ ...noRequest, rows: [] }, { hasFile: true });
  assert.equal(emptyRows.genericSatisfied, false);
  assert.equal(emptyRows.complete, false);
});

test('R1 rows adalah penentu bila ada; points hanya dipakai bila rows tidak dikirim', () => {
  const noRequestWithCurrentPoint = makeProjection(noRequestSummary, [currentPoint()]);

  // rows tidak dikirim: poin entri ini dihitung.
  assert.equal(revisionCompletion(noRequestWithCurrentPoint, { hasFile: true }).complete, true);
  assert.equal(submitGate({
    mode: 'revision', projection: noRequestWithCurrentPoint, hasFile: true, saveStatus: 'saved',
  }).ok, true);

  // rows dikirim kosong: points tidak boleh menutup gerbang.
  assert.equal(revisionCompletion({ ...noRequestWithCurrentPoint, rows: [] }, { hasFile: true }).complete, false);
  const gateEmpty = submitGate({
    mode: 'revision', projection: noRequestWithCurrentPoint, rows: [], hasFile: true, saveStatus: 'saved',
  });
  assert.equal(gateEmpty.ok, false);
});

test('R1 revisionItems mengabaikan jawaban entri lain (is_current_entry false)', () => {
  const projection = {
    summary: { mode: 'revision', required: 1, answered: 0, legacy_request: false },
    points: [{
      point_id: 10,
      text: 'Perbaiki',
      requests: [{ id: 100, point_id: 10, text: 'Perbaiki', required: true }],
      responses: [{
        review_request_id: 100,
        point_id: 10,
        valid: true,
        reason: 'jawaban induk',
        annotation_id: 11,
        is_current_entry: false,
      }],
    }],
  };
  const item = revisionItems(projection)[0];
  assert.equal(item.answered, false);
  assert.equal(item.done, false);
});
