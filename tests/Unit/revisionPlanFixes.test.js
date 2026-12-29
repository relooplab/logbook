import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const workspace = readFileSync(fileURLToPath(new URL('../../resources/js/student-workspace.jsx', import.meta.url)), 'utf8');

test('kolom kiri tidak lagi memakai kartu daftar, komentar muncul lewat tooltip hover', () => {
  assert.equal(workspace.includes('data-parent-comment-block'), false);
  assert.equal(workspace.includes('ParentRequestHighlightBody'), true);
  assert.equal(workspace.includes('data-parent-comment-tooltip'), true);
});

test('penandaan ulang memakai replaceRequestRow dan setelah simpan pindah ke request berikutnya', () => {
  assert.equal(workspace.includes('replaceRequestRow(workingRows'), true);
  assert.equal(workspace.includes('nextRequestAfterSave({ items, savedId: targetRequest.requestId })'), true);
});
