import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

import {
  parseFormKey,
  firstAwaitingItem,
  resolveReviewSelection,
} from '../../resources/js/finalization/selection.js';

const students = [
  { id: 11, group: 'mhs', isFinal: false, items: ['abstrak', 'keyword'], awaiting: [] },
  {
    id: 12,
    group: 'perlu',
    isFinal: false,
    items: ['abstrak', 'keyword', 'cover', 'full_file'],
    awaiting: ['keyword', 'abstrak'],
  },
  { id: 13, group: 'selesai', isFinal: true, items: ['full_file'], awaiting: [] },
  { id: 14, group: 'perlu', isFinal: false, items: ['full_file'], awaiting: ['full_file'] },
];

test('parseFormKey memecah aksi, id finalisasi, dan item; menolak kunci rusak', () => {
  assert.deepEqual(parseFormKey('approve:12:abstrak'), {
    action: 'approve',
    finalizationId: 12,
    item: 'abstrak',
  });
  assert.deepEqual(parseFormKey('approve-all:12:all'), {
    action: 'approve-all',
    finalizationId: 12,
    item: 'all',
  });
  assert.deepEqual(parseFormKey('selesai:14:selesai'), {
    action: 'selesai',
    finalizationId: 14,
    item: 'selesai',
  });
  assert.equal(parseFormKey(''), null);
  assert.equal(parseFormKey('rusak'), null);
  assert.equal(parseFormKey('approve:abc:abstrak'), null);
  assert.equal(parseFormKey('approve:12'), null);
});

test('berkas pertama yang menunggu mengikuti urutan items(), fallback berkas pertama', () => {
  assert.equal(firstAwaitingItem(students[1]), 'abstrak');
  assert.equal(firstAwaitingItem(students[0]), 'abstrak');
  assert.equal(firstAwaitingItem({ items: ['full_file'], awaiting: ['full_file'] }), 'full_file');
  assert.equal(firstAwaitingItem({ items: [], awaiting: [] }), null);
});

test('desktop memilih kelompok awal Perlu keputusan, mahasiswa pertama, dan berkas menunggu pertama', () => {
  const state = resolveReviewSelection({
    students,
    oldForm: '',
    intent: '',
    hash: '',
    isDesktop: true,
  });

  assert.equal(state.groupId, 'perlu');
  assert.equal(state.studentId, 12);
  assert.equal(state.panel, 'abstrak');
  assert.equal(state.view, 'detail');
  assert.equal(state.source, 'default');
  assert.equal(state.reasonItem, null);
});

test('kelompok awal: Perlu -> Di mahasiswa -> Selesai, dan ponsel awalnya menampilkan daftar', () => {
  const tanpaPerlu = students.filter((s) => s.group !== 'perlu');
  const mhs = resolveReviewSelection({
    students: tanpaPerlu,
    oldForm: '',
    intent: '',
    hash: '',
    isDesktop: true,
  });
  assert.equal(mhs.groupId, 'mhs');
  assert.equal(mhs.studentId, 11);
  assert.equal(mhs.panel, 'abstrak');

  const selesaiOnly = students.filter((s) => s.group === 'selesai');
  const selesai = resolveReviewSelection({
    students: selesaiOnly,
    oldForm: '',
    intent: '',
    hash: '',
    isDesktop: true,
  });
  assert.equal(selesai.groupId, 'selesai');
  assert.equal(selesai.studentId, 13);
  assert.equal(selesai.panel, 'full_file');

  const mobile = resolveReviewSelection({
    students,
    oldForm: '',
    intent: '',
    hash: '',
    isDesktop: false,
  });
  assert.equal(mobile.groupId, 'perlu');
  assert.equal(mobile.studentId, null);
  assert.equal(mobile.panel, null);
  assert.equal(mobile.view, 'list');

  const kosong = resolveReviewSelection({
    students: [],
    oldForm: '',
    intent: '',
    hash: '',
    isDesktop: true,
  });
  assert.equal(kosong.groupId, 'perlu');
  assert.equal(kosong.studentId, null);
  assert.equal(kosong.panel, null);
});

test('hash #finalisasi-{id} membuka mahasiswa itu dan hash tak dikenal diabaikan', () => {
  const desktop = resolveReviewSelection({
    students,
    oldForm: '',
    intent: '',
    hash: '#finalisasi-14',
    isDesktop: true,
  });
  assert.equal(desktop.studentId, 14);
  assert.equal(desktop.groupId, 'perlu');
  assert.equal(desktop.panel, 'full_file');
  assert.equal(desktop.view, 'detail');
  assert.equal(desktop.source, 'hash');
  assert.equal(desktop.panel, 'full_file');

  const mhsHash = resolveReviewSelection({
    students,
    oldForm: '',
    intent: '',
    hash: '#finalisasi-11',
    isDesktop: false,
  });
  assert.equal(mhsHash.studentId, 11);
  assert.equal(mhsHash.groupId, 'mhs');
  assert.equal(mhsHash.panel, 'abstrak');
  assert.equal(mhsHash.view, 'detail');
  assert.equal(mhsHash.source, 'hash');

  const unknown = resolveReviewSelection({
    students,
    oldForm: '',
    intent: '',
    hash: '#finalisasi-999',
    isDesktop: false,
  });
  assert.equal(unknown.studentId, null);
  assert.equal(unknown.view, 'list');
  assert.equal(unknown.groupId, 'perlu');
  assert.equal(unknown.source, 'default');
});

