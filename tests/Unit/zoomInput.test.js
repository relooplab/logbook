import assert from 'node:assert/strict';
import test from 'node:test';
import {
  zoomInputKeyAction,
  resolveZoomCommit,
  zoomBlurPlan,
} from '../../resources/js/components/pdf/annotationTools.js';

test('zoomInputKeyAction: Enter commit, Escape cancel, tombol lain tidak mengubah apa pun', () => {
  assert.equal(zoomInputKeyAction('Enter'), 'commit');
  assert.equal(zoomInputKeyAction('Escape'), 'cancel');
  assert.equal(zoomInputKeyAction('Tab'), null);
  assert.equal(zoomInputKeyAction('1'), null);
});

test('Escape membatalkan nilai ketikan: blur tidak meng-commit skala (150 tidak diterapkan)', () => {
  const scaleBefore = 1;
  const plan = zoomBlurPlan({ cancelNext: true, value: '150', scale: scaleBefore });
  assert.equal(plan.apply, false);
  assert.equal(plan.scale, null);
  assert.equal(plan.text, '100%');
});

test('Enter (tanpa cancel) menerapkan nilai valid dan mengembalikan teks label baru', () => {
  const plan = zoomBlurPlan({ cancelNext: false, value: '150', scale: 1 });
  assert.equal(plan.apply, true);
  assert.equal(plan.scale, 1.5);
  assert.equal(plan.text, '150%');

  const fit = resolveZoomCommit('Lebar', 1.5);
  assert.equal(fit.apply, true);
  assert.equal(fit.scale, 'page-width');
  assert.equal(fit.text, 'Lebar');

  const invalid = resolveZoomCommit('999', 1.25);
  assert.equal(invalid.apply, false);
  assert.equal(invalid.scale, null);
  assert.equal(invalid.text, '125%');
});
