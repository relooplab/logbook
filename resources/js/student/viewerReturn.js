/**
 * Menambahkan return_to (halaman asal) ke URL viewer PDF.
 *
 * Dipakai untuk tautan viewer yang dirender di sisi klien (workspace
 * create-revisi/create) agar tombol kembali di viewer mendarat kembali di
 * halaman asal, termasuk setelah konfigurasi workspace di-refresh dari server.
 */
export function withReturnTo(url, currentHref) {
  if (!url || !currentHref) return url;
  try {
    const here = new URL(currentHref);
    if (here.pathname.includes('/pdf/viewer')) return url;
    const target = new URL(url, here.origin);
    if (target.origin !== here.origin) return url;
    target.searchParams.set('return_to', here.pathname + here.search);
    return target.pathname + target.search + target.hash;
  } catch {
    return url;
  }
}
