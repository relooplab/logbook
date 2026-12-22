import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

import {
  beginBusy,
  busyKey,
  endBusy,
  isBusyFor,
} from '../../resources/js/components/pdf/noteDraftsModel.js';

test('penanda sibuk per id dan aksi: klaim sinkron hanya sekali', () => {
  let busy = {};
  assert.equal(isBusyFor(busy, 7, 'reply'), false);
  busy = beginBusy(busy, 7, 'reply');
  assert.equal(isBusyFor(busy, 7, 'reply'), true);
  assert.equal(isBusyFor(busy, 7), true);
  assert.equal(isBusyFor(busy, 7, 'edit'), false);
  assert.equal(isBusyFor(busy, 8, 'reply'), false);

  const again = beginBusy(busy, 7, 'reply');
  assert.equal(again, busy, 'klaim kedua untuk id+aksi sama ditolak tanpa mengubah keadaan');
});

test('penanda sibuk bisa dilepas dan aksi lain pada id sama tetap terpisah', () => {
  let busy = beginBusy({}, '12', 'edit');
  busy = beginBusy(busy, '12', 'reply');
  assert.equal(busyKey('12', 'edit') in busy, true);
  assert.equal(isBusyFor(busy, 12, 'edit'), true);
  assert.equal(isBusyFor(busy, 12, 'reply'), true);

  busy = endBusy(busy, 12, 'edit');
  assert.equal(isBusyFor(busy, 12, 'edit'), false);
  assert.equal(isBusyFor(busy, 12, 'reply'), true);
  assert.equal(isBusyFor(busy, 12), true);

  busy = endBusy(busy, 12, 'reply');
  assert.equal(isBusyFor(busy, 12), false);
  assert.deepEqual(busy, {});
  assert.equal(endBusy(busy, 12, 'reply'), busy);
});

test('useNoteDrafts dan AnnotationSidebar memakai penanda sibuk tingkat ruang', () => {
  const hook = readFileSync(new URL('../../resources/js/components/pdf/useNoteDrafts.js', import.meta.url), 'utf8');
  const sidebar = readFileSync(new URL('../../resources/js/components/pdf/AnnotationSidebar.jsx', import.meta.url), 'utf8');
  assert.ok(/isBusy/.test(hook) && /begin/.test(hook) && /end/.test(hook), 'useNoteDrafts menyimpan busy per id+aksi');
  assert.ok(/drafts\.begin\(/.test(sidebar), 'kartu mengklaim busy secara sinkron');
  assert.ok(/drafts\.isBusy\(/.test(sidebar), 'kartu membaca busy tingkat ruang');
  assert.ok(/Mengirim…/.test(sidebar) && /Menyimpan…/.test(sidebar), 'label sibuk tetap tampil');
});
