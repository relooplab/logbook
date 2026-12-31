/**
 * Gulir penampil PDF ke sorotan dengan sorotan berada di sekitar tengah
 * tinggi kontainer (~45% dari atas), bukan menempel 10 px di bawah tepi atas
 * seperti bawaan `scrollToHighlight` react-pdf-highlighter-plus.
 */

/** Porsi tinggi kontainer tempat pusat sorotan diletakkan (0 = tepi atas, 0.5 = tengah). */
export const HIGHLIGHT_ANCHOR_RATIO = 0.45;

/**
 * Posisi gulir (px) agar pusat sorotan jatuh pada `ratio` tinggi kontainer.
 * Semua masukan dalam px ruang layar kecuali `ratio`.
 */
export function centeredHighlightScrollTop({
  containerScrollTop = 0,
  containerHeight = 0,
  contentHeight = 0,
  pageOffset = 0,
  highlightTop = 0,
  highlightHeight = 0,
  ratio = HIGHLIGHT_ANCHOR_RATIO,
} = {}) {
  const max = Math.max(0, contentHeight - containerHeight);
  const desired = containerScrollTop + pageOffset + highlightTop + (highlightHeight / 2) - (containerHeight * ratio);
  if (!Number.isFinite(desired)) return 0;
  return Math.min(Math.max(desired, 0), max);
}

/**
 * Panggil `utils.scrollToHighlight` pustaka lebih dulu supaya status internalnya
 * (scrolledToHighlightId, lapisan sorotan, listener scroll) tetap sinkron, lalu
 * koreksi posisi akhir ke tengah kontainer.
 *
 * @returns {boolean} true bila posisi tengah berhasil diterapkan.
 */
export function scrollHighlightToCenter(utils, highlight, { ratio = HIGHLIGHT_ANCHOR_RATIO } = {}) {
  if (!highlight) return false;
  try {
    if (typeof utils?.scrollToHighlight === 'function') utils.scrollToHighlight(highlight);
  } catch (e) {
    /* lanjut ke koreksi posisi */
  }

  const viewer = typeof utils?.getViewer === 'function' ? utils.getViewer() : null;
  const container = viewer?.container || null;
  const rect = highlight?.position?.boundingRect || null;
  const pageNumber = Number(rect?.pageNumber);
  if (!container || !rect || !Number.isFinite(pageNumber) || typeof container.scrollTo !== 'function') {
    return false;
  }

  const pageView = typeof viewer?.getPageView === 'function' ? viewer.getPageView(pageNumber - 1) : null;
  const viewport = pageView?.viewport || null;
  const pageDiv = pageView?.div || null;
  if (!pageDiv || !viewport) return false;

  const viewportHeight = Number(viewport.height) || 0;
  const sourceHeight = Number(rect.height) || 0;
  if (!viewportHeight || !sourceHeight) return false;

  const scaleY = viewportHeight / sourceHeight;
  const y1 = Number(rect.y1) || 0;
  const y2 = Number(rect.y2) || y1;
  const highlightTop = y1 * scaleY;
  const highlightHeight = Math.max(0, (y2 - y1) * scaleY);

  const pageRect = pageDiv.getBoundingClientRect();
  const containerRect = container.getBoundingClientRect();
  const top = centeredHighlightScrollTop({
    containerScrollTop: container.scrollTop,
    containerHeight: container.clientHeight || containerRect.height,
    contentHeight: container.scrollHeight,
    pageOffset: pageRect.top - containerRect.top,
    highlightTop,
    highlightHeight,
    ratio,
  });

  let reduce = false;
  try {
    reduce = !!window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
  } catch (e) {
    /* abaikan */
  }
  container.scrollTo({ top, behavior: reduce ? 'auto' : 'smooth' });
  return true;
}
