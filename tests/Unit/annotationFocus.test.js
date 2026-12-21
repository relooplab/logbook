import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync, existsSync } from 'node:fs';

import {
  trapTargetIndex,
  backgroundSiblings,
  applyBackgroundInert,
  focusScopeElement,
  FOCUSABLE_SELECTOR,
} from '../../resources/js/components/pdf/annotationFocus.js';

const shellPath = new URL('../../resources/js/components/pdf/AnnotationRoom.jsx', import.meta.url);
const shell = readFileSync(shellPath, 'utf8');

test('trapTargetIndex: Tab/Shift+Tab berputar di ujung daftar fokus', () => {
  // Di tengah daftar: biarkan browser berpindah default (tetap di dalam room).
  assert.equal(trapTargetIndex(5, 2, false), null);
  assert.equal(trapTargetIndex(5, 2, true), null);
  // Ujung: berputar.
  assert.equal(trapTargetIndex(5, 4, false), 0);
  assert.equal(trapTargetIndex(5, 0, true), 4);
  // Fokus di luar daftar / di luar room: tarik ke dalam.
  assert.equal(trapTargetIndex(5, -1, false), 0);
  assert.equal(trapTargetIndex(5, -1, true), 4);
  // Tidak ada elemen fokus: -1 (fokuskan container room).
  assert.equal(trapTargetIndex(0, -1, false), -1);
  assert.equal(trapTargetIndex(0, -1, true), -1);
});

test('backgroundSiblings: semua sibling leluhur sampai body, tanpa rantai room', () => {
  const body = { children: [] };
  const make = (name, parent, children = []) => {
    const el = { name, parentElement: parent, children };
    children.forEach((c) => { c.parentElement = el; });
    return el;
  };
  const siblingAtMount = { name: 'page-content' };
  const room = { name: 'room' };
  const mount = make('mount', null, [siblingAtMount, room]);
  const root = make('root', null, [mount]);
  const siblingAtRoot = { name: 'page-header' };
  root.children = [siblingAtRoot, mount];
  mount.parentElement = root;
  const siblingAtBody = { name: 'scripts' };
  body.children = [root, siblingAtBody];
  root.parentElement = body;
  room.ownerDocument = { body };

  const got = backgroundSiblings(room).map((el) => el.name).sort();
  assert.deepEqual(got, ['page-content', 'page-header', 'scripts']);
  // Room dan para leluhurnya tidak pernah ditandai latar.
  for (const el of backgroundSiblings(room)) {
    assert.ok(![room, mount, root, body].includes(el));
  }
});

test('applyBackgroundInert menandai sibling latar lalu memulihkan atribut persis', () => {
  const attrs = new Map();
  const make = (name) => ({
    name,
    parentElement: null,
    children: [],
    ownerDocument: null,
    getAttribute: (k) => (attrs.has(name + ':' + k) ? attrs.get(name + ':' + k) : null),
    setAttribute: (k, v) => { attrs.set(name + ':' + k, String(v)); },
    removeAttribute: (k) => { attrs.delete(name + ':' + k); },
    hasAttribute: (k) => attrs.has(name + ':' + k),
  });
  const body = make('body');
  const root = make('root');
  const mount = make('mount');
  const sibling = make('page-content');
  const room = make('room');
  const script = make('scripts');
  const link = (parent, child) => { child.parentElement = parent; parent.children.push(child); };
  link(body, root);
  link(body, script);
  link(root, mount);
  link(mount, sibling);
  link(mount, room);
  room.ownerDocument = { body };
  script.setAttribute('aria-hidden', 'false');

  const restore = applyBackgroundInert(room, body);
  assert.equal(sibling.hasAttribute('inert'), true);
  assert.equal(sibling.getAttribute('aria-hidden'), 'true');
  assert.equal(script.hasAttribute('inert'), true);
  assert.equal(script.getAttribute('aria-hidden'), 'true');
  assert.equal(room.hasAttribute('inert'), false);

  restore();
  assert.equal(sibling.hasAttribute('inert'), false);
  assert.equal(sibling.getAttribute('aria-hidden'), null);
  assert.equal(script.hasAttribute('inert'), false);
  // Nilai lama dikembalikan apa adanya, bukan sekadar dihapus.
  assert.equal(script.getAttribute('aria-hidden'), 'false');
});

test('focusScopeElement memakai overlay room sebagai scope fokus bila ada', () => {
  const overlay = { name: 'overlay' };
  const shell = { name: 'shell', querySelector: (sel) => (sel === '[data-room-overlay]' ? overlay : null) };
  assert.equal(focusScopeElement(shell), overlay);
  const plain = { name: 'shell', querySelector: () => null };
  assert.equal(focusScopeElement(plain), plain);
  assert.equal(focusScopeElement(null), null);
});

test('AnnotationRoom: focus trap + latar inert/aria-hidden terpasang di shell modal', () => {
  assert.ok(existsSync(new URL('../../resources/js/components/pdf/annotationFocus.js', import.meta.url)));
  // Shell memakai helper focus trap dan inert (bukan hanya aria-modal).
  assert.match(shell, /import \{[^}]*applyBackgroundInert[^}]*getFocusableElements[^}]*trapTargetIndex[^}]*\} from '\.\/annotationFocus\.js'/);
  assert.match(shell, /role="dialog"/);
  assert.match(shell, /aria-modal="true"/);
  assert.match(shell, /getFocusableElements\(scope\)/);
  assert.match(shell, /focusScopeElement\(shell\)/);
  assert.match(shell, /applyBackgroundInert\(shell\)/);
  assert.match(shell, /event\.key !== 'Tab'/);
  assert.match(shell, /event\.shiftKey/);
  // Selector fokus mencakup kontrol form, tautan, dan area PDF yang dapat difokus.
  for (const token of ['button', 'input', 'select', 'textarea', 'a[href]', '[tabindex]', 'iframe']) {
    assert.ok(FOCUSABLE_SELECTOR.includes(token), token);
  }
  // Pembersihan inert harus dikembalikan oleh effect (cleanup function).
  assert.match(shell, /return applyBackgroundInert\(shell\)/);
});
