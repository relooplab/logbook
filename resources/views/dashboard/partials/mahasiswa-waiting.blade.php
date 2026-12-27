@if ($waitingRows !== [] || $submittedPreview->isNotEmpty())
    <section class="card min-w-0 p-4 sm:p-5" aria-labelledby="waiting-heading">
        <h2 id="waiting-heading" class="font-semibold text-text-primary">Menunggu dosen</h2>
        <ul class="mt-1 divide-y divide-border">
            @foreach ($waitingRows as $row)
                <li class="flex flex-wrap items-start gap-3 py-3 sm:flex-nowrap" data-waiting="{{ $row['kind'] }}">
                    <span class="mt-0.5 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-control {{ $chipTone('pending') }}" aria-hidden="true"><span class="material-symbols-outlined icon-sm">{{ $row['icon'] }}</span></span>
                    <div class="min-w-0 flex-1 basis-[calc(100%-3rem)] sm:basis-0">
                        <p class="break-words text-sm font-semibold text-text-primary">{{ $row['title'] }}</p>
                        <p class="break-words text-xs text-text-secondary">{{ $row['desc'] }}</p>
                    </div>
                    <a href="{{ $row['cta'][1] }}" class="ml-12 inline-flex min-h-[44px] shrink-0 items-center text-sm font-semibold text-brand hover:underline sm:ml-0 lg:min-h-0 {{ $focusRing }}">{{ $row['cta'][0] }} →</a>
                </li>
            @endforeach
            @foreach ($submittedPreview as $entry)
                <li class="flex min-w-0 items-start gap-2 py-3 sm:gap-3" data-waiting="entri">
                    <span class="mt-0.5 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-control {{ $chipTone('pending') }}" aria-hidden="true"><span class="material-symbols-outlined icon-sm">hourglass_top</span></span>
                    <div class="min-w-0 flex-1">
                        <p class="break-words text-sm font-semibold text-text-primary">{{ $entry->shortTitle() }}</p>
                        <p class="break-words text-xs text-text-secondary">Menunggu tinjauan · bukan tugas Anda.</p>
                    </div>
                    <a href="{{ route('logbook.show', $entry) }}" class="inline-flex min-h-[44px] shrink-0 items-center whitespace-nowrap text-sm font-semibold text-brand hover:underline lg:min-h-0 {{ $focusRing }}">Lihat entri</a>
                </li>
            @endforeach
        </ul>
        @if ($submittedEntries->count() > 3)
            <a href="{{ route('logbook.index', ['status' => 'submitted', 'program' => $ta->jenis]) }}" class="mt-1 inline-flex min-h-[44px] items-center text-xs font-semibold text-brand hover:underline lg:min-h-0 {{ $focusRing }}">Lihat semua entri menunggu ({{ $submittedEntries->count() }}) →</a>
        @endif
    </section>
@endif
