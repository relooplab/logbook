import test from 'node:test';
import assert from 'node:assert/strict';

import {
  clearSaveFailure,
  partitionSaveFailures,
  pruneSaveFailures,
  recordSaveFailure,
  saveFailureId,
  saveFailureMessagesFor,
  uniqueSaveFailureMessages,
} from '../../resources/js/review/saveFailures.js';

test('recordSaveFailure: satu catatan per aksi asal dan tidak menghapus aksi lain', () => {
  let list = [];
  list = recordSaveFailure(list, { type: 'card', key: 'request-1' }, 'Gagal A.');
  list = recordSaveFailure(list, { type: 'card', key: 'request-2' }, 'Gagal B.');
  list = recordSaveFailure(list, { type: 'notice', key: 'request-1' }, 'Gagal C.');
  list = recordSaveFailure(list, { type: 'note', annotationId: 7 }, 'Gagal D.');
  list = recordSaveFailure(list, { type: 'form', kind: 'savedAnnotation' }, 'Gagal E.');
  list = recordSaveFailure(list, { type: 'form', kind: 'newPoint' }, 'Gagal F.');
  list = recordSaveFailure(list, { type: 'blocked' }, 'Gagal G.');
  assert.equal(list.length, 7);
  assert.equal(saveFailureId({ type: 'card', key: 'request-1' }), 'card:request-1');
  assert.equal(saveFailureId({ type: 'blocked' }), 'blocked');

  // Aksi asal yang sama memperbarui catatannya, bukan menambah.
  list = recordSaveFailure(list, { type: 'card', key: 'request-1' }, 'Gagal A2.');
  assert.equal(list.length, 7);
  assert.equal(saveFailureMessagesFor(list, { type: 'card', key: 'request-1' })[0], 'Gagal A2.');

  // Aksi berbeda tidak saling menghapus.
  assert.equal(saveFailureMessagesFor(list, { type: 'card', key: 'request-2' })[0], 'Gagal B.');
  assert.equal(saveFailureMessagesFor(list, { type: 'notice', key: 'request-1' })[0], 'Gagal C.');
  assert.equal(saveFailureMessagesFor(list, { type: 'note', annotationId: 7 })[0], 'Gagal D.');
  assert.equal(saveFailureMessagesFor(list, { type: 'form', kind: 'savedAnnotation' })[0], 'Gagal E.');
  assert.equal(saveFailureMessagesFor(list, { type: 'form', kind: 'newPoint' })[0], 'Gagal F.');
  assert.equal(saveFailureMessagesFor(list, { type: 'blocked' })[0], 'Gagal G.');
});

test('clearSaveFailure: hanya aksi yang sama yang dihapus', () => {
  let list = [];
  list = recordSaveFailure(list, { type: 'card', key: 'request-1' }, 'Gagal A.');
  list = recordSaveFailure(list, { type: 'card', key: 'request-2' }, 'Gagal B.');
  const cleared = clearSaveFailure(list, { type: 'card', key: 'request-1' });
  assert.equal(cleared.length, 1);
  assert.equal(cleared[0].id, 'card:request-2');
  assert.equal(clearSaveFailure(cleared, { type: 'card', key: 'request-9' }), cleared);
});

test('pruneSaveFailures: kartu dan catatan yang hilang dari data terbaru dibuang', () => {
  let list = [];
  list = recordSaveFailure(list, { type: 'card', key: 'request-1' }, 'Gagal A.');
  list = recordSaveFailure(list, { type: 'notice', key: 'request-2' }, 'Gagal B.');
  list = recordSaveFailure(list, { type: 'note', annotationId: 7 }, 'Gagal C.');
  list = recordSaveFailure(list, { type: 'form', kind: 'newPoint' }, 'Gagal D.');
  list = recordSaveFailure(list, { type: 'blocked' }, 'Gagal E.');
  const next = pruneSaveFailures(list, {
    threadKeys: ['request-2'],
    annotationIds: [],
  });
  assert.deepEqual(next.map((item) => item.id), ['notice:request-2', 'form:newPoint', 'blocked']);
});

test('partitionSaveFailures: wadah asal terlihat dipakai, sisanya ke kotak umum tanpa duplikat teks', () => {
  let list = [];
  list = recordSaveFailure(list, { type: 'card', key: 'request-1' }, 'Gagal A.');
  list = recordSaveFailure(list, { type: 'card', key: 'request-2' }, 'Gagal B.');
  list = recordSaveFailure(list, { type: 'card', key: 'request-3' }, 'Gagal B.');
  list = recordSaveFailure(list, { type: 'note', annotationId: 7 }, 'Gagal A.');
  list = recordSaveFailure(list, { type: 'form', kind: 'newPoint' }, 'Gagal C.');
  const visibleScopes = new Set(['card:request-2', 'note:7']);
  const result = partitionSaveFailures(list, (scope) => {
    if (scope.type === 'card') return visibleScopes.has(`card:${scope.key}`);
    if (scope.type === 'note') return visibleScopes.has(`note:${scope.annotationId}`);
    return false;
  });
  assert.deepEqual(result.visible.map((item) => item.id), ['card:request-2', 'note:7']);
  // request-1 (Gagal A) sudah terlihat di wadah note; teks sama di kotak umum cukup sekali.
  // request-3 berbagi teks Gagal B dengan kartu terlihat; teks Gagal B tidak diulang di kotak umum.
  assert.deepEqual(result.generalMessages, ['Gagal C.']);
});

test('uniqueSaveFailureMessages: teks sama persis cukup tampil sekali', () => {
  assert.deepEqual(
    uniqueSaveFailureMessages([
      { message: 'Sama.' },
      { message: 'Sama.' },
      { message: 'Beda.' },
      { message: '' },
    ]),
    ['Sama.', 'Beda.'],
  );
});
