import assert from 'node:assert/strict';
import test from 'node:test';

import {
  requestCardStatus,
  requestCommentSnippet,
  requestCountLabel,
  requestProgress,
  resolveActiveRequest,
} from '../../resources/js/student/requestCards.js';

function item(overrides = {}) {
  return {
    requestId: 1,
    text: 'Bandingkan COD dengan baku mutu.',
    answered: false,
    annotationId: null,
    needsAnnotation: false,
    done: false,
    ...overrides,
  };
}

test('status kartu: belum ada tanggapan dan anotasi = Perlu diperbaiki (kuning)', () => {
  const status = requestCardStatus(item());
  assert.equal(status.key, 'todo');
  assert.equal(status.label, 'Perlu diperbaiki');
  assert.equal(status.tone, 'pending');
  assert.equal(status.showNeedsAnnotation, false);
});

test('status kartu: sebagian = Belum lengkap (kuning) + Perlu anotasi bila needsAnnotation', () => {
  const withAnnotationNeeded = requestCardStatus(item({ answered: true, needsAnnotation: true }));
  assert.equal(withAnnotationNeeded.key, 'partial');
  assert.equal(withAnnotationNeeded.label, 'Belum lengkap');
  assert.equal(withAnnotationNeeded.tone, 'pending');
  assert.equal(withAnnotationNeeded.showNeedsAnnotation, true);

  const answeredWithAnnotation = requestCardStatus(item({
    answered: true,
    annotationId: 12,
    needsAnnotation: false,
  }));
  assert.equal(answeredWithAnnotation.key, 'partial');
  assert.equal(answeredWithAnnotation.label, 'Belum lengkap');
  assert.equal(answeredWithAnnotation.showNeedsAnnotation, false);

  const annotationOnly = requestCardStatus(item({ answered: false, annotationId: 12 }));
  assert.equal(annotationOnly.key, 'partial');
  assert.equal(annotationOnly.label, 'Belum lengkap');
});

test('status kartu: lengkap ditentukan item.done = Ditanggapi (hijau)', () => {
  const done = requestCardStatus(item({
    answered: true,
    annotationId: 12,
    needsAnnotation: true,
    done: true,
  }));
  assert.equal(done.key, 'done');
  assert.equal(done.label, 'Ditanggapi');
  assert.equal(done.tone, 'success');
  assert.equal(done.showNeedsAnnotation, false);

  // needsAnnotation/answered tidak menimpa penentu lengkap item.done.
  assert.equal(requestCardStatus(item({ done: true })).label, 'Ditanggapi');
  assert.equal(requestCardStatus(item({ answered: true, annotationId: 12, done: false })).label, 'Belum lengkap');
});

test('pemilihan aktif: pilihan pengguna yang sah dipertahankan', () => {
  const items = [
    item({ requestId: 10, done: true }),
    item({ requestId: 11 }),
    item({ requestId: 12 }),
  ];
  assert.equal(resolveActiveRequest({ items, chosenId: 12 }).requestId, 12);
  assert.equal(resolveActiveRequest({ items, chosenId: '11' }).requestId, 11);
  assert.equal(resolveActiveRequest({ items, chosenId: '10' }).requestId, 10);
});

test('pemilihan aktif: tanpa pilihan sah memilih permintaan pertama yang belum lengkap', () => {
  const items = [
    item({ requestId: 10, done: true }),
    item({ requestId: 11, done: false }),
    item({ requestId: 12, done: false }),
  ];
  assert.equal(resolveActiveRequest({ items }).requestId, 11);
  assert.equal(resolveActiveRequest({ items, chosenId: null }).requestId, 11);
  assert.equal(resolveActiveRequest({ items, chosenId: 'tidak-ada' }).requestId, 11);
});

test('pemilihan aktif: semua lengkap memilih yang pertama; daftar kosong null', () => {
  const allDone = [
    item({ requestId: 21, done: true }),
    item({ requestId: 22, done: true }),
  ];
  assert.equal(resolveActiveRequest({ items: allDone }).requestId, 21);
  assert.equal(resolveActiveRequest({ items: allDone, chosenId: 99 }).requestId, 21);
  assert.equal(resolveActiveRequest({ items: [] }), null);
  assert.equal(resolveActiveRequest(), null);
  assert.equal(resolveActiveRequest({ items: null, chosenId: 1 }), null);
});

test('pemilihan aktif tidak mengubah daftar masukan', () => {
  const items = [item({ requestId: 1, done: true }), item({ requestId: 2, done: false })];
  const snapshot = JSON.stringify(items);
  resolveActiveRequest({ items, chosenId: 1 });
  assert.equal(JSON.stringify(items), snapshot);
});

test('progres kaki menghitung ditanggapi dari item.done, termasuk permintaan lama', () => {
  const items = [
    item({ requestId: 1, done: true }),
    item({ requestId: 2, done: false }),
  ];
  const progress = requestProgress({ items });
  assert.deepEqual(progress, { answered: 1, total: 2, allDone: false });
  assert.equal(requestCountLabel(progress), '1 dari 2 permintaan ditanggapi');

  assert.deepEqual(
    requestProgress({ items: [item({ requestId: 1, done: true })] }),
    { answered: 1, total: 1, allDone: true },
  );
  assert.equal(
    requestCountLabel(requestProgress({ items: [], legacy: true, legacyDone: false })),
    '0 dari 1 permintaan ditanggapi',
  );
  assert.equal(
    requestCountLabel(requestProgress({ items: [], legacy: true, legacyDone: true })),
    '1 dari 1 permintaan ditanggapi',
  );
  assert.equal(requestCountLabel(requestProgress({ items: [] })), '0 dari 0 permintaan ditanggapi');
});

test('potongan komentar satu baris, dipotong dengan elipsis bila panjang', () => {
  assert.equal(requestCommentSnippet('  Baris satu\n  baris dua  '), 'Baris satu baris dua');
  assert.equal(
    requestCommentSnippet('Bandingkan COD dengan baku mutu.'),
    'Bandingkan COD dengan baku mutu.',
  );
  const long = 'a'.repeat(120);
  const snippet = requestCommentSnippet(long, 20);
  assert.equal(snippet.length <= 20, true);
  assert.equal(snippet.endsWith('…'), true);
  assert.equal(requestCommentSnippet(null), '');
  assert.equal(requestCommentSnippet('   '), '');
});
