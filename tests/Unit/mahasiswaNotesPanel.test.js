import assert from 'node:assert/strict';
import test from 'node:test';

import {
  partitionCards,
  buildSidebarAnnotations,
  studentNotePermissions,
} from '../../resources/js/student/notesPanel.js';

test('kartu ber-id tetap kartu catatan walau tautannya basi/tanpa anotasi; hanya tanpa id yang perlu ditandai ulang', () => {
  const valid = { id: 3, needsAnnotation: false, ann: { id: 3, comment: 'sah' }, row: { perbaikan: 'sah' }, text: 'sah' };
  const noId = { id: null, needsAnnotation: true, ann: null, row: { row_id: 'r1', perbaikan: 'lama' }, text: 'lama' };
  const stale = { id: 4, needsAnnotation: true, ann: { id: 4, comment: 'basi' }, row: { row_id: 'r2', perbaikan: 'basi' }, text: 'basi' };
  const staleNoAnn = { id: 5, needsAnnotation: true, ann: null, row: { row_id: 'r3', perbaikan: 'basi tanpa anotasi' }, text: 'basi tanpa anotasi' };
  const { validCards, relinkCards } = partitionCards([valid, noId, stale, staleNoAnn]);
  assert.deepEqual(validCards.map((c) => c.id), [3, 4, 5]);
  assert.deepEqual(relinkCards.map((c) => c.id), [null]);
});

test('sumber sidebar memakai teks kartu (row.perbaikan didahulukan dari comment) tanpa duplikat', () => {
  const annotations = [
    { id: 3, comment: 'teks anotasi', page: null, resolutionStatus: 'open' },
    { id: 4, comment: 'basi', page: 2, resolutionStatus: 'open' },
  ];
  const validCards = [
    { id: 3, text: 'teks kartu', page: 7, ann: annotations[0], needsAnnotation: false },
  ];
  const mapped = buildSidebarAnnotations(annotations, validCards);
  assert.equal(mapped.length, 1);
  assert.equal(mapped[0].id, 3);
  assert.equal(mapped[0].comment, 'teks kartu');
  assert.equal(mapped[0].page, 7);
  assert.equal(annotations[0].comment, 'teks anotasi');
});

test('kartu basi ber-id mempertahankan status dan aksinya; kartu tanpa anotasi memakai pemilik ruang', () => {
  const dosen = { id: 4, comment: 'Catatan dosen', page: 2, resolutionStatus: 'addressed', userId: 99, isDosen: true };
  const annotations = [dosen];
  const validCards = [
    { id: 4, needsAnnotation: true, text: 'Teks kartu basi', page: 2, ann: dosen },
    { id: 6, needsAnnotation: true, text: 'Teks kartu tanpa anotasi', page: 5, ann: null },
  ];
  const mapped = buildSidebarAnnotations(annotations, validCards, { userId: 10 });
  assert.equal(mapped.length, 2);

  const staleDosen = mapped.find((a) => a.id === 4);
  assert.equal(staleDosen.comment, 'Teks kartu basi');
  assert.equal(staleDosen.resolutionStatus, 'addressed');
  assert.equal(staleDosen.isDosen, true);
  assert.equal(staleDosen.needsAnnotation, true);
  assert.equal(staleDosen.hasAnnotation, true);
  const perm = studentNotePermissions({ canEdit: true, userId: 10, isProgramOwner: true });
  assert.equal(perm.canEdit(staleDosen), false);
  assert.equal(perm.canDelete(staleDosen), false);
  assert.equal(perm.canResolve(staleDosen), true);
  assert.equal(perm.canReply(staleDosen), true);

  const staleOwn = mapped.find((a) => a.id === 6);
  assert.equal(staleOwn.comment, 'Teks kartu tanpa anotasi');
  assert.equal(staleOwn.resolutionStatus, '');
  assert.equal(staleOwn.needsAnnotation, true);
  assert.equal(staleOwn.hasAnnotation, false);
  assert.equal(staleOwn.userId, 10);
  assert.equal(perm.canEdit(staleOwn), true);
  assert.equal(perm.canDelete(staleOwn), true);
});

test('permissions mahasiswa mengikuti server: pemilik, anggota kelompok, resolved, milik sendiri', () => {
  const owner = studentNotePermissions({ canEdit: true, userId: 10, isProgramOwner: true });
  const dosenOpen = { id: 1, userId: 99, isDosen: true, resolutionStatus: 'open' };
  const dosenResolved = { id: 2, userId: 99, isDosen: true, resolutionStatus: 'resolved' };
  const own = { id: 3, userId: 10, isDosen: false, resolutionStatus: 'open' };
  const otherStudent = { id: 4, userId: 11, isDosen: false, resolutionStatus: 'open' };

  assert.equal(owner.canReply(dosenOpen), true);
  assert.equal(owner.canResolve(dosenOpen), true);
  assert.equal(owner.canResolve(dosenResolved), false);
  assert.equal(owner.canEdit(own), true);
  assert.equal(owner.canDelete(own), true);
  assert.equal(owner.canEdit(otherStudent), false);
  assert.equal(owner.canDelete(otherStudent), false);
  assert.equal(owner.canEdit(dosenOpen), false);
  assert.equal(owner.canDelete(dosenOpen), false);

  // Anggota kelompok: boleh mengelola catatan sendiri, tidak boleh balas/tandai selesai.
  const member = studentNotePermissions({ canEdit: true, userId: 11, isProgramOwner: false });
  assert.equal(member.canReply(dosenOpen), false);
  assert.equal(member.canResolve(dosenOpen), false);
  assert.equal(member.canEdit(otherStudent), true);
  assert.equal(member.canDelete(otherStudent), true);

  // Hanya baca: tidak ada aksi tulis.
  const readonly = studentNotePermissions({ canEdit: false, userId: 10, isProgramOwner: true });
  assert.equal(readonly.canReply(dosenOpen), false);
  assert.equal(readonly.canResolve(dosenOpen), false);
  assert.equal(readonly.canEdit(own), false);
  assert.equal(readonly.canDelete(own), false);
});
