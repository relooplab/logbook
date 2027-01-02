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
    $rejectedCount = collect($items)->filter(fn ($item) => $finalization->itemState($item) === \App\Models\ThesisFinalization::STATUS_REJECTED)->count();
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
    // Nada warna chip status. Archived selalu netral.
    $stateChip = [
        'empty' => 'bg-bg-hover text-text-secondary',
        'draft' => 'bg-bg-hover text-text-secondary',
        'submitted' => 'bg-status-pending/10 text-status-pending',
        'approved' => 'bg-status-success/10 text-status-success',
        'rejected' => 'bg-status-danger/10 text-status-danger',
    ];
    // Ikon Lucide per keadaan (setara pemetaan status di docs/DESIGN-SYSTEM.md).
    $stateIcon = [
        'empty' => 'file-text',
        'draft' => 'file-pen',
        'submitted' => 'clock',
        'approved' => 'circle-check',
        'rejected' => 'message-square-warning',
    ];
    // Ikon kepala kartu per item.
    $cardIcon = [
        'abstrak' => 'file-text',
        'keyword' => 'tag',
        'cover' => 'clipboard-check',
        'full_file' => 'book-open',
    ];
    $focusRing = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';
    $lastReminded = $finalization->last_reminded_at;
    $remindAvailableAt = $lastReminded?->copy()->addDay();
    $canRemindNow = ! $remindAvailableAt || now()->greaterThanOrEqualTo($remindAvailableAt);

    $hasEditable = $editableItems->isNotEmpty();
    $ringCircumference = 175.93;
    $ringStyle = 'stroke-dasharray: '.$ringCircumference.'; stroke-dashoffset: '.round($ringCircumference * (1 - $persen / 100), 2);

    $itemTitle = function (string $item) use ($isKp, $finalization) {
        if ($item === 'full_file') {
            return $isKp ? 'Laporan KP lengkap' : 'Naskah lengkap';
        }

        return $finalization->itemLabel($item);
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
        $fallbackApproval = $itemApprovals
            ->whereIn('status', ['approved', 'rejected'])
            ->sortByDesc(fn ($a) => (($a->updated_at?->getTimestamp() ?? 0) * 1000000) + ($a->id ?? 0))
            ->first();
        $fallbackDeciderName = $fallbackApproval?->pembimbing?->name
            ?? (in_array($state, ['approved', 'rejected'], true) && $itemApprovals->isNotEmpty() ? 'Dosen' : null);
        $archived = $isFinished && in_array($state, ['submitted', 'rejected'], true);
        $pengiriman = $finalization->pengiriman($item);
        $itemData[$item] = [
            'state' => $state,
            'label' => $label,
            'title' => $itemTitle($item),
            'isFile' => $isFile,
            'editable' => $canEdit($item),
            'archived' => $archived,
            'stateName' => $archived ? 'Diarsipkan' : (\App\Models\ThesisFinalization::STATE_LABELS[$state] ?? $state),
            'stateChip' => $archived ? 'bg-bg-hover text-text-secondary' : ($stateChip[$state] ?? 'bg-bg-hover text-text-secondary'),
            'stateIcon' => $archived ? 'archive' : ($stateIcon[$state] ?? 'file-text'),
            'rejectedApprovals' => $rejectedApprovals,
            'pengiriman' => $pengiriman,
            'deciderName' => $lastDecision ? $actorName($lastDecision) : $fallbackDeciderName,
            'deciderAt' => $lastDecision?->created_at ?? $fallbackApproval?->updated_at,
            'pendingNames' => $state === 'submitted' && ! $archived
                ? $finalization->pendingDosenFor($item)->pluck('name')->unique()->implode(', ')
                : '',
        ];
    }
