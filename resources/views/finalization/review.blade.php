@extends('layouts.app')

@section('title', 'Review Finalisasi')

@section('content')
@php
    $completion = app(\App\Services\TaCompletionService::class);
    $stateChip = [
        'empty' => 'bg-bg-hover text-text-secondary',
        'draft' => 'bg-bg-hover text-text-secondary',
        'submitted' => 'bg-status-pending/10 text-status-pending',
        'approved' => 'bg-status-success/10 text-status-success',
        'rejected' => 'bg-status-danger/10 text-status-danger',
    ];
    $focusRing = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';
    $tzLabel = config('app.timezone') === 'Asia/Jakarta' ? 'WIB' : (string) config('app.timezone');
    $fmtTime = fn ($dt) => $dt
        ? $dt->copy()->timezone(config('app.timezone'))->locale('id')->translatedFormat('d M Y H:i').' '.$tzLabel
        : '-';
    $actorName = function ($decision) {
        if (! $decision) {
            return 'Dosen';
        }

        return method_exists($decision, 'actorName')
            ? $decision->actorName()
            : ($decision->user?->name ?? 'Dosen');
    };
    $actionLabels = [
        \App\Models\FinalizationDecision::ACTION_APPROVED => 'Disetujui',
        \App\Models\FinalizationDecision::ACTION_REJECTED => 'Ditolak',
        \App\Models\FinalizationDecision::ACTION_REVISION_REQUESTED => 'Diminta revisi',
    ];
