@php
    /** @var string $item */
    /** @var array $d */
    $state = $d['state'];
    $archived = $d['archived'];
    $rejectedApprovals = $d['rejectedApprovals'];

    // Satu pengiriman = satu kiriman berkas. Pengiriman terakhir memuat keadaan
    // sekarang; pengiriman sebelumnya tetap tersimpan sebagai riwayat.
    $pengiriman = $d['pengiriman'];
    $totalKiriman = count($pengiriman);
    $kini = $totalKiriman > 0 ? $pengiriman[$totalKiriman - 1] : null;
    $sebelumnya = $totalKiriman > 1 ? array_slice($pengiriman, 0, -1) : [];
    $kiniDecisions = $kini['decisions'] ?? collect();
    $keputusan = $kini['keputusan'] ?? null;
    $ditolak = $keputusan !== null && in_array($keputusan->action, [
        \App\Models\FinalizationDecision::ACTION_REJECTED,
        \App\Models\FinalizationDecision::ACTION_REVISION_REQUESTED,
    ], true);

    // Keputusan utama sudah tampil sebagai kotak penolakan atau baris "Disetujui oleh";
    // keputusan lain pada pengiriman yang sama (mis. persetujuan lalu ditarik) tampil ringkas.
    $utamaTampil = $ditolak || ($state === 'approved' && (bool) $d['deciderName']);
    $ekstra = $utamaTampil && $kiniDecisions->isNotEmpty()
        ? $kiniDecisions->slice(0, -1)->values()
        : $kiniDecisions->values();
@endphp

@if ($ditolak)
    <div class="mt-3 min-w-0" data-rejection-reason>
        <div class="min-w-0 rounded-control border-l-2 px-3.5 py-3 {{ $archived ? 'border-border bg-bg-hover' : 'border-status-danger/40 bg-status-danger/10' }}">
            <p class="text-xs leading-5 {{ $archived ? 'text-text-secondary' : 'font-semibold text-status-danger' }}">
                <x-icon :name="$archived ? 'archive' : 'flag'" class="mr-1 text-[14px] {{ $archived ? 'text-text-secondary' : 'text-status-danger' }}" />
                @if ($archived)
                    Keputusan terakhir · Pengiriman ke-{{ $kini['nomor'] }} dari {{ $totalKiriman }}
                @else
                    Perlu perbaikan · Pengiriman ke-{{ $kini['nomor'] }} dari {{ $totalKiriman }}
                @endif
            </p>
            <p class="mt-1 text-xs leading-5 text-text-secondary">
                <span class="font-semibold text-text-primary">{{ $actorName($keputusan) }}</span>
                @if ($keputusan->created_at)
                    · {{ $fmtTime($keputusan->created_at) }}
                @endif
                @if (! empty($kini['dikirim_at']))
                    · dikirim {{ $fmtTime($kini['dikirim_at']) }}
                @endif
                @if ($keputusan->item !== $item)
                    · Lembar pengesahan
                @endif
            </p>
            @if (filled($keputusan->alasan))
                <p class="mt-1.5 whitespace-pre-line break-words text-sm leading-6 {{ $archived ? 'text-text-secondary' : 'text-text-primary' }}">{{ $keputusan->alasan }}</p>
            @endif
            @if ($ekstra->isNotEmpty())
                <div class="mt-2 space-y-1 border-t pt-2 {{ $archived ? 'border-border' : 'border-status-danger/30' }}">
                    @include('finalization.partials.item-decision-lines', ['decisions' => $ekstra, 'withReason' => true])
                </div>
            @endif
        </div>
    </div>
@elseif ($state === 'rejected' && $rejectedApprovals->isNotEmpty())
    {{-- Data lama sebelum tabel keputusan dipakai: alasan diambil dari baris penolakan. --}}
    <div class="mt-3 min-w-0 space-y-2" data-rejection-reason>
        @foreach ($rejectedApprovals as $rejected)
            <div class="min-w-0 rounded-control border-l-2 px-3.5 py-3 {{ $archived ? 'border-border bg-bg-hover' : 'border-status-danger/40 bg-status-danger/10' }}">
                <p class="text-xs leading-5 {{ $archived ? 'text-text-secondary' : 'font-semibold text-status-danger' }}">
                    <x-icon :name="$archived ? 'archive' : 'flag'" class="mr-1 text-[14px] {{ $archived ? 'text-text-secondary' : 'text-status-danger' }}" />
                    @if ($archived)
                        Keputusan terakhir oleh <span class="font-semibold text-text-primary">{{ $rejected->pembimbing?->name ?? 'Dosen' }}</span>
                    @else
                        Perlu perbaikan oleh {{ $rejected->pembimbing?->name ?? 'Dosen' }}
                    @endif
                    @if ($rejected->updated_at)
                        <span class="font-normal text-text-secondary">· {{ $fmtTime($rejected->updated_at) }}</span>
                    @endif
                </p>
                @if (filled($rejected->alasan))
                    <p class="mt-1.5 whitespace-pre-line break-words text-sm leading-6 {{ $archived ? 'text-text-secondary' : 'text-text-primary' }}">{{ $rejected->alasan }}</p>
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
    @if ($ekstra->isNotEmpty())
        <div class="mt-2 space-y-1">
            @include('finalization.partials.item-decision-lines', ['decisions' => $ekstra, 'withReason' => true])
        </div>
    @endif
