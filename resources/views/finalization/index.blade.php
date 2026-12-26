@extends('layouts.app')

@section('title', 'Finalisasi '.$mahasiswaTa->jenisLabel())

@section('content')
@php
    $jenisLabel = $mahasiswaTa->jenisLabel();
    $items = $finalization->items();
    $approvedCount = collect($items)->filter(fn ($item) => $finalization->{$item.'_status'} === \App\Models\ThesisFinalization::STATUS_APPROVED)->count();
    $totalItems = count($items);
    $persen = $totalItems > 0 ? (int) round($approvedCount / $totalItems * 100) : 0;
    $isFinished = $mahasiswaTa->isFinalFase();
    $canEdit = fn (string $item) => ! $isFinished && in_array($finalization->itemState($item), ['empty', 'draft', 'rejected'], true);
    $editableItems = collect($items)->filter(fn ($item) => $canEdit($item));
    $submittedItems = collect($items)->filter(fn ($item) => $finalization->itemState($item) === 'submitted');
    $archivedCount = $isFinished
        ? collect($items)->filter(fn ($item) => in_array($finalization->itemState($item), ['submitted', 'rejected'], true))->count()
        : 0;
    $decisions = $finalization->decisions
        ->sortBy(fn ($d) => (($d->created_at?->getTimestamp() ?? 0) * 1000000) + ($d->id ?? 0))
        ->values();
    $tzLabel = config('app.timezone') === 'Asia/Jakarta' ? 'WIB' : (string) config('app.timezone');
    $fmtTime = fn ($dt) => $dt
        ? $dt->copy()->timezone(config('app.timezone'))->locale('id')->translatedFormat('d M Y H:i').' '.$tzLabel
        : '';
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
    $stateChip = [
        'empty' => 'bg-bg-hover text-text-secondary',
        'draft' => 'bg-bg-hover text-text-secondary',
        'submitted' => 'bg-status-pending/10 text-status-pending',
        'approved' => 'bg-status-success/10 text-status-success',
        'rejected' => 'bg-status-danger/10 text-status-danger',
    ];
    $focusRing = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';
    $lastReminded = $finalization->last_reminded_at;
    $remindAvailableAt = $lastReminded?->copy()->addDay();
    $canRemindNow = ! $remindAvailableAt || now()->greaterThanOrEqualTo($remindAvailableAt);
