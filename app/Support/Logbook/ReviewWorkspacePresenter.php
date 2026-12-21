<?php

namespace App\Support\Logbook;

use App\Models\FeedbackTemplate;
use App\Models\LogbookEntry;
use App\Models\ReviewDraft;
use App\Models\ReviewDraftVersion;
use App\Models\User;
use App\Services\Logbook\ReviewRoundService;

/**
 * Menyusun konfigurasi aman untuk ruang kerja review dosen (detail & Quick
 * Review): proyeksi server apa adanya (sumber aturan tetap server), URL aksi
 * yang relevan, templat feedback milik reviewer sendiri, dan draf keputusan
 * pribadi. Hanya dipanggil untuk reviewer sah entri submitted; non-reviewer
 * tidak pernah menerima konfigurasi ini.
 */
class ReviewWorkspacePresenter
{
    public function __construct(private ReviewRoundService $rounds)
    {
    }

    /**
     * @param  array<string,mixed>  $quick  meta antrean Quick Review (opsional)
     * @return array<string,mixed>
     */
    public function config(LogbookEntry $entry, User $viewer, string $mode = 'detail', array $quick = []): array
    {
        $entry = $entry->fresh() ?? $entry;
        $entryId = (int) $entry->id;
        $isQuick = $mode === 'quick';
        $cycle = $this->rounds->cycle($entry);

        $projection = $this->rounds->projection($entry, $viewer);

        $urls = [
            'reviewData' => route('logbook.review-data', $entryId),
            'assessments' => route('logbook.review-assessments.store', $entryId),
            'approve' => $isQuick ? route('quick-review.approve-next', $entryId) : route('logbook.approve', $entryId),
            'revisi' => $isQuick ? route('quick-review.revisi-next', $entryId) : route('logbook.request-revisi', $entryId),
            'archive' => $isQuick ? route('quick-review.archive-next', $entryId) : route('logbook.archive', $entryId),
            'storeComment' => route('logbook.pdf.store-comment', $entryId),
            'burn' => route('logbook.pdf.burn', ['logbook' => $entryId, 'type' => '__TYPE__']),
            'buildFeedback' => route('quick-review.build-feedback', $entryId),
            'feedbackSources' => route('quick-review.feedback-sources', $entryId),
            'feedbackDraft' => route('quick-review.feedback-draft', $entryId),
            'commentReply' => url('/pdf-comments/{id}/reply'),
            'commentResolve' => url('/pdf-comments/{id}/resolve'),
            'draftStore' => route('review-drafts.store'),
            'draftDestroy' => route('review-drafts.destroy', $entryId),
            'templateStore' => route('feedback-templates.store'),
            'templateDestroy' => route('feedback-templates.destroy', '__ID__'),
            'show' => route('logbook.show', $entryId),
            'quickReview' => route('quick-review.index'),
        ];

        $draft = ReviewDraft::where('logbook_entry_id', $entryId)
            ->where('user_id', $viewer->id)
            ->where('cycle', $cycle)
            ->first();
        $versionRow = ReviewDraftVersion::where('logbook_entry_id', $entryId)
            ->where('user_id', $viewer->id)
            ->where('cycle', $cycle)
            ->value('version');
        $draftVersion = max((int) ($versionRow ?? 0), (int) ($draft?->version ?? 0));

        $templates = FeedbackTemplate::where('user_id', $viewer->id)
            ->orderBy('id')
            ->get(['id', 'title', 'body'])
            ->map(fn ($t) => [
                'id' => (int) $t->id,
                'title' => $t->title,
                'body' => $t->body,
            ])->values()->all();

        $quickMeta = null;
        if ($isQuick) {
            $quickMeta = array_merge([
                'queueIndex' => 0,
                'queueCount' => 1,
                'previousUrl' => null,
                'nextUrl' => null,
                'nextId' => null,
                'itemUrl' => route('quick-review.index', ['item' => $entryId]),
                'finishUrl' => route('quick-review.index'),
            ], $quick);
        }

        return [
            'mode' => $isQuick ? 'quick' : 'detail',
            'entryId' => $entryId,
            'viewerId' => (int) $viewer->id,
            'csrf' => csrf_token(),
            'projection' => $projection,
            'urls' => $urls,
            'templates' => $templates,
            'draft' => [
                'exists' => $draft !== null,
                'draft_version' => $draftVersion,
                'cycle' => $cycle,
                'feedback_dosen' => $draft?->feedback_dosen,
                'review_decision' => $draft?->review_decision,
                'archive_reason' => $draft?->archive_reason,
            ],
            'quick' => $quickMeta,
        ];
    }
}
