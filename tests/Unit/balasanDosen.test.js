import assert from 'node:assert/strict';
import test from 'node:test';
import { visibleInstruction } from '../../resources/js/student/reviewLogic.js';

test('teks balasan dosen kosong, spasi saja, atau sama dengan komentar awal tidak tampil', () => {
  assert.equal(visibleInstruction(null), '');
  assert.equal(visibleInstruction({ text: 'Komentar awal.' }), '');
  assert.equal(visibleInstruction({ text: 'Komentar awal.', instruction: '' }), '');
  assert.equal(visibleInstruction({ text: 'Komentar awal.', instruction: '  \n\t ' }), '');
  assert.equal(visibleInstruction({ text: 'Komentar awal.', instruction: ' Komentar awal. ' }), '');
  assert.equal(visibleInstruction({ text: '  Komentar awal.  ', instruction: 'Komentar awal.' }), '');
});

test('teks balasan dosen yang berbeda tampil dengan baris baru dipertahankan', () => {
  assert.equal(
    visibleInstruction({ text: 'Komentar awal.', instruction: ' Baris satu\nBaris dua ' }),
    'Baris satu\nBaris dua'
  );
  assert.equal(visibleInstruction({ text: '', instruction: 'Balasan dosen.' }), 'Balasan dosen.');
  assert.equal(
    visibleInstruction({ text: 'Perbaiki satuan debit.', instruction: 'Instruksi: Perbaiki satuan debit.' }),
    '',
  );
  assert.equal(
    visibleInstruction({ text: 'Perbaiki satuan debit.', instruction: 'Instruksi: Lengkapi juga sumber data.' }),
    'Lengkapi juga sumber data.',
  );
});


test('awalan Instruksi: berulang dibuang sampai teks bersih', () => {
  assert.equal(
    visibleInstruction({ text: 'Perbaiki satuan debit.', instruction: 'Instruksi: Instruksi: Lengkapi sumber data.' }),
    'Lengkapi sumber data.',
  );
  assert.equal(
    visibleInstruction({ text: 'Perbaiki satuan debit.', instruction: 'instruksi : instruksi : Perbaiki satuan debit.' }),
    '',
  );
  assert.equal(
    visibleInstruction({ text: 'Perbaiki satuan debit.', instruction: 'Instruksi: Instruksi:   ' }),
    '',
  );
});
