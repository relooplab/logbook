<?php

namespace App\Http\Controllers;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\ReviewDraft;
use App\Models\ReviewDraftVersion;
use App\Services\Logbook\ReviewRoundService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReviewDraftController extends Controller
{
    /**
     * Simpan (upsert) draf keputusan review milik dosen untuk satu entri.
     * CAS memakai draft_version per reviewer + entri + siklus; versi segar
     * dikembalikan untuk penyimpanan berikutnya.
     */
    public function store(Request $request, ReviewRoundService $rounds): JsonResponse
    {
        $request->validate([
            'logbook_entry_id' => ['required', 'integer', 'exists:logbook_entries,id'],
        ]);
        $entry = LogbookEntry::with('mahasiswaTa')->findOrFail($request->integer('logbook_entry_id'));
        $policy = app(\App\Policies\LogbookEntryPolicy::class);
        $user = $request->user();

        // Hanya reviewer entri ini (dosen, terikat program & penerima dari
        // server) yang boleh menyimpan draf; mahasiswa/dosen lain 403.
        if (! $user->isDosen() || ! $policy->isReviewer($user, $entry)) {
            abort(403);
        }
        if (! $entry->mahasiswaTa || ! in_array($entry->mahasiswaTa->status_ta, ['aktif', 'pending_approval'], true)) {
            abort(403, 'Program belum aktif atau ditolak.');
        }

        $validated = $request->validate([
            'feedback_dosen' => ['nullable', 'string', 'max:5000'],
            'review_decision' => ['nullable', 'in:approve,revisi,archive'],
            'archive_reason' => ['nullable', 'string', 'max:5000'],
            'review_token' => ['nullable', 'string', 'max:100'],
            'draft_version' => ['nullable', 'integer', 'min:0'],
            'review_cycle' => ['nullable', 'integer', 'min:1'],
        ]);

        $result = DB::transaction(function () use ($entry, $user, $validated, $rounds) {
            $programId = (int) $entry->mahasiswa_ta_id;
            $ta = MahasiswaTa::whereKey($programId)->lockForUpdate()->first();
            $fresh = LogbookEntry::whereKey($entry->id)->lockForUpdate()->firstOrFail();

            if (! app(\App\Policies\LogbookEntryPolicy::class)->isReviewer($user, $fresh)) {
                abort(403);
            }
            if (! $ta || ! in_array($ta->status_ta, ['aktif', 'pending_approval'], true)) {
                abort(403, 'Program belum aktif atau ditolak.');
            }
            if ((int) $fresh->mahasiswa_ta_id !== $programId) {
                abort(409, 'Relasi program entri berubah.');
            }
            if ($fresh->status !== LogbookEntry::STATUS_SUBMITTED) {
                return ['status' => 409, 'message' => 'Entri sudah diputuskan.'];
            }

            $cycle = $rounds->cycle($fresh);
            $structured = $cycle > 1 || $rounds->hasStructuredState($fresh);
            $providedCycle = array_key_exists('review_cycle', $validated) && $validated['review_cycle'] !== null
                ? (int) $validated['review_cycle'] : null;
            if ($providedCycle !== null && $providedCycle !== $cycle) {
                return ['status' => 409, 'message' => 'Siklus draf sudah berubah. Muat ulang halaman lalu coba lagi.'];
            }
            if ($structured && $providedCycle === null) {
                return ['status' => 409, 'message' => 'review_cycle diperlukan untuk entri ini.'];
            }

            if (! empty($validated['review_token'])
                && ! hash_equals($rounds->token($fresh), (string) $validated['review_token'])) {
                return ['status' => 409, 'message' => 'Keadaan review sudah berubah. Muat ulang halaman lalu coba lagi.'];
            }

            $draft = ReviewDraft::where('logbook_entry_id', $fresh->id)
                ->where('user_id', $user->id)
                ->where('cycle', $cycle)
                ->first();
            $versionRow = ReviewDraftVersion::where('logbook_entry_id', $fresh->id)
                ->where('user_id', $user->id)
                ->where('cycle', $cycle)
                ->lockForUpdate()
                ->first();
            $currentVersion = max((int) ($versionRow?->version ?? 0), (int) ($draft?->version ?? 0));

            $hasVersion = array_key_exists('draft_version', $validated) && $validated['draft_version'] !== null;
            if ($structured && ! $hasVersion) {
                return ['status' => 409, 'message' => 'draft_version diperlukan untuk entri ini.'];
            }
            if ($hasVersion && (int) $validated['draft_version'] !== $currentVersion) {
                return ['status' => 409, 'draft_version' => $currentVersion, 'cycle' => $cycle,
                    'reason' => 'draft_version',
                    'draft' => [
                        'exists' => $draft !== null,
                        'feedback_dosen' => $draft?->feedback_dosen,
                        'archive_reason' => $draft?->archive_reason,
                    ],
                    'message' => 'Draf sudah berubah di tab lain. Muat ulang versi terbaru.'];
            }

            $newVersion = $currentVersion + 1;
            if ($versionRow) {
                $versionRow->update(['version' => $newVersion]);
            } else {
                ReviewDraftVersion::create([
                    'logbook_entry_id' => $fresh->id,
                    'user_id' => $user->id,
                    'cycle' => $cycle,
                    'version' => $newVersion,
                ]);
            }

            if ($draft) {
                $draft->update([
                    'feedback_dosen' => $validated['feedback_dosen'] ?? null,
                    'review_decision' => $validated['review_decision'] ?? null,
                    'archive_reason' => $validated['archive_reason'] ?? null,
                    'version' => $newVersion,
                ]);
            } else {
                $draft = ReviewDraft::create([
                    'logbook_entry_id' => $fresh->id,
                    'user_id' => $user->id,
                    'cycle' => $cycle,
                    'version' => $newVersion,
                    'feedback_dosen' => $validated['feedback_dosen'] ?? null,
                    'review_decision' => $validated['review_decision'] ?? null,
                    'archive_reason' => $validated['archive_reason'] ?? null,
                ]);
            }

            return ['status' => 200, 'draft' => $draft->fresh(), 'draft_version' => $newVersion, 'cycle' => $cycle];
        });

        if ($result['status'] !== 200) {
            return response()->json(array_merge([
                'ok' => false,
                'conflict' => true,
                'message' => $result['message'],
            ], array_filter([
                'draft_version' => $result['draft_version'] ?? null,
                'review_cycle' => $result['cycle'] ?? null,
                'reason' => $result['reason'] ?? null,
                'draft' => $result['draft'] ?? null,
            ], fn ($v) => $v !== null)), 409);
        }

        return response()->json([
            'ok' => true,
            'saved_at' => $result['draft']->updated_at?->toIso8601String(),
            'draft_version' => $result['draft_version'],
            'review_cycle' => $result['cycle'],
        ]);
    }

    /**
     * Buang draf keputusan milik sendiri untuk satu entri pada siklus aktif.
     */
    public function destroy(Request $request, LogbookEntry $entry, ReviewRoundService $rounds): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'draft_version' => ['nullable', 'integer', 'min:0'],
            'review_cycle' => ['nullable', 'integer', 'min:1'],
            'review_token' => ['nullable', 'string', 'max:100'],
        ]);
        $user = $request->user();
        $policy = app(\App\Policies\LogbookEntryPolicy::class);
        if (! $policy->isReviewer($user, $entry)) {
            abort(403);
        }

        $result = DB::transaction(function () use ($entry, $user, $validated, $rounds) {
            $programId = (int) $entry->mahasiswa_ta_id;
            $ta = MahasiswaTa::whereKey($programId)->lockForUpdate()->first();
            $fresh = LogbookEntry::whereKey($entry->id)->lockForUpdate()->firstOrFail();
            if (! app(\App\Policies\LogbookEntryPolicy::class)->isReviewer($user, $fresh)) {
                abort(403);
            }
            if (! $ta || ! in_array($ta->status_ta, ['aktif', 'pending_approval'], true)) {
                abort(403, 'Program belum aktif atau ditolak.');
            }

            $cycle = $rounds->cycle($fresh);
            $structured = $cycle > 1 || $rounds->hasStructuredState($fresh);
            $providedCycle = array_key_exists('review_cycle', $validated) && $validated['review_cycle'] !== null
                ? (int) $validated['review_cycle'] : null;
            if ($providedCycle !== null && $providedCycle !== $cycle) {
                return ['status' => 409, 'message' => 'Siklus draf sudah berubah. Muat ulang halaman lalu coba lagi.'];
            }
            if ($structured && $providedCycle === null) {
                return ['status' => 409, 'message' => 'review_cycle diperlukan untuk entri ini.'];
            }
            if (! empty($validated['review_token'])
                && ! hash_equals($rounds->token($fresh), (string) $validated['review_token'])) {
                return ['status' => 409, 'message' => 'Keadaan review sudah berubah. Muat ulang halaman lalu coba lagi.'];
            }

            $draft = ReviewDraft::where('logbook_entry_id', $fresh->id)
                ->where('user_id', $user->id)
                ->where('cycle', $cycle)
                ->first();
            $versionRow = ReviewDraftVersion::where('logbook_entry_id', $fresh->id)
                ->where('user_id', $user->id)
                ->where('cycle', $cycle)
                ->lockForUpdate()
                ->first();
            $currentVersion = max((int) ($versionRow?->version ?? 0), (int) ($draft?->version ?? 0));

            $hasVersion = array_key_exists('draft_version', $validated) && $validated['draft_version'] !== null;
            if ($structured && ! $hasVersion) {
                return ['status' => 409, 'message' => 'draft_version diperlukan untuk entri ini.'];
            }
            if ($hasVersion && (int) $validated['draft_version'] !== $currentVersion) {
                return ['status' => 409, 'draft_version' => $currentVersion, 'cycle' => $cycle,
                    'reason' => 'draft_version',
                    'draft' => [
                        'exists' => $draft !== null,
                        'feedback_dosen' => $draft?->feedback_dosen,
                        'archive_reason' => $draft?->archive_reason,
                    ],
                    'message' => 'Draf sudah berubah di tab lain. Muat ulang versi terbaru.'];
            }
            if (! $draft) {
                return ['status' => 404, 'message' => 'Draf tidak ditemukan.'];
            }

            $newVersion = $currentVersion + 1;
            if ($versionRow) {
                $versionRow->update(['version' => $newVersion]);
            } else {
                ReviewDraftVersion::create([
                    'logbook_entry_id' => $fresh->id,
                    'user_id' => $user->id,
                    'cycle' => $cycle,
                    'version' => $newVersion,
                ]);
            }
            $draft->delete();

            return ['status' => 200, 'draft_version' => $newVersion, 'cycle' => $cycle];
        });

        if ($result['status'] === 409) {
            return response()->json(array_merge([
                'ok' => false,
                'conflict' => true,
                'message' => $result['message'],
            ], array_filter([
                'draft_version' => $result['draft_version'] ?? null,
                'review_cycle' => $result['cycle'] ?? null,
                'reason' => $result['reason'] ?? null,
                'draft' => $result['draft'] ?? null,
            ], fn ($v) => $v !== null)), 409);
        }
        if ($result['status'] === 404) {
            abort(404);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'draft_version' => $result['draft_version'],
                'review_cycle' => $result['cycle'],
            ]);
        }

        return back()->with('success', 'Draf keputusan dibuang.');
    }
}
