import assert from 'node:assert/strict';
import test from 'node:test';
import {
  isTypingTarget,
  resolveShortcut,
  lastPointKey,
  saveLastPoint,
  loadLastPoint,
} from '../../resources/js/student/shortcuts.js';

function ev(key, extra = {}) {
  return {
    key,
    ctrlKey: false, metaKey: false, altKey: false, shiftKey: false,
    isComposing: false, defaultPrevented: false, ...extra,
  };
}

function target(tag, extra = {}) {
  const el = { tagName: tag, isContentEditable: false, closest: () => null, ...extra };
  return el;
}

test('isTypingTarget mengenali input, textarea, select, contenteditable, dan role textbox', () => {
  assert.equal(isTypingTarget(target('INPUT')), true);
  assert.equal(isTypingTarget(target('TEXTAREA')), true);
  assert.equal(isTypingTarget(target('SELECT')), true);
  assert.equal(isTypingTarget(target('DIV', { isContentEditable: true })), true);
  assert.equal(isTypingTarget(target('DIV', { closest: (sel) => (sel.includes('contenteditable') ? {} : null) })), true);
  assert.equal(isTypingTarget(target('DIV', { closest: (sel) => (sel.includes('textbox') ? {} : null) })), true);
  assert.equal(isTypingTarget(target('DIV')), false);
  assert.equal(isTypingTarget(null), false);
});

test('pintasan tidak memicu saat mengetik di input/textarea/contenteditable', () => {
  for (const el of [target('INPUT'), target('TEXTAREA'), target('DIV', { isContentEditable: true })]) {
    const e = ev('t', { target: el });
    assert.equal(resolveShortcut(e, { hasSelectableText: true }), null);
    assert.equal(isTypingTarget(el), true);
  }
});

test('pintasan navigasi dan mode hanya aktif pada target non-ketik tanpa modifier', () => {
  const body = target('BODY');
  assert.equal(resolveShortcut(ev('t', { target: body }), { hasSelectableText: true }), 'mode-text');
  assert.equal(resolveShortcut(ev('t', { target: body }), { hasSelectableText: false }), null);
  assert.equal(resolveShortcut(ev('a', { target: body }), { hasSelectableText: true }), 'mode-area');
  assert.equal(resolveShortcut(ev('j', { target: body }), { hasSelectableText: true }), 'next-point');
  assert.equal(resolveShortcut(ev('k', { target: body }), { hasSelectableText: true }), 'prev-point');
  // Fitur fokus sudah dihapus dari UI/dokumen: F tidak lagi memetakan aksi apa pun.
  assert.equal(resolveShortcut(ev('f', { target: body }), { hasSelectableText: true }), null);
  // PDF pindaian (tanpa teks): T tidak mengaktifkan mode teks.
  assert.equal(resolveShortcut(ev('t', { target: body }), { hasSelectableText: false }), null);
  assert.equal(resolveShortcut(ev('j', { target: body, ctrlKey: true }), { hasSelectableText: true }), null);
  assert.equal(resolveShortcut(ev('j', { target: body, isComposing: true }), { hasSelectableText: true }), null);
  assert.equal(resolveShortcut(ev('j', { target: body, defaultPrevented: true }), { hasSelectableText: true }), null);
  assert.equal(resolveShortcut(ev('x', { target: body }), { hasSelectableText: true }), null);
});

test('poin terakhir diingat per akun, entri, dan versi', () => {
  const store = new Map();
  const storage = { getItem: (k) => (store.has(k) ? store.get(k) : null), setItem: (k, v) => store.set(k, String(v)) };
  const keyA = lastPointKey({ userId: 3, entryId: 9, version: 4 });
  const keyB = lastPointKey({ userId: 3, entryId: 9, version: 5 });
  const keyC = lastPointKey({ userId: 4, entryId: 9, version: 4 });
  assert.notEqual(keyA, keyB);
  assert.notEqual(keyA, keyC);
  assert.match(keyA, /^lb-last-point:3:9:4$/);
  saveLastPoint(storage, keyA, 12);
  saveLastPoint(storage, keyB, 15);
  assert.equal(loadLastPoint(storage, keyA), 12);
  assert.equal(loadLastPoint(storage, keyB), 15);
  assert.equal(loadLastPoint(storage, keyC), null);
  saveLastPoint(storage, keyA, 'bad');
  saveLastPoint(storage, keyA, 0);
  assert.equal(loadLastPoint(storage, keyA), 12);
  assert.equal(loadLastPoint(null, keyA), null);
});
