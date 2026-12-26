/**
 * Logika murni tab panel ruang anotasi mahasiswa (tanpa React/DOM):
 * - angka tab "Permintaan perbaikan" termasuk permintaan lama (legacyRequest);
 * - tab awal revisi mengikuti ada/tidaknya permintaan dosen;
 * - panel terbuka saat ruang dibuka hanya di layar lebar, mode revisi, dan ada permintaan;
 * - atribusi tanggal permintaan lama berformat Indonesia.
 */

const MONTHS_ID = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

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

export function formatLegacyRequestDate(value) {
  if (!value) return '';
  const raw = String(value);
  const match = raw.match(/^(\d{4})-(\d{2})-(\d{2})/);
  if (match) {
    const year = Number(match[1]);
    const month = Number(match[2]);
    const day = Number(match[3]);
    if (month >= 1 && month <= 12 && day >= 1 && day <= 31) {
      return `${day} ${MONTHS_ID[month - 1]} ${year}`;
    }
    return '';
  }
  const date = new Date(raw);
  if (Number.isNaN(date.getTime())) return '';
  return `${date.getDate()} ${MONTHS_ID[date.getMonth()]} ${date.getFullYear()}`;
}

export function legacyRequestAttribution(request) {
  if (!request || typeof request !== 'object') return '';
  const name = String(request.author_name || '').trim() || 'Dosen';
  const date = formatLegacyRequestDate(request.reviewed_at);
  return date ? `Dari ${name}, ${date}` : `Dari ${name}`;
}
