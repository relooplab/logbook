import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

const blade = readFileSync(new URL('../../resources/views/logbook/create.blade.php', import.meta.url), 'utf8');

test('R3 root workspace logbook dirender dengan data-wizard-step awal', () => {
  assert.match(
    blade,
    /<div id="student-workspace-root"[^>]*data-wizard-step="\{\{ \$initialStep \?\? 1 \}\}"/,
  );
});

test('R3 renderSteps memperbarui data-wizard-step dan mengirim event lb-wizard-step', () => {
  assert.match(blade, /var workspaceRootEl = document\.getElementById\('student-workspace-root'\)/);
  const start = blade.indexOf('function renderSteps()');
  assert.ok(start >= 0);
  const end = blade.indexOf('function showStep', start);
  assert.ok(end > start);
  const body = blade.slice(start, end);
  assert.match(body, /workspaceRootEl\.setAttribute\('data-wizard-step', String\(currentStep\)\)/);
  assert.match(body, /window\.dispatchEvent\(new CustomEvent\('lb-wizard-step', \{ detail: \{ step: currentStep \} \}\)\)/);
});

test('R3 goToIncompleteRow membuka langkah 3 lalu memfokuskan baris yang dimaksud', () => {
  const start = blade.indexOf('function goToIncompleteRow()');
  assert.ok(start >= 0);
  const end = blade.indexOf('function workspaceContentReasons', start);
  const body = blade.slice(start, end);
  assert.match(body, /showStep\(3\)/);
  assert.match(body, /setTimeout\([\s\S]*lb-workspace-focus-row/);
});
