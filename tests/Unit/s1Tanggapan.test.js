import assert from 'node:assert/strict';
import test from 'node:test';

import {
  buildResponseList,
  escapeHtml,
} from '../../resources/js/student/responseList.js';
import {
  formatSummary,
  hasUnsavedEdits,
  isRowComplete,
  resolveResponseDraft,
  rowsIncomplete,
  submitGate,
  validateResponse,
} from '../../resources/js/student/reviewLogic.js';

function structuredProjection(overrides = {}) {
  return {
    entry: { content_version: 2, file_version: 1 },
    summary: {
      mode: 'revision', required: 1, answered: 1,
      claims: { Sudah: 1, Sebagian: 0, Belum: 0 },
      claims_sudah: 1, claims_sebagian: 0, claims_belum: 0,
      notes_count: 1, legacy_request: false,
    },
    points: [
      {
        point_id: 10,
        text: 'Perbaiki tabel',
        requests: [
          {
            id: 100,
            point_id: 10,
            text: 'tambahkan ularnya',
            required: true,
            source_entry_id: 5,
            source_file_version: 1,
            source_link_valid: true,
            page_number: 2,
          },
        ],
        responses: [
          {
            review_request_id: 100,
            point_id: 10,
            status: 'Sudah',
            reason: 'ini perbaikan saya',
            valid: true,
            annotation_id: 21,
            location: { page: 1 },
          },
        ],
      },
    ],
    ...overrides,
  };
}

function revisionRow(overrides = {}) {
  return {
    row_id: 'r-1',
    anotasi_comment_id: 21,
    perbaikan: 'ini perbaikan saya',
    halaman: 'Hal. 1',
    tautan_valid: true,
    tautan_status: 'sah',
    point_id: 10,
    review_request_id: 100,
    status: 'Sudah',
    ...overrides,
  };
}

test('helper daftar permintaan baru: teks, konteks, badge, tanggapan + halaman, dan escape', () => {
  assert.equal(typeof buildResponseList, 'function');
  const p = structuredProjection();
  const view = buildResponseList({
    mode: 'revision',
    summary: p.summary,
    points: p.points,
    rows: [revisionRow({ perbaikan: '<script>alert(1)</script> & teks panjang' })],
    annotations: [],
    legacyRequest: null,
  });
  assert.equal(view.countText, '1 dari 1 ditanggapi');
  assert.equal(view.isEmpty, false);
  assert.match(view.html, /Permintaan dosen/);
  assert.match(view.html, /tambahkan ularnya/);
  assert.match(view.html, /Konteks lama: Hal\. 2 · versi berkas 1/);
  assert.match(view.html, /Ditanggapi/);
  assert.match(view.html, /Tanggapan Anda: &lt;script&gt;alert\(1\)&lt;\/script&gt; &amp; teks panjang/);
  assert.match(view.html, /Hal\. 1/);
  assert.match(view.html, /break-words/);
  assert.doesNotMatch(view.html, /<script>alert/);

  // Tanpa tanggapan: badge Belum lengkap, tanpa baris Tanggapan Anda.
  const unanswered = structuredProjection();
  unanswered.points[0].responses = [];
  const empty = buildResponseList({
    mode: 'revision',
    summary: { ...unanswered.summary, answered: 0 },
    points: unanswered.points,
    rows: [],
    annotations: [],
  });
  assert.equal(empty.countText, '0 dari 1 ditanggapi');
  assert.match(empty.html, /Belum lengkap/);
  assert.doesNotMatch(empty.html, /Tanggapan Anda:/);

  // Baris tidak terikat permintaan terstruktur masuk Catatan tambahan.
  const extraView = buildResponseList({
    mode: 'revision',
    summary: p.summary,
    points: p.points,
    rows: [
      revisionRow(),
      revisionRow({
        row_id: 'r-2', anotasi_comment_id: null, tautan_valid: false,
        review_request_id: null, point_id: null, perbaikan: 'Catatan lepas',
      }),
      revisionRow({
        row_id: 'r-3', anotasi_comment_id: 22, review_request_id: null,
        point_id: null, perbaikan: '   ', halaman: 'Hal. 3',
      }),
    ],
    annotations: [{ id: 22, payload: { target: { selector: { value: 'page=3&xywh=normalized:0,0,1,1' } } } }],
  });
  assert.match(extraView.html, /Catatan tambahan/);
  assert.match(extraView.html, /Catatan lepas/);
  assert.match(extraView.html, /Perlu anotasi/);
  assert.match(extraView.html, /Belum lengkap/);
});

