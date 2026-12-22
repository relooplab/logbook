import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

import {
  pointSelectionKey,
  annotationSelectionKey,
  activeAnnotationIdFor,
  encodeStoredSelection,
  decodeStoredSelection,
  mergeActiveHighlights,
} from '../../resources/js/review/notesModel.js';

const review = readFileSync(new URL('../../resources/js/review-workspace.jsx', import.meta.url), 'utf8');

test('kunci pilihan poin: point_id untuk poin terstruktur, id anotasi untuk poin lama', () => {
  assert.equal(pointSelectionKey({ point_id: 12, legacy: false }), 'p:12');
  assert.equal(annotationSelectionKey(9), 'a:9');
  assert.equal(pointSelectionKey({
    point_id: null,
    legacy: true,
    responses: [{ annotation_id: 7 }],
  }), 'a:7');
  assert.equal(pointSelectionKey({
    point_id: null,
    legacy: true,
    source_comment_id: 8,
    responses: [],
  }), 'a:8');
  // Stabil untuk data lama tanpa id.
  const legacy = { point_id: null, legacy: true, origin_entry_id: 3, text: 'Catatan lama', responses: [] };
  assert.equal(pointSelectionKey(legacy), pointSelectionKey(legacy));
});

test('ingatan pilihan: format lama angka tetap terbaca dan data rusak tidak melempar galat', () => {
  const points = [{ point_id: 12, legacy: false }, { point_id: null, legacy: true, responses: [{ annotation_id: 7 }] }];
  const annotations = [{ id: 7 }, { id: 9 }];
  assert.equal(encodeStoredSelection('p:12'), '12');
  assert.equal(encodeStoredSelection('a:7'), 'a:7');
  assert.equal(decodeStoredSelection('12', points, annotations), 'p:12');
  assert.equal(decodeStoredSelection('a:9', points, annotations), 'a:9');
  assert.equal(decodeStoredSelection('999', points, annotations), null);
  assert.equal(decodeStoredSelection('rusak', points, annotations), null);
  assert.equal(decodeStoredSelection(null, points, annotations), null);
  assert.equal(decodeStoredSelection('', points, annotations), null);
});

test('sorotan aktif menggabungkan catatan dan poin tanpa dobel serta mempertahankan status poin', () => {
  const annotations = [
    { id: 5, page: 2, x1: 0.1, y1: 0.2, x2: 0.3, y2: 0.4, comment: 'Catatan dosen', resolutionStatus: 'open' },
    { id: 6, page: 3, x1: 0.2, y1: 0.3, x2: 0.4, y2: 0.5, comment: 'Catatan mahasiswa', resolutionStatus: 'addressed' },
  ];
  const points = [
    { point_id: 3, source_comment_id: 5, legacy: false, verification: 'blocked' },
    { point_id: 4, source_comment_id: null, legacy: false, verification: 'accepted' },
  ];
  const descriptors = [
    { id: 'req-1-0', source: 'request', page: 2, location: { x1: 0.1, y1: 0.2, x2: 0.3, y2: 0.4 }, text: 'Catatan dosen', pointId: 3, pointKey: 'p:3', sourceCommentId: 5 },
    { id: 'pt-4-8', source: 'origin', page: 4, location: { x1: 0.2, y1: 0.2, x2: 0.3, y2: 0.3 }, text: 'Poin tanpa komentar', pointId: 4, pointKey: 'p:4', sourceCommentId: null },
  ];
  const merged = mergeActiveHighlights({ annotations, pointDescriptors: descriptors, points });
  const forComment5 = merged.filter((h) => h.annotationId === 5);
  assert.equal(forComment5.length, 1);
  assert.equal(forComment5[0].id, 'ann-5');
  assert.equal(forComment5[0].pointStatus, 'blocked');
  assert.equal(forComment5[0].selectionKey, 'p:3');
  assert.equal(merged.filter((h) => h.annotationId === 6).length, 1);
  assert.equal(merged.filter((h) => h.source === 'origin' && h.pointKey === 'p:4').length, 1);
  assert.equal(merged.length, 3);
});

test('kartu catatan aktif mengikuti pilihan poin yang tertaut', () => {
  const points = [{ point_id: 3, source_comment_id: 5, legacy: false }];
  assert.equal(activeAnnotationIdFor('p:3', points), 5);
  assert.equal(activeAnnotationIdFor('a:9', points), 9);
  assert.equal(activeAnnotationIdFor(null, points), null);
});

test('ruang dosen memakai panel Catatan bersama, outline, dua halaman, dan menu lihat', () => {
  assert.match(review, /import AnnotationSidebar from '\.\/components\/pdf\/AnnotationSidebar\.jsx'/);
  assert.match(review, /import useNoteDrafts from '\.\/components\/pdf\/useNoteDrafts\.js'/);
  assert.match(review, /import OutlinePane from '\.\/components\/pdf\/OutlinePane\.jsx'/);
  assert.match(review, /import useSpreadMode from '\.\/components\/pdf\/useSpreadMode\.js'/);
  assert.match(review, /import \{ viewMenuItems \} from '\.\/components\/pdf\/viewMenu\.jsx'/);
  assert.match(review, /<AnnotationSidebar/);
  assert.match(review, /data-review-notes/);
  assert.match(review, /noteDrafts=\{noteDrafts\}/);
  assert.match(review, /<OutlinePane/);
  assert.match(review, /useSpreadMode\(/);
  assert.match(review, /viewMenuItems\(/);
  assert.match(review, /spreadDisabledTitle: 'Matikan mode banding dulu untuk memakai dua halaman'/);
  assert.doesNotMatch(review, /data-note-point/);
});
