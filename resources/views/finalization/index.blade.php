@extends('layouts.app')

@section('title', 'Finalisasi '.$mahasiswaTa->jenisLabelLengkap())

@section('content')
@php
    $jenisLabel = $mahasiswaTa->jenisLabelLengkap();
    $isKp = $mahasiswaTa->isKp();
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
        \App\Models\FinalizationDecision::ACTION_APPROVAL_WITHDRAWN => 'Persetujuan ditarik',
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

    $fileItems = array_values(array_filter($items, fn ($item) => in_array($item, \App\Models\ThesisFinalization::FILE_ITEMS, true)));
    $textItems = array_values(array_filter($items, fn ($item) => ! in_array($item, \App\Models\ThesisFinalization::FILE_ITEMS, true)));
    $hasEditable = $editableItems->isNotEmpty();
    $ringCircumference = 175.93;
    $ringStyle = 'stroke-dasharray: '.$ringCircumference.'; stroke-dashoffset: '.round($ringCircumference * (1 - $persen / 100), 2);

    $itemTitle = function (string $item) use ($isKp, $finalization) {
        if ($item === 'full_file') {
            return $isKp ? 'Laporan KP lengkap' : 'Naskah lengkap';
        }

        return $finalization->itemLabel($item);
    };
    $itemIcon = function (string $item) {
        return match ($item) {
            'abstrak' => 'heading',
            'keyword' => 'tag',
            default => 'file-text',
        };
    };

    $itemData = [];
    foreach ($items as $item) {
        $state = $finalization->itemState($item);
        $label = $finalization->itemLabel($item);
        $isFile = in_array($item, \App\Models\ThesisFinalization::FILE_ITEMS, true);
        $itemApprovals = $finalization->approvals->where('item', $item);
        $rejectedApprovals = $itemApprovals->where('status', 'rejected');
        $itemDecisions = $decisions->whereIn('item', \App\Models\ThesisFinalization::historyItems($item))->values();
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
        $archived = $isFinished && in_array($state, ['submitted', 'rejected'], true);
        $itemData[$item] = [
            'state' => $state,
            'label' => $label,
            'title' => $itemTitle($item),
            'icon' => $itemIcon($item),
            'isFile' => $isFile,
            'editable' => $canEdit($item),
            'archived' => $archived,
            'rejectedApprovals' => $rejectedApprovals,
            'itemDecisions' => $itemDecisions,
            'lastRejectedDecision' => $lastRejectedDecision,
            'deciderName' => $lastDecision ? $actorName($lastDecision) : $fallbackDeciderName,
            'deciderAt' => $lastDecision?->created_at ?? $fallbackApproval?->updated_at,
            'pendingNames' => $state === 'submitted' && ! $archived
                ? $finalization->pendingDosenFor($item)->pluck('name')->unique()->implode(', ')
                : '',
        ];
    }