@endphp
<div class="w-full min-w-0 space-y-6">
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
                    <li class="break-words">{{ $error }}</li>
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

        {{-- Dua kolom: satu kartu per item di kiri, ringkasan di kanan. Kolom kanan
             menempel (sticky) lewat .finalisasi-side saat halaman digulir. --}}
        <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-[minmax(0,1fr)_380px]">

            <div class="flex min-w-0 flex-col gap-5">
                @foreach ($items as $item)
                    @include('finalization.partials.item-card', ['item' => $item, 'd' => $itemData[$item]])
                @endforeach
            </div>

            <div class="finalisasi-side min-w-0" role="complementary" aria-label="Ringkasan finalisasi">
                <div class="space-y-6">
                    <section class="card p-5 sm:p-6" aria-labelledby="finalisasi-progres-heading">
                        <div class="flex items-center gap-2.5">
                            <x-icon name="list-checks" class="icon-md shrink-0 text-brand" />
                            <h2 id="finalisasi-progres-heading" class="font-heading text-[17px] font-semibold leading-6 text-text-primary">Progres persetujuan</h2>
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
                                <p class="mt-0.5 text-balance text-xs leading-5 text-text-secondary">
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
                                            $__parts = array_values(array_filter([
                                                ($__counts['submitted'] ?? 0) ? ($__counts['submitted'] ?? 0).' menunggu persetujuan' : null,
                                                ($__counts['rejected'] ?? 0) ? ($__counts['rejected'] ?? 0).' perlu diperbaiki' : null,
                                                (($__counts['empty'] ?? 0) + ($__counts['draft'] ?? 0)) ? (($__counts['empty'] ?? 0) + ($__counts['draft'] ?? 0)).' belum dikirim' : null,
                                            ]));
                                        @endphp
                                        @foreach ($__parts as $__part)
                                            <span class="whitespace-nowrap">{{ $__part }}@unless ($loop->last) <span aria-hidden="true">·</span>@endunless</span>
                                        @endforeach
                                    @endif
                                </p>
                            </div>
                        </div>
                        <hr class="my-4 border-border">
                        <ul class="m-0 list-none p-0">
                            @foreach ($items as $item)
                                @php $d = $itemData[$item]; @endphp
                                <li class="flex flex-wrap items-center gap-x-3 gap-y-1.5 border-b border-border py-2.5 first:pt-0 last:border-b-0 last:pb-0">
                                    <a href="#finalisasi-item-{{ $item }}" class="wrap-anywhere min-w-0 flex-1 text-sm text-text-primary hover:text-brand hover:underline {{ $focusRing }}">{{ $d['title'] }}</a>
                                    @include('finalization.partials.state-chip', ['d' => $d, 'attr' => 'data-final-state-chip'])
                                </li>
                            @endforeach
                        </ul>
                    </section>

                    @if ($hasEditable)
                        <fieldset class="card p-5 sm:p-6" data-final-checklist>
                            <legend class="sr-only">Pernyataan siap dijilid</legend>
                            <div class="flex items-center gap-2.5">
                                <x-icon name="square-check" class="icon-md shrink-0 text-text-secondary" />
                                <p class="font-heading text-[17px] font-semibold leading-6 text-text-primary" aria-hidden="true">Sebelum mengirim</p>
                            </div>
                            <div class="mt-4 space-y-3">
                                @foreach (\App\Models\ThesisFinalization::PERNYATAAN as $key => $teks)
                                    <label class="flex cursor-pointer items-start gap-3 text-sm leading-5 text-text-primary">
                                        <input type="checkbox" name="pernyataan[]" value="{{ $key }}" required class="fin-check mt-0.5 h-[18px] w-[18px] shrink-0 rounded-[5px] {{ $focusRing }}">
                                        <span>{{ $teks }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <p class="mt-4 text-xs text-text-secondary">Belum final? Simpan sebagai draf.</p>
                        </fieldset>
                    @endif
                </div>
            </div>
        </div>

        @if ($hasEditable)
            {{-- Di layar lebar bilah aksi menempel di bawah agar Simpan draf / Kirim selalu
                 terjangkau; di layar sempit ia ikut alur halaman supaya tidak menutupi isi. --}}
            <div class="z-20 -mx-4 border-t border-border bg-bg-base/95 backdrop-blur md:-mx-9 xl:sticky xl:bottom-0">
                <div class="mx-auto flex w-full max-w-[1600px] flex-wrap items-center justify-between gap-3 px-4 py-3 md:px-9">
                    <p class="hidden min-w-0 items-center gap-1.5 text-xs leading-5 text-text-secondary xl:flex">
                        @if ($rejectedCount > 0)
                            <x-icon name="message-square-warning" class="shrink-0 text-[14px] text-status-danger" />
                            <span>{{ $rejectedCount }} item perlu diperbaiki. Perbaiki lalu kirim ulang.</span>
                        @else
                            Pastikan semua pernyataan di samping sudah dicentang sebelum mengirim.
                        @endif
                    </p>
                    <div class="ml-auto flex flex-wrap items-center justify-end gap-2.5 sm:gap-3">
                        <button type="submit" name="aksi" value="draft" formnovalidate class="btn-ghost inline-flex items-center px-4 py-2.5 text-sm font-semibold {{ $focusRing }}">
                            Simpan draf
                        </button>
                        <button type="submit" name="aksi" value="kirim" class="btn-primary inline-flex items-center gap-2 px-5 py-2.5 text-sm font-semibold {{ $focusRing }}">
                            Kirim untuk disetujui
                        </button>
                    </div>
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
            var restLabel = box.dataset.finalPickRest || 'Pilih file';
            if (!input) return;

            function render() {
                var file = input.files && input.files.length ? input.files[0] : null;
                box.classList.toggle('hidden', !file);
                if (label) label.textContent = file ? 'Ganti pilihan' : restLabel;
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

        // Penghitung karakter abstrak (batas 5.000 karakter dari server).
        document.querySelectorAll('[data-final-count]').forEach(function (out) {
            var field = document.getElementById(out.dataset.finalCount);
            if (!field) return;

            function render() {
                var limit = field.getAttribute('maxlength') || '5000';
                out.textContent = field.value.length.toLocaleString('id-ID') + ' / ' + Number(limit).toLocaleString('id-ID') + ' karakter';
            }

            field.addEventListener('input', render);
            render();
        });

        // Abstrak panjang tidak perlu digulir di dalam kotak: tinggi mengikuti isi
        // sampai batas 22 baris, setelah itu textarea menggulir seperti biasa.
        document.querySelectorAll('textarea[maxlength]').forEach(function (area) {
            function fit() {
                area.style.height = 'auto';
                var limit = 22 * 24 + 24; // 22 baris (leading-6) + padding atas-bawah
                area.style.height = Math.min(area.scrollHeight + 2, limit) + 'px';
                area.style.overflowY = area.scrollHeight > limit ? 'auto' : 'hidden';
            }
            area.addEventListener('input', fit);
            window.addEventListener('resize', fit);
            window.addEventListener('load', fit);
            if (document.fonts && document.fonts.ready) document.fonts.ready.then(fit);
            fit();
        });
    })();
</script>
@endif
@endsection
