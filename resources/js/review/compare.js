/**
 * Logika murni mode Bandingkan versi (revisi): masing-masing versi diarahkan
 * ke lokasinya sendiri. Bukti lama hanya berasal dari permintaan (snapshot
 * sumber, source_entry_id/page/location); bukti baru hanya dari tanggapan
 * beranotasi pada entri aktif. Dua komentar tidak pernah dipasangkan hanya
 * karena bunyinya sama.
 */

export function findDocument(documents, entryId) {
  if (entryId == null) return null;
  return (Array.isArray(documents) ? documents : [])
    .find((doc) => Number(doc?.entry_id) === Number(entryId)) || null;
}

export function compareAvailable(documents, currentEntryId) {
  const list = Array.isArray(documents) ? documents : [];
  const newDoc = findDocument(list, currentEntryId);
  const oldDoc = list.find((doc) => Number(doc?.entry_id) !== Number(currentEntryId)) || null;
  if (!oldDoc) {
    return { available: false, oldDoc: null, newDoc, reason: 'Dokumen versi sebelumnya tidak tersedia untuk dibandingkan.' };
  }
  if (oldDoc.has_file === false) {
    return { available: false, oldDoc, newDoc, reason: 'Dokumen versi sebelumnya tidak memiliki berkas.' };
  }
  if (!newDoc) {
    return { available: false, oldDoc, newDoc: null, reason: 'Dokumen versi aktif tidak tersedia.' };
  }
  if (newDoc.has_file === false) {
    return { available: false, oldDoc, newDoc, reason: 'Dokumen versi aktif tidak memiliki berkas.' };
  }
  return { available: true, oldDoc, newDoc };
}

/** Dokumen tujuan saat memilih poin di layar sempit; null bila tidak perlu pindah. */
export function compareDocForSelectedPoint({
  isNarrow = false,
  compareAvailable = false,
  showingOld = false,
  oldId = null,
  entryId = null,
  oldHasTarget = false,
  newHasTarget = false,
} = {}) {
  if (!isNarrow || !compareAvailable) return null;
  if (showingOld && !oldHasTarget && newHasTarget && entryId != null) return Number(entryId);
  if (!showingOld && !newHasTarget && oldHasTarget && oldId != null) return Number(oldId);
  return null;
}

function unavailable(reason, text, extra = {}) {
  return { available: false, reason, text: text || '', page: null, location: null, entryId: null, doc: null, ...extra };
}

/**
 * @returns {{pointId:number|null, old:object, new:object}}
 * old: lokasi bukti permintaan asli pada dokumen sumber.
 * new: lokasi tanggapan mahasiswa pada dokumen entri aktif.
 */
export function compareTargets(point, documents, currentEntryId) {
  const requests = Array.isArray(point?.requests) ? point.requests : [];
  const list = Array.isArray(documents) ? documents : [];
  // Panel "Versi lama" hanya untuk dokumen versi sebelumnya yang benar-benar
  // ditampilkan (induk langsung). Sumber bukti dari versi lain tidak dipinjam.
  const oldDoc = list.find((doc) => Number(doc?.entry_id) !== Number(currentEntryId)) || null;
  const oldDocId = oldDoc ? Number(oldDoc.entry_id) : null;
  const matching = requests.filter((r) => r && oldDocId != null && Number(r.source_entry_id ?? r.entry_id ?? null) === oldDocId);
  const req = matching.length ? matching[matching.length - 1] : null;
  const latestAny = requests.length ? requests[requests.length - 1] : null;

  let oldTarget;
  if (!requests.length) {
    oldTarget = unavailable('Tidak ada permintaan tertulis untuk versi sebelumnya.', point?.text);
  } else if (!req) {
    oldTarget = unavailable('Bukti permintaan ini berada di versi lain, bukan di dokumen pembanding — menampilkan teks tersimpan.', latestAny?.text || point?.text, {
      entryId: latestAny?.source_entry_id ?? point?.origin_entry_id ?? null,
      doc: findDocument(list, latestAny?.source_entry_id ?? point?.origin_entry_id),
    });
  } else {
    const sourceEntryId = Number(req.source_entry_id ?? oldDocId);
    const doc = findDocument(list, sourceEntryId);
    const text = req.text || point?.text || '';
    const hasDoc = doc !== null && doc.has_file !== false;
    const page = req.page_number != null ? req.page_number : (req.location?.page ?? null);
    const hasPlace = page != null;
    const linkOk = req.source_link_valid !== false && req.source_file_available !== false && req.location_available !== false;
    if (!linkOk || !hasDoc || !hasPlace) {
      oldTarget = unavailable('Bukti lama tidak tersedia — menampilkan teks tersimpan.', text, {
        entryId: sourceEntryId, doc,
      });
    } else {
      oldTarget = {
        available: true,
        reason: null,
        entryId: sourceEntryId,
        doc,
        page: Number(page),
        location: req.location || null,
        text,
      };
    }
  }

  const responses = (Array.isArray(point?.responses) ? point.responses : []).filter(
    (r) => r && Number(r.entry_id) === Number(currentEntryId),
  );
  const resp = responses.length ? responses[responses.length - 1] : null;
  const newText = resp?.reason || point?.text || '';
  const newDoc = findDocument(list, currentEntryId);

  let newTarget;
  if (!resp) {
    newTarget = unavailable('Belum ada tanggapan mahasiswa pada versi baru.', newText, {
      entryId: currentEntryId, doc: newDoc,
    });
  } else if (resp.location_available === false || !resp.location || resp.location.page == null) {
    newTarget = unavailable('Tanggapan mahasiswa belum memiliki bukti beranotasi di versi baru.', newText, {
      entryId: currentEntryId, doc: newDoc,
    });
  } else if (!newDoc || newDoc.has_file === false) {
    newTarget = unavailable('Berkas versi baru tidak tersedia.', newText, {
      entryId: currentEntryId, doc: newDoc,
    });
  } else {
    newTarget = {
      available: true,
      reason: null,
      entryId: currentEntryId,
      doc: newDoc,
      page: Number(resp.location.page),
      location: resp.location,
      text: newText,
    };
  }

  return { pointId: point?.point_id ?? null, old: oldTarget, new: newTarget };
}
