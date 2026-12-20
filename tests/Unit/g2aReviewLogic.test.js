import assert from 'node:assert/strict';
import test from 'node:test';
import {
  formatSummary,
  statusNeedsReason,
  validateResponse,
  revisionItems,
  revisionCompletion,
  logbookCompletion,
  submitGate,
} from '../../resources/js/student/reviewLogic.js';

function revisionProjection(overrides = {}) {
  return {
    role: 'mahasiswa',
    entry: { content_version: 3, file_version: 2, review_cycle: 2 },
    summary: {
      mode: 'revision', required: 2, answered: 1,
      claims: { Sudah: 1, Sebagian: 0, Belum: 0 },
      claims_sudah: 1, claims_sebagian: 0, claims_belum: 0, notes_count: 2,
    },
    points: [
      {
        point_id: 10,
        text: 'Perbaiki satuan',
        page_number: 12,
        location: { page: 12 },
        location_available: true,
        required_count: 1,
        answered_count: 1,
        requests: [
          { id: 100, point_id: 10, text: 'Perbaiki satuan', required: true, cycle: 2,
            source_entry_id: 5, source_file_version: 1, source_link_valid: true, page_number: 12 },
        ],
        responses: [
          { review_request_id: 100, point_id: 10, status: 'Sudah', reason: 'Satuan sudah diganti', valid: true,
            annotation_id: 21, location: { page: 16 }, location_available: true },
        ],
      },
      {
        point_id: 11,
        text: 'Cantumkan sumber data',
        page_number: 12,
        location: { page: 12 },
        location_available: true,
        required_count: 1,
        answered_count: 0,
        requests: [
          { id: 101, point_id: 11, text: 'Cantumkan sumber data', required: true, cycle: 2,
            source_entry_id: 5, source_file_version: 1, source_link_valid: false, page_number: 12 },
        ],
        responses: [],
      },
    ],
    ...overrides,
  };
}

test('ringkasan revisi memakai angka server x dari y ditanggapi dan klaim terpisah', () => {
  const p = revisionProjection();
  assert.equal(formatSummary(p.summary), '1 dari 2 ditanggapi · 1 Sudah · 0 Sebagian · 0 Belum');
  assert.equal(
    formatSummary({ ...p.summary, claims: { Sudah: 1, Sebagian: 1, Belum: 0 }, claims_sudah: 1, claims_sebagian: 1, claims_belum: 0, answered: 2 }),
    '2 dari 2 ditanggapi · 1 Sudah · 1 Sebagian · 0 Belum',
  );
});

test('ringkasan logbook baru memakai jumlah catatan, bukan persentase perbaikan', () => {
  const text = formatSummary({ mode: 'logbook', notes_count: 3 });
  assert.equal(text, '3 catatan');
  assert.ok(!text.includes('%'));
  assert.ok(!text.toLowerCase().includes('perbaikan'));
});

test('status Sebagian dan Belum wajib alasan, Sudah tidak', () => {
  assert.equal(statusNeedsReason('Sebagian'), true);
  assert.equal(statusNeedsReason('Belum'), true);
  assert.equal(statusNeedsReason('Sudah'), false);
  assert.equal(validateResponse({ status: 'Sudah', reason: '' }).ok, true);
  const noReason = validateResponse({ status: 'Sebagian', reason: '  ' });
  assert.equal(noReason.ok, false);
  assert.match(noReason.message, /alasan/i);
  assert.equal(validateResponse({ status: 'Belum', reason: 'Bukti belum ada' }).ok, true);
  assert.equal(validateResponse({ status: '', reason: 'x' }).ok, false);
  assert.equal(validateResponse({ status: 'Draf', reason: 'x' }).ok, false);
});

test('daftar permintaan wajib memuat yang belum dijawab dan sumber lama yang tidak valid', () => {
  const items = revisionItems(revisionProjection());
  assert.equal(items.length, 2);
  const [first, second] = items;
  assert.equal(first.requestId, 100);
  assert.equal(first.answered, true);
  assert.equal(first.done, true);
  assert.equal(first.status, 'Sudah');
  assert.equal(second.requestId, 101);
  assert.equal(second.answered, false);
  assert.equal(second.done, false);
  assert.equal(second.source.source_link_valid, false);
  assert.equal(second.source.page_number, 12);
  assert.equal(second.source.source_entry_id, 5);
  // Permintaan informatif/non-wajib tidak masuk daftar.
  const p = revisionProjection();
  p.points[0].requests.push({ id: 102, point_id: 10, text: 'Saran tata letak', required: false, cycle: 2 });
  assert.equal(revisionItems(p).length, 2);
});

