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
    });
  }
  return items;
}
