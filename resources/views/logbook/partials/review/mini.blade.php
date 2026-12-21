@if ($logbook->jenis === 'revisi')
    @php
        $miniSummaryText = \App\Support\Logbook\ReviewSummaryPresenter::text(
            $reviewSummary ?? [],
            $reviewMatrix ?? null,
            (bool) ($reviewIsReviewer ?? false),
        );
    @endphp
    <section class="card p-5 detail-workspace-card" aria-label="Status peninjauan revisi">
        <h2 class="font-heading font-semibold text-text-primary mb-3">Peninjauan</h2>
        @include('partials.status-badge', ['status' => $logbook->status])
        <p class="mt-4 text-sm text-text-primary" data-review-domain-summary>{{ $miniSummaryText }}</p>
        <p class="mt-2 text-xs text-text-secondary">Ringkasan mengikuti data server dan tidak berubah karena filter.</p>
    </section>
@endif
