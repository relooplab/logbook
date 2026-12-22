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
  const remembered = { kind: 'save', version: 4, text: 'Teks A', archive: 'Alasan A' };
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
  const remembered = { kind: 'save', version: 4, text: 'Teks A', archive: 'Alasan A' };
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
  const remembered = { kind: 'save', version: 4, text: 'Teks A', archive: 'Alasan A' };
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
    remembered: { kind: 'save', version: 4, text: 'Teks A', archive: '' },
    data: missingArchive,
  }).match, false);
});

test('R3: draf sudah dibuang cocok hanya untuk ingatan jenis discard', () => {
  const gone = conflictData({ exists: false, version: 7 });
  assert.deepEqual(classifyTimedOutDraftRetry({
    kind: 'discard',
    remembered: { kind: 'discard', version: 6, text: '', archive: '' },
    data: gone,
  }), {
    match: true,
    kind: 'discard',
    version: 7,
  });
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'save',
    remembered: { kind: 'save', version: 6, text: '', archive: '' },
    data: gone,
  }).match, false);
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'discard',
    remembered: { kind: 'discard', version: 4, text: '', archive: '' },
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
    remembered: { kind: 'discard', version: 4, text: 'Teks A', archive: 'Alasan A' },
    data,
  }).match, false);
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'discard',
    remembered: { kind: 'save', version: 6, text: 'Teks A', archive: 'Alasan A' },
    data: conflictData({ exists: false, version: 7 }),
  }).match, false);
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'save',
    remembered: { kind: 'save', version: 4, text: 'Teks A', archive: 'Alasan A' },
    data: { ok: false, reason: 'draft_version', message: 'tanpa draft' },
  }).match, false);
});

test('R4: save cocok hanya bila draft_version persis version + 1', () => {
  const remembered = { kind: 'save', version: 4, text: 'Teks A', archive: 'Alasan A' };
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'save',
    remembered,
    data: conflictData({ version: 5 }),
  }).match, true);
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'save',
    remembered,
    data: conflictData({ version: 4 }),
  }).match, false);
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'save',
    remembered,
    data: conflictData({ version: 6 }),
  }).match, false);
  const missingDataVersion = conflictData();
  delete missingDataVersion.draft_version;
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'save',
    remembered,
    data: missingDataVersion,
  }).match, false);
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'save',
    remembered: { kind: 'save', text: 'Teks A', archive: 'Alasan A' },
    data: conflictData({ version: 5 }),
  }).match, false);
  for (const bad of [undefined, null, '4x', -1, 4.5, Number.NaN]) {
    assert.equal(classifyTimedOutDraftRetry({
      kind: 'save',
      remembered: { ...remembered, version: bad },
      data: conflictData({ version: 5 }),
    }).match, false);
    const dataBad = conflictData({ version: 5 });
    dataBad.draft_version = bad;
    assert.equal(classifyTimedOutDraftRetry({
      kind: 'save',
      remembered,
      data: dataBad,
    }).match, false);
  }
});

test('R4: discard cocok hanya bila draft_version persis version + 1', () => {
  const remembered = { kind: 'discard', version: 6, text: '', archive: '' };
  const gone = (version) => conflictData({ exists: false, version });
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'discard',
    remembered,
    data: gone(7),
  }).match, true);
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'discard',
    remembered,
    data: gone(6),
  }).match, false);
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'discard',
    remembered,
    data: gone(8),
  }).match, false);
  const missingDataVersion = gone(7);
  delete missingDataVersion.draft_version;
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'discard',
    remembered,
    data: missingDataVersion,
  }).match, false);
  assert.equal(classifyTimedOutDraftRetry({
    kind: 'discard',
    remembered: { kind: 'discard', text: '', archive: '' },
    data: gone(7),
  }).match, false);
  for (const bad of [undefined, null, '6x', -1, 6.5, Number.NaN]) {
    assert.equal(classifyTimedOutDraftRetry({
      kind: 'discard',
      remembered: { ...remembered, version: bad },
      data: gone(7),
    }).match, false);
    const dataBad = gone(7);
    dataBad.draft_version = bad;
    assert.equal(classifyTimedOutDraftRetry({
      kind: 'discard',
      remembered,
      data: dataBad,
    }).match, false);
  }
});
