<?php

namespace App\Http\Controllers;

use App\Events\EntryStatusChanged;
use App\Models\FeedbackTemplate;
use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\ReviewDraft;
use App\Services\AchievementService;
use App\Services\LogbookReviewTransition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        $entry = $entryId ? LogbookEntry::with(['mahasiswaTa.mahasiswa', 'mahasiswaTa.pembimbing1', 'dosen', 'comments', 'parentEntry.comments', 'revisionChildren'])
            ->findOrFail($entryId) : null;

        if ($entry) {
            $this->authorize('review', $entry);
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
        $validated = $request->validate([
            'feedback_dosen' => ['required', 'string', 'min:20'],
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
     * Compile feedback otomatis dari anotasi PDF milik reviewer yang login
     * (bukan anotasi mahasiswa/dosen lain) yang belum resolve, beserta
     * thread balasannya yang dua arah, lalu simpan ke session untuk
     * dipakai di quick review.
     */
    public function buildFeedbackFromComments(Request $request, LogbookEntry $logbook): JsonResponse
    {
        $this->authorize('review', $logbook);

        $entryIds = [$logbook->id];
        $cursor = $logbook->parentEntry;
        while ($cursor) {
            $entryIds[] = $cursor->id;
            $cursor = $cursor->parentEntry;
        }

        $comments = PdfComment::whereIn('logbook_entry_id', $entryIds)
            ->with(['user', 'replies.user'])
            ->where('user_id', $request->user()->id)
            ->whereIn('resolution_status', [PdfComment::STATUS_OPEN, PdfComment::STATUS_ADDRESSED])
            ->orderBy('page_number')
            ->get();

        // Format: konten dulu, halaman di belakang (`komentar | Hal. N`).
        $pageLabel = fn ($page) => filled($page) ? 'Hal. '.$page : 'Tanpa halaman';
        $lines = $comments->map(function ($c, $i) use ($pageLabel) {
            $line = ($i + 1).'. '.$c->comment.' | '.$pageLabel($c->page_number);
            // Thread balasan dua arah (model replies + kolom legacy `reply`
            // untuk balasan mahasiswa pertama) agar tanya-jawab tidak hilang.
            // Urutan & dedupe mengikuti repliesForViewer() agar sama dengan viewer.
            $seenBodies = [];
            foreach ($c->replies as $reply) {
                $replyRole = $reply->user && $reply->user->isDosen() ? 'dosen' : 'mahasiswa';
                $line .= "\n".'   → dibalas '.$replyRole.': '.$reply->body;
                $seenBodies[] = [$reply->user_id, $reply->body];
            }
            if ($c->reply && ! collect($seenBodies)->contains(fn ($seen) => $seen[1] === $c->reply)) {
                $line .= "\n".'   → dibalas mahasiswa: '.$c->reply;
            }

            return $line;
        });

        // Balasan dosen per baris kartu Jawaban Mahasiswa (lihat
        // LogbookController::saveJawabanReply) ikut dirangkum.
        $lineNo = $comments->count();
        foreach (collect($logbook->riwayat_perbaikan ?? [])->values() as $row) {
            if (empty($row['dosen_reply'])) {
                continue;
            }
            $lineNo++;
            $lines->push($lineNo.'. '.($row['komentar_dosen'] ?? '—')
                .' → '.($row['perbaikan'] ?? '—')
                .' → '.$row['dosen_reply']
                .' | '.$pageLabel($row['halaman'] ?? null));
        }

        if ($lines->isEmpty()) {
            return response()->json(['feedback' => '']);
        }

        $feedback = $lines->implode("\n");

        // Simpan ke session untuk dipakai di quick review.
        $request->session()->put('feedback_draft', $feedback);
        $request->session()->put('feedback_draft_entry_id', $logbook->id);

        return response()->json(['feedback' => $feedback]);
    }

    private function lastFeedbackForStudent(LogbookEntry $entry): ?string
    {
        $taId = $entry->mahasiswa_ta_id;

        return LogbookEntry::where('mahasiswa_ta_id', $taId)
            ->whereNotNull('feedback_dosen')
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
            ->where(function ($query) use ($taIds, $user) {
                $query->whereIn('mahasiswa_ta_id', $taIds)
                    ->orWhere('dosen_id', $user->id)
                    ->orWhereHas('revisionChildren', fn ($q) => $q->where('dosen_id', $user->id));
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
