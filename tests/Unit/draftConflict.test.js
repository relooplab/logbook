import assert from 'node:assert/strict';
import test from 'node:test';

import {
  STALE_DRAFT_MESSAGE,
  mergeDraftVersion,
  isStaleDraftVersion,
  latestKnownDraftVersion,
  isStaleResponseVersion,
  appendBlockIfMissing,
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
      archive_reason: null,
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
      archive_reason: null,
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
    feedback_dosen: 'Base', draft_version: 4, archive_reason: null,
  }, 'Base', 2), 4);
  assert.equal(acceptMissingDraftVersion({
    feedback_dosen: 'Base', draft_version: 1, archive_reason: null,
  }, 'Base', 4), 4);
  assert.equal(acceptMissingDraftVersion({
    feedback_dosen: 'Tab lain', draft_version: 5, archive_reason: null,
  }, 'Base', 2), 2);
  assert.equal(acceptMissingDraftVersion({
    feedback_dosen: 'Base', draft_version: null, archive_reason: null,
  }, 'Base', 2), 2);
});

test('P1 missing: versi hanya diambil bila teks DAN alasan arsip server sama dengan baseline', () => {
  assert.equal(acceptMissingDraftVersion({
    feedback_dosen: 'Base', draft_version: 5, archive_reason: 'Arsip lama',
  }, 'Base', 2, 'Arsip lama'), 5);
  assert.equal(acceptMissingDraftVersion({
    feedback_dosen: 'Base', draft_version: 5, archive_reason: 'Arsip baru',
  }, 'Base', 2, 'Arsip lama'), 2);
  assert.equal(acceptMissingDraftVersion({
    feedback_dosen: 'Base', draft_version: 5, archive_reason: '',
  }, 'Base', 2, 'Arsip lama'), 2);
  // Field tidak ada diperlakukan tidak diketahui: versi tidak diambil.
  assert.equal(acceptMissingDraftVersion({
    feedback_dosen: 'Base', draft_version: 5,
  }, 'Base', 2, ''), 2);
  assert.equal(acceptMissingDraftVersion({
    feedback_dosen: 'Base', draft_version: 5, archive_reason: null,
  }, 'Base', 2, ''), 5);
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

  // P4: server kosong tetap ditampilkan bila lokal terisi.
  assert.equal(shouldShowConflictArchive({
    exists: true, archive_reason: '', archive_known: true,
  }, 'Arsip lokal'), true);
  assert.equal(shouldShowConflictArchive({
    exists: true, archive_reason: '', archive_known: true,
  }, ''), false);
  assert.equal(shouldShowConflictArchive({
    exists: true, archive_reason: 'Arsip server', archive_known: true,
  }, ''), true);
});

test('P1 appended: alasan arsip server sama baseline memakai perilaku sekarang', () => {
  const clean = classifyAppendedResponse({
    data: {
      appended: 'BLOCK',
      feedback_dosen: 'Base\n\nBLOCK',
      draft_version: 6,
      archive_reason: 'Arsip sama',
    },
    localText: 'Base',
    baselineText: 'Base',
    localArchive: 'Arsip lokal dirty',
    baselineArchive: 'Arsip sama',
  });
  assert.equal(clean.adoptVersion, true);
  assert.equal(clean.adoptArchive, false);
  assert.equal(clean.nextLocal, 'Base\n\nBLOCK');
  assert.equal(clean.nextBaseline, 'Base\n\nBLOCK');
  assert.equal(clean.conflict, null);

  const dirtyMatch = classifyAppendedResponse({
    data: {
      appended: 'BLOCK',
      feedback_dosen: 'Base\n\nBLOCK',
      draft_version: 6,
      archive_reason: 'Arsip sama',
    },
    localText: 'Lokal',
    baselineText: 'Base',
    localArchive: 'Arsip lokal dirty',
    baselineArchive: 'Arsip sama',
  });
  assert.equal(dirtyMatch.adoptVersion, true);
  assert.equal(dirtyMatch.nextLocal, 'Lokal\n\nBLOCK');
  assert.equal(dirtyMatch.nextBaseline, 'Base\n\nBLOCK');
  assert.equal(dirtyMatch.conflict, null);

  const dirtyMismatch = classifyAppendedResponse({
    data: {
      appended: 'BLOCK',
      feedback_dosen: 'Tab lain\n\nBLOCK',
      draft_version: 6,
      archive_reason: 'Arsip sama',
    },
    localText: 'Lokal',
    baselineText: 'Base',
    localArchive: 'Arsip lokal dirty',
    baselineArchive: 'Arsip sama',
  });
  assert.equal(dirtyMismatch.adoptVersion, false);
  assert.equal(dirtyMismatch.nextLocal, 'Lokal\n\nBLOCK');
  assert.equal(dirtyMismatch.nextBaseline, null);
  assert.equal(dirtyMismatch.conflict.archive_known, true);
  assert.equal(dirtyMismatch.conflict.archive_reason, 'Arsip sama');
});

