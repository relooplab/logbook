@extends('layouts.app')

@section('title', 'Finalisasi '.$mahasiswaTa->jenisLabel())

@section('content')
@php
    $jenisLabel = $mahasiswaTa->jenisLabel();
    $items = $finalization->items();
    $approvedCount = collect($items)->filter(fn ($item) => $finalization->{$item.'_status'} === \App\Models\ThesisFinalization::STATUS_APPROVED)->count();
    $totalItems = count($items);
    $persen = $totalItems > 0 ? (int) round($approvedCount / $totalItems * 100) : 0;
    $pembimbingNames = collect([$mahasiswaTa->pembimbing1, $mahasiswaTa->pembimbing2])
        ->filter()->pluck('name')->unique()->implode(', ');
    $pembimbingLabel = $pembimbingNames !== '' ? $pembimbingNames : 'pembimbing';
    $canEdit = fn (string $item) => in_array($finalization->itemState($item), ['empty', 'draft', 'rejected'], true);
    $editableItems = collect($items)->filter(fn ($item) => $canEdit($item));
    $stateChip = [
        'empty' => 'bg-bg-hover text-text-secondary',
        'draft' => 'bg-bg-hover text-text-secondary',
        'submitted' => 'bg-status-pending/10 text-status-pending',
        'approved' => 'bg-status-success/10 text-status-success',
        'rejected' => 'bg-status-danger/10 text-status-danger',
    ];
    $approvalLabels = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Perlu perbaikan'];
    $approvalChip = [
        'pending' => 'bg-status-pending/10 text-status-pending',
        'approved' => 'bg-status-success/10 text-status-success',
        'rejected' => 'bg-status-danger/10 text-status-danger',
    ];
    $focusRing = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';
