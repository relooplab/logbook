import {
  MAX_CACHED_DOCUMENTS,
  MAX_LIVE_CANVASES,
  computeRenderSize,
  mapPdfError,
  selectCanvasesToRelease,
  selectDocumentsToRelease,
} from './pdfPreviewModel.js';

const PREVIEW_SELECTOR = '[data-review-pdf]';
const PAGE_ROOT_MARGIN = '400px 0px';

let pdfRuntimePromise = null;

// pdf.js dan worker baru diimpor saat PDF pertama kali benar-benar dimuat.
// Promise gagal tidak disimpan supaya percobaan berikutnya mengimpor lagi.
function loadPdfRuntime() {
  if (!pdfRuntimePromise) {
    pdfRuntimePromise = (async () => {
      const [pdfjs, workerModule] = await Promise.all([
        import('pdfjs-dist'),
        import('pdfjs-dist/build/pdf.worker.min.mjs?worker'),
      ]);
      const worker = new pdfjs.PDFWorker({ port: new workerModule.default() });
      return { pdfjs, worker };
    })().catch((error) => {
      pdfRuntimePromise = null;
      throw error;
    });
  }

  return pdfRuntimePromise;
}

function makePdfError(kind, extra = {}) {
  const error = new Error(kind);
  error.kind = kind;
  Object.assign(error, extra);
  return error;
}

function isAbortError(error) {
  return Boolean(error) && (error.name === 'AbortError' || error.code === 20);
}

function isRenderingCancelled(error) {
  return Boolean(error) && (
    error.name === 'RenderingCancelledException'
    || /Rendering cancelled/i.test(String(error.message || ''))
  );
}

// pdf.js menganggap objek apa pun tanpa /Kids sebagai halaman. Pastikan objek
// halaman pertama memang halaman, bukan objek lain pada PDF yang rusak.
function isObjectPage(bytes, page) {
  const ref = page && page.ref;
  if (!ref || !bytes || !bytes.length) return true;

  const header = new TextEncoder().encode(`${ref.num} ${ref.gen ?? 0} obj`);
  let found = -1;
  let from = 0;
  while (from <= bytes.length - header.length) {
    const index = bytes.indexOf(header[0], from);
    if (index < 0 || index > bytes.length - header.length) break;
    let match = true;
    for (let offset = 1; offset < header.length; offset += 1) {
      if (bytes[index + offset] !== header[offset]) {
        match = false;
        break;
      }
    }
    if (match) {
      found = index;
      break;
    }
    from = index + 1;
  }
  if (found < 0) return true;

  const snippet = bytes.subarray(found, Math.min(bytes.length, found + 4096));
  const text = new TextDecoder('latin1').decode(snippet);
  const typeMatch = text.match(/\/Type\s*\/([A-Za-z0-9]+)/);
  if (!typeMatch) return true;
  return typeMatch[1] === 'Page';
}

function createElement(tag, className, text) {
  const element = document.createElement(tag);
  if (className) element.className = className;
  if (text !== undefined) element.textContent = text;
  return element;
}

function destroyTask(loadingTask) {
  if (!loadingTask || typeof loadingTask.destroy !== 'function') return;
  try {
    Promise.resolve(loadingTask.destroy()).catch(() => {});
  } catch (error) {
    // Task sudah tidak aktif; tidak ada yang perlu ditampilkan.
  }
}

function cancelResponseBody(response) {
  try {
    const result = response.body && typeof response.body.cancel === 'function'
      ? response.body.cancel()
      : null;
    if (result && typeof result.catch === 'function') result.catch(() => {});
  } catch (error) {
    // Body sudah ditutup oleh pemanggil sebelumnya.
  }
}

