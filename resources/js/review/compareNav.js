export const NAV_SYNC_PAUSE_MAX_MS = 1400;
export const NAV_SYNC_SETTLE_MS = 160;
export const NAV_SYNC_START_GRACE_MS = 320;

export function shouldRunNavigation(previous, current) {
  if (!current || !current.activeKey) return false;
  if (!previous || !previous.activeKey) return true;
  if (previous.activeKey !== current.activeKey) return true;
  return Number(previous.navTick ?? 0) !== Number(current.navTick ?? 0);
}

export function shouldPauseCompareSync({ compareOpen, compareAvailable, syncOn }) {
  return Boolean(compareOpen && compareAvailable && syncOn);
}

export function shouldStopCompareSyncPause({ syncOn, comparePaneVisible }) {
  return !syncOn || !comparePaneVisible;
}
