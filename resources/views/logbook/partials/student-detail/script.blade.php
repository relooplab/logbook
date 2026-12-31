<script>
(function () {
    var root = document.querySelector('[data-student-detail]');
    if (!root) return;
    var csrf = document.querySelector('meta[name="csrf-token"]').content;

    function send(url, method, body) {
        return fetch(url, {
            method: method,
            credentials: 'same-origin',
            headers: {'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json'},
            body: body ? JSON.stringify(body) : undefined,
        }).then(function (res) {
            if (!res.ok) throw new Error(String(res.status));
            return res.json();
        });
    }

    // ----- Kirim: satu klik satu kiriman -----
    var submitForm = root.querySelector('[data-submit-once]');
    if (submitForm) {
        var submitButton = submitForm.querySelector('button');
        submitForm.addEventListener('submit', function () { submitButton.disabled = true; });
        window.addEventListener('pageshow', function (e) { if (e.persisted) submitButton.disabled = false; });
    }

    // ----- Menu tindakan lain -----
    var wrap = root.querySelector('[data-detail-menu-wrap]');
    var menuButton = wrap && wrap.querySelector('#detail-menu-button');
    var menu = wrap && wrap.querySelector('[data-detail-menu]');
    function menuItems() {
        return Array.from(menu.querySelectorAll('[role="menuitem"]')).filter(function (el) { return el.offsetParent !== null; });
    }
    function setMenu(open, restoreFocus) {
        menu.hidden = !open;
        menuButton.setAttribute('aria-expanded', String(open));
        if (open) menuItems()[0]?.focus();
        else if (restoreFocus) menuButton.focus();
    }
    if (menu) {
        menuButton.addEventListener('click', function () { setMenu(menu.hidden, true); });
        menuButton.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown' && menu.hidden) { e.preventDefault(); setMenu(true); }
        });
        menu.addEventListener('keydown', function (e) {
            var items = menuItems();
            var at = items.indexOf(document.activeElement);
            var next = {ArrowDown: at + 1, ArrowUp: at - 1 + items.length, Home: 0, End: items.length - 1}[e.key];
            if (next !== undefined) { e.preventDefault(); items[next % items.length]?.focus(); }
            else if (e.key === 'Escape') { e.preventDefault(); setMenu(false, true); }
            else if (e.key === 'Tab') setMenu(false, true);
        });
        menu.addEventListener('click', function (e) { if (e.target.closest('[role="menuitem"]')) setMenu(false, true); });
        document.addEventListener('click', function (e) { if (!menu.hidden && !wrap.contains(e.target)) setMenu(false); });
    }

    // ----- Yang Dikerjakan -----
    var panel = root.querySelector('[data-action-panel]');
    if (panel) {
        var list = panel.querySelector('[data-action-list]');
        var form = panel.querySelector('[data-action-form]');
        var field = form.querySelector('input');
        var save = form.querySelector('[type="submit"]');
        var error = panel.querySelector('[data-action-error]');
        var busy = false;
        function showError(text) { error.textContent = text; error.hidden = !text; }
        function setForm(open) {
            form.hidden = !open;
            showError('');
            panel.hidden = !open && !list.children.length;
            if (open) { panel.scrollIntoView({block: 'nearest'}); field.focus(); }
            else menuButton.focus();
        }
        root.querySelector('[data-action-add]').addEventListener('click', function (e) {
            e.stopPropagation();
            setMenu(false);
            setForm(true);
        });
        panel.querySelector('[data-action-cancel]').addEventListener('click', function () { field.value = ''; setForm(false); });
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var text = field.value.trim();
            if (busy || !text) return;
            busy = save.disabled = true;
            showError('');
            send(panel.dataset.url, 'POST', {text: text}).then(function (item) {
                var row = panel.querySelector('[data-action-template]').content.firstElementChild.cloneNode(true);
                row.dataset.actionItem = item.id;
                row.querySelector('[data-action-text]').textContent = item.text;
                row.querySelector('[data-action-delete]').setAttribute('aria-label', 'Hapus ' + item.text);
                list.appendChild(row);
                field.value = '';
                setForm(false);
            }).catch(function () {
                showError('Belum tersimpan. Coba lagi.');
            }).finally(function () { busy = save.disabled = false; });
        });
        list.addEventListener('change', function (e) {
            var box = e.target;
            var row = box.closest('[data-action-item]');
            box.disabled = true;
            showError('');
            send(panel.dataset.url + '/' + row.dataset.actionItem + '/toggle', 'POST').then(function (data) {
                box.checked = data.is_done;
                var text = row.querySelector('[data-action-text]');
                text.classList.toggle('line-through', data.is_done);
                text.classList.toggle('text-text-secondary', data.is_done);
            }).catch(function () {
                box.checked = !box.checked;
                showError('Belum tersimpan. Coba lagi.');
            }).finally(function () { box.disabled = false; });
        });
        list.addEventListener('click', function (e) {
            var button = e.target.closest('[data-action-delete]');
            if (!button || !confirm('Hapus ini?')) return;
            var row = button.closest('[data-action-item]');
            button.disabled = true;
            showError('');
            send(panel.dataset.url + '/' + row.dataset.actionItem, 'DELETE').then(function () {
                row.remove();
                panel.hidden = !list.children.length && form.hidden;
                menuButton.focus();
            }).catch(function () {
                button.disabled = false;
                showError('Belum terhapus. Coba lagi.');
            });
        });
    }

    // ----- Tandai balasan dosen sudah ditindaklanjuti -----
    var table = root.querySelector('[data-jawaban-table]');
    if (table && table.dataset.ackUrl) {
        table.addEventListener('click', function (e) {
            var button = e.target.closest('[data-jawaban-ack]');
            if (!button) return;
            var row = button.closest('[data-jawaban-row]');
            var status = row.querySelector('[data-jawaban-ack-status]');
            button.disabled = true;
            status.textContent = '';
            send(table.dataset.ackUrl, 'POST', {index: parseInt(row.dataset.jawabanRow, 10)}).then(function () {
                button.remove();
                status.className = 'mt-1 text-xs text-status-success';
                status.textContent = 'Sudah ditindaklanjuti, baru saja';
            }).catch(function () {
                button.disabled = false;
                status.className = 'mt-1 text-xs text-status-danger';
                status.textContent = 'Belum tersimpan. Coba lagi.';
            });
        });
    }
})();
</script>
