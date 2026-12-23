import assert from 'node:assert/strict';
import test from 'node:test';

import {
  NOTE_ACTION_TIMEOUT_MS,
  NOTE_ACTION_TIMEOUT_MESSAGE,
  DELETE_STILL_PRESENT_MESSAGE,
  LOCKED_NOTE_MESSAGE,
  isNoteLocked,
  lockNote,
  feedbackNoteForReconcile,
  feedbackNoteReplyPersisted,
  replyTextSnapshot,
  resolvePersistedAfterReload,
  noteFailureMessage,
  draftEntryForLockedNote,
  replyDraftDecisionAfterReload,
  delete404Decision,
} from '../../resources/js/review/noteReconcile.js';
import { DRAFT_TIMEOUT_MESSAGE } from '../../resources/js/components/pdf/draftConflict.js';
import { compareDocForSelectedPoint } from '../../resources/js/review/compare.js';

test('batas waktu aksi catatan dan pesan kunci tersedia', () => {
  assert.equal(NOTE_ACTION_TIMEOUT_MS, 20000);
  assert.equal(LOCKED_NOTE_MESSAGE, 'Muat ulang catatan dulu');
  assert.match(noteFailureMessage('Jaringan gagal — periksa koneksi.', true), /Muat ulang catatan dulu/);
});

test('kunci catatan per id: dedup angka/teks dan tidak mengunci id lain', () => {
  let locked = [];
  assert.equal(isNoteLocked(locked, 7), false);
  locked = lockNote(locked, 7);
  locked = lockNote(locked, '7');
  assert.deepEqual(locked, ['7']);
  assert.equal(isNoteLocked(locked, 7), true);
  assert.equal(isNoteLocked(locked, '7'), true);
  assert.equal(isNoteLocked(locked, 8), false);
  assert.equal(isNoteLocked(null, 7), false);
});

test('catatan katalog pemilih dipetakan ke anotasi: balasan pemilik dan status', () => {
  const note = { id: 5, body: 'Catatan mahasiswa halaman 4.', status: 'resolved' };
  const beforeCatalog = {
    student_notes: [{ ...note, replied_by_me: false }],
    sources: [],
  };
  const beforeNote = beforeCatalog.student_notes[0];
  const beforeAnnotation = feedbackNoteForReconcile(beforeCatalog, beforeNote, 10);
  assert.equal(beforeAnnotation.id, 5);
  assert.equal(beforeAnnotation.resolutionStatus, 'resolved');
  assert.deepEqual(beforeAnnotation.replies, []);

  const afterNote = { ...note, status: 'open', replied_by_me: true };
  const afterCatalog = {
    student_notes: [afterNote],
    sources: [
      {
        id: 'reply:9',
        kind: 'reply',
        body: 'Siap, sudah saya perbaiki.',
        context: 'Catatan mahasiswa: Catatan mahasiswa halaman 4.',
      },
      {
        id: 'reply:10',
        kind: 'reply',
        body: 'Siap, sudah saya perbaiki.',
        context: 'Catatan mahasiswa: Catatan lain.',
      },
    ],
  };
  const afterAnnotation = feedbackNoteForReconcile(afterCatalog, afterNote, 10);
  const baseline = replyTextSnapshot(beforeAnnotation, 'Siap, sudah saya perbaiki.', 10);
  assert.equal(feedbackNoteReplyPersisted(
    beforeNote,
    baseline,
    afterNote,
    afterAnnotation,
    'Siap, sudah saya perbaiki.',
    10,
  ), true);
  assert.equal(feedbackNoteReplyPersisted(
    beforeNote,
    baseline,
    beforeNote,
    beforeAnnotation,
    'Siap, sudah saya perbaiki.',
    10,
  ), false);
  assert.equal(resolvePersistedAfterReload(afterAnnotation, 'resolved'), true);
  assert.equal(resolvePersistedAfterReload(beforeAnnotation, 'resolved'), false);
  assert.equal(feedbackNoteForReconcile(afterCatalog, null, 10), null);
});

