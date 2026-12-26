import assert from 'node:assert/strict';
import test from 'node:test';

import { adoptAssessmentResult } from '../../resources/js/review/assessment.js';
import { reconcileAssessmentIntent } from '../../resources/js/review/assessmentReconcile.js';
import {
  decisionTokenVersion,
  normalizeDecisionOutcome,
} from '../../resources/js/review/decisionBar.js';
import { createProjectionOrder } from '../../resources/js/review/projectionOrder.js';
import { threadTargetForDoc } from '../../resources/js/review/threadMap.js';

function projection(overrides = {}) {
  return {
    review: {
      threads: [
        {
          key: 'request-1',
          target: { review_request_id: 7 },
          point_id: 10,
          own_assessment: { decision: 'perlu_perbaikan', note: 'Lengkapi tabel.' },
        },
        {
          key: 'legacy-2',
          target: { source_comment_id: 31 },
          point_id: 11,
          own_assessment: null,
        },
      ],
    },
    points: [
      {
        point_id: 20,
        source_comment_id: 44,
        own_assessment: { decision: 'catatan', note: null },
      },
      {
        point_id: 21,
        source_comment_id: 45,
        own_assessment: null,
      },
    ],
    ...overrides,
  };
}

test('rekonsiliasi penilaian: cocok lewat key/target thread dan point_id/source_comment_id', () => {
  const p = projection();
  assert.equal(reconcileAssessmentIntent(p, {
    kind: 'assess', decision: 'perlu_perbaikan', note: 'Lengkapi tabel.', key: 'request-1',
  }), true);
  // Catatan kosong = null; spasi di tepi tidak membedakan.
  assert.equal(reconcileAssessmentIntent(p, {
    kind: 'assess', decision: 'perlu_perbaikan', note: '  Lengkapi tabel.  ', target: { review_request_id: 7 },
  }), true);
  assert.equal(reconcileAssessmentIntent(p, {
    kind: 'assess', decision: 'catatan', note: '', pointId: 20,
  }), true);
  assert.equal(reconcileAssessmentIntent(p, {
    kind: 'assess', decision: 'catatan', note: '   ', sourceCommentId: 44,
  }), true);

  assert.equal(reconcileAssessmentIntent(p, {
    kind: 'assess', decision: 'terima', note: 'Lengkapi tabel.', key: 'request-1',
  }), false);
  assert.equal(reconcileAssessmentIntent(p, {
    kind: 'assess', decision: 'perlu_perbaikan', note: 'Berbeda.', key: 'request-1',
  }), false);
  assert.equal(reconcileAssessmentIntent(p, {
    kind: 'assess', decision: 'catatan', note: 'Isi.', pointId: 20,
  }), false);
  assert.equal(reconcileAssessmentIntent(p, {
    kind: 'assess', decision: 'terima', note: null, key: 'tidak-ada',
  }), false);
});

test('rekonsiliasi urungkan: target harus ditemukan dan own_assessment kosong', () => {
  const p = projection();
  assert.equal(reconcileAssessmentIntent(p, {
    kind: 'undo', key: 'legacy-2', target: { source_comment_id: 31 }, pointId: 11,
  }), true);
  assert.equal(reconcileAssessmentIntent(p, {
    kind: 'undo', pointId: 21,
  }), true);
  assert.equal(reconcileAssessmentIntent(p, {
    kind: 'undo', sourceCommentId: 45,
  }), true);
  assert.equal(reconcileAssessmentIntent(p, { kind: 'undo', key: 'request-1' }), false);
  assert.equal(reconcileAssessmentIntent(p, { kind: 'undo', pointId: 20 }), false);
  assert.equal(reconcileAssessmentIntent(p, { kind: 'undo', pointId: 999 }), false);
});

test('urutan proyeksi: respons lama tiba belakangan tidak menimpa dan tidak dikembalikan', () => {
  const order = createProjectionOrder();
  const oldSeq = order.begin();
  const newSeq = order.begin();
  const oldData = { version: 1 };
  const newData = { version: 2 };
  order.remember(oldSeq, oldData);
  order.remember(newSeq, newData);

  const appliedNew = order.commit(newSeq, newData);
  assert.equal(appliedNew.applied, true);
  assert.equal(appliedNew.data, newData);

  const stale = order.commit(oldSeq, oldData);
  assert.equal(stale.applied, false);
  assert.equal(stale.data, newData);
  assert.equal(order.latest(), newData);
  assert.equal(order.appliedSeq(), newSeq);

  // Jalur {apply:false} lalu commit lewat data yang diingat memperbarui penanda urutan.
  const manualSeq = order.begin();
  const manualData = { version: 3 };
  order.remember(manualSeq, manualData);
  assert.equal(order.seqOf(manualData), manualSeq);
  assert.equal(order.appliedSeq(), newSeq);
  const appliedManual = order.commit(order.seqOf(manualData), manualData);
  assert.equal(appliedManual.applied, true);
  assert.equal(order.appliedSeq(), manualSeq);
  assert.equal(order.latest(), manualData);
});

test('token dari respons keputusan 409 dipetakan ke bentuk snake_case yang diadopsi', () => {
  const outcome = normalizeDecisionOutcome({
    ok: false,
    error: 'conflict',
    message: 'Keadaan review sudah berubah.',
    review_token: 'token-baru',
    review_state_version: 8,
  }, 409);
  const mapped = decisionTokenVersion(outcome);
  assert.deepEqual(mapped, {
    review_token: 'token-baru',
    review_state_version: 8,
  });
  assert.deepEqual(
    adoptAssessmentResult({ review_token: 'token-lama', review_state_version: 3 }, mapped),
    { review_token: 'token-baru', review_state_version: 8 },
  );
  assert.deepEqual(decisionTokenVersion({ review_token: 'snake', review_state_version: 2 }), {
    review_token: 'snake',
    review_state_version: 2,
  });
  assert.deepEqual(decisionTokenVersion({}), {});
});

test('threadTargetForDoc kartu tanpa request memakai jawaban pertama berhalaman', () => {
  const card = {
    key: 'note-abc',
    request: null,
    answers: [
      { annotation_id: 1, text: 'Tanpa bukti.', page_number: null, location: null },
      { annotation_id: 2, text: 'Ada bukti.', page_number: 4, location: { x1: 0.1, y1: 0.2, x2: 0.3, y2: 0.4 } },
      { annotation_id: 3, text: 'Juga ada.', page_number: 2, location: null },
    ],
  };
  const target = threadTargetForDoc(card, null, 10, 10);
  assert.equal(target.page, 4);
  assert.equal(target.text, 'Ada bukti.');
  assert.deepEqual(target.location, { x1: 0.1, y1: 0.2, x2: 0.3, y2: 0.4 });
  assert.equal(threadTargetForDoc(card, null, 9, 10), null);
  assert.equal(threadTargetForDoc({ ...card, answers: [{ annotation_id: 1, page_number: null }] }, null, 10, 10), null);
});