test('P1 appended: alasan arsip server berbeda, lokal bersih, dan aturan teks lolos', () => {
  const cleanText = classifyAppendedResponse({
    data: {
      appended: 'BLOCK',
      feedback_dosen: 'Base\n\nBLOCK',
      draft_version: 8,
      archive_reason: 'Arsip server',
    },
    localText: 'Base',
    baselineText: 'Base',
    localArchive: 'Arsip lama',
    baselineArchive: 'Arsip lama',
  });
  assert.equal(cleanText.adoptVersion, true);
  assert.equal(cleanText.adoptArchive, true);
  assert.equal(cleanText.nextArchive, 'Arsip server');
  assert.equal(cleanText.nextLocal, 'Base\n\nBLOCK');
  assert.equal(cleanText.nextBaseline, 'Base\n\nBLOCK');
  assert.equal(cleanText.conflict, null);

  const dirtyMatch = classifyAppendedResponse({
    data: {
      appended: 'BLOCK',
      feedback_dosen: 'Base\n\nBLOCK',
      draft_version: 8,
      archive_reason: 'Arsip server',
    },
    localText: 'Lokal',
    baselineText: 'Base',
    localArchive: 'Arsip lama',
    baselineArchive: 'Arsip lama',
  });
  assert.equal(dirtyMatch.adoptVersion, true);
  assert.equal(dirtyMatch.adoptArchive, true);
  assert.equal(dirtyMatch.nextArchive, 'Arsip server');
  assert.equal(dirtyMatch.nextLocal, 'Lokal\n\nBLOCK');
  assert.equal(dirtyMatch.nextBaseline, 'Base\n\nBLOCK');
  assert.equal(dirtyMatch.conflict, null);
});

test('P1 appended: alasan arsip server berbeda dan alasan arsip lokal belum tersimpan', () => {
  const dirtyText = classifyAppendedResponse({
    data: {
      appended: 'BLOCK',
      feedback_dosen: 'Tab lain\n\nBLOCK',
      draft_version: 9,
      archive_reason: 'Arsip server',
    },
    localText: 'Lokal',
    baselineText: 'Base',
    localArchive: 'Arsip lokal',
    baselineArchive: 'Arsip lama',
  });
  assert.equal(dirtyText.adoptVersion, false);
  assert.equal(dirtyText.adoptArchive, false);
  assert.equal(dirtyText.nextLocal, 'Lokal\n\nBLOCK');
  assert.equal(dirtyText.nextBaseline, null);
  assert.deepEqual(dirtyText.conflict, {
    version: 9,
    exists: true,
    feedback_dosen: 'Tab lain\n\nBLOCK',
    archive_reason: 'Arsip server',
    archive_known: true,
  });

  const cleanText = classifyAppendedResponse({
    data: {
      appended: 'BLOCK',
      feedback_dosen: 'Base\n\nBLOCK',
      draft_version: 9,
      archive_reason: 'Arsip server',
    },
    localText: 'Base',
    baselineText: 'Base',
    localArchive: 'Arsip lokal',
    baselineArchive: 'Arsip lama',
  });
  assert.equal(cleanText.localDirty, false);
  assert.equal(cleanText.adoptVersion, false);
  assert.equal(cleanText.nextLocal, 'Base\n\nBLOCK');
  assert.equal(cleanText.nextBaseline, null);
  assert.equal(cleanText.conflict.exists, true);
  assert.equal(cleanText.conflict.archive_known, true);
  assert.equal(cleanText.conflict.archive_reason, 'Arsip server');
});

