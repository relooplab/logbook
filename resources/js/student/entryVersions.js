/**
 * Store versi sinkron untuk rangkaian mutasi klien.
 * Nilai dibaca langsung dari closure (bukan menunggu render React) sehingga
 * respons POST/PATCH/DELETE dapat langsung dipakai request berikutnya.
 */
function toVersion(value) {
  if (value === null || value === undefined || value === '') return 1;
  const n = Number(value);
  return Number.isFinite(n) && n > 0 ? n : 1;
}

export function createEntryVersions(initial = {}) {
  let content = toVersion(initial?.content_version);
  let file = toVersion(initial?.file_version);

  function snapshot() {
    return { content_version: content, file_version: file };
  }

  function adopt(payload) {
    if (!payload || typeof payload !== 'object') return snapshot();
    const data = payload.entry && typeof payload.entry === 'object' ? payload.entry : payload;
    if (Object.prototype.hasOwnProperty.call(data, 'content_version') && data.content_version !== undefined && data.content_version !== null) {
      content = toVersion(data.content_version);
    }
    if (Object.prototype.hasOwnProperty.call(data, 'file_version') && data.file_version !== undefined && data.file_version !== null) {
      file = toVersion(data.file_version);
    }
    return snapshot();
  }

  return { versions: snapshot, current: snapshot, adopt };
}
