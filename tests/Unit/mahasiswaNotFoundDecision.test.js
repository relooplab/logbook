import assert from 'node:assert/strict';
import test from 'node:test';

import {
  DELETE_STILL_PRESENT_RELOAD_MESSAGE,
  RESPONSE_GONE_MESSAGE,
  deleteCard404Decision,
  saveResponse404Decision,
} from '../../resources/js/student/noteReconcile.js';

test('Simpan tanggapan 404: anotasi dihapus lokal bila sudah tidak ada dan tidak pernah retry', () => {
  assert.equal(RESPONSE_GONE_MESSAGE, 'Anotasi ini sudah tidak ada.');
  const latestGone = { annotations: [{ id: 8, comment: 'Lain' }], rows: [] };
  assert.deepEqual(saveResponse404Decision(latestGone, 7), {
    drop: true,
    message: 'Anotasi ini sudah tidak ada.',
    retry: false,
  });
  assert.deepEqual(saveResponse404Decision(null, 7), {
    drop: true,
    message: 'Anotasi ini sudah tidak ada.',
    retry: false,
  });
  const latestStillThere = { annotations: [{ id: 7, comment: 'Masih ada' }], rows: [] };
  assert.deepEqual(saveResponse404Decision(latestStillThere, 7), {
    drop: false,
    message: 'Anotasi ini sudah tidak ada.',
    retry: false,
  });
});

test('Hapus 404: anotasi masih ada menampilkan pesan muat ulang tanpa retry', () => {
  assert.equal(
    DELETE_STILL_PRESENT_RELOAD_MESSAGE,
    'Catatan belum bisa dihapus; muat ulang halaman lalu coba lagi.',
  );
  const latestPresent = { annotations: [{ id: 7 }], rows: [] };
  assert.deepEqual(deleteCard404Decision(latestPresent, 7), {
    drop: false,
    deleted: false,
    message: 'Catatan belum bisa dihapus; muat ulang halaman lalu coba lagi.',
    retry: false,
  });
});

test('Hapus 404: anotasi sudah tidak ada atau refresh gagal tidak mendaftarkan retry', () => {
  const latestGone = { annotations: [{ id: 8 }], rows: [] };
  assert.deepEqual(deleteCard404Decision(latestGone, 7), {
    drop: false,
    deleted: true,
    message: null,
    retry: false,
  });
  assert.deepEqual(deleteCard404Decision(null, 7), {
    drop: true,
    deleted: true,
    message: null,
    retry: false,
  });
});
