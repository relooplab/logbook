import assert from 'node:assert/strict';
import test from 'node:test';

import {
  GROUP_ORDER,
  MAX_NOTE_LENGTH,
  canSendDraft,
  canViewPdf,
  closeDraft,
  draftAfterSuccess,
  footerStatusText,
  formatDateShort,
  formatSummary,
  groupKeyFor,
  groupThreads,
  hasAssessablePending,
  nextAssessableKey,
  nextButtonLabel,
  nextTarget,
  openNoteDraft,
  openReplyDraft,
  otherDecisionLabel,
  progressFraction,
  requestAuthor,
  summaryCounts,
} from '../../resources/js/review/threadsModel.js';

const thread = (key, status, extra = {}) => ({
  key,
  kind: 'permintaan',
  is_general: false,
  status,
  assessable: true,
  target: { review_request_id: 1 },
  point_id: null,
  request: null,
  answers: [],
  history: [],
  own_assessment: null,
  other_decision: null,
  ...extra,
});

test('pengelompokan mempertahankan urutan server dan memetakan status ke grup', () => {
  const list = [
    thread('a', 'perlu_ditinjau'),
    thread('b', 'masuk_revisi'),
    thread('c', 'selesai'),
    thread('d', 'perlu_ditinjau', { assessable: false }),
    thread('e', 'catatan'),
    thread('f', 'masuk_revisi'),
  ];
  const groups = groupThreads(list);
  assert.deepEqual(GROUP_ORDER, ['perlu', 'revisi', 'catatan', 'selesai']);
  assert.deepEqual(groups.perlu.map((t) => t.key), ['a', 'd']);
  assert.deepEqual(groups.revisi.map((t) => t.key), ['b', 'f']);
  assert.deepEqual(groups.catatan.map((t) => t.key), ['e']);
  assert.deepEqual(groups.selesai.map((t) => t.key), ['c']);
  assert.deepEqual(groups.kosong, undefined);
  assert.equal(groupKeyFor(thread('x', 'perlu_ditinjau')), 'perlu');
  assert.equal(groupKeyFor(thread('x', 'masuk_revisi')), 'revisi');
  assert.equal(groupKeyFor(thread('x', 'catatan')), 'catatan');
  assert.equal(groupKeyFor(thread('x', 'selesai')), 'selesai');
  assert.deepEqual(groupThreads([]), { perlu: [], revisi: [], catatan: [], selesai: [] });
});

test('ringkasan hanya menghitung kartu assessable di grup perlu dan membuang angka nol', () => {
  const list = [
    thread('a', 'perlu_ditinjau'),
    thread('b', 'perlu_ditinjau'),
    thread('c', 'perlu_ditinjau', { assessable: false }),
    thread('d', 'masuk_revisi'),
    thread('e', 'selesai'),
    thread('f', 'catatan'),
  ];
  const counts = summaryCounts(list);
  assert.equal(counts.perlu, 2);
  assert.equal(counts.revisi, 1);
  assert.equal(counts.selesai, 1);
  assert.equal(counts.catatan, 1);
  assert.equal(hasAssessablePending(list), true);
  assert.equal(formatSummary(list), '2 perlu ditinjau · 1 masuk revisi · 1 selesai');
  assert.equal(formatSummary([thread('x', 'perlu_ditinjau', { assessable: false })]), '');
  assert.equal(formatSummary([thread('x', 'selesai')]), '1 selesai');
  assert.equal(formatSummary([thread('x', 'masuk_revisi')]), '1 masuk revisi');
  assert.equal(formatSummary([]), '');
});

test('bilah kemajuan mengikuti jumlah kartu yang sudah tidak menunggu tinjauan', () => {
  const list = [
    thread('a', 'perlu_ditinjau'),
    thread('b', 'perlu_ditinjau', { assessable: false }),
    thread('c', 'masuk_revisi'),
    thread('d', 'selesai'),
  ];
  assert.equal(progressFraction(list), 2 / 4);
  assert.equal(progressFraction([thread('a', 'selesai')]), 1);
  assert.equal(progressFraction([]), 0);
});

test('tujuan lanjut dan label tombol memakai requestCount dari induk', () => {
  assert.equal(nextTarget(0), 'setujui');
  assert.equal(nextTarget(2), 'revisi');
  assert.equal(nextButtonLabel(0), 'Lanjut ke Setujui');
  assert.equal(nextButtonLabel(1), 'Lanjut ke Minta Revisi (1)');
  assert.equal(nextButtonLabel(4), 'Lanjut ke Minta Revisi (4)');
});

test('kalimat keadaan kaki untuk kosong, belum ditinjau, revisi, catatan, dan selesai', () => {
  assert.equal(footerStatusText([]), 'Belum ada tanggapan untuk ditinjau.');
  assert.equal(footerStatusText([
    thread('a', 'perlu_ditinjau'),
    thread('b', 'perlu_ditinjau', { assessable: false }),
  ]), '1 tanggapan belum ditinjau.');
  assert.equal(
    footerStatusText([thread('a', 'perlu_ditinjau', { assessable: false })]),
    'Tanggapan yang tidak tertaut dinilai lewat Setujui atau Minta Revisi.',
  );
  assert.equal(
    footerStatusText([thread('a', 'masuk_revisi')]),
    'Semua sudah ditinjau. Balasan dikirim bersama permintaan revisi.',
  );
  assert.equal(footerStatusText([thread('a', 'catatan')]), 'Semua sudah ditinjau.');
  assert.equal(footerStatusText([
    thread('a', 'catatan'),
    thread('b', 'selesai'),
  ]), 'Semua sudah ditinjau.');
  assert.equal(footerStatusText([thread('a', 'selesai')]), 'Semua tanggapan sudah selesai.');
});

