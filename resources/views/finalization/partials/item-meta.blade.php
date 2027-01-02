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
    $ekstra = $utamaTampil && $keputusan !== null
        ? $kiniDecisions->reject(fn ($x) => $x->is($keputusan))->values()
        : $kiniDecisions->values();
    // Data lama: satu kiriman memuat keputusan cover dan lembar pengesahan sekaligus,
    // jadi tiap keputusan harus menyebut bagiannya.
    $campuran = $kiniDecisions->pluck('item')->unique()->count() > 1;
@endphp

@if ($ditolak)
    <div class="mt-4 min-w-0" data-rejection-reason>
        <div class="min-w-0 rounded-r-[8px] rounded-l-[2px] border-l-2 px-4 py-3 {{ $archived ? 'border-border bg-bg-hover' : 'border-status-danger/60 bg-status-danger/[0.07]' }}">
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                <p class="flex min-w-0 items-center gap-1.5 text-xs font-semibold leading-5 {{ $archived ? 'text-text-secondary' : 'text-status-danger' }}">
                    <x-icon :name="$archived ? 'archive' : 'flag'" class="shrink-0 text-[14px] {{ $archived ? 'text-text-secondary' : 'text-status-danger' }}" />
                    <span>
                        @if ($archived)
                            Keputusan terakhir · Pengiriman ke-{{ $kini['nomor'] }} dari {{ $totalKiriman }}
                        @else
                            Perlu perbaikan · Pengiriman ke-{{ $kini['nomor'] }} dari {{ $totalKiriman }}
                        @endif
                    </span>
                </p>
                @if ($keputusan->created_at)
                    <span class="ml-auto shrink-0 text-xs tabular-nums text-text-secondary">{{ $fmtTime($keputusan->created_at) }}</span>
                @endif
            </div>
            <p class="mt-1 text-xs leading-5 text-text-secondary">
                <span class="font-semibold text-text-primary">{{ $actorName($keputusan) }}</span>
                @if (! empty($kini['dikirim_at']))
                    · dikirim {{ $fmtTime($kini['dikirim_at']) }}
                @endif
                @if ($keputusan->item !== $item)
                    · Lembar pengesahan
                @elseif ($campuran)
                    · Cover
                @endif
            </p>
            @if (filled($keputusan->alasan))
                <p class="mt-2 whitespace-pre-line break-words text-sm leading-6 {{ $archived ? 'text-text-secondary' : 'text-text-primary' }}">{{ $keputusan->alasan }}</p>
            @endif
            @if ($ekstra->isNotEmpty())
                <div class="mt-3 space-y-1 border-t pt-2.5 {{ $archived ? 'border-border' : 'border-status-danger/25' }}">
                    @include('finalization.partials.item-decision-lines', ['decisions' => $ekstra, 'withReason' => true, 'campuran' => $campuran])
                </div>
            @endif
        </div>
    </div>
@elseif ($state === 'rejected' && $rejectedApprovals->isNotEmpty())
    {{-- Data lama sebelum tabel keputusan dipakai: alasan diambil dari baris penolakan. --}}
    <div class="mt-4 min-w-0 space-y-2" data-rejection-reason>
        @foreach ($rejectedApprovals as $rejected)
            <div class="min-w-0 rounded-r-[8px] rounded-l-[2px] border-l-2 px-4 py-3 {{ $archived ? 'border-border bg-bg-hover' : 'border-status-danger/60 bg-status-danger/[0.07]' }}">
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
                    <p class="mt-2 whitespace-pre-line break-words text-sm leading-6 {{ $archived ? 'text-text-secondary' : 'text-text-primary' }}">{{ $rejected->alasan }}</p>
                @endif
            </div>
        @endforeach
    </div>
@endif

@if ($state === 'approved' && $d['deciderName'])
    <p class="mt-4 flex items-start gap-1.5 text-xs leading-5 text-text-secondary" data-final-decider>
        <x-icon name="circle-check" class="mt-0.5 shrink-0 text-[14px] text-status-success" />
        <span>Disetujui oleh <span class="font-semibold text-text-primary">{{ $d['deciderName'] }}</span>@if ($d['deciderAt']) · {{ $fmtTime($d['deciderAt']) }}@endif</span>
    </p>
    @if ($ekstra->isNotEmpty())
        <div class="mt-2 space-y-1">
            @include('finalization.partials.item-decision-lines', ['decisions' => $ekstra, 'withReason' => true, 'campuran' => $campuran])
        </div>
    @endif
@endif

