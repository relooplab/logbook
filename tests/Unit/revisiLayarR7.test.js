import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

const student = readFileSync(new URL('../../resources/js/student-workspace.jsx', import.meta.url), 'utf8');

function jsxOpeningTags(block) {
  const tags = [];
  let index = 0;
  while (index < block.length) {
    const match = /<(button|a)\b/.exec(block.slice(index));
    if (!match) break;
    const start = index + match.index;
    let cursor = start + 1;
    let depth = 0;
    let quote = null;
    for (; cursor < block.length; cursor += 1) {
      const ch = block[cursor];
      if (quote) {
        if (ch === quote && block[cursor - 1] !== '\\') quote = null;
        continue;
      }
      if (ch === '"' || ch === "'" || ch === '`') { quote = ch; continue; }
      if (ch === '{') depth += 1;
      else if (ch === '}') depth -= 1;
      else if (ch === '>' && depth === 0) break;
    }
    tags.push(block.slice(start, cursor + 1));
    index = cursor + 1;
  }
  return tags;
}

test('R7 tombol Pakai teks kartu/anotasi di dua tempat punya min-h-11', () => {
  for (const label of ['Pakai teks kartu', 'Pakai teks anotasi']) {
    const regexp = new RegExp(`<button[\\s\\S]*?>${label}</button>`, 'g');
    const matches = student.match(regexp) || [];
    assert.equal(matches.length, 2, `jumlah tombol ${label}`);
    for (const tag of matches) assert.match(tag, /min-h-11/, tag);
  }
});

test('R7 semua tombol dan tautan di kartu permintaan punya min-h-11', () => {
  const start = student.indexOf('const requestPanel = (');
  const end = student.indexOf('const panel = (', start);
  assert.ok(start >= 0 && end > start);
  const block = student.slice(start, end);
  const tags = jsxOpeningTags(block);
  assert.ok(tags.length > 0);
  for (const tag of tags) {
    assert.match(tag, /min-h-11/, `target sentuh < 44px: ${tag.replace(/\s+/g, ' ').slice(0, 140)}`);
  }
});
