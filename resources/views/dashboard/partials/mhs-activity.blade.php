<section class="min-w-0 rounded-card border border-border bg-bg-surface" aria-labelledby="mhs-activity-heading">
    <h2 id="mhs-activity-heading" class="px-5 pb-1 pt-4 text-[17px] font-semibold leading-6 text-text-primary">Aktivitas terbaru</h2>
    @if (count($ov['activities']) === 0)
        <p class="px-5 pb-4 text-sm text-text-secondary">Belum ada aktivitas terbaru.</p>
    @else
        @foreach (array_chunk($ov['activities'], 2) as $ri => $pair)
            <div class="grid min-w-0 md:grid-cols-2 {{ $ri ? 'border-t border-border' : '' }}">
                @foreach ($pair as $act)
                    <a href="{{ $act['url'] }}" class="flex min-h-[59px] min-w-0 items-center gap-3 px-5 py-2.5 hover:bg-bg-hover {{ $loop->index ? 'border-t border-border md:border-l md:border-t-0' : '' }}">
                        @if ($multi && $act['program'])
                            @include('dashboard.partials.mhs-tag', ['program' => $act['program']])
                        @endif
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium text-text-primary">{{ $act['title'] }}</span>
                            <span class="block truncate text-xs text-text-secondary">{{ $act['sub'] }}</span>
                        </span>
                    </a>
                @endforeach
            </div>
        @endforeach
    @endif
</section>
