import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

import {
  PANEL_WIDTH_DEFAULT,
  PANEL_WIDTH_KEY,
  PANEL_WIDTH_MIN,
  clampPanelWidth,
  maxPanelWidthFor,
  readPanelWidth,
  resizePanelByKey,
  savePanelWidth,
} from '../../resources/js/components/pdf/panelWidth.js';

test('clampPanelWidth membatasi lebar panel pada batas min/max', () => {
  assert.equal(clampPanelWidth(100), PANEL_WIDTH_MIN);
  assert.equal(clampPanelWidth(2000), 760);
  assert.equal(clampPanelWidth(500), 500);
  assert.equal(clampPanelWidth('tidak-valid'), PANEL_WIDTH_DEFAULT);
  assert.equal(clampPanelWidth(null), PANEL_WIDTH_DEFAULT);
  assert.equal(clampPanelWidth(''), PANEL_WIDTH_DEFAULT);
  assert.equal(clampPanelWidth(600, 520), 520);
});

test('resizePanelByKey menggeser lebar dengan panah dan Home/End', () => {
  assert.equal(resizePanelByKey('ArrowLeft', 400), 416);
  assert.equal(resizePanelByKey('ArrowRight', 400), 384);
  assert.equal(resizePanelByKey('ArrowLeft', 400, { shiftKey: true }), 448);
  assert.equal(resizePanelByKey('ArrowLeft', PANEL_WIDTH_MIN), PANEL_WIDTH_MIN + 16);
  assert.equal(resizePanelByKey('ArrowRight', PANEL_WIDTH_MIN), PANEL_WIDTH_MIN);
  assert.equal(resizePanelByKey('Home', 500), PANEL_WIDTH_MIN);
  assert.equal(resizePanelByKey('End', 500, { maxWidth: 620 }), 620);
  assert.equal(resizePanelByKey('Enter', 500), null);
});

test('maxPanelWidthFor menyisakan ruang minimal untuk stage', () => {
  assert.equal(maxPanelWidthFor(1440, 280), 760);
  assert.equal(maxPanelWidthFor(1080, 0), 720);
  assert.equal(maxPanelWidthFor(700, 0), 340);
});

test('lebar panel disimpan dan dibaca dari storage', () => {
  const store = new Map();
  const storage = {
    getItem: (key) => (store.has(key) ? store.get(key) : null),
    setItem: (key, value) => store.set(key, value),
  };
  savePanelWidth(520, storage);
  assert.equal(store.get(PANEL_WIDTH_KEY), '520');
  assert.equal(readPanelWidth(storage), 520);
  assert.equal(readPanelWidth({ getItem: () => { throw new Error('blocked'); } }), PANEL_WIDTH_DEFAULT);
  assert.equal(readPanelWidth({ getItem: () => null }), PANEL_WIDTH_DEFAULT);
});

test('panel kanan punya pemisah yang dapat diseret dan diakses keyboard', () => {
  const room = readFileSync(fileURLToPath(new URL('../../resources/js/components/pdf/AnnotationRoom.jsx', import.meta.url)), 'utf8');
  const css = readFileSync(fileURLToPath(new URL('../../resources/css/annotation-room.css', import.meta.url)), 'utf8');
  assert.match(room, /role="separator"/);
  assert.match(room, /aria-valuenow=\{Math\.round\(panelWidth\)\}/);
  assert.match(room, /onKeyDown=\{handlePanelResizeKeyDown\}/);
  assert.match(css, /\.annotation-room__resizer \{[\s\S]*?cursor: col-resize;/);
  assert.match(css, /\.annotation-room__resizer:focus-visible \{[\s\S]*?outline: 2px solid rgb\(var\(--brand\)\);/);
});