test('helper daftar permintaan lama: teks utuh, baris baru, atribusi, semua tanggapan, tanpa status', () => {
  const legacy = {
    source_entry_id: 5,
    text: 'Perbaiki tabel.\nBaris kedua: cantumkan satuan.',
    author_name: 'Dr. Dosen Satu',
    reviewed_at: '2026-10-14T10:00:00+07:00',
    viewer_url: null,
  };
  const rows = [
    revisionRow({
      review_request_id: null, point_id: null,
      perbaikan: 'ini perbaikan saya', halaman: 'Hal. 1',
      status: 'Sudah',
    }),
    revisionRow({
      row_id: 'r-2', anotasi_comment_id: 22, review_request_id: null, point_id: null,
      perbaikan: 'tanggapan kedua', halaman: 'Hal. 2', status: 'Sebagian',
    }),
  ];
  const view = buildResponseList({
    mode: 'revision',
    summary: { mode: 'revision', required: 1, answered: 1, legacy_request: true, notes_count: 2 },
    points: [],
    rows,
    annotations: [],
    legacyRequest: legacy,
  });
  assert.equal(view.countText, '1 dari 1 ditanggapi');
  assert.match(view.html, /Perbaiki tabel\.\nBaris kedua: cantumkan satuan\./);
  assert.match(view.html, /whitespace-pre-wrap/);
  assert.match(view.html, /Dari Dr\. Dosen Satu, 14\/10(\/2026)?/);
  assert.match(view.html, /Tanggapan Anda: ini perbaikan saya · Hal\. 1/);
  assert.match(view.html, /Tanggapan Anda: tanggapan kedua · Hal\. 2/);
  assert.match(view.html, /Ditanggapi/);
  assert.doesNotMatch(view.html, /Sudah/);
  assert.doesNotMatch(view.html, /Sebagian/);

  // Status sisa di draf tidak memengaruhi hasil/kelengkapan.
  const withStatus = buildResponseList({
    mode: 'revision',
    summary: { mode: 'revision', required: 1, answered: 1, legacy_request: true, notes_count: 1 },
    points: [],
    rows: [revisionRow({ review_request_id: null, point_id: null, perbaikan: 'isi', status: 'Draf' })],
    legacyRequest: legacy,
  });
  const withoutStatus = buildResponseList({
    mode: 'revision',
    summary: { mode: 'revision', required: 1, answered: 1, legacy_request: true, notes_count: 1 },
    points: [],
    rows: [revisionRow({ review_request_id: null, point_id: null, perbaikan: 'isi', status: null })],
    legacyRequest: legacy,
  });
  assert.equal(withStatus.html, withoutStatus.html);
  assert.equal(withStatus.countText, '1 dari 1 ditanggapi');
});

test('helper revisi tanpa permintaan: daftar tanggapan, kosong hanya satu kalimat, hapus baris terakhir', () => {
  const empty = buildResponseList({
    mode: 'revision',
    summary: { mode: 'revision', required: 0, answered: 0, legacy_request: false, notes_count: 0 },
    points: [],
    rows: [],
    legacyRequest: null,
  });
  assert.equal(empty.isEmpty, true);
  assert.equal(empty.countText, '0 tanggapan');
  assert.match(empty.emptyMessage, /^Belum ada tanggapan — .*\.$/);
  assert.equal(empty.emptyMessage.indexOf('\n'), -1);
  assert.doesNotMatch(empty.html, /Belum ada/);

  const filled = buildResponseList({
    mode: 'revision',
    summary: { mode: 'revision', required: 0, answered: 0, legacy_request: false, notes_count: 2 },
    points: [],
    rows: [
      revisionRow({ review_request_id: null, point_id: null, perbaikan: 'Satu' }),
      revisionRow({ row_id: 'r-2', anotasi_comment_id: 22, review_request_id: null, point_id: null, perbaikan: 'Dua', halaman: null }),
    ],
    annotations: [{ id: 22, payload: { target: { selector: { value: 'page=3&xywh=normalized:0,0,1,1' } } } }],
  });
  assert.equal(filled.isEmpty, false);
  assert.equal(filled.countText, '2 tanggapan');
  assert.equal(filled.emptyMessage, '');
  assert.match(filled.html, /Satu/);
  assert.match(filled.html, /Dua/);
  assert.match(filled.html, /Hal\. 3/);

  // Hapus baris terakhir: daftar harus kosong lagi dan tidak menyisakan teks lama.
  const deleted = buildResponseList({
    mode: 'revision',
    summary: { mode: 'revision', required: 0, answered: 0, legacy_request: false, notes_count: 0 },
    points: [],
    rows: [],
  });
  assert.equal(deleted.isEmpty, true);
  assert.equal(deleted.html, '');
  assert.equal(deleted.countText, '0 tanggapan');
  assert.match(deleted.emptyMessage, /tandai/i);
});