@endphp
<div class="mx-auto max-w-5xl min-w-0 space-y-5">
    @if ($errors->any())
        <div class="rounded-card border border-status-danger/40 bg-status-danger/10 px-4 py-3 text-sm text-status-danger" role="alert">
            <ul class="list-disc space-y-1 pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="text-xs font-semibold uppercase tracking-widest text-brand">Tahap penyelesaian</p>
            <h1 class="mt-1 font-heading text-2xl font-bold text-text-primary">Review Finalisasi</h1>
            <p class="mt-1 text-sm text-text-secondary">Berkas finalisasi mahasiswa yang Anda bimbing atau uji dan perlu diperiksa atau sudah diputuskan. Cukup satu keputusan dosen terkait untuk tiap berkas.</p>
        </div>
        <a href="{{ route('dashboard') }}" class="btn-ghost inline-flex items-center px-4 py-2 text-sm font-medium {{ $focusRing }}">← Dashboard</a>
    </div>

    @if ($finalizations->isEmpty())
        <div class="card px-6 py-10 text-center">
            <span class="material-symbols-outlined icon-lg text-text-secondary" aria-hidden="true">task_alt</span>
            <h2 class="mt-2 font-heading text-lg font-semibold text-text-primary">Belum ada finalisasi untuk direview</h2>
            <p class="mt-1 text-sm text-text-secondary">Berkas finalisasi mahasiswa yang Anda bimbing atau uji akan muncul di sini setelah mereka mengirimkannya.</p>
        </div>
    @else
        @foreach ($finalizations as $f)
            @php
                $ta = $f->mahasiswaTa;
                $items = $f->items();
                $isFinal = $ta?->isFinalFase() ?? false;
                $awaiting = $ta ? $f->itemsAwaiting($user) : [];
                $approvedCount = collect($items)->filter(fn ($item) => $f->{$item.'_status'} === \App\Models\ThesisFinalization::STATUS_APPROVED)->count();
                $totalItems = count($items);
                $persen = $totalItems > 0 ? (int) round($approvedCount / $totalItems * 100) : 0;
                $canSet = $ta && $completion->canSetSelesai($user, $ta);
                $complete = $ta && $completion->finalizationComplete($ta);
                $isPembimbing = $ta && $ta->isPembimbing($user);
                $archivedCount = $isFinal
                    ? collect($items)->filter(fn ($item) => in_array($f->itemState($item), ['submitted', 'rejected'], true))->count()
                    : 0;
                $decisions = $f->decisions
                    ->sortBy(fn ($d) => (($d->created_at?->getTimestamp() ?? 0) * 1000000) + ($d->id ?? 0))
                    ->values();
            @endphp
            @if ($ta)
                <section id="finalisasi-{{ $f->id }}" class="card min-w-0 space-y-4 p-5 sm:p-6" data-finalization-id="{{ $f->id }}" data-final-state="{{ $isFinal ? 'selesai' : 'aktif' }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="font-heading text-lg font-bold text-text-primary">{{ $ta->mahasiswa?->name ?? 'Mahasiswa' }}</h2>
                            <p class="mt-0.5 text-sm text-text-secondary">{{ $ta->jenisLabel() }} · {{ $ta->judul_ta ?: $ta->tempat_kp ?: 'Judul belum diisi' }}</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($f->nilai)
                                <span class="text-sm font-bold text-brand">Nilai: {{ number_format($f->nilai, 2) }}</span>
                            @endif
                            @if ($canSet)
                                <a href="{{ route($ta->isKp() ? 'mahasiswa-kp.show' : 'mahasiswa-ta.show', $ta) }}" class="text-sm font-semibold text-brand hover:underline {{ $focusRing }}">Lihat program</a>
                            @endif
                        </div>
                    </div>

                    <div>
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <p class="text-sm font-semibold text-text-primary">{{ $approvedCount }} dari {{ $totalItems }} berkas disetujui</p>
                            @if (count($awaiting) > 0)
                                <p class="text-xs font-semibold text-status-pending">{{ count($awaiting) }} berkas menunggu persetujuan Anda</p>
                            @elseif ($isFinal && $archivedCount > 0)
                                <p class="text-xs font-semibold text-text-secondary" data-review-archived>{{ $archivedCount }} berkas diarsipkan; program sudah Selesai</p>
                            @endif
                        </div>
                        <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-bg-hover" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $totalItems }}" aria-valuenow="{{ $approvedCount }}" aria-label="Progres persetujuan berkas finalisasi">
                            <div class="h-full rounded-full bg-status-success" style="width: {{ $persen }}%"></div>
                        </div>
                        @if ($f->siap_jilid_at && ! $isFinal)
                            <p class="mt-2 text-xs text-text-secondary" data-review-siap-jilid>Mahasiswa menyatakan siap dijilid · {{ $fmtTime($f->siap_jilid_at) }}</p>
                        @endif
                    </div>

                    <div class="space-y-2">
                        @foreach ($items as $item)
                            @php
                                $state = $f->itemState($item);
                                $label = $f->itemLabel($item);
                                $isFile = in_array($item, \App\Models\ThesisFinalization::FILE_ITEMS, true);
                                $isAwaiting = in_array($item, $awaiting, true);
                                $itemApprovals = $f->approvals->where('item', $item);
                                $itemDecisions = $decisions->where('item', $item)->values();
                                $lastDecision = $itemDecisions->last();
                                $lastRejectedDecision = $itemDecisions
                                    ->whereIn('action', [\App\Models\FinalizationDecision::ACTION_REJECTED, \App\Models\FinalizationDecision::ACTION_REVISION_REQUESTED])
                                    ->last();
                                $fallbackApproval = $itemApprovals
                                    ->whereIn('status', ['approved', 'rejected'])
                                    ->sortByDesc(fn ($a) => (($a->updated_at?->getTimestamp() ?? 0) * 1000000) + ($a->id ?? 0))
                                    ->first();
                                $fallbackDeciderName = $fallbackApproval?->pembimbing?->name
                                    ?? (in_array($state, ['approved', 'rejected'], true) && $itemApprovals->isNotEmpty() ? 'Dosen' : null);
                                $deciderName = $lastDecision ? $actorName($lastDecision) : $fallbackDeciderName;
                                $deciderAt = $lastDecision?->created_at ?? $fallbackApproval?->updated_at;
                                $approverId = null;
                                if ($state === 'approved') {
                                    $approvedDecision = $itemDecisions
                                        ->where('action', \App\Models\FinalizationDecision::ACTION_APPROVED)
                                        ->last();
                                    $approverId = $approvedDecision?->user_id
                                        ?? $f->{$item.'_approved_by_id'}
                                        ?? $itemApprovals->where('status', 'approved')->sortByDesc(fn ($a) => (($a->updated_at?->getTimestamp() ?? 0) * 1000000) + ($a->id ?? 0))->first()?->pembimbing_id;
                                }
                                $until = $state === 'approved' ? $f->reopenUntil($item) : null;
                                $canReopen = $state === 'approved' && $f->canReopen($user, $item);
                                $archived = $isFinal && in_array($state, ['submitted', 'rejected'], true);
                                $displayLabel = $label.($isFile ? ' (PDF)' : '');
                            @endphp
                            <div class="rounded-control border border-border bg-bg-panel p-3 sm:p-4" data-review-item="{{ $item }}" data-state="{{ $state }}" @if ($archived) data-archived="1" @endif>
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="flex min-w-0 flex-wrap items-center gap-2">
                                            <span class="text-sm font-semibold text-text-primary">{{ $displayLabel }}</span>
                                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $archived ? 'bg-bg-hover text-text-secondary' : ($stateChip[$state] ?? 'bg-bg-hover text-text-secondary') }}" data-review-chip="{{ $archived ? 'archived' : $state }}">
                                                {{ $archived ? 'Diarsipkan' : (\App\Models\ThesisFinalization::STATE_LABELS[$state] ?? $state) }}
                                            </span>
                                        </div>
                                        @if (in_array($state, ['approved', 'rejected'], true) && $deciderName)
                                            <p class="mt-1 text-xs text-text-secondary" data-review-decider>
                                                @if ($state === 'approved')
                                                    Disetujui oleh <span class="font-semibold text-text-primary">{{ $deciderName }}</span>
                                                @elseif ($archived)
                                                    Keputusan terakhir oleh <span class="font-semibold text-text-primary">{{ $deciderName }}</span>
                                                @else
                                                    Perlu perbaikan oleh <span class="font-semibold text-text-primary">{{ $deciderName }}</span>
                                                @endif
                                                @if ($deciderAt)
                                                    · {{ $fmtTime($deciderAt) }}
                                                @endif
                                            </p>
                                        @endif
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        @if ($isFile && $f->itemFilled($item))
                                            <a href="{{ route('finalization.file', [$f, $item]) }}" target="_blank" rel="noopener noreferrer" class="text-xs font-semibold text-brand hover:underline {{ $focusRing }}">Lihat PDF</a>
                                        @endif
                                    </div>
                                </div>

                                <div class="mt-2 text-sm">
                                    @if ($isFile)
                                        @if ($f->itemFilled($item))
                                            <p class="truncate text-text-secondary">{{ $f->{$item.'_original_name'} ?: basename($f->{$item.'_path'}) }}</p>
                                        @else
                                            <p class="text-text-secondary">Belum ada berkas.</p>
                                        @endif
                                    @elseif (filled($f->{$item}))
                                        <details>
                                            <summary class="cursor-pointer text-xs font-semibold text-brand {{ $focusRing }}">Lihat isi</summary>
                                            <p class="mt-1 whitespace-pre-line text-sm text-text-primary">{{ $f->{$item} }}</p>
                                        </details>
                                    @else
                                        <p class="text-text-secondary">Belum ada isi.</p>
                                    @endif
                                    @if ($state === 'submitted' && ! $archived)
                                        <p class="mt-1 text-xs text-text-secondary" data-review-pending>
                                            @if ($isAwaiting)
                                                Menunggu keputusan Anda.
                                            @else
                                                Menunggu keputusan dosen terkait.
                                            @endif
                                        </p>
                                    @elseif ($archived && $state === 'submitted')
                                        <p class="mt-1 text-xs text-text-secondary" data-review-archived-pending>Berkas diarsipkan. Program sudah Selesai; tidak ada keputusan yang ditagih.</p>
                                    @endif
                                </div>

                                @if ($state === 'rejected')
                                    @if ($archived)
                                        <div class="mt-2 space-y-1">
                                            @if ($lastRejectedDecision)
                                                <p class="rounded-control border-l-4 border-border bg-bg-hover px-3 py-1.5 text-xs text-text-secondary">
                                                    <span class="font-semibold">{{ $actorName($lastRejectedDecision) }}@if ($lastRejectedDecision->created_at) · {{ $fmtTime($lastRejectedDecision->created_at) }}@endif · Riwayat permintaan perbaikan:</span>
                                                    {{ $lastRejectedDecision->alasan }}
                                                </p>
                                            @else
                                                @foreach ($itemApprovals->where('status', 'rejected') as $rejected)
                                                    <p class="rounded-control border-l-4 border-border bg-bg-hover px-3 py-1.5 text-xs text-text-secondary">
                                                        <span class="font-semibold">{{ $rejected->pembimbing?->name ?? 'Dosen' }}@if ($rejected->updated_at) · {{ $fmtTime($rejected->updated_at) }}@endif:</span>
                                                        {{ $rejected->alasan }}
                                                    </p>
                                                @endforeach
                                            @endif
                                        </div>
                                    @else
                                        <div class="mt-2 space-y-1" data-review-rejection>
                                            @if ($lastRejectedDecision)
                                                <p class="rounded-control border-l-4 border-status-danger bg-status-danger/10 px-3 py-1.5 text-xs text-status-danger">
                                                    <span class="font-semibold">{{ $actorName($lastRejectedDecision) }}@if ($lastRejectedDecision->created_at) · {{ $fmtTime($lastRejectedDecision->created_at) }}@endif · {{ $actionLabels[$lastRejectedDecision->action] ?? 'Perlu perbaikan' }}:</span>
                                                    {{ $lastRejectedDecision->alasan }}
                                                </p>
                                            @else
                                                @foreach ($itemApprovals->where('status', 'rejected') as $rejected)
                                                    <p class="rounded-control border-l-4 border-status-danger bg-status-danger/10 px-3 py-1.5 text-xs text-status-danger">
                                                        <span class="font-semibold">{{ $rejected->pembimbing?->name ?? 'Dosen' }}@if ($rejected->updated_at) · {{ $fmtTime($rejected->updated_at) }}@endif:</span>
                                                        {{ $rejected->alasan }}
                                                    </p>
                                                @endforeach
                                            @endif
                                        </div>
                                    @endif
                                @endif

                                @if ($itemDecisions->isNotEmpty())
                                    <div class="mt-2 rounded-control border border-border bg-bg-surface px-3 py-2" data-review-history>
                                        <p class="text-[11px] font-semibold uppercase tracking-wide text-text-secondary">Riwayat keputusan</p>
                                        <ul class="mt-1 space-y-0.5 text-xs text-text-secondary">
                                            @foreach ($itemDecisions as $decision)
                                                <li>
                                                    <span class="font-medium text-text-primary">{{ $actorName($decision) }}</span>
                                                    · {{ $actionLabels[$decision->action] ?? ucfirst($decision->action) }}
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

                                @if ($state === 'approved')
                                    @if ($canReopen)
                                        <div class="mt-3 rounded-control border border-brand/30 bg-brand/[0.06] p-3" data-reopen-box>
                                            <p class="text-xs font-semibold text-text-primary">Minta perbaikan · batas permintaan {{ $fmtTime($until) }}</p>
                                            <p class="mt-1 text-xs text-text-secondary">
                                                Tindakan ini mengubah {{ $displayLabel }} menjadi <strong class="font-semibold text-text-primary">Perlu diperbaiki</strong>.
                                                Mahasiswa perlu mengirim versi baru dan dosen terkait mengambil keputusan ulang; berkas lain tetap utuh.
                                                Bila program sudah Selesai, status Selesai dibatalkan dan program kembali ke tahap {{ $ta->isKp() ? 'Seminar KP' : 'Sidang' }}.
                                            </p>
                                            <form method="POST" action="{{ route('finalization.unlock', [$f, $item]) }}" class="mt-2 space-y-2" data-reopen-form>
                                                @csrf
                                                <label for="unlock-alasan-{{ $f->id }}-{{ $item }}" class="block text-xs font-semibold text-text-secondary">Alasan permintaan revisi {{ $label }} (5–1000 karakter)</label>
                                                <textarea id="unlock-alasan-{{ $f->id }}-{{ $item }}" name="alasan" rows="2" required minlength="5" maxlength="1000" placeholder="Jelaskan alasan perbaikan yang diperlukan..." class="w-full rounded-control border border-border bg-bg-surface px-3 py-1.5 text-xs text-text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand"></textarea>
                                                <button type="submit" class="rounded-control border border-status-danger/40 bg-status-danger/10 px-3 py-1.5 text-xs font-semibold text-status-danger hover:bg-status-danger/20 {{ $focusRing }}">Minta perbaikan</button>
                                            </form>
                                        </div>
                                    @else
                                        @php
                                            $isOwnApproval = $approverId !== null && (int) $approverId === (int) $user->id;
                                        @endphp
                                        @if ($until === null)
                                            <p class="mt-2 text-xs text-text-secondary" data-reopen-unavailable>Tanggal persetujuan pertama tidak tersedia; permintaan revisi tidak dibuka.</p>
                                        @elseif (now()->startOfSecond()->greaterThan($until->copy()->startOfSecond()))
                                            <p class="mt-2 text-xs text-text-secondary" data-reopen-expired>Permintaan revisi kedaluwarsa: jendela ditutup pada {{ $fmtTime($until) }}.</p>
                                        @elseif ($isOwnApproval)
                                            <p class="mt-2 text-xs text-text-secondary" data-reopen-self>Anda pemberi persetujuan {{ mb_strtolower($label) }}; dosen lain yang terkait dapat meminta revisi sampai {{ $fmtTime($until) }}.</p>
                                        @else
                                            <p class="mt-2 text-xs text-text-secondary" data-reopen-unavailable>Permintaan revisi tidak tersedia untuk berkas ini.</p>
                                        @endif
                                    @endif
                                @endif

                                @if ($isAwaiting && ! $isFinal)
                                    <div class="mt-3 flex flex-wrap items-start gap-3 border-t border-border pt-3">
                                        <form method="POST" action="{{ route('finalization.approve', [$f, $item]) }}">
                                            @csrf
                                            <input type="hidden" name="versi[{{ $item }}]" value="{{ $f->versiKiriman($item) }}">
                                            <button type="submit" class="btn-ghost inline-flex items-center px-3 py-1.5 text-xs font-semibold {{ $focusRing }}">Setujui</button>
                                        </form>
                                        <form method="POST" action="{{ route('finalization.reject', [$f, $item]) }}" class="flex min-w-0 flex-1 flex-wrap items-start gap-2">
                                            @csrf
                                            <input type="hidden" name="versi[{{ $item }}]" value="{{ $f->versiKiriman($item) }}">
                                            <div class="min-w-[12rem] flex-1">
                                                <label for="alasan-{{ $f->id }}-{{ $item }}" class="sr-only">Alasan penolakan {{ $label }}</label>
                                                <input type="text" id="alasan-{{ $f->id }}-{{ $item }}" name="alasan" required minlength="5" maxlength="1000" placeholder="Alasan penolakan (min. 5 karakter)..." class="w-full rounded-control border border-border bg-bg-surface px-3 py-1.5 text-xs text-text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">
                                                @error('alasan')
                                                    <p class="mt-1 text-xs text-status-danger" role="alert">{{ $message }}</p>
                                                @enderror
                                            </div>
                                            <button type="submit" class="rounded-control bg-status-danger/10 px-3 py-1.5 text-xs font-semibold text-status-danger hover:bg-status-danger/20 {{ $focusRing }}">Tolak…</button>
                                        </form>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>

                    @if (! $isFinal && count($awaiting) > 1)
                        <form method="POST" action="{{ route('finalization.approve-all', $f) }}">
                            @csrf
                            @foreach ($awaiting as $item)
                                <input type="hidden" name="versi[{{ $item }}]" value="{{ $f->versiKiriman($item) }}">
                            @endforeach
                            <button type="submit" class="btn-primary inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold {{ $focusRing }}">
                                Setujui semua yang menunggu ({{ count($awaiting) }})
                            </button>
                        </form>
                    @endif

                    @if ($isPembimbing)
                        <form method="POST" action="{{ route('finalization.nilai', $f) }}" class="flex flex-wrap items-end gap-2 border-t border-border pt-3">
                            @csrf
                            <div>
                                <label for="nilai-{{ $f->id }}" class="mb-1 block text-xs font-semibold text-text-secondary">Nilai Akhir</label>
                                <input type="number" id="nilai-{{ $f->id }}" name="nilai" min="0" max="100" step="0.01" value="{{ $f->nilai }}" class="w-32 rounded-control border border-border bg-bg-surface px-3.5 py-2 text-sm text-text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">
                            </div>
                            <button type="submit" class="btn-ghost inline-flex items-center px-4 py-2 text-sm font-semibold {{ $focusRing }}">Simpan Nilai</button>
                        </form>
                    @else
                        <p class="border-t border-border pt-3 text-xs text-text-secondary">Nilai akhir hanya dapat diisi oleh pembimbing program.</p>
                    @endif

                    <div class="rounded-control border border-border bg-bg-panel p-4">
                        <h3 class="font-heading text-sm font-semibold text-text-primary">Status penyelesaian</h3>
                        @if ($ta->isFinalFase())
                            <p class="mt-1 text-sm text-text-primary">
                                @if ($ta->selesai_at)
                                    Selesai sejak {{ $ta->selesai_at->locale('id')->translatedFormat('d M Y') }}.
                                @else
                                    Program sudah berstatus Selesai.
                                @endif
                            </p>
                            <p class="mt-1 text-xs text-text-secondary">
                                @if ($ta->selesai_cara === \App\Models\MahasiswaTa::SELESAI_DITETAPKAN)
                                    Ditetapkan oleh {{ $ta->selesaiOleh?->name ?? 'dosen' }}{{ str_ends_with($ta->selesaiOleh?->name ?? 'dosen', '.') ? '' : '.' }}
                                @elseif ($ta->selesai_cara === \App\Models\MahasiswaTa::SELESAI_FINALISASI)
                                    Otomatis setelah semua berkas finalisasi disetujui.
                                @else
                                    Status Selesai sudah tercatat.
                                @endif
                                @if (filled($ta->selesai_catatan))
                                    Catatan: {{ $ta->selesai_catatan }}
                                @endif
                            </p>
                            @if ($archivedCount > 0)
                                <p class="mt-1 text-xs text-text-secondary">Sisa {{ $archivedCount }} berkas diarsipkan karena program sudah Selesai dan tidak ditagih.</p>
                            @endif
                            @if ($canSet)
                                <form method="POST" action="{{ route('mahasiswa-ta.selesai.batal', $ta) }}" class="mt-3">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn-ghost inline-flex items-center px-4 py-2 text-sm font-semibold {{ $focusRing }}">Batalkan status selesai</button>
                                </form>
                            @endif
                        @elseif ($canSet)
                            <p class="mt-1 text-xs text-text-secondary">
                                Pembimbing atau penguji dapat menetapkan program selesai. Catatan wajib diisi bila berkas finalisasi belum semuanya disetujui{{ $complete ? ' (saat ini opsional karena semua berkas sudah disetujui)' : '' }}.
                            </p>
                            <form method="POST" action="{{ route('mahasiswa-ta.selesai', $ta) }}" class="mt-3 space-y-2">
                                @csrf
                                <div>
                                    <label for="catatan-{{ $f->id }}" class="mb-1 block text-xs font-semibold text-text-secondary">
                                        Catatan {{ $complete ? '(opsional)' : '(wajib bila berkas belum lengkap)' }}
                                    </label>
                                    <textarea id="catatan-{{ $f->id }}" name="catatan" rows="2" maxlength="1000" class="w-full rounded-control border border-border bg-bg-surface px-3.5 py-2 text-sm text-text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand" placeholder="Alasan penetapan status selesai...">{{ old('catatan') }}</textarea>
                                    @error('catatan')
                                        <p class="mt-1 text-xs text-status-danger" role="alert">{{ $message }}</p>
                                    @enderror
                                </div>
                                <button type="submit" class="btn-ghost inline-flex items-center px-4 py-2 text-sm font-semibold {{ $focusRing }}">Tetapkan selesai</button>
                            </form>
                        @endif
                    </div>
                </section>
            @endif
        @endforeach
    @endif
</div>
@endsection
