@php
    /** @var string $item */
    /** @var array $d */
    $hasFile = $finalization->itemFilled($item);
    // Keadaan "perlu diperbaiki" untuk item berkas: kotak unggah dikosongkan supaya
    // jelas berkas sebelumnya ditolak dan mahasiswa harus mengunggah pengganti.
    $rejectedNow = $d['state'] === 'rejected' && ! $d['archived'];
    $fileName = $hasFile ? ($finalization->{$item.'_original_name'} ?: basename($finalization->{$item.'_path'})) : null;
    $pickLabel = $rejectedNow ? 'Perbarui file' : 'Pilih file';

    // Data lama: cover dan lembar pengesahan masih dua berkas. Sebutkan mana yang ditolak.
    $bagianLama = [];
    if ($item === 'cover' && $rejectedNow && $hasFile && $finalization->hasLegacyPengesahan()) {
        $keputusanKini = collect($d['pengiriman'])->last()['decisions'] ?? collect();
        $terakhir = $keputusanKini->groupBy('item')->map->last();
        $ditolakLama = $terakhir->filter(fn ($x) => in_array($x->action, [\App\Models\FinalizationDecision::ACTION_REJECTED, \App\Models\FinalizationDecision::ACTION_REVISION_REQUESTED], true));
        if ($ditolakLama->isNotEmpty()) {
            foreach (['cover' => 'Cover', 'pengesahan' => 'Lembar pengesahan'] as $kunci => $nama) {
                $ditolakBagian = $ditolakLama->has($kunci);
                $disetujui = $terakhir->get($kunci)?->action === \App\Models\FinalizationDecision::ACTION_APPROVED;
                $bagianLama[] = [
                    'item' => $kunci,
                    'ditolak' => $ditolakBagian,
                    'label' => $nama.($ditolakBagian ? ' yang ditolak' : ($disetujui ? ' (sudah disetujui)' : '')),
                ];
            }
            $bagianLama = collect($bagianLama)->sortByDesc('ditolak')->values()->all();
        }
    }
