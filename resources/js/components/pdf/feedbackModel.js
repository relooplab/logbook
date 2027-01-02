/**
 * Logika murni label status dan tombol tinjau anotasi (dapat diuji node --test).
 */

export const ANNOTATION_STATUS_LABELS = {
  open: 'Baru',
  addressed: 'Dibalas',
  resolved: 'Ditinjau',
};

/**
 * Label tombol status diskusi. Reviewer menandai catatan "ditinjau" (bukan
 * menyetujui dokumen); mahasiswa menandai klaim sudah ditanggapi. Status
 * ditinjau/dibalas dapat dibuka kembali.
 */
export function feedbackToggleLabel(meta, canReview) {
  const status = meta?.resolutionStatus || meta?.resolution_status || 'open';
  if (status === 'resolved') return 'Buka kembali';
  if (!canReview && status === 'addressed') return 'Buka kembali';
  return canReview ? 'Tandai sebagai ditinjau' : 'Tandai sudah ditanggapi';
}

/** Catatan dosen lain: tidak boleh ditandai atau dihapus (sama dengan server). */
export function isOtherDosenNote(note, viewerId) {
  return !!note?.isDosen && String(note.userId) !== String(viewerId);
}
