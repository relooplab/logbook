import assert from 'node:assert/strict';
import test from 'node:test';

import {
  resolveBlockedTargets,
  resolvePendingTargets,
} from '../../resources/js/review/blockedTargets.js';

const threads = [
  {
    key: 'request-1',
    point_id: 1,
    request: { text: 'Tambahkan peta lokasi sampling.' },
    answers: [],
    own_assessment: { decision: 'terima', note: null },
    other_decision: 'perlu_perbaikan',
  },
];

const annotations = [
  { id: 77, comment: 'Tambahkan sumber gambar.' },
];

const points = [
  { point_id: 1, source_comment_id: 5, own_assessment: { decision: 'terima', note: null } },
  { point_id: 2, source_comment_id: 77, own_assessment: null },
  { point_id: 3, source_comment_id: 88, own_assessment: { decision: 'perlu_perbaikan', note: 'Komentar yang dihapus.' } },
  { point_id: 4, source_comment_id: 99, own_assessment: null },
];

test('tujuan penahan berurutan: kartu, catatan aktif, penilaian sendiri, dosen lain', () => {
  const targets = resolveBlockedTargets({
    blockingIds: [1, 2, 3, 4],
    threads,
    annotations,
    points,
  });
  assert.deepEqual(targets.map((t) => t.kind), ['card', 'note', 'own', 'other']);

  assert.equal(targets[0].threadKey, 'request-1');
  assert.equal(targets[0].text, 'Tambahkan peta lokasi sampling.');
  assert.equal(targets[0].otherDosen, true);
  assert.equal(targets[0].canCancel, false);

  assert.equal(targets[1].annotationId, 77);
  assert.equal(targets[1].text, 'Tambahkan sumber gambar.');
  assert.equal(targets[1].otherDosen, true);
  assert.equal(targets[1].canCancel, false);

  assert.equal(targets[2].text, 'Komentar yang dihapus.');
  assert.equal(targets[2].otherDosen, false);
  assert.equal(targets[2].canCancel, true);

  assert.equal(targets[3].text, 'Permintaan dari dosen lain pada logbook ini.');
  assert.equal(targets[3].otherDosen, true);
  assert.equal(targets[3].canCancel, false);
});

test('penilaian sendiri pada kartu tidak disebut dosen lain; batalkan hanya untuk sisa penilaian sendiri', () => {
  const ownThreads = [{
    ...threads[0],
    own_assessment: { decision: 'perlu_perbaikan', note: 'Masih kurang.' },
    other_decision: null,
  }];
  const ownCard = resolveBlockedTargets({
    blockingIds: [1],
    threads: ownThreads,
    annotations,
    points: [{ point_id: 1, own_assessment: { decision: 'perlu_perbaikan', note: 'Masih kurang.' } }],
  })[0];
  assert.equal(ownCard.kind, 'card');
  assert.equal(ownCard.otherDosen, false);
  assert.equal(ownCard.canCancel, false);

  const otherOnly = resolveBlockedTargets({
    blockingIds: [4],
    threads,
    annotations,
    points,
  })[0];
  assert.equal(otherOnly.canCancel, false);
  assert.match(otherOnly.text, /dosen lain/i);
});

test('daftar konfirmasi pending memakai teks komentar kartu, bukan nomor', () => {
  const pending = resolvePendingTargets({
    pendingIds: [1, 5],
    threads,
    points: [
      { point_id: 1, text: 'Teks cadangan.' },
      { point_id: 5, text: 'Teks komentar tanpa kartu.' },
    ],
  });
  assert.equal(pending[0].kind, 'card');
  assert.equal(pending[0].text, 'Tambahkan peta lokasi sampling.');
  assert.equal(pending[1].kind, 'point');
  assert.equal(pending[1].text, 'Teks komentar tanpa kartu.');
});
