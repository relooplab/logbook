/**
 * Posisi popup sorotan: di bawah sorotan agar teks yang ditandai tetap
 * terbaca; bila tidak muat, di atas sorotan; terakhir digeser agar tetap
 * di dalam area baca (di atas kapsul alat, tidak keluar tepi).
 */
const GAP = 8;
/** Di bawah tinggi ini, kapsul alat disembunyikan selama popup terbuka. */
const SHORT_VIEW = 240;
const SHORT_CLASS = 'annotation-room__stage--popup-short';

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

/** Batas bawah area popup, dan apakah kapsul alat harus mengalah. */
export function popupViewBottom({ viewTop, viewBottom, capsuleTop }) {
  if (!(capsuleTop > viewTop) || capsuleTop >= viewBottom) return { bottom: viewBottom, hideCapsule: false };
  if (capsuleTop - viewTop < SHORT_VIEW) return { bottom: viewBottom, hideCapsule: true };
  return { bottom: capsuleTop, hideCapsule: false };
}

export function releasePopup(stage) {
  stage?.classList.remove(SHORT_CLASS);
}

export function placePopup(popup, anchor) {
  const viewer = popup.closest('.PdfHighlighter');
  if (!anchor || !viewer) return;
  popup.style.transform = '';
  popup.style.maxHeight = '';

  const view = viewer.getBoundingClientRect();
  const stage = popup.closest('.annotation-room__stage');
  releasePopup(stage);
  const capsuleTop = stage?.querySelector('.annotation-room__capsule')?.getBoundingClientRect().top;
  const { bottom, hideCapsule } = popupViewBottom({ viewTop: view.top, viewBottom: view.bottom, capsuleTop });
  if (hideCapsule) stage.classList.add(SHORT_CLASS);
  popup.style.maxHeight = `${Math.max(0, bottom - view.top - GAP * 2)}px`;

  const box = popup.getBoundingClientRect();
  const mark = anchor.getBoundingClientRect();
  const top = popupTop({
    height: box.height,
    anchorTop: mark.top,
    anchorBottom: mark.bottom,
    viewTop: view.top,
    viewBottom: bottom,
  });
  const dx = shiftInto(box.left, box.right, view.left + GAP, view.right - GAP);
  popup.style.transform = `translate(${Math.round(dx)}px, ${Math.round(top - box.top)}px)`;
}