@endphp
<section id="finalisasi-item-{{ $item }}" class="card min-w-0 scroll-mt-[88px] p-5 sm:p-6" data-final-item="{{ $item }}" data-state="{{ $d['state'] }}" @if ($d['archived']) data-archived="1" @endif>
    <div class="flex items-start gap-3">
        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-[8px] bg-bg-panel text-text-secondary">
            <x-icon :name="$cardIcon[$item] ?? 'file-text'" class="text-[17px]" />
        </span>
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                @if ($d['isFile'])
                    <h3 class="text-base font-semibold leading-6 text-text-primary" data-final-item-title>{{ $d['title'] }}</h3>
                @elseif ($d['editable'])
                    <label for="finalisasi-input-{{ $item }}" class="text-base font-semibold leading-6 text-text-primary">{{ $d['label'] }}</label>
                @else
                    <h3 class="text-base font-semibold leading-6 text-text-primary">{{ $d['label'] }}</h3>
                @endif
                @include('finalization.partials.state-chip', ['d' => $d, 'class' => 'ml-auto'])
            </div>
            <p id="finalisasi-help-{{ $item }}" class="mt-0.5 text-[13px] leading-5 text-text-secondary" data-final-help>{{ $finalization->itemHelp($item) }}</p>
        </div>
    </div>

    @if ($d['isFile'])
        <div class="mt-4 flex flex-col gap-2.5">
            <div class="flex flex-col gap-3 rounded-control border bg-bg-base px-4 py-3.5 sm:flex-row sm:items-center sm:gap-3 {{ $hasFile && ! $rejectedNow ? 'border-border' : 'border-dashed border-control' }}">
                @if ($d['editable'])
                    <input type="file" id="finalisasi-input-{{ $item }}" name="{{ $item }}" accept="application/pdf" aria-describedby="finalisasi-help-{{ $item }}" class="peer sr-only">
                @endif
                <div class="flex min-w-0 flex-1 items-center gap-3">
                    @if ($hasFile && ! $rejectedNow)
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-[8px] bg-bg-panel text-text-secondary">
                            <x-icon name="file-text" class="text-[16px]" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="break-all text-sm font-medium leading-5 text-text-primary">{{ $fileName }}</p>
                            @if ($info = $finalization->fileInfo($item))
                                <p class="mt-1 text-xs text-text-secondary" data-final-file-info>Diunggah {{ $fmtTime($info['diunggah']) }} · {{ $info['ukuran'] }}</p>
                            @endif
                        </div>
                    @elseif ($d['editable'])
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-[8px] bg-bg-panel text-brand">
                            <x-icon name="file-up" class="text-[16px]" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium leading-5 text-text-primary">{{ $rejectedNow ? 'Belum ada berkas pengganti' : 'Belum ada berkas' }}</p>
                            <p class="mt-0.5 text-xs text-text-secondary">PDF · Maks. {{ \App\Models\ThesisFinalization::MAX_MB[$item] ?? 0 }} MB</p>
                        </div>
                    @else
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-[8px] bg-bg-panel text-text-secondary">
                            <x-icon name="file-text" class="text-[16px]" />
                        </span>
                        <p class="min-w-0 flex-1 text-sm text-text-secondary">Belum ada berkas yang diunggah.</p>
                    @endif
                </div>
                @if (($hasFile && ! $rejectedNow) || $d['editable'])
                    <div class="flex shrink-0 items-center gap-3 self-start sm:self-auto">
                        @if ($hasFile && ! $rejectedNow)
                            <a href="{{ route('finalization.file', [$finalization, $item]) }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-[40px] items-center px-1 text-[13px] font-semibold text-brand hover:underline {{ $focusRing }}">Lihat</a>
                        @endif
                        @if ($d['editable'])
                            <label for="finalisasi-input-{{ $item }}" data-final-pick-label="{{ $item }}" class="inline-flex min-h-[44px] shrink-0 cursor-pointer items-center justify-center rounded-[8px] border border-brand/60 px-4 py-2 text-[13px] font-semibold text-brand transition hover:bg-brand/10 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-brand sm:min-h-[40px]">{{ $pickLabel }}</label>
                        @endif
                    </div>
                @endif
            </div>

            @if ($rejectedNow && $hasFile && $bagianLama === [])
                <div class="flex items-center gap-2.5 rounded-control border border-border bg-bg-base px-4 py-2.5">
                    <x-icon name="paperclip" class="shrink-0 text-[14px] text-text-secondary" />
                    <p class="min-w-0 flex-1 text-xs leading-5 text-text-secondary">Berkas yang ditolak: <span class="break-all text-text-primary">{{ $fileName }}</span></p>
                    <a href="{{ route('finalization.file', [$finalization, $item]) }}" target="_blank" rel="noopener noreferrer" class="shrink-0 text-[13px] font-semibold text-brand hover:underline {{ $focusRing }}">Lihat</a>
                </div>
            @endif

            @if ($d['editable'])
                <div class="hidden w-full text-left" data-final-picked="{{ $item }}" data-max-mb="{{ \App\Models\ThesisFinalization::MAX_MB[$item] ?? 0 }}" data-final-pick-rest="{{ $pickLabel }}" role="status">
                    <div class="flex items-center gap-2 rounded-control border border-brand/60 bg-bg-panel px-3 py-2 text-sm">
                        <x-icon name="file-text" class="icon-sm shrink-0 text-brand" />
                        <span class="min-w-0 flex-1 break-all text-text-primary" data-final-picked-name></span>
                        <span class="shrink-0 text-xs text-text-secondary" data-final-picked-size></span>
                    </div>
                    <p class="mt-1 text-xs text-text-secondary" data-final-picked-note></p>
                </div>
            @endif

            @if ($bagianLama !== [])
                @foreach ($bagianLama as $bagian)
                    <div class="flex w-full items-center gap-2.5 rounded-control border border-border bg-bg-base px-4 py-2.5" @if ($bagian['item'] === 'pengesahan') data-legacy-pengesahan data-legacy-pengesahan-help @endif>
                        <x-icon name="paperclip" class="shrink-0 text-[14px] text-text-secondary" />
                        <p class="min-w-0 flex-1 text-xs leading-5 text-text-secondary">{{ $bagian['label'] }}: <span class="break-all text-text-primary">{{ $finalization->{$bagian['item'].'_original_name'} ?: basename($finalization->{$bagian['item'].'_path'}) }}</span></p>
                        <a href="{{ route('finalization.file', [$finalization, $bagian['item']]) }}" target="_blank" rel="noopener noreferrer" class="shrink-0 text-[13px] font-semibold text-brand hover:underline {{ $focusRing }}">Lihat</a>
                    </div>
                @endforeach
            @elseif ($item === 'cover' && $finalization->hasLegacyPengesahan())
                <div class="flex w-full items-center gap-2.5 rounded-control border border-border bg-bg-base px-4 py-2.5" data-legacy-pengesahan data-legacy-pengesahan-help>
                    <x-icon name="paperclip" class="shrink-0 text-[14px] text-text-secondary" />
                    <span class="min-w-0 flex-1 break-all text-xs text-text-secondary">Berkas lama: <span class="text-text-primary">{{ $finalization->pengesahan_original_name ?: basename($finalization->pengesahan_path) }}</span></span>
                    <a href="{{ route('finalization.file', [$finalization, 'pengesahan']) }}" target="_blank" rel="noopener noreferrer" class="shrink-0 text-[13px] font-semibold text-brand hover:underline {{ $focusRing }}">Lihat</a>
                </div>
            @endif
        </div>
    @else
        @if ($d['editable'])
            @if ($item === 'abstrak')
                @php $abstrakValue = (string) old('abstrak', $finalization->abstrak); @endphp
                <textarea id="finalisasi-input-abstrak" name="abstrak" aria-describedby="finalisasi-help-abstrak" rows="6" maxlength="5000" class="mt-4 w-full resize-y rounded-control border border-control bg-bg-base px-3.5 py-3 text-sm leading-6 text-text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">{{ old('abstrak', $finalization->abstrak) }}</textarea>
                <p class="mt-1.5 text-right text-xs tabular-nums text-text-secondary" data-final-count="finalisasi-input-abstrak">{{ number_format(mb_strlen($abstrakValue), 0, ',', '.') }} / 5.000 karakter</p>
            @else
                <input type="text" id="finalisasi-input-{{ $item }}" name="{{ $item }}" aria-describedby="finalisasi-help-{{ $item }}" maxlength="255" value="{{ old($item, $finalization->{$item}) }}" placeholder="Pisahkan dengan koma, mis. TPA, metana, mitigasi" class="mt-4 w-full rounded-control border border-control bg-bg-base px-3.5 py-2.5 text-sm text-text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">
            @endif
        @else
            @if (filled($finalization->{$item}))
                <p class="mt-4 whitespace-pre-line break-words text-sm leading-6 text-text-primary">{{ $finalization->{$item} }}</p>
            @else
                <p class="mt-4 text-sm text-text-secondary">Belum ada isi.</p>
            @endif
        @endif
    @endif

    @include('finalization.partials.item-meta', ['item' => $item, 'd' => $d])
</section>
