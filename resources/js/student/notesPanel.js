/**
 * Logika murni panel Catatan ruang mahasiswa (tanpa React/DOM):
 * - pisahkan kartu dengan anotasi sah (sidebar) dari kartu yang perlu ditandai ulang;
 * - peta anotasi untuk AnnotationSidebar memakai teks kartu (row.perbaikan
 *   didahulukan dari comment) tanpa duplikat;
 * - izin aksi mengikuti PdfCommentController & LogbookEntryPolicy.
 */

export function partitionCards(flatCards = []) {
  const validCards = [];
  const relinkCards = [];
  for (const card of Array.isArray(flatCards) ? flatCards : []) {
    if (!card) continue;
    const hasId = card.id !== null && card.id !== undefined && card.id !== '';
    const valid = hasId && !card.needsAnnotation && !!card.ann;
    if (valid) validCards.push(card);
    else relinkCards.push(card);
  }
  return { validCards, relinkCards };
}

export function buildSidebarAnnotations(annotations = [], validCards = []) {
  const byId = new Map();
  for (const card of Array.isArray(validCards) ? validCards : []) {
    if (card && card.id !== null && card.id !== undefined) byId.set(String(card.id), card);
  }
  const out = [];
  for (const a of Array.isArray(annotations) ? annotations : []) {
    if (!a || a.id === null || a.id === undefined) continue;
    const card = byId.get(String(a.id));
    if (!card) continue;
    out.push({
      ...a,
      comment: card.text || a.comment || '',
      page: a.page ?? card.page ?? null,
    });
  }
  return out;
}

export function studentNotePermissions({ canEdit = false, userId = null, isProgramOwner = false } = {}) {
  const ownAnnotation = (a) => !!a && userId !== null && userId !== undefined
    && a.userId !== null && a.userId !== undefined
    && String(a.userId) === String(userId)
    && !a.isDosen;
  const writable = !!canEdit;
  const canReply = writable && !!isProgramOwner;
  const canResolveBase = writable && !!isProgramOwner;
  const canManage = (a) => writable && ownAnnotation(a);

  return {
    canReply: () => canReply,
    canResolve: (a) => canResolveBase && !!a?.isDosen && a?.resolutionStatus !== 'resolved',
    canEdit: (a) => canManage(a),
    canDelete: (a) => canManage(a),
  };
}
