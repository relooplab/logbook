<section class="min-w-0 rounded-card border border-border bg-bg-surface {{ $wide ?? '' }}" aria-labelledby="mhs-waiting-heading">
    <h2 id="mhs-waiting-heading" class="px-5 pb-1 pt-4 text-[17px] font-semibold leading-6 text-text-primary">Menunggu dosen</h2>
    @if (count($ov['waiting']) === 0)
        <p class="px-5 pb-4 text-sm text-text-secondary">Tidak ada yang menunggu.</p>
    @else
        @foreach ($ov['waiting'] as $w)
            <a href="{{ $w['url'] }}" class="flex min-h-[58px] min-w-0 items-center gap-3 px-5 py-2.5 hover:bg-bg-hover {{ $loop->index ? 'border-t border-border' : '' }}">
                @if ($multi)
                    @include('dashboard.partials.mhs-tag', ['program' => $w['program']])
                @endif
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-medium text-text-primary">{{ $w['title'] }}</span>
                    <span class="block truncate text-xs text-text-secondary">{{ $w['sub'] }}</span>
                </span>
            </a>
        @endforeach
    @endif
</section>
