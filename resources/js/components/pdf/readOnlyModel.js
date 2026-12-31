/**
 * Logika murni viewer PDF mahasiswa mode baca saja (tanpa React/DOM):
 * - normalisasi daftar permintaan perbaikan yang sudah terbit dari server;
 * - target gulir halaman/lokasi untuk kartu permintaan;
 * - keputusan cabang gulir (berkas ini, berkas sebelumnya, atau tidak bisa diklik);
 * - tab awal panel mengikuti ada/tidaknya permintaan.
 */

function positivePage(value) {
  const n = Number(value);
  return Number.isFinite(n) && n > 0 ? Math.trunc(n) : null;
}

function normalizeLocation(raw) {
  if (!raw || typeof raw !== 'object') return null;
  const keys = ['x1', 'y1', 'x2', 'y2'];
  if (!keys.every((key) => Number.isFinite(Number(raw[key])))) return null;
  return {
    x1: Number(raw.x1),
    y1: Number(raw.y1),
    x2: Number(raw.x2),
    y2: Number(raw.y2),
  };
}

export function normalizeRepairRequests(list) {
  const source = Array.isArray(list) ? list : [];
  const out = [];
  source.forEach((item, index) => {
    if (!item || typeof item !== 'object') return;
    const page = positivePage(item.page_number);
    const location = normalizeLocation(item.location);
    const text = String(item.text ?? '');
    const trimmedText = text.trim();
    const rawInstruction = String(item.instruction ?? '').trim();
    const author = String(item.author_name ?? '').trim();
    const studentNote = String(item.student_note ?? '').trim();
    out.push({
      id: item.id ?? `request-${index}`,
      point_id: item.point_id ?? null,
      text,
      instruction: rawInstruction !== '' && rawInstruction !== trimmedText ? rawInstruction : '',
      author_name: author || 'Dosen',
      page_number: page,
      location,
      location_available: page !== null || location !== null,
      is_general: item.is_general === true || (page === null && location === null),
      student_note: studentNote,
      source_entry_id: item.source_entry_id ?? null,
      source_comment_id: item.source_comment_id ?? null,
      published_at: item.published_at ?? null,
    });
  });
  return out;
}

/** Target gulir kartu permintaan; null untuk permintaan umum tanpa lokasi. */
export function repairRequestTarget(item) {
  if (!item || typeof item !== 'object') return null;
  const page = positivePage(item.page_number);
  const location = normalizeLocation(item.location);
  if (page === null && location === null) return null;
  return { page, location };
}

/**
 * Keputusan gulir kartu permintaan yang selalu merujuk berkas utama (draft).
 * - sumber entri ini: gulir viewer utama (pindah berkas dulu bila aktif catatan);
 * - sumber entri induk + panel banding terbuka: gulir panel banding;
 * - selain itu / tanpa berkas utama: tidak bisa diklik (pesan bila lokasi di berkas lain).
 */
export function repairRequestScrollPlan(item, {
  entryId = null,
  parentEntryId = null,
  compareOpen = false,
  activeType = 'draft',
  hasMainFile = true,
} = {}) {
  const target = repairRequestTarget(item);
  if (!hasMainFile || !target || target.page == null) {
    return { mode: 'none', target: null, switchToMain: false, message: null };
  }
  const source = item?.source_entry_id ?? entryId;
  const isOwnEntry = source == null || entryId == null || String(source) === String(entryId);
  if (isOwnEntry) {
    return {
      mode: 'main',
      target,
      switchToMain: activeType !== 'draft',
      message: null,
    };
  }
  const isParent = parentEntryId != null && String(source) === String(parentEntryId);
  if (isParent && compareOpen) {
    return { mode: 'compare', target, switchToMain: false, message: null };
  }
  return {
    mode: 'unavailable',
    target,
    switchToMain: false,
    message: `Lokasi ada di berkas sebelumnya, hal. ${target.page}.`,
  };
}

export function initialViewerPanelTab({ requests = [], role = 'mahasiswa' } = {}) {
  if (role !== 'mahasiswa') return 'catatan';
  return Array.isArray(requests) && requests.length > 0 ? 'second' : 'catatan';
}

export function requestCountLabel(count) {
  const n = Number.isFinite(Number(count)) && Number(count) > 0 ? Math.trunc(Number(count)) : 0;
  return `${n} permintaan`;
}
