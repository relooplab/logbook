import React, { useLayoutEffect, useRef, useState } from 'react';

const LINK = 'min-h-8 text-xs font-semibold text-brand hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand';

function RequestRow({ item }) {
  const textRef = useRef(null);
  const [expanded, setExpanded] = useState(false);
  const [clipped, setClipped] = useState(false);
  const text = item.text || 'Tanpa teks';
  const full = item.note && item.note !== item.text ? `${text} — ${item.note}` : text;

  // Tautan hanya muncul bila teks benar-benar terpotong pada lebar saat ini.
  useLayoutEffect(() => {
    const el = textRef.current;
    if (!el || expanded) return undefined;
    const measure = () => setClipped(el.scrollHeight > el.clientHeight + 1);
    measure();
    if (typeof ResizeObserver === 'undefined') return undefined;
    const observer = new ResizeObserver(measure);
    observer.observe(el);
    return () => observer.disconnect();
  }, [full, expanded]);

  return (
    <li data-revisi-request-item>
      <p className="text-xs text-text-secondary">Hal. {item.page_number != null ? item.page_number : '—'}</p>
      <p ref={textRef} className={`whitespace-pre-line break-words text-sm text-text-primary [overflow-wrap:anywhere] ${expanded ? '' : 'line-clamp-2'}`}>
        {full}
      </p>
      {(clipped || expanded) && (
        <button type="button" data-revisi-expand aria-expanded={expanded} onClick={() => setExpanded((v) => !v)} className={LINK}>
          {expanded ? 'Ringkas' : 'Selengkapnya'}
        </button>
      )}
    </li>
  );
}

/** Ringkasan permintaan sebelum Minta Revisi: 2 baris per komentar, daftar bergulir. */
export default function RevisiRequestList({ items }) {
  return (
    <ul tabIndex={0} aria-label="Daftar permintaan revisi" data-revisi-request-list
      className="mt-2 max-h-[min(15rem,35vh)] space-y-3 overflow-y-auto pr-2 focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">
      {items.map((item, idx) => <RequestRow key={item.key ?? idx} item={item} />)}
    </ul>
  );
}