@endphp
<div class="w-full min-w-0 space-y-5">
    <header class="min-w-0">
        <h1 id="finalisasi-heading" class="font-heading text-[30px] font-semibold leading-[38px] text-text-primary">Finalisasi {{ $jenisLabel }}</h1>
        @unless ($isFinished)
            <p class="mt-1 text-[15px] leading-6 text-text-secondary" data-final-intro>
                Unggah {{ $isKp ? 'laporan' : 'naskah' }} final yang siap dijilid (camera-ready) untuk persetujuan dosen.
            </p>
        @endunless
    </header>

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
                <x-icon name="circle-check-big" class="icon-md text-status-success" />
                <div class="min-w-0">
                    <h2 class="font-heading text-lg font-semibold text-status-success">Selesai</h2>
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
            <p class="mt-1 font-heading text-3xl font-semibold text-brand">{{ number_format($finalization->nilai, 2) }}</p>
        </div>
    @endif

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
                        <x-icon name="bell-ring" class="icon-sm" />
                        Ingatkan dosen
                    </button>
                </form>
            </div>
        </section>
    @endif

    @if ($hasEditable)
        <form method="POST" action="{{ route('finalization.store', $mahasiswaTa) }}" enctype="multipart/form-data" class="space-y-6">
            @csrf
    @else
        <div class="space-y-6">
    @endif

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_420px] lg:grid-rows-[auto_1fr]">

                @if (! empty($textItems))
                    <section class="card p-6 lg:col-start-1 lg:row-start-1" aria-labelledby="finalisasi-info-heading">
                        <div class="flex items-start gap-3">
                            <x-icon name="file-text" class="icon-md text-brand" />
                            <h2 id="finalisasi-info-heading" class="font-heading text-base font-semibold text-text-primary">Informasi naskah</h2>
                        </div>
                        <div class="mt-4 space-y-5">
                            @foreach ($textItems as $item)
                                @php $d = $itemData[$item]; @endphp
                                <div id="finalisasi-item-{{ $item }}" class="min-w-0" data-final-item="{{ $item }}" data-state="{{ $d['state'] }}" @if ($d['archived']) data-archived="1" @endif>
                                    <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                                        @if ($d['editable'])
                                            <label for="finalisasi-input-{{ $item }}" class="text-[13px] font-semibold text-text-primary">{{ $d['label'] }}</label>
                                        @else
                                            <span class="text-[13px] font-semibold text-text-primary">{{ $d['label'] }}</span>
                                        @endif
                                        @if ($item === 'abstrak')
                                            <span class="text-xs text-text-secondary">Maks. 5.000 karakter</span>
                                        @endif
                                    </div>
                                    @if ($d['editable'])
                                        <p id="finalisasi-help-{{ $item }}" class="mt-1 text-xs leading-5 text-text-secondary" data-final-help>{{ $finalization->itemHelp($item) }}</p>
                                        @if ($item === 'abstrak')
                                            <textarea id="finalisasi-input-{{ $item }}" name="abstrak" aria-describedby="finalisasi-help-abstrak" rows="5" maxlength="5000" class="mt-2 w-full rounded-control border border-border bg-bg-base px-3.5 py-2.5 text-sm leading-6 text-text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">{{ old('abstrak', $finalization->abstrak) }}</textarea>
                                        @else
                                            <input type="text" id="finalisasi-input-{{ $item }}" name="{{ $item }}" aria-describedby="finalisasi-help-{{ $item }}" maxlength="255" value="{{ old($item, $finalization->{$item}) }}" placeholder="Pisahkan dengan koma, mis. TPA, metana, mitigasi" class="mt-2 w-full rounded-control border border-border bg-bg-base px-3.5 py-2 text-sm text-text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">
                                        @endif
                                    @else
                                        @if (filled($finalization->{$item}))
                                            <div class="mt-2 rounded-control border border-border bg-bg-base px-3.5 py-2.5 text-sm text-text-primary">
                                                <p class="whitespace-pre-line">{{ \Illuminate\Support\Str::limit($finalization->{$item}, 280) }}</p>
                                            </div>
                                        @else
                                            <p class="mt-2 text-sm text-text-secondary">Belum ada isi.</p>
                                        @endif
                                    @endif
                                    @include('finalization.partials.item-meta', ['item' => $item, 'd' => $d])
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif

                @if (! empty($fileItems))
                    <section class="card flex flex-col p-6 lg:col-start-1 {{ empty($textItems) ? 'lg:row-start-1 lg:row-span-2' : 'lg:row-start-2' }}" aria-labelledby="finalisasi-docs-heading">
                        <div class="flex items-start gap-3">
                            <x-icon name="upload" class="icon-md text-brand" />
                            <h2 id="finalisasi-docs-heading" class="font-heading text-base font-semibold text-text-primary">Dokumen final</h2>
                        </div>
                        <div class="mt-4 grid flex-1 gap-4 {{ count($fileItems) > 1 ? 'sm:grid-cols-2' : '' }}">
                            @foreach ($fileItems as $item)
                                @php $d = $itemData[$item]; @endphp
                                <div id="finalisasi-item-{{ $item }}" class="flex min-w-0 flex-col" data-final-item="{{ $item }}" data-state="{{ $d['state'] }}" @if ($d['archived']) data-archived="1" @endif>
                                    <div class="flex flex-1 {{ count($fileItems) === 1 ? 'min-h-[360px]' : 'min-h-[160px]' }} flex-col items-center justify-center gap-1 rounded-[12px] border border-dashed {{ $d['state'] === 'rejected' && ! $d['archived'] ? 'border-status-danger/50' : 'border-text-secondary/35' }} bg-bg-base px-4 py-4 text-center">
                                        @if ($d['editable'])
                                            <input type="file" id="finalisasi-input-{{ $item }}" name="{{ $item }}" accept="application/pdf" aria-describedby="finalisasi-help-{{ $item }}" class="peer sr-only">
                                            @if ($finalization->itemFilled($item))
                                                <div class="flex w-full items-center gap-2 rounded-control border border-border bg-bg-panel px-3 py-2 text-left text-sm">
                                                    <x-icon name="file-text" class="icon-sm text-text-secondary" />
                                                    <span class="min-w-0 flex-1 truncate text-text-primary">{{ $finalization->{$item.'_original_name'} ?: basename($finalization->{$item.'_path'}) }}</span>
                                                    <a href="{{ route('finalization.file', [$finalization, $item]) }}" target="_blank" rel="noopener noreferrer" class="text-xs font-semibold text-brand hover:underline {{ $focusRing }}">Lihat</a>
                                                </div>
                                                @if ($info = $finalization->fileInfo($item))
                                                    <p class="w-full text-left text-xs text-text-secondary" data-final-file-info>Diunggah {{ $fmtTime($info['diunggah']) }} · {{ $info['ukuran'] }}</p>
                                                @endif
                                            @else
                                                <x-icon name="upload" class="text-[24px] text-brand" />
                                                <p class="text-sm font-semibold text-text-primary">{{ $d['title'] }}</p>
                                                <p class="text-xs text-text-secondary">PDF · Maks. {{ \App\Models\ThesisFinalization::MAX_MB[$item] ?? 0 }} MB</p>
                                            @endif
                                            @if ($item === 'cover' && $finalization->hasLegacyPengesahan())
                                                <div class="mt-1 flex w-full items-center gap-2 rounded-control border border-border bg-bg-panel px-3 py-2 text-left text-sm" data-legacy-pengesahan>
                                                    <x-icon name="file-text" class="icon-sm text-text-secondary" />
                                                    <span class="min-w-0 flex-1 truncate text-text-primary">{{ $finalization->pengesahan_original_name ?: basename($finalization->pengesahan_path) }}</span>
                                                    <a href="{{ route('finalization.file', [$finalization, 'pengesahan']) }}" target="_blank" rel="noopener noreferrer" class="text-xs font-semibold text-brand hover:underline {{ $focusRing }}">Lihat</a>
                                                </div>
                                                <p class="w-full text-left text-xs text-text-primary" data-legacy-pengesahan-help>Gabungkan sampul dan lembar pengesahan dalam satu PDF, lalu unggah di sini. PDF itu menggantikan kedua berkas di atas.</p>
                                            @endif
                                            <div class="mt-2 hidden w-full text-left" data-final-picked="{{ $item }}" data-max-mb="{{ \App\Models\ThesisFinalization::MAX_MB[$item] ?? 0 }}" role="status">
                                                <div class="flex items-center gap-2 rounded-control border border-brand/60 bg-bg-panel px-3 py-2 text-sm">
                                                    <x-icon name="file-text" class="icon-sm text-brand" />
                                                    <span class="min-w-0 flex-1 truncate text-text-primary" data-final-picked-name></span>
                                                    <span class="shrink-0 text-xs text-text-secondary" data-final-picked-size></span>
                                                </div>
                                                <p class="mt-1 text-xs text-text-secondary" data-final-picked-note></p>
                                            </div>
                                            <label for="finalisasi-input-{{ $item }}" data-final-pick-label="{{ $item }}" class="mt-2 inline-flex cursor-pointer items-center justify-center rounded-[8px] border border-brand/60 px-4 py-2 text-[13px] font-semibold text-brand transition hover:bg-brand/10 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-brand">Pilih file</label>
                                            <p id="finalisasi-help-{{ $item }}" class="sr-only" data-final-help>{{ $finalization->itemHelp($item) }}</p>
                                        @else
                                            @if ($finalization->itemFilled($item))
                                                <div class="flex w-full items-center gap-2 rounded-control border border-border bg-bg-panel px-3 py-2 text-left text-sm">
                                                    <x-icon name="file-text" class="icon-sm text-text-secondary" />
                                                    <span class="min-w-0 flex-1 truncate text-text-primary">{{ $finalization->{$item.'_original_name'} ?: basename($finalization->{$item.'_path'}) }}</span>
                                                    <a href="{{ route('finalization.file', [$finalization, $item]) }}" target="_blank" rel="noopener noreferrer" class="text-xs font-semibold text-brand hover:underline {{ $focusRing }}">Lihat</a>
                                                </div>
                                                @if ($info = $finalization->fileInfo($item))
                                                    <p class="w-full text-left text-xs text-text-secondary" data-final-file-info>Diunggah {{ $fmtTime($info['diunggah']) }} · {{ $info['ukuran'] }}</p>
                                                @endif
                                            @else
                                                <x-icon name="file-text" class="text-[24px] text-text-secondary" />
                                                <p class="text-sm font-semibold text-text-primary">{{ $d['title'] }}</p>
                                                <p class="text-sm text-text-secondary">Belum ada berkas yang diunggah.</p>
                                            @endif
                                            @if ($item === 'cover' && $finalization->hasLegacyPengesahan())
                                                <div class="mt-1 flex w-full items-center gap-2 rounded-control border border-border bg-bg-panel px-3 py-2 text-left text-sm" data-legacy-pengesahan>
                                                    <x-icon name="file-text" class="icon-sm text-text-secondary" />
                                                    <span class="min-w-0 flex-1 truncate text-text-primary">{{ $finalization->pengesahan_original_name ?: basename($finalization->pengesahan_path) }}</span>
                                                    <a href="{{ route('finalization.file', [$finalization, 'pengesahan']) }}" target="_blank" rel="noopener noreferrer" class="text-xs font-semibold text-brand hover:underline {{ $focusRing }}">Lihat</a>
                                                </div>
                                            @endif
                                        @endif
                                    </div>
                                    @include('finalization.partials.item-meta', ['item' => $item, 'd' => $d])
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif

                <section class="card p-6 lg:col-start-2 lg:row-start-1" aria-labelledby="finalisasi-progres-heading">
                    <div class="flex items-start gap-3">
                        <x-icon name="list-checks" class="icon-md text-brand" />
                        <h2 id="finalisasi-progres-heading" class="font-heading text-base font-semibold text-text-primary">Progres persetujuan</h2>
                    </div>
                    <div class="mt-5 flex items-center gap-4">
                        <div class="relative h-[72px] w-[72px] shrink-0" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $totalItems }}" aria-valuenow="{{ $approvedCount }}" aria-label="Progres persetujuan berkas finalisasi">
                            <svg viewBox="0 0 72 72" class="h-full w-full -rotate-90" aria-hidden="true">
                                <circle cx="36" cy="36" r="28" fill="none" class="stroke-control" stroke-width="6"/>
                                <circle cx="36" cy="36" r="28" fill="none" class="stroke-status-success" stroke-width="6" stroke-linecap="round" style="{{ $ringStyle }}"/>
                            </svg>
                            <span class="absolute inset-0 flex items-center justify-center font-heading text-[16px] font-semibold leading-none text-text-primary">{{ $approvedCount }}/{{ $totalItems }}</span>
                        </div>
                        <div class="h-14 w-px bg-border"></div>
                        <div class="min-w-0">
                            <p class="font-heading text-[15px] font-semibold text-text-primary">{{ $approvedCount }} dari {{ $totalItems }} disetujui</p>
                            <p class="mt-0.5 text-xs text-text-secondary">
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
                            </p>
                        </div>
                    </div>
                    <hr class="my-4 border-border">
                    <ul class="m-0 list-none space-y-0 p-0">
                        @foreach ($items as $item)
                            @php $d = $itemData[$item]; @endphp
                            <li class="flex items-center gap-3 border-b border-border py-2.5 last:border-b-0">
                                <x-icon :name="$d['icon']" class="text-[18px] text-text-secondary" />
                                <span class="min-w-0 flex-1 truncate text-sm text-text-primary">{{ $d['title'] }}</span>
                                <span class="inline-flex shrink-0 items-center rounded-full px-2.5 py-1 text-xs font-semibold {{ $d['archived'] ? 'bg-bg-hover text-text-secondary' : ($stateChip[$d['state']] ?? 'bg-bg-hover text-text-secondary') }}" data-final-state-chip="{{ $d['archived'] ? 'archived' : $d['state'] }}">
                                    {{ $d['archived'] ? 'Diarsipkan' : (\App\Models\ThesisFinalization::STATE_LABELS[$d['state']] ?? $d['state']) }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </section>

                @if ($hasEditable)
                    <fieldset class="card flex flex-col p-6 lg:col-start-2 lg:row-start-2" data-final-checklist>
                        <legend class="sr-only">Pernyataan siap dijilid</legend>
                        <div class="flex items-start gap-3">
                            <x-icon name="square-check" class="icon-md text-text-secondary" />
                            <p class="font-heading text-base font-semibold text-text-primary" aria-hidden="true">Sebelum mengirim</p>
                        </div>
                        <div class="mt-4 space-y-3">
                            @foreach (\App\Models\ThesisFinalization::PERNYATAAN as $key => $teks)
                                <label class="flex cursor-pointer items-start gap-3 text-sm leading-5 text-text-primary">
                                    <input type="checkbox" name="pernyataan[]" value="{{ $key }}" required class="fin-check mt-0.5 h-[18px] w-[18px] shrink-0 rounded-[5px] {{ $focusRing }}">
                                    <span>{{ $teks }}</span>
                                </label>
                            @endforeach
                        </div>
                        <p class="mt-auto pt-5 text-xs text-text-secondary">Belum final? Simpan sebagai draf.</p>
                    </fieldset>
                @endif

        </div>

        @if ($hasEditable)
            <div class="border-t border-border pt-5">
                <div class="flex flex-wrap items-center justify-end gap-3">
                    <button type="submit" name="aksi" value="draft" formnovalidate class="btn-ghost inline-flex items-center px-4 py-2.5 text-sm font-semibold {{ $focusRing }}">
                        Simpan draf
                    </button>
                    <button type="submit" name="aksi" value="kirim" class="btn-primary inline-flex items-center gap-2 px-5 py-2.5 text-sm font-semibold {{ $focusRing }}">
                        Kirim untuk disetujui
                    </button>
                </div>
            </div>
        @endif

    @if ($hasEditable)
        </form>
    @else
        </div>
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

@section('scripts')
@if ($hasEditable)
<script>
    // Input file tersembunyi di balik tombol, jadi berkas yang baru dipilih ditulis
    // sendiri. Tanpa ini yang terlihat hanya berkas lama dan mahasiswa tidak tahu
    // berkas mana yang akan terkirim.
    (function () {
        function sizeText(bytes) {
            var mb = bytes / 1048576;
            return mb >= 1
                ? mb.toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' MB'
                : Math.max(1, Math.round(bytes / 1024)) + ' KB';
        }

        document.querySelectorAll('[data-final-picked]').forEach(function (box) {
            var item = box.dataset.finalPicked;
            var input = document.getElementById('finalisasi-input-' + item);
            var label = document.querySelector('[data-final-pick-label="' + item + '"]');
            var note = box.querySelector('[data-final-picked-note]');
            if (!input) return;

            function render() {
                var file = input.files && input.files.length ? input.files[0] : null;
                box.classList.toggle('hidden', !file);
                if (label) label.textContent = file ? 'Ganti pilihan' : 'Pilih file';
                if (!file) return;
                var maxMb = parseFloat(box.dataset.maxMb || '0');
                var problem = '';
                if (!/\.pdf$/i.test(file.name)) problem = 'Berkas harus PDF. Pilih berkas lain.';
                else if (maxMb && file.size > maxMb * 1048576) problem = 'Ukuran melebihi batas ' + maxMb + ' MB. Pilih berkas lain.';
                box.querySelector('[data-final-picked-name]').textContent = file.name;
                box.querySelector('[data-final-picked-size]').textContent = sizeText(file.size);
                note.textContent = problem || 'Berkas baru, belum dikirim.';
                note.classList.toggle('text-status-danger', !!problem);
                note.classList.toggle('text-text-secondary', !problem);
            }

            input.addEventListener('change', render);
            window.addEventListener('pageshow', render);
            render();
        });
    })();
</script>
@endif
@endsection
