/**
 * UI batch /review-bahan (vanilla): ringkasan klasifikasi server, dialog
 * konfirmasi eksplisit per entri, dan payload yang hanya memuat entri
 * terdampak. Logika murni ada di review/batch.js (diuji node:test).
 */
import {
  summarizePreview,
  entriesForIds,
  approvePlan,
  buildApprovePayload,
  buildArchivePayload,
  buildRevisiPayload,
  validateRevisiFeedback,
  rejectionReasons,
} from './review/batch.js';

function readConfig() {
  const el = document.getElementById('review-batch-config');
  if (!el) return null;
  try {
    return JSON.parse(el.textContent || 'null');
  } catch (e) {
    return null;
  }
}

function checkedIds(form) {
  return Array.from(form.querySelectorAll('.baris-pilih:checked')).map((c) => Number(c.value));
}

function clearHidden(container) {
  while (container.firstChild) container.removeChild(container.firstChild);
}

function addHidden(container, name, value) {
  const input = document.createElement('input');
  input.type = 'hidden';
  input.name = name;
  input.value = String(value);
  container.appendChild(input);
}

function applyPayload(form, hidden, payload, checkboxes) {
  clearHidden(hidden);
  // Matikan checkbox agar ids[] lama tidak ikut terkirim; hanya entri
  // terdampak (payload.ids) yang dikirim.
  checkboxes.forEach((c) => { c.disabled = true; });
  addHidden(hidden, 'aksi', payload.aksi);
  for (const id of payload.ids) addHidden(hidden, 'ids[]', id);
  for (const [id, token] of Object.entries(payload.versions || {})) addHidden(hidden, `versions[${id}]`, token);
  for (const id of Object.keys(payload.confirmations || {})) addHidden(hidden, `confirmations[${id}]`, '1');
}

function labelFor(entry) {
  const el = document.querySelector(`.baris-pilih[value="${entry.id}"]`);
  const row = el ? el.closest('.px-4') : null;
  const name = row ? row.querySelector('.font-medium')?.textContent?.trim() : '';
  const kind = row ? row.querySelector('.text-xs')?.textContent?.trim() : '';
  return `#${entry.id}${name ? ' · ' + name : ''}${kind ? ' — ' + kind : ''}`;
}

const form = document.getElementById('bulk-logbook');
const config = readConfig();

