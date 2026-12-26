import { threadCommentText } from './threadMap.js';

/**
 * Draf balasan/catatan panel yang belum terkirim: teks tidak kosong dan
 * berbeda dari `own_assessment.note` tersimpan. Kotak yang sudah ditutup
 * (`open: false`) tetap dihitung.
 */
export function unsavedReplyDrafts(threads, drafts) {
  const list = Array.isArray(threads) ? threads : [];
  const store = drafts && typeof drafts === 'object' ? drafts : {};
  const out = [];
  for (const thread of list) {
    if (!thread || thread.key == null) continue;
    const draft = store[thread.key];
    if (!draft || typeof draft !== 'object') continue;
    const text = String(draft.text ?? '');
    const trimmed = text.trim();
    if (trimmed === '') continue;
    const baseline = String(thread.own_assessment?.note ?? '').trim();
    if (trimmed === baseline) continue;
    out.push({
      key: thread.key,
      thread,
      text,
      commentText: threadCommentText(thread),
    });
  }
  return out;
}

export function unsavedReplyKeys(threads, drafts) {
  return unsavedReplyDrafts(threads, drafts).map((item) => item.key);
}
