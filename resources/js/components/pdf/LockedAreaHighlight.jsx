import React from 'react';
import { AreaHighlight } from 'react-pdf-highlighter-plus';

function blockAreaEdit(event) {
  const target = event.target;
  const el = target instanceof Element ? target : target?.parentElement;
  if (el && el.closest('.AreaHighlight__part')) {
    event.stopPropagation();
  }
}

export default function LockedAreaHighlight(props) {
  return (
    <div
      className="area-highlight-locked"
      onMouseDownCapture={blockAreaEdit}
      onTouchStartCapture={blockAreaEdit}
      onPointerDownCapture={blockAreaEdit}
    >
      <AreaHighlight {...props} />
    </div>
  );
}