test('helper logbook: daftar catatan teks, halaman, kategori, baris rusak, dan kosong', () => {
  const view = buildResponseList({
    mode: 'logbook',
    summary: { mode: 'logbook', notes_count: 2 },
    rows: [
      revisionRow({
        row_id: 'l1', anotasi_comment_id: 31, review_request_id: null, point_id: null,
        perbaikan: 'Catatan progres', kategori: 'Progres', halaman: 'Hal. 4',
      }),
      revisionRow({
        row_id: 'l2', anotasi_comment_id: null, review_request_id: null, point_id: null,
        perbaikan: 'Belum ditandai', kategori: null, halaman: null, tautan_valid: false,
      }),
    ],
    annotations: [],
  });
  assert.equal(view.heading, 'Catatan');
  assert.equal(view.countText, '2 catatan');
  assert.match(view.html, /Catatan progres/);
  assert.match(view.html, /Hal\. 4/);
  assert.match(view.html, /Progres/);
  assert.match(view.html, /Perlu anotasi/);

  const empty = buildResponseList({
    mode: 'logbook',
    summary: { mode: 'logbook', notes_count: 3 },
    rows: [],
    annotations: [],
  });
  assert.equal(empty.isEmpty, true);
  assert.equal(empty.countText, '0 catatan');
  assert.match(empty.emptyMessage, /^Belum ada catatan — .*\.$/);
  assert.equal(empty.html, '');
});

test('teks hitungan mahasiswa tanpa Sudah/Sebagian/Belum', () => {
  assert.equal(formatSummary({
    mode: 'revision', required: 2, answered: 1, notes_count: 1,
    claims_sudah: 1, claims_sebagian: 1, claims_belum: 0,
  }), '1 dari 2 ditanggapi');
  assert.equal(formatSummary({
    mode: 'revision', required: 0, answered: 0, notes_count: 4,
    claims_sudah: 1, claims_sebagian: 1, claims_belum: 1,
  }), '4 tanggapan');
  assert.equal(formatSummary({ mode: 'logbook', notes_count: 3 }), '3 catatan');
});

test('gerbang kirim: permintaan baru, lama, tanpa permintaan, logbook, dan baris belum lengkap', () => {
  const p = structuredProjection();
  // Baris lengkap valid + status sisa diabaikan.
  const ok = submitGate({
    mode: 'revision',
    projection: { ...p, rows: [revisionRow()] },
    rows: [revisionRow()],
    hasFile: true,
    saveStatus: 'saved',
  });
  assert.equal(ok.ok, true, JSON.stringify(ok.reasons));

  // Permintaan terstruktur belum dijawab.
  const unanswered = structuredProjection();
  unanswered.points[0].responses = [];
  const missing = submitGate({
    mode: 'revision',
    projection: unanswered,
    rows: [],
    hasFile: true,
    saveStatus: 'saved',
  });
  assert.equal(missing.ok, false);
  assert.ok(missing.reasons.some((r) => r.message.includes('1 permintaan wajib belum ditanggapi lengkap')));

  // Permintaan lama: required = 1 tanpa items; satu tanggapan lengkap cukup.
  const legacyProjection = {
    summary: { mode: 'revision', required: 1, answered: 1, legacy_request: true, notes_count: 1 },
    points: [],
    rows: [],
  };
  const legacyOk = submitGate({
    mode: 'revision',
    projection: legacyProjection,
    rows: [revisionRow({ review_request_id: null, point_id: null, status: null })],
    hasFile: true,
    saveStatus: 'saved',
  });
  assert.equal(legacyOk.ok, true, JSON.stringify(legacyOk.reasons));
  const legacyMissing = submitGate({
    mode: 'revision',
    projection: { ...legacyProjection, summary: { ...legacyProjection.summary, answered: 0 } },
    rows: [],
    hasFile: true,
    saveStatus: 'saved',
  });
  assert.equal(legacyMissing.ok, false);
  assert.ok(legacyMissing.reasons.some((r) => r.section === 'requests'));

  // Tanpa permintaan: minimal satu tanggapan lengkap.
  const noRequest = {
    summary: { mode: 'revision', required: 0, answered: 0, legacy_request: false, notes_count: 1 },
    points: [],
    rows: [],
  };
  assert.equal(submitGate({
    mode: 'revision',
    projection: noRequest,
    rows: [revisionRow({ review_request_id: null, point_id: null })],
    hasFile: true,
    saveStatus: 'saved',
  }).ok, true);
  const noRequestEmpty = submitGate({
    mode: 'revision', projection: noRequest, rows: [], hasFile: true, saveStatus: 'saved',
  });
  assert.equal(noRequestEmpty.ok, false);
  assert.ok(noRequestEmpty.reasons.some((r) => r.section === 'requests'));

  // Baris rusak (tanpa tautan / teks kosong): alasan terakhir bisa diklik.
  const brokenRows = [
    revisionRow(),
    revisionRow({ row_id: 'r-2', anotasi_comment_id: null, tautan_valid: false, perbaikan: 'Tanpa anotasi', status: 'Sudah' }),
    revisionRow({ row_id: 'r-3', anotasi_comment_id: 22, tautan_valid: true, perbaikan: '   ', status: null }),
  ];
  const broken = submitGate({
    mode: 'revision',
    projection: { ...p, rows: brokenRows },
    rows: brokenRows,
    hasFile: true,
    saveStatus: 'saved',
  });
  assert.equal(broken.ok, false);
  const last = broken.reasons[broken.reasons.length - 1];
  assert.equal(last.message, '2 tanggapan belum lengkap');
  assert.deepEqual(last.rowIds, ['r-2', 'r-3']);
  assert.equal(last.firstRowId, 'r-2');
  assert.equal(last.firstAnnotationId, null);
  assert.equal(last.linkSection, 'workspace-cards');

  // Logbook: tanpa catatan lengkap ditolak; dengan catatan lengkap lolos.
  assert.equal(submitGate({ mode: 'logbook', cards: [], rows: [], hasFile: true, saveStatus: 'saved' }).ok, false);
  assert.equal(submitGate({
    mode: 'logbook',
    rows: [revisionRow({ review_request_id: null, point_id: null })],
    hasFile: true,
    saveStatus: 'saved',
  }).ok, true);
  const logbookBroken = submitGate({
    mode: 'logbook',
    rows: [
      revisionRow({ review_request_id: null, point_id: null }),
      revisionRow({ row_id: 'l2', anotasi_comment_id: null, tautan_valid: false, review_request_id: null, point_id: null }),
    ],
    hasFile: true,
    saveStatus: 'saved',
  });
  assert.equal(logbookBroken.ok, false);
  assert.equal(logbookBroken.reasons[logbookBroken.reasons.length - 1].message, '1 tanggapan belum lengkap');
});

