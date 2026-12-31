import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

import {
  SHELL_TAB_LABELS,
  shellTabs,
  primaryAction,
  markerNumbers,
  SHORTCUT_ITEMS,
  autoOpenPanelTab,
} from '../../resources/js/components/pdf/shellModel.js';

const shell = readFileSync(new URL('../../resources/js/components/pdf/AnnotationRoom.jsx', import.meta.url), 'utf8');
const tools = readFileSync(new URL('../../resources/js/components/pdf/PdfTools.jsx', import.meta.url), 'utf8');
const viewer = readFileSync(new URL('../../resources/js/components/PdfViewerApp.jsx', import.meta.url), 'utf8');
const student = readFileSync(new URL('../../resources/js/student-workspace.jsx', import.meta.url), 'utf8');
const review = readFileSync(new URL('../../resources/js/review-workspace.jsx', import.meta.url), 'utf8');
const pins = readFileSync(new URL('../../resources/js/components/pdf/useMarkerPins.js', import.meta.url), 'utf8');
const roomCss = readFileSync(new URL('../../resources/css/annotation-room.css', import.meta.url), 'utf8');

function cssRuleHas(css, selectorPattern, bodyPattern) {
  const clean = css.replace(/\/\*[\s\S]*?\*\//g, '');
  return [...clean.matchAll(/([^{}]+)\{([^{}]*)\}/g)].some(([, selector, body]) => (
    selector.split(',').some((part) => selectorPattern.test(part.trim()))
    && bodyPattern.test(body)
  ));
}

test('tab panel per peran: Catatan + Tanggapan (dosen) / Permintaan perbaikan (mahasiswa)', () => {
  assert.deepEqual(shellTabs('dosen', { catatanCount: 3, secondCount: 2 }).map((t) => t.label), ['Catatan', 'Tanggapan']);
  assert.deepEqual(shellTabs('mahasiswa', { catatanCount: 2, secondCount: 1 }).map((t) => t.label), ['Catatan', 'Permintaan perbaikan']);
  const tabs = shellTabs('dosen', { catatanCount: 3, secondCount: 2 });
  assert.equal(tabs[0].count, 3);
  assert.equal(tabs[1].count, 2);
  assert.equal(SHELL_TAB_LABELS.dosen.second, 'Tanggapan');
  assert.equal(SHELL_TAB_LABELS.mahasiswa.second, 'Permintaan perbaikan');
});

test('panel dosen terbuka otomatis di layar lebar: Tanggapan bila ada utas, Catatan bila kosong', () => {
  assert.equal(typeof autoOpenPanelTab, 'function');
  assert.equal(autoOpenPanelTab({ roomOpen: true, wide: true, threadCount: 2 }), 'second');
  assert.equal(autoOpenPanelTab({ roomOpen: true, wide: true, threadCount: 0 }), 'catatan');
  assert.equal(autoOpenPanelTab({ roomOpen: true, wide: true, loading: true, threadCount: 0 }), null);
  assert.equal(autoOpenPanelTab({ roomOpen: true, wide: true, loading: true, threadCount: 3 }), 'second');
  assert.equal(autoOpenPanelTab({ roomOpen: true, wide: false, threadCount: 2 }), null);
  assert.equal(autoOpenPanelTab({ roomOpen: false, wide: true, threadCount: 2 }), null);
  assert.equal(autoOpenPanelTab({ roomOpen: true, wide: true, threadCount: 2, alreadyOpened: true }), null);
  assert.equal(autoOpenPanelTab(), null);
  assert.match(review, /autoOpenPanelTab\(/);
});

test('aksi utama per peran: dosen tidak punya aksi utama, mahasiswa selesai/kembali, tanpa aksi baru ubah data', () => {
  assert.equal(primaryAction({ role: 'dosen' }), null);
  assert.equal(primaryAction({ role: 'dosen', finishLabel: 'Selesai menandai' }), null);
  assert.equal(primaryAction({ role: 'dosen', hasFeedback: true }), null);
  const m = primaryAction({ role: 'mahasiswa', finishLabel: 'Selesai menandai' });
  assert.equal(m.label, 'Selesai menandai');
  assert.equal(m.tool, 'return-form');
  assert.equal(primaryAction({ role: 'mahasiswa', finishLabel: null }), null);
});

test('nomor penanda PDF = nomor kartu: urut halaman lalu atas-kiri, stabil per ID', () => {
  const map = markerNumbers([
    { id: 'c', page: 2, x1: 0.2, y1: 0.1 },
    { id: 'b', page: 1, x1: 0.6, y1: 0.4 },
    { id: 'a', page: 1, x1: 0.1, y1: 0.2 },
  ]);
  assert.deepEqual(map, { a: 1, b: 2, c: 3 });
});

test('dialog pintasan memuat T, A, Ctrl+F, J/K, Alt+arrow, Esc, ?', () => {
  const keys = SHORTCUT_ITEMS.map((item) => item.keys).join(' | ');
  for (const token of ['T', 'A', 'Ctrl+F', 'J / K', 'Alt+← / Alt+→', 'Esc', '?']) {
    assert.ok(keys.includes(token), token);
  }
});

test('shell bersama: bilah atas tunggal, kapsul mengambang, panel tab kanan, tanpa footer', () => {
  // Kapsul PDF di dalam area PDF (bukan baris toolbar di atas).
  assert.match(shell, /data-room-capsule/);
  assert.match(shell, /role="toolbar" aria-label="Alat PDF"/);
  assert.doesNotMatch(shell, /className="annotation-room__footer"/);
  // Menu ⋯: bandingkan, unduh, layar penuh, tema, pintasan; dialog pintasan modal.
  for (const tool of ['menu-toggle', 'toggle-compare', 'download-burn', 'fullscreen', 'theme', 'shortcuts']) {
    assert.match(shell, new RegExp(`data-tool="${tool}"`));
  }
  assert.match(shell, /data-shortcuts-dialog/);
  assert.match(shell, /role="tablist"/);
  assert.match(shell, /data-panel-tab=/);
  // Panel di kanan (setelah stage di DOM).
  assert.ok(shell.indexOf('className="annotation-room__stage"') < shell.indexOf('className="annotation-room__panel"'));
  // Toolbar lama 2 baris & footer sudah tidak dirender.
  assert.match(shell, /defaultPanelOpen = false/);
  assert.match(shell, /overlay = null/);
});

test('kontrol PDF: radiogroup Teks/Area dan kapsul tidak menggantikan PdfTools bersama', () => {
  assert.match(tools, /role="radiogroup"/);
  assert.match(tools, /role="radio"/);
  assert.match(tools, /aria-checked=/);
  // Alat lama tetap dapat dijangkau (pencarian, zoom pas lebar/utuh).
  for (const tool of ['search-open', 'zoom-in', 'zoom-out', 'zoom-input', 'zoom-select', 'mode-text', 'mode-area']) {
    assert.match(tools, new RegExp(`data-tool="${tool}"`));
  }
});

test('ponsel: bilah atas memisahkan versi & status, tombol utama ikon punya aria-label; kapsul punya menu zoom', () => {
  assert.match(shell, /annotation-room__title-version/);
  assert.match(shell, /annotation-room__title-status/);
  assert.match(shell, /aria-label=\{primaryAction\.label\}/);
  assert.match(shell, /version = null/);
  assert.match(tools, /data-tool="zoom-menu"/);
  assert.match(tools, /data-zoom-menu/);
  assert.match(tools, /data-tool="zoom-fit-width"/);
  assert.match(tools, /data-tool="zoom-fit-page"/);
  // Key internal legacy tetap, label tampilan Indonesia baku.
  assert.match(readFileSync(new URL('../../resources/js/review/summary.js', import.meta.url), 'utf8'), /\{ key: 'legacy', label: 'Catatan mahasiswa' \}/);
});

test('viewer "Buka PDF", ruang mahasiswa, ruang dosen memakai shell & model yang sama', () => {
  for (const src of [viewer, student, review]) {
    assert.match(src, /<AnnotationRoom/);
    assert.match(src, /<PdfTools/);
    assert.match(src, /panelTabs=/);
  }
  assert.match(viewer, /import AnnotationRoom from '\.\/pdf\/AnnotationRoom\.jsx'/);
  assert.match(viewer, /resolvePrimaryAction/);
  assert.match(viewer, /shellTabs/);
  assert.match(student, /shellTabs/);
  assert.match(review, /shellTabs/);
  // Penanda nomor di PDF memakai nomor kartu.
  assert.match(pins, /markerNumbers/);
  assert.match(pins, /annotation-pin/);
  // Tidak ada footer ruang yang dirender di ketiga pintu masuk.
  for (const src of [viewer, student, review]) {
    assert.doesNotMatch(src, /\bfooter=\{(?!null)/);
  }
});

test('kontras ruang: teks di atas bg-brand-fill dan bg-brand memakai --room-on-brand', () => {
  const onBrand = /color:\s*rgb\(var\(--room-on-brand\)\)/;
  assert.ok(cssRuleHas(roomCss, /^\.annotation-room\s+\.bg-brand$/, onBrand), '.bg-brand');
  assert.ok(cssRuleHas(roomCss, /^\.annotation-room\s+\.bg-brand-fill$/, onBrand), '.bg-brand-fill');
  assert.ok(cssRuleHas(roomCss, /^\.annotation-room\s+\.bg-brand-fill:hover$/, onBrand), 'hover .bg-brand-fill');
  assert.ok(
    cssRuleHas(roomCss, /^\.annotation-room\s+\.hover\\:bg-brand-fill-hover:hover$/, onBrand),
    'hover:bg-brand-fill-hover',
  );
});

test('label ikon menu disembunyikan saat aria-expanded=true, tanpa menyembunyikan panel', () => {
  const hidden = /(opacity:\s*0|visibility:\s*hidden)/;
  assert.ok(
    cssRuleHas(
      roomCss,
      /^\.annotation-room\s+\.annotation-room__tip-host\[aria-haspopup="menu"\]\[aria-expanded="true"\]\s*>\s*\.annotation-room__tip$/,
      hidden,
    ),
    'aturan label menu tersembunyi',
  );
  const clean = roomCss.replace(/\/\*[\s\S]*?\*\//g, '');
  const blanket = [...clean.matchAll(/([^{}]+)\{([^{}]*)\}/g)].some(([, selector]) => (
    selector.split(',').some((part) => {
      const s = part.trim();
      return /\[aria-expanded="true"\]/.test(s)
        && /\.annotation-room__tip\b/.test(s)
        && !/aria-haspopup="menu"/.test(s);
    })
  ));
  assert.equal(blanket, false, 'label panel/daftar isi tetap tampil saat aria-expanded=true');
});
