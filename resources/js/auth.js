/**
 * Interaksi halaman autentikasi: ganti tema dan tampilkan/sembunyikan kata sandi.
 * Kunci localStorage tema sama dengan aplikasi ('lbta-theme').
 */
document.querySelector('[data-theme-toggle]')?.addEventListener('click', () => {
    const root = document.documentElement;
    root.classList.toggle('dark');
    try { localStorage.setItem('lbta-theme', root.classList.contains('dark') ? 'dark' : 'light'); } catch (e) { /* mode privat */ }
});

document.querySelectorAll('[data-reveal]').forEach((button) => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.reveal);
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.setAttribute('aria-pressed', String(show));
    });
});
