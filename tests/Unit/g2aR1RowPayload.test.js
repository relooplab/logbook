import assert from 'node:assert/strict';
import test from 'node:test';
import { rowPayload, rowPayloads, markResolveConflict } from '../../resources/js/student/cardSync.js';

const row = {
  row_id: 'r-1',
  anotasi_comment_id: 12,
  komentar_comment_id: 3,
  halaman: 'Hal. 4',
  komentar_dosen: 'Perbaiki.',
  perbaikan: 'Teks kartu.',
  status: 'Sudah',
  kategori: 'Progres',
  point_id: 7,
  review_request_id: 9,
  tautan_valid: true,
  anotasi_text: 'Teks anotasi.',
  resolve_conflict: 'card',
};

test('rowPayload mempertahankan resolve_conflict card/annotation dan field lain', () => {
  const card = rowPayload(row);
  assert.equal(card.resolve_conflict, 'card');
  assert.equal(card.row_id, 'r-1');
  assert.equal(card.anotasi_comment_id, 12);
  assert.equal(card.komentar_comment_id, 3);
  assert.equal(card.halaman, 'Hal. 4');
  assert.equal(card.komentar_dosen, 'Perbaiki.');
  assert.equal(card.perbaikan, 'Teks kartu.');
  assert.equal('status' in card, false);
  assert.equal(card.kategori, 'Progres');
  assert.equal(card.point_id, 7);
  assert.equal(card.review_request_id, 9);
  assert.equal('anotasi_text' in card, false);
  assert.equal('tautan_valid' in card, false);

  const annotation = rowPayload({ ...row, resolve_conflict: 'annotation' });
  assert.equal(annotation.resolve_conflict, 'annotation');
});

test('rowPayload tidak menyertakan resolve_conflict bila tidak dipilih', () => {
  const bare = rowPayload({ ...row, resolve_conflict: undefined });
  assert.equal('resolve_conflict' in bare, false);
  const empty = rowPayload({ ...row, resolve_conflict: '' });
  assert.equal('resolve_conflict' in empty, false);
});

test('markResolveConflict menandai satu baris dan membuang sisa resolve_conflict lain', () => {
  const rows = [
    { ...row, row_id: 'a', resolve_conflict: 'annotation' },
    { ...row, row_id: 'b' },
    { ...row, row_id: 'c', resolve_conflict: 'card' },
  ];
  const next = markResolveConflict(rows, 'b', 'card');
  const byId = Object.fromEntries(next.map((r) => [r.row_id, r]));
  assert.equal(byId.a.resolve_conflict, undefined);
  assert.equal(byId.b.resolve_conflict, 'card');
  assert.equal(byId.c.resolve_conflict, undefined);
  assert.equal(byId.b.perbaikan, 'Teks kartu.');
  const payloads = rowPayloads(next);
  assert.equal(payloads.filter((p) => p.resolve_conflict).length, 1);
  assert.equal(payloads.find((p) => p.row_id === 'b').resolve_conflict, 'card');
});
