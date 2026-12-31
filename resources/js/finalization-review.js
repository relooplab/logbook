import '../css/finalization-review.css';

import {
  firstAwaitingItem,
  resolveReviewSelection,
} from './finalization/selection.js';
import { initPdfPreviews } from './finalization/pdfPreview.js';

const MOBILE_MEDIA = '(max-width: 1023px)';
const INTENT_KEY = 'finalization-review-intent';
const EMPTY_GROUPS = {
  perlu: [
    'circle-check-big',
    'Tidak ada yang menunggu keputusan Anda',
    'Berkas baru akan muncul di sini setelah mahasiswa mengirimkannya.',
  ],
  mhs: [
    'hourglass',
    'Tidak ada berkas di tangan mahasiswa',
    'Berkas yang Anda minta perbaikannya akan tampil di sini.',
  ],
  selesai: [
    'graduation-cap',
    'Belum ada program yang selesai',
    'Program pindah ke sini setelah semua berkas disetujui.',
  ],
};

function boot() {
  const root = document.querySelector('[data-finalization-review]');
  if (!root) return;

  const list = root.querySelector('.fr-list');
  const detail = root.querySelector('[data-review-detail]');
  const emptyDetail = root.querySelector('[data-review-empty-detail]');
  const groupTabs = Array.from(root.querySelectorAll('[data-review-group-tab]'));
  const groupPanels = Array.from(root.querySelectorAll('[data-review-group-panel]'));
  const sections = Array.from(root.querySelectorAll('[data-review-student-section]'));
  const groupTablist = root.querySelector('.fr-group-tabs');

  const students = sections.map((section) => {
    const panels = Array.from(section.querySelectorAll('[data-review-panel]'))
      .filter((panel) => panel.dataset.reviewPanel !== 'nilai');
    return {
      id: Number(section.dataset.finalizationId),
      group: section.dataset.studentGroup,
      isFinal: section.dataset.finalState === 'selesai',
      items: panels.map((panel) => panel.dataset.reviewPanel),
      awaiting: Array.from(section.querySelectorAll('[data-review-item][data-awaiting="1"]'))
        .map((item) => item.dataset.reviewItem),
    };
  });
  const studentsById = new Map(students.map((student) => [student.id, student]));

  let activeGroup = 'perlu';
  let selectedStudentId = null;
  let selectedPanel = null;
  let mobileListMode = false;
  const dialogState = new Map();
  let pdfPreviews = null;

  const isDesktop = () => !window.matchMedia(MOBILE_MEDIA).matches;

  const readIntent = () => {
    try {
      const value = window.sessionStorage.getItem(INTENT_KEY) || '';
      if (value) window.sessionStorage.removeItem(INTENT_KEY);
      return value;
    } catch (error) {
      return '';
    }
  };

  const saveIntent = (value) => {
    if (!value) return;
    try {
      window.sessionStorage.setItem(INTENT_KEY, value);
    } catch (error) {
      // sessionStorage tidak tersedia: halaman tetap memakai keadaan awal biasa.
    }
  };

  const setTabSelected = (tab, selected) => {
    tab.setAttribute('aria-selected', selected ? 'true' : 'false');
    tab.tabIndex = selected ? 0 : -1;
    tab.classList.toggle('border-brand', selected);
    tab.classList.toggle('border-transparent', !selected);
    tab.classList.toggle('text-text-primary', selected);
    tab.classList.toggle('text-text-secondary', !selected);
  };

  const bindRovingTabs = (tablist, onActivate) => {
    if (!tablist) return;
    const tabsOf = () => Array.from(tablist.querySelectorAll('[role="tab"]'));
    tablist.addEventListener('click', (event) => {
      const tab = event.target.closest('[role="tab"]');
      if (!tab || tab.parentElement !== tablist) return;
      onActivate(tab, false);
    });
    tablist.addEventListener('keydown', (event) => {
      const tab = event.target.closest('[role="tab"]');
      if (!tab || tab.parentElement !== tablist) return;
      const tabs = tabsOf();
      const index = tabs.indexOf(tab);
      if (index < 0) return;
      let target = null;
      if (event.key === 'ArrowRight' || event.key === 'ArrowDown') target = tabs[(index + 1) % tabs.length];
      else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') target = tabs[(index - 1 + tabs.length) % tabs.length];
      else if (event.key === 'Home') target = tabs[0];
      else if (event.key === 'End') target = tabs[tabs.length - 1];
      else if (event.key === ' ' || event.key === 'Enter') {
        event.preventDefault();
        onActivate(tab, true);
        return;
      }
      if (!target) return;
      event.preventDefault();
      onActivate(target, true);
    });
  };

  const applyPanelSelection = (section, key) => {
    const tabs = Array.from(section.querySelectorAll('[data-review-tab]'));
    const panels = Array.from(section.querySelectorAll('[data-review-panel]'));
    let panelKey = key;
    if (!panelKey || !panels.some((panel) => panel.dataset.reviewPanel === panelKey)) {
      const student = studentsById.get(Number(section.dataset.finalizationId));
      panelKey = student ? firstAwaitingItem(student) : null;
    }
    tabs.forEach((tab) => setTabSelected(tab, tab.dataset.reviewTab === panelKey));
    panels.forEach((panel) => {
      const active = panel.dataset.reviewPanel === panelKey;
      panel.hidden = !active;
      if (active) {
        const body = panel.querySelector('.fr-panel-body');
        if (body) body.scrollTop = 0;
      }
    });
  };

  const syncDesktopHeight = () => {
    if (!root.dataset.frReady) return;
    if (isDesktop()) {
      const rect = root.getBoundingClientRect();
      const height = Math.max(360, Math.floor(window.innerHeight - rect.top - 32));
      root.style.setProperty('--fr-height', `${height}px`);
    } else {
      root.style.removeProperty('--fr-height');
    }
  };

  const applyCurrent = () => {
    root.dataset.frReady = '1';
    root.dataset.frView = mobileListMode ? 'list' : 'detail';
    const desktop = isDesktop();

    groupTabs.forEach((tab) => setTabSelected(tab, tab.dataset.reviewGroupTab === activeGroup));
    groupPanels.forEach((panel) => {
      panel.hidden = panel.dataset.reviewGroupPanel !== activeGroup;
    });

    sections.forEach((section) => {
      const id = Number(section.dataset.finalizationId);
      const selected = selectedStudentId !== null && id === selectedStudentId;
      section.hidden = !selected;
      if (selected) {
        const student = studentsById.get(id);
        let key = selectedPanel;
        if (!key || !Array.from(section.querySelectorAll('[data-review-panel]')).some((panel) => panel.dataset.reviewPanel === key)) {
          key = student ? firstAwaitingItem(student) : null;
        }
        selectedPanel = key;
        if (key) applyPanelSelection(section, key);
      }
    });

    if (desktop) {
      if (list) list.hidden = false;
      if (detail) detail.hidden = false;
      if (emptyDetail) {
        const showEmpty = selectedStudentId === null && students.length > 0;
        emptyDetail.hidden = !showEmpty;
        if (showEmpty) {
          const empty = EMPTY_GROUPS[activeGroup] || EMPTY_GROUPS.perlu;
          const icons = emptyDetail.querySelectorAll('[data-empty-icon]');
          const title = emptyDetail.querySelector('[data-empty-title]');
          const body = emptyDetail.querySelector('[data-empty-body]');
          icons.forEach((el) => el.classList.toggle('hidden', el.dataset.emptyIcon !== activeGroup));
          if (title) title.textContent = empty[1];
          if (body) body.textContent = empty[2];
        }
      }
    } else {
      if (list) list.hidden = !mobileListMode;
      if (detail) detail.hidden = mobileListMode;
      if (emptyDetail) emptyDetail.hidden = true;
    }

    root.querySelectorAll('[data-review-student-link]').forEach((link) => {
      const active = Number(link.dataset.reviewStudentLink) === selectedStudentId;
      link.setAttribute('aria-current', active ? 'true' : 'false');
      link.classList.toggle('bg-bg-hover', active);
    });

    syncDesktopHeight();
    if (pdfPreviews) pdfPreviews.sync();
  };

  const selectStudentById = (id, { pushHistory = true } = {}) => {
    const student = studentsById.get(Number(id));
    if (!student) return;
    const fromList = !isDesktop() && mobileListMode;
    activeGroup = student.group;
    selectedStudentId = student.id;
    selectedPanel = firstAwaitingItem(student);
    mobileListMode = false;
    applyCurrent();

    if (!pushHistory) return;
    const url = `${window.location.pathname}${window.location.search}#finalisasi-${student.id}`;
    if (!isDesktop()) {
      const state = { frView: 'detail', frFinalizationId: student.id, frFromList: true };
      if (fromList) window.history.pushState(state, '', url);
      else window.history.replaceState(state, '', url);
      const section = sections.find((item) => Number(item.dataset.finalizationId) === student.id);
      const back = section?.querySelector('[data-review-back]');
      if (back) back.focus({ preventScroll: true });
      return;
    }
    window.history.pushState({ frView: 'detail', frFinalizationId: student.id }, '', url);
  };

  const showMobileList = ({ updateHistory = false, focusLink = true } = {}) => {
    const previousId = selectedStudentId;
    selectedStudentId = null;
    selectedPanel = null;
    mobileListMode = true;
    applyCurrent();
    if (updateHistory) {
      window.history.replaceState({ frView: 'list' }, '', `${window.location.pathname}${window.location.search}`);
    }
    if (focusLink) {
      const link = (previousId !== null
        ? root.querySelector(`[data-review-student-link="${previousId}"]`)
        : null)
        || root.querySelector('[data-review-student-link]');
      if (link) link.focus({ preventScroll: true });
    }
  };

  const selectFirstInGroup = (groupKey, { pushHistory = true } = {}) => {
    const first = students.find((student) => student.group === groupKey);
    if (!first) {
      activeGroup = groupKey;
      selectedStudentId = null;
      selectedPanel = null;
      mobileListMode = isDesktop() ? false : true;
      applyCurrent();
      if (!isDesktop() && pushHistory) {
        window.history.replaceState({ frView: 'list' }, '', `${window.location.pathname}${window.location.search}`);
      }
      return;
    }
    selectStudentById(first.id, { pushHistory });
  };

  bindRovingTabs(groupTablist, (tab, viaKeyboard) => {
    const groupKey = tab.dataset.reviewGroupTab;
    if (isDesktop()) {
      selectFirstInGroup(groupKey, { pushHistory: true });
      if (viaKeyboard) tab.focus();
    } else {
      activeGroup = groupKey;
      selectedStudentId = null;
      selectedPanel = null;
      mobileListMode = true;
      applyCurrent();
      window.history.replaceState({ frView: 'list' }, '', `${window.location.pathname}${window.location.search}`);
      if (viaKeyboard) tab.focus();
    }
  });

  sections.forEach((section) => {
    const tablist = section.querySelector('.fr-file-tabs');
    bindRovingTabs(tablist, (tab, viaKeyboard) => {
      if (Number(section.dataset.finalizationId) !== selectedStudentId) return;
      if (selectedPanel === tab.dataset.reviewTab) {
        if (viaKeyboard) tab.focus();
        return;
      }
      selectedPanel = tab.dataset.reviewTab;
      applyPanelSelection(section, selectedPanel);
      if (pdfPreviews) pdfPreviews.sync();
      if (viaKeyboard) tab.focus();
    });
  });

  root.querySelectorAll('[data-review-student-link]').forEach((link) => {
    link.addEventListener('click', (event) => {
      if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) return;
      event.preventDefault();
      selectStudentById(Number(link.dataset.reviewStudentLink), { pushHistory: true });
    });
  });

  root.querySelectorAll('[data-review-next-student]').forEach((link) => {
    link.addEventListener('click', (event) => {
      if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) return;
      event.preventDefault();
      selectStudentById(Number(link.dataset.reviewNextStudent), { pushHistory: true });
    });
  });

  root.querySelectorAll('[data-review-back]').forEach((button) => {
    button.addEventListener('click', () => {
      if (isDesktop()) return;
      if (window.history.state && window.history.state.frView === 'detail' && window.history.state.frFromList) {
        window.history.back();
      } else {
        showMobileList({ updateHistory: true });
      }
    });
  });

  const reasonForms = Array.from(root.querySelectorAll('[data-review-reason-box]'));

  const syncFormOpen = () => {
    root.querySelectorAll('[data-review-panel]').forEach((panel) => {
      const open = Array.from(panel.querySelectorAll('[data-review-reason-box]')).some((f) => !f.hidden);
      if (open) panel.dataset.frSplit = '1';
      else delete panel.dataset.frSplit;
    });
    if (root.querySelector('[data-review-panel][data-fr-split="1"]')) root.dataset.frFormOpen = '1';
    else delete root.dataset.frFormOpen;
  };

  const openerForReasonForm = (form) => {
    const panel = form.closest('[data-review-panel]');
    return panel ? panel.querySelector('[data-review-reason-open]') : null;
  };

  const closeReasonForm = (form, { restoreFocus = true } = {}) => {
    form.hidden = true;
    syncFormOpen();
    const opener = openerForReasonForm(form);
    if (opener) {
      opener.setAttribute('aria-expanded', 'false');
      if (restoreFocus) opener.focus({ preventScroll: true });
    }
  };

  reasonForms.forEach((form) => {
    form.hidden = true;
    const opener = openerForReasonForm(form);
    if (opener) opener.setAttribute('aria-expanded', 'false');
  });

  root.querySelectorAll('[data-review-reason-open]').forEach((opener) => {
    opener.addEventListener('click', () => {
      const form = document.getElementById(opener.getAttribute('aria-controls'));
      if (!form) return;
      form.hidden = false;
      syncFormOpen();
      opener.setAttribute('aria-expanded', 'true');
      const field = form.querySelector('textarea, input:not([type="hidden"])');
      if (field) field.focus({ preventScroll: true });
    });
  });

  root.querySelectorAll('[data-review-reason-cancel]').forEach((button) => {
    button.addEventListener('click', () => {
      const form = button.closest('[data-review-reason-box]');
      if (form) closeReasonForm(form);
    });
  });

  document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    if (root.querySelector('dialog[open]')) return;
    const active = document.activeElement;
    if (!active) return;
    const form = active.closest('[data-review-reason-box]');
    if (form && !form.hidden) {
      event.preventDefault();
      closeReasonForm(form);
    }
  });

  const saveAndLockForm = (form) => {
    const hiddenForm = form.querySelector('input[name="_form"]');
    if (hiddenForm) saveIntent(hiddenForm.value);
    form.dataset.frSubmitting = '1';
    const controls = new Set(form.querySelectorAll('button[type="submit"], input[type="submit"]'));
    if (form.id) {
      root.querySelectorAll(`button[form="${form.id}"], input[form="${form.id}"]`).forEach((control) => controls.add(control));
    }
    controls.forEach((control) => {
      if (!control.disabled) {
        control.dataset.frLocked = '1';
        control.disabled = true;
      }
    });
  };

  const openConfirm = (form, trigger) => {
    const section = form.closest('[data-review-student-section]');
    if (!section) return;
    const dialog = section.querySelector('[data-review-confirm-dialog]');
    if (!dialog) return;
    const studentName = section.dataset.studentName || section.querySelector('[data-student-name]')?.textContent?.trim() || 'Mahasiswa';
    const isBulk = form.dataset.reviewForm === 'approve-all';
    let labels = [];
    if (isBulk) {
      labels = Array.from(section.querySelectorAll('[data-review-item][data-awaiting="1"]'))
        .map((item) => item.dataset.itemLabel)
        .filter(Boolean);
    } else {
      const panel = form.closest('[data-review-panel]');
      const label = panel?.querySelector('[data-review-item]')?.dataset.itemLabel;
      if (label) labels = [label];
    }
    if (labels.length === 0) labels = ['berkas'];

    const customTitle = form.dataset.confirmTitle || '';
    const title = dialog.querySelector('[data-confirm-title]');
    const files = dialog.querySelector('[data-confirm-files]');
    if (title) {
      title.textContent = customTitle || (isBulk
        ? `Setujui ${labels.length} berkas ${studentName}?`
        : `Setujui ${labels[0].toLowerCase()} ${studentName}?`);
    }
    if (files) {
      const body = customTitle ? (form.dataset.confirmBody || '') : labels.join(', ');
      files.textContent = body;
      files.classList.toggle('hidden', body === '');
    }
    const ok = dialog.querySelector('[data-confirm-ok]');
    if (ok) {
      ok.textContent = form.dataset.confirmOk
        || (dialog.querySelector('[data-confirm-complete]') && !customTitle ? 'Setujui dan selesaikan' : 'Setujui');
    }
    const completeNotice = dialog.querySelector('[data-confirm-complete]');
    if (completeNotice) completeNotice.classList.toggle('hidden', Boolean(customTitle));
    const nilaiNotice = dialog.querySelector('[data-confirm-nilai]');
    if (nilaiNotice) nilaiNotice.classList.toggle('hidden', Boolean(customTitle));
    const descNote = dialog.querySelector('[id^="fr-confirm-desc-"]');
    if (descNote) descNote.classList.toggle('hidden', Boolean(customTitle));

    dialogState.set(dialog, { form, trigger, submitted: false });
    if (typeof dialog.showModal === 'function') {
      dialog.showModal();
      if (ok) ok.focus();
    } else {
      dialogState.delete(dialog);
      form.dataset.frConfirmed = '1';
      if (typeof form.requestSubmit === 'function') form.requestSubmit();
      else form.submit();
    }
  };

  root.querySelectorAll('[data-review-confirm-dialog]').forEach((dialog) => {
    const cancelButton = dialog.querySelector('[data-confirm-cancel]');
    const okButton = dialog.querySelector('[data-confirm-ok]');
    const cancel = () => {
      if (dialog.open) dialog.close('cancel');
    };
    if (cancelButton) cancelButton.addEventListener('click', cancel);
    dialog.addEventListener('cancel', (event) => {
      event.preventDefault();
      cancel();
    });
    dialog.addEventListener('click', (event) => {
      if (event.target === dialog) cancel();
    });
    dialog.addEventListener('close', () => {
      const state = dialogState.get(dialog);
      dialogState.delete(dialog);
      if (state && !state.submitted && state.trigger && typeof state.trigger.focus === 'function') {
        state.trigger.focus({ preventScroll: true });
      }
    });
    if (okButton) {
      okButton.addEventListener('click', () => {
        const state = dialogState.get(dialog);
        if (!state) return;
        state.submitted = true;
        const form = state.form;
        dialog.close('confirm');
        form.dataset.frConfirmed = '1';
        if (typeof form.requestSubmit === 'function') form.requestSubmit();
        else form.submit();
      });
    }
  });

  root.querySelectorAll('form[data-review-form]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      if (form.dataset.frSubmitting === '1') {
        event.preventDefault();
        return;
      }
      const needsConfirm = form.dataset.confirmLast === '1' || form.dataset.confirmAlways === '1';
      if (needsConfirm && form.dataset.frConfirmed !== '1') {
        event.preventDefault();
        openConfirm(form, event.submitter || form.querySelector('button[type="submit"]'));
        return;
      }
      delete form.dataset.frConfirmed;
      saveAndLockForm(form);
    });
  });

  window.addEventListener('pageshow', (event) => {
    if (!event.persisted) return;
    root.querySelectorAll('[data-fr-locked="1"]').forEach((control) => {
      control.disabled = false;
      delete control.dataset.frLocked;
    });
    root.querySelectorAll('form[data-review-form]').forEach((form) => {
      delete form.dataset.frSubmitting;
      delete form.dataset.frConfirmed;
    });
    root.querySelectorAll('dialog[open]').forEach((dialog) => dialog.close('cancel'));
    if (pdfPreviews) pdfPreviews.handlePageShow();
  });

  root.querySelectorAll('[data-review-info-toggle]').forEach((button) => {
    button.addEventListener('click', (event) => {
      event.stopPropagation();
      const panel = document.getElementById(button.getAttribute('aria-controls'));
      if (!panel) return;
      const willOpen = panel.dataset.open !== '1';
      root.querySelectorAll('[data-review-info][data-open="1"]').forEach((other) => {
        other.dataset.open = '0';
        const otherBtn = root.querySelector(`[data-review-info-toggle][aria-controls="${other.id}"]`);
        if (otherBtn) otherBtn.setAttribute('aria-expanded', 'false');
      });
      panel.dataset.open = willOpen ? '1' : '0';
      button.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
      if (willOpen && window.matchMedia('(min-width: 1024px)').matches) {
        const rect = button.getBoundingClientRect();
        panel.style.top = Math.round(rect.bottom + 8) + 'px';
        panel.style.right = Math.max(12, Math.round(window.innerWidth - rect.right)) + 'px';
        panel.style.left = 'auto';
        panel.style.bottom = 'auto';
      }
    });
  });

  document.addEventListener('click', (event) => {
    root.querySelectorAll('[data-review-info][data-open="1"]').forEach((panel) => {
      if (panel.contains(event.target)) return;
      const toggle = root.querySelector(`[data-review-info-toggle][aria-controls="${panel.id}"]`);
      if (toggle && toggle.contains(event.target)) return;
      panel.dataset.open = '0';
      if (toggle) toggle.setAttribute('aria-expanded', 'false');
    });
  });

  const oldForm = root.dataset.reviewOldForm || '';
  const intent = readIntent();
  const initialSelection = resolveReviewSelection({
    students,
    oldForm,
    intent,
    hash: window.location.hash,
    isDesktop: isDesktop(),
  });
  activeGroup = initialSelection.groupId;
  selectedStudentId = initialSelection.studentId;
  selectedPanel = initialSelection.panel;
  mobileListMode = initialSelection.view === 'list';

  if (oldForm) {
    const matchedReason = reasonForms.find((form) => form.dataset.reviewFormKey === oldForm);
    if (matchedReason) {
      matchedReason.hidden = false;
      const opener = openerForReasonForm(matchedReason);
      if (opener) opener.setAttribute('aria-expanded', 'true');
    }
  }

  pdfPreviews = initPdfPreviews(root);
  applyCurrent();

  if (isDesktop()) {
    window.history.replaceState(
      { frView: selectedStudentId !== null ? 'detail' : 'list', frFinalizationId: selectedStudentId },
      '',
      window.location.href,
    );
  } else if (selectedStudentId !== null) {
    const detailUrl = `${window.location.pathname}${window.location.search}#finalisasi-${selectedStudentId}`;
    window.history.replaceState({ frView: 'list' }, '', `${window.location.pathname}${window.location.search}`);
    window.history.pushState({ frView: 'detail', frFinalizationId: selectedStudentId, frFromList: true }, '', detailUrl);
  } else {
    window.history.replaceState({ frView: 'list' }, '', window.location.href);
  }

  window.addEventListener('hashchange', () => {
    if (oldForm) return;
    const match = window.location.hash.match(/^#finalisasi-(\d+)$/);
    if (!match) return;
    const student = studentsById.get(Number(match[1]));
    if (!student || selectedStudentId === student.id) return;
    activeGroup = student.group;
    selectedStudentId = student.id;
    selectedPanel = firstAwaitingItem(student);
    mobileListMode = false;
    applyCurrent();
  });

  window.addEventListener('popstate', (event) => {
    const state = event.state;
    if (!isDesktop()) {
      if (state && state.frView === 'detail' && state.frFinalizationId && studentsById.has(Number(state.frFinalizationId))) {
        const student = studentsById.get(Number(state.frFinalizationId));
        activeGroup = student.group;
        selectedStudentId = student.id;
        selectedPanel = firstAwaitingItem(student);
        mobileListMode = false;
        applyCurrent();
      } else {
        showMobileList({ updateHistory: false, focusLink: false });
      }
      return;
    }
    if (state && state.frView === 'detail' && state.frFinalizationId && studentsById.has(Number(state.frFinalizationId))) {
      const student = studentsById.get(Number(state.frFinalizationId));
      activeGroup = student.group;
      selectedStudentId = student.id;
      selectedPanel = firstAwaitingItem(student);
      mobileListMode = false;
      applyCurrent();
      return;
    }
    if (state && state.frView === 'list') {
      selectedStudentId = null;
      selectedPanel = null;
      mobileListMode = false;
      applyCurrent();
      return;
    }
    const fresh = resolveReviewSelection({
      students,
      oldForm: '',
      intent: '',
      hash: window.location.hash,
      isDesktop: true,
    });
    activeGroup = fresh.groupId;
    selectedStudentId = fresh.studentId;
    selectedPanel = fresh.panel;
    mobileListMode = fresh.view === 'list';
    applyCurrent();
  });

  let wasDesktop = isDesktop();
  window.addEventListener('resize', () => {
    const nowDesktop = isDesktop();
    if (nowDesktop !== wasDesktop) {
      wasDesktop = nowDesktop;
      if (nowDesktop) {
        mobileListMode = false;
        if (selectedStudentId === null) {
          selectFirstInGroup(activeGroup, { pushHistory: false });
        } else {
          applyCurrent();
        }
      } else if (selectedStudentId !== null) {
        mobileListMode = false;
        applyCurrent();
      } else {
        mobileListMode = true;
        applyCurrent();
      }
      return;
    }
    syncDesktopHeight();
  });
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', boot);
} else {
  boot();
}
