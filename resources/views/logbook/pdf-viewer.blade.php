@extends("layouts.focus") @section("title", "Viewer PDF & Anotasi") @section("head") @vite(["resources/js/pdf-viewer.jsx"])
@endsection @section("content")
<div id="pdf-viewer-root" class="h-full"></div>
@endsection @section("scripts")
<script>
    @php
        $viewerReturn = $viewerReturn ?? \App\Support\Logbook\ViewerReturnTo::resolve(request());
        $returnToUrl = $viewerReturn['url'] ?? null;
        $returnToLabel = $viewerReturn['label'] ?? null;
        $fromWizard = ! $viewerReturn && in_array(request()->query('from'), ['create-revisi', 'create-logbook']) && auth()->user()->can('update', $logbook);
        $canReplyPdf = auth()->user()->isDosen() && auth()->user()->can('isReviewer', $logbook);
        $studentPdfViewer = app(\App\Support\Logbook\StudentPdfViewerPresenter::class)->configFor($logbook, auth()->user());
    @endphp
    window.PDF_VIEWER_DATA = {
        updateUrl: @json(url("/pdf-comments/{id}")),
        parentPdfUrl: @json($parentPdfUrl ?? null),
        parentCommentsUrl: @json($parentCommentsUrl ?? null),
        parentTitle: @json($parentTitle ?? null),
        parentEntryId: @json($parentEntryId ?? null),
        title: @json($logbook->jenis === "revisi" ? "Revisi" : "Sesi " . $logbook->sesi_ke),
        fileName: @json($logbook->lampiran_original_name ?: basename((string) ($logbook->lampiran_path ?: $logbook->catatan_perbaikan_path))),
        draftUrl: @if ($logbook->lampiran_path)
            @json(route("logbook.pdf", $logbook))
        @else
            null
        @endif ,
        catatanUrl: @if ($logbook->catatan_perbaikan_path)
            @json(route("logbook.catatan-pdf", $logbook))
        @else
            null
        @endif ,
        hasCatatan: @json($logbook->catatan_perbaikan_path ? true : false),
        entryId: @json($logbook->id),
        contentVersion: @json((int) ($logbook->content_version ?? 1)),
        fileVersion: @json((int) ($logbook->file_version ?? 1)),
        csrf: @json(csrf_token()),
        commentsUrl: @json(route("logbook.pdf.comments", $logbook)),
        storeUrl: @json(route("logbook.pdf.store-comment", $logbook)),
        resolveUrl: @json(url("/pdf-comments/{id}/resolve")),
        replyUrl: @json(url("/pdf-comments/{id}/reply")),
        deleteUrl: @json(url("/pdf-comments/{id}")),
        canReply: @json($canReplyPdf),
        readOnly: @json($studentPdfViewer['readOnly']),
        repairRequests: @json($studentPdfViewer['requests']),
        currentUserId: @json(auth()->id()),
        burnUrl: @json(route("logbook.pdf.burn", ["logbook" => $logbook, "type" => "__TYPE__"])),
        buildFeedbackUrl: @if (auth()->user()->can('review', $logbook))
            @json(route("quick-review.build-feedback", $logbook))
        @else
            null
        @endif ,
        feedbackSourcesUrl: @if (auth()->user()->can('review', $logbook))
            @json(route("quick-review.feedback-sources", $logbook))
        @else
            null
        @endif ,
        feedbackDraftUrl: @if (auth()->user()->can('review', $logbook))
            @json(route("quick-review.feedback-draft", $logbook))
        @else
            null
        @endif ,
        canReview: @json(auth()->user()->can('review', $logbook)),
        canDiscuss: @json($canReplyPdf),
        isOwner: @json(auth()->user()->isMahasiswa() && $logbook->mahasiswaTa?->isMember(auth()->user())),
        isProgramOwner: @json(auth()->user()->isMahasiswa() && $logbook->mahasiswaTa !== null && (int) $logbook->mahasiswaTa->user_id === (int) auth()->id()),
        canAnnotate: @json(auth()->user()->can('view', $logbook)),
        canPullAnnotations: @json(auth()->user()->can('update', $logbook)),
        pullAnnotationsUrl: @json(route("logbook.annotations.pull", $logbook)),
        entryStatus: @json($logbook->status),
        entryKind: @json($logbook->jenis),
        isDraftPdf: @json($isDraftPdf ?? true),
        isCatatanPdf: @json($isCatatanPdf ?? true),
        returnUrl: @if($returnToUrl)
            @json($returnToUrl)
        @elseif(request()->boolean('quick_review') && auth()->user()->can('review', $logbook))
            @json(route('quick-review.index', ['item' => $logbook->id]))
        @elseif(request()->query('from') === 'create-revisi' && auth()->user()->can('update', $logbook))
            @json($wizardReturnUrl ?? route('logbook.create-revisi'))
        @elseif(request()->query('from') === 'create-logbook' && auth()->user()->can('update', $logbook))
            @json($wizardReturnUrl ?? route('logbook.create'))
        @else
            @json(route('logbook.show', $logbook))
        @endif ,
        returnLabel: @if($returnToLabel)
            @json($returnToLabel)
        @elseif(request()->query('from') === 'create-revisi' && auth()->user()->can('update', $logbook))
            @json('Kembali & Lengkapi')
        @elseif(request()->query('from') === 'create-logbook' && auth()->user()->can('update', $logbook))
            @json('Kembali & Salin')
        @else
            @json('Kembali & lengkapi')
        @endif ,
        backLabel: @json($returnToLabel),
        fromCreateRevisi: @json($fromWizard),
        wizardParentId: @json($wizardParentId ?? null),
        wizardDraftId: @json($wizardDraftId ?? null),
        quickReviewUrl: @json(route('quick-review.index', ['item' => $logbook->id])),
    };
</script>
@endsection
