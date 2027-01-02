<?php

namespace App\Http\Controllers;

use App\Events\EntryStatusChanged;
use App\Models\FeedbackTemplate;
use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\ReviewDraft;
use App\Models\ReviewDraftOperation;
use App\Services\AchievementService;
use App\Services\Logbook\LogbookConflictException;
use App\Services\Logbook\OperationFingerprint;
use App\Services\Logbook\ReviewRoundService;
use App\Support\Logbook\FeedbackSourceCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class QuickReviewController extends Controller
{
    /**
     * Quick review: tampilkan entry antrean berikutnya + tombol Approve & Next.
     */
    public function index(Request $request): View
    {
        // Ambil ID saja untuk navigasi; detail hanya dimuat untuk item aktif.
        $queueIds = $this->reviewQueue($request)->pluck('id');
        $queueCount = $queueIds->count();
        $selectedId = $request->query('item');
        if ($selectedId !== null) {
            abort_unless(ctype_digit((string) $selectedId) && $queueIds->contains((int) $selectedId), 404);
        }
        $queueIndex = $selectedId === null ? 0 : $queueIds->search((int) $selectedId);
        $entryId = $queueIds->get($queueIndex);
        $entry = $entryId ? LogbookEntry::with(['mahasiswaTa.mahasiswa', 'mahasiswaTa.pembimbing1', 'dosen', 'comments', 'parentEntry', 'revisionChildren'])
            ->findOrFail($entryId) : null;

        if ($entry) {
            $this->authorize('review', $entry);

            $visibleAncestors = $entry->visibleAncestorChain($request->user());
            if ($entry->parentEntry && (int) ($visibleAncestors[0]->id ?? 0) !== (int) $entry->parentEntry->id) {
                $entry->setRelation('parentEntry', null);
            }
            if ($visibleAncestors !== []) {
                $visibleAncestors[0]->loadMissing('comments');
            }

            if ($request->user()->isDosen() && ! $request->user()->isAdmin()) {
                $visibleChildren = $entry->revisionChildren
                    ->reject(fn (LogbookEntry $child) => $child->isUnsentDraft())
                    ->values();
                $entry->setRelation('revisionChildren', $visibleChildren);
                $entry->setAttribute('revision_children_exists', $visibleChildren->isNotEmpty());
            }
        }

        $templates = $entry ? FeedbackTemplate::where('user_id', $request->user()->id)->get() : collect();
        $lastFeedback = $entry ? $this->lastFeedbackForStudent($entry) : null;

        // Draft dari viewer PDF hanya berlaku untuk entri tempat komentar dibuat.
        $feedbackDraft = $request->session()->get('feedback_draft_entry_id') === $entryId
            ? $request->session()->pull('feedback_draft') : null;
        if ($feedbackDraft !== null) {
            $request->session()->forget('feedback_draft_entry_id');
        }

        $previousId = $queueIndex > 0 ? $queueIds->get($queueIndex - 1) : null;
        $nextId = $queueIds->get($queueIndex + 1);

        // Pratinjau kartu "Berikutnya dalam antrean" (tanpa otorisasi tampilan
        // penuh — tautannya tetap dijaga antrean saat dibuka).
        $nextEntry = $nextId ? LogbookEntry::with(['mahasiswaTa.mahasiswa'])
            ->find($nextId) : null;

        // Draf keputusan milik reviewer untuk entri aktif + peta draf antrean
        // (indikator chip tanpa N+1).
        $reviewDraft = $entry ? ReviewDraft::where('logbook_entry_id', $entry->id)
            ->where('user_id', $request->user()->id)
            ->where('cycle', app(\App\Services\Logbook\ReviewRoundService::class)->cycle($entry))
            ->first() : null;
        $draftEntryIds = collect();
        if ($queueIds->isNotEmpty()) {
            $draftEntryIds = ReviewDraft::where('user_id', $request->user()->id)
                ->whereIn('logbook_entry_id', $queueIds->all())
                ->with('entry:id,review_cycle')
                ->get()
                ->filter(fn ($d) => (int) $d->cycle === max(1, (int) ($d->entry?->review_cycle ?? 1)))
                ->pluck('logbook_entry_id')->unique()->values();
        }

        $reviewWorkspace = null;
        if ($entry) {
            $reviewWorkspace = app(\App\Support\Logbook\ReviewWorkspacePresenter::class)->config($entry, $request->user(), 'quick', [
                'queueIndex' => (int) $queueIndex,
                'queueCount' => (int) $queueCount,
                'previousUrl' => $previousId ? route('quick-review.index', ['item' => $previousId]) : null,
                'nextUrl' => $nextId ? route('quick-review.index', ['item' => $nextId]) : null,
                'nextId' => $nextId ? (int) $nextId : null,
                'itemUrl' => route('quick-review.index', ['item' => $entry->id]),
                'finishUrl' => route('quick-review.index'),
            ]);
        }

        $reviewSummary = [];
        $reviewMatrix = null;
        $reviewIsReviewer = false;
        $reviewToken = null;
        if ($entry) {
            $projection = $reviewWorkspace['projection'] ?? app(\App\Services\Logbook\ReviewRoundService::class)
                ->projection($entry, $request->user());
            $reviewSummary = $projection['summary'] ?? [];
            $reviewMatrix = $projection['review'] ?? null;
            $reviewIsReviewer = $request->user()->can('review', $entry);
            // Token terkini hanya untuk halaman reviewer entri submitted.
            if ($reviewIsReviewer) {
                $reviewToken = app(\App\Services\Logbook\ReviewRoundService::class)->token($entry);
            }
        }

        return view('logbook.quick-review', compact('entry', 'templates', 'lastFeedback', 'feedbackDraft', 'reviewDraft', 'draftEntryIds', 'queueCount', 'queueIndex', 'previousId', 'nextId', 'nextEntry', 'reviewWorkspace', 'reviewSummary', 'reviewMatrix', 'reviewIsReviewer', 'reviewToken'));
    }

    /**
     * Halaman keputusan basi (entri sudah diputuskan sejawat selagi
     * antrean terbuka): kembali ke antrean dengan pesan ramah.
     */
    private function staleNextRedirect(Request $request, LogbookEntry $logbook): ?RedirectResponse
    {
        if ($logbook->status === LogbookEntry::STATUS_SUBMITTED) {
            return null;
        }

        return redirect()->route('quick-review.index')
            ->with('error', 'Entri ini sudah diputuskan ('.$logbook->statusLabel().'). Keputusan Anda tidak terkirim — lanjut ke antrean.');
    }

    private function quickDecisionResponse(Request $request, array $outcome, ?int $nextId, string $success): RedirectResponse|JsonResponse
    {
        $result = $outcome['result'];
        $payload = $outcome['payload'];

        if ($result === \App\Services\Logbook\ReviewDecisionService::RESULT_OK) {
            if ($request->expectsJson()) {
                // URL item berikutnya dihitung server setelah sukses; klien
                // memakainya untuk pindah otomatis. Respons redirect lama utuh.
                return response()->json(array_merge($payload, [
                    'next' => $nextId ? [
                        'id' => (int) $nextId,
                        'url' => route('quick-review.index', ['item' => $nextId]),
                    ] : null,
                ]), 200);
            }
            $params = $nextId ? ['item' => $nextId] : [];

            return redirect()->route('quick-review.index', $params)->with('success', $success);
        }
        if ($result === \App\Services\Logbook\ReviewDecisionService::RESULT_FORBIDDEN) {
            abort(403, $outcome['message']);
        }
        if ($request->expectsJson()) {
            return response()->json(array_merge($payload, [
                'error' => $result,
                'conflict' => true,
                'message' => $outcome['message'],
            ]), $outcome['http_status']);
        }
        if ($result === \App\Services\Logbook\ReviewDecisionService::RESULT_REPLAY) {
            abort(403, $outcome['message']);
        }
        if ($result === \App\Services\Logbook\ReviewDecisionService::RESULT_STALE) {
            return redirect()->route('quick-review.index')
                ->with('error', 'Entri ini sudah diputuskan. Keputusan Anda tidak terkirim — lanjut ke antrean.');
        }

        // blocked / confirmation_required / conflict: jangan maju, tetap di item ini.
        return redirect()->route('quick-review.index', ['item' => $outcome['entry']->id])
            ->with('error', $outcome['message'])
            ->with('review_conflict', $payload);
    }

    /**
     * Approve & next: setujui entry lalu redirect ke antrean berikutnya.
     */
    public function approveNext(Request $request, LogbookEntry $logbook, \App\Services\Logbook\ReviewDecisionService $decisions): RedirectResponse|JsonResponse
    {
        $this->authorize('view', $logbook);

        $validated = $request->validate([
            'feedback_dosen' => ['nullable', 'string', 'max:5000'],
            'review_token' => ['nullable', 'string', 'max:100'],
            'confirm_unreviewed' => ['nullable'],
        ]);

        $outcome = $decisions->approve($logbook, $request->user(), $validated);
        $nextId = null;
        if ($outcome['result'] === \App\Services\Logbook\ReviewDecisionService::RESULT_OK) {
            $nextId = $this->nextQueueItem($request, $outcome['entry'])['item'] ?? null;
        }

        return $this->quickDecisionResponse($request, $outcome, $nextId, 'Entri disetujui. Lanjut ke berikutnya.');
    }

    /**
     * Revisi & next: simpan feedback (dengan template/build dari komentar) lalu next.
     */
    public function revisiNext(Request $request, LogbookEntry $logbook, \App\Services\Logbook\ReviewDecisionService $decisions): RedirectResponse|JsonResponse
    {
        $this->authorize('view', $logbook);

        $validated = $request->validate([
            'feedback_dosen' => ['nullable', 'string', 'max:5000'],
            'review_token' => ['nullable', 'string', 'max:100'],
        ]);

        $outcome = $decisions->requestRevisi($logbook, $request->user(), $validated);
        $nextId = null;
        if ($outcome['result'] === \App\Services\Logbook\ReviewDecisionService::RESULT_OK) {
            $nextId = $this->nextQueueItem($request, $outcome['entry'])['item'] ?? null;
        }

        return $this->quickDecisionResponse($request, $outcome, $nextId, 'Entri dikembalikan untuk revisi. Lanjut ke berikutnya.');
    }

    public function archiveNext(Request $request, LogbookEntry $logbook, \App\Services\Logbook\ReviewDecisionService $decisions): RedirectResponse|JsonResponse
    {
        $this->authorize('view', $logbook);

        $validated = $request->validate([
            'archive_reason' => ['nullable', 'string', 'max:5000'],
            'review_token' => ['nullable', 'string', 'max:100'],
        ]);

        $outcome = $decisions->archive($logbook, $request->user(), $validated['archive_reason'] ?? null, [], $validated);
        $nextId = null;
        if ($outcome['result'] === \App\Services\Logbook\ReviewDecisionService::RESULT_OK) {
            $nextId = $this->nextQueueItem($request, $outcome['entry'])['item'] ?? null;
        }

        return $this->quickDecisionResponse($request, $outcome, $nextId, 'Entri diarsipkan. Lanjut ke berikutnya.');
    }

    /**
     * Simpan template feedback (snippet).
     */
    public function storeTemplate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:100'],
            'body' => ['required', 'string'],
        ]);

        $tpl = FeedbackTemplate::create([
            'user_id' => $request->user()->id,
            'title' => $validated['title'] ?: null,
            'body' => $validated['body'],
        ]);

        return response()->json($tpl, 201);
    }

    public function destroyTemplate(Request $request, FeedbackTemplate $template): JsonResponse
    {
        if ($template->user_id !== $request->user()->id && ! $request->user()->isAdmin()) {
            abort(403);
        }
        $template->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * Katalog sumber umpan balik untuk pemilih checkbox: catatan dosen
     * reviewer sendiri (selesai maupun belum) dan tanggapan dosen pada
     * catatan mahasiswa, beserta konteks catatan mahasiswa (tanpa memasukkan
     * otomatis). Milik dosen lain tidak pernah dikembalikan.
     */
    public function feedbackSources(Request $request, LogbookEntry $logbook, FeedbackSourceCatalog $catalog): JsonResponse
    {
        $this->authorize('review', $logbook);

        $fresh = $logbook->fresh() ?? $logbook;
        $fresh->loadMissing(['mahasiswaTa.mahasiswa', 'parentEntry']);
        $data = $catalog->catalog($fresh, $request->user());

        return response()->json([
            'ok' => true,
            'sources' => $data['sources'],
            'student_notes' => $data['student_notes'],
            'guidance' => $data['guidance'],
            'draft' => $catalog->draftSnapshot($fresh, $request->user()),
        ]);
    }

    /**
     * Tambahkan hanya sumber terpilih ke draf keputusan reviewer (draf
     * privat, bukan kirim/keputusan). Teks manual yang sudah ada dipertahankan;
     * ID palsu/usang/milik dosen lain/lintas entri ditolak 422 oleh server.
     */
    public function feedbackDraft(Request $request, LogbookEntry $logbook, ReviewRoundService $rounds, FeedbackSourceCatalog $catalog): JsonResponse
    {
        $user = $request->user();
        if (! $user->isDosen() || ! app(\App\Policies\LogbookEntryPolicy::class)->isReviewer($user, $logbook)) {
            abort(403);
        }

        $validated = $request->validate([
            'source_ids' => ['required', 'array', 'min:1', 'max:100'],
            'source_ids.*' => ['required', 'string', 'max:120'],
            'operation_id' => ['nullable', 'string', 'max:100', 'not_in:0'],
        ]);
        $opId = filled($validated['operation_id'] ?? null) ? trim((string) $validated['operation_id']) : null;
        if ($opId === '') {
            $opId = null;
        }

        $uniqueAttempts = 0;
        try {
            while (true) {
                try {
                    $result = DB::transaction(function () use ($logbook, $user, $validated, $rounds, $catalog, $opId) {
                        $programId = (int) $logbook->mahasiswa_ta_id;
                        $ta = MahasiswaTa::whereKey($programId)->lockForUpdate()->first();
                        $fresh = LogbookEntry::whereKey($logbook->id)->lockForUpdate()->firstOrFail();
                        // Permintaan per entri sudah diserialkan lock program & entri; query versi
                        // sengaja tanpa lockForUpdate agar baris baru tidak memicu gap lock. Jangan
                        // menambah SELECT tanpa lock sebelum kedua lock di atas (snapshot REPEATABLE
                        // READ harus terbentuk sesudahnya).

                        if (! app(\App\Policies\LogbookEntryPolicy::class)->isReviewer($user, $fresh)) {
                            abort(403);
                        }
                        if (! $ta || ! in_array($ta->status_ta, ['aktif', 'pending_approval'], true)) {
                            abort(403, 'Program belum aktif atau ditolak.');
                        }
                        if ($fresh->status !== LogbookEntry::STATUS_SUBMITTED) {
                            throw new LogbookConflictException('Entri sudah diputuskan.');
                        }

                        $cycle = $rounds->cycle($fresh);
                        $fingerprintIds = array_values(array_unique(array_map('strval', $validated['source_ids'])));
                        sort($fingerprintIds, SORT_STRING);
                        $fingerprint = OperationFingerprint::hash([
                            'action' => OperationFingerprint::ACTION_FEEDBACK_DRAFT_APPEND,
                            'entry_id' => (int) $fresh->id,
                            'cycle' => $cycle,
                            'source_ids' => $fingerprintIds,
                        ]);

                        if ($opId !== null) {
                            $operation = ReviewDraftOperation::where('user_id', $user->id)
                                ->where('operation_id', $opId)
                                ->first();
                            if ($operation) {
                                if (! hash_equals((string) $operation->fingerprint, $fingerprint)) {
                                    if ((int) $operation->logbook_entry_id === (int) $fresh->id
                                        && (int) $operation->cycle < $cycle) {
                                        throw new LogbookConflictException('Penambahan ini milik siklus review sebelumnya. Pilih ulang catatan bila masih diperlukan.');
                                    }
                                    throw new LogbookConflictException('operation_id sudah dipakai untuk operasi lain.');
                                }
                                $replayDraft = ReviewDraft::where('logbook_entry_id', $fresh->id)
                                    ->where('user_id', $user->id)
                                    ->where('cycle', $cycle)
                                    ->first();
                                $replayVersion = \App\Models\ReviewDraftVersion::where('logbook_entry_id', $fresh->id)
                                    ->where('user_id', $user->id)
                                    ->where('cycle', $cycle)
                                    ->first();
                                $replayVersionNumber = max(
                                    (int) ($replayVersion?->version ?? 0),
                                    (int) ($replayDraft?->version ?? 0)
                                );
                                $currentDraftText = (string) ($replayDraft?->feedback_dosen ?? '');

                                return [
                                    'appended' => (string) $operation->appended,
                                    'feedback_dosen' => $currentDraftText,
                                    'draft_version' => $replayVersionNumber,
                                    'archive_reason' => $replayDraft?->archive_reason,
                                    'review_cycle' => $cycle,
                                    'saved_at' => $replayDraft?->updated_at?->toIso8601String(),
                                    'reused' => true,
                                    'block_present' => $this->draftContainsAppendedBlock($currentDraftText, (string) $operation->appended),
                                ];
                            }
                        }

                        $fresh->setRelation('mahasiswaTa', $ta);
                        $fresh->loadMissing('parentEntry');

                        $available = $catalog->catalog($fresh, $user);
                        $selected = $catalog->selected($available['sources'], $validated['source_ids']);
                        $composed = $catalog->compose($selected);

                        $draft = ReviewDraft::where('logbook_entry_id', $fresh->id)
                            ->where('user_id', $user->id)
                            ->where('cycle', $cycle)
                            ->first();
                        $versionRow = \App\Models\ReviewDraftVersion::where('logbook_entry_id', $fresh->id)
                            ->where('user_id', $user->id)
                            ->where('cycle', $cycle)
                            ->first();
                        $currentVersion = max((int) ($versionRow?->version ?? 0), (int) ($draft?->version ?? 0));
                        $newVersion = $currentVersion + 1;
                        if ($versionRow) {
                            $versionRow->update(['version' => $newVersion]);
                        } else {
                            \App\Models\ReviewDraftVersion::create([
                                'logbook_entry_id' => $fresh->id,
                                'user_id' => $user->id,
                                'cycle' => $cycle,
                                'version' => $newVersion,
                            ]);
                        }

                        $existing = (string) ($draft?->feedback_dosen ?? '');
                        $kept = rtrim($existing);
                        $nextText = $kept === '' ? $composed : $kept."\n\n".$composed;

                        if ($draft) {
                            $draft->update([
                                'feedback_dosen' => $nextText,
                                'version' => $newVersion,
                            ]);
                        } else {
                            $draft = ReviewDraft::create([
                                'logbook_entry_id' => $fresh->id,
                                'user_id' => $user->id,
                                'cycle' => $cycle,
                                'version' => $newVersion,
                                'feedback_dosen' => $nextText,
                                'review_decision' => null,
                                'archive_reason' => null,
                            ]);
                        }

                        if ($opId !== null) {
                            ReviewDraftOperation::create([
                                'logbook_entry_id' => $fresh->id,
                                'user_id' => $user->id,
                                'cycle' => $cycle,
                                'operation_id' => $opId,
                                'fingerprint' => $fingerprint,
                                'appended' => $composed,
                            ]);
                        }

                        $result = [
                            'appended' => $composed,
                            'feedback_dosen' => $nextText,
                            'draft_version' => $newVersion,
                            'archive_reason' => $draft->archive_reason,
                            'review_cycle' => $cycle,
                            'saved_at' => $draft->fresh()?->updated_at?->toIso8601String(),
                        ];
                        if ($opId !== null) {
                            $result['reused'] = false;
                        }

                        return $result;
                    }, 3);
                    break;
                } catch (UniqueConstraintViolationException $e) {
                    $uniqueAttempts++;
                    if ($uniqueAttempts >= 2) {
                        throw $e;
                    }
                    // Ulangi seluruh transaksi sekali: pemenang mungkin sudah commit sehingga
                    // percobaan berikutnya menjadi replay 200 atau 409 konflik biasa.
                }
            }
        } catch (LogbookConflictException $e) {
            $fresh = $logbook->fresh() ?? $logbook;

            return response()->json([
                'ok' => false,
                'conflict' => true,
                'message' => $e->getMessage(),
                'entry_id' => $fresh->id,
                'draft_version' => $catalog->draftSnapshot($fresh, $user)['draft_version'],
                'review_cycle' => $rounds->cycle($fresh),
            ], 409);
        } catch (UniqueConstraintViolationException $e) {
            $fresh = $logbook->fresh() ?? $logbook;

            return response()->json([
                'ok' => false,
                'conflict' => true,
                'message' => 'Permintaan yang sama sedang diproses. Coba lagi.',
                'entry_id' => $fresh->id,
                'draft_version' => $catalog->draftSnapshot($fresh, $user)['draft_version'],
                'review_cycle' => $rounds->cycle($fresh),
                'retryable' => true,
            ], 409);
        }

        return response()->json(array_merge(['ok' => true], $result));
    }

    /** Apakah baris-baris blok operasi masih utuh berurutan & bersambung di draf. */
    private function draftContainsAppendedBlock(string $draft, string $appended): bool
    {
        $lines = static function (string $text): array {
            $text = str_replace(["\r\n", "\r"], "\n", $text);
            $normalized = [];
            foreach (explode("\n", $text) as $line) {
                $line = str_replace("\u{00A0}", ' ', $line);
                $line = preg_replace('/\s+/u', ' ', $line) ?? $line;
                $line = trim($line);
                $line = preg_replace('/^\d+\.\s+/u', '', $line) ?? $line;
                $line = trim($line);
                if ($line !== '') {
                    $normalized[] = $line;
                }
            }

            return $normalized;
        };
        $needle = $lines($appended);
        if ($needle === []) {
            return false;
        }
        $haystack = $lines($draft);
        $needed = count($needle);
        $total = count($haystack);
        for ($start = 0; $start <= $total - $needed; $start++) {
            $matches = true;
            for ($offset = 0; $offset < $needed; $offset++) {
                if ($haystack[$start + $offset] !== $needle[$offset]) {
                    $matches = false;
                    break;
                }
            }
            if ($matches) {
                return true;
            }
        }

        return false;
    }

    /**
     * Kontrak lama: compile feedback otomatis dari anotasi PDF milik reviewer
     * yang login (bukan anotasi mahasiswa/dosen lain), kini termasuk catatan
     * berstatus selesai, tangent dosen pada catatan mahasiswa, serta balasan
     * per baris — disimpan ke session untuk halaman Quick Review lama.
     */
    public function buildFeedbackFromComments(Request $request, LogbookEntry $logbook, FeedbackSourceCatalog $catalog): JsonResponse
    {
        $this->authorize('review', $logbook);

        $fresh = $logbook->fresh() ?? $logbook;
        $fresh->loadMissing(['mahasiswaTa.mahasiswa', 'parentEntry']);
        $feedback = $catalog->composeAll($fresh, $request->user());

        if ($feedback === '') {
            return response()->json(['feedback' => '']);
        }

        // Simpan ke session untuk dipakai di quick review (kontrak lama).
        $request->session()->put('feedback_draft', $feedback);
        $request->session()->put('feedback_draft_entry_id', $logbook->id);

        return response()->json(['feedback' => $feedback]);
    }

    private function lastFeedbackForStudent(LogbookEntry $entry): ?string
    {
        $taId = $entry->mahasiswa_ta_id;

        return LogbookEntry::where('mahasiswa_ta_id', $taId)
            ->whereNotNull('feedback_dosen')
            ->excludeUnsentDrafts()
            ->orderByDesc('id')
            ->value('feedback_dosen');
    }

    private function reviewQueue(Request $request): Builder
    {
        $user = $request->user();
        $taIds = MahasiswaTa::where('pembimbing_1_id', $user->id)
            ->orWhere('pembimbing_2_id', $user->id)
            ->pluck('id');

        return LogbookEntry::where('status', LogbookEntry::STATUS_SUBMITTED)
            ->excludeUnsentDrafts()
            ->reviewableBy((int) $user->id)
            ->where(function ($query) use ($taIds, $user) {
                $query->whereIn('mahasiswa_ta_id', $taIds)
                    ->orWhere('dosen_id', $user->id)
                    ->orWhereHas('revisionChildren', fn ($q) => $q->where('dosen_id', $user->id)->excludeUnsentDrafts());
            })
            ->orderBy('submitted_at')->orderBy('id');
    }

    /** Setelah keputusan, lanjut ke penerus urutan semula, atau kembali ke awal bila terakhir. */
    private function nextQueueItem(Request $request, LogbookEntry $processed): array
    {
        $nextId = $this->reviewQueue($request)
            ->where(function ($query) use ($processed) {
                $query->where('submitted_at', '>', $processed->submitted_at)
                    ->orWhere(fn ($q) => $q->where('submitted_at', $processed->submitted_at)->where('id', '>', $processed->id));
            })->value('id');

        return $nextId ? ['item' => $nextId] : [];
    }

    private function resolveCommentsOnApproval(LogbookEntry $logbook): void
    {
        $entries = collect([$logbook, $logbook->parentEntry])->filter();

        foreach ($entries as $entry) {
            $entry->comments()
                ->where('resolution_status', '!=', PdfComment::STATUS_RESOLVED)
                ->get()
                ->each(function ($comment) {
                    $comment->setResolutionStatus(PdfComment::STATUS_RESOLVED);
                    $comment->save();
                });
        }
    }
}
