/**
 * Logika murni butir menu lihat untuk ruang anotasi PDF.
 * Ikon disimpan sebagai kunci ('outline' / 'spread') agar dapat diuji di Node;
 * viewMenu.jsx memetakannya ke komponen ikon yang sama seperti sebelumnya.
 */

export function viewMenuItems({
  leftOpen = false,
  onToggleOutline,
  spreadOn = false,
  onToggleSpread,
  isMobile = false,
  spreadDisabled = false,
  spreadDisabledTitle,
} = {}) {
  const items = [{
    key: 'outline',
    label: 'Daftar isi & halaman',
    tool: 'toggle-outline',
    pressed: !!leftOpen,
    on: !!leftOpen,
    onClick: onToggleOutline,
    icon: 'outline',
    header: true,
  }];
  if (!isMobile) {
    items.push({
      key: 'spread',
      label: 'Dua halaman',
      tool: 'toggle-spread',
      pressed: !!spreadOn,
      on: !!spreadOn,
      disabled: !!spreadDisabled,
      title: spreadDisabled
        ? (spreadDisabledTitle || 'Matikan mode banding dulu untuk memakai dua halaman')
        : 'Tampilkan dua halaman berdampingan',
      onClick: onToggleSpread,
      icon: 'spread',
      header: true,
    });
  }
  return items;
}

/**
 * Buang garis pemisah yang tidak punya isi di kiri/kanannya: tidak boleh
 * dobel, di awal, atau di akhir daftar menu.
 */
export function normalizeMenuSeparators(items = []) {
  const out = [];
  for (const item of Array.isArray(items) ? items : []) {
    if (!item) continue;
    if (item.type === 'separator') {
      if (!out.length || out[out.length - 1]?.type === 'separator') continue;
      out.push(item);
    } else {
      out.push(item);
    }
  }
  while (out.length && out[out.length - 1]?.type === 'separator') out.pop();
  return out;
}

/**
 * Pisahkan butir menu menjadi ikon header (hanya layar > 960 px) dan sisa
 * menu ⋯. Di layar sempit semua butir tetap di menu. Pemisah pada sisa menu
 * selalu dibersihkan.
 */
export function splitHeaderMenuItems(items = [], { narrow = false } = {}) {
  const header = [];
  const menu = [];
  for (const item of Array.isArray(items) ? items : []) {
    if (!item) continue;
    if (!narrow && item.type !== 'separator' && item.header === true) {
      header.push(item);
    } else {
      menu.push(item);
    }
  }
  return { header, menu: normalizeMenuSeparators(menu) };
}
