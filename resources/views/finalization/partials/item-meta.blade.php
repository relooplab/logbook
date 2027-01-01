@php
    /** @var string $item */
    /** @var array $d */
    $itemDecisions = $d['itemDecisions'];
    $lastRejectedDecision = $d['lastRejectedDecision'];
    $rejectedApprovals = $d['rejectedApprovals'];
    $state = $d['state'];
    $archived = $d['archived'];

    // Alasan perbaikan untuk kotak sorotan: keputusan terakhir bila ada, atau baris
    // penolakan lama (data sebelum tabel keputusan dipakai) sebagai cadangan.
    $rejectionNotes = collect();
    if ($lastRejectedDecision) {
        $rejectionNotes->push([
            'name' => $actorName($lastRejectedDecision),
            'at' => $lastRejectedDecision->created_at,
            'text' => $lastRejectedDecision->alasan,
            'scope' => $lastRejectedDecision->item !== $item ? 'Lembar pengesahan' : null,
        ]);
    } else {
        foreach ($rejectedApprovals as $rejected) {
            $rejectionNotes->push([
                'name' => $rejected->pembimbing?->name ?? 'Dosen',
                'at' => $rejected->updated_at,
                'text' => $rejected->alasan,
                'scope' => null,
            ]);
        }
    }
@endphp

@if ($state === 'rejected')
    <div class="mt-3 min-w-0 space-y-2" data-rejection-reason>
        @foreach ($rejectionNotes as $note)
            <div class="min-w-0 rounded-control border border-l-2 px-3.5 py-3 {{ $archived ? 'border-border bg-bg-hover' : 'border-status-danger/30 bg-status-danger/10' }}">
                <p class="mt-3 text-xs leading-5 {{ $archived ? 'text-text-secondary' : 'font-semibold text-status-danger' }}">
                    <x-icon :name="$archived ? 'archive' : 'message-square-warning'" class="mr-1 text-[14px] {{ $archived ? 'text-text-secondary' : 'text-status-danger' }}" />
                    <span>
                        @if ($archived)
                            Keputusan terakhir oleh <span class="font-semibold text-text-primary">{{ $note['name'] }}</span>
                        @else
                            Perlu perbaikan oleh {{ $note['name'] }}
                        @endif
                        @if ($note['scope'])
                            <span class="font-normal">· {{ $note['scope'] }}</span>
                        @endif
                        @if ($note['at'])
                            <span class="font-normal text-text-secondary">· {{ $fmtTime($note['at']) }}</span>
                        @endif
                    </span>
                </p>
                @if (filled($note['text']))
                    <p class="mt-1.5 whitespace-pre-line break-words text-sm leading-6 {{ $archived ? 'text-text-secondary' : 'text-text-primary' }}">{{ $note['text'] }}</p>
                @endif
            </div>
        @endforeach
    </div>
@endif

@if ($state === 'approved' && $d['deciderName'])
    <p class="mt-3 text-xs leading-5 text-text-secondary" data-final-decider>
        <x-icon name="circle-check" class="mr-1 text-[14px] text-status-success" />
        <span>Disetujui oleh <span class="font-semibold text-text-primary">{{ $d['deciderName'] }}</span>@if ($d['deciderAt']) · {{ $fmtTime($d['deciderAt']) }}@endif</span>
    </p>
@endif

@if ($state === 'submitted')
    @if ($archived)
        <p class="mt-3 text-xs text-text-secondary" data-final-archived>Berkas diarsipkan. Program sudah Selesai; tidak ada keputusan yang ditagih.</p>
    @else
        <p class="mt-3 break-words text-xs leading-5 text-text-secondary" data-pending-reviewers>
            Menunggu keputusan{{ $d['pendingNames'] !== '' ? ': '.$d['pendingNames'] : ' dosen terkait' }}{{ $d['pendingNames'] !== '' && str_ends_with($d['pendingNames'], '.') ? '' : '.' }}
        </p>
        <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-2">
            <button type="submit" form="tarik-{{ $item }}" class="btn-ghost inline-flex shrink-0 items-center gap-2 px-3 py-1.5 text-sm font-semibold {{ $focusRing }}" data-final-withdraw>
                <x-icon name="undo-2" class="icon-sm" />
                Tarik kiriman
            </button>
            <p class="wrap-anywhere min-w-0 text-xs leading-5 text-text-secondary">Ada yang salah? Tarik untuk memperbaikinya, selama belum diputuskan dosen.</p>
        </div>
    @endif
@endif

@if ($itemDecisions->isNotEmpty())
    <details class="group mt-3 rounded-control border border-border bg-bg-base" data-decision-history>
        <summary class="flex cursor-pointer list-none items-center gap-2 rounded-control px-3 py-2 text-xs font-medium text-text-secondary hover:text-text-primary [&::-webkit-details-marker]:hidden {{ $focusRing }}">
            <x-icon name="history" class="icon-sm shrink-0" />
            <span class="min-w-0 flex-1">Riwayat keputusan <span class="font-normal">({{ $itemDecisions->count() }})</span></span>
            <x-icon name="chevron-down" class="icon-sm shrink-0 group-open:rotate-180" />
        </summary>
        <ol class="space-y-2.5 border-t border-border px-3 py-3">
            @foreach ($itemDecisions as $decision)
                <li class="min-w-0">
                    <p class="flex flex-wrap items-baseline gap-x-1.5 text-xs">
                        <span class="font-semibold text-text-primary">{{ $actorName($decision) }}</span>
                        @if ($decision->item !== $item)
                            <span class="text-text-secondary">Lembar pengesahan</span>
                        @endif
                        <span class="text-text-secondary">· {{ $actionLabels[$decision->action] ?? ucfirst($decision->action) }}</span>
                        @if ($decision->created_at)
                            <span class="text-text-secondary">· {{ $fmtTime($decision->created_at) }}</span>
                        @endif
                    </p>
                    @if (filled($decision->alasan))
                        <p class="mt-0.5 whitespace-pre-line break-words text-sm leading-5 text-text-secondary">{{ $decision->alasan }}</p>
                    @endif
                </li>
            @endforeach
        </ol>
    </details>
@endif
