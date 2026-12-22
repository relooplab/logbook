import assert from 'node:assert/strict';
import test from 'node:test';

import {
  mergeDraftVersion,
  isStaleDraftVersion,
  isDraftVersionConflict,
  conflictFromResponse,
  isSafeVersionOnlyConflict,
  classifySaveConflict,
  classifyAppendedResponse,
  acceptMissingDraftVersion,
  useServerResult,
  shouldShowConflictArchive,
} from '../../resources/js/components/pdf/draftConflict.js';

test('versi respons lebih rendah diabaikan; versi 0 sah', () => {
  assert.equal(mergeDraftVersion(0, 0), 0);
  assert.equal(mergeDraftVersion(1, 2), 2);
  assert.equal(mergeDraftVersion(3, 2), 3);
  assert.equal(mergeDraftVersion(2, '3'), 3);
  assert.equal(mergeDraftVersion(2, null), 2);
  assert.equal(mergeDraftVersion(2, 'rusak'), 2);
  assert.equal(isStaleDraftVersion(3, 2), true);
  assert.equal(isStaleDraftVersion(3, 3), false);
  assert.equal(isStaleDraftVersion(0, 0), false);
  assert.equal(isStaleDraftVersion(3, null), false);
});

test('hanya 409 reason draft_version dengan objek draft yang dianggap konflik versi', () => {
  assert.equal(isDraftVersionConflict(409, {
    reason: 'draft_version',
    draft: { exists: true, feedback_dosen: 'a', archive_reason: null },
  }), true);
  assert.equal(isDraftVersionConflict(409, { reason: 'draft_version' }), false);
  assert.equal(isDraftVersionConflict(409, { draft: { exists: true } }), false);
  assert.equal(isDraftVersionConflict(409, {
    reason: 'draft_version',
    draft: { exists: true, feedback_dosen: 'a', archive_reason: null },
  }), true);
  assert.equal(isDraftVersionConflict(422, {
    reason: 'draft_version',
    draft: { exists: true, feedback_dosen: 'a', archive_reason: null },
  }), false);
});

test('konflik versi menyimpan keadaan server untuk panel; draft_version 0 tetap terbaca', () => {
  const conflict = conflictFromResponse({
    reason: 'draft_version',
    draft_version: 5,
    draft: { exists: true, feedback_dosen: 'Teks tab lain', archive_reason: 'Arsip server' },
  });
  assert.deepEqual(conflict, {
    version: 5,
    exists: true,
    feedback_dosen: 'Teks tab lain',
    archive_reason: 'Arsip server',
    archive_known: true,
  });

  const zero = conflictFromResponse({
    reason: 'draft_version',
    draft_version: 0,
    draft: { exists: false, feedback_dosen: null, archive_reason: null },
  });
  assert.equal(zero.version, 0);
  assert.equal(zero.exists, false);
  assert.equal(zero.feedback_dosen, '');
  assert.equal(zero.archive_reason, '');
});

test('pengecualian aman hanya bila isi dan alasan arsip server sama persis dengan baseline', () => {
  const same = {
    reason: 'draft_version',
    draft_version: 4,
    draft: { exists: true, feedback_dosen: 'Sama persis', archive_reason: 'Alasan' },
  };
  assert.equal(isSafeVersionOnlyConflict(same, 'Sama persis', 'Alasan'), true);
  assert.equal(isSafeVersionOnlyConflict(same, 'Sama persis', 'Alasan lain'), false);
  assert.equal(isSafeVersionOnlyConflict(same, 'Berbeda', 'Alasan'), false);
  assert.equal(isSafeVersionOnlyConflict({
    reason: 'draft_version',
    draft_version: 4,
    draft: { exists: false, feedback_dosen: null, archive_reason: null },
  }, '', ''), false);

  assert.deepEqual(classifySaveConflict({
    currentVersion: 1,
    data: same,
    baselineText: 'Sama persis',
    baselineArchive: 'Alasan',
  }), { kind: 'safe_retry', version: 4 });
});

test('409 versi dengan isi berbeda menjadi konflik; respons basi diabaikan; 409 lain bukan konflik versi', () => {
  const data = {
    reason: 'draft_version',
    draft_version: 5,
    draft: { exists: true, feedback_dosen: 'Teks tab lain', archive_reason: 'Arsip server' },
  };
  assert.deepEqual(classifySaveConflict({
    currentVersion: 2,
    data,
    baselineText: 'Teks saya',
    baselineArchive: '',
  }), {
    kind: 'conflict',
    conflict: {
      version: 5,
      exists: true,
      feedback_dosen: 'Teks tab lain',
      archive_reason: 'Arsip server',
      archive_known: true,
    },
  });

  assert.deepEqual(classifySaveConflict({
    currentVersion: 6,
    data,
    baselineText: 'Teks tab lain',
    baselineArchive: 'Arsip server',
  }), { kind: 'stale', version: 6 });

  assert.deepEqual(classifySaveConflict({
    currentVersion: 2,
    data: { ok: false, conflict: true, message: 'Siklus berubah' },
    baselineText: '',
    baselineArchive: '',
  }), { kind: 'other' });
});

