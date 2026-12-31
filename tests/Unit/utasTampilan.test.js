import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

import {
  GROUP_LABELS,
  messageMeta,
  statusPresentation,
  versionLabel,
} from '../../resources/js/review/threadsModel.js';

const reviewCss = readFileSync(new URL('../../resources/css/review-threads.css', import.meta.url), 'utf8');
const globalCss = readFileSync(new URL('../../public/css/global.css', import.meta.url), 'utf8');
const roomCss = readFileSync(new URL('../../resources/css/annotation-room.css', import.meta.url), 'utf8');

test('pemetaan status kartu ke tulisan GROUP_LABELS dan nada warna', () => {
  assert.deepEqual(statusPresentation('perlu_ditinjau'), { label: GROUP_LABELS.perlu, tone: 'info' });
  assert.deepEqual(statusPresentation('masuk_revisi'), { label: GROUP_LABELS.revisi, tone: 'pending' });
  assert.deepEqual(statusPresentation('selesai'), { label: GROUP_LABELS.selesai, tone: 'success' });
  assert.deepEqual(statusPresentation('catatan'), { label: GROUP_LABELS.catatan, tone: 'neutral' });
  assert.equal(statusPresentation('perlu_ditinjau').label, 'Perlu ditinjau');
  assert.equal(statusPresentation('masuk_revisi').label, 'Masuk permintaan revisi');
  assert.equal(statusPresentation('selesai').label, 'Selesai');
  assert.equal(statusPresentation('catatan').label, 'Catatan');
});

test('status tak dikenal jatuh ke nada info dengan tulisan perlu ditinjau', () => {
  for (const value of [undefined, null, '', 'aneh', 'Perlu_ditinjau', 'masuk_revisi_lain']) {
    assert.deepEqual(statusPresentation(value), { label: GROUP_LABELS.perlu, tone: 'info' });
  }
});

test('versi hanya tampil bila datanya ada', () => {
  assert.equal(versionLabel(null), '');
  assert.equal(versionLabel({}), '');
  assert.equal(versionLabel({ version: null }), '');
  assert.equal(versionLabel({ version: 0 }), '');
  assert.equal(versionLabel({ version: 'bukan' }), '');
  assert.equal(versionLabel({ version: 2 }), 'Versi 2');
  assert.equal(versionLabel({ file_version: 3 }), 'Versi 3');
  assert.equal(versionLabel({ source_file_version: 1 }), 'Versi 1');
});

test('keterangan pesan memakai versi, tanggal DD/MM, dan halaman dari data', () => {
  assert.equal(
    messageMeta(
      { version: 2, at: '2025-10-14T03:00:00+00:00' },
      { page: 3 },
    ),
    'Versi 2 · 14/10/2025 · Hal. 3',
  );
  assert.equal(
    messageMeta(
      { at: '2025-10-14T03:00:00+00:00' },
      { page: null, pageFallback: 'bukti tidak tersedia' },
    ),
    '14/10/2025 · bukti tidak tersedia',
  );
  assert.equal(messageMeta({}), '');
});

function cssBlock(source, selector) {
  const escaped = selector.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  const match = source.match(new RegExp(`(?:^|\\n)\\s*${escaped}\\s*\\{([^}]*)\\}`));
  return match ? match[1] : '';
}

