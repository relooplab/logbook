import React from 'react';
import { FileText, ListTree } from 'lucide-react';

import { viewMenuItems as buildViewMenuItems } from './viewMenuModel.js';

const ICONS = {
  outline: <ListTree className="h-4 w-4" aria-hidden="true" />,
  spread: <FileText className="h-4 w-4" aria-hidden="true" />,
};

export function viewMenuItems(options) {
  return buildViewMenuItems(options).map(({ icon, ...item }) => ({
    ...item,
    icon: ICONS[icon] || null,
  }));
}

export default viewMenuItems;
