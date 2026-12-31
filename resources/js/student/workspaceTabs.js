/**
 * Logika murni tab panel ruang anotasi mahasiswa (tanpa React/DOM):
 * - angka tab "Permintaan perbaikan" termasuk permintaan lama (legacyRequest);
 * - tab awal revisi mengikuti ada/tidaknya permintaan dosen;
 * - panel terbuka saat ruang dibuka hanya di layar lebar, mode revisi, dan ada permintaan;
 * - atribusi tanggal permintaan lama berformat DD/MM (sama dengan panel tanggapan dosen).
 */

function itemCount(items) {
  return Array.isArray(items) ? items.length : 0;
}

export function requestTabCount({ requiredItems = [], legacyRequest = null } = {}) {
  const count = itemCount(requiredItems);
  if (count > 0) return count;
  return legacyRequest ? 1 : 0;
}

export function initialPanelTab({ mode = 'logbook', requiredItems = [], legacyRequest = null } = {}) {
  if (mode === 'revision' && (itemCount(requiredItems) > 0 || !!legacyRequest)) return 'second';
  return 'catatan';
}

export function initialPanelOpen({
  mode = 'logbook',
  requiredItems = [],
  legacyRequest = null,
  wide = false,
} = {}) {
  if (mode !== 'revision' || !wide) return false;
  return requestTabCount({ requiredItems, legacyRequest }) > 0;
}

export function formatLegacyRequestDate(value, now = new Date()) {
  if (!value) return '';
  const raw = String(value);
  let year;
  let month;
  let day;
  const match = raw.match(/^(\d{4})-(\d{2})-(\d{2})/);
  if (match) {
    year = Number(match[1]);
    month = Number(match[2]);
    day = Number(match[3]);
    if (!(month >= 1 && month <= 12 && day >= 1 && day <= 31)) return '';
  } else {
    const date = new Date(raw);
    if (Number.isNaN(date.getTime())) return '';
    year = date.getFullYear();
    month = date.getMonth() + 1;
    day = date.getDate();
  }
  const ref = now instanceof Date ? now : new Date(now);
  const suffix = year === ref.getFullYear() ? '' : `/${year}`;
  return `${String(day).padStart(2, '0')}/${String(month).padStart(2, '0')}${suffix}`;
}

export function legacyRequestAttribution(request, now = new Date()) {
  if (!request || typeof request !== 'object') return '';
  const name = String(request.author_name || '').trim() || 'Dosen';
  const date = formatLegacyRequestDate(request.reviewed_at, now);
  return date ? `Dari ${name}, ${date}` : `Dari ${name}`;
}
