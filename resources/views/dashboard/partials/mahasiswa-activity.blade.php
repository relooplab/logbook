@php
    $activitySummary = $recent->isNotEmpty() ? $recent->count().' aktivitas terbaru' : 'Belum ada aktivitas terbaru.';
@endphp
<section class="card relative min-w-0 p-4 sm:p-5" aria-labelledby="activity-heading">
    <div class="flex min-w-0 items-center justify-between gap-2">
        <h2 id="activity-heading" class="min-w-0 shrink-0 font-semibold text-text-primary">Aktivitas Terbaru</h2>
        <button type="button" class="bento-collapse-toggle inline-flex min-h-[44px] min-w-0 flex-1 items-center justify-end gap-1 rounded-control px-1 text-right text-xs text-text-secondary hover:bg-bg-hover lg:hidden {{ $focusRing }}" aria-expanded="true" aria-controls="activity-body" data-bento-toggle>
            <span class="sr-only">Aktivitas Terbaru: </span>
            <span class="min-w-0 truncate">{{ $activitySummary }}</span>
            <span class="material-symbols-outlined icon-sm bento-collapse-chevron shrink-0 motion-reduce:transition-none" aria-hidden="true">expand_more</span>
        </button>
    </div>
    <div id="activity-body" class="bento-collapse-body mt-1 min-w-0">
        <div class="flex justify-end lg:contents">
            <a href="{{ route('logbook.index', ['program' => $ta->jenis]) }}" class="inline-flex min-h-[44px] items-center text-xs font-semibold text-brand hover:underline lg:absolute lg:right-5 lg:top-5 lg:h-6 lg:min-h-0 {{ $focusRing }}">Lihat Semua →</a>
        </div>
        @if ($recent->isEmpty())
            <p class="rounded-control bg-bg-panel p-3 text-sm text-text-secondary">Belum ada aktivitas terbaru.</p>
        @else
            <div class="divide-y divide-border">
                @foreach ($recent as $item)
                    <div class="flex min-w-0 items-center gap-3 py-2.5">
                        <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-control bg-bg-panel text-text-secondary" aria-hidden="true"><span class="material-symbols-outlined icon-sm">{{ match ($item['type']) { 'comment' => 'forum', 'workspace' => 'folder', default => ($item['status'] === 'approved' ? 'check_circle' : 'description') } }}</span></span>
                        <div class="min-w-0 flex-1">
                            @if (!empty($item['url']))
                                <a href="{{ $item['url'] }}" class="flex min-h-[44px] items-center break-words text-sm font-medium text-text-primary hover:text-brand hover:underline lg:min-h-0 {{ $focusRing }}">{{ $item['label'] }}</a>
                            @else
                                <span class="block break-words text-sm text-text-primary">{{ $item['label'] }}</span>
                            @endif
                            <span class="text-xs text-text-secondary">{{ \App\Models\LogbookEntry::STATUS_LABELS[$item['status']] ?? ($item['type'] === 'comment' ? 'Komentar diterima' : 'File workspace') }}</span>
                        </div>
                        <time class="shrink-0 text-xs text-text-secondary">{{ $item['date'] }}</time>
                    </div>
                @endforeach
            </div>
        @endif
        @if ($ta->isKp())
            <div class="mt-3 border-t border-border pt-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-xs font-semibold text-text-primary">Catatan Harian KP</h3>
                    <a href="{{ route('logbook-harian.index', $ta) }}" class="inline-flex min-h-[44px] items-center text-xs font-semibold text-brand hover:underline lg:min-h-0 {{ $focusRing }}">Lihat Semua →</a>
                </div>
                @forelse ($logbookHarian as $lh)
                    <p class="mt-2 text-xs text-text-secondary">{{ $lh->tanggal->translatedFormat('d M Y') }} · {{ \Illuminate\Support\Str::limit($lh->kegiatan, 90) }}</p>
                @empty
                    <p class="mt-2 text-xs text-text-secondary">Belum ada catatan harian.</p>
                @endforelse
            </div>
        @endif
    </div>
</section>
