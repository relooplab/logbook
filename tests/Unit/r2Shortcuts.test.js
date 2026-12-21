import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

import { SHORTCUT_ITEMS, shortcutsFor } from '../../resources/js/components/pdf/shellModel.js';

const room = readFileSync(new URL('../../resources/js/components/pdf/AnnotationRoom.jsx', import.meta.url), 'utf8');
const viewer = readFileSync(new URL('../../resources/js/components/PdfViewerApp.jsx', import.meta.url), 'utf8');
const student = readFileSync(new URL('../../resources/js/student-workspace.jsx', import.meta.url), 'utf8');
const review = readFileSync(new URL('../../resources/js/review-workspace.jsx', import.meta.url), 'utf8');

const keyList = (context) => shortcutsFor(context).map((item) => item.keys);

test('pintasan per konteks hanya memuat yang berfungsi di ruang tersebut', () => {
  // Katalog lengkap tetap tersedia (dipakai sebagai sumber).
  assert.ok(SHORTCUT_ITEMS.some((item) => item.keys === 'J / K'));
  assert.ok(SHORTCUT_ITEMS.some((item) => item.keys.startsWith('Alt+')));

  for (const context of ['viewer', 'mahasiswa', 'dosen']) {
    const keys = keyList(context);
    for (const common of ['T', 'A', 'Ctrl+F', 'Esc', '?']) {
      assert.ok(keys.includes(common), `${context}: ${common}`);
    }
  }

  const viewerKeys = keyList('viewer');
  assert.ok(!viewerKeys.includes('J / K'));
  assert.ok(!viewerKeys.some((k) => k.startsWith('Alt+')));

  const studentKeys = keyList('mahasiswa');
  assert.ok(studentKeys.includes('J / K'));
  assert.ok(!studentKeys.some((k) => k.startsWith('Alt+')));

  const dosenKeys = keyList('dosen');
  assert.ok(dosenKeys.some((k) => k.startsWith('Alt+')));
  assert.ok(!dosenKeys.includes('J / K'));
});

test('wiring: daftar pintasan per konteks diteruskan sebagai prop ke AnnotationRoom', () => {
  assert.match(room, /shortcuts\s*=\s*SHORTCUT_ITEMS/);
  assert.match(room, /items=\{shortcuts\}/);
  assert.match(viewer, /shortcuts=\{shortcutsFor\('viewer'\)\}/);
  assert.match(student, /shortcuts=\{shortcutsFor\('mahasiswa'\)\}/);
  assert.match(review, /shortcuts=\{shortcutsFor\('dosen'\)\}/);
});
