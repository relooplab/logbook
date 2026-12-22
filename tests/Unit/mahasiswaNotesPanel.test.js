import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

import {
  partitionCards,
  buildSidebarAnnotations,
  studentNotePermissions,
} from '../../resources/js/student/notesPanel.js';

const student = readFileSync(new URL('../../resources/js/student-workspace.jsx', import.meta.url), 'utf8');

test('kartu dengan anotasi sah masuk sidebar; tanpa anotasi sah masuk kelompok tandai ulang', () => {
  const valid = { id: 3, needsAnnotation: false, ann: { id: 3, comment: 'sah' }, row: { perbaikan: 'sah' }, text: 'sah' };
  const noId = { id: null, needsAnnotation: true, ann: null, row: { row_id: 'r1', perbaikan: 'lama' }, text: 'lama' };
  const stale = { id: 4, needsAnnotation: true, ann: { id: 4, comment: 'basi' }, row: { row_id: 'r2', perbaikan: 'basi' }, text: 'basi' };
  const orphanAnn = { id: 5, needsAnnotation: false, ann: null, row: {}, text: 'tanpa anotasi' };
  const { validCards, relinkCards } = partitionCards([valid, noId, stale, orphanAnn]);
  assert.deepEqual(validCards.map((c) => c.id), [3]);
  assert.deepEqual(relinkCards.map((c) => c.id), [null, 4, 5]);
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

test('ruang mahasiswa memakai panel bersama, draft tingkat ruang, dan menu lihat PDF', () => {
  assert.match(student, /import AnnotationSidebar from '\.\/components\/pdf\/AnnotationSidebar\.jsx'/);
  assert.match(student, /import OutlinePane from '\.\/components\/pdf\/OutlinePane\.jsx'/);
  assert.match(student, /import useNoteDrafts from '\.\/components\/pdf\/useNoteDrafts\.js'/);
  assert.match(student, /import useSpreadMode from '\.\/components\/pdf\/useSpreadMode\.js'/);
  assert.match(student, /import \{ viewMenuItems \} from '\.\/components\/pdf\/viewMenu\.jsx'/);
  assert.match(student, /const noteDrafts = useNoteDrafts\(\)/);
  assert.match(student, /<AnnotationSidebar/);
  assert.match(student, /noteDrafts=\{noteDrafts\}/);
  assert.match(student, /renderCardExtra=/);
  assert.match(student, /cardProps=/);
  assert.match(student, /listHeader=/);
  assert.match(student, /emptyHint=/);
  assert.match(student, /permissions=\{permissions\}/);
  assert.match(student, /busy=\{anyBusy\}/);
  assert.match(student, /<OutlinePane/);
  assert.match(student, /useSpreadMode\(/);
  assert.match(student, /viewMenuItems\(/);
  assert.match(student, /Perlu ditandai ulang/);
  assert.match(student, /id="workspace-panel-aside"/);
  assert.match(student, /id="workspace-cards"/);
  assert.match(student, /id="workspace-category"/);
  assert.match(student, /urls\.update/);
  assert.doesNotMatch(student, /function CardItem\(/);
});