test('kartu perlu berikutnya yang bisa dinilai melewati kartu tidak assessable', () => {
  const list = [
    thread('a', 'perlu_ditinjau'),
    thread('b', 'perlu_ditinjau', { assessable: false }),
    thread('c', 'perlu_ditinjau'),
    thread('d', 'masuk_revisi'),
    thread('e', 'selesai'),
  ];
  assert.equal(nextAssessableKey(list, 'a'), 'c');
  assert.equal(nextAssessableKey(list, 'c'), 'a');
  assert.equal(nextAssessableKey(list, 'tidak-ada'), 'a');
  assert.equal(nextAssessableKey([
    thread('a', 'perlu_ditinjau'),
    thread('b', 'perlu_ditinjau', { assessable: false }),
  ], 'a'), null);
});

test('label tanggal pendek bahasa Indonesia dengan tahun hanya bila beda tahun berjalan', () => {
  const now = new Date(2026, 11, 26, 12, 0, 0);
  assert.equal(formatDateShort('2026-10-14T03:00:00+00:00', now), '14 Okt');
  assert.equal(formatDateShort('2026-05-02T12:00:00+00:00', now), '2 Mei');
  assert.equal(formatDateShort('2026-08-17T12:00:00+00:00', now), '17 Agu');
  assert.equal(formatDateShort('2026-12-26T12:00:00+00:00', now), '26 Des');
  assert.equal(formatDateShort('2025-10-14T12:00:00+00:00', now), '14 Okt 2025');
  assert.equal(formatDateShort(null, now), '');
  assert.equal(formatDateShort('bukan-tanggal', now), '');
});

test('draf balasan dan catatan membuka kotak, menyimpan ketikan, dan dibersihkan hanya bila teks sama', () => {
  assert.equal(MAX_NOTE_LENGTH, 2000);
  const card = thread('r4', 'masuk_revisi', {
    own_assessment: { decision: 'perlu_perbaikan', note: 'Masih buram.' },
  });
  assert.deepEqual(openReplyDraft(card, undefined), {
    mode: 'balas', open: true, text: 'Masih buram.',
  });
  assert.deepEqual(openReplyDraft(thread('r2', 'perlu_ditinjau'), undefined), {
    mode: 'balas', open: true, text: '',
  });
  assert.deepEqual(openReplyDraft(card, { mode: 'balas', open: false, text: 'Draf saya' }), {
    mode: 'balas', open: true, text: 'Draf saya',
  });

  assert.deepEqual(openNoteDraft(undefined), { mode: 'catatan', open: true, text: '' });
  assert.deepEqual(openNoteDraft({ mode: 'catatan', open: false, text: 'Catatan' }), {
    mode: 'catatan', open: true, text: 'Catatan',
  });

  const closed = closeDraft({ mode: 'balas', open: true, text: 'Tetap ada' });
  assert.deepEqual(closed, { mode: 'balas', open: false, text: 'Tetap ada' });

  const drafts = {
    a: { mode: 'balas', open: true, text: '  Baris satu  ' },
    b: { mode: 'balas', open: true, text: 'Teks berubah' },
  };
  assert.equal(draftAfterSuccess(drafts, 'a', 'Baris satu'), null);
  assert.deepEqual(draftAfterSuccess(drafts, 'b', 'Baris satu'), drafts.b);
  assert.equal(draftAfterSuccess(drafts, 'tidak-ada', 'Baris satu'), null);
});

test('validasi kirim: kosong dan spasi ditolak, batas 2000 karakter dihormati', () => {
  assert.equal(canSendDraft(''), false);
  assert.equal(canSendDraft('   \n  '), false);
  assert.equal(canSendDraft('Halo'), true);
  assert.equal(canSendDraft('x'.repeat(MAX_NOTE_LENGTH)), true);
  assert.equal(canSendDraft('x'.repeat(MAX_NOTE_LENGTH + 1)), false);
});

test('label pendukung: penulis komentar, keputusan dosen lain, dan tautan PDF', () => {
  assert.equal(requestAuthor({ request: { author_name: 'Dr. Andi' } }), 'Dr. Andi');
  assert.equal(requestAuthor({ request: { author_name: null } }), 'Dosen');
  assert.equal(requestAuthor({ request: { author_name: '   ' } }), 'Dosen');
  assert.equal(requestAuthor({ kind: 'catatan_mahasiswa', request: null }), 'Catatan mahasiswa');
  assert.equal(otherDecisionLabel('terima'), 'Dosen lain: diterima');
  assert.equal(otherDecisionLabel('perlu_perbaikan'), 'Dosen lain: minta perbaikan');
  assert.equal(otherDecisionLabel(null), '');
  assert.equal(canViewPdf({ request: { page_number: 2 }, answers: [] }), true);
  assert.equal(canViewPdf({ request: null, answers: [{ page_number: null }, { page_number: 3 }] }), true);
  assert.equal(canViewPdf({ request: { page_number: null }, answers: [{ page_number: null }] }), false);
});
