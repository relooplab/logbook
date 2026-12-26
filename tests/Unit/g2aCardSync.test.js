import assert from 'node:assert/strict';
import test from 'node:test';
import {
  isCardComplete,
  cardLabel,
  textConflict,
  applyConflictChoice,
  editCardText,
  editAnnotationText,
  fileChangePlan,
  fileChangeImpact,
} from '../../resources/js/student/cardSync.js';

const geometry = { page: 4, x1: 0.1, y1: 0.2, x2: 0.4, y2: 0.5, annotationId: 77 };

test('baris tanpa tautan anotasi sah berlabel Perlu anotasi', () => {
  const legacy = { perbaikan: 'Teks lama', anotasi_comment_id: null, tautan_valid: false, halaman: 'Hal. 1', status: 'Sudah' };
  assert.equal(cardLabel(legacy), 'Perlu anotasi');
  assert.equal(isCardComplete(legacy), false);
  const modern = { perbaikan: 'Teks', anotasi_comment_id: 8, tautan_valid: true, status: 'Sudah' };
  assert.equal(cardLabel(modern), 'Lengkap');
  assert.equal(cardLabel({ perbaikan: 'Teks', anotasi_comment_id: 8, tautan_valid: true }), 'Lengkap');
  assert.equal(isCardComplete(modern), true);
  assert.equal(isCardComplete({ perbaikan: 'Teks', anotasi_comment_id: 8, tautan_valid: true, status: 'Draf' }), true);
  assert.equal(cardLabel({ ...modern, perbaikan: '   ' }), 'Teks jawaban kosong');
  assert.equal(cardLabel({ perbaikan: 'Teks', anotasi_comment_id: null, tautan_valid: false }), 'Perlu anotasi');
});

test('teks kartu lama yang berbeda dari anotasi menampilkan keduanya dan pilihan resolusi', () => {
  const row = { perbaikan: 'Teks kartu', anotasi_text: 'Teks anotasi', anotasi_comment_id: 8, tautan_valid: true };
  const c = textConflict(row);
  assert.deepEqual(c, { cardText: 'Teks kartu', annotationText: 'Teks anotasi', options: ['card', 'annotation'] });
  assert.equal(textConflict({ ...row, perbaikan: 'Teks anotasi' }), null);
  assert.deepEqual(applyConflictChoice(row, 'card'), { perbaikan: 'Teks kartu', syncTarget: 'annotation' });
  assert.deepEqual(applyConflictChoice(row, 'annotation'), { perbaikan: 'Teks anotasi', syncTarget: 'card' });
  assert.throws(() => applyConflictChoice(row, 'other'));
});

test('mengedit teks kartu tidak mengubah geometri anotasi', () => {
  const card = { ...geometry, text: 'Awal', category: 'Progres' };
  const edited = editCardText(card, 'Baru');
  assert.equal(edited.text, 'Baru');
  assert.equal(edited.page, card.page);
  assert.equal(edited.x1, card.x1);
  assert.equal(edited.annotationId, card.annotationId);
  const ann = editAnnotationText(card, 'Dari anotasi');
  assert.equal(ann.text, 'Dari anotasi');
  assert.deepEqual([ann.page, ann.x1, ann.y1, ann.x2, ann.y2], [card.page, card.x1, card.y1, card.x2, card.y2]);
  assert.equal(editCardText(card, '   ').text, 'Awal');
});

test('mengganti PDF mempertahankan teks draf tetapi menandai Perlu anotasi tanpa koordinat lama', () => {
  const rows = [
    { row_id: 'r1', perbaikan: 'Teks A', anotasi_comment_id: 5, halaman: 'Hal. 2', page: 2, x1: 0.1, y1: 0.1 },
    { row_id: 'r2', perbaikan: 'Teks B', anotasi_comment_id: 6, halaman: 'Hal. 3', status: 'Sudah' },
  ];
  const plan = fileChangePlan(rows);
  assert.equal(plan.rows.length, 2);
  for (const row of plan.rows) {
    assert.equal(row.perlu_anotasi, true);
    assert.equal(row.anotasi_comment_id, null);
    assert.equal(row.halaman, null);
    assert.equal('x1' in row, false);
    assert.equal('page' in row, false);
  }
  assert.equal(plan.rows[0].perbaikan, 'Teks A');
  assert.equal(plan.rows[1].perbaikan, 'Teks B');
  assert.equal(plan.rows[1].status, 'Sudah');
  const impact = fileChangeImpact(rows, 'revisi-baru-v2.pdf');
  assert.match(impact.message, /2/);
  assert.match(impact.message, /Perlu anotasi/);
  assert.match(impact.message, /revisi-baru-v2\.pdf/);
  assert.equal(impact.requiresConfirm, true);
});
