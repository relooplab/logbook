@php
    // Kartu "Permintaan perbaikan" bersama untuk detail entri revisi dan
    // langkah awal Kirim Perbaikan. Sumber data: projection resmi
    // StudentPdfViewerPresenter (bukan hitung ulang di tampilan).
    $requests = array_values($requests ?? []);
    $requestCount = count($requests);
    $pdfViewerUrl = $pdfViewerUrl ?? null;
    $isWizard = $isWizard ?? false;
    $bannerAttr = $bannerAttr ?? false;
    $showCta = $showCta ?? false;
    $repairUrl = $repairUrl ?? null;
    $contextLabel = $contextLabel ?? null;
@endphp
@if ($requestCount > 0)
    <section @if ($bannerAttr) data-student-revision-banner @endif
        class="overflow-hidden rounded-2xl border border-border bg-bg-surface"
        aria-label="Permintaan perbaikan">
        <header class="flex flex-col gap-3 border-b border-border p-4 sm:flex-row sm:items-start sm:justify-between sm:gap-4 sm:p-5">
            <div class="min-w-0 space-y-1">
                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-text-secondary">Dari dosen</p>
                <h2 class="font-heading text-xl font-semibold tracking-tight text-text-primary sm:text-2xl">Permintaan perbaikan</h2>
                <p class="text-sm text-text-secondary">{{ $requestCount }} permintaan dari dosen · ditanggapi dalam satu PDF revisi.</p>
            </div>
            <div class="flex flex-col items-start gap-2 sm:items-end">
                <span class="inline-flex w-fit shrink-0 items-center gap-2 rounded-full border border-status-pending/40 bg-status-pending/10 px-3 py-1 text-xs font-semibold text-status-pending">
                    <span class="h-1.5 w-1.5 rounded-full bg-status-pending" aria-hidden="true"></span>
                    {{ $requestCount }} wajib
                </span>
                @if ($isWizard && $contextLabel)
                    <p class="text-xs text-text-secondary">{{ $contextLabel }}</p>
                @endif
            </div>
        </header>

        <div class="space-y-3 p-4 sm:p-5" data-parent-requests>
            @foreach ($requests as $preq)
                @php
                    $requestText = trim((string) ($preq['text'] ?? ''));
                    $instructionText = trim((string) ($preq['instruction'] ?? ''));
                    $instructionText = preg_replace('/^Instruksi\s*:\s*/i', '', $instructionText) ?? $instructionText;
                    $instructionText = trim($instructionText);
                    $showInstruction = $instructionText !== '' && $instructionText !== $requestText;
                @endphp
                <article class="rounded-xl border border-border bg-bg-panel p-4"
                    data-parent-request="{{ $preq['id'] ?? 'umum' }}">
                    <div class="flex min-w-0 flex-col gap-3 sm:flex-row sm:items-start sm:gap-4">
                        <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-status-pending/40 bg-status-pending/10 text-xs font-semibold tabular-nums text-status-pending" aria-hidden="true">{{ sprintf('%02d', $loop->iteration) }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="whitespace-pre-wrap break-words text-sm font-semibold leading-relaxed text-text-primary">{{ $requestText }}</p>
                            @if ($showInstruction)
                                <p class="mt-1.5 break-words text-sm text-text-secondary"><span class="font-semibold text-text-primary">Instruksi dosen:</span> {{ $instructionText }}</p>
                            @endif
                            <p class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-text-secondary">
                                <span class="font-medium text-text-primary">{{ $preq['author_name'] ?? 'Dosen' }}</span>
                                <span aria-hidden="true">·</span>
                                <span>{{ !empty($preq['is_general']) ? 'Permintaan umum' : 'PDF lama · Hal. '.($preq['page_number'] ?? '—') }}</span>
                            </p>
                        </div>
                        @if (empty($preq['is_general']) && $pdfViewerUrl)
                            <a href="{{ $pdfViewerUrl }}" target="_blank" rel="noopener noreferrer"
                                class="inline-flex min-h-11 w-full shrink-0 items-center justify-center gap-1.5 rounded-lg border border-border-control px-3 text-xs font-semibold text-brand hover:bg-bg-hover focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:w-auto">
                                Lihat di PDF
                                <span class="material-symbols-outlined icon-xs" aria-hidden="true">arrow_outward</span>
                            </a>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>

        @if (($isWizard && $pdfViewerUrl) || ($showCta && $repairUrl))
            <footer class="flex flex-col gap-3 border-t border-border px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <p class="text-xs text-text-secondary">PDF sesi ini tetap tersimpan dan bisa dibaca kapan saja.</p>
                <div class="flex w-full flex-wrap items-center gap-2 sm:ml-auto sm:w-auto">
                    @if ($isWizard && $pdfViewerUrl)
                        <a href="{{ $pdfViewerUrl }}" target="_blank" rel="noopener noreferrer"
                            class="inline-flex min-h-11 items-center justify-center rounded-lg px-3 text-xs font-semibold text-brand hover:bg-bg-hover focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
                            Buka PDF sesi ini ↗
                        </a>
                    @endif
                    @if ($showCta && $repairUrl)
                        <a href="{{ $repairUrl }}"
                            class="btn-primary inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl px-4 text-sm font-semibold hover:opacity-90 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:w-auto">
                            Kirim Perbaikan
                            <span class="material-symbols-outlined icon-sm" aria-hidden="true">arrow_forward</span>
                        </a>
                    @endif
                </div>
            </footer>
        @endif
    </section>
@endif
