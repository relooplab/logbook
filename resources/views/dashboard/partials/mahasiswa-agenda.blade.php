@php
    $agendaItems = $agendaTerdekat->take(3);
    $agendaSummary = $agendaTerdekat->isNotEmpty()
        ? $agendaTerdekat->first()->jenisLabel().' · '.$agendaTerdekat->first()->tanggal->translatedFormat('j M')
        : 'Belum ada jadwal';
@endphp
<section class="card min-w-0 p-4 sm:p-5" aria-labelledby="agenda-heading">
    <div class="flex min-w-0 items-center justify-between gap-2">
        <h2 id="agenda-heading" class="min-w-0 shrink-0 font-semibold text-text-primary">Agenda Terdekat</h2>
        <button type="button" class="bento-collapse-toggle inline-flex min-h-[44px] min-w-0 flex-1 items-center justify-end gap-1 rounded-control px-1 text-right text-xs text-text-secondary hover:bg-bg-hover lg:hidden {{ $focusRing }}" aria-expanded="true" aria-controls="agenda-body" data-bento-toggle>
            <span class="sr-only">Agenda Terdekat: </span>
            <span class="min-w-0 truncate">{{ $agendaSummary }}</span>
            <span class="material-symbols-outlined icon-sm bento-collapse-chevron shrink-0 motion-reduce:transition-none" aria-hidden="true">expand_more</span>
        </button>
    </div>
    <div id="agenda-body" class="bento-collapse-body mt-3 min-w-0">
        @if ($agendaItems->isEmpty())
            <p class="rounded-control bg-bg-panel p-3 text-sm text-text-secondary">Belum ada jadwal seminar atau sidang.</p>
        @else
            <ul class="space-y-3">
                @foreach ($agendaItems as $agenda)
                    <li class="flex min-w-0 items-start gap-3 rounded-control bg-bg-panel p-3">
                        <div class="flex w-12 shrink-0 flex-col items-center justify-center rounded-control bg-brand-light px-2 py-1.5 text-center text-brand">
                            <span class="text-xl font-extrabold leading-none tabular-nums">{{ $agenda->tanggal->translatedFormat('d') }}</span>
                            <span class="mt-0.5 text-xs font-semibold uppercase leading-none">{{ $agenda->tanggal->translatedFormat('M') }}</span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="break-words text-sm font-semibold text-text-primary">{{ $agenda->jenisLabel() }}</p>
                            <p class="break-words text-xs text-text-secondary">{{ $agenda->waktu?->format('H:i') ?? 'Jam belum ditentukan' }}{{ $agenda->lokasi ? ' · '.$agenda->lokasi : '' }}</p>
                            <a href="{{ route('seminar-submission.show', $agenda) }}" class="mt-0.5 inline-flex min-h-[44px] items-center text-xs font-semibold text-brand hover:underline lg:min-h-0 {{ $focusRing }}">Lihat detail agenda</a>
                        </div>
                    </li>
                @endforeach
            </ul>
            @if ($agendaTerdekat->count() > 3)
                <p class="mt-2 text-xs text-text-secondary">+{{ $agendaTerdekat->count() - 3 }} agenda lain</p>
            @endif
        @endif

        @if ($sidangs->isNotEmpty())
            <div class="mt-4 border-t border-border pt-3">
                <h3 class="text-sm font-semibold text-text-primary">Hasil {{ $ta->isKp() ? 'Seminar KP' : 'Sidang' }}</h3>
                <div class="mt-2 space-y-2">
                    @foreach ($sidangs as $sidang)
                        <div class="flex flex-wrap items-center gap-2 rounded-control bg-bg-panel p-3 text-sm">
                            <span class="min-w-0 flex-1 basis-full break-words sm:basis-0">{{ $sidang->jenisLabel() }} · {{ $sidang->tanggal?->translatedFormat('d M Y') }}</span>
                            <span class="badge {{ $sidang->hasil === 'lulus' ? 'badge-success' : ($sidang->hasil === 'lulus_revisi' ? 'badge-pending' : ($sidang->hasil === 'mengulang' ? 'badge-danger' : 'badge-neutral')) }}">{{ $sidang->hasil ? $sidang->hasilLabel() : 'Belum ada hasil' }}</span>
                            @php
                                $sidang->loadMissing('grades.user');
                                $grades = $sidang->grades->whereNotNull('filled_at');
                            @endphp
                            <span class="text-xs text-text-secondary">{{ $grades->isNotEmpty() ? $grades->count().'/'.$sidang->grades->count().' dinilai'.($sidang->nilaiFinal() !== null ? ' · rerata '.$sidang->nilaiFinal() : '') : 'Nilai belum diisi dosen' }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</section>
