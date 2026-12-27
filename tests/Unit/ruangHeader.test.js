import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

import {
  normalizeMenuSeparators,
  splitHeaderMenuItems,
  viewMenuItems,
} from '../../resources/js/components/pdf/viewMenuModel.js';

const review = readFileSync(new URL('../../resources/js/review-workspace.jsx', import.meta.url), 'utf8');
const shell = readFileSync(new URL('../../resources/js/components/pdf/AnnotationRoom.jsx', import.meta.url), 'utf8');
const roomCss = readFileSync(new URL('../../resources/css/annotation-room.css', import.meta.url), 'utf8');

function cssRuleHas(css, selectorPattern, bodyPattern) {
  const clean = css.replace(/\/\*[\s\S]*?\*\//g, '');
  return [...clean.matchAll(/([^{}]+)\{([^{}]*)\}/g)].some(([, selector, body]) => (
    selector.split(',').some((part) => selectorPattern.test(part.trim()))
    && bodyPattern.test(body)
  ));
}

function themeTokens(css, selectorPattern) {
  const clean = css.replace(/\/\*[\s\S]*?\*\//g, '');
  for (const [, selector, body] of clean.matchAll(/([^{}]+)\{([^{}]*)\}/g)) {
    if (!selector.split(',').some((part) => selectorPattern.test(part.trim()))) continue;
    const tokens = {};
    for (const [, name, value] of body.matchAll(/(--[\w-]+)\s*:\s*([^;]+);/g)) {
      tokens[name] = value.trim();
    }
    return tokens;
  }
  return {};
}

function contrast(rgbA, rgbB) {
  const lum = (rgb) => {
    const channels = rgb.trim().split(/\s+/).map(Number);
    assert.equal(channels.length, 3, rgb);
    const linear = channels.map((x) => {
      const c = x / 255;
      return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * linear[0] + 0.7152 * linear[1] + 0.0722 * linear[2];
  };
  const a = lum(rgbA);
  const b = lum(rgbB);
  return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
}

test('butir viewMenu desktop bertanda header; ponsel tanpa Dua halaman', () => {
  const desktop = viewMenuItems({
    leftOpen: false,
    onToggleOutline: () => {},
    spreadOn: false,
    onToggleSpread: () => {},
    isMobile: false,
  });
  assert.deepEqual(desktop.map((item) => item.tool), ['toggle-outline', 'toggle-spread']);
  assert.ok(desktop.every((item) => item.header === true));

  const mobile = viewMenuItems({
    leftOpen: false,
    onToggleOutline: () => {},
    spreadOn: false,
    onToggleSpread: () => {},
    isMobile: true,
  });
  assert.deepEqual(mobile.map((item) => item.tool), ['toggle-outline']);
  assert.equal(mobile[0].header, true);
});

test('pemilahan header/menu: desktop memisahkan butir header, sempit semua ke menu', () => {
  const items = [
    { key: 'switch-draft', tool: 'switch-file-draft', label: 'Berkas utama (Draf)' },
    { type: 'separator' },
    { key: 'outline', tool: 'toggle-outline', label: 'Daftar isi & halaman', header: true, pressed: true },
    { key: 'spread', tool: 'toggle-spread', label: 'Dua halaman', header: true, disabled: true },
    { type: 'separator' },
    { key: 'pull', tool: 'pull-annotations', label: 'Salin ke Jawaban' },
    { type: 'separator' },
  ];
  const desktop = splitHeaderMenuItems(items, { narrow: false });
  assert.deepEqual(desktop.header.map((item) => item.tool), ['toggle-outline', 'toggle-spread']);
  assert.deepEqual(desktop.menu.map((item) => item.type || item.tool), [
    'switch-file-draft',
    'separator',
    'pull-annotations',
  ]);

  const narrow = splitHeaderMenuItems(items, { narrow: true });
  assert.deepEqual(narrow.header, []);
  assert.deepEqual(narrow.menu.filter((item) => item.type !== 'separator').map((item) => item.tool), [
    'switch-file-draft',
    'toggle-outline',
    'toggle-spread',
    'pull-annotations',
  ]);
  assert.equal(narrow.menu[0].type, undefined);
  assert.notEqual(narrow.menu[narrow.menu.length - 1].type, 'separator');
});

test('pemisah menu: tidak dobel, tidak di awal, tidak di akhir', () => {
  const cleaned = normalizeMenuSeparators([
    { type: 'separator' },
    { tool: 'a' },
    { type: 'separator' },
    { type: 'separator' },
    { tool: 'b' },
    { type: 'separator' },
  ]);
  assert.deepEqual(cleaned.map((item) => item.type || item.tool), ['a', 'separator', 'b']);

  assert.deepEqual(normalizeMenuSeparators([]), []);
  assert.deepEqual(normalizeMenuSeparators([{ type: 'separator' }, { type: 'separator' }]), []);
});

test('header dosen hanya summaryText; progressText tetap di panel keputusan dan detail', () => {
  const start = review.indexOf('const headerActions = (');
  const end = review.indexOf('const toolbar = (', start);
  assert.ok(start >= 0 && end > start, 'blok headerActions ditemukan');
  const headerActions = review.slice(start, end);
  assert.match(headerActions, /data-review-summary-text[^>]*>\{summaryText\}/);
  assert.doesNotMatch(headerActions, /progressText/);
  assert.match(review, /text-\[11px\] text-text-secondary">\{progressText\}/);
  assert.match(review, /data-review-summary-text[^>]*>\{summaryText\} · \{progressText\}/);
});

test('tombol utama dan panel sempit punya title native saat labelnya disembunyikan', () => {
  assert.match(shell, /title=\{narrow \? \(primaryAction\.title \|\| primaryAction\.label\) : undefined\}/);
  assert.match(shell, /const panelLabelHidden = isMobile && !toggleLabelMobile;/);
  assert.match(shell, /title=\{panelLabelHidden \? toggleTitle : undefined\}/);
  assert.match(shell, /aria-label=\{primaryAction\.label\}/);
  assert.match(shell, /aria-label=\{toggleAriaLabel\}/);
});

test('pin nomor anotasi memakai token ruang dan berkontras >= 4,5 di tema terang/gelap', () => {
  const brandBg = /background:\s*rgb\(var\(--brand\)\)/;
  const onBrand = /color:\s*rgb\(var\(--room-on-brand\)\)/;
  assert.ok(cssRuleHas(roomCss, /^\.annotation-room\s+\.annotation-pin$/, brandBg), 'latar pin');
  assert.ok(cssRuleHas(roomCss, /^\.annotation-room\s+\.annotation-pin$/, onBrand), 'teks pin');
  assert.ok(cssRuleHas(roomCss, /^\.annotation-room\s+\.annotation-pin--dom$/, onBrand), 'teks pin DOM');
  for (const [nama, pattern] of [['terang', /^\.annotation-room$/], ['gelap', /^\.dark\s+\.annotation-room$/]]) {
    const tokens = themeTokens(roomCss, pattern);
    assert.ok(tokens['--brand'] && tokens['--room-on-brand'], nama);
    const ratio = contrast(tokens['--brand'], tokens['--room-on-brand']);
    assert.ok(ratio >= 4.5, `${nama}: ${ratio.toFixed(2)}`);
  }
});
