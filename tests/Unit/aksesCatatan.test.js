import test from 'node:test';
import assert from 'node:assert/strict';
import { isOtherDosenNote } from '../../resources/js/components/pdf/feedbackModel.js';

test('catatan dosen lain dikenali; catatan sendiri dan mahasiswa tidak', () => {
  assert.equal(isOtherDosenNote({ isDosen: true, userId: 7 }, 8), true);
  assert.equal(isOtherDosenNote({ isDosen: true, userId: 7 }, '7'), false);
  assert.equal(isOtherDosenNote({ isDosen: false, userId: 7 }, 8), false);
});
