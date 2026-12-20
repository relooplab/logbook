<?php

namespace App\Http\Controllers;

use App\Models\LogbookEntry;
use App\Models\ReviewDraft;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReviewDraftController extends Controller
{
    /**
     * Simpan (upsert) draf keputusan review milik dosen untuk satu entri.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'logbook_entry_id' => ['required', 'integer', 'exists:logbook_entries,id'],
            'feedback_dosen' => ['nullable', 'string', 'max:5000'],
            'review_decision' => ['nullable', 'in:approve,revisi,archive'],
            'archive_reason' => ['nullable', 'string', 'max:5000'],
            'review_token' => ['nullable', 'string', 'max:100'],
        ]);

        $entry = LogbookEntry::with('mahasiswaTa')->findOrFail($validated['logbook_entry_id']);
        $policy = app(\App\Policies\LogbookEntryPolicy::class);
        $user = $request->user();

        // Hanya reviewer entri ini (dosen, terikat program & penerima dari
        // server) yang boleh menyimpan draf; mahasiswa/dosen lain 403.
        if (! $user->isDosen() || ! $policy->isReviewer($user, $entry)) {
            abort(403);
        }
        $ta = $entry->mahasiswaTa;
        if (! $ta || ! in_array($ta->status_ta, ['aktif', 'pending_approval'], true)) {
            abort(403, 'Program belum aktif atau ditolak.');
        }

        // Draf hanya relevan selama entri menunggu review.
        if ($entry->status !== LogbookEntry::STATUS_SUBMITTED) {
            return response()->json(['message' => 'Entri sudah diputuskan.'], 409);
        }
        if (! empty($validated['review_token'])
            && ! hash_equals(app(\App\Services\Logbook\ReviewRoundService::class)->token($entry), $validated['review_token'])) {
            return response()->json([
                'ok' => false,
                'conflict' => true,
                'message' => 'Keadaan review sudah berubah. Muat ulang halaman lalu coba lagi.',
                'review_token' => app(\App\Services\Logbook\ReviewRoundService::class)->token($entry),
            ], 409);
        }

        $draft = ReviewDraft::updateOrCreate(
            ['logbook_entry_id' => $entry->id, 'user_id' => $request->user()->id],
            [
                'feedback_dosen' => $validated['feedback_dosen'] ?? null,
                'review_decision' => $validated['review_decision'] ?? null,
                'archive_reason' => $validated['archive_reason'] ?? null,
            ]
        );

        return response()->json([
            'ok' => true,
            'saved_at' => $draft->updated_at?->toIso8601String(),
        ]);
    }

    /**
     * Buang draf keputusan milik sendiri untuk satu entri.
     */
    public function destroy(Request $request, LogbookEntry $entry): JsonResponse|RedirectResponse
    {
        if (! $request->user()->can('review', $entry) && ! $request->user()->can('isReviewer', $entry)) {
            abort(403);
        }

        $deleted = ReviewDraft::where('logbook_entry_id', $entry->id)
            ->where('user_id', $request->user()->id)
            ->delete();

        if (! $deleted) {
            abort(404);
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('success', 'Draf keputusan dibuang.');
    }
}
