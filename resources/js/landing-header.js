/*
 * Header publik: tombol tema dan menu ponsel.
 * Dipakai landing (lewat landing.js) dan halaman publik lain (entri Vite sendiri).
 * Kunci localStorage tema sama dengan aplikasi ('lbta-theme').
 */
const root = document.documentElement;

/* ---------- Tema ---------- */
const themeButtons = Array.from(document.querySelectorAll('[data-theme-toggle]'));
const themeMeta = document.querySelector('meta[name="theme-color"]');
function syncTheme() {
    const dark = root.classList.contains('dark');
    document.querySelectorAll('[data-icon-dark]').forEach((icon) => icon.classList.toggle('hidden', !dark));
    document.querySelectorAll('[data-icon-light]').forEach((icon) => icon.classList.toggle('hidden', dark));
    if (themeMeta) themeMeta.setAttribute('content', dark ? '#080809' : '#fafafa');
}
syncTheme();
themeButtons.forEach((button) => {
    button.addEventListener('click', () => {
        root.classList.toggle('dark');
        try { localStorage.setItem('lbta-theme', root.classList.contains('dark') ? 'dark' : 'light'); } catch (e) { /* mode privat */ }
        syncTheme();
    });
});

/* ---------- Menu ponsel ---------- */
const menuButton = document.querySelector('#landing-menu-toggle');
const menu = document.querySelector('#landing-mobile-nav');
function setMenu(open) {
    if (!menu || !menuButton) return;
    menu.hidden = !open;
    menu.classList.toggle('hidden', !open);
    menuButton.setAttribute('aria-expanded', String(open));
    menuButton.setAttribute('aria-label', open ? 'Tutup navigasi' : 'Buka navigasi');
    menuButton.querySelectorAll('[data-menu-icon]').forEach((icon) => icon.classList.toggle('hidden', icon.dataset.menuIcon !== (open ? 'close' : 'open')));
}
if (menuButton && menu) {
    menuButton.addEventListener('click', () => setMenu(menuButton.getAttribute('aria-expanded') !== 'true'));
    Array.from(menu.querySelectorAll('a')).forEach((link) => link.addEventListener('click', () => setMenu(false)));
    window.addEventListener('resize', () => {
        if (window.innerWidth >= 1024 && menuButton.getAttribute('aria-expanded') === 'true') setMenu(false);
    });
}
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && menuButton?.getAttribute('aria-expanded') === 'true') {
        setMenu(false);
        menuButton.focus();
    }
});