async function fetchPdf(url, signal, onProgress) {
  let response;
  try {
    response = await fetch(url, {
      signal,
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { Accept: 'application/pdf,*/*;q=0.8' },
    });
  } catch (error) {
    if (isAbortError(error)) throw error;
    throw makePdfError('network', { cause: error });
  }

  if (response.status === 401 || response.status === 403) {
    cancelResponseBody(response);
    throw makePdfError('forbidden', { status: response.status });
  }
  if (response.status === 404) {
    cancelResponseBody(response);
    throw makePdfError('not-found', { status: 404 });
  }

  const contentType = response.headers.get('content-type') || '';
  // Halaman login yang dialihkan berstatus 200 dan bertipe HTML.
  if (response.ok && /text\/html/i.test(contentType)) {
    cancelResponseBody(response);
    throw makePdfError('login-html', { status: response.status, contentType });
  }
  if (!response.ok) {
    cancelResponseBody(response);
    throw makePdfError('http', { status: response.status, contentType });
  }

  const totalHeader = Number(response.headers.get('content-length'));
  const total = Number.isFinite(totalHeader) && totalHeader > 0 ? totalHeader : 0;
  let bytes;

  try {
    if (response.body && typeof response.body.getReader === 'function') {
      const reader = response.body.getReader();
      const chunks = [];
      let received = 0;

      while (true) {
        const { done, value } = await reader.read();
        if (done) break;
        if (!value) continue;
        chunks.push(value);
        received += value.byteLength;
        if (total > 0) onProgress(Math.min(1, received / total));
      }

      bytes = new Uint8Array(received);
      let offset = 0;
      for (const chunk of chunks) {
        bytes.set(chunk, offset);
        offset += chunk.byteLength;
      }
    } else {
      const buffer = await response.arrayBuffer();
      bytes = new Uint8Array(buffer);
      if (total > 0) onProgress(1);
    }
  } catch (error) {
    if (isAbortError(error)) throw error;
    throw makePdfError('network', { cause: error });
  }

  if (!bytes || bytes.byteLength === 0) {
    throw makePdfError('corrupt');
  }

  return { bytes, contentType };
}

function findScrollRoot(element) {
  let node = element.parentElement;
  while (node && node !== document.body && node !== document.documentElement) {
    const style = window.getComputedStyle(node);
    if (/(auto|scroll)/.test(style.overflowY)) return node;
    node = node.parentElement;
  }
  return null;
}

function measureWidth(view) {
  // Wadah tersembunyi, misalnya saat mode cetak, tidak punya kotak terlihat.
  if (
    !view.pagesEl
    || !view.pagesEl.isConnected
    || view.pagesEl.getClientRects().length === 0
  ) {
    return 0;
  }
  const firstPage = view.pageEls.get(1);
  const width = (firstPage && firstPage.clientWidth)
    || view.pagesEl.clientWidth
    || view.preview.clientWidth;
  return width > 0 ? Math.max(1, width) : 0;
}

function pageDistance(view, pageNumber) {
  const element = view.pageEls.get(pageNumber);
  if (!element) return Number.POSITIVE_INFINITY;

  const rect = element.getBoundingClientRect();
  const pageCenter = rect.top + (rect.height / 2);
  let viewportCenter;
  if (view.root && view.root.getBoundingClientRect) {
    const rootRect = view.root.getBoundingClientRect();
    viewportCenter = rootRect.top + (rootRect.height / 2);
  } else {
    viewportCenter = window.innerHeight / 2;
  }

  return Math.abs(pageCenter - viewportCenter);
}

function cleanupReleasedPage(view, page, token) {
  if (!page || typeof page.cleanup !== 'function') return;

  if (view && view.pageRenders) {
    const currentToken = view.pageRenders.get(page);
    if (token !== undefined) {
      if (currentToken !== token) return;
      view.pageRenders.delete(page);
    } else if (currentToken !== undefined) {
      // Masih ada render yang berjalan pada halaman yang sama.
      return;
    }
  }

  try {
    const result = page.cleanup();
    if (result && typeof result.catch === 'function') result.catch(() => {});
  } catch (error) {
    // Halaman sudah dibersihkan atau tidak dapat dibersihkan.
  }
}

function removeLive(view, pageNumber, { cancel = true } = {}) {
  const live = view.live.get(pageNumber);
  if (!live) return;
  view.live.delete(pageNumber);

  if (cancel && live.renderTask) {
    try {
      live.renderTask.cancel();
    } catch (error) {
      // Render mungkin sudah selesai atau dibatalkan.
    }
  }
  const hadRenderTask = Boolean(live.renderTask);
  live.renderTask = null;

  if (!hadRenderTask && live.page) {
    cleanupReleasedPage(view, live.page);
  }
  live.page = null;

  if (live.canvas && live.canvas.parentNode) {
    live.canvas.parentNode.removeChild(live.canvas);
  }
}

function isLiveStill(view, live) {
  return !view.destroyed && view.live.get(live.pageNumber) === live;
}

