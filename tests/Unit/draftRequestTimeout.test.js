import assert from 'node:assert/strict';
import test from 'node:test';

import {
  DRAFT_REQUEST_TIMEOUT_MS,
  DRAFT_TIMEOUT_MESSAGE,
} from '../../resources/js/components/pdf/draftConflict.js';

test('batas waktu permintaan draf 30 detik dan pesan timeout yang disepakati', () => {
  assert.equal(DRAFT_REQUEST_TIMEOUT_MS, 30000);
  assert.equal(
    DRAFT_TIMEOUT_MESSAGE,
    'Server tidak menjawab dalam 30 detik. Draf mungkin sudah berubah; klik Simpan Draf untuk memeriksa.'
  );
});
