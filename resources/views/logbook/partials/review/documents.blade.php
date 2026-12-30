@php
    // Kartu dokumen (dipakai show & quick-review). $viewerParams menambah query
    // viewer (mis. ['quick_review' => 1] agar tombol kembali ke antrean).
    // $canAnnotate: label tombol untuk pemilik/reviewer.
    $studentDetailUi = $studentDetailUi ?? false;
    $viewerParams = $viewerParams ?? [];
    $canAnnotate = $canAnnotate ?? (auth()->user()->can('review', $logbook) || (auth()->user()->isMahasiswa() && $logbook->mahasiswaTa?->isMember(auth()->user())));
@endphp
@if ($logbook->lampiran_path || $logbook->catatan_perbaikan_path)
    <section class="card p-5 space-y-3 detail-workspace-card" aria-label="Dokumen">
        <h2 class="font-heading font-semibold text-text-primary">{{ $studentDetailUi ? 'Dokumen asal' : 'Dokumen' }}</h2>
        @if ($studentDetailUi && $logbook->lampiran_path && filled($logbook->lampiran_original_name))
            <p class="flex items-start gap-2 text-sm font-medium text-text-primary"><span class="material-symbols-outlined icon-md shrink-0 text-brand" aria-hidden="true">description</span><span class="min-w-0 break-words">{{ $logbook->lampiran_original_name }}
            @if ($logbook->lampiran_size)<span class="block text-xs font-normal text-text-secondary">PDF · {{ number_format($logbook->lampiran_size / 1024, 0, ',', '.') }} KiB</span>@endif</span></p>
        @endif
        <a href="{{ route('logbook.pdf-viewer', array_merge(['logbook' => $logbook], $viewerParams)) }}" class="{{ $studentDetailUi ? 'inline-flex min-h-11 items-center justify-center gap-2 border border-border-control bg-bg-panel text-brand hover:bg-bg-hover focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand' : 'btn-primary block hover:opacity-90' }} text-center px-4 py-2 rounded-xl text-sm font-medium">
            @if ($studentDetailUi)
                <span class="material-symbols-outlined icon-sm" aria-hidden="true">picture_as_pdf</span>
            @endif
            {{ $canAnnotate ? 'Buka PDF' : 'Lihat PDF' }}
        </a>
        @if (auth()->user()->isMahasiswa() && in_array($logbook->jenis, ['revisi', 'logbook'], true) && $logbook->isEditable() && empty($logbook->riwayat_perbaikan))
            <p class="text-xs text-text-secondary">Draf tersimpan tanpa jawaban. <a href="{{ route('logbook.edit', $logbook) }}" class="font-semibold text-brand hover:underline">Buka Edit</a> → tandai di PDF → salin.</p>
        @endif
        <div class="{{ $studentDetailUi ? 'flex flex-col border-t border-border pt-2 text-sm' : 'flex flex-wrap gap-x-3 gap-y-2 text-xs' }}">
            @if ($studentDetailUi && ($logbook->lampiran_path || $logbook->catatan_perbaikan_path))
                <p class="pb-0.5 text-xs font-semibold uppercase tracking-[0.14em] text-text-secondary">Buka di browser</p>
            @endif
            @if ($logbook->lampiran_path)
                <a href="{{ route('logbook.pdf', $logbook) }}" target="_blank" rel="noopener noreferrer" class="text-brand hover:underline {{ $studentDetailUi ? 'inline-flex min-h-11 items-center gap-2 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand' : '' }}">Buka PDF di browser @if ($studentDetailUi)<span class="material-symbols-outlined icon-sm" aria-hidden="true">open_in_new</span>@endif</a>
            @endif
            @if ($logbook->catatan_perbaikan_path)
                <a href="{{ route('logbook.catatan-pdf', $logbook) }}" target="_blank" rel="noopener noreferrer" class="text-brand hover:underline {{ $studentDetailUi ? 'inline-flex min-h-11 items-center gap-2 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand' : '' }}">Buka catatan di browser @if ($studentDetailUi)<span class="material-symbols-outlined icon-sm" aria-hidden="true">open_in_new</span>@endif</a>
            @endif
        </div>
    </section>
@endif
