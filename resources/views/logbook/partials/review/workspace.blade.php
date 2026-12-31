@php
    $__rw = $reviewWorkspace ?? null;
    if ($__rw) {
        $__proj = $__rw['projection'] ?? [];
        $__summary = $__proj['summary'] ?? [];
        $__review = $__proj['review'] ?? null;
        $__summaryText = \App\Support\Logbook\ReviewSummaryPresenter::text(
            $__summary,
            $__review,
            (bool) ($__rw['permissions']['isReviewer'] ?? true),
        );
    }
@endphp
@if ($__rw)
    {{-- $bare: tombol dan pesan dipasang di kepala halaman detail, jadi tanpa kartu. --}}
    <section @class(['card p-4' => empty($bare)]) aria-label="Ruang peninjauan">
        <div id="review-workspace-root"
             class="space-y-3"
             role="region"
             aria-label="Ruang kerja peninjauan dosen"
             data-mode="{{ $__rw['mode'] }}"
             data-entry-id="{{ $__rw['entryId'] }}"
             data-review-filters='["semua","pending","accepted","blocked","tinjau_nanti","legacy"]'
             data-review-summary="{{ $__summaryText }}">
            {{-- Fallback tanpa JS (diganti saat komponen React dipasang): ringkasan server + penanda filter. --}}
            @if (! empty($bare))<noscript>@endif
            <div data-review-fallback class="space-y-2">
                <h2 class="font-heading font-semibold text-text-primary">Ruang Kerja Peninjauan</h2>
                <p class="text-sm text-text-primary" data-review-summary-text>{{ $__summaryText }}</p>
                <ul class="flex flex-wrap gap-1.5 text-xs" aria-label="Filter poin">
                    <li><span data-filter="semua" data-filter-label="semua" class="inline-flex rounded-full border border-border px-2 py-0.5">Semua</span></li>
                    <li><span data-filter="pending" data-filter-label="perlu ditinjau" class="inline-flex rounded-full border border-border px-2 py-0.5">Perlu ditinjau</span></li>
                    <li><span data-filter="accepted" data-filter-label="diterima" class="inline-flex rounded-full border border-border px-2 py-0.5">Diterima</span></li>
                    <li><span data-filter="blocked" data-filter-label="perlu perbaikan" class="inline-flex rounded-full border border-border px-2 py-0.5">Perlu perbaikan</span></li>
                    <li><span data-filter="tinjau_nanti" data-filter-label="tinjau nanti" class="inline-flex rounded-full border border-border px-2 py-0.5">Tinjau nanti</span></li>
                    <li><span data-filter="legacy" data-filter-label="catatan mahasiswa" class="inline-flex rounded-full border border-border px-2 py-0.5">Catatan mahasiswa</span></li>
                </ul>
                <p class="text-xs text-text-secondary" role="status">Memuat ruang peninjauan… PDF dan penilaian per poin memerlukan JavaScript.</p>
            </div>
            @if (! empty($bare))</noscript>@endif
            <script type="application/json" id="review-workspace-config">{!! json_encode($__rw, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
        </div>
    </section>
@endif
