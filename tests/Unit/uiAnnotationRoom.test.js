import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

import {
  zoomLabel,
  nextZoomScale,
  pageTopScroll,
  computeCompareScroll,
} from '../../resources/js/components/pdf/annotationTools.js';

const student = readFileSync(new URL('../../resources/js/student-workspace.jsx', import.meta.url), 'utf8');
const review = readFileSync(new URL('../../resources/js/review-workspace.jsx', import.meta.url), 'utf8');
const tools = readFileSync(new URL('../../resources/js/components/pdf/PdfTools.jsx', import.meta.url), 'utf8');
const shell = readFileSync(new URL('../../resources/js/components/pdf/AnnotationRoom.jsx', import.meta.url), 'utf8');
const viewer = readFileSync(new URL('../../resources/js/components/PdfViewerApp.jsx', import.meta.url), 'utf8');

test('zoomLabel & nextZoomScale: fit lebar/utuh, persen, langkah 20% dibatasi 10–400%', () => {
  assert.equal(zoomLabel('page-width'), 'Lebar');
  assert.equal(zoomLabel('page-fit'), 'Utuh');
  assert.equal(zoomLabel(1.25), '125%');
  assert.equal(nextZoomScale(1.25, 1, 1.25), 1.45);
  assert.equal(nextZoomScale(1.25, -1, 1.25), 1.05);
  assert.equal(nextZoomScale(0.1, -1, 0.1), 0.1);
  assert.equal(nextZoomScale(4, 1, 4), 4);
  // Saat mode fit, langkah memakai skala viewer aktual.
  assert.equal(nextZoomScale('page-width', 1, 1.5), 1.7);
});

test('computeCompareScroll: proporsional saat tanpa kunci, longgar saat pengikut mentok', () => {
  const un = computeCompareScroll({ fromTop: 500, fromMax: 1000, toMax: 2000 });
  assert.equal(un.top, 1000);
  assert.equal(un.loose, false);
  assert.equal(un.usable, true);

  const locked = computeCompareScroll({ fromTop: 1200, fromLock: 1000, toLock: 100, fromMax: 5000, toMax: 500 });
  assert.equal(locked.top, 300);
  assert.equal(locked.loose, false);

  const loose = computeCompareScroll({ fromTop: 2000, fromLock: 1000, toLock: 100, fromMax: 5000, toMax: 500 });
  assert.equal(loose.top, 500);
  assert.equal(loose.loose, true);

  assert.equal(computeCompareScroll({ fromTop: 10, fromMax: 0, toMax: 0 }).usable, false);
});

test('pageTopScroll: halaman tidak valid/viewer kosong mengembalikan null', () => {
  assert.equal(pageTopScroll(null, 1), null);
  assert.equal(pageTopScroll({ getPageView: () => null, container: {} }, 1), null);
  const viewer = {
    container: { scrollTop: 30, getBoundingClientRect: () => ({ top: 10 }) },
    getPageView: (idx) => (idx === 11 ? { div: { getBoundingClientRect: () => ({ top: 210 }) } } : null),
  };
  assert.equal(pageTopScroll(viewer, 12), 230);
});

test('satu shell dan kontrol PDF dipakai ruang mahasiswa, ruang dosen, dan viewer mandiri', () => {
  for (const src of [student, review]) {
    assert.match(src, /import AnnotationRoom, \{ useAnnotationRoom \} from '\.\/components\/pdf\/AnnotationRoom\.jsx'|import AnnotationRoom from '\.\/components\/pdf\/AnnotationRoom\.jsx'/);
    assert.match(src, /import PdfTools from '\.\/components\/pdf\/PdfTools\.jsx'/);
    assert.match(src, /<AnnotationRoom/);
    assert.match(src, /<PdfTools/);
    if (src === review) {
      // State awal tertutup; ruang dosen membukanya otomatis lewat autoOpenPanelTab (layar lebar).
      assert.match(src, /const \[panelOpen, setPanelOpen\] = useState\(false\)/);
      assert.match(src, /autoOpenPanelTab\(/);
    }
    // Ruang penuh, bukan kotak editor kecil di dalam halaman.
    assert.doesNotMatch(src, /min-h-\[55vh\]|max-h-\[75vh\]|min-h-\[60vh\]/);
  }
  // Panel mahasiswa terbuka otomatis hanya lewat helper saat revisi berpermintaan di layar lebar.
  assert.match(student, /const \[panelOpen, setPanelOpen\] = useState\(\(\) => initialPanelOpen\(/);
  // Viewer mandiri memakai kontrol PDF bersama yang sama.
  assert.match(viewer, /import PdfTools from '\.\/pdf\/PdfTools\.jsx'/);
  assert.match(viewer, /<PdfTools/);
  // Shell penuh: panel dapat ditutup, kembali tanpa submit, overlay modal room.
  assert.match(shell, /data-tool="back"/);
  assert.match(shell, /data-tool="toggle-panel"/);
  assert.match(shell, /aria-expanded=\{panelOpen\}/);
  assert.match(shell, /defaultPanelOpen = false/);
  assert.match(shell, /overlay = null/);
  assert.match(shell, /\{overlay\}/);
  // Kontrol bersama: halaman, zoom, cari, Teks/Area.
  for (const token of ['page-prev', 'page-next', 'page-input', 'zoom-in', 'zoom-out', 'zoom-select', 'mode-text', 'mode-area', 'search-open', 'search-input']) {
    assert.match(tools, new RegExp(`data-tool="${token}"`));
  }
  // Bandingkan: sinkron, tandai lama, kunci manual & posisi sekarang, longgar.
  assert.match(review, /useCompareSync/);
  assert.match(review, /data-tool="toggle-old-marks"/);
  assert.match(review, /data-tool="toggle-sync"/);
  assert.match(review, /data-tool="lock-current"/);
  assert.match(review, /data-tool="lock-manual"/);
  assert.match(review, /data-tool="unlock-pair"/);
  assert.match(review, /lockLoose \? ' · longgar'/);
});