function cssDeclarations(body) {
  const result = {};
  const clean = body.replace(/\/\*[\s\S]*?\*\//g, '');
  for (const part of clean.split(';')) {
    const index = part.indexOf(':');
    if (index === -1) continue;
    result[part.slice(0, index).trim()] = part.slice(index + 1).trim();
  }
  return result;
}

function tokenScope(...bodies) {
  const tokens = {};
  for (const body of bodies) {
    for (const [name, value] of Object.entries(cssDeclarations(body))) {
      if (name.startsWith('--')) tokens[name] = value;
    }
  }
  return tokens;
}

function resolveTokens(value, tokens, seen = new Set()) {
  let current = value;
  for (let pass = 0; pass < 10 && current.includes('var('); pass += 1) {
    current = current.replace(/var\(\s*(--[\w-]+)\s*(?:,\s*([^()]*))?\)/g, (whole, name, fallback) => {
      if (seen.has(name)) return whole;
      const next = tokens[name] ?? fallback;
      return next == null ? whole : next.trim();
    });
  }
  assert.ok(!current.includes('var('), `token tidak dapat diurai: ${value} -> ${current}`);
  return current;
}

function parsedColor(value, tokens) {
  const resolved = resolveTokens(value, tokens);
  const match = resolved.match(/^rgb\(\s*([\d.]+)\s+([\d.]+)\s+([\d.]+)\s*(?:\/\s*([\d.]+))?\s*\)$/);
  assert.ok(match, `format warna tidak dikenal: ${value} -> ${resolved}`);
  return {
    rgb: [Number(match[1]), Number(match[2]), Number(match[3])],
    alpha: match[4] == null ? 1 : Number(match[4]),
  };
}

function blendOver(front, back) {
  return front.rgb.map((channel, i) => channel * front.alpha + back[i] * (1 - front.alpha));
}

function luminance(rgb) {
  const linear = rgb.map((channel) => {
    const value = channel / 255;
    return value <= 0.03928 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
  });
  return 0.2126 * linear[0] + 0.7152 * linear[1] + 0.0722 * linear[2];
}

function contrastRatio(a, b) {
  const first = luminance(a);
  const second = luminance(b);
  return (Math.max(first, second) + 0.05) / (Math.min(first, second) + 0.05);
}

function panelTokens(theme, palette) {
  const dark = theme === 'gelap';
  const bodies = [
    cssBlock(globalCss, ':root'),
    cssBlock(globalCss, '.dark'),
  ];
  if (palette === 'ruang') {
    bodies.push(cssBlock(roomCss, '.annotation-room'), cssBlock(roomCss, '.dark .annotation-room'));
  }
  bodies.push(cssBlock(reviewCss, '.review-threads'), cssBlock(reviewCss, '.dark .review-threads'));
  const tokens = tokenScope(...bodies);
  if (!dark) {
    // Tema terang: buang nilai gelap yang hanya berlaku di bawah .dark.
    return tokenScope(
      cssBlock(globalCss, ':root'),
      ...(palette === 'ruang' ? [cssBlock(roomCss, '.annotation-room')] : []),
      cssBlock(reviewCss, '.review-threads'),
    );
  }
  return tokens;
}

test('garis bawah kartu hanya dihilangkan pada kartu terakhir panel', () => {
  assert.doesNotMatch(
    reviewCss,
    /(?:^|\n)\s*\.review-threads__group-body\s*>\s*\.review-threads__card:last-child\s*\{[^}]*border-bottom\s*:\s*0/,
  );
  assert.match(
    reviewCss,
    /\.review-threads__group:last-child\s+\.review-threads__group-body\s*>\s*\.review-threads__card:last-child\s*\{[^}]*border-bottom\s*:\s*0/,
  );
});

test('kontras lencana dan teks sekunder kartu aktif minimal 4,5:1 di kedua tema dan palet', () => {
  const badgeBody = cssDeclarations(cssBlock(reviewCss, '.review-threads__badge'));
  const metaBody = cssDeclarations(cssBlock(reviewCss, '.review-threads__msg-meta'));
  const activeBody = cssDeclarations(cssBlock(reviewCss, '.review-threads__card--active'));

  for (const theme of ['terang', 'gelap']) {
    for (const palette of ['ruang', 'cadangan']) {
      const tokens = panelTokens(theme, palette);
      const surface = parsedColor('rgb(var(--rt-bg-surface))', tokens);
      const surfaceRgb = blendOver({ ...surface, alpha: 1 }, [255, 255, 255]);
      const active = parsedColor(activeBody.background, tokens);
      const activeBg = blendOver(active, surfaceRgb);

      const badgeText = parsedColor(badgeBody.color, tokens);
      const badgeBg = blendOver(parsedColor(badgeBody.background, tokens), surfaceRgb);
      const badgeOnActive = blendOver(parsedColor(badgeBody.background, tokens), activeBg);
      const badgeRatio = contrastRatio(badgeText.rgb, badgeBg);
      const badgeActiveRatio = contrastRatio(badgeText.rgb, badgeOnActive);
      assert.ok(
        badgeRatio >= 4.5,
        `lencana ${theme}/${palette}: ${badgeRatio.toFixed(2)}:1`,
      );
      assert.ok(
        badgeActiveRatio >= 4.5,
        `lencana kartu aktif ${theme}/${palette}: ${badgeActiveRatio.toFixed(2)}:1`,
      );

      const secondary = parsedColor(metaBody.color, tokens);
      const secondaryRatio = contrastRatio(secondary.rgb, surfaceRgb);
      const secondaryActiveRatio = contrastRatio(secondary.rgb, activeBg);
      assert.ok(
        secondaryRatio >= 4.5,
        `teks sekunder ${theme}/${palette}: ${secondaryRatio.toFixed(2)}:1`,
      );
      assert.ok(
        secondaryActiveRatio >= 4.5,
        `teks sekunder kartu aktif ${theme}/${palette}: ${secondaryActiveRatio.toFixed(2)}:1`,
      );
    }
  }
});