test('P1 appended: field archive_reason tidak ada -> tidak diketahui, versi tidak diambil', () => {
  const clean = classifyAppendedResponse({
    data: { appended: 'BLOCK', feedback_dosen: 'Base\n\nBLOCK', draft_version: 10 },
    localText: 'Base',
    baselineText: 'Base',
    localArchive: 'Arsip lama',
    baselineArchive: 'Arsip lama',
  });
  assert.equal(clean.archiveKnown, false);
  assert.equal(clean.adoptVersion, false);
  assert.equal(clean.nextBaseline, null);
  assert.equal(clean.nextLocal, 'Base\n\nBLOCK');
  assert.equal(clean.conflict, null);

  const dirtyMatch = classifyAppendedResponse({
    data: { appended: 'BLOCK', feedback_dosen: 'Base\n\nBLOCK', draft_version: 10 },
    localText: 'Lokal',
    baselineText: 'Base',
    localArchive: 'Arsip lama',
    baselineArchive: 'Arsip lama',
  });
  assert.equal(dirtyMatch.archiveKnown, false);
  assert.equal(dirtyMatch.adoptVersion, false);
  assert.equal(dirtyMatch.nextBaseline, null);
  assert.equal(dirtyMatch.nextLocal, 'Lokal\n\nBLOCK');
  assert.equal(dirtyMatch.conflict, null);

  const dirtyMismatch = classifyAppendedResponse({
    data: { appended: 'BLOCK', feedback_dosen: 'Tab lain\n\nBLOCK', draft_version: 10 },
    localText: 'Lokal',
    baselineText: 'Base',
    localArchive: 'Arsip lama',
    baselineArchive: 'Arsip lama',
  });
  assert.equal(dirtyMismatch.archiveKnown, false);
  assert.equal(dirtyMismatch.adoptVersion, false);
  assert.equal(dirtyMismatch.conflict.archive_known, false);
  assert.equal(dirtyMismatch.conflict.archive_reason, '');
});

test('P3: versi respons basi diukur dari versi klien atau versi panel', () => {
  assert.equal(STALE_DRAFT_MESSAGE,
    'Draf berubah saat permintaan berjalan. Klik Simpan Draf untuk memeriksa.');
  assert.equal(latestKnownDraftVersion(2, 5), 5);
  assert.equal(latestKnownDraftVersion(6, 5), 6);
  assert.equal(isStaleResponseVersion(5, 2, 4), true);
  assert.equal(isStaleResponseVersion(2, 5, 4), true);
  assert.equal(isStaleResponseVersion(5, 2, 5), false);
  assert.equal(isStaleResponseVersion(2, 5, 6), false);
  assert.equal(isStaleResponseVersion(2, 0, 1), true);
  assert.equal(isStaleResponseVersion(2, 0, 2), false);
  assert.equal(isStaleResponseVersion(2, 0, null), false);
});

test('P3: append basi menambah blok yang belum ada di teks lokal saja', () => {
  assert.equal(appendBlockIfMissing('Base', 'BLOCK'), 'Base\n\nBLOCK');
  assert.equal(appendBlockIfMissing('', 'BLOCK'), 'BLOCK');
  assert.equal(appendBlockIfMissing('Base\n\nBLOCK', 'BLOCK'), 'Base\n\nBLOCK');
  assert.equal(appendBlockIfMissing('Base\r\n\r\nBLOCK   ', 'BLOCK'), 'Base\r\n\r\nBLOCK   ');
  assert.equal(appendBlockIfMissing('Base\n\n1. BLOCK | Hal. 2', 'BLOCK | Hal. 2'),
    'Base\n\n1. BLOCK | Hal. 2');
});
