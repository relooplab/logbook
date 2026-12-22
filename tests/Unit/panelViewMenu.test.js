import assert from 'node:assert/strict';
import test from 'node:test';

import { viewMenuItems } from '../../resources/js/components/pdf/viewMenuModel.js';

test('menu lihat desktop: Daftar isi & halaman lalu Dua halaman dengan atribut sama', () => {
  const outline = () => {};
  const spread = () => {};
  const items = viewMenuItems({
    leftOpen: true,
    onToggleOutline: outline,
    spreadOn: false,
    onToggleSpread: spread,
    isMobile: false,
    spreadDisabled: false,
    spreadDisabledTitle: 'Matikan mode banding dulu untuk memakai dua halaman',
  });
  assert.equal(items.length, 2);
  assert.deepEqual(
    items.map((item) => ({ key: item.key, label: item.label, tool: item.tool })),
    [
      { key: 'outline', label: 'Daftar isi & halaman', tool: 'toggle-outline' },
      { key: 'spread', label: 'Dua halaman', tool: 'toggle-spread' },
    ],
  );
  assert.equal(items[0].pressed, true);
  assert.equal(items[0].on, true);
  assert.equal(items[0].onClick, outline);
  assert.equal(items[0].icon, 'outline');
  assert.equal(items[1].pressed, false);
  assert.equal(items[1].on, false);
  assert.equal(items[1].onClick, spread);
  assert.equal(items[1].icon, 'spread');
  assert.equal(items[1].disabled, false);
  assert.equal(items[1].title, 'Tampilkan dua halaman berdampingan');
});

test('menu lihat: Dua halaman absen di ponsel, nonaktif saat banding', () => {
  const mobile = viewMenuItems({ leftOpen: false, onToggleOutline: () => {}, spreadOn: false, onToggleSpread: () => {}, isMobile: true });
  assert.deepEqual(mobile.map((item) => item.tool), ['toggle-outline']);

  const disabled = viewMenuItems({
    leftOpen: false,
    onToggleOutline: () => {},
    spreadOn: true,
    onToggleSpread: () => {},
    isMobile: false,
    spreadDisabled: true,
    spreadDisabledTitle: 'Matikan mode banding dulu untuk memakai dua halaman',
  });
  assert.equal(disabled[1].disabled, true);
  assert.equal(disabled[1].title, 'Matikan mode banding dulu untuk memakai dua halaman');
  assert.equal(disabled[1].pressed, true);
});
