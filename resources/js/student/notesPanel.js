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
    // Kartu ber-id tetap kartu catatan walau tautannya basi; hanya kartu
    // tanpa id yang ditawari "Tandai untuk baris ini".
    if (hasId) validCards.push(card);
    else relinkCards.push(card);
  }
  return { validCards, relinkCards };
}

export function buildSidebarAnnotations(annotations = [], validCards = [], options = {}) {
  const byId = new Map();
  for (const card of Array.isArray(validCards) ? validCards : []) {
    if (card && card.id !== null && card.id !== undefined) byId.set(String(card.id), card);
  }
  const fallbackUserId = options && Object.prototype.hasOwnProperty.call(options, 'userId')
    ? options.userId
    : null;
  const out = [];
  const emitted = new Set();
  for (const a of Array.isArray(annotations) ? annotations : []) {
    if (!a || a.id === null || a.id === undefined) continue;
    const card = byId.get(String(a.id));
    if (!card) continue;
    emitted.add(String(a.id));
    out.push({
      ...a,
      comment: card.text || a.comment || '',
      page: a.page ?? card.page ?? null,
      needsAnnotation: !!card.needsAnnotation,
      hasAnnotation: true,
    });
  }
  // Kartu ber-id tanpa entri anotasi di daftar tetap tampil sebagai kartu
  // catatan (perilaku CardItem lama), memakai pemilik ruang sebagai fallback.
  for (const card of Array.isArray(validCards) ? validCards : []) {
    if (!card || card.id === null || card.id === undefined) continue;
    const key = String(card.id);
    if (emitted.has(key)) continue;
    emitted.add(key);
    const ann = card.ann || null;
    out.push({
      id: Number(card.id),
      comment: card.text || ann?.comment || '',
      page: card.page ?? ann?.page ?? null,
      quote: ann?.quote || '',
      type: ann?.type || 'area',
      reply: ann?.reply || '',
      replies: ann?.replies || [],
      resolved: !!ann?.resolved,
      resolutionStatus: ann?.resolutionStatus || '',
      needsAnnotation: !!card.needsAnnotation || !ann,
      hasAnnotation: !!ann,
      isDosen: !!ann?.isDosen,
      user: ann?.user || '',
      userId: ann?.userId ?? fallbackUserId,
      highlight: ann?.highlight || null,
      created: ann?.created ?? null,
    });
  }
  return out;
}

export function deleteCardConfirmation(card) {
  const row = card?.row || null;
  if (row && (row.review_request_id || row.point_id)) {
    return 'Hapus catatan dan tanggapannya? Permintaan akan kembali "Belum lengkap".';
  }
  const label = card?.text ? `Kartu "${String(card.text).slice(0, 60)}"` : 'Kartu catatan';
  return `${label} juga terdampak dan akan kehilangan anotasinya. Hapus anotasi ini? Tindakan ini tidak dapat dibatalkan.`;
}

export function studentNotePermissions({ canEdit = false, userId = null, isProgramOwner = false } = {}) {
  const ownAnnotation = (a) => !!a && userId !== null && userId !== undefined
    && a.userId !== null && a.userId !== undefined
    && String(a.userId) === String(userId)
    && !a.isDosen;
  const hasAnnotation = (a) => a?.hasAnnotation !== false;
  const writable = !!canEdit;
  // Mahasiswa tidak lagi membalas di PDF: jawaban lewat Kirim Perbaikan.
  const canReply = false;
  const canResolveBase = writable && !!isProgramOwner;
  const canManage = (a) => writable && ownAnnotation(a) && hasAnnotation(a);

  return {
    canReply: (a) => canReply && hasAnnotation(a),
    canResolve: (a) => canResolveBase && hasAnnotation(a) && !!a?.isDosen && a?.resolutionStatus !== 'resolved',
    canEdit: (a) => canManage(a),
    canDelete: (a) => canManage(a),
  };
}
