function normalizeKey(value) {
  return value == null ? null : String(value);
}

export function normalizeSaveFailureScope(scope) {
  if (!scope || typeof scope !== 'object') return null;
  if (scope.type === 'card' || scope.type === 'notice') {
    return { type: scope.type, key: normalizeKey(scope.key) };
  }
  if (scope.type === 'note') {
    return { type: 'note', annotationId: normalizeKey(scope.annotationId) };
  }
  if (scope.type === 'form') {
    return { type: 'form', kind: String(scope.kind || '') };
  }
  if (scope.type === 'blocked') {
    return { type: 'blocked', pointId: normalizeKey(scope.pointId) };
  }
  return null;
}

export function saveFailureId(scope) {
  const normalized = normalizeSaveFailureScope(scope);
  if (!normalized) return null;
  if (normalized.type === 'card') return `card:${normalized.key ?? ''}`;
  if (normalized.type === 'notice') return `notice:${normalized.key ?? ''}`;
  if (normalized.type === 'note') return `note:${normalized.annotationId ?? ''}`;
  if (normalized.type === 'form') return `form:${normalized.kind}`;
  if (normalized.type === 'blocked') return `blocked:${normalized.pointId ?? ''}`;
  return null;
}

export function recordSaveFailure(list, scope, message) {
  const base = Array.isArray(list) ? list : [];
  const normalized = normalizeSaveFailureScope(scope);
  const id = saveFailureId(normalized);
  const text = message == null ? '' : String(message).trim();
  if (!id || !text) return base;
  const existing = base.find((item) => item && item.id === id);
  if (existing && existing.message === text) return base;
  return [
    ...base.filter((item) => item && item.id !== id),
    { id, scope: normalized, message: text },
  ];
}

export function clearSaveFailure(list, scope) {
  const base = Array.isArray(list) ? list : [];
  const id = saveFailureId(scope);
  if (!id || !base.some((item) => item && item.id === id)) return base;
  return base.filter((item) => item && item.id !== id);
}

export function pruneSaveFailures(list, { threadKeys = null, annotationIds = null, blockedPointIds = null } = {}) {
  const base = Array.isArray(list) ? list : [];
  if (base.length === 0) return base;
  const threads = threadKeys == null ? null : new Set(Array.from(threadKeys, (key) => String(key)));
  const notes = annotationIds == null ? null : new Set(Array.from(annotationIds, (id) => String(id)));
  const blockedPoints = blockedPointIds == null ? null : new Set(Array.from(blockedPointIds, (id) => String(id)));
  const next = base.filter((item) => {
    const scope = item && item.scope;
    if (!scope) return false;
    if (scope.type === 'card' || scope.type === 'notice') {
      return threads == null ? true : threads.has(String(scope.key));
    }
    if (scope.type === 'note') {
      return notes == null ? true : notes.has(String(scope.annotationId));
    }
    if (scope.type === 'blocked') {
      return blockedPoints == null
        ? true
        : (scope.pointId != null && blockedPoints.has(String(scope.pointId)));
    }
    return true;
  });
  return next.length === base.length ? base : next;
}

export function uniqueSaveFailureMessages(list) {
  const seen = new Set();
  const messages = [];
  for (const item of Array.isArray(list) ? list : []) {
    const message = item && item.message;
    if (!message || seen.has(message)) continue;
    seen.add(message);
    messages.push(message);
  }
  return messages;
}

export function partitionSaveFailures(list, isOriginVisible) {
  const visible = [];
  const hidden = [];
  for (const item of Array.isArray(list) ? list : []) {
    if (!item || !item.message) continue;
    if (typeof isOriginVisible === 'function' && isOriginVisible(item.scope, item)) {
      visible.push(item);
    } else {
      hidden.push(item);
    }
  }
  const visibleMessages = new Set(visible.map((item) => item.message));
  return {
    visible,
    visibleMessages,
    generalMessages: uniqueSaveFailureMessages(hidden).filter((message) => !visibleMessages.has(message)),
  };
}

export function saveFailureMessagesFor(list, scope) {
  const id = saveFailureId(scope);
  if (!id) return [];
  return uniqueSaveFailureMessages(
    (Array.isArray(list) ? list : []).filter((item) => item && item.id === id),
  );
}
