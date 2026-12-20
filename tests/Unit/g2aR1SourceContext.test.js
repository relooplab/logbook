import assert from 'node:assert/strict';
import test from 'node:test';
import { sourceContext } from '../../resources/js/student/sourceContext.js';

const projection = {
  entry: { id: 11, parent_entry_id: 10 },
  documents: [
    {
      entry_id: 10,
      file_version: 2,
      has_file: true,
      pdf_url: '/logbook/10/pdf?v=2',
      viewer_url: '/logbook/10/pdf/viewer?v=2',
    },
  ],
};

const validItem = {
  requestId: 3,
  text: 'Perbaiki satuan pada tabel.',
  source: {
    source_entry_id: 10,
    source_file_version: 2,
    source_link_valid: true,
    page_number: 4,
  },
};

test('konteks sumber valid menunjuk dokumen, halaman, versi, dan URL', () => {
  const ctx = sourceContext(projection, validItem);
  assert.equal(ctx.available, true);
  assert.equal(ctx.doc.entry_id, 10);
  assert.equal(ctx.doc.file_version, 2);
  assert.equal(ctx.page, 4);
  assert.equal(ctx.text, 'Perbaiki satuan pada tabel.');
  assert.match(ctx.url, /\/logbook\/10\/pdf\?v=2/);
  assert.match(ctx.url, /#page=4/);
  assert.equal(ctx.reason, null);
});

test('dokumen sumber yang hilang atau tanpa berkas tidak tersedia tetapi teks tetap ada', () => {
  const missing = sourceContext(
    { ...projection, documents: [] },
    validItem,
  );
  assert.equal(missing.available, false);
  assert.equal(missing.url, null);
  assert.equal(missing.text, 'Perbaiki satuan pada tabel.');
  assert.match(missing.reason, /tidak tersedia/i);

  const noFile = sourceContext(
    { ...projection, documents: [{ entry_id: 10, has_file: false }] },
    validItem,
  );
  assert.equal(noFile.available, false);
  assert.equal(noFile.url, null);
  assert.match(noFile.reason, /tidak tersedia/i);
});

test('link sumber tidak sah tidak memakai dokumen dan menampilkan teks tersimpan', () => {
  const invalid = sourceContext(projection, {
    ...validItem,
    source: { ...validItem.source, source_link_valid: false },
  });
  assert.equal(invalid.available, false);
  assert.equal(invalid.doc, null);
  assert.equal(invalid.url, null);
  assert.equal(invalid.text, 'Perbaiki satuan pada tabel.');
  assert.match(invalid.reason, /tidak tersedia/i);
});

test('pesan revisi umum tanpa permintaan menampilkan teks tanpa dokumen', () => {
  const generic = sourceContext(projection, { requestId: null, text: 'Lengkapi pembahasan dan kesimpulan.', source: null });
  assert.equal(generic.available, false);
  assert.equal(generic.url, null);
  assert.equal(generic.page, null);
  assert.equal(generic.text, 'Lengkapi pembahasan dan kesimpulan.');
  assert.ok(generic.reason);
});
