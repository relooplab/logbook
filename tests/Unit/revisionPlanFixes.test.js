import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const workspace = readFileSync(fileURLToPath(new URL('../../resources/js/student-workspace.jsx', import.meta.url)), 'utf8');
const roomCss = readFileSync(fileURLToPath(new URL('../../resources/css/annotation-room.css', import.meta.url)), 'utf8');
const requestsCss = readFileSync(fileURLToPath(new URL('../../resources/css/student-requests.css', import.meta.url)), 'utf8');

test('kolom kiri tidak lagi memakai kartu daftar, komentar muncul lewat tooltip hover', () => {
  assert.equal(workspace.includes('data-parent-comment-block'), false);
  assert.equal(workspace.includes('ParentRequestHighlightBody'), true);
  assert.equal(workspace.includes('data-parent-comment-tooltip'), true);
});

test('penandaan ulang memakai replaceRequestRow dan setelah simpan pindah ke request berikutnya', () => {
  assert.equal(workspace.includes('replaceRequestRow(workingRows'), true);
  assert.equal(workspace.includes('nextRequestAfterSave({ items, savedId: targetRequest.requestId })'), true);
});

test('blok komentar lama memakai penanda nomor dan tooltip tembus pandang', () => {
  assert.equal(workspace.includes('parentPinItems'), true);
  assert.equal(workspace.includes('ariaLabelFor: parentPinAriaLabel'), true);
  assert.equal(workspace.includes('parent-comment-tooltip__num'), true);
  assert.match(roomCss, /\.parent-comment-tooltip[\s\S]*?background: rgb\(var\(--bg-surface\) \/ \.72\);/);
});

test('kartu permintaan kanan memakai nomor komentar yang sama dengan blok lama', () => {
  assert.equal(workspace.includes('parentNumberByRequest'), true);
  assert.equal(workspace.includes('data-comment-number={commentNumber}'), true);
  assert.match(requestsCss, /\.sr-comment-num \{[\s\S]*?margin-inline-start: auto;[\s\S]*?font-variant-numeric: tabular-nums;/);
});

test('kapsul alat PDF memakai latar tembus pandang 75%', () => {
  assert.match(roomCss, /\.annotation-room__capsule \{[\s\S]*?background: rgb\(var\(--bg-surface\) \/ \.75\);/);
  assert.equal(roomCss.includes('.annotation-room__capsule .pdf-tools__zoom-select'), true);
});

test('header Berkas sebelumnya dan Berkas revisi dibedakan warnanya', () => {
  assert.equal(workspace.includes('compare-pane-head--old'), true);
  assert.equal(workspace.includes('compare-pane-head--new'), true);
  assert.match(roomCss, /\.compare-pane-head--old \{[\s\S]*?background: rgb\(var\(--bg-panel\)\);/);
  assert.match(roomCss, /\.compare-pane-head--new \{[\s\S]*?background: rgb\(var\(--brand-light\)\);/);
});

test('header Berkas sebelumnya punya tombol tutup di kanan yang menutup pane banding', () => {
  assert.equal(workspace.includes('data-tool="close-compare-old"'), true);
  assert.equal(workspace.includes('aria-label="Tutup berkas sebelumnya"'), true);
  assert.equal(workspace.includes('className="compare-pane-head__label"'), true);
  assert.match(workspace, /const closeComparePane = useCallback\(\(\) => \{[\s\S]*?setCompareOpen\(false\);[\s\S]*?setParentTip\(null\);[\s\S]*?\[\]\);/);
  assert.match(roomCss, /\.compare-pane-head \{[\s\S]*?display: flex;[\s\S]*?justify-content: space-between;/);
  assert.match(roomCss, /\.compare-pane-head__label \{[\s\S]*?text-overflow: ellipsis;/);
});
