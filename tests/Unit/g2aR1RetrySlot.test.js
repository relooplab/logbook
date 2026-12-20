import assert from 'node:assert/strict';
import test from 'node:test';
import { createRetrySlot, createSaveState, saveReducer } from '../../resources/js/student/saveState.js';

test('retry slot mengingat aksi gagal, take mengembalikan lalu mengosongkan, clear menghapus', () => {
  const slot = createRetrySlot();
  assert.equal(slot.has(), false);
  assert.equal(slot.take(), null);

  let calls = 0;
  const action = () => { calls += 1; return 'ok'; };
  slot.remember(action);
  assert.equal(slot.has(), true);
  const taken = slot.take();
  assert.equal(taken, action);
  assert.equal(taken(), 'ok');
  assert.equal(calls, 1);
  assert.equal(slot.has(), false);
  assert.equal(slot.take(), null);

  slot.remember(action);
  slot.clear();
  assert.equal(slot.has(), false);
  assert.equal(slot.take(), null);

  slot.remember('bukan fungsi');
  assert.equal(slot.has(), false);
});

test('retry menjalankan ulang aksi nyata: saving lalu hasil akhir bukan tersangkut', async () => {
  const slot = createRetrySlot();
  let state = saveReducer(createSaveState(), { type: 'SAVE_START' });
  let attempt = 0;
  const action = async () => {
    attempt += 1;
    state = saveReducer(state, { type: 'SAVE_START' });
    if (attempt < 2) {
      state = saveReducer(state, { type: 'SAVE_FAIL', error: 'Jaringan putus' });
      slot.remember(action);
      return false;
    }
    state = saveReducer(state, { type: 'SAVE_OK' });
    slot.clear();
    return true;
  };

  await action();
  assert.equal(state.status, 'error');
  assert.equal(slot.has(), true);

  const taken = slot.take();
  assert.equal(typeof taken, 'function');
  const ok = await taken();
  assert.equal(ok, true);
  assert.equal(attempt, 2);
  assert.equal(state.status, 'saved');
  assert.equal(slot.has(), false);
});
