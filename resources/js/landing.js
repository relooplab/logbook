/*
 * Beranda publik: tema, menu ponsel, dan motion.
 * Semua animasi adalah progressive enhancement: tanpa JS konten tampil dalam
 * keadaan akhir (lihat html:not(.landing-js) di landing.css), dan dengan
 * prefers-reduced-motion: reduce animasi langsung lompat ke keadaan akhir.
 */
const root = document.documentElement;
const motionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
const reduced = () => motionQuery.matches;
const $ = (selector, scope = document) => scope.querySelector(selector);
const $$ = (selector, scope = document) => Array.from(scope.querySelectorAll(selector));
const wait = (ms) => new Promise((resolve) => setTimeout(resolve, reduced() ? 0 : ms));

function syncReducedMotion() {
    root.classList.toggle('landing-rm', reduced());
}
syncReducedMotion();
motionQuery.addEventListener('change', syncReducedMotion);

/* ---------- Tema (kunci localStorage sama dengan aplikasi) ---------- */
const themeButton = $('[data-theme-toggle]');
const themeMeta = $('meta[name="theme-color"]');
function syncTheme() {
    const dark = root.classList.contains('dark');
    $('[data-icon-dark]')?.classList.toggle('hidden', !dark);
    $('[data-icon-light]')?.classList.toggle('hidden', dark);
    if (themeMeta) themeMeta.setAttribute('content', dark ? '#0f1626' : '#f2f5fa');
}
syncTheme();
themeButton?.addEventListener('click', () => {
    root.classList.toggle('dark');
    try { localStorage.setItem('lbta-theme', root.classList.contains('dark') ? 'dark' : 'light'); } catch (e) { /* mode privat */ }
    syncTheme();
});

/* ---------- Menu ponsel ---------- */
const menuButton = $('#landing-menu-toggle');
const menu = $('#landing-mobile-nav');
function setMenu(open) {
    menu.hidden = !open;
    menu.classList.toggle('hidden', !open);
    menuButton.setAttribute('aria-expanded', String(open));
    menuButton.setAttribute('aria-label', open ? 'Tutup navigasi' : 'Buka navigasi');
    menuButton.firstElementChild.textContent = open ? 'close' : 'menu';
}
if (menuButton && menu) {
    menuButton.addEventListener('click', () => setMenu(menuButton.getAttribute('aria-expanded') !== 'true'));
    $$('a', menu).forEach((link) => link.addEventListener('click', () => setMenu(false)));
}
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && menuButton?.getAttribute('aria-expanded') === 'true') {
        setMenu(false);
        menuButton.focus();
    }
});

/* ---------- Segmented control dengan indikator bergeser ---------- */
function segmented(group, onPick) {
    const indicator = $('.landing-seg-ind', group);
    const buttons = $$('button', group);
    const place = (button, animate) => {
        if (!button) return;
        if (!animate) indicator.style.transition = 'none';
        indicator.style.width = `${button.offsetWidth}px`;
        indicator.style.transform = `translateX(${button.offsetLeft - 4}px)`;
        if (!animate) {
            void indicator.offsetWidth;
            indicator.style.transition = '';
        }
    };
    const current = () => buttons.find((b) => b.getAttribute('aria-pressed') === 'true');
    buttons.forEach((button) => button.addEventListener('click', () => {
        if (button.getAttribute('aria-pressed') === 'true') return;
        buttons.forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
        place(button, true);
        onPick(button);
    }));
    const init = () => place(current(), false);
    document.fonts?.ready.then(init);
    window.addEventListener('resize', init);
    new ResizeObserver(init).observe(group);
    init();
    return {
        pick: (index) => buttons[index].click(),
        // Ubah pilihan tanpa memicu onPick (dipakai saat state diatur dari luar).
        set: (index) => {
            buttons.forEach((b, i) => b.setAttribute('aria-pressed', String(i === index)));
            place(buttons[index], true);
        },
    };
}

/* ---------- Muncul saat terlihat (sekali) ---------- */
const reveal = new IntersectionObserver((entries) => entries.forEach((entry) => {
    if (!entry.isIntersecting) return;
    entry.target.classList.add('is-in');
    reveal.unobserve(entry.target);
}), { rootMargin: '0px 0px -12% 0px' });
$$('[data-reveal], [data-cta]').forEach((el) => reveal.observe(el));
function onceVisible(el, callback, threshold = 0.3) {
    new IntersectionObserver(([entry], observer) => {
        if (!entry.isIntersecting) return;
        observer.disconnect();
        callback();
    }, { threshold }).observe(el);
}

/* ---------- 1. Hero: kertas → Logbook ---------- */
const sheet = $('[data-sheet]');
if (sheet) {
    const scan = $('[data-sheet-scan]', sheet);
    const rows = $$('[data-sheet-row]', sheet);
    const bar = $('[data-sheet-bar]', sheet);
    let run = 0;
    let sweep = null;
    const control = segmented($('[data-seg="sheet"]'), (button) => (button.dataset.face === 'digital' ? digitize() : toPaper()));
    function stopScan() {
        sweep?.cancel();
        sweep = null;
        scan.style.opacity = '0';
    }
    function toPaper() {
        run += 1;
        stopScan();
        sheet.classList.remove('is-digital');
        rows.forEach((row) => row.classList.remove('is-digi-row'));
        bar.style.setProperty('--w', '0');
    }
    async function digitize() {
        const id = ++run;
        sheet.classList.add('is-written');
        if (!reduced()) {
            scan.style.opacity = '1';
            const travel = scan.parentElement.offsetHeight - 20;
            sweep = scan.animate(
                [{ transform: 'translateY(-40px)' }, { transform: `translateY(${travel}px)` }],
                { duration: 300 + rows.length * 220, easing: 'cubic-bezier(.65,0,.35,1)' },
            );
            await sweep.finished.catch(() => {});
        }
        if (id !== run) return;
        stopScan();
        sheet.classList.add('is-digital');
        for (const [index, row] of rows.entries()) {
            await wait(index ? 110 : 0);
            if (id !== run) return;
            row.classList.add('is-digi-row');
        }
        bar.style.setProperty('--w', '.29');
    }
    async function intro() {
        toPaper();
        const id = run;
        sheet.classList.remove('is-written');
        void sheet.offsetWidth;
        await wait(500);
        sheet.classList.add('is-written');
        await wait(1900);
        if (id === run) control.pick(1);
    }
    $('[data-sheet-replay]')?.addEventListener('click', () => {
        control.set(0);
        intro();
    });
    if (reduced()) {
        sheet.classList.add('is-written');
        control.pick(1);
    } else {
        intro();
    }
}