test('respons dengan alasan kosong atau anotasi tidak sah belum dianggap selesai', () => {
  const p = revisionProjection();
  p.points[0].responses[0].status = 'Sebagian';
  p.points[0].responses[0].reason = '';
  p.points[0].responses[0].valid = false;
  const item = revisionItems(p)[0];
  assert.equal(item.done, false);
  assert.equal(item.needsAnnotation, false);
  assert.equal(item.reasonMissing, true);
  const noAnn = revisionProjection();
  noAnn.points[0].responses[0].annotation_id = null;
  noAnn.points[0].responses[0].valid = false;
  const item2 = revisionItems(noAnn)[0];
  assert.equal(item2.done, false);
  assert.equal(item2.needsAnnotation, true);
});

test('catatan tambahan tidak menggantikan permintaan spesifik yang belum dijawab', () => {
  const p = revisionProjection();
  // Tambahan pada poin 11 tanpa review_request_id tidak menutup permintaan 101.
  p.points[1].responses = [
    { review_request_id: null, point_id: 11, status: 'Sudah', reason: 'Catatan tambahan', valid: true, annotation_id: 22 },
  ];
  const completion = revisionCompletion(p, { hasFile: true });
  assert.equal(completion.items[1].answered, false);
  assert.equal(completion.complete, false);
  assert.equal(completion.pending.length, 1);
  assert.equal(completion.remainingRequests, 1);
});

test('revisi dengan hanya pesan umum cukup satu tanggapan umum beranotasi', () => {
  const p = {
    entry: { content_version: 1, file_version: 1 },
    summary: { mode: 'revision', required: 0, answered: 0, claims: { Sudah: 0, Sebagian: 0, Belum: 0 } },
    points: [
      {
        point_id: 1, text: 'Mohon lengkapi revisi', required_count: 0, answered_count: 0,
        requests: [],
        responses: [
          { review_request_id: null, point_id: null, status: 'Sudah', reason: 'Sudah diperbaiki', valid: true, annotation_id: 9 },
        ],
      },
    ],
  };
  const c = revisionCompletion(p, { hasFile: true });
  assert.equal(c.generic, true);
  assert.equal(c.genericSatisfied, true);
  assert.equal(c.complete, true);
  const empty = revisionCompletion({ ...p, points: [{ ...p.points[0], responses: [] }] }, { hasFile: true });
  assert.equal(empty.genericSatisfied, false);
  assert.equal(empty.complete, false);
  assert.equal(empty.missingGeneric, true);
});

test('logbook baru wajib PDF dan minimal satu anotasi berteks tidak kosong', () => {
  assert.equal(logbookCompletion({ hasFile: false, cards: [{ text: 'Ada' }] }).complete, false);
  assert.equal(logbookCompletion({ hasFile: true, cards: [] }).complete, false);
  assert.equal(logbookCompletion({ hasFile: true, cards: [{ text: '   ' }] }).complete, false);
  assert.equal(logbookCompletion({ hasFile: true, cards: [{ text: '  Isi catatan  ' }] }).complete, true);
  assert.equal(logbookCompletion({ hasFile: true, cards: [{ text: 'Isi' }, { text: '' }] }).complete, true);
});

test('gerbang kirim memblokir saat belum tersimpan, file kosong, atau wajib belum selesai', () => {
  const p = revisionProjection();
  const blocked = submitGate({ mode: 'revision', projection: p, hasFile: true, saveStatus: 'dirty' });
  assert.equal(blocked.ok, false);
  assert.ok(blocked.reasons.some((r) => r.section === 'draft' && r.message.includes('belum tersimpan')));
  assert.ok(blocked.reasons.some((r) => r.section === 'requests' && r.requestIds.includes(101)));
  assert.equal(submitGate({ mode: 'revision', projection: p, hasFile: true, saveStatus: 'saved' }).ok, false);
  assert.equal(submitGate({ mode: 'revision', projection: p, hasFile: true, saveStatus: 'error' }).ok, false);
  assert.equal(submitGate({ mode: 'revision', projection: p, hasFile: true, saveStatus: 'conflict' }).ok, false);

  const done = revisionProjection();
  done.summary.answered = 2;
  done.points[1].responses = [
    { review_request_id: 101, point_id: 11, status: 'Sebagian', reason: 'Sumber baru sebagian', valid: true, annotation_id: 23 },
  ];
  assert.equal(submitGate({ mode: 'revision', projection: done, hasFile: true, saveStatus: 'saved' }).ok, true);

  const logbook = submitGate({ mode: 'logbook', cards: [{ text: 'Isi' }], hasFile: true, saveStatus: 'saved' });
  assert.equal(logbook.ok, true);
  const noCard = submitGate({ mode: 'logbook', cards: [], hasFile: true, saveStatus: 'saved' });
  assert.equal(noCard.ok, false);
  assert.ok(noCard.reasons.some((r) => r.section === 'catatan'));
  const noFile = submitGate({ mode: 'logbook', cards: [{ text: 'Isi' }], hasFile: false, saveStatus: 'saved' });
  assert.equal(noFile.ok, false);
  assert.ok(noFile.reasons.some((r) => r.section === 'file'));
});
