@php
    $initials = function (string $name): string {
        $core = trim(preg_replace('/,.*$/', '', $name));
        $words = collect(preg_split('/\s+/', $core))->reject(fn ($w) => str_ends_with($w, '.'))->values();

        return mb_strtoupper($words->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->join('')) ?: '?';
    };
    // Chat dosen hanya untuk pemilik program (ChatController menolak anggota kelompok KP).
    $canChat = $ta->status_ta === \App\Models\MahasiswaTa::STATUS_AKTIF && (int) $ta->user_id === (int) auth()->id();
    $teamSummary = $ta->pembimbing1?->name ?? 'Belum ditentukan';
    if ($ta->pembimbing2) {
        $teamSummary = ($ta->pembimbing1 ? $ta->pembimbing1->name.' & ' : '').$ta->pembimbing2->name;
    }
@endphp
<section class="card min-w-0 p-4 sm:p-5" aria-labelledby="team-heading">
    <div class="flex min-w-0 items-center justify-between gap-2">
        <h2 id="team-heading" class="min-w-0 shrink-0 font-semibold text-text-primary">Tim Pembimbing</h2>
        <button type="button" class="bento-collapse-toggle inline-flex min-h-[44px] min-w-0 flex-1 items-center justify-end gap-1 rounded-control px-1 text-right text-xs text-text-secondary hover:bg-bg-hover lg:hidden {{ $focusRing }}" aria-expanded="true" aria-controls="team-body" data-bento-toggle>
            <span class="sr-only">Tim Pembimbing: </span>
            <span class="min-w-0 truncate">{{ $teamSummary }}</span>
            <span class="material-symbols-outlined icon-sm bento-collapse-chevron shrink-0 motion-reduce:transition-none" aria-hidden="true">expand_more</span>
        </button>
    </div>
    <div id="team-body" class="bento-collapse-body mt-3 min-w-0">
        <ul class="space-y-3">
            @foreach ([['Pembimbing 1', $ta->pembimbing1], ['Pembimbing 2', $ta->pembimbing2]] as [$label, $lecturer])
                <li class="flex min-w-0 items-center gap-3">
                    <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full {{ $lecturer ? 'bg-brand-light text-text-primary' : 'border border-dashed border-border text-text-secondary' }} text-xs font-bold" aria-hidden="true">{{ $lecturer ? $initials($lecturer->name) : '–' }}</span>
                    <div class="min-w-0 flex-1">
                        @if ($lecturer)
                            <a href="{{ route('profile.show', $lecturer) }}" class="flex min-h-[44px] items-center break-words text-sm font-semibold text-text-primary hover:text-brand hover:underline lg:min-h-0 {{ $focusRing }}">{{ $lecturer->name }}</a>
                        @else
                            <span class="block text-sm text-text-secondary">Belum ditentukan</span>
                        @endif
                        <span class="text-xs text-text-secondary">{{ $label }}</span>
                    </div>
                    @if ($lecturer && $canChat)
                        <a href="{{ route('chat.start', ['user' => $lecturer->id, 'ta' => $ta->id]) }}" class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-control text-text-secondary hover:bg-bg-hover hover:text-brand lg:h-9 lg:w-9 {{ $focusRing }}" aria-label="Chat dengan {{ $lecturer->name }}" title="Chat"><span class="material-symbols-outlined icon-sm" aria-hidden="true">chat</span></a>
                    @endif
                </li>
            @endforeach
        </ul>
        <dl class="mt-4 grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-2 border-t border-border pt-3 text-xs">
            @if ($ta->isKp())
                <dt class="text-text-secondary">Pembimbing Lapangan</dt><dd class="min-w-0 break-words text-text-primary">{{ $ta->pembimbing_lapangan ?: 'Belum ditentukan' }}</dd>
            @else
                @foreach ([['Penguji 1', $ta->penguji1], ['Penguji 2', $ta->penguji2]] as [$label, $lecturer])
                    <dt class="text-text-secondary">{{ $label }}</dt><dd class="min-w-0 break-words text-text-primary">@if ($lecturer)<a href="{{ route('profile.show', $lecturer) }}" class="inline-flex min-h-[44px] items-center hover:text-brand hover:underline lg:min-h-0 {{ $focusRing }}">{{ $lecturer->name }}</a>@else Belum ditentukan @endif</dd>
                @endforeach
            @endif
        </dl>
    </div>
</section>
