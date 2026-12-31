<script>
(function () {
    var root = document.querySelector('[data-lecturer-detail]');
    if (!root) return;
    var csrf = document.querySelector('meta[name="csrf-token"]').content;

    // ----- Balasan per utas -----
    root.querySelectorAll('[data-reply-form]').forEach(function (form) {
        var row = form.closest('[data-jawaban-row]');
        var opener = row.querySelector('[data-reply-open]');
        var field = form.querySelector('textarea');
        var save = form.querySelector('[data-jawaban-save]');
        var error = form.querySelector('[data-reply-error]');
        var url = form.closest('[data-save-url]').dataset.saveUrl;
        function toggle(open) {
            form.hidden = !open;
            opener.setAttribute('aria-expanded', String(open));
            error.hidden = true;
            (open ? field : opener).focus();
        }
        function render(text) {
            var bubble = row.querySelector('[data-jawaban-bubble]');
            if (bubble) bubble.remove();
            opener.textContent = text ? 'Ubah balasan' : 'Balas';
            if (!text) return;
            bubble = document.createElement('div');
            bubble.className = 'student-detail-reply student-detail-reply--lecturer';
            bubble.dataset.jawabanBubble = '';
            bubble.innerHTML = '<p class="student-detail-text"><span class="student-detail-who student-detail-who--lecturer">Anda<span class="sr-only">:</span></span> <span data-jawaban-bubble-text></span> <span class="student-detail-time" data-jawaban-bubble-time>baru saja</span></p>';
            bubble.querySelector('[data-jawaban-bubble-text]').textContent = text;
            row.insertBefore(bubble, form);
        }
        opener.addEventListener('click', function () { toggle(form.hidden); });
        form.querySelector('[data-reply-cancel]').addEventListener('click', function () { field.value = field.defaultValue; toggle(false); });
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (save.disabled) return;
            var box = form.querySelector('[data-jawaban-resolve]');
            var text = field.value.trim();
            save.disabled = true;
            error.hidden = true;
            fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json'},
                body: JSON.stringify({index: parseInt(row.dataset.jawabanRow, 10), reply: text, resolve_source: !!(box && box.checked)}),
            }).then(function (res) {
                if (!res.ok) throw new Error(String(res.status));
                return res.json();
            }).then(function (out) {
                field.value = field.defaultValue = text;
                render(text);
                if (out.source_resolved && box) box.closest('label').remove();
                toggle(false);
            }).catch(function () {
                error.textContent = 'Belum tersimpan. Coba lagi.';
                error.hidden = false;
            }).finally(function () { save.disabled = false; });
        });
    });

    // ----- Penilaian dari ruang PDF langsung tampil di utas -----
    window.addEventListener('logbook:review', function (e) {
        var state = {accepted: e.detail.accepted, blocked: e.detail.blocked};
        root.querySelectorAll('[data-verdict]').forEach(function (el) {
            el.hidden = state[el.dataset.verdict].indexOf(Number(el.dataset.pointId)) === -1;
        });
        var pending = root.querySelector('[data-pending-review]');
        if (pending) {
            pending.hidden = e.detail.pending === 0;
            pending.querySelector('[data-pending-count]').textContent = e.detail.pending;
        }
    });

    // ----- Minta revisi kembali -----
    var dialog = root.querySelector('[data-reopen-dialog]');
    if (dialog) {
        root.querySelector('[data-reopen-revisi]').addEventListener('click', function () {
            // Setelah menu tertutup, supaya fokus kembali ke tombol menu.
            setTimeout(function () { dialog.showModal(); dialog.querySelector('textarea').focus(); });
        });
        dialog.querySelector('[data-reopen-cancel]').addEventListener('click', function () { dialog.close(); });
        if (dialog.hasAttribute('data-open')) dialog.showModal();
    }

    // ----- Buang draf keputusan yang tidak terkirim -----
    var draft = root.querySelector('[data-orphan-draft-form]');
    if (draft) draft.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!confirm('Buang draf keputusan ini?')) return;
        fetch(draft.action, {method: 'DELETE', credentials: 'same-origin', headers: {'X-CSRF-TOKEN': csrf, 'Accept': 'application/json'}})
            .then(function (res) { if (!res.ok) throw new Error(); window.location.reload(); })
            .catch(function () { window.alert('Belum terhapus. Coba lagi.'); });
    });
})();
</script>
