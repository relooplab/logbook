import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

const sidebar = readFileSync(new URL('../../resources/js/components/pdf/AnnotationSidebar.jsx', import.meta.url), 'utf8');
const threads = readFileSync(new URL('../../resources/js/components/review/ReviewThreadPanel.jsx', import.meta.url), 'utf8');
const css = readFileSync(new URL('../../resources/css/annotation-room.css', import.meta.url), 'utf8');

test('baris filter tab Catatan: satu baris (cari + chip Baru + ikon filter)', () => {
  assert.match(sidebar, /annotation-sidebar__filter-row/);
  assert.match(sidebar, /data-filter-quick="open"/);
  assert.match(sidebar, /aria-pressed=\{statusFilter === 'open'\}/);
  assert.match(sidebar, /\{quickStatusLabel\}/);
  assert.match(sidebar, /const statusOptions = statusFilters \|\| \[/);
  assert.match(sidebar, /\['open', 'Baru'\]/);
  assert.match(sidebar, /data-filter-toggle/);
  assert.match(sidebar, /annotation-sidebar__filter-dot/);
  // Chip status lain sudah tidak sejajar dengan kolom cari.
  assert.doesNotMatch(sidebar, /annotation-sidebar__chips" role="group" aria-label="Filter status"/);
});

test('menu ikon filter memuat Status, Jenis, Urutan dan Reset', () => {
  const menu = sidebar.slice(sidebar.indexOf('annotation-sidebar__filter-menu--pop'), sidebar.indexOf('annotation-sidebar__list'));
  assert.match(menu, />Status</);
  assert.match(menu, />Jenis</);
  assert.match(menu, />Urutan</);
  assert.match(menu, /'unresponded'/);
  assert.match(menu, /filter aktif di luar bawaan/);
  assert.match(menu, /resetFilters/);
});

test('tombol Beri tanggapan di kartu: ikon saja + tooltip, buka kotak ketik saat diklik', () => {
  assert.match(sidebar, /className="annotation-text-btn annotation-text-btn--pos annotation-text-btn--icon"/);
  assert.match(sidebar, /aria-label="Beri tanggapan"/);
  assert.match(sidebar, /<span className="annotation-tip" aria-hidden="true">Beri tanggapan<\/span>/);
  assert.match(sidebar, /onClick=\{\(\) => drafts\.startReply\(a\.id\)\}/);
  assert.doesNotMatch(sidebar, /aria-hidden="true" \/> Beri tanggapan/);
});

test('CSS: tooltip ikon, baris filter, dan menu melayang', () => {
  assert.match(css, /\.annotation-sidebar__filter-row \{/);
  assert.match(css, /\.annotation-sidebar__filter-menu--pop \{/);
  assert.match(css, /\.annotation-tip \{/);
  assert.match(css, /\.annotation-text-btn--icon:hover > \.annotation-tip/);
  assert.match(css, /transition-delay: \.22s, \.22s, 0s;/);
});

test('istilah seragam di panel Tanggapan: Beri tanggapan / Ubah tanggapan / Kirim tanggapan', () => {
  assert.match(threads, /'Ubah tanggapan' : 'Beri tanggapan'/);
  assert.match(threads, /'Simpan catatan' : 'Kirim tanggapan'/);
  assert.match(threads, /aria-label=\{draft\.mode === 'catatan' \? 'Catatan' : 'Tanggapan'\}/);
  assert.doesNotMatch(threads, /'Balas'/);
});
