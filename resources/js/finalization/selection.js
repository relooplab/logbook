export const DEFAULT_GROUP_ORDER = ['perlu', 'mhs', 'selesai'];

/**
 * Kunci form: "{aksi}:{id finalisasi}:{item}".
 * Contoh: approve:12:abstrak, approve-all:12:all, nilai:12:nilai.
 */
export function parseFormKey(key) {
  if (typeof key !== 'string') return null;
  const trimmed = key.trim();
  if (!trimmed) return null;
  const parts = trimmed.split(':');
  if (parts.length !== 3) return null;
  const [action, rawId, item] = parts;
  if (!action || !/^\d+$/.test(rawId) || !item) return null;

  return {
    action,
    finalizationId: Number(rawId),
    item,
  };
}

export function firstAwaitingItem(student) {
  if (!student || !Array.isArray(student.items) || student.items.length === 0) {
    return null;
  }
  const awaiting = new Set(Array.isArray(student.awaiting) ? student.awaiting : []);
  const waiting = student.items.find((item) => awaiting.has(item));

  return waiting ?? student.items[0];
}

function parseHashId(hash) {
  if (typeof hash !== 'string') return null;
  const match = hash.match(/^#finalisasi-(\d+)$/);
  if (!match) return null;

  return Number(match[1]);
}

function initialGroupFor(students, groupOrder) {
  for (const key of groupOrder) {
    if (students.some((student) => student.group === key)) {
      return key;
    }
  }

  return groupOrder[0] ?? 'perlu';
}

function resultFor({ student, panel, view, source, reasonItem = null, fallbackGroup }) {
  return {
    groupId: student ? student.group : fallbackGroup,
    studentId: student ? student.id : null,
    panel: student ? panel : null,
    view,
    source,
    reasonItem,
  };
}

function panelForOldForm(student, parsed) {
  const items = Array.isArray(student.items) ? student.items : [];
  if (['nilai', 'selesai', 'batal-selesai'].includes(parsed.action) || ['nilai', 'selesai'].includes(parsed.item)) {
    return 'nilai';
  }
  if (parsed.item === 'all') {
    return firstAwaitingItem(student);
  }
  if (items.includes(parsed.item)) {
    return parsed.item;
  }

  return firstAwaitingItem(student);
}

function panelForIntent(student, parsed) {
  const items = Array.isArray(student.items) ? student.items : [];
  if (['nilai', 'selesai', 'batal-selesai'].includes(parsed.action) || ['nilai', 'selesai'].includes(parsed.item)) {
    return 'nilai';
  }
  if (student.isFinal) {
    return 'nilai';
  }
  if (Array.isArray(student.awaiting) && student.awaiting.length > 0) {
    return firstAwaitingItem(student);
  }
  if (items.includes(parsed.item)) {
    return parsed.item;
  }

  return firstAwaitingItem(student);
}

/**
 * Menentukan mahasiswa dan berkas yang dibuka.
 * Prioritas: galat validasi (old _form) > niat setelah aksi > hash > keadaan awal.
 */
export function resolveReviewSelection({
  students = [],
  oldForm = '',
  intent = '',
  hash = '',
  isDesktop = true,
  groupOrder = DEFAULT_GROUP_ORDER,
} = {}) {
  const list = Array.isArray(students)
    ? students.filter((student) => student && student.id !== null && student.id !== undefined)
    : [];
  const byId = new Map(list.map((student) => [Number(student.id), student]));
  const fallbackGroup = initialGroupFor(list, groupOrder);

  const parsedOld = parseFormKey(oldForm);
  if (parsedOld) {
    const student = byId.get(Number(parsedOld.finalizationId));
    if (student) {
      const items = Array.isArray(student.items) ? student.items : [];
      const reasonItem = ['reject', 'unlock'].includes(parsedOld.action) && items.includes(parsedOld.item)
        ? parsedOld.item
        : null;
      return resultFor({
        student,
        panel: panelForOldForm(student, parsedOld),
        view: 'detail',
        source: 'validation',
        reasonItem,
        fallbackGroup,
      });
    }
  }

  const parsedIntent = parseFormKey(intent);
  if (parsedIntent) {
    const student = byId.get(Number(parsedIntent.finalizationId));
    if (student) {
      return resultFor({
        student,
        panel: panelForIntent(student, parsedIntent),
        view: 'detail',
        source: 'intent',
        fallbackGroup,
      });
    }
  }

  const hashId = parseHashId(hash);
  if (hashId !== null) {
    const student = byId.get(hashId);
    if (student) {
      return resultFor({
        student,
        panel: firstAwaitingItem(student),
        view: 'detail',
        source: 'hash',
        fallbackGroup,
      });
    }
  }

  if (!isDesktop) {
    return {
      groupId: fallbackGroup,
      studentId: null,
      panel: null,
      view: 'list',
      source: 'default',
      reasonItem: null,
    };
  }

  const firstStudent = list.find((student) => student.group === fallbackGroup) ?? null;
  if (!firstStudent) {
    return {
      groupId: fallbackGroup,
      studentId: null,
      panel: null,
      view: 'list',
      source: 'default',
      reasonItem: null,
    };
  }

  return resultFor({
    student: firstStudent,
    panel: firstAwaitingItem(firstStudent),
    view: 'detail',
    source: 'default',
    fallbackGroup,
  });
}
