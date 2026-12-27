/**
 * Logika murni panel tanggapan dosen: pengelompokan kartu dari server,
 * ringkasan, tujuan tombol lanjut, kartu perlu berikutnya, label tanggal
 * Indonesia pendek, dan pengelolaan draf balasan/catatan.
 * Tanpa React; data dari server tidak pernah diubah bentuknya.
 */

export const GROUP_ORDER = ['perlu', 'revisi', 'catatan', 'selesai'];

export const GROUP_LABELS = {
  perlu: 'Perlu ditinjau',
  revisi: 'Masuk permintaan revisi',
  catatan: 'Catatan',
  selesai: 'Selesai',
};

export const MAX_NOTE_LENGTH = 2000;

const BULAN_PENDEK = [
  'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
  'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
];

const STATUS_GROUP = {
  perlu_ditinjau: 'perlu',
  masuk_revisi: 'revisi',
  catatan: 'catatan',
  selesai: 'selesai',
};

function listOf(threads) {
  return Array.isArray(threads) ? threads.filter(Boolean) : [];
}

export function groupKeyFor(thread) {
  if (!thread) return 'perlu';
  return STATUS_GROUP[thread.status] || 'perlu';
}

const GROUP_TONES = {
  perlu: 'info',
  revisi: 'pending',
  catatan: 'neutral',
  selesai: 'success',
};

/** Tulisan status (dari GROUP_LABELS) dan nada warna untuk lencana status kartu. */
export function statusPresentation(status) {
  const group = groupKeyFor({ status });
  return {
    label: GROUP_LABELS[group],
    tone: GROUP_TONES[group] || 'info',
  };
}

/** "Versi N" bila data versi tersedia dan sah; kosong bila tidak ada. */
export function versionLabel(source) {
  if (!source || typeof source !== 'object') return '';
  const raw = source.version ?? source.file_version ?? source.source_file_version;
  if (raw == null || raw === '') return '';
  const value = Number(raw);
  if (!Number.isInteger(value) || value <= 0) return '';
  return `Versi ${value}`;
}

/** Keterangan redup pesan: versi (bila ada), tanggal, dan halaman/bukti. */
export function messageMeta(source, { page = null, pageFallback = '' } = {}) {
  const parts = [];
  const version = versionLabel(source);
  if (version) parts.push(version);
  const date = formatDateShort(source?.at);
  if (date) parts.push(date);
  if (page != null) parts.push(`Hal. ${page}`);
  else if (pageFallback) parts.push(pageFallback);
  return parts.join(' · ');
}

/** Kelompokkan kartu tanpa mengubah urutan dari server di tiap grup. */
export function groupThreads(threads) {
  const groups = { perlu: [], revisi: [], catatan: [], selesai: [] };
  for (const item of listOf(threads)) {
    groups[groupKeyFor(item)].push(item);
  }
  return groups;
}

export function summaryCounts(threads) {
  const groups = groupThreads(threads);
  return {
    perlu: groups.perlu.filter((t) => t.assessable === true).length,
    revisi: groups.revisi.length,
    catatan: groups.catatan.length,
    selesai: groups.selesai.length,
  };
}

export function hasAssessablePending(threads) {
  return summaryCounts(threads).perlu > 0;
}

/** "N perlu ditinjau · N masuk revisi · N selesai"; angka nol tidak ditulis. */
export function formatSummary(threads) {
  const counts = summaryCounts(threads);
  const parts = [];
  if (counts.perlu > 0) parts.push(`${counts.perlu} perlu ditinjau`);
  if (counts.revisi > 0) parts.push(`${counts.revisi} masuk revisi`);
  if (counts.selesai > 0) parts.push(`${counts.selesai} selesai`);
  return parts.join(' · ');
}

/**
 * Kemajuan = kartu yang sudah tidak berada di grup perlu / seluruh kartu.
 * Kartu tidak assessable tetap dihitung belum selesai ditinjau.
 */
export function progressFraction(threads) {
  const list = listOf(threads);
  if (list.length === 0) return 0;
  const groups = groupThreads(list);
  const done = list.length - groups.perlu.length;
  return Math.min(1, Math.max(0, done / list.length));
}

export function nextTarget(requestCount) {
  return Number(requestCount) > 0 ? 'revisi' : 'setujui';
}

export function nextButtonLabel(requestCount) {
  const count = Number(requestCount);
  if (Number.isFinite(count) && count > 0) {
    return `Lanjut ke Minta Revisi (${requestCount})`;
  }
  return 'Lanjut ke Setujui';
}

