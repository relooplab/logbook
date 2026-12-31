import assert from 'node:assert/strict';
import test from 'node:test';
import {
  centeredHighlightScrollTop,
  scrollHighlightToCenter,
  HIGHLIGHT_ANCHOR_RATIO,
} from '../../resources/js/components/pdf/scrollHighlightCenter.js';

test('pusat sorotan diletakkan sekitar tengah kontainer (45% tinggi)', () => {
  assert.equal(HIGHLIGHT_ANCHOR_RATIO, 0.45);
  // Kontainer 800 px, halaman mulai 200 px di bawah tepi atas, sorotan 1000–1100 px.
  // target = 0 + 200 + 1000 + 50 − 800 × 0.45 = 890
  assert.equal(
    centeredHighlightScrollTop({
      containerScrollTop: 0,
      containerHeight: 800,
      contentHeight: 5000,
      pageOffset: 200,
      highlightTop: 1000,
      highlightHeight: 100,
    }),
    890,
  );
});

test('posisi dijepit ke batas atas dan bawah dokumen', () => {
  assert.equal(
    centeredHighlightScrollTop({
      containerScrollTop: 0,
      containerHeight: 800,
      contentHeight: 5000,
      pageOffset: -100,
      highlightTop: 0,
      highlightHeight: 20,
    }),
    0,
  );
  assert.equal(
    centeredHighlightScrollTop({
      containerScrollTop: 4100,
      containerHeight: 800,
      contentHeight: 5000,
      pageOffset: 600,
      highlightTop: 900,
      highlightHeight: 40,
    }),
    4200,
  );
  assert.equal(centeredHighlightScrollTop({}), 0);
});

test('scrollHighlightToCenter memanggil pustaka lalu mengoreksi ke tengah', () => {
  const calls = [];
  const container = {
    scrollTop: 0,
    clientHeight: 800,
    scrollHeight: 5000,
    getBoundingClientRect: () => ({ top: 100 }),
    scrollTo: (options) => calls.push(options),
  };
  const pageDiv = { getBoundingClientRect: () => ({ top: 300 }) };
  const viewer = {
    container,
    getPageView: (index) => (index === 1 ? { div: pageDiv, viewport: { height: 1000, width: 700 } } : null),
  };
  const utils = {
    scrollToHighlight: (highlight) => calls.push({ library: highlight.id }),
    getViewer: () => viewer,
  };
  const highlight = {
    id: 'h1',
    position: {
      boundingRect: { x1: 0, y1: 50, x2: 10, y2: 60, width: 100, height: 100, pageNumber: 2 },
    },
  };

  assert.equal(scrollHighlightToCenter(utils, highlight), true);
  assert.deepEqual(calls[0], { library: 'h1' });
  // scaleY = 1000 / 100 = 10 → sorotan 500..600 px; target = 0 + 200 + 500 + 50 − 360 = 390
  assert.equal(calls[1].top, 390);
  assert.equal(calls[1].behavior, 'smooth');
});

test('kembali false tanpa mengganggu pustaka bila halaman belum terpasang', () => {
  const calls = [];
  const container = {
    scrollTop: 0,
    clientHeight: 800,
    scrollHeight: 5000,
    getBoundingClientRect: () => ({ top: 0 }),
    scrollTo: (options) => calls.push(options),
  };
  const utils = {
    scrollToHighlight: (highlight) => calls.push({ library: highlight.id }),
    getViewer: () => ({ container, getPageView: () => null }),
  };
  const highlight = {
    id: 'h2',
    position: { boundingRect: { x1: 0, y1: 10, x2: 5, y2: 12, width: 100, height: 100, pageNumber: 3 } },
  };

  assert.equal(scrollHighlightToCenter(utils, highlight), false);
  assert.deepEqual(calls, [{ library: 'h2' }]);
  assert.equal(scrollHighlightToCenter(null, highlight), false);
});
