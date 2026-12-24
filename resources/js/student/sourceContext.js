/**
 * Konteks sumber lama (read-only) untuk satu permintaan revisi.
 * Murni: tidak menyentuh DOM; memilih dokumen sumber dari documents[]
 * berdasarkan source_entry_id dan melaporkan bila bukti lama tidak tersedia.
 */
export function sourceContext(projection, item) {
  const text = String(item?.text ?? '').trim();
  const source = item?.source || null;
  const page = source?.page_number ?? null;
  const isGeneral = item?.isGeneral === true || item?.is_general === true || item?.source?.is_general === true;

  // Permintaan ber-is_general (kontrak server): pesan umum dosen, tanpa
  // menyebut bukti lama tidak tersedia.
  if (isGeneral) {
    return {
      available: false,
      doc: null,
      url: null,
      page: null,
      text,
      reason: text
        ? 'Pesan umum dosen — tidak terikat halaman atau berkas lama.'
        : 'Pesan umum dosen.',
    };
  }

  // Pesan revisi umum tanpa permintaan terstruktur: tidak ada tautan sumber.
  if (!source) {
    return {
      available: false,
      doc: null,
      url: null,
      page,
      text,
      reason: text
        ? 'Permintaan terstruktur tidak tersedia — menampilkan teks revisi tersimpan.'
        : 'Bukti lama tidak tersedia.',
    };
  }

  if (source.source_link_valid === false) {
    return {
      available: false,
      doc: null,
      url: null,
      page,
      text,
      reason: 'Bukti lama tidak tersedia — tautan sumber sudah tidak sah. Menampilkan teks tersimpan.',
    };
  }

  const sourceEntryId = source.source_entry_id ?? null;
  const doc = (Array.isArray(projection?.documents) ? projection.documents : [])
    .find((d) => d && String(d.entry_id) === String(sourceEntryId)) || null;

  if (!doc || doc.has_file === false || (!doc.pdf_url && !doc.viewer_url)) {
    return {
      available: false,
      doc: null,
      url: null,
      page,
      text,
      reason: 'Dokumen sumber tidak tersedia — menampilkan teks tersimpan.',
    };
  }

  let url = doc.pdf_url || doc.viewer_url;
  if (page !== null && page !== undefined && page !== '') {
    if (doc.pdf_url) {
      url = `${doc.pdf_url}#page=${page}`;
    } else {
      url = `${doc.viewer_url}${String(doc.viewer_url).includes('?') ? '&' : '?'}page=${page}`;
    }
  }

  return {
    available: true,
    doc,
    url,
    page,
    text,
    reason: null,
  };
}
