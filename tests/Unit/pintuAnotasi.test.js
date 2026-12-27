import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

const review = readFileSync(new URL('../../resources/js/review-workspace.jsx', import.meta.url), 'utf8');
const viewer = readFileSync(new URL('../../resources/js/components/PdfViewerApp.jsx', import.meta.url), 'utf8');

test('pintu viewer membuka ReviewWorkspace mode detail dan mengonsumsi flag hanya miliknya', () => {
  // Ruang dibuka langsung dari config server (tanpa klik kedua).
  assert.match(review, /config\.openRoom === true/);
  assert.match(review, /const \[roomOpen, setRoomOpen\] = useState\(\(\) => mode === 'quick' \|\| config\.openRoom === true\)/);

  // URL dibersihkan setelah konsumsi: hanya flag buka langsung yang dihapus.
  assert.match(review, /history\.replaceState/);
  assert.match(review, /DIRECT_OPEN_FLAGS = \['buka_ruang', 'open_room'\]/);
  assert.match(review, /searchParams\.delete\(key\)/);
  assert.match(review, /config\.viewerEntry/);
  assert.match(review, /config\.canonicalUrl/);

  // Tujuan kembali khusus konteks viewer/quick review/wizard.
  assert.match(review, /config\.returnUrl/);
  assert.match(review, /window\.location\.href = returnTarget/);
  assert.match(review, /lbta-revisi-autopull:/);
});

test('anchor anotasi, halaman, dan data nyata tetap dipakai di ruang dosen', () => {
  assert.match(review, /#highlight-/);
  assert.match(review, /hashchange/);
  assert.match(review, /threadForAnnotation/);
  assert.match(review, /openThreadFromPdf/);
  assert.match(review, /openAnnotationFromPdf/);
  assert.match(review, /URLSearchParams/);
  assert.match(review, /<ReviewThreadPanel/);
  assert.doesNotMatch(review, /data-utas-inisial=\{|data-utas="request-/);
});

test('viewer lama tetap memakai PdfViewerApp untuk non-reviewer/non-PDF dan menghormati parameter file', () => {
  assert.match(viewer, /new URLSearchParams\(window\.location\.search\)/);
  assert.match(viewer, /get\('file'\)/);
  assert.match(viewer, /activeType/);
  assert.match(viewer, /window\.PDF_VIEWER_DATA/);
});

test('menu Berkas catatan membuka viewer lama mode catatan, bukan berkas mentah', () => {
  assert.match(review, /urls\.catatanViewer/);
  assert.match(review, /href: urls\.catatanViewer/);
  assert.match(review, /label: 'Berkas catatan'/);
  assert.doesNotMatch(review, /href: urls\.catatanPdf/);
});

test('anchor highlight menang atas pemulihan kartu terakhir dari localStorage', () => {
  assert.match(review, /resolveLocationAnchor/);
  assert.match(review, /anchorHashRef\.current \|\| resolveLocationAnchor\(\)/);
  assert.match(review, /if \(!rememberKey \|\| activeKey != null\) return;/);
});
