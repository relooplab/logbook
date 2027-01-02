import React from 'react';
import { AreaHighlight } from 'react-pdf-highlighter-plus';

function blockAreaEdit(event) {
  const target = event.target;
  const el = target instanceof Element ? target : target?.parentElement;
  if (el && el.closest('.AreaHighlight__part')) {
    event.stopPropagation();
  }
}

export default function LockedAreaHighlight({ onPartClick, ...props }) {
  return (
    <div
      className="area-highlight-locked"
      // Fase capture: lib menghentikan rambatan klik pada kotaknya.
      onClickCapture={onPartClick ? (e) => { if (e.target.closest?.('.AreaHighlight__part')) onPartClick(); } : undefined}
      onMouseDownCapture={blockAreaEdit}
      onTouchStartCapture={blockAreaEdit}
      onPointerDownCapture={blockAreaEdit}
    >
      <AreaHighlight {...props} />
    </div>
  );
}
