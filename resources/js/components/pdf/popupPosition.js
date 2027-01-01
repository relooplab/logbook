/**
 * Posisi popup sorotan: di bawah sorotan agar teks yang ditandai tetap
 * terbaca; bila tidak muat, di atas toolbar; terakhir digeser agar tetap
 * di dalam area baca (di atas kapsul alat, tidak keluar tepi).
 */
const GAP = 8;

export function shiftInto(start, end, min, max) {
  let shift = 0;
  if (end > max) shift = max - end;
  if (start + shift < min) shift = min - start;
  return shift;
}

export function popupTop({ height, anchorTop, anchorBottom, viewTop, viewBottom }) {
  const below = anchorBottom + GAP;
  if (below + height <= viewBottom - GAP) return below;
  const above = anchorTop - GAP - height;
  if (above >= viewTop + GAP) return above;
  return below + shiftInto(below, below + height, viewTop + GAP, viewBottom - GAP);
}

export function placePopup(popup, anchorHeight) {
  const wrapper = popup.parentElement;
  const viewer = popup.closest('.PdfHighlighter');
  if (!wrapper || !viewer) return;
  popup.style.transform = '';
  popup.style.maxHeight = '';

  const view = viewer.getBoundingClientRect();
  const capsule = popup.closest('.annotation-room__stage')?.querySelector('.annotation-room__capsule');
  const capsuleTop = capsule?.getBoundingClientRect().top;
  const viewBottom = capsuleTop > view.top ? Math.min(view.bottom, capsuleTop) : view.bottom;
  popup.style.maxHeight = `${Math.max(160, viewBottom - view.top - GAP * 2)}px`;

  const box = popup.getBoundingClientRect();
  const origin = wrapper.getBoundingClientRect().top;
  const toolbar = wrapper.querySelector('[class$="Highlight__toolbar"], [class*="Highlight__toolbar "]')?.getBoundingClientRect();
  const top = popupTop({
    height: box.height,
    anchorTop: toolbar ? Math.min(origin, toolbar.top) : origin,
    anchorBottom: toolbar ? Math.max(origin + anchorHeight, toolbar.bottom) : origin + anchorHeight,
    viewTop: view.top,
    viewBottom,
  });
  const dx = shiftInto(box.left, box.right, view.left + GAP, view.right - GAP);
  popup.style.transform = `translate(${Math.round(dx)}px, ${Math.round(top - box.top)}px)`;
}
