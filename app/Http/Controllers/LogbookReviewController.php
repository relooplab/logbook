<?php

namespace App\Http\Controllers;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewAssessment;
use App\Models\MahasiswaTa;
use App\Policies\LogbookEntryPolicy;
use App\Services\Logbook\LogbookConflictException;
use App\Services\Logbook\ReviewRoundService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Endpoint proyeksi review (kedua peran) dan penilaian internal per reviewer.
 */
class LogbookReviewController extends Controller
{
    public function __construct(private ReviewRoundService $rounds)
    {
    }

    /** GET /logbook/{logbook}/review-data — proyeksi domain aman per peran. */
    public function data(Request $request, LogbookEntry $logbook): JsonResponse
    {
        $this->authorize('view', $logbook);
        $filter = $request->query('filter');
        $payload = $this->rounds->projection($logbook, $request->user(), is_string($filter) ? $filter : null);

        return response()->json($payload);
    }

    /** POST /logbook/{logbook}/review-assessments — simpan penilaian per poin. */
    public function storeAssessment(Request $request, LogbookEntry $logbook): JsonResponse
    {
        return $this->mutateAssessment($request, $logbook, [
            'decision' => ['required', 'in:'.implode(',', LogbookReviewAssessment::DECISIONS)],
            'note' => ['nullable', 'string', 'max:2000'],
            'point_id' => ['nullable', 'integer', 'min:1'],
            'review_request_id' => ['nullable', 'integer', 'min:1'],
            'source_comment_id' => ['nullable', 'integer', 'min:1'],
            'review_token' => ['required', 'string', 'max:100'],
        ], function (LogbookEntry $entry, $user, array $validated): array {
            $payload = $this->rounds->saveAssessment($entry, $user, $validated);
            $fresh = $entry->fresh();

            return [
                'ok' => true,
                'entry_id' => $entry->id,
                'assessment' => $payload,
                'review_token' => $this->rounds->token($fresh),
                'review_state_version' => (int) ($fresh->review_state_version ?? 1),
            ];
        });
    }

    /** DELETE /logbook/{logbook}/review-assessments — urungkan penilaian sendiri. */
    public function destroyAssessment(Request $request, LogbookEntry $logbook): JsonResponse
    {
        return $this->mutateAssessment($request, $logbook, [
            'point_id' => ['required', 'integer', 'min:1'],
            'review_token' => ['required', 'string', 'max:100'],
        ], function (LogbookEntry $entry, $user, array $validated): array {
            $deleted = LogbookReviewAssessment::where('logbook_entry_id', $entry->id)
                ->where('cycle', $this->rounds->cycle($entry))
                ->where('point_id', (int) $validated['point_id'])
                ->where('reviewer_id', $user->id)
                ->delete();
            if ($deleted > 0) {
                $entry->review_state_version = ((int) ($entry->review_state_version ?? 1)) + 1;
                $entry->save();
            }
            $fresh = $entry->fresh();

            return [
                'ok' => true,
                'entry_id' => $entry->id,
                'assessment' => null,
                'point_id' => (int) $validated['point_id'],
                'review_token' => $this->rounds->token($fresh),
                'review_state_version' => (int) ($fresh->review_state_version ?? 1),
            ];
        });
    }

    /**
     * Bagian bersama store/destroy: izin 403 -> status & token 409 ->
     * validasi 422, dengan kunci program lalu entri di dalam transaksi.
     */
    private function mutateAssessment(Request $request, LogbookEntry $logbook, array $rules, callable $action): JsonResponse
    {
        $user = $request->user();
        $policy = app(LogbookEntryPolicy::class);
        // Otorisasi lebih dahulu (403), baru versi (409), lalu validasi (422).
        abort_unless($user->isDosen() && $policy->isReviewer($user, $logbook), 403, 'Hanya reviewer entri ini yang dapat menilai poin.');

        try {
            $result = DB::transaction(function () use ($logbook, $user, $request, $rules, $action) {
                $programId = (int) $logbook->mahasiswa_ta_id;
                $ta = MahasiswaTa::whereKey($programId)->lockForUpdate()->first();
                $entry = LogbookEntry::whereKey($logbook->id)->lockForUpdate()->firstOrFail();
                if ((int) $entry->mahasiswa_ta_id !== $programId) {
                    throw new LogbookConflictException('Relasi program entri berubah. Muat ulang halaman lalu coba lagi.');
                }
                $entry->setRelation('mahasiswaTa', $ta);
                $entry->loadMissing('parentEntry');

                abort_unless($ta && in_array($ta->status_ta, [MahasiswaTa::STATUS_AKTIF, MahasiswaTa::STATUS_PENDING_APPROVAL], true), 403, 'Program belum aktif atau ditolak.');
                abort_unless(app(LogbookEntryPolicy::class)->isReviewer($user, $entry), 403);

                if ($entry->status !== LogbookEntry::STATUS_SUBMITTED) {
                    throw new LogbookConflictException('Entri sudah tidak menunggu review.');
                }

                // Endpoint penilaian selalu wajib versi sah (missing/null/kosong ditolak).
                $token = $request->input('review_token');
                if (! is_string($token) || $token === '' || ! hash_equals($this->rounds->token($entry), $token)) {
                    throw new LogbookConflictException('Keadaan review sudah berubah. Muat ulang halaman lalu coba lagi.');
                }

                $validated = \Illuminate\Support\Facades\Validator::make($request->all(), $rules)->validate();

                return $action($entry, $user, $validated);
            });
        } catch (LogbookConflictException $e) {
            $fresh = $logbook->fresh() ?? $logbook;

            return response()->json([
                'ok' => false,
                'conflict' => true,
                'message' => $e->getMessage(),
                'entry_id' => $fresh->id,
                'status' => $fresh->status,
                'review_token' => $this->rounds->token($fresh),
                'review_state_version' => (int) ($fresh->review_state_version ?? 1),
            ], 409);
        }

        return response()->json($result, 200);
    }
}