async function renderPage(view, live) {
  const token = {};
  let page = null;
  try {
    page = await view.document.getPage(live.pageNumber);
    view.pageRenders.set(page, token);
    live.page = page;
    if (!isLiveStill(view, live)) return;

    const baseViewport = page.getViewport({ scale: 1 });
    const container = view.pageEls.get(live.pageNumber);
    if (!container) return;

    // Koreksi rasio halaman dari perkiraan halaman 1 ke rasio sebenarnya.
    container.style.aspectRatio = `${baseViewport.width} / ${baseViewport.height}`;

    const width = view.currentWidth || container.clientWidth || view.preview.clientWidth || 320;
    const size = computeRenderSize({
      containerWidth: width,
      pageWidth: baseViewport.width,
      pageHeight: baseViewport.height,
      devicePixelRatio: window.devicePixelRatio || 1,
    });
    const viewport = page.getViewport({ scale: size.scale });
    const pixelWidth = Math.max(1, Math.floor(viewport.width));
    const pixelHeight = Math.max(1, Math.floor(viewport.height));

    const canvas = live.canvas;
    canvas.width = pixelWidth;
    canvas.height = pixelHeight;

    const context = canvas.getContext('2d', { alpha: false });
    if (!context) throw new Error('Canvas 2D tidak tersedia.');

    context.save();
    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, pixelWidth, pixelHeight);
    context.restore();

    const renderTask = page.render({ canvasContext: context, viewport });
    live.renderTask = renderTask;
    live.status = 'rendering';
    await renderTask.promise;

    if (!isLiveStill(view, live)) return;
    live.renderTask = null;
    live.status = 'rendered';
  } finally {
    if (page) cleanupReleasedPage(view, page, token);
  }
}

function requestPageRender(view, pageNumber) {
  if (view.destroyed || view.failedPages.has(pageNumber)) return;

  const existing = view.live.get(pageNumber);
  if (existing) {
    if (Math.abs(existing.width - view.currentWidth) <= 0.5) return;
    removeLive(view, pageNumber, { cancel: true });
  }

  const candidate = {
    pageNumber,
    distance: pageDistance(view, pageNumber),
  };
  const entries = Array.from(view.live.values()).map((live) => ({
    pageNumber: live.pageNumber,
    distance: pageDistance(view, live.pageNumber),
  }));
  entries.push(candidate);

  const release = selectCanvasesToRelease(entries, MAX_LIVE_CANVASES);
  if (release.some((entry) => entry.pageNumber === pageNumber)) return;
  for (const entry of release) {
    removeLive(view, entry.pageNumber, { cancel: true });
  }

  if (view.live.size >= MAX_LIVE_CANVASES) {
    const farthest = release[0]?.pageNumber ?? null;
    if (farthest !== null) removeLive(view, farthest, { cancel: true });
  }

  const container = view.pageEls.get(pageNumber);
  if (!container) return;

  const canvas = createElement('canvas', 'fr-pdf-canvas');
  canvas.setAttribute('role', 'img');
  canvas.setAttribute('aria-label', `Halaman ${pageNumber} dari ${view.numPages}`);
  container.replaceChildren(canvas);

  const live = {
    pageNumber,
    canvas,
    page: null,
    renderTask: null,
    width: view.currentWidth,
    status: 'rendering',
  };
  view.live.set(pageNumber, live);

  renderPage(view, live).catch((error) => {
    if (view.destroyed || isRenderingCancelled(error) || isAbortError(error)) return;
    if (!isLiveStill(view, live)) return;

    view.live.delete(pageNumber);
    view.failedPages.add(pageNumber);
    if (canvas.parentNode) canvas.parentNode.removeChild(canvas);

    const failed = view.pageEls.get(pageNumber);
    if (failed) {
      failed.replaceChildren();
      failed.appendChild(createElement('p', 'fr-pdf-page-error', 'Halaman ini gagal digambar.'));
    }
  });
}

function handleIntersections(view, entries) {
  if (view.destroyed) return;

  for (const entry of entries) {
    const pageNumber = Number(entry.target.dataset.pdfPage);
    if (!Number.isFinite(pageNumber)) continue;
    if (entry.isIntersecting) {
      view.visiblePages.add(pageNumber);
      requestPageRender(view, pageNumber);
    } else {
      view.visiblePages.delete(pageNumber);
    }
  }
}

