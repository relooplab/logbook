import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

import {
  formatLegacyRequestDate,
  initialPanelTab,
  legacyRequestAttribution,
  requestTabCount,
} from '../../resources/js/student/workspaceTabs.js';

const student = readFileSync(new URL('../../resources/js/student-workspace.jsx', import.meta.url), 'utf8');
const room = readFileSync(new URL('../../resources/js/components/pdf/AnnotationRoom.jsx', import.meta.url), 'utf8');

test('tab awal revisi: second bila ada requiredItems atau legacyRequest, selain itu catatan', () => {
  assert.equal(typeof initialPanelTab, 'function');
  const item = { requestId: 1 };
  assert.equal(initialPanelTab({ mode: 'revision', requiredItems: [item], legacyRequest: null }), 'second');
  assert.equal(initialPanelTab({ mode: 'revision', requiredItems: [], legacyRequest: { text: 'Lama' } }), 'second');
  assert.equal(initialPanelTab({ mode: 'revision', requiredItems: [item], legacyRequest: { text: 'Lama' } }), 'second');
  assert.equal(initialPanelTab({ mode: 'revision', requiredItems: [], legacyRequest: null }), 'catatan');
  assert.equal(initialPanelTab({ mode: 'logbook', requiredItems: [], legacyRequest: null }), 'catatan');
  assert.equal(initialPanelTab({ mode: 'logbook', requiredItems: [item], legacyRequest: { text: 'Lama' } }), 'catatan');
  assert.equal(initialPanelTab(), 'catatan');
});

test('angka tab Permintaan perbaikan: 1 untuk legacyRequest saat requiredItems kosong', () => {
  assert.equal(typeof requestTabCount, 'function');
  assert.equal(requestTabCount({ requiredItems: [], legacyRequest: { text: 'Lama' } }), 1);
  assert.equal(requestTabCount({ requiredItems: [], legacyRequest: null }), 0);
  assert.equal(requestTabCount({ requiredItems: [{ id: 1 }, { id: 2 }], legacyRequest: null }), 2);
  assert.equal(requestTabCount({ requiredItems: [{ id: 1 }], legacyRequest: { text: 'Lama' } }), 1);
  assert.equal(requestTabCount({ requiredItems: [] }), 0);
  assert.equal(requestTabCount(), 0);
});

test('tanggal dan atribusi permintaan lama berformat DD/MM seperti panel dosen', () => {
  const now = new Date('2026-12-31T12:00:00+07:00');
  assert.equal(typeof formatLegacyRequestDate, 'function');
  assert.equal(formatLegacyRequestDate('2026-12-25T10:00:00+07:00', now), '25/12');
  assert.equal(formatLegacyRequestDate('2026-08-01T00:00:00Z', now), '01/08');
  assert.equal(formatLegacyRequestDate('2025-12-25T10:00:00+07:00', now), '25/12/2025');
  assert.equal(formatLegacyRequestDate(null, now), '');
  assert.equal(formatLegacyRequestDate('bukan-tanggal', now), '');

  assert.equal(typeof legacyRequestAttribution, 'function');
  assert.equal(
    legacyRequestAttribution({ author_name: 'Dosen Lama', reviewed_at: '2026-12-25T10:00:00+07:00' }, now),
    'Dari Dosen Lama, 25/12',
  );
  assert.equal(
    legacyRequestAttribution({ author_name: null, reviewed_at: '2026-12-25T10:00:00+07:00' }, now),
    'Dari Dosen, 25/12',
  );
  assert.equal(
    legacyRequestAttribution({ author_name: 'Dosen Lama', reviewed_at: null }, now),
    'Dari Dosen Lama',
  );
  assert.equal(legacyRequestAttribution(null), '');
});

test('UI memuat kartu legacyRequest dan tab awal dari helper murni', () => {
  assert.match(student, /data-workspace-legacy-request/);
  assert.match(student, /whitespace-pre-wrap/);
  assert.match(student, /break-words/);
  assert.match(student, /Buka PDF sebelumnya/);
  assert.match(student, /Tandai di PDF/);
  assert.match(student, /import \{[\s\S]*initialPanelTab[\s\S]*requestTabCount[\s\S]*\} from '\.\/student\/workspaceTabs\.js'/);
  assert.match(student, /defaultPanelTab=\{/);
  assert.match(student, /panelTabRequest=/);
  assert.match(room, /panelTabRequest = null/);
});
