@php
    /** @var string $item */
    /** @var array $d */
    $itemDecisions = $d['itemDecisions'];
    $lastRejectedDecision = $d['lastRejectedDecision'];
    $rejectedApprovals = $d['rejectedApprovals'];
    $state = $d['state'];
    $archived = $d['archived'];
@endphp

@if (in_array($state, ['approved', 'rejected'], true) && $d['deciderName'])
    <p class="mt-2 text-xs text-text-secondary" data-final-decider>
        @if ($state === 'approved')
            Disetujui oleh <span class="font-semibold text-text-primary">{{ $d['deciderName'] }}</span>
        @elseif ($archived)
            Keputusan terakhir oleh <span class="font-semibold text-text-primary">{{ $d['deciderName'] }}</span>
        @else
            Perlu perbaikan oleh <span class="font-semibold text-text-primary">{{ $d['deciderName'] }}</span>
        @endif
        @if ($d['deciderAt'])
            · {{ $fmtTime($d['deciderAt']) }}
        @endif
    </p>
@elseif ($state === 'submitted')
    @if ($archived)
        <p class="mt-2 text-xs text-text-secondary" data-final-archived>Berkas diarsipkan. Program sudah Selesai; tidak ada keputusan yang ditagih.</p>
    @else
        <p class="mt-2 text-xs text-text-secondary" data-pending-reviewers>
            Menunggu keputusan{{ $d['pendingNames'] !== '' ? ': '.$d['pendingNames'] : ' dosen terkait' }}{{ $d['pendingNames'] !== '' && str_ends_with($d['pendingNames'], '.') ? '' : '.' }}
        </p>
    @endif
@endif

@if ($state === 'rejected')
    <div class="mt-2 space-y-1.5" data-rejection-reason>
        @if ($archived)
            @if ($lastRejectedDecision)
                <div class="rounded-control border-l-4 border-border bg-bg-hover px-3 py-2 text-sm text-text-secondary">
                    <p class="text-xs font-semibold">
                        Riwayat permintaan perbaikan · {{ $actorName($lastRejectedDecision) }}
                        @if ($lastRejectedDecision->created_at)
                            · {{ $fmtTime($lastRejectedDecision->created_at) }}
                        @endif
                    </p>
                    <p class="mt-0.5">{{ $lastRejectedDecision->alasan }}</p>
                </div>
            @else
                @foreach ($rejectedApprovals as $rejected)
                    <div class="rounded-control border-l-4 border-border bg-bg-hover px-3 py-2 text-sm text-text-secondary">
                        <p class="text-xs font-semibold">
                            Riwayat permintaan perbaikan · {{ $rejected->pembimbing?->name ?? 'Dosen' }}
                            @if ($rejected->updated_at)
                                · {{ $fmtTime($rejected->updated_at) }}
                            @endif
                        </p>
                        <p class="mt-0.5">{{ $rejected->alasan }}</p>
                    </div>
                @endforeach
            @endif
        @elseif ($lastRejectedDecision)
            <div class="rounded-control border-l-4 border-status-danger bg-status-danger/10 px-3 py-2 text-sm text-status-danger">
                <p class="text-xs font-semibold">
                    {{ $actorName($lastRejectedDecision) }}
                    @if ($lastRejectedDecision->created_at)
                        · {{ $fmtTime($lastRejectedDecision->created_at) }}
                    @endif
                    · {{ $actionLabels[$lastRejectedDecision->action] ?? 'Perlu perbaikan' }}
                </p>
                <p class="mt-0.5">{{ $lastRejectedDecision->alasan }}</p>
            </div>
        @else
            @foreach ($rejectedApprovals as $rejected)
                <div class="rounded-control border-l-4 border-status-danger bg-status-danger/10 px-3 py-2 text-sm text-status-danger">
                    <p class="text-xs font-semibold">
                        {{ $rejected->pembimbing?->name ?? 'Dosen' }}
                        @if ($rejected->updated_at)
                            · {{ $fmtTime($rejected->updated_at) }}
                        @endif
                    </p>
                    <p class="mt-0.5">{{ $rejected->alasan }}</p>
                </div>
            @endforeach
        @endif
    </div>
@endif

@if ($state === 'submitted' && ! $archived)
    <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-2">
        <button type="submit" form="tarik-{{ $item }}" class="btn-ghost inline-flex items-center gap-2 px-3 py-1.5 text-sm font-semibold {{ $focusRing }}" data-final-withdraw>
            <x-icon name="undo-2" class="icon-sm" />
            Tarik kiriman
        </button>
        <p class="min-w-0 flex-1 text-xs text-text-secondary">Ada yang salah? Tarik untuk memperbaikinya, selama belum diputuskan dosen.</p>
    </div>
@endif

@if ($itemDecisions->isNotEmpty())
    <div class="mt-2 rounded-control border border-border bg-bg-base px-3 py-2" data-decision-history>
        <p class="text-xs font-semibold uppercase tracking-wide text-text-secondary">Riwayat keputusan</p>
        <ul class="mt-1 space-y-0.5 text-xs text-text-secondary">
            @foreach ($itemDecisions as $decision)
                <li>
                    <span class="font-medium text-text-primary">{{ $actorName($decision) }}</span>
                    · {{ $decision->item !== $item ? 'Lembar pengesahan: ' : '' }}{{ $actionLabels[$decision->action] ?? ucfirst($decision->action) }}
                    @if ($decision->created_at)
                        · {{ $fmtTime($decision->created_at) }}
                    @endif
                    @if (filled($decision->alasan))
                        — {{ $decision->alasan }}
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
@endif
