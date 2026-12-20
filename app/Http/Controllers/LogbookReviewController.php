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
        $user = $request->user();
        $policy = app(LogbookEntryPolicy::class);
        abort_unless($user->isDosen() && $policy->isReviewer($user, $logbook), 403, 'Hanya reviewer entri ini yang dapat menilai poin.');

        $validated = $request->validate([
            'decision' => ['required', 'in:'.implode(',', LogbookReviewAssessment::DECISIONS)],
            'note' => ['nullable', 'string', 'max:2000'],
            'point_id' => ['nullable', 'integer', 'min:1'],
            'review_request_id' => ['nullable', 'integer', 'min:1'],
            'source_comment_id' => ['nullable', 'integer', 'min:1'],
            'review_token' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $result = DB::transaction(function () use ($logbook, $user, $validated, $request) {
                $preview = LogbookEntry::findOrFail($logbook->id);
                $ta = MahasiswaTa::whereKey($preview->mahasiswa_ta_id)->lockForUpdate()->first();
                $entry = LogbookEntry::whereKey($preview->id)->lockForUpdate()->firstOrFail();
                $entry->setRelation('mahasiswaTa', $ta);
                $entry->loadMissing('parentEntry');

                abort_unless($ta && in_array($ta->status_ta, [MahasiswaTa::STATUS_AKTIF, MahasiswaTa::STATUS_PENDING_APPROVAL], true), 403, 'Program belum aktif atau ditolak.');
                abort_unless(app(LogbookEntryPolicy::class)->isReviewer($user, $entry), 403);

                if ($entry->status !== LogbookEntry::STATUS_SUBMITTED) {
                    throw new LogbookConflictException('Entri sudah tidak menunggu review.');
                }
                $token = $validated['review_token'] ?? null;
                if (is_string($token) && $token !== '' && ! hash_equals($this->rounds->token($entry), $token)) {
                    throw new LogbookConflictException('Keadaan review sudah berubah. Muat ulang halaman lalu coba lagi.');
                }

                $payload = $this->rounds->saveAssessment($entry, $user, $validated);
                $fresh = $entry->fresh();

                return [
                    'payload' => $payload,
                    'review_token' => $this->rounds->token($fresh),
                    'review_state_version' => (int) ($fresh->review_state_version ?? 1),
                ];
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

        return response()->json(array_merge([
            'ok' => true,
            'entry_id' => $logbook->id,
            'assessment' => $result['payload'],
            'review_token' => $result['review_token'],
            'review_state_version' => $result['review_state_version'],
        ]), 200);
    }
}