function observePages(view) {
  if (view.observer) view.observer.disconnect();

  view.root = findScrollRoot(view.preview);
  view.observer = new IntersectionObserver(
    (entries) => handleIntersections(view, entries),
    { root: view.root, rootMargin: PAGE_ROOT_MARGIN, threshold: 0 },
  );
  for (const element of view.pageEls.values()) {
    view.observer.observe(element);
  }
}

function handleWidthChange(view, width) {
  if (view.destroyed) return;

  view.currentWidth = width;
  for (const pageNumber of Array.from(view.live.keys())) {
    removeLive(view, pageNumber, { cancel: true });
  }
  view.failedPages.clear();
  for (const element of view.pageEls.values()) {
    element.replaceChildren();
  }
  view.visiblePages.clear();
  // Root gulir dapat berubah saat melewati batas desktop/ponsel.
  observePages(view);
}

function observeResize(view) {
  if (typeof ResizeObserver !== 'function') return;

  const observer = new ResizeObserver(() => {
    if (view.destroyed) return;
    const width = measureWidth(view);
    if (width > 0 && Math.abs(width - view.currentWidth) > 0.5) {
      handleWidthChange(view, width);
    }
  });
  observer.observe(view.pagesEl);
  view.resizeObserver = observer;
}

function destroyView(view) {
  if (!view || view.destroyed) return;
  view.destroyed = true;
  if (view.observer) view.observer.disconnect();
  if (view.resizeObserver) view.resizeObserver.disconnect();
  for (const pageNumber of Array.from(view.live.keys())) {
    removeLive(view, pageNumber, { cancel: true });
  }
  view.live.clear();
  view.visiblePages.clear();
  if (view.pagesEl && view.pagesEl.parentNode) {
    view.pagesEl.parentNode.removeChild(view.pagesEl);
  }
}

function setPageCount(preview, numPages) {
  const scope = preview.parentElement;
  if (!scope) return;
  const count = scope.querySelector('[data-review-pdf-count]');
  if (count) count.textContent = numPages > 0 ? `${numPages} halaman` : '';
}

function showLoading(preview, url) {
  preview.replaceChildren();
  const wrapper = createElement('div', 'fr-pdf-loading');
  wrapper.dataset.pdfUrl = url;
  const status = createElement('p', '', 'Memuat PDF...');
  status.setAttribute('role', 'status');
  const progress = createElement('span', 'fr-pdf-progress', '');
  progress.setAttribute('aria-hidden', 'true');
  progress.hidden = true;
  wrapper.appendChild(status);
  wrapper.appendChild(progress);
  preview.appendChild(wrapper);

  return {
    setProgress(ratio) {
      if (!Number.isFinite(ratio)) return;
      const percent = Math.max(0, Math.min(100, Math.round(ratio * 100)));
      if (progress.textContent === `${percent}%`) return;
      progress.hidden = false;
      progress.textContent = `${percent}%`;
    },
  };
}

function showError(preview, mapped, onRetry) {
  preview.replaceChildren();
  setPageCount(preview, 0);
  const box = createElement('div', 'fr-pdf-error');
  const message = createElement('p', '', mapped.message);
  message.setAttribute('role', 'alert');
  box.appendChild(message);

  if (mapped.retry) {
    const button = createElement('button', 'fr-pdf-retry', 'Coba lagi');
    button.type = 'button';
    button.addEventListener('click', onRetry);
    box.appendChild(button);
  }

  preview.appendChild(box);
}

