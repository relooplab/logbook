import React, { useEffect, useState } from 'react';
import { X } from 'lucide-react';

/** Dialog di atas ruang anotasi: Esc dan tombol X menutupnya. */
export default function RoomDialog({ label, icon, onClose, children }) {
  // Dicatat sebelum dialog tampil, agar fokus bisa dikembalikan saat ditutup.
  const [opener] = useState(() => document.activeElement);
  useEffect(() => () => {
    window.requestAnimationFrame(() => {
      const lost = !document.activeElement || document.activeElement === document.body;
      if (lost && opener?.isConnected) opener.focus({ preventScroll: true });
    });
  }, [opener]);

  useEffect(() => {
    const onKey = (event) => {
      if (event.key !== 'Escape') return;
      event.preventDefault();
      event.stopPropagation();
      onClose();
    };
    document.addEventListener('keydown', onKey, true);
    return () => document.removeEventListener('keydown', onKey, true);
  }, [onClose]);

  return (
    <div className="annotation-room__dialog-scrim" role="dialog" aria-modal="true" aria-label={label} data-room-overlay tabIndex={-1}>
      <div className="annotation-room__dialog">
        <div className="annotation-room__dialog-head">
          <h2>{icon} {label}</h2>
          <button type="button" onClick={onClose} aria-label="Tutup" className="annotation-room__icon-btn">
            <X className="h-4 w-4" aria-hidden="true" />
          </button>
        </div>
        <div className="annotation-room__dialog-body">{children}</div>
      </div>
    </div>
  );
}
