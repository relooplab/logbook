import React from 'react';
import { LeftPanel } from 'react-pdf-highlighter-plus';

/**
 * Panel kiri Daftar isi & halaman PDF, termasuk latar gelap ponsel.
 * Dirender sebagai saudara PdfHighlighter di dalam pembungkus
 * `relative flex h-full w-full`.
 */
export function OutlinePane({ pdfDocument, utilsRef, open, onOpenChange, isMobile }) {
  const utils = utilsRef?.current || null;
  const close = () => onOpenChange?.(false);

  return (
    <>
      {isMobile && open && (
        <button
          type="button"
          aria-label="Tutup navigasi PDF"
          onClick={close}
          className="absolute inset-0 z-30 bg-black/40"
        />
      )}
      {open && utils && (
        <div
          className={isMobile ? 'absolute inset-y-0 left-0 z-40 w-64 bg-bg-surface shadow-xl' : 'shrink-0'}
          style={isMobile ? undefined : { width: 260 }}
        >
          <LeftPanel
            pdfDocument={pdfDocument}
            mode="light"
            viewer={utils.getViewer()}
            linkService={utils.getLinkService()}
            eventBus={utils.getEventBus()}
            goToPage={(p) => utils.goToPage(p)}
            onPageSelect={() => { if (isMobile) close(); }}
            isOpen={open}
            onOpenChange={onOpenChange}
            width={260}
            defaultTab="outline"
          />
        </div>
      )}
    </>
  );
}

export default OutlinePane;
