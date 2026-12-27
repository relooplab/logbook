import assert from 'node:assert/strict';
import test from 'node:test';

import {
  GROUP_LABELS,
  messageMeta,
  statusPresentation,
  versionLabel,
} from '../../resources/js/review/threadsModel.js';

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

test('keterangan pesan memakai versi, tanggal, dan halaman dari data', () => {
  assert.equal(
    messageMeta(
      { version: 2, at: '2025-10-14T03:00:00+00:00' },
      { page: 3 },
    ),
    'Versi 2 · 14 Okt 2025 · Hal. 3',
  );
  assert.equal(
    messageMeta(
      { at: '2025-10-14T03:00:00+00:00' },
      { page: null, pageFallback: 'bukti tidak tersedia' },
    ),
    '14 Okt 2025 · bukti tidak tersedia',
  );
  assert.equal(messageMeta({}), '');
});
