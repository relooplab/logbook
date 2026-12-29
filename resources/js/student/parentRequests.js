import { toAnnotation } from '../components/pdf/annotationAdapter.js';

function num(value) {
  const n = Number(value);
  return Number.isFinite(n) ? n : null;
}

function normalizeRect(rect) {
  if (!rect || typeof rect !== 'object') return null;
  const x1raw = num(rect.x1);
  const y1raw = num(rect.y1);
  const x2raw = num(rect.x2);
  const y2raw = num(rect.y2);
  if ([x1raw, y1raw, x2raw, y2raw].some((v) => v === null)) return null;
  const x1 = Math.max(0, Math.min(1, Math.min(x1raw, x2raw)));
  const y1 = Math.max(0, Math.min(1, Math.min(y1raw, y2raw)));
  const x2 = Math.max(0, Math.min(1, Math.max(x1raw, x2raw)));
  const y2 = Math.max(0, Math.min(1, Math.max(y1raw, y2raw)));
  if (x2 <= x1 || y2 <= y1) return null;
  return { x1, y1, x2, y2 };
}

/**
 * Blok komentar dosen yang perlu diperbaiki untuk kolom "Berkas sebelumnya".
 * Tiap blok memakai lokasi permintaan pada berkas lama; bila koordinat sah,
 * dibuat anotasi highlight yang kompatibel dengan PdfHighlighter.
 */
export function buildParentRequestBlocks(requiredItems = []) {
  const items = Array.isArray(requiredItems) ? requiredItems : [];
  return items.map((item) => {
    const source = item?.source || {};
    const loc = source.location && typeof source.location === 'object' ? source.location : null;
    const pageRaw = num(source.page_number ?? loc?.page ?? loc?.pageNumber);
    const page = pageRaw && pageRaw >= 1 ? Math.floor(pageRaw) : null;
    const box = loc ? normalizeRect(loc) : null;
    let annotation = null;
    if (loc && box && page) {
      const sourceRects = Array.isArray(loc.rects) && loc.rects.length ? loc.rects : [box];
      const rects = sourceRects.map(normalizeRect).filter(Boolean);
      const nativeType = loc.type === 'text' ? 'text' : 'area';
      const payload = {
        body: [{ type: 'TextualBody', value: String(item?.text ?? '') }],
        target: {
          selector: {
            value: `page=${page}&xywh=normalized:${box.x1},${box.y1},${box.x2},${box.y2}`,
            native: {
              type: nativeType,
              boundingRect: box,
              rects: rects.length ? rects : [box],
            },
          },
        },
      };
      annotation = toAnnotation({
        id: `old-request-${item?.requestId ?? item?.pointId ?? 'x'}`,
        payload,
        is_dosen: true,
        resolution_status: item?.done ? 'resolved' : 'open',
        user: { name: source.source_author_name || 'Dosen' },
      });
      annotation.requestId = item?.requestId ?? null;
      annotation.requestBlock = true;
    }
    return {
      requestId: item?.requestId ?? null,
      item,
      annotation,
    };
  });
}
