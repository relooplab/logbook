import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

import {
  ANNOTATION_STATUS_LABELS,
  feedbackToggleLabel,
} from '../../resources/js/components/pdf/feedbackModel.js';

const sidebar = readFileSync(new URL('../../resources/js/components/pdf/AnnotationSidebar.jsx', import.meta.url), 'utf8');
const toolbar = readFileSync(new URL('../../resources/js/components/pdf/HighlightToolbar.jsx', import.meta.url), 'utf8');
const review = readFileSync(new URL('../../resources/js/review-workspace.jsx', import.meta.url), 'utf8');
const viewer = readFileSync(new URL('../../resources/js/components/PdfViewerApp.jsx', import.meta.url), 'utf8');

test('label status anotasi: Baru, Dibalas, Ditinjau (bukan Selesai)', () => {
  assert.equal(ANNOTATION_STATUS_LABELS.open, 'Baru');
  assert.equal(ANNOTATION_STATUS_LABELS.addressed, 'Dibalas');
  assert.equal(ANNOTATION_STATUS_LABELS.resolved, 'Ditinjau');
});

test('tombol tinjau: Tandai sebagai ditinjau, Buka kembali, klaim mahasiswa dibedakan', () => {
  assert.equal(feedbackToggleLabel({ resolutionStatus: 'open' }, true), 'Tandai sebagai ditinjau');
  assert.equal(feedbackToggleLabel({ resolutionStatus: 'addressed' }, true), 'Tandai sebagai ditinjau');
  assert.equal(feedbackToggleLabel({ resolutionStatus: 'resolved' }, true), 'Buka kembali');
  assert.equal(feedbackToggleLabel({ resolutionStatus: 'open' }, false), 'Tandai sudah ditanggapi');
  assert.equal(feedbackToggleLabel({ resolutionStatus: 'addressed' }, false), 'Buka kembali');
  assert.equal(feedbackToggleLabel({ resolutionStatus: 'resolved' }, false), 'Buka kembali');
});

test('wiring: label tanggapan dan peninjauan tetap tampil, label lama tidak tampil', () => {
  assert.match(review, /Kembali ke peninjauan/);
  assert.doesNotMatch(review, /Jadikan Umpan Balik/);
  assert.doesNotMatch(review, /belum resolve/);
  assert.doesNotMatch(viewer, /Jadikan Umpan Balik/);
  assert.doesNotMatch(viewer, /Tidak ada komentar yang belum resolve/);
  assert.match(toolbar, /feedbackToggleLabel/);
  assert.match(toolbar, /Kirim tanggapan/);
  assert.match(sidebar, /Beri tanggapan/);
  assert.doesNotMatch(toolbar, /Selesai/);
  assert.doesNotMatch(toolbar, /Sudah dibetulkan/);
  assert.match(sidebar, /Ditinjau/);
  assert.doesNotMatch(sidebar, /Jadikan Feedback/);
});
