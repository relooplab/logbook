import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

import {
  ANNOTATION_STATUS_LABELS,
  annotationStatusLabel,
  feedbackToggleLabel,
  toggleSelectedSource,
  orderedSelectedSourceIds,
  buildSelectionPreview,
  appendDraftText,
} from '../../resources/js/components/pdf/feedbackModel.js';

const picker = readFileSync(new URL('../../resources/js/components/pdf/FeedbackPicker.jsx', import.meta.url), 'utf8');
const sidebar = readFileSync(new URL('../../resources/js/components/pdf/AnnotationSidebar.jsx', import.meta.url), 'utf8');
const toolbar = readFileSync(new URL('../../resources/js/components/pdf/HighlightToolbar.jsx', import.meta.url), 'utf8');
const review = readFileSync(new URL('../../resources/js/review-workspace.jsx', import.meta.url), 'utf8');
const viewer = readFileSync(new URL('../../resources/js/components/PdfViewerApp.jsx', import.meta.url), 'utf8');

test('label status anotasi: Baru, Dibalas, Ditinjau (bukan Selesai)', () => {
  assert.equal(ANNOTATION_STATUS_LABELS.open, 'Baru');
  assert.equal(ANNOTATION_STATUS_LABELS.addressed, 'Dibalas');
  assert.equal(ANNOTATION_STATUS_LABELS.resolved, 'Ditinjau');
  assert.equal(annotationStatusLabel('open'), 'Baru');
  assert.equal(annotationStatusLabel('addressed'), 'Dibalas');
  assert.equal(annotationStatusLabel('resolved'), 'Ditinjau');
  assert.equal(annotationStatusLabel('lain'), 'Baru');
});

test('tombol tinjau: Tandai sebagai ditinjau, Buka kembali, klaim mahasiswa dibedakan', () => {
  assert.equal(feedbackToggleLabel({ resolutionStatus: 'open' }, true), 'Tandai sebagai ditinjau');
  assert.equal(feedbackToggleLabel({ resolutionStatus: 'addressed' }, true), 'Tandai sebagai ditinjau');
  assert.equal(feedbackToggleLabel({ resolutionStatus: 'resolved' }, true), 'Buka kembali');
  assert.equal(feedbackToggleLabel({ resolutionStatus: 'open' }, false), 'Tandai sudah ditanggapi');
  assert.equal(feedbackToggleLabel({ resolutionStatus: 'addressed' }, false), 'Buka kembali');
  assert.equal(feedbackToggleLabel({ resolutionStatus: 'resolved' }, false), 'Buka kembali');
});

test('pilihan sumber: toggle mempertahankan urutan, buang duplikat, abaikan id kosong', () => {
  let selected = [];
  selected = toggleSelectedSource(selected, 'comment:2');
  selected = toggleSelectedSource(selected, 'reply:9');
  selected = toggleSelectedSource(selected, 'comment:2');
  assert.deepEqual(selected, ['reply:9']);
  selected = toggleSelectedSource(selected, 'reply:9');
  selected = toggleSelectedSource(selected, '');
  assert.deepEqual(selected, []);
  const dup = toggleSelectedSource(['row:1:abc'], 'row:1:abc');
  assert.deepEqual(dup, []);
});

test('urutan pilihan mengikuti katalog, preview hanya sumber terpilih dan bernomor', () => {
  const sources = [
    { id: 'comment:1', preview: 'Catatan saya | Hal. 2' },
    { id: 'reply:3', preview: 'Tanggapan Anda: Sumber cukup | Hal. 5\n   → catatan mahasiswa: Tambah sumber' },
    { id: 'row:4:abc', preview: 'Tambah sumber → Menambah dua sumber → Sumber cukup | Hal. Bab 5' },
  ];
  assert.deepEqual(orderedSelectedSourceIds(sources, ['row:4:abc', 'comment:1']), ['comment:1', 'row:4:abc']);
  assert.equal(buildSelectionPreview(sources, ['comment:1', 'row:4:abc']),
    '1. Catatan saya | Hal. 2\n2. Tambah sumber → Menambah dua sumber → Sumber cukup | Hal. Bab 5');
  assert.equal(buildSelectionPreview(sources, []), '');
});

test('tambah ke draf tidak menimpa teks manual', () => {
  assert.equal(appendDraftText('', '1. Catatan | Hal. 2'), '1. Catatan | Hal. 2');
  assert.equal(appendDraftText('Tulisan manual saya.', '1. Catatan | Hal. 2'), 'Tulisan manual saya.\n\n1. Catatan | Hal. 2');
  assert.equal(appendDraftText('Tulisan manual saya.\n', '1. Catatan | Hal. 2'), 'Tulisan manual saya.\n\n1. Catatan | Hal. 2');
  assert.equal(appendDraftText('Tulisan manual saya.', ''), 'Tulisan manual saya.');
  assert.equal(appendDraftText('   ', '1. A'), '1. A');
});

test('pemilih umpan balik: checkbox, petunjuk kosong, tanggapi/buka kembali, Escape/fokus, tanpa auto kirim', () => {
  assert.match(picker, /data-feedback-picker/);
  assert.match(picker, /data-room-overlay/);
  assert.match(picker, /role="dialog"[\s\S]*aria-modal="true"/);
  assert.match(picker, /type="checkbox"/);
  assert.match(picker, /Susun umpan balik/);
  assert.match(picker, /Tambahkan ke draf/);
  assert.match(picker, /Anda belum menulis catatan atau tanggapan\. Tambahkan catatan pada PDF atau tanggapi catatan mahasiswa untuk menyusun umpan balik\./);
  assert.match(picker, /Beri tanggapan/);
  assert.match(picker, /Buka kembali/);
  assert.match(picker, /Escape/);
  assert.match(picker, /applyBackgroundInert/);
  assert.match(picker, /getFocusableElements/);
  assert.doesNotMatch(picker, /\/submit|\/approve|\/revisi|\/archive/);
  assert.match(picker, /source_ids/);
});

test('wiring: tombol Susun umpan balik di workspace dan viewer, label lama tidak tampil', () => {
  assert.match(review, /Susun umpan balik/);
  assert.match(review, /Kembali ke peninjauan/);
  assert.doesNotMatch(review, /Jadikan Umpan Balik/);
  assert.doesNotMatch(review, /belum resolve/);
  assert.match(viewer, /FeedbackPicker/);
  assert.match(viewer, /Susun umpan balik/);
  assert.doesNotMatch(viewer, /Jadikan Umpan Balik/);
  assert.doesNotMatch(viewer, /Tidak ada komentar yang belum resolve/);
  assert.match(toolbar, /feedbackToggleLabel/);
  assert.match(toolbar, /Kirim tanggapan/);
  assert.match(sidebar, /Beri tanggapan/);
  assert.doesNotMatch(toolbar, /Selesai/);
  assert.doesNotMatch(toolbar, /Sudah dibetulkan/);
  assert.match(sidebar, /Ditinjau/);
  assert.match(sidebar, /Susun umpan balik/);
  assert.doesNotMatch(sidebar, /Jadikan Feedback/);
});
