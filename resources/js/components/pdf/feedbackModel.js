/**
 * Logika murni pemilih sumber umpan balik (dapat diuji node --test):
 * label status/aksi anotasi, pilihan checkbox, pratinjau, dan penambahan
 * ke draf manual tanpa menimpa.
 */

export const ANNOTATION_STATUS_LABELS = {
  open: 'Baru',
  addressed: 'Dibalas',
  resolved: 'Ditinjau',
};

export function annotationStatusLabel(status) {
  return ANNOTATION_STATUS_LABELS[status] || ANNOTATION_STATUS_LABELS.open;
}

/**
 * Label tombol status diskusi. Reviewer menandai catatan "ditinjau" (bukan
 * menyetujui dokumen); mahasiswa menandai klaim sudah ditanggapi. Status
 * ditinjau/dibalas dapat dibuka kembali.
 */
export function feedbackToggleLabel(meta, canReview) {
  const status = meta?.resolutionStatus || meta?.resolution_status || 'open';
  if (status === 'resolved') return 'Buka kembali';
  if (!canReview && status === 'addressed') return 'Buka kembali';
  return canReview ? 'Tandai sebagai ditinjau' : 'Tandai sudah ditanggapi';
}

/** Toggle ID sumber dalam daftar terpilih, buang duplikat & id kosong. */
export function toggleSelectedSource(selected, id) {
  const list = Array.isArray(selected) ? selected.filter((x) => typeof x === 'string' && x !== '') : [];
  const key = typeof id === 'string' ? id : (id == null ? '' : String(id));
  if (key === '') return list;
  const set = new Set(list);
  if (set.has(key)) set.delete(key);
  else set.add(key);
  return Array.from(set);
}

/** ID terpilih dalam urutan katalog server (bukan urutan klik). */
export function orderedSelectedSourceIds(sources, selected) {
  const chosen = new Set(Array.isArray(selected) ? selected : []);
  return (Array.isArray(sources) ? sources : [])
    .filter((source) => source && chosen.has(source.id))
    .map((source) => source.id);
}

/** Pratinjau bernomor hanya untuk sumber terpilih; kosong bila belum memilih. */
export function buildSelectionPreview(sources, selected) {
  const chosen = new Set(Array.isArray(selected) ? selected : []);
  const lines = (Array.isArray(sources) ? sources : [])
    .filter((source) => source && chosen.has(source.id))
    .map((source, index) => `${index + 1}. ${source.preview || ''}`);
  return lines.join('\n');
}

/** Tambahkan blok ke teks manual yang ada dengan pemisah paragraf; jangan menimpa. */
export function appendDraftText(existing, addition) {
  const base = String(existing ?? '').replace(/\s+$/, '');
  const extra = String(addition ?? '').trim();
  if (extra === '') return base;
  if (base.trim() === '') return extra;
  return `${base}\n\n${extra}`;
}

/** Pesan saat hasil tambah ke draf belum pasti (respons hilang/5xx/body rusak). */
export const DRAFT_UNCERTAIN_MESSAGE = 'Belum pasti tersimpan. Klik Coba lagi untuk memastikan; pilihan dikunci agar tidak ganda.';
export const DRAFT_BLOCK_MISSING_MESSAGE = 'Catatan ini sudah pernah ditambahkan, tetapi tidak ditemukan utuh di draf saat ini karena draf sudah diubah. Klik Tambahkan ke draf bila masih diperlukan.';

/**
 * Buat operation id untuk satu percobaan tambah ke draf.
 * Utamakan crypto.randomUUID; situs lewat http memakai cadangan getRandomValues.
 */
export function createOperationId(cryptoImpl = (typeof globalThis !== 'undefined' ? globalThis.crypto : null)) {
  if (cryptoImpl && typeof cryptoImpl.randomUUID === 'function') {
    return cryptoImpl.randomUUID();
  }
  if (cryptoImpl && typeof cryptoImpl.getRandomValues === 'function') {
    const bytes = new Uint8Array(16);
    cryptoImpl.getRandomValues(bytes);
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
  }
  throw new Error('Crypto tidak tersedia untuk membuat operation id.');
}

function draftUncertainMessage(serverMessage) {
  const extra = typeof serverMessage === 'string' ? serverMessage.trim() : '';
  return extra ? `${DRAFT_UNCERTAIN_MESSAGE} ${extra}` : DRAFT_UNCERTAIN_MESSAGE;
}

/**
 * Id yang dipertahankan setelah hasil missing: selama katalog belum berhasil
 * dimuat, jangan buang pilihan; buang id yang hilang hanya setelah dimuat.
 */
export function idsAfterMissing(catalogLoaded, selectedIds, catalogSourceIds) {
  const ids = Array.isArray(selectedIds) ? selectedIds : [];
  if (!catalogLoaded) return ids;
  const available = new Set(Array.isArray(catalogSourceIds) ? catalogSourceIds : []);
  return ids.filter((id) => available.has(id));
}

/**
 * Versi draf dari hasil missing hanya boleh diteruskan bila teks server sama
 * dengan teks tersimpan terakhir yang diketahui klien (bukan perubahan tab lain).
 */
export function missingDraftVersion(data, lastSavedText) {
  if (!data || typeof data !== 'object') return null;
  if (typeof data.feedback_dosen !== 'string') return null;
  if (data.feedback_dosen !== String(lastSavedText ?? '')) return null;
  if (data.draft_version == null) return null;
  const version = Number(data.draft_version);
  return Number.isFinite(version) ? version : null;
}

/**
 * Golangkan hasil tambah ke draf:
 * - success (2xx + JSON ok:true) dan 409 biasa/422 = pasti (hapus operasi tertunda);
 * - 409 retryable: true, fetch gagal, 5xx, body bukan JSON/ok tak terbaca, status lain = belum pasti.
 */
export function classifyDraftOutcome({
  networkError = false,
  status = 0,
  ok = false,
  parsed = false,
  data = null,
} = {}) {
  const numericStatus = Number(status) || 0;
  const serverMessage = data && typeof data.message === 'string' ? data.message : '';
  if (networkError) {
    return { kind: 'uncertain', status: 0, data: null, serverMessage: '', message: DRAFT_UNCERTAIN_MESSAGE };
  }
  if (numericStatus === 409 && data && data.retryable === true) {
    return {
      kind: 'uncertain',
      status: numericStatus,
      data,
      serverMessage,
      message: draftUncertainMessage(serverMessage),
    };
  }
  if (numericStatus === 409 || numericStatus === 422) {
    return { kind: 'definite', status: numericStatus, data, serverMessage, message: serverMessage };
  }
  if (ok === true && numericStatus >= 200 && numericStatus < 300) {
    if (parsed && data && data.reused === true && data.block_present === false) {
      return {
        kind: 'missing',
        status: numericStatus,
        data,
        serverMessage: '',
        message: DRAFT_BLOCK_MISSING_MESSAGE,
      };
    }
    if (parsed && data && data.ok === true) {
      return { kind: 'success', status: numericStatus, data, serverMessage: '', message: '' };
    }
    return {
      kind: 'uncertain',
      status: numericStatus,
      data,
      serverMessage,
      message: draftUncertainMessage(serverMessage),
    };
  }
  return {
    kind: 'uncertain',
    status: numericStatus,
    data,
    serverMessage,
    message: draftUncertainMessage(serverMessage),
  };
}
