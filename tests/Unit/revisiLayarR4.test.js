import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

import { saveLabel } from '../../resources/js/student/saveState.js';

const student = readFileSync(new URL('../../resources/js/student-workspace.jsx', import.meta.url), 'utf8');

test('R4 localDirty menampilkan Belum disimpan saat status saved atau idle', () => {
  assert.equal(saveLabel({ status: 'saved' }, true), 'Belum disimpan');
  assert.equal(saveLabel({ status: 'idle' }, true), 'Belum disimpan');
  assert.equal(saveLabel({ status: 'saved' }, false), 'Tersimpan');
  assert.equal(saveLabel({ status: 'idle' }, false), '');
  assert.equal(saveLabel({ status: 'saving' }, true), 'Menyimpan…');
  assert.equal(saveLabel({ status: 'dirty' }, true), 'Belum tersimpan');
});

test('R4 label ruang dan kartu memakai localDirty tanpa dispatch EDIT saat mengetik', () => {
  assert.match(student, /saveLabel\(save,\s*localDirty\)/);
  const onChangeLine = student.split('\n').find((line) => line.includes('onChange={(e) => setDraftResponses'));
  assert.ok(onChangeLine, 'baris onChange textarea tanggapan harus ada');
  assert.doesNotMatch(onChangeLine, /dispatch\(/);
});
