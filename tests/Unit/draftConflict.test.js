import assert from 'node:assert/strict';
import test from 'node:test';

import {
  STALE_DRAFT_MESSAGE,
  mergeDraftVersion,
  isStaleDraftVersion,
  latestKnownDraftVersion,
  isStaleResponseVersion,
  isDraftVersionConflict,
  conflictFromResponse,
  isSafeVersionOnlyConflict,
  classifySaveConflict,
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
