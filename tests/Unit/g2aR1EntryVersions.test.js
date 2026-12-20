import assert from 'node:assert/strict';
import test from 'node:test';
import { createEntryVersions } from '../../resources/js/student/entryVersions.js';

test('adopt langsung mengubah nilai yang dibaca versions tanpa menunggu render', () => {
  const store = createEntryVersions({ content_version: 1, file_version: 1 });
  assert.deepEqual(store.versions(), { content_version: 1, file_version: 1 });
  store.adopt({ content_version: 3, file_version: 2 });
  assert.deepEqual(store.versions(), { content_version: 3, file_version: 2 });
  assert.deepEqual(store.current(), { content_version: 3, file_version: 2 });
});

test('adopt parsial tidak menghapus field versi lain dan menerima payload entry', () => {
  const store = createEntryVersions({ content_version: 4, file_version: 5 });
  store.adopt({ content_version: 6 });
  assert.deepEqual(store.versions(), { content_version: 6, file_version: 5 });
  store.adopt({ file_version: 7 });
  assert.deepEqual(store.versions(), { content_version: 6, file_version: 7 });
  store.adopt({ entry: { content_version: 8, file_version: 9 } });
  assert.deepEqual(store.versions(), { content_version: 8, file_version: 9 });
  store.adopt(null);
  assert.deepEqual(store.versions(), { content_version: 8, file_version: 9 });
});

test('nilai awal kosong memakai versi 1', () => {
  const store = createEntryVersions({});
  assert.deepEqual(store.versions(), { content_version: 1, file_version: 1 });
});
