import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

import {
  createAnnotationAttempt,
  isAnnotationAttempt,
  resolveAnnotationAttempt,
} from '../../resources/js/student/annotationRetry.js';
import { cleanupResponseDraft } from '../../resources/js/student/reviewLogic.js';

const student = readFileSync(new URL('../../resources/js/student-workspace.jsx', import.meta.url), 'utf8');

test('R2 retry anotasi memakai snapshot percobaan pertama walau kartu berubah', () => {
  const firstSelection = {
    position: { boundingRect: { pageNumber: 2, x1: 0.1, y1: 0.2, x2: 0.3, y2: 0.4 } },
  };
  const firstPayload = {
    target: { selector: { value: 'page=2&x=0.1' } },
    body: [{ type: 'TextualBody', value: 'Tanggapan lama.' }],
  };
  const attempt = createAnnotationAttempt({
    selection: firstSelection,
    commentText: 'Tanggapan lama.',
    reason: 'Tanggapan lama.',
    targetRequest: { requestId: 7, pointId: 3 },
    category: 'Progres',
    rowId: 'row-1',
    opId: 'lb-annotation-create-abc12345',
    payload: firstPayload,
    versions: { content_version: 2, file_version: 1 },
  });

  assert.equal(isAnnotationAttempt(attempt), true);
  assert.equal(isAnnotationAttempt(firstSelection), false);

  const resolved = resolveAnnotationAttempt(attempt, {
    reason: 'Tanggapan baru yang diketik di kartu',
    targetRequest: { requestId: 9, pointId: 5 },
    category: 'Kendala',
    opId: 'lb-annotation-create-baru',
  });

  assert.equal(resolved.retry, true);
  assert.equal(resolved.reason, 'Tanggapan lama.');
  assert.equal(resolved.targetRequest.requestId, 7);
  assert.equal(resolved.targetRequest.pointId, 3);
  assert.equal(resolved.category, 'Progres');
  assert.equal(resolved.opId, 'lb-annotation-create-abc12345');
  assert.equal(resolved.rowId, 'row-1');
  assert.deepEqual(resolved.payload, firstPayload);
  assert.deepEqual(resolved.versions, { content_version: 2, file_version: 1 });
  assert.equal(resolved.selection, firstSelection);
  assert.equal(resolveAnnotationAttempt(firstSelection), null);
});

test('R2 retry sukses dengan teks lama tidak menghapus teks baru di kartu', () => {
  const drafts = { 7: { reason: 'Tanggapan baru yang diketik di kartu' } };
  const result = cleanupResponseDraft(drafts, 7, 'Tanggapan lama.');
  assert.equal(result, drafts);
  assert.equal(result[7].reason, 'Tanggapan baru yang diketik di kartu');
});

test('R2 createAnnotation menyimpan snapshot dan mengirim ulang isi yang sama, bukan teks kartu terkini', () => {
  const start = student.indexOf('const createAnnotation = useCallback');
  assert.ok(start >= 0);
  const end = student.indexOf('const saveCardText = useCallback', start);
  assert.ok(end > start);
  const body = student.slice(start, end);

  assert.match(body, /createAnnotationAttempt\(/);
  assert.match(body, /resolveAnnotationAttempt\(/);
  assert.match(body, /rememberRetry\('createAnnotation',\s*\[attempt\]\)/);
  assert.doesNotMatch(body, /rememberRetry\('createAnnotation',\s*\[selection,\s*commentText\],\s*opId\)/);
  assert.match(body, /const retry = resolveAnnotationAttempt\(selection\)/);
});
