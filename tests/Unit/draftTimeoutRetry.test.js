import assert from 'node:assert/strict';
import test from 'node:test';

import {
  classifyTimedOutDraftRetry,
} from '../../resources/js/components/pdf/draftConflict.js';

function conflictData({
  exists = true,
  text = 'Teks A',
  archive = 'Alasan A',
  version = 5,
} = {}) {
  return {
    ok: false,
    reason: 'draft_version',
    draft_version: version,
    draft: {
      exists,
      feedback_dosen: exists ? text : null,
      archive_reason: exists ? archive : null,
    },
  };
}

test('R3: kecocokan persis teks dan alasan arsip mengenali tulisan sendiri', () => {
  const remembered = { kind: 'save', text: 'Teks A', archive: 'Alasan A' };
  assert.deepEqual(classifyTimedOutDraftRetry({
    kind: 'save',
    remembered,
    data: conflictData(),
  }), {
    match: true,
    kind: 'save',
    version: 5,
    text: 'Teks A',
    archive: 'Alasan A',
  });
});

test('R3: beda satu karakter teks tidak dianggap tulisan sendiri', () => {
  const remembered = { kind: 'save', text: 'Teks A', archive: 'Alasan A' };
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'save',
    remembered,
    data: conflictData({ text: 'Teks B' }),
  }).match, false);
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'save',
    remembered,
    data: conflictData({ text: 'Teks A ' }),
  }).match, false);
});

test('R3: beda alasan arsip (walau teks sama) tidak dianggap tulisan sendiri', () => {
  const remembered = { kind: 'save', text: 'Teks A', archive: 'Alasan A' };
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'save',
    remembered,
    data: conflictData({ archive: 'Alasan B' }),
  }).match, false);
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'save',
    remembered,
    data: conflictData({ archive: '' }),
  }).match, false);
  // Field alasan arsip tidak ada tidak boleh dianggap kosong yang cocok.
  const missingArchive = conflictData();
  delete missingArchive.draft.archive_reason;
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'save',
    remembered: { kind: 'save', text: 'Teks A', archive: '' },
    data: missingArchive,
  }).match, false);
});

test('R3: draf sudah dibuang cocok hanya untuk ingatan jenis discard', () => {
  const gone = conflictData({ exists: false, version: 7 });
  assert.deepEqual(classifyTimedOutDraftRetry({
    kind: 'discard',
    remembered: { kind: 'discard', text: '', archive: '' },
    data: gone,
  }), {
    match: true,
    kind: 'discard',
    version: 7,
  });
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'save',
    remembered: { kind: 'save', text: '', archive: '' },
    data: gone,
  }).match, false);
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'discard',
    remembered: { kind: 'discard', text: '', archive: '' },
    data: conflictData(),
  }).match, false);
});

test('R3: tanpa ingatan atau jenis berbeda tidak pernah mengenali tulisan sendiri', () => {
  const data = conflictData();
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'save',
    remembered: null,
    data,
  }).match, false);
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'save',
    remembered: { kind: 'discard', text: 'Teks A', archive: 'Alasan A' },
    data,
  }).match, false);
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'discard',
    remembered: { kind: 'save', text: 'Teks A', archive: 'Alasan A' },
    data: conflictData({ exists: false, version: 7 }),
  }).match, false);
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'save',
    remembered: { kind: 'save', text: 'Teks A', archive: 'Alasan A' },
    data: { ok: false, reason: 'draft_version', message: 'tanpa draft' },
  }).match, false);
});