export function footerStatusText(threads) {
  const list = listOf(threads);
  if (list.length === 0) return 'Belum ada tanggapan untuk ditinjau.';

  const counts = summaryCounts(list);
  const groups = groupThreads(list);
  if (counts.perlu > 0) {
    return `${counts.perlu} tanggapan belum ditinjau.`;
  }
  if (groups.perlu.length > 0) {
    return 'Tanggapan yang tidak tertaut dinilai lewat Setujui atau Minta Revisi.';
  }
  if (counts.revisi > 0) {
    return 'Semua sudah ditinjau. Balasan dikirim bersama permintaan revisi.';
  }
  if (counts.catatan > 0) {
    return 'Semua sudah ditinjau.';
  }
  return 'Semua tanggapan sudah selesai.';
}

/**
 * Kunci kartu grup perlu berikutnya yang assessable sesudah `currentKey`.
 * Bila sampai akhir daftar, lanjut ke kartu assessable pertama yang tersisa.
 * Bila `currentKey` tidak ditemukan lagi di grup perlu (mis. sudah pindah
 * setelah respons server), pakai kartu assessable pertama yang tersisa.
 */
export function nextAssessableKey(threads, currentKey) {
  const perlu = groupThreads(threads).perlu;
  const index = perlu.findIndex((t) => t.key === currentKey);
  const start = index >= 0 ? index + 1 : 0;
  for (let step = 0; step < perlu.length; step += 1) {
    const item = perlu[(start + step) % perlu.length];
    if (item.key !== currentKey && item.assessable === true) return item.key;
  }
  return null;
}

export function formatDateShort(value, now = new Date()) {
  if (value == null || value === '') return '';
  const date = value instanceof Date ? value : new Date(value);
  if (Number.isNaN(date.getTime())) return '';
  const ref = now instanceof Date ? now : new Date(now);
  const day = date.getDate();
  const month = BULAN_PENDEK[date.getMonth()];
  const year = date.getFullYear();
  const suffix = year === ref.getFullYear() ? '' : ` ${year}`;
  return `${day} ${month}${suffix}`;
}

export function requestAuthor(thread) {
  if (!thread) return 'Dosen';
  if (thread.kind === 'catatan_mahasiswa') return 'Catatan mahasiswa';
  const name = typeof thread.request?.author_name === 'string'
    ? thread.request.author_name.trim()
    : '';
  return name || 'Dosen';
}

export function otherDecisionLabel(value) {
  if (value === 'terima') return 'Dosen lain: diterima';
  if (value === 'perlu_perbaikan') return 'Dosen lain: minta perbaikan';
  return '';
}

export function hasThreadPage(thread) {
  if (!thread) return false;
  if (thread.request?.page_number != null) return true;
  const answers = Array.isArray(thread.answers) ? thread.answers : [];
  return answers.some((a) => a && a.page_number != null);
}

export function canViewPdf(thread) {
  return hasThreadPage(thread);
}

export function draftFor(drafts, key) {
  if (!drafts || typeof drafts !== 'object') return undefined;
  const draft = drafts[key];
  return draft && typeof draft === 'object' ? draft : undefined;
}

export function canSendDraft(text) {
  const value = String(text ?? '');
  const trimmed = value.trim();
  return trimmed.length > 0 && value.length <= MAX_NOTE_LENGTH;
}

export function openReplyDraft(thread, existing) {
  if (existing && typeof existing === 'object') {
    return { ...existing, mode: 'balas', open: true };
  }
  const saved = thread?.status === 'masuk_revisi' && typeof thread?.own_assessment?.note === 'string'
    ? thread.own_assessment.note
    : '';
  return { mode: 'balas', open: true, text: saved };
}

export function openNoteDraft(existing) {
  if (existing && typeof existing === 'object') {
    return { ...existing, mode: 'catatan', open: true };
  }
  return { mode: 'catatan', open: true, text: '' };
}

export function closeDraft(draft) {
  if (!draft || typeof draft !== 'object') return draft;
  return { ...draft, open: false };
}

/**
 * Hasil pembersihan draf setelah simpan berhasil: `null` berarti hapus draf.
 * Draf yang teksnya berubah selama menunggu dikembalikan apa adanya.
 */
export function draftAfterSuccess(drafts, key, sentText) {
  const current = draftFor(drafts, key);
  if (!current) return null;
  const currentText = String(current.text ?? '').trim();
  const sent = String(sentText ?? '').trim();
  return currentText === sent ? null : drafts[key];
}