test('validasi tanggapan mewajibkan teks, draf menyimpan teks, dan perubahan hanya teks', () => {
  assert.equal(typeof validateResponse, 'function');
  assert.equal(validateResponse({ status: 'Sudah', reason: '  ' }).ok, false);
  assert.equal(validateResponse({ reason: '' }).ok, false);
  assert.equal(validateResponse({ status: 'Sebagian', reason: 'Ada teks' }).ok, true);
  assert.equal(validateResponse({ reason: 'Ada teks' }).ok, true);

  assert.deepEqual(resolveResponseDraft({ reason: 'Teks tersimpan', status: 'Sudah' }), { reason: 'Teks tersimpan' });
  assert.deepEqual(resolveResponseDraft({ reason: 'Teks tersimpan', status: 'Sudah' }, { status: 'Sebagian' }), { reason: 'Teks tersimpan' });
  assert.deepEqual(resolveResponseDraft({ reason: 'Teks tersimpan' }, { status: 'Sebagian', reason: 'Teks baru' }), { reason: 'Teks baru' });
  assert.deepEqual(resolveResponseDraft({ reason: 'Teks tersimpan' }, { reason: '' }), { reason: '' });

  const items = [{ requestId: 5, reason: 'Selesai.' }];
  assert.equal(hasUnsavedEdits({ items, draftResponses: { 5: { status: 'Sebagian', reason: 'Selesai.' } } }), false);
  assert.equal(hasUnsavedEdits({ items, draftResponses: { 5: { status: 'Sudah', reason: 'Alasan baru.' } } }), true);
  assert.equal(hasUnsavedEdits({ cards: [{ editing: true, text: 'Baru', original: 'Lama' }] }), true);

  assert.equal(isRowComplete(revisionRow()), true);
  assert.equal(isRowComplete(revisionRow({ status: null })), true);
  assert.equal(isRowComplete(revisionRow({ tautan_valid: false })), false);
  assert.equal(isRowComplete(revisionRow({ perbaikan: '  ' })), false);
  assert.deepEqual(rowsIncomplete([revisionRow(), revisionRow({ row_id: 'x', tautan_valid: false })]).map((r) => r.row_id), ['x']);
});

test('escapeHtml meng-escape semua karakter berbahaya', () => {
  assert.equal(escapeHtml(`<a href="x">'&`), '&lt;a href=&quot;x&quot;&gt;&#39;&amp;');
});