@endphp
<div class="mx-auto max-w-4xl min-w-0 space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="text-xs font-semibold uppercase tracking-widest text-brand">Tahap penyelesaian</p>
            <h1 id="finalisasi-heading" class="mt-1 font-heading text-2xl font-bold text-text-primary">Finalisasi {{ $jenisLabel }}</h1>
            @unless ($isFinished)
                <p class="mt-1 max-w-3xl text-sm text-text-secondary" data-final-intro>
                    Unggah versi final yang <strong class="font-semibold text-text-primary">siap dijilid (camera-ready)</strong>: tidak ada lagi revisi, catatan, atau coretan.
                    Setelah semua berkas disetujui dosen, status {{ $jenisLabel }} Anda otomatis Selesai.
                </p>
            @endunless
        </div>
        <a href="{{ route('dashboard') }}" class="btn-ghost inline-flex items-center px-4 py-2 text-sm font-medium {{ $focusRing }}">← Dashboard</a>
    </div>

    @if ($errors->any())
        <div class="rounded-control border border-status-danger/30 bg-status-danger/10 px-4 py-3 text-sm text-status-danger" role="alert">
            <ul class="list-disc space-y-1 pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($isFinished)
        <div class="rounded-card border border-status-success/30 bg-status-success/10 p-5" role="status" data-final-status="selesai">
            <div class="flex items-start gap-3">
                <span class="material-symbols-outlined icon-md text-status-success" aria-hidden="true">task_alt</span>
                <div class="min-w-0">
                    <h2 class="font-heading text-lg font-bold text-status-success">Selesai</h2>
                    <p class="mt-1 text-sm text-text-primary">
                        @if ($mahasiswaTa->selesai_at)
                            Program {{ $jenisLabel }} dinyatakan selesai pada
                            {{ $mahasiswaTa->selesai_at->locale('id')->translatedFormat('d M Y') }}.
                        @else
                            Program {{ $jenisLabel }} sudah berstatus selesai.
                        @endif
                    </p>
                    @if ($mahasiswaTa->selesai_cara === \App\Models\MahasiswaTa::SELESAI_DITETAPKAN)
                        <p class="mt-1 text-sm text-text-secondary">
                            Ditetapkan oleh {{ $mahasiswaTa->selesaiOleh?->name ?? 'dosen' }}{{ str_ends_with($mahasiswaTa->selesaiOleh?->name ?? 'dosen', '.') ? '' : '.' }}
                            @if (filled($mahasiswaTa->selesai_catatan))
                                Catatan: {{ $mahasiswaTa->selesai_catatan }}
                            @endif
                        </p>
                    @elseif ($mahasiswaTa->selesai_cara === \App\Models\MahasiswaTa::SELESAI_FINALISASI)
                        <p class="mt-1 text-sm text-text-secondary">Otomatis setelah semua berkas disetujui.</p>
                    @endif
                    <p class="mt-2 text-xs text-text-secondary">
                        Program sudah Selesai. Sisa berkas yang masih dalam proses atau ditolak diarsipkan dan tidak ditagih; riwayat keputusan tetap tersimpan. Berkas tidak dapat dikirim ulang; bila dosen lain meminta perbaikan atas berkas yang disetujui, status Selesai akan dibuka kembali dan Anda dapat mengirim versi perbaikan.
                    </p>
                </div>
            </div>
        </div>
    @endif

    @if ($finalization->nilai)
        <div class="card p-5">
            <h2 class="font-heading text-sm font-semibold text-text-primary">Nilai Akhir</h2>
            <p class="mt-1 font-heading text-3xl font-bold text-brand">{{ number_format($finalization->nilai, 2) }}</p>
        </div>
    @endif

    <section class="card p-5" aria-labelledby="finalisasi-progres-heading">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="finalisasi-progres-heading" class="font-heading text-base font-semibold text-text-primary">
                {{ $approvedCount }} dari {{ $totalItems }} berkas disetujui
            </h2>
            <span class="text-xs text-text-secondary">
                @if ($isFinished)
                    @if ($archivedCount > 0)
                        {{ $archivedCount }} berkas diarsipkan; program sudah Selesai
                    @elseif ($approvedCount === $totalItems && $totalItems > 0)
                        Semua berkas sudah disetujui
                    @else
                        Program sudah Selesai
                    @endif
                @elseif ($approvedCount === $totalItems && $totalItems > 0)
                    Semua berkas sudah disetujui
                @elseif ($approvedCount === 0)
                    Belum ada berkas yang disetujui
                @else
                    @php
                        $__counts = $finalization->stateCounts();
                    @endphp
                    {{ collect([
                        ($__counts['submitted'] ?? 0) ? ($__counts['submitted'] ?? 0).' menunggu persetujuan' : null,
                        ($__counts['rejected'] ?? 0) ? ($__counts['rejected'] ?? 0).' perlu diperbaiki' : null,
                        (($__counts['empty'] ?? 0) + ($__counts['draft'] ?? 0)) ? (($__counts['empty'] ?? 0) + ($__counts['draft'] ?? 0)).' belum dikirim' : null,
                    ])->filter()->join(' · ') }}
                @endif
            </span>
        </div>
        <div class="mt-3 h-2 w-full overflow-hidden rounded-full bg-bg-hover" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $totalItems }}" aria-valuenow="{{ $approvedCount }}" aria-label="Progres persetujuan berkas finalisasi">
            <div class="h-full rounded-full bg-status-success" style="width: {{ $persen }}%"></div>
        </div>
    </section>

    @if (! $isFinished && $submittedItems->isNotEmpty())
        <section class="card p-5" data-reminder-section aria-labelledby="reminder-heading">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 id="reminder-heading" class="font-heading text-base font-semibold text-text-primary">Ingatkan dosen</h2>
                    <p class="mt-1 max-w-2xl text-sm text-text-secondary">
                        {{ $submittedItems->count() }} berkas masih menunggu keputusan dosen terkait. Pengingat dikirim melalui aplikasi dan email;
                        dapat dikirim ulang paling cepat 24 jam setelah pengingat terakhir.
                    </p>
                    @if ($lastReminded)
                        <p class="mt-2 text-xs {{ $canRemindNow ? 'text-text-secondary' : 'text-status-pending' }}" data-remind-cooldown>
                            Pengingat terakhir: {{ $fmtTime($lastReminded) }}.
                            @if ($canRemindNow)
                                Pengingat berikutnya sudah dapat dikirim.
                            @else
                                Pengingat berikutnya dapat dikirim setelah {{ $fmtTime($remindAvailableAt) }}.
                            @endif
                        </p>
                    @endif
                </div>
                <form method="POST" action="{{ url('/finalisasi/'.$finalization->id.'/ingatkan') }}" class="shrink-0" data-reminder-form>
                    @csrf
                    <button type="submit" @if (! $canRemindNow) disabled data-remind-disabled @else data-remind-enabled @endif class="btn-primary inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-50 {{ $focusRing }}">
                        <span class="material-symbols-outlined icon-sm" aria-hidden="true">notifications_active</span>
                        Ingatkan dosen
                    </button>
                </form>
            </div>
        </section>
    @endif

    @if ($editableItems->isNotEmpty())
        <form method="POST" action="{{ route('finalization.store', $mahasiswaTa) }}" enctype="multipart/form-data" class="space-y-4">
            @csrf
    @endif

    <div class="space-y-3">
        @foreach ($items as $item)
            @php
                $state = $finalization->itemState($item);
                $label = $finalization->itemLabel($item);
                $isFile = in_array($item, \App\Models\ThesisFinalization::FILE_ITEMS, true);
                $editable = $canEdit($item);
                $itemApprovals = $finalization->approvals->where('item', $item);
                $rejectedApprovals = $itemApprovals->where('status', 'rejected');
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
                $archived = $isFinished && in_array($state, ['submitted', 'rejected'], true);
                $pendingNames = $state === 'submitted' && ! $archived
                    ? $finalization->pendingDosenFor($item)->pluck('name')->unique()->implode(', ')
                    : '';
                $displayLabel = $label.($isFile ? ' (PDF)' : '');
            @endphp
            <div id="finalisasi-item-{{ $item }}" class="card border p-4 sm:p-5 {{ $state === 'rejected' && ! $archived ? 'border-status-danger/40' : 'border-border' }}" data-final-item="{{ $item }}" data-state="{{ $state }}" @if ($archived) data-archived="1" @endif>
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="flex min-w-0 flex-1 items-start gap-3">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-control {{ $archived ? 'bg-bg-hover text-text-secondary' : ($state === 'approved' ? 'bg-status-success/10 text-status-success' : ($state === 'rejected' ? 'bg-status-danger/10 text-status-danger' : ($state === 'submitted' ? 'bg-status-pending/10 text-status-pending' : 'bg-bg-hover text-text-secondary'))) }}" aria-hidden="true">
                            <span class="material-symbols-outlined icon-sm">{{ $isFile ? 'picture_as_pdf' : ($item === 'abstrak' ? 'notes' : 'sell') }}</span>
                        </span>
                        <div class="min-w-0">
                            <h2 class="font-heading text-base font-semibold text-text-primary">{{ $displayLabel }}</h2>
                            @if ($editable)
                                <p id="finalisasi-help-{{ $item }}" class="mt-1 text-sm text-text-secondary" data-final-help>{{ $finalization->itemHelp($item) }}</p>
                            @endif
                            @if (in_array($state, ['approved', 'rejected'], true) && $deciderName)
                                <p class="mt-1 text-xs text-text-secondary" data-final-decider>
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
                            @elseif ($state === 'submitted')
                                @if ($archived)
                                    <p class="mt-1 text-xs text-text-secondary" data-final-archived>Berkas diarsipkan. Program sudah Selesai; tidak ada keputusan yang ditagih.</p>
                                @else
                                    <p class="mt-1 text-xs text-text-secondary" data-pending-reviewers>
                                        Menunggu keputusan{{ $pendingNames !== '' ? ': '.$pendingNames : ' dosen terkait' }}{{ $pendingNames !== '' && str_ends_with($pendingNames, '.') ? '' : '.' }}
                                    </p>
                                @endif
                            @endif
                        </div>
                    </div>
                    <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold {{ $archived ? 'bg-bg-hover text-text-secondary' : ($stateChip[$state] ?? 'bg-bg-hover text-text-secondary') }}" data-final-state-chip="{{ $archived ? 'archived' : $state }}">
                        {{ $archived ? 'Diarsipkan' : (\App\Models\ThesisFinalization::STATE_LABELS[$state] ?? $state) }}
                    </span>
                </div>

                @if ($state === 'rejected')
                    <div class="mt-3 space-y-1.5" data-rejection-reason>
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

                <div class="mt-3">
                    @if ($isFile)
                        @if ($finalization->itemFilled($item))
                            <div class="flex flex-wrap items-center gap-2 rounded-control bg-bg-panel px-3 py-2 text-sm">
                                <span class="material-symbols-outlined icon-sm text-text-secondary" aria-hidden="true">description</span>
                                <span class="min-w-0 flex-1 truncate text-text-primary">{{ $finalization->{$item.'_original_name'} ?: basename($finalization->{$item.'_path'}) }}</span>
                                <a href="{{ route('finalization.file', [$finalization, $item]) }}" target="_blank" rel="noopener noreferrer" class="text-xs font-semibold text-brand hover:underline {{ $focusRing }}">Lihat</a>
                            </div>
                            @if ($info = $finalization->fileInfo($item))
                                <p class="mt-1 text-xs text-text-secondary" data-final-file-info>Diunggah {{ $fmtTime($info['diunggah']) }} · {{ $info['ukuran'] }}</p>
                            @endif
                        @else
                            <p class="text-sm text-text-secondary">Belum ada berkas yang diunggah.</p>
                        @endif
                    @else
                        @if (filled($finalization->{$item}))
                            <div class="rounded-control bg-bg-panel px-3 py-2 text-sm text-text-primary">
                                <p class="whitespace-pre-line">{{ \Illuminate\Support\Str::limit($finalization->{$item}, 280) }}</p>
                            </div>
                        @else
                            <p class="text-sm text-text-secondary">Belum ada isi.</p>
                        @endif
                    @endif
                </div>

                @if ($state === 'submitted' && ! $archived)
                    <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2">
                        <button type="submit" form="tarik-{{ $item }}" class="btn-ghost inline-flex items-center gap-2 px-3 py-1.5 text-sm font-semibold {{ $focusRing }}" data-final-withdraw>
                            <span class="material-symbols-outlined icon-sm" aria-hidden="true">undo</span>
                            Tarik kiriman
                        </button>
                        <p class="min-w-0 flex-1 text-xs text-text-secondary">Ada yang salah? Tarik untuk memperbaikinya, selama belum diputuskan dosen.</p>
                    </div>
                @endif

                @if ($itemDecisions->isNotEmpty())
                    <div class="mt-2 rounded-control border border-border bg-bg-surface px-3 py-2" data-decision-history>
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

                @if ($editable)
                    <div class="mt-3">
                        @if ($isFile)
                            <label for="finalisasi-input-{{ $item }}" class="mb-1 block text-xs font-semibold text-text-secondary">
                                {{ $state === 'empty' ? 'Pilih '.$label.' (PDF, maks. '.\App\Models\ThesisFinalization::MAX_MB[$item].' MB)' : 'Unggah '.$label.' pengganti (PDF, maks. '.\App\Models\ThesisFinalization::MAX_MB[$item].' MB)' }}
                            </label>
                            <input type="file" id="finalisasi-input-{{ $item }}" name="{{ $item }}" aria-describedby="finalisasi-help-{{ $item }}" accept="application/pdf" class="block w-full text-sm text-text-secondary file:mr-3 file:rounded-control file:border-0 file:bg-bg-hover file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-text-primary">
                        @elseif ($item === 'abstrak')
                            <label for="finalisasi-input-{{ $item }}" class="mb-1 block text-xs font-semibold text-text-secondary">
                                {{ $state === 'empty' ? 'Tulis abstrak' : 'Perbarui abstrak' }}
                            </label>
                            <textarea id="finalisasi-input-{{ $item }}" name="abstrak" aria-describedby="finalisasi-help-abstrak" rows="5" maxlength="5000" class="w-full rounded-control border border-border bg-bg-surface px-3.5 py-2 text-sm text-text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">{{ old('abstrak', $finalization->abstrak) }}</textarea>
                        @else
                            <label for="finalisasi-input-{{ $item }}" class="mb-1 block text-xs font-semibold text-text-secondary">
                                {{ $state === 'empty' ? 'Isi '.$label : 'Perbarui '.$label }}
                            </label>
                            <input type="text" id="finalisasi-input-{{ $item }}" name="{{ $item }}" aria-describedby="finalisasi-help-{{ $item }}" maxlength="255" value="{{ old($item, $finalization->{$item}) }}" placeholder="Pisahkan dengan koma, mis. TPA, metana, mitigasi" class="w-full rounded-control border border-border bg-bg-surface px-3.5 py-2 text-sm text-text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">
                        @endif
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    @if ($editableItems->isNotEmpty())
            <fieldset class="card border border-border p-4 sm:p-5" data-final-checklist>
                <legend class="sr-only">Pernyataan siap dijilid</legend>
                <p class="font-heading text-base font-semibold text-text-primary" aria-hidden="true">Sebelum mengirim, pastikan:</p>
                <div class="mt-3 space-y-2.5">
                    @foreach (\App\Models\ThesisFinalization::pernyataanFor($mahasiswaTa) as $key => $teks)
                        <label class="flex cursor-pointer items-start gap-3 text-sm text-text-primary">
                            <input type="checkbox" name="pernyataan[]" value="{{ $key }}" required class="mt-0.5 h-4 w-4 shrink-0 accent-brand {{ $focusRing }}">
                            <span>{{ $teks }}</span>
                        </label>
                    @endforeach
                </div>
                <p class="mt-3 text-xs text-text-secondary">Belum final? Pilih Simpan draf, tidak perlu mencentang.</p>
            </fieldset>
            <div class="flex flex-wrap items-center gap-3">
                <button type="submit" name="aksi" value="kirim" class="btn-primary inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold {{ $focusRing }}">
                    Kirim untuk disetujui
                </button>
                <button type="submit" name="aksi" value="draft" formnovalidate class="btn-ghost inline-flex items-center px-4 py-2 text-sm font-semibold {{ $focusRing }}">
                    Simpan draf
                </button>
            </div>
        </form>
    @endif

    {{-- Di luar formulir utama karena form HTML tidak boleh bersarang. --}}
    @unless ($isFinished)
        @foreach ($submittedItems as $item)
            <form id="tarik-{{ $item }}" method="POST" action="{{ route('finalization.withdraw', [$finalization, $item]) }}" class="hidden" onsubmit="return confirm('Tarik kiriman ini? Berkas kembali menjadi draf dan dosen tidak bisa memeriksanya sampai Anda mengirim lagi. Isian lain yang belum disimpan akan hilang.')">
                @csrf
            </form>
        @endforeach
    @endunless
</div>
@endsection