export function initPdfPreviews(root) {
  if (!root) {
    return { sync() {}, handlePageShow() {} };
  }

  const documents = new Map();
  let useClock = 0;
  let active = null;

  const isCurrent = (state) => Boolean(state)
    && active === state
    && !state.cancelled
    && !state.destroyed;

  const cleanupView = (state) => {
    if (state.detach) {
      const detach = state.detach;
      state.detach = null;
      detach();
    }
    state.view = null;
  };

  const destroyEntry = (entry) => {
    if (!entry || entry.destroyed) return;
    entry.destroyed = true;
    destroyTask(entry.loadingTask);
  };

  const releaseFailedEntry = (state, entry) => {
    if (!entry) return;
    if (documents.get(entry.key) !== entry) return;
    if (active && active !== state && active.docEntry === entry) return;

    documents.delete(entry.key);
    if (state && state.docEntry === entry) state.docEntry = null;
    if (active && active.docEntry === entry) active.docEntry = null;
    destroyEntry(entry);
  };

  const evictDocuments = () => {
    const entries = Array.from(documents.entries()).map(([key, entry]) => ({
      key,
      entry,
      lastUsed: entry.lastUsed,
    }));
    const release = selectDocumentsToRelease(entries, MAX_CACHED_DOCUMENTS);

    for (const item of release) {
      const entry = documents.get(item.key);
      if (!entry) continue;
      documents.delete(item.key);

      if (active && active.docEntry === entry) {
        cleanupView(active);
        active.docEntry = null;
        active.preview.replaceChildren();
        setPageCount(active.preview, 0);
        active.preview.appendChild(
          createElement('div', 'fr-pdf-error', 'PDF gagal dimuat. Periksa koneksi lalu coba lagi.'),
        );
      }
      destroyEntry(entry);
    }
  };

  const cleanupActive = () => {
    if (!active) return;
    const state = active;
    active = null;
    state.cancelled = true;
    if (state.abortController) {
      try {
        state.abortController.abort();
      } catch (error) {
        // Abort controller sudah tidak dipakai.
      }
    }
    if (state.pendingTask) {
      const pending = state.pendingTask;
      state.pendingTask = null;
      destroyTask(pending);
    }
    cleanupView(state);
    state.preview.replaceChildren();
    setPageCount(state.preview, 0);
  };

  async function attachDocument(state, entry) {
    if (!isCurrent(state)) return;
    cleanupView(state);
    state.preview.replaceChildren();
    setPageCount(state.preview, entry.numPages);
    const run = state.run;

    let firstPage;
    try {
      firstPage = await entry.document.getPage(1);
    } catch (error) {
      releaseFailedEntry(state, entry);
      if (isCurrent(state) && state.run === run) {
        setPageCount(state.preview, 0);
      }
      throw error;
    }
    if (!isCurrent(state) || state.run !== run) return;

    const firstViewport = firstPage.getViewport({ scale: 1 });
    const pagesEl = createElement('div', 'fr-pdf-pages');
    const pageEls = new Map();
    for (let pageNumber = 1; pageNumber <= entry.numPages; pageNumber += 1) {
      const pageEl = createElement('div', 'fr-pdf-page');
      pageEl.dataset.pdfPage = String(pageNumber);
      pageEl.style.aspectRatio = `${firstViewport.width} / ${firstViewport.height}`;
      pagesEl.appendChild(pageEl);
      pageEls.set(pageNumber, pageEl);
    }
    state.preview.appendChild(pagesEl);

    const view = {
      preview: state.preview,
      pagesEl,
      pageEls,
      document: entry.document,
      numPages: entry.numPages,
      live: new Map(),
      pageRenders: new Map(),
      visiblePages: new Set(),
      failedPages: new Set(),
      observer: null,
      resizeObserver: null,
      root: null,
      currentWidth: 0,
      destroyed: false,
    };
    view.currentWidth = measureWidth(view);
    state.view = view;
    state.detach = () => destroyView(view);
    observePages(view);
    observeResize(view);
  }

  async function startLoad(state, fileUrl) {
    if (!isCurrent(state)) return;
    const run = ++state.run;
    const controller = new AbortController();
    state.abortController = controller;
    cleanupView(state);
    state.preview.replaceChildren();
    setPageCount(state.preview, 0);
    const loading = showLoading(state.preview, fileUrl);

    let objectUrl = null;
    try {
      const fetched = await fetchPdf(fileUrl, controller.signal, (ratio) => loading.setProgress(ratio));
      if (!isCurrent(state) || state.run !== run) return;

      const { pdfjs, worker } = await loadPdfRuntime();
      if (!isCurrent(state) || state.run !== run) return;

      objectUrl = URL.createObjectURL(new Blob([fetched.bytes], { type: 'application/pdf' }));
      const url = objectUrl;
      const loadingTask = pdfjs.getDocument({ url, worker, isEvalSupported: false });
      state.pendingTask = loadingTask;

      let documentProxy;
      try {
        documentProxy = await loadingTask.promise;
      } catch (error) {
        if (state.pendingTask === loadingTask) state.pendingTask = null;
        destroyTask(loadingTask);
        throw error;
      }

      if (!isCurrent(state) || state.run !== run) {
        if (state.pendingTask === loadingTask) state.pendingTask = null;
        destroyTask(loadingTask);
        return;
      }
      if (state.pendingTask === loadingTask) state.pendingTask = null;

      try {
        const firstPage = await documentProxy.getPage(1);
        if (!isObjectPage(fetched.bytes, firstPage)) {
          throw makePdfError('corrupt');
        }
      } catch (error) {
        destroyTask(loadingTask);
        throw error;
      }
      if (!isCurrent(state) || state.run !== run) {
        destroyTask(loadingTask);
        return;
      }

      const existing = documents.get(fileUrl);
      if (existing) destroyEntry(existing);

      const entry = {
        key: fileUrl,
        document: documentProxy,
        loadingTask,
        numPages: documentProxy.numPages,
        lastUsed: ++useClock,
      };
      documents.set(fileUrl, entry);
      evictDocuments();
      if (!isCurrent(state) || state.run !== run) return;

      state.docEntry = entry;
      await attachDocument(state, entry);
    } catch (error) {
      if (!isCurrent(state) || state.run !== run || isAbortError(error)) return;
      if (state.view) cleanupView(state);
      setPageCount(state.preview, 0);
      showError(state.preview, mapPdfError(error), () => retryPreview(state.preview));
    } finally {
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    }
  }

  function retryPreview(preview) {
    if (!active || active.preview !== preview) return;
    const state = active;
    if (state.abortController) {
      try {
        state.abortController.abort();
      } catch (error) {
        // Tidak ada unduhan yang sedang berjalan.
      }
      state.abortController = null;
    }
    if (state.pendingTask) {
      destroyTask(state.pendingTask);
      state.pendingTask = null;
    }
    cleanupView(state);
    state.run += 1;
    const cached = documents.get(state.url);
    if (cached) {
      cached.lastUsed = ++useClock;
      state.docEntry = cached;
      attachDocument(state, cached).catch((error) => {
        if (!isCurrent(state)) return;
        showError(state.preview, mapPdfError(error), () => retryPreview(state.preview));
      });
      return;
    }
    startLoad(state, state.url);
  }

  function activate(preview, url) {
    cleanupActive();
    const state = {
      preview,
      url,
      run: 0,
      cancelled: false,
      destroyed: false,
      abortController: null,
      pendingTask: null,
      docEntry: null,
      view: null,
      detach: null,
    };
    active = state;

    const cached = documents.get(url);
    if (cached) {
      cached.lastUsed = ++useClock;
      state.docEntry = cached;
      attachDocument(state, cached).catch((error) => {
        if (!isCurrent(state)) return;
        showError(state.preview, mapPdfError(error), () => retryPreview(state.preview));
      });
      return;
    }

    startLoad(state, url);
  }

  function isPreviewVisible(preview) {
    if (!preview || !preview.isConnected) return false;
    if (preview.closest('[hidden]')) return false;
    if (root.dataset.frView === 'list') return false;
    const section = preview.closest('[data-review-student-section]');
    if (section && section.hidden) return false;
    const panel = preview.closest('[data-review-panel]');
    if (panel && panel.hidden) return false;
    const detail = preview.closest('[data-review-detail]');
    if (detail && detail.hidden) return false;
    const block = preview.parentElement;
    if (block && block.getClientRects().length === 0) return false;
    return true;
  }

  function sync() {
    const visiblePreviews = Array.from(root.querySelectorAll(PREVIEW_SELECTOR))
      .filter(isPreviewVisible);

    if (visiblePreviews.length === 0) {
      if (active) cleanupActive();
      return;
    }

    const preview = visiblePreviews[0];
    const url = preview.getAttribute('data-pdf-url') || '';
    if (!url) {
      if (active) cleanupActive();
      return;
    }

    if (active && active.preview === preview && active.url === url) return;
    activate(preview, url);
  }

  function handlePageShow() {
    if (!active) {
      sync();
      return;
    }

    const state = active;
    const entry = state.docEntry;
    if (state.view && !state.view.destroyed && entry && documents.get(state.url) === entry) {
      // Tetap tampilkan dokumen; segarkan irisan agar halaman sekitar layar tergambar.
      for (const pageNumber of Array.from(state.view.live.keys())) {
        const live = state.view.live.get(pageNumber);
        if (live && Math.abs(live.width - state.view.currentWidth) > 0.5) {
          removeLive(state.view, pageNumber, { cancel: true });
        }
      }
      observePages(state.view);
      return;
    }

    cleanupActive();
    sync();
  }

  return { sync, handlePageShow };
}
