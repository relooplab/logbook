{{--
    Autosave draf ke server (dipakai wizard create/create-revisi & halaman edit).
    - Klik tombol Simpan Draf: simpan via AJAX tanpa meninggalkan halaman.
    - Setelah sukses: autosave otomatis tiap 2 menit (tanpa klik lagi).
    - Simpan otomatis dilewati bila isian belum berubah sejak simpanan terakhir
      atau ruang kerja PDF sedang menyimpan (opts.busy).
    - FormData memuat file hanya bila user memilih file baru; `_method`
      mengikuti hidden field form (edit memakai @method('PUT')).
    - opts.versions(): versi draf yang sedang dilihat. Server menolak simpanan
      tanpa versi terkini sebagai "berubah di tab lain".
    - opts.onSaved(data, { file }): kembalikan true bila halaman akan berpindah.
    Presentasi status minimal: satu <p data-draft-status> di dekat tombol.
--}}
<script>
    (function () {
        window.LbDraft = {
            // Versi draf yang sedang dilihat; null bila draf belum ada di server.
            versionsOf: function (state) {
                var entry = state && state.entry;
                if (!entry || !entry.content_version) return null;
                return { content_version: entry.content_version, file_version: entry.file_version || 1 };
            },

            // Simpan Draf menaikkan versi entri. Ruang kerja PDF dan tombol Kirim harus
            // memakai versi yang sama; bila tidak, server menolaknya sebagai
            // "berubah di tab lain". Mengembalikan state baru untuk pemanggil.
            adopt: function (state, data) {
                if (!state || !data || !data.content_version) return state;
                var versions = { content_version: data.content_version, file_version: data.file_version || 1 };
                window.dispatchEvent(new CustomEvent('lb-draft-saved', { detail: versions }));
                return Object.assign({}, state, { entry: Object.assign({}, state.entry, versions) });
            },

            // Buka draf dari server. Input file dikosongkan dulu supaya PDF yang
            // sudah tersimpan tidak ikut terkirim lagi.
            open: function (params, fileInput) {
                if (fileInput) fileInput.value = '';
                var url = new URL(window.location.href);
                Object.keys(params).forEach(function (key) {
                    if (params[key]) url.searchParams.set(key, params[key]);
                });
                url.hash = '';
                window.location.href = url.toString();
            },

            init: function (opts) {
                var form = opts && opts.form;
                if (!form) return null;
                var buttons = opts.buttons
                    ? Array.prototype.slice.call(opts.buttons)
                    : (opts.button ? [opts.button] : []);
                var statusEl = opts.statusEl || null;
                var entryInput = opts.entryInput || null;
                var intervalMs = opts.intervalMs || 120000;
                var minFields = typeof opts.minFields === 'function' ? opts.minFields : function () { return true; };
                var url = opts.url || form.getAttribute('action');
                var timer = null;
                var saving = false;

                // Sidik isian untuk membedakan "berubah" dan "belum berubah".
                function signature() {
                    var parts = [];
                    new FormData(form).forEach(function (value, key) {
                        if (key === '_token' || key === 'draft_id') return;
                        if (typeof value === 'object') {
                            if (value.name) parts.push(key + '=' + [value.name, value.size, value.lastModified].join(':'));
                            return;
                        }
                        parts.push(key + '=' + value);
                    });
                    return parts.join('\n');
                }
                var savedSignature = signature();

                function timeLabel() {
                    return new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                }

                function setStatus(text, isError) {
                    if (!statusEl) return;
                    if (!text) { statusEl.textContent = ''; statusEl.classList.add('hidden'); return; }
                    statusEl.textContent = text;
                    statusEl.classList.remove('hidden', 'text-status-danger', 'text-text-secondary');
                    statusEl.classList.add(isError ? 'text-status-danger' : 'text-text-secondary');
                }

                // Stempel simpanan server di bawah tombol (terpisah dari
                // status transient di atas; autosave browser tidak menyentuh ini).
                function setSavedAt(text) {
                    var el = document.querySelector('[data-draf-saved-at]');
                    if (!el) return;
                    el.textContent = text;
                    el.classList.toggle('hidden', !text);
                }

                // Kalimat status gabungan aside.
                function updateCombined() {
                    var el = document.querySelector('[data-status-combined]');
                    if (!el) return;
                    el.textContent = (el.dataset.workflow || 'Draf') + ' · tersimpan baru saja · belum dikirim';
                }

                function saveNow(auto) {
                    if (saving) return Promise.resolve(false);
                    if (!minFields()) return Promise.resolve(false);
                    var sentSignature = signature();
                    if (auto === true && (sentSignature === savedSignature || (opts.busy && opts.busy()))) {
                        return Promise.resolve(false);
                    }

                    var fd = new FormData(form);
                    // Kirim file hanya bila user memilih file baru agar tidak
                    // upload berulang (orphan file + kuota).
                    var fileEl = form.querySelector('input[type="file"][name="lampiran"]');
                    var sentFile = fileEl && fileEl.files && fileEl.files.length ? fileEl.files[0] : null;
                    if (!sentFile) fd.delete('lampiran');
                    fd.delete('submit');
                    var versions = opts.versions ? opts.versions() : null;
                    if (versions) {
                        fd.set('content_version', versions.content_version);
                        fd.set('file_version', versions.file_version);
                    }
                    var leaving = false;

                    var tokenEl = form.querySelector('input[name="_token"]');
                    saving = true;
                    buttons.forEach(function (b) { b.classList.add('opacity-60'); });

                    return fetch(url, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': tokenEl ? tokenEl.value : '',
                            'Accept': 'application/json'
                        },
                        body: fd,
                        credentials: 'same-origin'
                    }).then(function (res) {
                        return res.json().catch(function () { return {}; }).then(function (d) { return { ok: res.ok, d: d }; });
                    }).then(function (out) {
                        if (!out.ok) {
                            var msg = out.d && out.d.message ? out.d.message : null;
                            setStatus(msg ? 'Gagal: ' + msg : 'Gagal menyimpan draf — dicoba lagi', true);
                            return false;
                        }
                        if (out.d && out.d.entry_id && entryInput && !entryInput.value) {
                            entryInput.value = out.d.entry_id;
                        }
                        savedSignature = sentSignature;
                        leaving = !!opts.onSaved && opts.onSaved(out.d || {}, { file: sentFile }) === true;
                        // Sukses diwakili stempel persisten; status transient
                        // dikosongkan agar tidak dobel dengan stempel.
                        setStatus('', false);
                        setSavedAt('Terakhir disimpan ' + timeLabel());
                        updateCombined();
                        start();
                        return true;
                    }).catch(function () {
                        setStatus('Gagal menyimpan draf — dicoba lagi', true);
                        return false;
                    }).finally(function () {
                        if (leaving) return;
                        saving = false;
                        buttons.forEach(function (b) { b.classList.remove('opacity-60'); });
                    });
                }

                function start() {
                    if (timer) return;
                    timer = setInterval(function () {
                        if (document.hidden) return;
                        saveNow(true);
                    }, intervalMs);
                }

                buttons.forEach(function (button) {
                    button.addEventListener('click', function (e) {
                        e.preventDefault();
                        saveNow();
                    });
                });

                // Kirim final: hentikan autosave (draf localStorage dibuang handler existing).
                form.addEventListener('submit', function () {
                    if (timer) { clearInterval(timer); timer = null; }
                });

                return { save: saveNow, start: start, isSaving: function () { return saving; } };
            }
        };
    })();
</script>
