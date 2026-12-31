import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

import {
  initialViewerPanelTab,
  normalizeRepairRequests,
  repairRequestScrollPlan,
  repairRequestTarget,
} from '../../resources/js/components/pdf/readOnlyModel.js';

const viewer = readFileSync(new URL('../../resources/js/components/PdfViewerApp.jsx', import.meta.url), 'utf8');
const sidebar = readFileSync(new URL('../../resources/js/components/pdf/AnnotationSidebar.jsx', import.meta.url), 'utf8');
const tools = readFileSync(new URL('../../resources/js/components/pdf/PdfTools.jsx', import.meta.url), 'utf8');
const reviewThreads = readFileSync(new URL('../../resources/js/components/review/ReviewThreadPanel.jsx', import.meta.url), 'utf8');

test('readOnly dari server menjadi penentu baca saja di JS', () => {
  assert.match(viewer, /const readOnly = DATA\.readOnly === true;/);
  assert.doesNotMatch(viewer, /DATA\.(?:requests|repair_requests|read_only)/);
  assert.match(viewer, /normalizeRepairRequests\(DATA\.repairRequests\)/);
});

test('normalisasi permintaan: teks, halaman, nama dosen, catatan mahasiswa, lokasi', () => {
  const items = normalizeRepairRequests([
    {
      id: 7,
      text: ' Perbaiki tabel. ',
      author_name: ' Dr. Ani ',
      page_number: '4',
      location: { x1: '0.1', y1: '0.2', x2: '0.3', y2: '0.4' },
      student_note: ' Catatan mahasiswa. ',
    },
    {
      id: 8,
      text: 'Pesan umum dosen.',
      author_name: '',
      page_number: null,
      location: null,
      is_general: true,
    },
  ]);

  assert.equal(items.length, 2);
  assert.equal(items[0].text, ' Perbaiki tabel. ');
  assert.equal(items[0].page_number, 4);
  assert.equal(items[0].author_name, 'Dr. Ani');
  assert.equal(items[0].student_note, 'Catatan mahasiswa.');
  assert.equal(items[0].location_available, true);
  assert.equal(items[0].location.x1, 0.1);
  assert.equal(items[0].is_general, false);

  assert.equal(items[1].page_number, null);
  assert.equal(items[1].location, null);
  assert.equal(items[1].location_available, false);
  assert.equal(items[1].is_general, true);
  assert.equal(items[1].author_name, 'Dosen');
});

test('target gulir: halaman/lokasi dipakai, permintaan umum tanpa lokasi tidak bertaut', () => {
  assert.deepEqual(
    repairRequestTarget({ page_number: 3, location: { x1: 0, y1: 0.2, x2: 0.3, y2: 0.4 } }),
    { page: 3, location: { x1: 0, y1: 0.2, x2: 0.3, y2: 0.4 } },
  );
  assert.deepEqual(repairRequestTarget({ page_number: 3, location: null }), {
    page: 3,
    location: null,
  });
  assert.equal(repairRequestTarget({ page_number: null, location: null, is_general: true }), null);
  assert.equal(repairRequestTarget(null), null);
});