test('balasan katalog tanpa sumber tetap dikenali dari replied_by_me', () => {
  const beforeNote = { id: 8, body: 'Catatan.', status: 'open', replied_by_me: false };
  const afterNote = { id: 8, body: 'Catatan.', status: 'open', replied_by_me: true };
  const beforeAnn = feedbackNoteForReconcile({ sources: [] }, beforeNote, 10);
  const afterAnn = feedbackNoteForReconcile({ sources: [] }, afterNote, 10);
  const baseline = replyTextSnapshot(beforeAnn, 'Balasan.', 10);
  assert.equal(feedbackNoteReplyPersisted(beforeNote, baseline, afterNote, afterAnn, 'Balasan.', 10), true);
});

test('pesan timeout aksi catatan tidak memakai pesan draf', () => {
  assert.match(NOTE_ACTION_TIMEOUT_MESSAGE, /Server tidak menjawab/);
  assert.match(NOTE_ACTION_TIMEOUT_MESSAGE, /tersimpan/i);
  assert.equal(NOTE_ACTION_TIMEOUT_MESSAGE.includes('Simpan Draf'), false);
  assert.equal(NOTE_ACTION_TIMEOUT_MESSAGE.includes('30 detik'), false);
  assert.match(DRAFT_TIMEOUT_MESSAGE, /Simpan Draf/);
});

test('draf balasan tidak dibersihkan saat rekonsiliasi gagal dan tetap ada bila belum tersimpan', () => {
  const entry = { replying: true, replyText: 'Teks balasan penting', editing: false, editText: '', editOriginal: '' };
  const lockedView = draftEntryForLockedNote(entry, true);
  assert.equal(lockedView.replying, false);
  assert.equal(lockedView.replyText, 'Teks balasan penting');
  assert.deepEqual(draftEntryForLockedNote(entry, false), entry);
  const baseline = replyTextSnapshot({ id: 7, replies: [] }, 'Teks balasan penting', 10);
  assert.equal(replyDraftDecisionAfterReload({ id: 7, replies: [] }, 'Teks balasan penting', baseline, 10), 'keep');
  assert.equal(replyDraftDecisionAfterReload(
    { id: 7, replies: [{ id: 1, user_id: 10, body: 'Teks balasan penting' }] },
    'Teks balasan penting',
    baseline,
    10,
  ), 'clear');
  assert.equal(replyDraftDecisionAfterReload(null, 'Teks balasan penting', baseline, 10), 'keep');
});

test('keputusan DELETE 404 memakai data muat ulang', () => {
  assert.equal(delete404Decision(null, 7), 'unknown');
  assert.equal(delete404Decision({ annotations: [{ id: 7 }] }, 7), 'present');
  assert.equal(delete404Decision({ annotations: [{ id: 8 }] }, 7), 'gone');
  assert.equal(DELETE_STILL_PRESENT_MESSAGE, 'Catatan masih ada di server; muat ulang lalu coba lagi');
});

test('pilihan poin layar sempit berpindah simetris ke dokumen yang punya target', () => {
  assert.equal(compareDocForSelectedPoint({
    isNarrow: true, compareAvailable: true, showingOld: true,
    oldId: 3, entryId: 4, oldHasTarget: false, newHasTarget: true,
  }), 4);
  assert.equal(compareDocForSelectedPoint({
    isNarrow: true, compareAvailable: true, showingOld: false,
    oldId: 3, entryId: 4, oldHasTarget: true, newHasTarget: false,
  }), 3);
  assert.equal(compareDocForSelectedPoint({
    isNarrow: true, compareAvailable: true, showingOld: false,
    oldId: 3, entryId: 4, oldHasTarget: true, newHasTarget: true,
  }), null);
  assert.equal(compareDocForSelectedPoint({
    isNarrow: true, compareAvailable: true, showingOld: false,
    oldId: 3, entryId: 4, oldHasTarget: false, newHasTarget: false,
  }), null);
  assert.equal(compareDocForSelectedPoint({
    isNarrow: false, compareAvailable: true, showingOld: false,
    oldId: 3, entryId: 4, oldHasTarget: true, newHasTarget: false,
  }), null);
  assert.equal(compareDocForSelectedPoint({
    isNarrow: true, compareAvailable: false, showingOld: false,
    oldId: 3, entryId: 4, oldHasTarget: true, newHasTarget: false,
  }), null);
});