if (form && config && config.preview) {
  const preview = config.preview;
  const hidden = document.getElementById('batch-confirm-hidden');
  const summaryEl = document.getElementById('batch-preview-summary');
  const selectedLabel = document.getElementById('jumlah-terpilih');
  const dialog = document.getElementById('batch-confirm-dialog');
  const dialogTitle = document.getElementById('batch-dialog-title');
  const dialogText = document.getElementById('batch-dialog-text');
  const dialogList = document.getElementById('batch-dialog-list');
  const dialogError = document.getElementById('batch-dialog-error');
  const feedback = document.getElementById('bulk-feedback');
  const okBtn = document.getElementById('batch-confirm-ok');
  const cancelBtn = document.getElementById('batch-confirm-cancel');
  const checkboxes = Array.from(form.querySelectorAll('.baris-pilih'));

  let pending = null;

  function syncSummary() {
    const ids = checkedIds(form);
    if (selectedLabel) selectedLabel.textContent = `${ids.length} dipilih`;
    if (summaryEl) summaryEl.textContent = summarizePreview({ entries: entriesForIds(preview, ids) }).text;
  }

  function showError(message) {
    if (!dialogError) return;
    dialogError.textContent = message || '';
    dialogError.classList.toggle('hidden', !message);
  }

  function closeDialog() {
    pending = null;
    if (dialog) dialog.classList.add('hidden');
    showError('');
  }

  function openDialog({ title, text, items, confirmLabel, onConfirm }) {
    pending = { onConfirm };
    if (dialogTitle) dialogTitle.textContent = title;
    if (dialogText) dialogText.textContent = text;
    if (dialogList) {
      dialogList.innerHTML = '';
      for (const item of items) {
        const li = document.createElement('li');
        li.textContent = item;
        dialogList.appendChild(li);
      }
    }
    if (okBtn) okBtn.textContent = confirmLabel || 'Ya, lanjutkan';
    showError('');
    if (dialog) dialog.classList.remove('hidden');
  }

  function submitPayload(payload) {
    if (!payload || payload.empty || (payload.ids || []).length === 0) {
      openDialog({
        title: 'Tidak ada entri yang dapat diproses',
        text: 'Tidak ada entri terpilih yang memenuhi syarat untuk aksi ini.',
        items: rejectionReasons(preview, checkedIds(form)).map((r) => `#${r.id} (${r.status}): ${r.alasan}`),
        confirmLabel: 'Tutup',
        onConfirm: () => {},
      });
      return;
    }
    applyPayload(form, hidden, payload, checkboxes);
    closeDialog();
    form.submit();
  }

  function handleApprove(ids) {
    const plan = approvePlan(preview, ids, []);
    if (plan.processNow.length === 0 && plan.needConfirmation.length === 0) {
      submitPayload(buildApprovePayload({ preview, selectedIds: ids, confirmedIds: [] }));
      return;
    }
    if (plan.needConfirmation.length === 0) {
      // Hanya entri siap: diproses langsung.
      submitPayload(buildApprovePayload({ preview, selectedIds: ids, confirmedIds: [] }));
      return;
    }
    const confirmEntries = entriesForIds(preview, plan.needConfirmation);
    openDialog({
      title: 'Konfirmasi Persetujuan Per Entri',
      text: `${plan.needConfirmation.length} entri perlu konfirmasi eksplisit karena masih ada poin belum ditinjau. Entri terblokir/dilewati tidak ikut diproses.`,
      items: confirmEntries.map((e) => `${labelFor(e)} — ${e.alasan || 'poin belum ditinjau'}`),
      confirmLabel: `Ya, setujui ${plan.processNow.length + plan.needConfirmation.length} entri`,
      onConfirm: () => {
        submitPayload(buildApprovePayload({
          preview,
          selectedIds: ids,
          confirmedIds: plan.needConfirmation,
        }));
      },
    });
  }

  function handleRevisi(ids) {
    const eligible = entriesForIds(preview, ids).filter((e) => e.status !== 'dilewati');
    if (eligible.length === 0) {
      submitPayload({ aksi: 'revisi', ids: [], empty: true });
      return;
    }
    if (feedback) feedback.classList.remove('hidden');
    openDialog({
      title: 'Minta Revisi Massal',
      text: `Pesan revisi dikirim ke ${eligible.length} entri. Hanya poin Perlu perbaikan/Catatan milik Anda yang diterbitkan; bila tak ada poin ditandai, pesan umum yang dikirim. Isi pesan (min. 20 huruf) di kolom pesan revisi.`,
      items: eligible.map((e) => labelFor(e)),
      confirmLabel: 'Kirim Permintaan Revisi',
      onConfirm: () => {
        const text = (feedback?.value || '').trim();
        const check = validateRevisiFeedback(text);
        if (!check.ok) {
          showError(check.message);
          return;
        }
        submitPayload(buildRevisiPayload({ preview, selectedIds: ids, feedback: text }));
      },
    });
  }

  function handleArchive(ids) {
    const eligible = entriesForIds(preview, ids).filter((e) => e.status !== 'dilewati');
    if (eligible.length === 0) {
      submitPayload({ aksi: 'archive', ids: [], empty: true });
      return;
    }
    const reason = form.querySelector('input[name="archive_reason"]')?.value || '';
    openDialog({
      title: 'Arsipkan Entri Terpilih',
      text: `Arsip bukan persetujuan. Entri tidak dihapus, hanya dikeluarkan dari antrean review.`,
      items: eligible.map((e) => labelFor(e)),
      confirmLabel: `Ya, arsipkan ${eligible.length} entri`,
      onConfirm: () => {
        submitPayload(buildArchivePayload({ preview, selectedIds: ids, reason }));
      },
    });
  }

  form.addEventListener('change', (event) => {
    if (event.target?.classList?.contains('baris-pilih') || event.target?.id === 'pilih-semua') syncSummary();
  });

  // Intercept semua submit (tombol aksi atau Enter) untuk dialog & payload.
  form.addEventListener('submit', (event) => {
    event.preventDefault();
    const ids = checkedIds(form);
    if (ids.length === 0) return;
    const aksi = event.submitter?.value
      || event.submitter?.getAttribute?.('data-batch-action')
      || 'approve';
    if (aksi === 'revisi') handleRevisi(ids);
    else if (aksi === 'archive') handleArchive(ids);
    else handleApprove(ids);
  });

  okBtn?.addEventListener('click', () => {
    if (pending && typeof pending.onConfirm === 'function') pending.onConfirm();
  });
  cancelBtn?.addEventListener('click', closeDialog);

  syncSummary();
}
