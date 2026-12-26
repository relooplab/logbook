import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

import * as reviewLogic from '../../resources/js/student/reviewLogic.js';

const student = readFileSync(new URL('../../resources/js/student-workspace.jsx', import.meta.url), 'utf8');

test('R6 menandai untuk permintaan memakai teks Kartu Tanggapan yang sama', () => {
  assert.equal(typeof reviewLogic.annotationContentText, 'function');
  const fromCard = reviewLogic.annotationContentText({
    targetRequest: { requestId: 7 },
    draft: { reason: '  Tanggapan kartu  ' },
    commentText: '',
  });
  assert.deepEqual(fromCard, { ok: true, reason: 'Tanggapan kartu', text: 'Tanggapan kartu' });

  const fromTip = reviewLogic.annotationContentText({
    targetRequest: { requestId: 7 },
    draft: { reason: '   ' },
    commentText: '  Dari kotak PDF  ',
  });
  assert.deepEqual(fromTip, { ok: true, reason: 'Dari kotak PDF', text: 'Dari kotak PDF' });

  const empty = reviewLogic.annotationContentText({
    targetRequest: { requestId: 7 },
    draft: { reason: '' },
    commentText: '   ',
  });
  assert.equal(empty.ok, false);
  assert.match(empty.message, /tangga/i);

  const plain = reviewLogic.annotationContentText({ commentText: '  teks bebas  ' });
  assert.equal(plain.ok, true);
  assert.equal(plain.text, '  teks bebas  ');
  assert.equal(plain.reason ?? null, null);
});

test('R6 createAnnotation memakai teks yang sama untuk payload, comment, dan operation_id', () => {
  const start = student.indexOf('const createAnnotation = useCallback');
  assert.ok(start >= 0);
  const end = student.indexOf('const saveCardText = useCallback', start);
  const body = student.slice(start, end);
  assert.match(body, /annotationContentText\(/);
  assert.match(body, /buildPayloadFromSelection\(entryId, 'draft', corrected, reason\)/);
  assert.match(body, /comment:\s*reason/);
  assert.match(body, /text:\s*reason/);
  assert.match(body, /perbaikan:\s*reason/);
});
