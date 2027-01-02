import React, { useCallback, useRef, useState } from 'react';
import { Trash2 } from 'lucide-react';
import RoomDialog from './RoomDialog.jsx';

/**
 * Konfirmasi sebelum menghapus catatan. `confirmDelete()` menghasilkan
 * Promise<boolean>; `dialog` dipasang di overlay ruang anotasi.
 */
export default function useConfirmDelete() {
  const [pending, setPending] = useState(null); // { resolve }
  const pendingRef = useRef(null);
  pendingRef.current = pending;

  const answer = useCallback((confirmed) => {
    pendingRef.current?.resolve(confirmed);
    pendingRef.current = null;
    setPending(null);
  }, []);
  const cancel = useCallback(() => answer(false), [answer]);
  const confirmDelete = useCallback(() => new Promise((resolve) => {
    pendingRef.current?.resolve(false);
    setPending({ resolve });
  }), []);

  const dialog = pending ? (
    <RoomDialog label="Hapus catatan" icon={<Trash2 className="h-4 w-4" aria-hidden="true" />} onClose={cancel}>
      <p>Catatan ini dihapus permanen.</p>
      <div className="annotation-room__dialog-actions">
        <button type="button" autoFocus onClick={cancel} className="annotation-room__btn annotation-room__btn--outline">Batal</button>
        <button type="button" onClick={() => answer(true)} className="annotation-room__btn annotation-room__btn--danger">Hapus</button>
      </div>
    </RoomDialog>
  ) : null;

  return { confirmDelete, dialog };
}