test('keputusan gulir permintaan: sumber entri ini, induk + banding, atau tidak bisa diklik', () => {
  const own = { page_number: 4, location: { x1: 0, y1: 0.1, x2: 0.2, y2: 0.3 }, source_entry_id: 10 };
  const parent = { page_number: 6, location: null, source_entry_id: 9 };

  // Sumber = entri ini: gulir viewer utama; catatan meminta pindah ke berkas utama dulu.
  const main = repairRequestScrollPlan(own, {
    entryId: 10,
    parentEntryId: 9,
    compareOpen: false,
    activeType: 'draft',
    hasMainFile: true,
  });
  assert.equal(main.mode, 'main');
  assert.equal(main.switchToMain, false);
  assert.equal(main.target.page, 4);
  const fromCatatan = repairRequestScrollPlan(own, {
    entryId: 10,
    parentEntryId: 9,
    compareOpen: false,
    activeType: 'catatan',
    hasMainFile: true,
  });
  assert.equal(fromCatatan.mode, 'main');
  assert.equal(fromCatatan.switchToMain, true);

  // Sumber = entri induk + panel banding terbuka: gulir panel banding.
  const compare = repairRequestScrollPlan(parent, {
    entryId: 10,
    parentEntryId: 9,
    compareOpen: true,
    activeType: 'draft',
    hasMainFile: true,
  });
  assert.equal(compare.mode, 'compare');
  assert.equal(compare.target.page, 6);

  // Selain itu: tidak bisa diklik dan menulis pesan lokasi berkas sebelumnya.
  const closed = repairRequestScrollPlan(parent, {
    entryId: 10,
    parentEntryId: 9,
    compareOpen: false,
    activeType: 'draft',
    hasMainFile: true,
  });
  assert.equal(closed.mode, 'unavailable');
  assert.equal(closed.message, 'Lokasi ada di berkas sebelumnya, hal. 6.');
  const other = repairRequestScrollPlan({ ...parent, source_entry_id: 8 }, {
    entryId: 10,
    parentEntryId: 9,
    compareOpen: true,
    hasMainFile: true,
  });
  assert.equal(other.mode, 'unavailable');

  // Tanpa berkas utama atau tanpa lokasi: tidak bisa diklik tanpa target.
  assert.equal(repairRequestScrollPlan(own, {
    entryId: 10, parentEntryId: 9, activeType: 'catatan', hasMainFile: false,
  }).mode, 'none');
  assert.equal(repairRequestScrollPlan({ page_number: null, location: null, source_entry_id: 10 }, {
    entryId: 10, parentEntryId: 9, hasMainFile: true,
  }).mode, 'none');
});

test('tab awal mahasiswa mengikuti ada/tidaknya permintaan', () => {
  assert.equal(initialViewerPanelTab({ requests: [{}], role: 'mahasiswa' }), 'second');
  assert.equal(initialViewerPanelTab({ requests: [], role: 'mahasiswa' }), 'catatan');
  assert.equal(initialViewerPanelTab({ requests: [{}], role: 'dosen' }), 'catatan');
  assert.equal(initialViewerPanelTab(), 'catatan');
});

test('viewer baca saja menampilkan status berkas dan pemulihan gagal muat', () => {
  assert.match(viewer, /entryStatus, isDraftPdf/);
  assert.match(viewer, /Berkas utama/);
  assert.match(viewer, /Baca saja/);
  assert.match(viewer, /Kembali ke detail entri/);
  assert.match(viewer, /PDF tidak dapat dimuat\./);
  assert.match(viewer, /Coba lagi/);
  assert.match(viewer, /setPdfReloadKey\(\(key\) => key \+ 1\)/);
});

test('wiring viewer baca saja: tanpa tombol utama/alat tandai/banner, panel permintaan memakai data server', () => {
  assert.match(viewer, /readOnly\s*\?\s*null/);
  assert.match(viewer, /readOnly=\{readOnly\}/);
  assert.match(viewer, /readPanel=\{readOnly\}/);
  assert.match(viewer, /readPanel=\{false\}/);
  assert.match(viewer, /showMarkingTools=\{!readOnly\}/);
  assert.match(viewer, /!readOnly && hasSelectableText === false/);
  assert.match(viewer, /!readOnly && canReply && allResponded/);
  assert.match(viewer, /data-repair-request=/);
  assert.match(viewer, /Tidak ada permintaan perbaikan pada dokumen ini\./);
  assert.match(viewer, /Catatan mahasiswa: \{item\.student_note\}/);
  assert.match(viewer, /switchFile\('draft', plan\.target\)/);
  assert.match(viewer, /locationHint/);
  assert.match(sidebar, /readOnly = false/);
  assert.match(sidebar, /!locked &&/);
  assert.match(tools, /showMarkingTools = true/);
  assert.match(tools, /showMarkingTools &&/);
});


test('viewer mandiri memakai izin catatan mahasiswa dan instruksi tampil ternormalisasi', () => {
  assert.match(viewer, /import \{ studentNotePermissions \} from '\.\.\/student\/notesPanel\.js';/);
  assert.match(viewer, /import \{ visibleInstruction \} from '\.\.\/student\/reviewLogic\.js';/);
  assert.match(viewer, /studentNotePermissions\(\{/);
  assert.match(viewer, /permissions=\{viewerPermissions\}/);
  assert.match(viewer, /const instruction = visibleInstruction\(item\);/);
  assert.doesNotMatch(viewer, /item\.instruction \? \(/);
  assert.match(reviewThreads, /import \{ visibleInstruction \} from '\.\.\/\.\.\/student\/reviewLogic\.js';/);
  assert.match(reviewThreads, /const requestInstruction = visibleInstruction\(request\);/);
});