@endphp
<div class="mx-auto max-w-4xl min-w-0 space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="text-xs font-semibold uppercase tracking-widest text-brand">Tahap penyelesaian</p>
            <h1 id="finalisasi-heading" class="mt-1 font-heading text-2xl font-bold text-text-primary">Finalisasi {{ $jenisLabel }}</h1>
            <p class="mt-1 max-w-3xl text-sm text-text-secondary">
                Berkas berikut disetujui oleh pembimbing ({{ $pembimbingLabel }}). Setelah semua disetujui, status {{ $jenisLabel }} Anda otomatis
                <strong class="font-semibold text-text-primary">Selesai</strong>. Pembimbing atau penguji juga dapat menetapkan status Selesai.
            </p>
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

    @if ($mahasiswaTa->isFinalFase())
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
                @if ($approvedCount === $totalItems && $totalItems > 0)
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

    @if ($editableItems->isNotEmpty())
        <form method="POST" action="{{ route('finalization.store', $mahasiswaTa) }}" enctype="multipart/form-data" class="space-y-4">
            @csrf
    @endif

    <div class="space-y-3">
        @foreach ($items as $item)
            @php
                $state = $finalization->itemState($item);
                $label = \App\Models\ThesisFinalization::ITEM_LABELS[$item] ?? $item;
                $isFile = in_array($item, \App\Models\ThesisFinalization::FILE_ITEMS, true);
                $editable = $canEdit($item);
                $itemApprovals = $finalization->approvals->where('item', $item);
                $rejectedApprovals = $itemApprovals->where('status', 'rejected');
                $displayLabel = $label.($isFile ? ' (PDF)' : '');
            @endphp
            <div id="finalisasi-item-{{ $item }}" class="card border p-4 sm:p-5 {{ $state === 'rejected' ? 'border-status-danger/40' : 'border-border' }}" data-final-item="{{ $item }}" data-state="{{ $state }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="flex min-w-0 items-start gap-3">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-control {{ $state === 'approved' ? 'bg-status-success/10 text-status-success' : ($state === 'rejected' ? 'bg-status-danger/10 text-status-danger' : ($state === 'submitted' ? 'bg-status-pending/10 text-status-pending' : 'bg-bg-hover text-text-secondary')) }}" aria-hidden="true">
                            <span class="material-symbols-outlined icon-sm">{{ $isFile ? 'picture_as_pdf' : ($item === 'abstrak' ? 'notes' : 'sell') }}</span>
                        </span>
                        <div class="min-w-0">
                            <h2 class="font-heading text-base font-semibold text-text-primary">{{ $displayLabel }}</h2>
                            @if ($itemApprovals->isNotEmpty())
                                <div class="mt-1.5 flex flex-wrap gap-1.5">
                                    @foreach ($itemApprovals as $approval)
                                        @php $apStatus = $approval->status; @endphp
                                        <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $approvalChip[$apStatus] ?? 'bg-bg-hover text-text-secondary' }}">
                                            {{ $approval->pembimbing?->name ?? 'Pembimbing' }} · {{ $approvalLabels[$apStatus] ?? ucfirst($apStatus) }}
                                        </span>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                    <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold {{ $stateChip[$state] ?? 'bg-bg-hover text-text-secondary' }}" data-final-state-chip="{{ $state }}">
                        {{ \App\Models\ThesisFinalization::STATE_LABELS[$state] ?? $state }}
                    </span>
                </div>

                @if ($state === 'rejected' && $rejectedApprovals->isNotEmpty())
                    <div class="mt-3 space-y-1.5">
                        @foreach ($rejectedApprovals as $rejected)
                            <div class="rounded-control border-l-4 border-status-danger bg-status-danger/10 px-3 py-2 text-sm text-status-danger" data-rejection-reason>
                                <p class="text-xs font-semibold">
                                    {{ $rejected->pembimbing?->name ?? 'Dosen' }}
                                    @if ($rejected->updated_at)
                                        · {{ $rejected->updated_at->locale('id')->translatedFormat('d M Y') }}
                                    @endif
                                </p>
                                <p class="mt-0.5">{{ $rejected->alasan }}</p>
                            </div>
                        @endforeach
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

                @if ($editable)
                    <div class="mt-3">
                        @if ($isFile)
                            <label for="finalisasi-input-{{ $item }}" class="mb-1 block text-xs font-semibold text-text-secondary">
                                {{ $state === 'empty' ? 'Pilih '.$label.' (PDF, maks. 25 MB)' : 'Unggah '.$label.' pengganti (PDF, maks. 25 MB)' }}
                            </label>
                            <input type="file" id="finalisasi-input-{{ $item }}" name="{{ $item }}" accept="application/pdf" class="block w-full text-sm text-text-secondary file:mr-3 file:rounded-control file:border-0 file:bg-bg-hover file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-text-primary">
                        @elseif ($item === 'abstrak')
                            <label for="finalisasi-input-{{ $item }}" class="mb-1 block text-xs font-semibold text-text-secondary">
                                {{ $state === 'empty' ? 'Tulis abstrak' : 'Perbarui abstrak' }}
                            </label>
                            <textarea id="finalisasi-input-{{ $item }}" name="abstrak" rows="5" maxlength="5000" class="w-full rounded-control border border-border bg-bg-surface px-3.5 py-2 text-sm text-text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">{{ old('abstrak', $finalization->abstrak) }}</textarea>
                        @else
                            <label for="finalisasi-input-{{ $item }}" class="mb-1 block text-xs font-semibold text-text-secondary">
                                {{ $state === 'empty' ? 'Isi '.$label : 'Perbarui '.$label }}
                            </label>
                            <input type="text" id="finalisasi-input-{{ $item }}" name="{{ $item }}" maxlength="255" value="{{ old($item, $finalization->{$item}) }}" placeholder="Pisahkan dengan koma, mis. TPA, metana, mitigasi" class="w-full rounded-control border border-border bg-bg-surface px-3.5 py-2 text-sm text-text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">
                        @endif
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    @if ($editableItems->isNotEmpty())
            <div class="flex flex-wrap items-center gap-3">
                <button type="submit" name="aksi" value="kirim" class="btn-primary inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold {{ $focusRing }}">
                    Kirim untuk disetujui
                </button>
                <button type="submit" name="aksi" value="draft" class="btn-ghost inline-flex items-center px-4 py-2 text-sm font-semibold {{ $focusRing }}">
                    Simpan draf
                </button>
            </div>
        </form>
    @endif
</div>
@endsection
