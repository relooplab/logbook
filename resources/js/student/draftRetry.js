/**
 * Logika murni pembersihan draf setelah retry sukses dan pemilihan teks
 * terkini saat tombol "Coba lagi" ditekan (tanpa React/DOM).
 */

export function resolveRetryEditText(draft, sentText) {
  if (draft && draft.editing) {
    return typeof draft.editText === 'string' ? draft.editText : '';
  }
  // Draf sudah dibatalkan/ditutup: jangan pernah fallback ke teks lama.
  return null;
}

export function retryEditDecision(draft) {
  if (!draft || !draft.editing) {
    return { action: 'cancel', reason: 'not-editing', text: null };
  }
  const text = typeof draft.editText === 'string' ? draft.editText : '';
  if (String(text).trim() === '') {
    return { action: 'cancel', reason: 'empty', text };
  }
  return { action: 'send', reason: 'editing', text };
}

export function editDraftMatchesSent(draft, sentText) {
  return !!(draft && draft.editing
    && String(draft.editText || '').trim() === String(sentText || '').trim());
}

/**
 * Rencana pembersihan draf setelah aksi retry sukses, dibedakan per aksi:
 * - edit: hanya clearEdit bila isi draf masih sama dengan teks yang dikirim;
 * - delete: boleh clear seluruh entri kartu;
 * - response: tidak menyentuh draf lain.
 */
export function retryDraftCleanup(action, draft, sentText) {
  if (action === 'delete') return { clearEdit: false, clearAll: true };
  if (action === 'edit') {
    return { clearEdit: editDraftMatchesSent(draft, sentText), clearAll: false };
  }
  if (action === 'reply') {
    const clearReply = !!(draft && draft.replying
      && String(draft.replyText || '').trim() === String(sentText || '').trim());
    return { clearEdit: false, clearAll: false, clearReply };
  }
  return { clearEdit: false, clearAll: false };
}
