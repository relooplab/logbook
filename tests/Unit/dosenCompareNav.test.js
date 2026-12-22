import assert from 'node:assert/strict';
import test from 'node:test';

import {
  NAV_SYNC_PAUSE_MAX_MS,
  NAV_SYNC_SETTLE_MS,
  NAV_SYNC_START_GRACE_MS,
  shouldRunNavigation,
  shouldPauseCompareSync,
  shouldStopCompareSyncPause,
} from '../../resources/js/review/compareNav.js';

test('navigasi hanya berjalan untuk niat pilihan yang baru', () => {
  assert.equal(shouldRunNavigation({ activeKey: null, navTick: 0 }, { activeKey: null, navTick: 0 }), false);
  assert.equal(shouldRunNavigation({ activeKey: null, navTick: 0 }, { activeKey: 'a:7', navTick: 0 }), true);
  assert.equal(shouldRunNavigation({ activeKey: 'a:7', navTick: 2 }, { activeKey: 'a:7', navTick: 2 }), false);
  assert.equal(shouldRunNavigation({ activeKey: 'a:7', navTick: 2 }, { activeKey: 'a:7', navTick: 3 }), true);
  assert.equal(shouldRunNavigation({ activeKey: 'a:7', navTick: 2 }, { activeKey: 'p:9', navTick: 3 }), true);
  assert.equal(shouldRunNavigation({ activeKey: 'a:7', navTick: 2 }, { activeKey: 'p:9', navTick: 2 }), true);
  assert.equal(shouldRunNavigation({ activeKey: 'a:7', navTick: 2 }, { activeKey: null, navTick: 2 }), false);
});

test('pemuatan ulang data, sinkron, atau jeda tidak menjadi niat navigasi', () => {
  const previous = { activeKey: 'p:9', navTick: 4 };
  const next = { activeKey: 'p:9', navTick: 4 };
  assert.equal(shouldRunNavigation(previous, { ...next, points: ['baru'], annotations: ['baru'] }), false);
  assert.equal(shouldRunNavigation(previous, { ...next, syncOn: false, paused: true }), false);
});

test('sinkron hanya dijeda saat banding terbuka, tersedia, dan sinkron aktif', () => {
  assert.equal(shouldPauseCompareSync({ compareOpen: true, compareAvailable: true, syncOn: true }), true);
  assert.equal(shouldPauseCompareSync({ compareOpen: false, compareAvailable: true, syncOn: true }), false);
  assert.equal(shouldPauseCompareSync({ compareOpen: true, compareAvailable: false, syncOn: true }), false);
  assert.equal(shouldPauseCompareSync({ compareOpen: true, compareAvailable: true, syncOn: false }), false);
});

test('jeda sinkron dibersihkan saat sinkron dimatikan atau banding ditutup', () => {
  assert.equal(shouldStopCompareSyncPause({ syncOn: false, comparePaneVisible: true }), true);
  assert.equal(shouldStopCompareSyncPause({ syncOn: true, comparePaneVisible: false }), true);
  assert.equal(shouldStopCompareSyncPause({ syncOn: true, comparePaneVisible: true }), false);
});

test('batas jeda sinkron tetap di bawah 1,4 detik dan watcher lebih pendek', () => {
  assert.equal(NAV_SYNC_PAUSE_MAX_MS, 1400);
  assert.ok(NAV_SYNC_SETTLE_MS < NAV_SYNC_PAUSE_MAX_MS);
  assert.ok(NAV_SYNC_START_GRACE_MS < NAV_SYNC_PAUSE_MAX_MS);
});
