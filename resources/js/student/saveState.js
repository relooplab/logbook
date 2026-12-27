/**
 * State machine penyimpanan draf/versi (murni, tanpa React):
 * dirty -> saving -> saved | error; 409 -> conflict (tidak menimpa server).
 * operation_id stabil per aksi logis sehingga retry/muat ulang tidak
 * menggandakan entri, kartu, atau anotasi.
 */

export function createSaveState() {
  return { status: 'idle', error: null, queued: false, lastSavedAt: null, conflict: null };
}

/**
 * Status muat ulang dipisah dari state aksi simpan agar galat, ketikan, dan
 * slot "Coba lagi" milik aksi lain tidak tersentuh.
 */
export function createReloadState() {
  return { status: 'idle', error: null };
}

export function reloadReducer(state, action) {
  const s = state || createReloadState();
  switch (action?.type) {
    case 'RELOAD_START':
      return { status: 'loading', error: null };
    case 'RELOAD_OK':
      return { status: 'idle', error: null };
    case 'RELOAD_FAIL':
      return { status: 'error', error: action?.error || 'Gagal memuat data terbaru.' };
    default:
      return s;
  }
}

/**
 * Muat ulang sukses hanya menutup konflik yang dimulainya. Bila ada konflik
 * baru selama fetch, banner dan state konflik tidak disentuh; bila state aksi
 * lain (mis. galat/Coba lagi B) yang aktif, state itu dipertahankan.
 */
export function reloadSuccessPlan({ saveState = null, conflictSeq = 0, startedConflictSeq = 0 } = {}) {
  const unchangedConflict = conflictSeq === startedConflictSeq;
  return {
    clearConflictBanner: unchangedConflict,
    clearSaveConflict: unchangedConflict && saveState?.status === 'conflict',
  };
}

export function saveReducer(state, action) {
  const s = state || createSaveState();
  switch (action?.type) {
    case 'EDIT':
      if (s.status === 'saving') return { ...s, queued: true };
      if (s.status === 'conflict') return { ...s, queued: true };
      return { ...s, status: 'dirty', error: null };
    case 'SAVE_START':
      return { ...s, status: 'saving', error: null, queued: false };
    case 'SAVE_OK':
      if (s.queued) return { ...s, status: 'dirty', queued: false, lastSavedAt: action?.savedAt ?? s.lastSavedAt };
      return { ...s, status: 'saved', error: null, queued: false, conflict: null, lastSavedAt: action?.savedAt ?? s.lastSavedAt };
    case 'SAVE_FAIL':
      return { ...s, status: 'error', error: action?.error || 'Gagal menyimpan', queued: false };
    case 'CONFLICT':
      return { ...s, status: 'conflict', conflict: action?.server || { message: 'Konflik versi' }, error: null };
    case 'RETRY':
      return { ...s, status: 'saving', error: null };
    case 'RESET':
      return createSaveState();
    default:
      return s;
  }
}

/**
 * Slot aksi gagal terakhir untuk tombol "Coba lagi".
 * remember(fn) menyimpan thunk; take() mengambil lalu mengosongkan agar
 * retry hanya sekali jalan (kegagalan berikutnya remember ulang).
 */
export function createRetrySlot() {
  let action = null;
  return {
    remember(fn) {
      if (typeof fn === 'function') action = fn;
      return action;
    },
    take() {
      const fn = action;
      action = null;
      return fn;
    },
    clear() {
      action = null;
    },
    has() {
      return action !== null;
    },
  };
}

export function canSubmitSave(state) {
  const status = state?.status || 'idle';
  return status === 'saved' || status === 'idle';
}

export function saveLabel(state, localDirty = false) {
  const status = state?.status || 'idle';
  if (localDirty && (status === 'saved' || status === 'idle')) return 'Belum disimpan';
  switch (status) {
    case 'saving': return 'Menyimpan…';
    case 'saved': return 'Tersimpan';
    case 'error': return 'Gagal menyimpan — Coba lagi';
    case 'conflict': return 'Konflik versi — muat ulang data';
    case 'dirty': return 'Belum tersimpan';
    default: return '';
  }
}

function stableValue(value) {
  if (Array.isArray(value)) return value.map(stableValue);
  if (value && typeof value === 'object') {
    const out = {};
    for (const key of Object.keys(value).sort()) out[key] = stableValue(value[key]);
    return out;
  }
  return value;
}

function fnv1a(text) {
  let hash = 0x811c9dc5;
  for (let i = 0; i < text.length; i++) {
    hash ^= text.charCodeAt(i);
    hash = Math.imul(hash, 0x01000193) >>> 0;
  }
  return hash.toString(16).padStart(8, '0');
}

export function makeOperationId(action, parts) {
  const name = String(action || 'op').replace(/[^a-z0-9-]/gi, '-').toLowerCase();
  const payload = JSON.stringify(stableValue(parts ?? {}));
  const id = `lb-${name}-${fnv1a(payload)}`;
  return id.slice(0, 100);
}

/**
 * 409: jangan terapkan state lokal basi ke server. State server diambil utuh;
 * perubahan lokal disimpan terpisah (localOnly) agar pengguna memilih sendiri.
 */
export function resolveConflict({ local, server }) {
  const serverData = server && typeof server === 'object' ? server : {};
  const localData = local && typeof local === 'object' ? local : {};
  const merged = JSON.parse(JSON.stringify(serverData));
  const localOnly = {};
  for (const key of Object.keys(localData)) {
    if (!(key in merged) || JSON.stringify(localData[key]) !== JSON.stringify(merged[key])) {
      localOnly[key] = localData[key];
    }
  }
  return {
    conflict: true,
    autoRetry: false,
    merged,
    localOnly,
    message: 'Data di server lebih baru. Perubahan lokal tidak ditimpa otomatis — muat ulang lalu gabungkan.',
  };
}
