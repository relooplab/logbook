/**
 * Urutan respons proyeksi: respons dengan seq lebih lama yang tiba belakangan
 * tidak boleh menimpa proyeksi terbaru yang sudah diterapkan, dan hasil yang
 * dikembalikan adalah proyeksi terbaru itu (bukan data basi).
 */
export function createProjectionOrder() {
  let nextSeq = 0;
  let appliedSeq = 0;
  let latest = null;
  const seqByData = new WeakMap();

  return {
    begin() {
      nextSeq += 1;
      return nextSeq;
    },
    remember(seq, data) {
      if (data && typeof data === 'object') seqByData.set(data, seq);
      return data;
    },
    seqOf(data) {
      if (!data || typeof data !== 'object') return null;
      return seqByData.get(data) ?? null;
    },
    appliedSeq() {
      return appliedSeq;
    },
    latest() {
      return latest;
    },
    commit(seq, data) {
      if (seq == null || seq < appliedSeq) {
        return { applied: false, data: latest };
      }
      appliedSeq = seq;
      latest = data;
      return { applied: true, data };
    },
  };
}
