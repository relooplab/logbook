import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const jsx = readFileSync(new URL('../../resources/js/review-workspace.jsx', import.meta.url), 'utf8');

test('G5-R1: tombol approve Quick Review punya title dan aria-label yang menjelaskan persetujuan', () => {
  // Literal label spec §2 tetap; penjelasan ditambahkan lewat title/aria-label.
  assert.match(jsx, /mode === 'quick' && quick\?\.nextUrl \? 'Simpan & Berikutnya'/);
  assert.match(jsx, /Setujui entri ini dan lanjut ke berikutnya/);
  assert.match(jsx, /Setujui entri ini/);
  assert.match(jsx, /title=\{approveHint\}/);
  assert.match(jsx, /aria-label=\{approveHint\}/);
});
