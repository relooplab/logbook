import assert from 'node:assert/strict';
import test from 'node:test';

import {
  approveConfirmationReason,
  approvePayload,
} from '../../resources/js/review/decisionBar.js';

test('kalimat alasan konfirmasi menyebut permintaan dan/atau catatan tanpa angka 0', () => {
  assert.equal(
    approveConfirmationReason({ pending: 2, pending_point_ids: [3, 4], note_requests: [] }),
    'Masih ada 2 permintaan belum ditinjau atau ditunda.',
  );
  assert.equal(
    approveConfirmationReason({
      pending: 0,
      pending_point_ids: [],
      note_requests: [{ comment_id: 71, page_number: 8, text: 'Belum dikirim.' }],
    }),
    'Masih ada 1 catatan yang belum dikirim ke mahasiswa.',
  );
  assert.equal(
    approveConfirmationReason({
      pending: 3,
      pending_point_ids: [3, 4, 5],
      note_requests: [
        { comment_id: 71, page_number: 8, text: 'Belum dikirim.' },
        { comment_id: 72, page_number: 9, text: 'Juga belum.' },
      ],
    }),
    'Masih ada 3 permintaan belum ditinjau atau ditunda dan 2 catatan yang belum dikirim ke mahasiswa.',
  );
  assert.equal(
    approveConfirmationReason({ pending: 0, pending_point_ids: [], note_requests: [] }),
    'Persetujuan memerlukan konfirmasi.',
  );
  assert.equal(approveConfirmationReason({}), 'Persetujuan memerlukan konfirmasi.');
});

test('approvePayload saat pending 0 dan note_requests terisi menyebut catatan belum dikirim', () => {
  const out = approvePayload({
    review: {
      approval_blocked: false,
      requires_confirmation: true,
      can_approve: false,
      pending: 0,
      pending_point_ids: [],
      note_requests: [{ comment_id: 81, page_number: 3, text: 'Catatan belum dikirim.' }],
    },
    token: 'tok',
  });
  assert.equal(out.ok, false);
  assert.equal(out.reason, 'confirmation_required');
  assert.equal(out.pendingCount, 0);
  assert.match(out.message, /Masih ada 1 catatan yang belum dikirim ke mahasiswa\./);
  assert.doesNotMatch(out.message, /0 poin/);
  assert.doesNotMatch(out.message, /Ada poin belum ditinjau/);
});