@endif

@if ($state === 'submitted')
    @if ($archived)
        <p class="mt-3 text-xs text-text-secondary" data-final-archived>Berkas diarsipkan. Program sudah Selesai; tidak ada keputusan yang ditagih.</p>
    @else
        <p class="mt-3 break-words text-xs leading-5 text-text-secondary" data-pending-reviewers>
            Menunggu keputusan{{ $d['pendingNames'] !== '' ? ': '.$d['pendingNames'] : ' dosen terkait' }}{{ $d['pendingNames'] !== '' && str_ends_with($d['pendingNames'], '.') ? '' : '.' }}
        </p>
    @endif
    @if ($ekstra->isNotEmpty())
        <div class="mt-2 space-y-1">
            @include('finalization.partials.item-decision-lines', ['decisions' => $ekstra, 'withReason' => true])
        </div>
    @endif
    @unless ($archived)
        <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-2">
            <button type="submit" form="tarik-{{ $item }}" class="btn-ghost inline-flex shrink-0 items-center gap-2 px-3 py-1.5 text-sm font-semibold {{ $focusRing }}" data-final-withdraw>
                <x-icon name="undo-2" class="icon-sm" />
                Tarik kiriman
            </button>
            <p class="wrap-anywhere min-w-0 text-xs leading-5 text-text-secondary">Ada yang salah? Tarik untuk memperbaikinya, selama belum diputuskan dosen.</p>
        </div>
    @endunless
@endif

@if (count($sebelumnya) > 0)
    <div class="mt-3 min-w-0 rounded-control border border-border bg-bg-base" data-decision-history>
        <p class="flex items-center gap-2 px-3 py-2 text-xs font-medium text-text-secondary">
            <x-icon name="history" class="icon-sm shrink-0" />
            <span class="min-w-0 flex-1">Pengiriman sebelumnya ({{ count($sebelumnya) }})</span>
        </p>
        <div class="border-t border-border">
            @foreach (array_reverse($sebelumnya) as $r)
                @php
                    $rk = $r['keputusan'];
                    $rkDitolak = $rk && in_array($rk->action, [
                        \App\Models\FinalizationDecision::ACTION_REJECTED,
                        \App\Models\FinalizationDecision::ACTION_REVISION_REQUESTED,
                    ], true);
                @endphp
                <details class="group border-b border-border last:border-b-0">
                    <summary class="flex cursor-pointer list-none items-start gap-2 px-3 py-2.5 hover:bg-bg-hover/40 [&::-webkit-details-marker]:hidden {{ $focusRing }}">
                        <x-icon name="chevron-right" class="icon-sm mt-0.5 shrink-0 text-text-secondary group-open:rotate-90" />
                        <span class="min-w-0 flex-1">
                            <span class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                <span class="text-xs font-semibold text-text-primary">Pengiriman ke-{{ $r['nomor'] }}</span>
                                @if ($rk)
                                    <span class="inline-flex items-center gap-1 text-xs font-medium {{ $rkDitolak ? 'text-status-danger' : 'text-text-secondary' }}">
                                        <x-icon :name="$rk->action === \App\Models\FinalizationDecision::ACTION_REJECTED ? 'circle-x' : ($rkDitolak ? 'message-square-warning' : 'circle-check')" class="text-[14px]" />
                                        {{ $actionLabels[$rk->action] ?? ucfirst($rk->action) }}
                                    </span>
                                    @if ($rk->created_at)
                                        <span class="ml-auto text-xs text-text-secondary">{{ $fmtTime($rk->created_at) }}</span>
                                    @endif
                                @endif
                            </span>
                            @if ($rk)
                                <span class="mt-0.5 block text-xs text-text-secondary">
                                    {{ $actorName($rk) }}@if (! empty($r['dikirim_at'])) · dikirim {{ $fmtTime($r['dikirim_at']) }}@endif
                                </span>
                                @if (filled($rk->alasan))
                                    <span class="mt-0.5 block truncate text-xs text-text-secondary">{{ $rk->alasan }}</span>
                                @endif
                            @endif
                        </span>
                    </summary>
                    <div class="flex flex-col gap-2 px-3 pb-3 pl-9">
                        @if (filled($rk?->alasan))
                            <p class="whitespace-pre-line break-words text-sm leading-6 text-text-primary">{{ $rk->alasan }}</p>
                        @endif
                        @if ($r['decisions']->count() > 1)
                            <div class="space-y-1 border-t border-border pt-2">
                                @include('finalization.partials.item-decision-lines', ['decisions' => $r['decisions']->slice(0, -1)->values(), 'withReason' => true])
                            </div>
                        @endif
                    </div>
                </details>
            @endforeach
        </div>
    </div>
@endif