/* ---------- 2. Tercecer → tertata ---------- */
const mess = $('[data-mess]');
if (mess) {
    onceVisible(mess, () => setTimeout(() => mess.classList.add('is-tidy'), reduced() ? 0 : 500), 0.55);
    $('[data-mess-replay]')?.addEventListener('click', async () => {
        mess.classList.remove('is-tidy');
        await wait(900);
        mess.classList.add('is-tidy');
    });
}

/* ---------- 3. Siklus review: jalan hanya saat terlihat, bisa dijeda ---------- */
const review = $('[data-review]');
if (review) {
    const section = review.closest('section');
    const insert = $('[data-review-ins]', review);
    const chips = $$('[data-state]', review);
    const steps = $$('[data-review-step]', section);
    const bar = $('[data-review-bar]', review);
    const count = $('[data-review-count]', review);
    const pauseButton = $('[data-review-pause]', section);
    const TEXT = ' Titik ditentukan berdasarkan unit pengolahan agar efisiensi tiap unit dapat dibandingkan.';
    let paused = false;
    let visible = false;
    let started = false;
    const setChip = (n) => chips.forEach((chip) => chip.classList.toggle('is-on', Number(chip.dataset.state) === n));
    const setStep = (n) => steps.forEach((step) => {
        const k = Number(step.dataset.reviewStep);
        step.classList.toggle('is-on', k === n);
        step.classList.toggle('is-past', k < n);
    });
    const hold = async (ms) => {
        await wait(ms);
        while (paused || !visible || document.hidden) await new Promise((resolve) => setTimeout(resolve, 200));
    };
    async function type() {
        if (reduced()) { insert.textContent = TEXT; return; }
        for (let i = 1; i <= TEXT.length; i++) {
            insert.innerHTML = `${TEXT.slice(0, i)}<span class="landing-caret"></span>`;
            await hold(26);
        }
        insert.textContent = TEXT;
    }
    async function cycle() {
        do {
            review.classList.remove('is-s1', 'is-s2', 'is-s3', 'is-s4');
            insert.textContent = '';
            setChip(0); setStep(0);
            bar.style.setProperty('--w', '.43');
            count.textContent = '3 dari 7 sesi';
            await hold(900);
            review.classList.add('is-s1'); setStep(1); await hold(1300);
            setChip(1); await hold(1600);
            review.classList.add('is-s2'); setStep(2); await hold(200);
            await type(); await hold(600);
            review.classList.add('is-s3'); setChip(2); await hold(1600);
            review.classList.add('is-s4'); setStep(3); setChip(3);
            bar.style.setProperty('--w', '.57');
            count.textContent = '4 dari 7 sesi';
            await hold(3600);
        } while (!reduced()); // gerak dikurangi: satu putaran, berhenti di keadaan akhir
    }
    new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting;
        if (visible && !started) { started = true; cycle(); }
    }, { threshold: 0.25 }).observe(review);
    pauseButton?.addEventListener('click', () => {
        paused = !paused;
        pauseButton.setAttribute('aria-pressed', String(paused));
        pauseButton.setAttribute('aria-label', paused ? 'Lanjutkan animasi review' : 'Jeda animasi review');
        pauseButton.firstElementChild.textContent = paused ? 'play_arrow' : 'pause';
    });
}

/* ---------- 4. Alur: tab TA/KP + daftar isi tergambar saat terlihat ---------- */
const journey = $('[data-journey]');
if (journey) {
    const panels = $$('[data-journey-panel]', journey);
    const shown = new WeakSet();
    const showToc = (panel) => {
        const toc = $('.landing-toc', panel);
        if (!toc || shown.has(toc)) return;
        shown.add(toc);
        onceVisible(toc, () => toc.classList.add('is-in'), 0.15);
    };
    segmented($('[data-seg="journey"]', journey), (button) => {
        panels.forEach((panel) => { panel.hidden = panel.dataset.journeyPanel !== button.dataset.journeyTrack; });
        showToc(panels.find((panel) => !panel.hidden));
    });
    showToc(panels[0]);
}

/* ---------- 6. Peran: mahasiswa / dosen ---------- */
const roleGroup = $('[data-seg="role"]');
if (roleGroup) {
    const panels = $$('[data-role-panel]');
    const show = (role) => panels.forEach((panel) => {
        const active = panel.dataset.rolePanel === role;
        panel.toggleAttribute('data-inactive', !active);
        panel.toggleAttribute('inert', !active);
    });
    segmented(roleGroup, (button) => show(button.dataset.role));
    show('mahasiswa');
}

root.classList.add('landing-ready');