test('J2: saat lokal kotor, baseline + appended yang cocok (abaikan CRLF/spasi ujung) memakai perilaku sekarang', () => {
  const match = classifyAppendedResponse({
    data: {
      appended: 'BLOCK',
      feedback_dosen: 'Base\r\n\r\nBLOCK   ',
      draft_version: 4,
    },
    localText: 'Lokal',
    baselineText: 'Base',
  });
  assert.equal(match.localDirty, true);
  assert.equal(match.matches, true);
  assert.equal(match.nextLocal, 'Lokal\n\nBLOCK');
  assert.equal(match.nextBaseline, 'Base\r\n\r\nBLOCK   ');
  assert.equal(match.adoptVersion, true);
  assert.equal(match.conflict, null);

  const clean = classifyAppendedResponse({
    data: {
      appended: 'BLOCK',
      feedback_dosen: 'Base\n\nBLOCK',
      draft_version: 5,
    },
    localText: 'Base',
    baselineText: 'Base',
  });
  assert.equal(clean.localDirty, false);
  assert.equal(clean.nextLocal, 'Base\n\nBLOCK');
  assert.equal(clean.nextBaseline, 'Base\n\nBLOCK');
  assert.equal(clean.adoptVersion, true);
  assert.equal(clean.conflict, null);
});

test('J2: saat lokal kotor dan server berbeda, blok tetap ditambahkan tetapi versi/baseline tidak diambil', () => {
  const mismatch = classifyAppendedResponse({
    data: {
      appended: 'BLOCK',
      feedback_dosen: 'Tab lain\n\nBLOCK',
      draft_version: 7,
    },
    localText: 'Lokal',
    baselineText: 'Base',
  });
  assert.equal(mismatch.localDirty, true);
  assert.equal(mismatch.matches, false);
  assert.equal(mismatch.nextLocal, 'Lokal\n\nBLOCK');
  assert.equal(mismatch.nextBaseline, null);
  assert.equal(mismatch.adoptVersion, false);
  assert.deepEqual(mismatch.conflict, {
    version: 7,
    exists: true,
    feedback_dosen: 'Tab lain\n\nBLOCK',
    archive_reason: '',
    archive_known: false,
  });
});

test('onDraftVersion: hanya versi dari missing yang teksnya sama dengan baseline dan tidak lebih rendah', () => {
  assert.equal(acceptMissingDraftVersion({
    feedback_dosen: 'Base', draft_version: 4,
  }, 'Base', 2), 4);
  assert.equal(acceptMissingDraftVersion({
    feedback_dosen: 'Base', draft_version: 1,
  }, 'Base', 4), 4);
  assert.equal(acceptMissingDraftVersion({
    feedback_dosen: 'Tab lain', draft_version: 5,
  }, 'Base', 2), 2);
  assert.equal(acceptMissingDraftVersion({
    feedback_dosen: 'Base', draft_version: null,
  }, 'Base', 2), 2);
});

test('Pakai draf terbaru: sumber J2 tanpa archive_reason tidak mengosongkan alasan arsip lokal', () => {
  const known = useServerResult({
    version: 5,
    exists: true,
    feedback_dosen: 'Server',
    archive_reason: 'Arsip server',
    archive_known: true,
  }, 'Arsip lokal');
  assert.deepEqual(known, {
    text: 'Server',
    archiveReason: 'Arsip server',
    archiveChanged: true,
    status: 'Draf tersimpan',
  });

  const unknown = useServerResult({
    version: 7,
    exists: true,
    feedback_dosen: 'Tab lain',
    archive_reason: '',
    archive_known: false,
  }, 'Arsip lokal');
  assert.deepEqual(unknown, {
    text: 'Tab lain',
    archiveReason: 'Arsip lokal',
    archiveChanged: false,
    status: 'Draf tersimpan',
  });

  const gone = useServerResult({
    version: 8,
    exists: false,
    feedback_dosen: '',
    archive_reason: '',
    archive_known: true,
  }, 'Arsip lokal');
  assert.deepEqual(gone, {
    text: '',
    archiveReason: '',
    archiveChanged: true,
    status: 'Belum ada draf',
  });

  assert.equal(shouldShowConflictArchive({
    exists: true, archive_reason: 'Arsip server', archive_known: true,
  }, 'Arsip lokal'), true);
  assert.equal(shouldShowConflictArchive({
    exists: true, archive_reason: 'Arsip lokal', archive_known: true,
  }, 'Arsip lokal'), false);
  assert.equal(shouldShowConflictArchive({
    exists: true, archive_reason: 'Arsip server', archive_known: false,
  }, 'Arsip lokal'), false);
  assert.equal(shouldShowConflictArchive({
    exists: false, archive_reason: 'Arsip server', archive_known: true,
  }, 'Arsip lokal'), false);
});