@if ($state === 'submitted')
    @if ($archived)
        <p class="mt-4 text-xs text-text-secondary" data-final-archived>Berkas diarsipkan. Program sudah Selesai; tidak ada keputusan yang ditagih.</p>
    @else
        <p class="mt-4 break-words text-xs leading-5 text-text-secondary" data-pending-reviewers>
            Menunggu keputusan{{ $d['pendingNames'] !== '' ? ': '.$d['pendingNames'] : ' dosen terkait' }}{{ $d['pendingNames'] !== '' && str_ends_with($d['pendingNames'], '.') ? '' : '.' }}
        </p>
    @endif
    @if ($ekstra->isNotEmpty())
        <div class="mt-2 space-y-1">
            @include('finalization.partials.item-decision-lines', ['decisions' => $ekstra, 'withReason' => true, 'campuran' => $campuran])
        </div>
    @endif
    @unless ($archived)
        <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2">
            <button type="submit" form="tarik-{{ $item }}" class="btn-ghost inline-flex shrink-0 items-center gap-2 px-3 py-1.5 text-sm font-semibold {{ $focusRing }}" data-final-withdraw>
                <x-icon name="undo-2" class="icon-sm" />
                Tarik kiriman
            </button>
            <p class="wrap-anywhere min-w-0 text-xs leading-5 text-text-secondary">Ada yang salah? Tarik untuk memperbaikinya, selama belum diputuskan dosen.</p>
        </div>
    @endunless
@endif

@if (count($sebelumnya) > 0)
    {{-- Riwayat dilipat: yang perlu dikerjakan sekarang ada di kotak keputusan di atas. --}}
    <details class="group/history mt-3 min-w-0 rounded-control border border-border bg-bg-base" data-decision-history>
        <summary class="flex cursor-pointer list-none items-center gap-2 px-3.5 py-2.5 text-xs font-medium text-text-secondary hover:bg-bg-hover/40 [&::-webkit-details-marker]:hidden {{ $focusRing }}">
            <x-icon name="history" class="icon-sm shrink-0" />
            <span class="min-w-0 flex-1">Pengiriman sebelumnya ({{ count($sebelumnya) }})</span>
            <x-icon name="chevron-down" class="icon-sm shrink-0 transition group-open/history:rotate-180" />
        </summary>
        <div class="border-t border-border">
            @foreach (array_reverse($sebelumnya) as $r)
                @php
                    $rk = $r['keputusan'];
                    $rkDitolak = $rk && in_array($rk->action, [
                        \App\Models\FinalizationDecision::ACTION_REJECTED,
                        \App\Models\FinalizationDecision::ACTION_REVISION_REQUESTED,
                    ], true);
                @endphp
                <div class="border-b border-border px-3.5 py-3 last:border-b-0">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                        <span class="text-xs font-semibold text-text-primary">Pengiriman ke-{{ $r['nomor'] }}</span>
                        @if ($rk)
                            <span class="inline-flex items-center gap-1 text-xs font-medium {{ $rkDitolak ? 'text-status-danger' : 'text-text-secondary' }}">
                                <x-icon :name="$rk->action === \App\Models\FinalizationDecision::ACTION_REJECTED ? 'circle-x' : ($rkDitolak ? 'message-square-warning' : 'circle-check')" class="text-[14px]" />
                                {{ $actionLabels[$rk->action] ?? ucfirst($rk->action) }}
                            </span>
                            @if ($rk->created_at)
                                <span class="ml-auto shrink-0 text-xs tabular-nums text-text-secondary">{{ $fmtTime($rk->created_at) }}</span>
                            @endif
                        @endif
                    </div>
                    @if ($rk)
                        <p class="mt-0.5 text-xs text-text-secondary">
                            {{ $actorName($rk) }}@if (! empty($r['dikirim_at'])) · dikirim {{ $fmtTime($r['dikirim_at']) }}@endif
                        </p>
                        @if (filled($rk->alasan))
                            <p class="mt-1.5 whitespace-pre-line break-words text-sm leading-6 text-text-primary">{{ $rk->alasan }}</p>
                        @endif
                    @endif
                    @if ($r['decisions']->count() > 1)
                        <div class="mt-2 space-y-1 border-t border-border pt-2">
                            @include('finalization.partials.item-decision-lines', ['decisions' => $r['decisions']->reject(fn ($x) => $x->is($rk))->values(), 'withReason' => true, 'campuran' => $r['decisions']->pluck('item')->unique()->count() > 1])
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </details>
@endif
