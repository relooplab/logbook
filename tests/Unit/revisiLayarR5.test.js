import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

const blade = readFileSync(new URL('../../resources/views/logbook/create-revisi.blade.php', import.meta.url), 'utf8');
const student = readFileSync(new URL('../../resources/js/student-workspace.jsx', import.meta.url), 'utf8');

test('R5 alasan permintaan lama/tanpa permintaan menjadi tombol dan membuka ruang', () => {
  assert.match(blade, /function goToRequestPanel\(\)/);
  assert.match(blade, /requestPanel:\s*true/);
  const start = blade.indexOf('function updateUploadGate()');
  assert.ok(start >= 0);
  const end = blade.indexOf('function renderStepperProgress', start);
  const body = blade.slice(start, end);
  assert.match(body, /reason\.section === 'requests'/);
  assert.match(body, /requestIds\.length === 0/);
  assert.match(body, /goToFirstMissingRequest\(\)/);
  assert.match(body, /goToRequestPanel\(\)/);
});

test('R5 ruang membuka tab Permintaan dan memfokuskan kontrol untuk requestPanel', () => {
  assert.match(student, /data-workspace-request-panel/);
  const start = student.indexOf('const onFocusRow');
  assert.ok(start >= 0);
  const body = student.slice(start, student.indexOf('useEffect', start));
  assert.match(body, /requestPanel/);
  const effectStart = student.indexOf('if (!focusRowRequest || !roomVisible)');
  assert.ok(effectStart >= 0);
  const effectBody = student.slice(effectStart, student.indexOf('}, [focusRowRequest, roomVisible]);', effectStart));
  assert.match(effectBody, /requestPanel === true/);
  assert.match(effectBody, /data-workspace-request-panel/);
  assert.match(effectBody, /'\[data-panel-tab="second"\]'/);
});
