import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

import * as workspaceTabs from '../../resources/js/student/workspaceTabs.js';

const student = readFileSync(new URL('../../resources/js/student-workspace.jsx', import.meta.url), 'utf8');
const review = readFileSync(new URL('../../resources/js/review-workspace.jsx', import.meta.url), 'utf8');
const viewer = readFileSync(new URL('../../resources/js/components/PdfViewerApp.jsx', import.meta.url), 'utf8');
const shell = readFileSync(new URL('../../resources/js/components/pdf/AnnotationRoom.jsx', import.meta.url), 'utf8');
const css = readFileSync(new URL('../../resources/css/annotation-room.css', import.meta.url), 'utf8');

const item = { requestId: 1 };
const legacy = { text: 'Perbaiki bab 2' };

test('keputusan panel terbuka saat ruang dibuka: lebar × permintaan × mode', () => {
  assert.equal(typeof workspaceTabs.initialPanelOpen, 'function');
  const initialPanelOpen = workspaceTabs.initialPanelOpen;

  // Revisi layar lebar dengan permintaan baru, lama, atau keduanya: buka panel.
  assert.equal(initialPanelOpen({ mode: 'revision', requiredItems: [item], legacyRequest: null, wide: true }), true);
  assert.equal(initialPanelOpen({ mode: 'revision', requiredItems: [], legacyRequest: legacy, wide: true }), true);
  assert.equal(initialPanelOpen({ mode: 'revision', requiredItems: [item], legacyRequest: legacy, wide: true }), true);

  // Revisi layar lebar tanpa permintaan: tetap tertutup.
  assert.equal(initialPanelOpen({ mode: 'revision', requiredItems: [], legacyRequest: null, wide: true }), false);

  // Layar sempit (<=960 px): panel tidak pernah dibuka otomatis.
  for (const requiredItems of [[item], []]) {
    for (const legacyRequest of [null, legacy]) {
      if (requiredItems.length === 0 && !legacyRequest) continue;
      assert.equal(initialPanelOpen({ mode: 'revision', requiredItems, legacyRequest, wide: false }), false);
    }
  }
  assert.equal(initialPanelOpen({ mode: 'revision', requiredItems: [], legacyRequest: null, wide: false }), false);

  // Logbook tidak pernah membuka panel otomatis.
  for (const wide of [true, false]) {
    for (const requiredItems of [[item], []]) {
      for (const legacyRequest of [null, legacy]) {
        assert.equal(initialPanelOpen({ mode: 'logbook', requiredItems, legacyRequest, wide }), false);
      }
    }
  }

  // Nilai bawaan aman: panel tertutup.
  assert.equal(initialPanelOpen(), false);
  assert.equal(initialPanelOpen({ mode: 'revision', requiredItems: [item] }), false);
});

test('mahasiswa memakai helper panel dan data tab opsional untuk tombol', () => {
  assert.match(student, /import \{[\s\S]*initialPanelOpen[\s\S]*\} from '\.\/student\/workspaceTabs\.js'/);
  assert.match(student, /initialPanelOpen\(/);
  assert.match(student, /buttonLabel:\s*tab\.id === 'second' \? 'Permintaan' : 'Catatan'/);
  assert.match(shell, /buttonLabel/);
  assert.match(shell, /annotation-room__panel-btn-label--mobile/);
  assert.match(css, /\.annotation-room__panel-btn-label--mobile\s*\{[^}]*display:\s*inline/);
});

test('panel ponsel membatasi fokus ke bottom sheet dan tab mendukung panah', () => {
  assert.match(shell, /const panelSheetOpen = narrow && panelOpen/);
  assert.match(shell, /if \(panelSheetOpen && panelRef\.current\) return panelRef\.current/);
  assert.match(shell, /inert=\{panelSheetOpen \? true : undefined\}/);
  assert.match(shell, /ref=\{panelRef\} className="annotation-room__panel"/);
  assert.match(shell, /aria-controls="annotation-room-panel-body"/);
  assert.match(shell, /id="annotation-room-panel-body"/);
  assert.match(shell, /tabIndex=\{active\?\.id === tab\.id \? 0 : -1\}/);
  assert.match(shell, /const toggleCount = active \? \(active\.count \?\? null\) : panelCount/);
  assert.match(css, /@media \(max-width: 370px\)[\s\S]*\.annotation-room__tab \{[\s\S]*white-space: normal/);
});

test('layar dosen dan viewer tidak mengirim data tulisan tombol yang baru', () => {
  assert.doesNotMatch(review, /buttonLabel/);
  assert.doesNotMatch(viewer, /buttonLabel/);
});
