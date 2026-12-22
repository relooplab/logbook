import { useCallback, useMemo, useRef, useState } from 'react';

import {
  draftEntry,
  draftReducer,
  hasUnsavedDrafts,
  EMPTY_DRAFT,
} from './noteDraftsModel.js';

/**
 * Draf balasan/ubahan panel Catatan yang disimpan di tingkat ruang.
 * `get(id)` selalu membaca keadaan terbaru (termasuk setelah await), supaya
 * ketikan baru selama pengiriman tidak terhapus saat respons sukses tiba.
 */
export function useNoteDrafts() {
  const [state, setState] = useState({});
  const stateRef = useRef(state);
  stateRef.current = state;

  const apply = useCallback((action) => {
    const next = draftReducer(stateRef.current, action);
    if (next === stateRef.current) return;
    stateRef.current = next;
    setState(next);
  }, []);

  const get = useCallback((id) => draftEntry(stateRef.current, id), []);
  const startReply = useCallback((id) => apply({ type: 'startReply', id }), [apply]);
  const setReply = useCallback((id, text) => apply({ type: 'setReply', id, text }), [apply]);
  const cancelReply = useCallback((id) => apply({ type: 'cancelReply', id }), [apply]);
  const startEdit = useCallback((id, original) => apply({ type: 'startEdit', id, original }), [apply]);
  const setEdit = useCallback((id, text) => apply({ type: 'setEdit', id, text }), [apply]);
  const cancelEdit = useCallback((id) => apply({ type: 'cancelEdit', id }), [apply]);
  const clearReply = useCallback((id) => apply({ type: 'clearReply', id }), [apply]);
  const clearEdit = useCallback((id) => apply({ type: 'clearEdit', id }), [apply]);
  const clear = useCallback((id) => apply({ type: 'clear', id }), [apply]);

  const hasUnsaved = hasUnsavedDrafts(state);
  return useMemo(() => ({
    get,
    startReply,
    setReply,
    cancelReply,
    startEdit,
    setEdit,
    cancelEdit,
    clearReply,
    clearEdit,
    clear,
    hasUnsaved,
  }), [get, startReply, setReply, cancelReply, startEdit, setEdit, cancelEdit, clearReply, clearEdit, clear, hasUnsaved]);
}

export default useNoteDrafts;
export { EMPTY_DRAFT };
