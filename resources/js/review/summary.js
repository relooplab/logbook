/**
 * Logika murni tampilan ringkasan & filter ruang kerja review dosen.
 * Semua angka berasal dari proyeksi server (`summary`, `review`); fungsi di
 * sini tidak pernah menghitung ulang total atau syarat persetujuan dari
 * daftar yang sudah difilter.
 */

export const REVIEW_FILTERS = [
  { key: 'semua', label: 'Semua' },
  { key: 'pending', label: 'Perlu ditinjau' },
  { key: 'accepted', label: 'Diterima' },
  { key: 'blocked', label: 'Perlu perbaikan' },
  { key: 'tinjau_nanti', label: 'Tinjau nanti' },
  { key: 'legacy', label: 'Catatan mahasiswa' },
];

function count(value) {
  const n = Number(value);
  return Number.isFinite(n) && n > 0 ? n : 0;
}

/**
 * Teks ringkasan yang sama di panel, detail, dan Quick Review.
 * Revisi: "x dari y ditanggapi[ · a Sudah · b Sebagian · c Belum][ · d diterima dosen]";
 * tanpa permintaan wajib: "n tanggapan[ · d diterima dosen]".
 * Logbook baru: jumlah catatan (bukan persentase).
 */
export function formatReviewSummary(summary, review = null, isReviewer = true) {
  const s = summary || {};
  if ((s.mode || 'logbook') === 'revision') {
    const required = count(s.required);
    const answered = count(s.answered);
    const accepted = count(review && review.accepted != null ? review.accepted : s.verified_accepted);
    let text;
    if (required <= 0) {
      text = `${count(s.notes_count)} tanggapan`;
    } else {
      const claims = s.claims || {};
      const sudah = count(s.claims_sudah ?? claims.Sudah);
      const sebagian = count(s.claims_sebagian ?? claims.Sebagian);
      const belum = count(s.claims_belum ?? claims.Belum);
      text = `${answered} dari ${required} ditanggapi`;
      if (sudah + sebagian + belum > 0) {
        text += ` · ${sudah} Sudah · ${sebagian} Sebagian · ${belum} Belum`;
      }
    }
    if (isReviewer) text += ` · ${accepted} diterima dosen`;
    return text;
  }
  return `${count(s.notes_count)} catatan`;
}

/** Ringkasan matriks persetujuan (sumber: `review` server). */
export function reviewProgressText(review) {
  if (!review) return '';
  const parts = [`${count(review.accepted)} dari ${count(review.points)} poin diterima`];
  if (count(review.pending) > 0) parts.push(`${count(review.pending)} perlu ditinjau`);
  if (count(review.blocked) > 0) parts.push(`${count(review.blocked)} terblokir`);
  return parts.join(' · ');
}

export function pointStatusKey(point) {
  if (!point) return 'pending';
  if (point.legacy === true) return 'legacy';
  const own = point.own_assessment && point.own_assessment.decision;
  if (point.verification === 'accepted') return 'accepted';
  if (point.verification === 'blocked') return 'blocked';
  if (own === 'tinjau_nanti') return 'tinjau_nanti';
  return 'pending';
}

export function verificationLabel(verification) {
  if (verification === 'accepted') return 'Diterima';
  if (verification === 'blocked') return 'Perlu perbaikan';
  return 'Perlu ditinjau';
}

/** Label badge netral kartu poin; poin tanpa nomor dibedakan menurut asalnya. */
export function pointBadgeLabel(point) {
  if (!point || point.legacy !== true) return verificationLabel(point?.verification);
  return point.origin === 'catatan' ? 'Catatan mahasiswa' : 'Tanpa lokasi';
}

/** Chip filter yang relevan: Semua dan chip aktif selalu tampil. */
export function visibleFilters(points, activeKey = 'semua') {
  const list = Array.isArray(points) ? points : [];
  const present = new Set(list.map((p) => pointStatusKey(p)));
  return REVIEW_FILTERS.filter((f) => f.key === 'semua' || f.key === activeKey || present.has(f.key));
}

/** Menyaring tampilan daftar poin; objek summary/review tidak disentuh. */
export function filterPoints(points, key = 'semua') {
  const list = Array.isArray(points) ? points : [];
  if (!key || key === 'semua') return list.slice();
  return list.filter((p) => pointStatusKey(p) === key);
}
