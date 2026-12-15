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
            <p class="mt-1 text-sm text-text-secondary">Berkas finalisasi mahasiswa bimbingan Anda yang perlu diperiksa atau sudah diputuskan.</p>
        </div>
        <a href="{{ route('dashboard') }}" class="btn-ghost inline-flex items-center px-4 py-2 text-sm font-medium {{ $focusRing }}">← Dashboard</a>
    </div>

    @if ($finalizations->isEmpty())
        <div class="card px-6 py-10 text-center">
            <span class="material-symbols-outlined icon-lg text-text-secondary" aria-hidden="true">task_alt</span>
            <h2 class="mt-2 font-heading text-lg font-semibold text-text-primary">Belum ada finalisasi untuk direview</h2>
            <p class="mt-1 text-sm text-text-secondary">Berkas finalisasi mahasiswa bimbingan Anda akan muncul di sini setelah mereka mengirimkannya.</p>
        </div>
    @else
        @foreach ($finalizations as $f)
            @php
                $ta = $f->mahasiswaTa;
                $items = $f->items();
                $awaiting = $ta ? $f->itemsAwaiting($user) : [];
                $approvedCount = collect($items)->filter(fn ($item) => $f->{$item.'_status'} === \App\Models\ThesisFinalization::STATUS_APPROVED)->count();
                $totalItems = count($items);
                $persen = $totalItems > 0 ? (int) round($approvedCount / $totalItems * 100) : 0;
                $canSet = $ta && $completion->canSetSelesai($user, $ta);
                $complete = $ta && $completion->finalizationComplete($ta);
            @endphp
            @if ($ta)
                <section id="finalisasi-{{ $f->id }}" class="card min-w-0 space-y-4 p-5 sm:p-6" data-finalization-id="{{ $f->id }}">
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
                            @endif
                        </div>
                        <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-bg-hover" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $totalItems }}" aria-valuenow="{{ $approvedCount }}" aria-label="Progres persetujuan berkas finalisasi">
                            <div class="h-full rounded-full bg-status-success" style="width: {{ $persen }}%"></div>
                        </div>
                    </div>

                    <div class="space-y-2">
                        @foreach ($items as $item)
                            @php
                                $state = $f->itemState($item);
                                $label = \App\Models\ThesisFinalization::ITEM_LABELS[$item] ?? $item;
                                $isFile = in_array($item, \App\Models\ThesisFinalization::FILE_ITEMS, true);
                                $isAwaiting = in_array($item, $awaiting, true);
                                $itemApprovals = $f->approvals->where('item', $item);
                                $rejectedApprovals = $itemApprovals->where('status', 'rejected');
                                $displayLabel = $label.($isFile ? ' (PDF)' : '');
                            @endphp
                            <div class="rounded-control border border-border bg-bg-panel p-3 sm:p-4" data-review-item="{{ $item }}" data-state="{{ $state }}">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div class="flex min-w-0 flex-wrap items-center gap-2">
                                        <span class="text-sm font-semibold text-text-primary">{{ $displayLabel }}</span>
                                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $stateChip[$state] ?? 'bg-bg-hover text-text-secondary' }}">
                                            {{ \App\Models\ThesisFinalization::STATE_LABELS[$state] ?? $state }}
                                        </span>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        @if ($isFile && $f->itemFilled($item))
                                            <a href="{{ route('finalization.file', [$f, $item]) }}" target="_blank" rel="noopener noreferrer" class="text-xs font-semibold text-brand hover:underline {{ $focusRing }}">Lihat PDF</a>
                                        @endif
                                        @if ($state === 'approved' && ! $f->mahasiswaTa?->isFinalFase())
                                            <form method="POST" action="{{ route('finalization.unlock', [$f, $item]) }}">
                                                @csrf
                                                <button type="submit" class="rounded-control bg-bg-hover px-2 py-1 text-xs font-medium text-text-secondary hover:text-text-primary {{ $focusRing }}">Buka kembali</button>
                                            </form>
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
                                    @if ($state === 'submitted' && ! $isAwaiting)
                                        @php
                                            $others = $f->pendingDosenFor($item)->pluck('name');
                                        @endphp
                                        <p class="mt-1 text-xs text-text-secondary" data-review-waiting-other>Anda sudah menyetujui{{ $others->isNotEmpty() ? ' · menunggu '.$others->join(', ', ' dan ').(str_ends_with($others->join(', ', ' dan '), '.') ? '' : '.') : '.' }}</p>
                                    @endif
                                </div>

                                @if ($state === 'rejected' && $rejectedApprovals->isNotEmpty())
                                    <div class="mt-2 space-y-1">
                                        @foreach ($rejectedApprovals as $rejected)
                                            <p class="rounded-control border-l-4 border-status-danger bg-status-danger/10 px-3 py-1.5 text-xs text-status-danger">
                                                <span class="font-semibold">{{ $rejected->pembimbing?->name ?? 'Dosen' }}@if ($rejected->updated_at) · {{ $rejected->updated_at->locale('id')->translatedFormat('d M Y') }}@endif:</span>
                                                {{ $rejected->alasan }}
                                            </p>
                                        @endforeach
                                    </div>
                                @endif

                                @if ($isAwaiting)
                                    <div class="mt-3 flex flex-wrap items-start gap-3 border-t border-border pt-3">
                                        <form method="POST" action="{{ route('finalization.approve', [$f, $item]) }}">
                                            @csrf
                                            <button type="submit" class="btn-ghost inline-flex items-center px-3 py-1.5 text-xs font-semibold {{ $focusRing }}">Setujui</button>
                                        </form>
                                        <form method="POST" action="{{ route('finalization.reject', [$f, $item]) }}" class="flex min-w-0 flex-1 flex-wrap items-start gap-2">
                                            @csrf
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

                    @if (count($awaiting) > 1)
                        <form method="POST" action="{{ route('finalization.approve-all', $f) }}">
                            @csrf
                            <button type="submit" class="btn-primary inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold {{ $focusRing }}">
                                Setujui semua yang menunggu ({{ count($awaiting) }})
                            </button>
                        </form>
                    @endif

                    <form method="POST" action="{{ route('finalization.nilai', $f) }}" class="flex flex-wrap items-end gap-2 border-t border-border pt-3">
                        @csrf
                        <div>
                            <label for="nilai-{{ $f->id }}" class="mb-1 block text-xs font-semibold text-text-secondary">Nilai Akhir</label>
                            <input type="number" id="nilai-{{ $f->id }}" name="nilai" min="0" max="100" step="0.01" value="{{ $f->nilai }}" class="w-32 rounded-control border border-border bg-bg-surface px-3.5 py-2 text-sm text-text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">
                        </div>
                        <button type="submit" class="btn-ghost inline-flex items-center px-4 py-2 text-sm font-semibold {{ $focusRing }}">Simpan Nilai</button>
                    </form>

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
