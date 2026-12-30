/*
 * Beranda publik: tema & menu ponsel (landing-header.js), reveal ringan,
 * tab peran, dan pilihan alur TA/KP.
 * Progressive enhancement: tanpa JS seluruh konten tetap terbaca.
 */
import './landing-header';

const root = document.documentElement;
const motionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
const $ = (selector, scope = document) => scope.querySelector(selector);
const $$ = (selector, scope = document) => Array.from(scope.querySelectorAll(selector));

function syncReducedMotion() {
    root.classList.toggle('landing-rm', motionQuery.matches);
}
syncReducedMotion();
motionQuery.addEventListener('change', syncReducedMotion);

/* ---------- Reveal saat terlihat (sekali) ---------- */
if ('IntersectionObserver' in window) {
    const reveal = new IntersectionObserver((entries) => entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        entry.target.classList.add('is-in');
        reveal.unobserve(entry.target);
    }), { rootMargin: '0px 0px -10% 0px' });
    $$('[data-reveal]').forEach((el) => reveal.observe(el));
    // Jaring pengaman: jika observer tidak sempat berjalan, konten tidak boleh tersembunyi.
    window.setTimeout(() => {
        $$('[data-reveal]:not(.is-in)').forEach((el) => el.classList.add('is-in'));
    }, 2500);
} else {
    $$('[data-reveal]').forEach((el) => el.classList.add('is-in'));
}

/* ---------- Alur TA / KP ---------- */
const journey = $('[data-journey]');
if (journey) {
    const buttons = $$('[data-journey-track]', journey);
    const panels = $$('[data-journey-panel]', journey);
    const showTrack = (key) => {
        buttons.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.journeyTrack === key)));
        panels.forEach((panel) => { panel.hidden = panel.dataset.journeyPanel !== key; });
    };
    buttons.forEach((button) => button.addEventListener('click', () => showTrack(button.dataset.journeyTrack)));
}

/* ---------- Peran: mahasiswa / dosen / pengelola ---------- */
const rolesSection = $('[data-roles]');
if (rolesSection) {
    const tabs = $$('[data-role-tab]', rolesSection);
    const panels = $$('[data-role-panel]', rolesSection);
    const copies = $$('[data-role-copy]', rolesSection);

    const select = (key, focus = false) => {
        tabs.forEach((tab) => {
            const active = tab.dataset.roleTab === key;
            tab.setAttribute('aria-selected', String(active));
            tab.tabIndex = active ? 0 : -1;
            if (active && focus) tab.focus();
        });
        panels.forEach((panel) => { panel.hidden = panel.dataset.rolePanel !== key; });
        copies.forEach((copy) => { copy.hidden = copy.dataset.roleCopy !== key; });
    };

    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => select(tab.dataset.roleTab));
        tab.addEventListener('keydown', (event) => {
            let target = null;
            if (event.key === 'ArrowRight') target = (index + 1) % tabs.length;
            if (event.key === 'ArrowLeft') target = (index - 1 + tabs.length) % tabs.length;
            if (event.key === 'Home') target = 0;
            if (event.key === 'End') target = tabs.length - 1;
            if (target === null) return;
            event.preventDefault();
            select(tabs[target].dataset.roleTab, true);
        });
    });

    const activeTab = tabs.find((tab) => tab.getAttribute('aria-selected') === 'true') ?? tabs[0];
    if (activeTab) select(activeTab.dataset.roleTab);
}

root.classList.add('landing-ready');
