import test from 'node:test';
import assert from 'node:assert/strict';
import { withReturnTo } from '../../resources/js/student/viewerReturn.js';

test('withReturnTo menambahkan return_to halaman asal', () => {
  const result = withReturnTo(
    '/logbook/63/pdf/viewer?v=1',
    'http://localhost:8280/logbook/create-revisi?draft_id=64&program=ta&step=1',
  );
  const url = new URL(result, 'http://localhost:8280');
  assert.equal(url.pathname, '/logbook/63/pdf/viewer');
  assert.equal(url.searchParams.get('v'), '1');
  assert.equal(url.searchParams.get('return_to'), '/logbook/create-revisi?draft_id=64&program=ta&step=1');
});

test('withReturnTo mempertahankan URL eksternal dan URL kosong', () => {
  assert.equal(withReturnTo('https://evil.example/pdf', 'http://localhost:8280/logbook/create?step=3'), 'https://evil.example/pdf');
  assert.equal(withReturnTo(null, 'http://localhost:8280/logbook/create?step=3'), null);
  assert.equal(withReturnTo('/logbook/63/pdf/viewer', ''), '/logbook/63/pdf/viewer');
});
