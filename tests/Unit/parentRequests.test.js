import assert from 'node:assert/strict';
import test from 'node:test';

import { buildParentRequestBlocks } from '../../resources/js/student/parentRequests.js';

test('blok komentar dosen lama memakai lokasi permintaan sebagai highlight', () => {
  const blocks = buildParentRequestBlocks([
    {
      requestId: 1,
      pointId: 2,
      text: 'apa itu kepanjangannya?',
      done: false,
      source: {
        page_number: 1,
        source_author_name: 'Dr. Dosen Satu, S.T., M.T.',
        location: { x1: 0.412, y1: 0.235, x2: 0.482, y2: 0.251 },
      },
    },
    {
      requestId: 2,
      text: 'tidak ada lokasi',
      source: { page_number: 1, location: null },
    },
  ]);
  assert.equal(blocks.length, 2);
  assert.equal(blocks[0].requestId, 1);
  assert.equal(blocks[0].annotation.id, 'old-request-1');
  assert.equal(blocks[0].annotation.highlight.id, 'old-request-1');
  assert.equal(blocks[0].annotation.highlight.position.boundingRect.pageNumber, 1);
  assert.equal(blocks[0].annotation.comment, 'apa itu kepanjangannya?');
  assert.equal(blocks[0].annotation.isDosen, true);
  assert.equal(blocks[0].annotation.requestId, 1);
  assert.equal(blocks[1].annotation, null);
});
