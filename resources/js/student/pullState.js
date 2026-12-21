/**
 * Logika murni respons POST pull anotasi (mahasiswa) → state workspace.
 * Server mengembalikan pulled, skipped_empty, skipped_answered, rows,
 * content_version, dan file_version
 * (LogbookController::pullAnnotations); modul ini memetakan respons itu ke
 * rows dan versi baru agar state React & store versi tidak basi.
 */

export function parsePullResponse(data) {
  const pulled = Number(data?.pulled) > 0 ? Number(data.pulled) : 0;
  const skippedEmpty = Number(data?.skipped_empty) > 0 ? Number(data.skipped_empty) : 0;
  const skippedAnswered = Number(data?.skipped_answered) > 0 ? Number(data.skipped_answered) : 0;
  const rows = Array.isArray(data?.rows) ? data.rows : null;
  const versions = {};
  if (data && data.content_version !== undefined && data.content_version !== null) {
    versions.content_version = Number(data.content_version);
  }
  if (data && data.file_version !== undefined && data.file_version !== null) {
    versions.file_version = Number(data.file_version);
  }
  return { pulled, skippedEmpty, skippedAnswered, rows, versions };
}

export function applyPullResponse(current, data) {
  const parsed = parsePullResponse(data);
  const fallbackRows = Array.isArray(current?.rows) ? current.rows : [];
  const rows = parsed.rows !== null ? parsed.rows : fallbackRows;
  const entry = { ...(current?.entry || {}), ...parsed.versions };
  return { ...parsed, rows, entry };
}

export function pullMessage({ mode = 'logbook', pulled = 0, skippedEmpty = 0 } = {}) {
  const skipped = skippedEmpty > 0 ? ` ${skippedEmpty} yang kosong dilewati.` : '';
  if (pulled > 0) {
    return `${pulled} ${mode === 'revision' ? 'jawaban' : 'poin'} sudah disalin. Kembali dan lengkapi.${skipped}`;
  }
  return `Belum ada yang baru. Tandai dulu, lalu klik lagi.${skipped}`;
}

export function canPullAnnotations({ url, canEdit, busy } = {}) {
  return !!url && !!canEdit && !busy;
}