test('galat validasi (old _form) menang atas hash dan membuka kotak yang sama', () => {
  const unlock = resolveReviewSelection({
    students,
    oldForm: 'unlock:12:keyword',
    intent: '',
    hash: '#finalisasi-14',
    isDesktop: false,
  });
  assert.equal(unlock.studentId, 12);
  assert.equal(unlock.groupId, 'perlu');
  assert.equal(unlock.panel, 'keyword');
  assert.equal(unlock.view, 'detail');
  assert.equal(unlock.source, 'validation');
  assert.equal(unlock.reasonItem, 'keyword');

  const nilai = resolveReviewSelection({
    students,
    oldForm: 'nilai:14:nilai',
    intent: '',
    hash: '#finalisasi-12',
    isDesktop: true,
  });
  assert.equal(nilai.studentId, 14);
  assert.equal(nilai.panel, 'nilai');
  assert.equal(nilai.reasonItem, null);
  assert.equal(nilai.source, 'validation');

  const approveAll = resolveReviewSelection({
    students,
    oldForm: 'approve-all:12:all',
    intent: '',
    hash: '',
    isDesktop: true,
  });
  assert.equal(approveAll.studentId, 12);
  assert.equal(approveAll.panel, 'abstrak');
  assert.equal(approveAll.source, 'validation');

  const rusak = resolveReviewSelection({
    students,
    oldForm: 'bukan-form',
    intent: '',
    hash: '#finalisasi-14',
    isDesktop: true,
  });
  assert.equal(rusak.studentId, 14);
  assert.equal(rusak.source, 'hash');
});

test('intent setelah aksi: mahasiswa sama, berkas menunggu berikutnya, atau tetap di berkas tadi', () => {
  // Setelah abstrak disetujui, state server hanya menyisakan keyword di awaiting.
  const afterApprove = students.map((s) => (
    s.id === 12 ? { ...s, awaiting: ['keyword'] } : s
  ));
  const state = resolveReviewSelection({
    students: afterApprove,
    oldForm: '',
    intent: 'approve:12:abstrak',
    hash: '',
    isDesktop: true,
  });
  assert.equal(state.studentId, 12);
  assert.equal(state.groupId, 'perlu');
  assert.equal(state.panel, 'keyword');
  assert.equal(state.source, 'intent');

  // Tidak ada menunggu lagi: tetap di berkas yang tadi diputuskan.
  const none = resolveReviewSelection({
    students: students.map((s) => (s.id === 12 ? { ...s, awaiting: [] } : s)),
    oldForm: '',
    intent: 'reject:12:keyword',
    hash: '',
    isDesktop: true,
  });
  assert.equal(none.studentId, 12);
  assert.equal(none.panel, 'keyword');
  assert.equal(none.source, 'intent');

  // Program menjadi Selesai: tab Nilai & penyelesaian.
  const finished = resolveReviewSelection({
    students: students.map((s) => (s.id === 12 ? { ...s, group: 'selesai', isFinal: true, awaiting: [] } : s)),
    oldForm: '',
    intent: 'approve:12:full_file',
    hash: '',
    isDesktop: true,
  });
  assert.equal(finished.studentId, 12);
  assert.equal(finished.groupId, 'selesai');
  assert.equal(finished.panel, 'nilai');
  assert.equal(finished.source, 'intent');

  // Simpan nilai / status penyelesaian: tetap di tab Nilai & penyelesaian.
  const nilai = resolveReviewSelection({
    students,
    oldForm: '',
    intent: 'nilai:14:nilai',
    hash: '#finalisasi-12',
    isDesktop: true,
  });
  assert.equal(nilai.studentId, 14);
  assert.equal(nilai.panel, 'nilai');
  assert.equal(nilai.source, 'intent');

  const selesai = resolveReviewSelection({
    students,
    oldForm: '',
    intent: 'selesai:14:selesai',
    hash: '#finalisasi-12',
    isDesktop: true,
  });
  assert.equal(selesai.studentId, 14);
  assert.equal(selesai.panel, 'nilai');
  assert.equal(selesai.source, 'intent');
});

test('entry point review memakai showModal, pageshow bfcache, sessionStorage sekali baca, dan history tanpa lompat', () => {
  const source = readFileSync(new URL('../../resources/js/finalization-review.js', import.meta.url), 'utf8');
  for (const token of [
    'showModal',
    'pageshow',
    'persisted',
    'sessionStorage',
    'removeItem',
    'history.pushState',
    'history.back',
    '.hidden',
  ]) {
    assert.ok(source.includes(token), `finalization-review.js harus memuat ${token}`);
  }
  assert.doesNotMatch(source, /\.innerHTML\s*=/, 'Data tidak boleh dimasukkan lewat innerHTML.');
  const css = readFileSync(new URL('../../resources/css/finalization-review.css', import.meta.url), 'utf8');
  assert.match(css, /@media\s*\(min-width:\s*1024px\)/);
  assert.match(css, /prefers-reduced-motion/);
  assert.match(css, /\[hidden\]/);
});
