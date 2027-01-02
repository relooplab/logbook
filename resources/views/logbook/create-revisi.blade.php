@extends('layouts.app')

@section('title', 'Kirim Perbaikan')
@section('main-class', ($ta ?? null)?->isKp() ? 'pgm-kp' : '')

@section('content')
@php
    $inst = \App\Models\Institution::current();
    $maxMb = $inst->maxUploadSizeMb();
    $accept = $inst->fileAccept();
    $allowedTypes = $inst->allowedFileTypes();
    $typesLabel = strtoupper(implode(', ', $allowedTypes));
    $fileHint = $typesLabel . ' • Maks. ' . $maxMb . ' MB';
    $ws = $workspace ?? null;
    $annotationById = collect($ws['annotations'] ?? [])->keyBy('id');
    $fallbackRows = $ws['rows'] ?? [];
    $legacyRequest = $ws['legacyRequest'] ?? null;
    $workspaceStateJs = $ws ? ['ok' => true, 'rows' => $fallbackRows, 'summary' => $ws['summary'], 'entry' => $ws['entry'], 'hasFile' => $ws['hasFile'], 'localDirty' => false, 'legacyRequest' => $legacyRequest] : null;
    $parentCommentPayload = $parentComments->map(fn ($c) => [
        'id' => $c->id, 'page_number' => $c->page_number, 'comment' => $c->comment, 'reply' => $c->reply,
    ])->values()->all();
    $summary = $ws['summary'] ?? null;
    $requiredRequests = [];
    foreach (($ws['points'] ?? []) as $point) {
        $responses = collect($point['responses'] ?? []);
        foreach (($point['requests'] ?? []) as $req) {
            if (empty($req['required'])) continue;
            $match = $responses->first(fn ($r) => !empty($r['review_request_id']) && (int) $r['review_request_id'] === (int) $req['id']);
            $requiredRequests[] = ['point' => $point, 'request' => $req, 'response' => $match];
        }
    }
    $summaryLine = '';
    if ($summary) {
        if (($summary['mode'] ?? '') === 'revision') {
            if ((int) ($summary['required'] ?? 0) > 0) {
                $summaryLine = (int) ($summary['answered'] ?? 0) . ' dari ' . (int) ($summary['required'] ?? 0) . ' ditanggapi';
            } else {
                $summaryLine = (int) ($summary['notes_count'] ?? 0) . ' tanggapan';
            }
        } else {
            $summaryLine = (int) ($summary['notes_count'] ?? 0) . ' catatan';
        }
    }

    $legacyAttribution = '';
    if (is_array($legacyRequest)) {
        $legacyAuthor = trim((string) ($legacyRequest['author_name'] ?? '')) ?: 'Dosen';
        $legacyDate = '';
        if (!empty($legacyRequest['reviewed_at'])) {
            try {
                $legacyWhen = \Illuminate\Support\Carbon::parse($legacyRequest['reviewed_at']);
                $legacyDate = $legacyWhen->format('d/m')
                    . ($legacyWhen->year === \Illuminate\Support\Carbon::now()->year ? '' : '/' . $legacyWhen->format('Y'));
            } catch (\Throwable $e) {
                $legacyDate = '';
            }
        }
        $legacyAttribution = $legacyDate ? "Dari {$legacyAuthor}, {$legacyDate}" : "Dari {$legacyAuthor}";
    }

    $riwayatErrors = collect($errors->getMessages())
        ->filter(fn ($messages, $key) => str_starts_with($key, 'riwayat_perbaikan'))
        ->flatten();
    $errorStep = 1;
    if ($errors->has('lampiran') || $errors->has('tanggal_pengiriman')) {
        $errorStep = 2;
    }
    if ($riwayatErrors->isNotEmpty() || $errors->has('progres_kendala')) {
        $errorStep = 3;
    }

    $steps = [
        1 => ['Pilih Sesi', 'messages-square', 'Pilih sesi yang dijawab'],
        2 => ['Upload File', 'file-up', 'Unggah file revisi'],
        3 => ['Tanggapi Permintaan', 'wrench', 'Tanggapi permintaan di PDF'],
        4 => ['Kirim', 'send', 'Cek lalu kirim'],
    ];
    $initialStep = $errorStep;
    if (!empty($requestedStep) && $riwayatErrors->isEmpty() && !$errors->has('lampiran') && !$errors->has('tanggal_pengiriman') && !$errors->has('progres_kendala')) {
        $initialStep = $requestedStep;
    }
@endphp
<div class="form-workspace">
    <x-page-header title="Kirim Perbaikan" description="Jawab komentar dosen" class="mb-5">
        <x-slot:actions>
            <a href="{{ route('logbook.index', array_filter(['program' => $ta?->jenis])) }}"
                class="btn-ghost inline-flex items-center gap-2 px-4 py-2 text-sm font-medium">
                <x-icon name="arrow-left" class="icon-sm" /> Kembali
            </a>
        </x-slot:actions>
    </x-page-header>

    @if ($ta)
        <p class="mb-4 text-sm text-text-secondary">Program:
            <span class="px-2 py-0.5 rounded-md text-xs font-medium bg-brand/10 text-brand">{{ $ta->jenisLabel() }}</span>
            @if ($draft)
                <span class="{{ ($initialStep ?? 1) <= 2 ? 'hidden' : '' }} px-2 py-0.5 rounded-md text-xs font-medium bg-status-pending/10 text-status-pending" data-wizard-draft-badge>Melanjutkan draf #{{ $draft->id }}</span>
            @endif
        </p>
        @if (!empty($resumeDraft))
            <p class="mb-4 text-xs text-text-secondary">
                <a href="{{ route('logbook.create-revisi', array_filter(['draft_id' => $resumeDraft->id, 'program' => $ta->jenis])) }}"
                    class="font-medium text-brand hover:underline">Lanjutkan draf terakhir →</a>
                <span class="font-mono">#{{ $resumeDraft->id }}</span> · disimpan {{ $resumeDraft->updated_at?->diffForHumans() }}
            </p>
        @endif
    @endif

    @if (!($hasRevisionTarget ?? true))
        <div class="card mx-auto max-w-xl p-8 text-center sm:p-10">
            <x-icon name="circle-check" class="icon-lg text-status-success" />
            <h2 class="mt-3 font-heading text-xl font-semibold text-text-primary">Tidak ada yang perlu direvisi</h2>
            <p class="mt-2 text-sm text-text-secondary">Semua sesi sudah beres. Bila dosen minta revisi nanti, halaman ini bisa dipakai menjawab.</p>
            <div class="mt-5 flex flex-wrap items-center justify-center gap-2">
                @if (!empty($resumeDraft))
                    <a href="{{ route('logbook.create-revisi', array_filter(['draft_id' => $resumeDraft->id, 'program' => $ta?->jenis])) }}"
                        class="btn-primary inline-flex px-5 py-2.5 text-sm font-semibold">Lanjutkan draf #{{ $resumeDraft->id }}</a>
                @endif
                <a href="{{ route('logbook.create', array_filter(['program' => $ta?->jenis])) }}" class="btn-primary inline-flex px-5 py-2.5 text-sm font-semibold">Buat Sesi</a>
                <a href="{{ route('logbook.index', array_filter(['program' => $ta?->jenis])) }}" class="btn-ghost inline-flex px-5 py-2.5 text-sm font-medium">Lihat semua entri</a>
            </div>
        </div>
    @else
    @if ($draft && !$draft->parent_entry_id)
        <div class="mb-5 rounded-xl border border-status-pending/40 bg-status-pending/10 p-4" role="alert">
            <p class="font-semibold text-text-primary">Draf ini belum menjawab entri mana pun</p>
            <p class="mt-1 text-sm text-text-secondary">Pilih entri yang dijawab di langkah 1 di bawah — revisi wajib menempel ke satu entri sebelum dikirim ke dosen.</p>
        </div>
    @endif

    @if (($deletableEntries ?? collect())->count() > 1 || !empty($draft))
        <div class="{{ ($initialStep ?? 1) <= 2 ? 'hidden' : '' }} mb-5" data-wizard-draft-banner>
            @include('logbook.partials.wizard.draft-manager', ['entries' => $deletableEntries ?? collect(), 'wizard' => 'revisi', 'currentDraftId' => $draft?->id, 'programJenis' => $ta?->jenis, 'formId' => 'bulk-delete-form-revisi'])
        </div>
    @endif

    @include('logbook.partials.wizard.stepper', ['steps' => $steps, 'ariaLabel' => 'Langkah pengisian entri revisi'])

    @if (!empty($combinedStatus))
        <p class="mb-4 rounded-lg bg-bg-panel px-3 py-2 text-xs text-text-secondary" data-status-combined
            data-workflow="{{ $workflowLabel ?? 'Draf' }}" role="status" aria-live="polite">{{ $combinedStatus }}</p>
    @endif

    <form method="POST" action="{{ route('logbook.store-revisi') }}" enctype="multipart/form-data" id="revisi-form"
        class="form-workspace-grid form-workspace-grid--single" data-workspace-form="revisi">
        @csrf
        <input type="hidden" name="program" value="{{ $ta?->jenis }}">
        @if ($draft)
            <input type="hidden" name="draft_id" value="{{ $draft->id }}" data-draft-id>
        @else
            <input type="hidden" name="draft_id" value="" data-draft-id>
        @endif

        <div class="form-workspace-column">
            {{-- ===== STEP 1: Pilih Sesi ===== --}}
            <section class="card form-workspace-card wizard-panel p-6" data-panel="1">
                <div class="form-card-head">
                    <span class="icon-chip h-10 w-10" aria-hidden="true">
                        <x-icon name="messages-square" class="icon-md text-brand" />
                    </span>
                    <div class="min-w-0">
                        <h2 class="font-heading font-semibold text-text-primary">1. Pilih Sesi yang Dijawab</h2>
                        <p class="text-caption text-text-secondary">Baca permintaan dosen, lalu siapkan satu PDF revisi untuk semua butir.</p>
                        @if ($summaryLine !== '')
                            <p class="mt-1 text-xs font-medium text-brand" data-revisi-kartu>{{ $summaryLine }}</p>
                        @endif
                    </div>
                </div>

                @if ($selectedParent && ! empty($parentRequests))
                    <div class="mt-4" data-parent-feedback="{{ $selectedParent->id }}" data-comments='@json($parentCommentPayload)'>
                        @include('logbook.partials.review.revision-request-card', [
                            'requests' => $parentRequests,
                            'pdfViewerUrl' => route('logbook.pdf-viewer', [
                                'logbook' => $selectedParent,
                                'return_to' => \App\Support\Logbook\ViewerReturnTo::originPath(request()),
                            ]),
                            'isWizard' => true,
                            'contextLabel' => $selectedParent->seminarLabel()
                                ? 'Untuk '.$selectedParent->seminarLabel()
                                : 'Untuk Sesi '.$selectedParent->sesi_ke.($selectedParent->topik ? ' · '.$selectedParent->topik : ''),
                        ])
                    </div>
                @endif

                <div class="mt-4 space-y-4">
                <div class="form-field">
                    <label class="form-field-label" for="parent_entry_id">Entri yang dijawab</label>
                    <div class="form-field-body">
                        <select name="parent_entry_id" id="parent_entry_id" class="form-control">
                            <option value="">Draf pribadi (belum dikirim ke dosen)</option>
                            @foreach ($parents as $parent)
                                @php
                                    $parentSesiLabel = $parent->seminarLabel()
                                        ? $parent->shortTitle().($parent->revision_round ? ' (ronde '.$parent->revision_round.')' : '')
                                        : ($parent->jenis === 'revisi'
                                        ? 'Jawaban '.($parent->parentEntry?->sesi_ke ? 'Sesi '.$parent->parentEntry->sesi_ke : 'baru').($parent->revision_round ? ' (ronde '.$parent->revision_round.')' : '')
                                        : 'Sesi '.($parent->sesi_ke ?? '—'));
                                @endphp
                                <option value="{{ $parent->id }}" data-dosen-id="{{ $parent->dosen_id }}"
                                    @if ($parent->exclusiveReviewerId()) data-dosen-tetap @endif
                                    @selected(old('parent_entry_id', $selectedParentId) == $parent->id)>
                                    #{{ $parent->id }} · {{ $parentSesiLabel }} @unless ($parent->seminarLabel() && $parent->topik === $parent->seminarLabel()) · {{ \Illuminate\Support\Str::limit($parent->topik ?: 'Tanpa topik', 50) }} @endunless · {{ $parent->tanggal_tampil?->translatedFormat('d M Y') ?? '—' }} · {{ \App\Models\LogbookEntry::STATUS_LABELS[$parent->status] ?? $parent->status }}
                                </option>
                            @endforeach
                        </select>
                        <p class="form-field-hint">Pilih entri yang dijawab — wajib diisi sebelum revisi dikirim ke dosen. Draf pribadi boleh disimpan dulu tanpa memilih.</p>
                        @error('parent_entry_id')
                            <p class="form-field-error">{{ $message }}</p>
                        @enderror
                        @if ($selectedParent && empty($parentRequests))
                            <div data-parent-feedback="{{ $selectedParent->id }}" data-comments='@json($parentCommentPayload)'
                                class="mt-3 space-y-2 rounded-xl border border-border bg-bg-panel p-3">
                                <p class="text-xs font-semibold text-text-secondary">Pesan {{ $selectedParent->seminarLabel() ?? 'Sesi #'.$selectedParent->id }}</p>
                                <p class="text-sm whitespace-pre-wrap">{{ $selectedParent->feedback_dosen ?: 'Tidak ada feedback teks.' }}</p>
                                @foreach ($parentComments as $pc)
                                    <p class="text-xs text-text-secondary">Hal. {{ $pc->page_number ?: '—' }}: {{ $pc->comment }}</p>
                                @endforeach
                            </div>
                        @endif
                        @if (! empty($activeRevision))
                            <div class="mt-3 rounded-xl border border-status-pending/40 bg-status-pending/10 p-3" role="alert">
                                <p class="text-sm font-medium text-text-primary">Induk ini sudah punya revisi aktif: draf #{{ $activeRevision['id'] }} ({{ $activeRevision['status_label'] }}, {{ $activeRevision['tanggal'] }}).</p>
                                @if ($activeRevision['editable'])
                                    <div class="mt-2 flex flex-wrap items-center gap-2">
                                        <a href="{{ $activeRevision['edit_url'] }}" class="btn-primary inline-flex items-center gap-2 px-4 py-2 text-sm font-medium">Lanjutkan draf #{{ $activeRevision['id'] }}</a>
                                        <form method="POST" action="{{ route('logbook.destroy', $activeRevision['id']) }}" onsubmit="return confirm('Hapus draf #{{ $activeRevision['id'] }}? File draf ikut terhapus.')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn-ghost px-4 py-2 text-sm font-medium text-status-danger">Hapus draf</button>
                                        </form>
                                    </div>
                                @else
                                    <p class="mt-1 text-xs text-text-secondary">Draf sudah dikirim dan menunggu review dosen — selesaikan/review dulu sebelum membuat revisi baru dari induk yang sama.</p>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>

                <div class="form-field">
                    <label class="form-field-label" for="addressed_dosen_id">Kirim kepada (penerima perbaikan)</label>
                    <div class="form-field-body">
                        <select name="addressed_dosen_id" id="addressed_dosen_id" required class="form-control">
                            @foreach ($dosenOptions as $dosenId => $label)
                                <option value="{{ $dosenId }}" @selected((string) old('addressed_dosen_id', $defaultRecipientId) === (string) $dosenId)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <p class="form-field-hint">Revisi dapat ditujukan ke dosen pembimbing atau dosen penguji. Penerima akan menerima notifikasi dan dapat meninjau entri ini.</p>
                        <p class="form-field-hint hidden" data-penerima-tetap>Jawaban catatan seminar selalu dikirim ke dosen pemberi catatan.</p>
                        @error('addressed_dosen_id')
                            <p class="form-field-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
                </div>

                <div class="form-actions">
                    <div class="form-actions-end">
                        <p id="step1-hint" class="hidden w-full text-right text-xs text-status-danger" role="alert" aria-live="polite">Pilih sesi dan penerima untuk lanjut.</p>
                        <button type="button" class="wizard-next btn-primary inline-flex items-center gap-2 px-4 py-2 text-sm font-medium">
                            Lanjut
                            <x-icon name="arrow-right" class="icon-sm" />
                        </button>
                    </div>
                </div>
            </section>

            {{-- ===== STEP 2: Upload File & Pesan ===== --}}
            <section class="card form-workspace-card wizard-panel hidden p-6" data-panel="2">
                <div class="form-card-head">
                    <span class="icon-chip h-10 w-10" aria-hidden="true">
                        <x-icon name="file-up" class="icon-md text-brand" />
                    </span>
                    <div class="min-w-0">
                        <h2 class="font-heading font-semibold text-text-primary">2. Upload File</h2>
                        <p class="text-caption text-text-secondary">{{ $typesLabel }}, Maksimum {{ $maxMb }}MB</p>
                    </div>
                </div>

                <div class="mt-8">
                    <div class="hidden" aria-hidden="true">
                        @if ($selectedParent && $selectedParent->lampiran_path)
                            <div class="mt-4 rounded-xl border border-border bg-bg-panel p-4" data-previous-file>
                                <p class="text-xs font-semibold uppercase tracking-widest text-text-secondary">Berkas sebelumnya</p>
                                <div class="mt-2 flex flex-wrap items-center gap-3">
                                    <x-icon name="file-text" class="icon-md shrink-0 text-brand" aria-hidden="true" />
                                    <div class="min-w-0 flex-1">
                                        <p class="break-words text-sm font-medium text-text-primary">{{ $selectedParent->lampiran_original_name ?: 'Berkas sesi sebelumnya' }}</p>
                                        <p class="text-xs text-text-secondary">PDF lama · {{ $selectedParent->seminarLabel() ?? 'Sesi '.$selectedParent->sesi_ke }}@if ($selectedParent->lampiran_size) · {{ number_format($selectedParent->lampiran_size / 1024, 0, ',', '.') }} KiB @endif</p>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <a href="{{ route('logbook.pdf-viewer', ['logbook' => $selectedParent, 'return_to' => \App\Support\Logbook\ViewerReturnTo::originPath(request())]) }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-11 items-center rounded-lg border border-border px-3 text-xs font-semibold text-brand hover:bg-bg-hover">Buka PDF</a>
                                        <a href="{{ route('logbook.pdf', $selectedParent) }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-11 items-center px-2 text-xs font-semibold text-brand hover:underline">Buka di browser</a>
                                    </div>
                                </div>
                            </div>
                        @endif

                        <div class="form-field">
                            <label class="form-field-label" for="tanggal_pengiriman">Tanggal revisi</label>
                            <div class="form-field-body">
                                <input type="hidden" name="tanggal_pengiriman" id="tanggal_pengiriman"
                                    value="{{ $defaultTanggal }}">
                                <p class="form-field-hint">Dihitung sejak draf dibuat; dapat diubah sebelum dikirim ke dosen.</p>
                                @error('tanggal_pengiriman')
                                    <p class="form-field-error">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                        <div class="form-field form-field--stack">
                            <label class="form-field-label" for="lampiran">File Perbaikan/Draf</label>
                            <div class="form-field-body">
                                @if ($draftLampiran)
                                    <div class="mb-3 flex items-center gap-3 rounded-xl border border-border bg-bg-panel px-3 py-2">
                                        <x-icon name="file-text" class="icon-md text-brand" aria-hidden="true" />
                                        <div class="min-w-0 flex-1">
                                            <p class="truncate text-sm font-medium text-text-primary">{{ $draftLampiran['name'] }}</p>
                                            <p class="text-xs text-text-secondary">Sudah diunggah — biarkan bila tidak diganti.</p>
                                        </div>
                                        <a href="{{ $draftLampiran['url'] }}" target="_blank" rel="noopener noreferrer" class="text-xs font-semibold text-brand hover:underline">Lihat</a>
                                    </div>
                                @endif
                            </div>
                        </div>
                        @if ($draftLampiran)
                            <div id="file-replace-impact" class="hidden" data-file-replace
                                data-impact-template="Mengganti PDF dengan {name} mempertahankan teks {count} kartu, menandai semuanya Perlu anotasi, dan melepas tautan serta koordinat lama. Tandai ulang lokasinya pada PDF baru; koordinat versi lama tidak dipakai."
                                data-impact-empty="Mengganti PDF dengan {name}: belum ada kartu tersimpan, jadi tidak ada teks yang perlu ditandai ulang pada PDF baru."></div>
                        @endif
                    </div>

                    <x-file-upload input="lampiran" title="Upload File Revisi" :hint="$fileHint"
                        :accept="$accept" :max-mb="$maxMb" :types="$allowedTypes" :required="empty($draftLampiran)" dropzone />
                </div>

                <div class="form-actions">
                    <button type="button" class="wizard-prev btn-ghost min-h-11 px-4 py-2 text-sm font-medium">← Kembali</button>
                    <div class="form-actions-end">
                        <p class="sr-only">Draf tersimpan sendiri.</p>
                        <p id="upload-hint" class="hidden text-xs text-status-danger" role="alert">
                            Unggah file jawaban dulu sebelum menandai.
                        </p>
                        <p id="draft-hint" class="hidden w-full text-right text-xs text-status-danger" role="status"></p>
                        <button type="button" data-draft-save-trigger
                            class="btn-secondary inline-flex min-h-11 items-center gap-2 px-4 py-2 text-sm font-medium">
                            <x-icon name="save" class="icon-sm" /> Simpan Draf
                        </button>
                        <button type="button" id="lanjut-anotasi"
                            class="btn-primary inline-flex min-h-11 items-center gap-2 px-4 py-2 text-sm font-medium disabled:cursor-wait disabled:opacity-60"
                            data-draft-url="{{ route('logbook.store-revisi-draft') }}">
                            <span data-lanjut-label>Lanjut menandai</span>
                            <x-icon name="arrow-right" class="icon-sm" />
                        </button>
                    </div>
                </div>
            </section>

            {{-- ===== STEP 3: Tanggapi permintaan (ruang kerja PDF) ===== --}}
            <section class="card form-workspace-card wizard-panel hidden p-6" data-panel="3" id="workspace-panel">
                <div class="form-card-head items-start justify-between gap-3">
                    <div class="flex min-w-0 items-start gap-3">
                        <span class="icon-chip h-10 w-10" aria-hidden="true">
                            <x-icon name="wrench" class="icon-md text-brand" />
                        </span>
                        <div class="min-w-0">
                            <h2 class="font-heading font-semibold text-text-primary">3. Tanggapi Permintaan</h2>
                            <p class="text-caption text-text-secondary">Tanggapi semua permintaan dan tandai bagian terkait di PDF baru, lalu tulis tanggapan.</p>
                        </div>
                    </div>
                    @if ($ws)
                        <button type="button" id="workspace-open-room-btn"
                            class="btn-primary inline-flex min-h-11 shrink-0 items-center justify-center rounded-lg px-4 py-2 text-sm font-semibold">
                            Buka Ruang Anotasi
                        </button>
                    @endif
                </div>

                @if ($riwayatErrors->isNotEmpty())
                    <div class="mt-4 rounded-xl border border-status-danger/40 bg-status-danger/10 p-3" role="alert">
                        <p class="text-sm font-medium text-status-danger">Sebagian tanggapan belum lengkap.</p>
                        <ul class="mt-1 list-disc pl-5 text-xs text-status-danger">
                            @foreach ($riwayatErrors as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($ws)
                    <div id="student-workspace-root" class="mt-4" data-mode="revision" data-can-edit="1" data-entry-id="{{ $ws['entryId'] }}" data-wizard-step="{{ $initialStep ?? 1 }}">
                        <div id="kartu-perbaikan" class="space-y-3" data-server-fallback>
                            <p class="text-xs font-semibold uppercase tracking-widest text-text-secondary">Permintaan Wajib</p>
                            <div id="workspace-request-list" class="space-y-2" data-request-fallback>
                                @if (is_array($legacyRequest))
                                    @php
                                        $legacyDone = false;
                                        foreach ($fallbackRows as $fr) {
                                            if (!empty($fr['tautan_valid']) && !empty($fr['anotasi_comment_id']) && trim((string) ($fr['perbaikan'] ?? '')) !== '') {
                                                $legacyDone = true;
                                                break;
                                            }
                                        }
                                    @endphp
                                    <div class="rounded-lg border border-border bg-bg-panel p-3" data-workspace-legacy-request="{{ $legacyRequest['source_entry_id'] ?? '' }}">
                                        <div class="flex min-w-0 flex-wrap items-start justify-between gap-2">
                                            <p class="min-w-0 flex-1 whitespace-pre-wrap break-words text-sm font-medium text-text-primary">{{ $legacyRequest['text'] ?? '' }}</p>
                                            <span class="badge {{ $legacyDone ? 'badge-success' : 'badge-pending' }}">{{ $legacyDone ? 'Ditanggapi' : 'Belum lengkap' }}</span>
                                        </div>
                                        <p class="mt-1 min-w-0 break-words text-xs text-text-secondary">{{ $legacyAttribution }}</p>
                                    </div>
                                @elseif (count($requiredRequests) > 0)
                                    @foreach ($requiredRequests as $item)
                                        @php
                                            $req = $item['request'];
                                            $resp = $item['response'];
                                            $done = $resp && !empty($resp['valid']);
                                            $isGeneral = !empty($req['is_general']);
                                            $sourceOk = !empty($req['source_link_valid']);
                                            $respPage = $resp['location']['page'] ?? null;
                                            $reqInstruction = trim((string) ($req['instruction'] ?? ''));
                                            $showReqInstruction = $reqInstruction !== '' && $reqInstruction !== trim((string) ($req['text'] ?? ''));
                                        @endphp
                                        <div class="rounded-lg border border-border bg-bg-panel p-3" data-request-id="{{ $req['id'] }}" data-point-id="{{ $item['point']['point_id'] ?? '' }}">
                                            <div class="flex min-w-0 flex-wrap items-start justify-between gap-2">
                                                <p class="min-w-0 flex-1 whitespace-pre-wrap break-words text-sm font-medium text-text-primary">{{ $req['text'] ?? '' }}</p>
                                                <span class="badge {{ $done ? 'badge-success' : 'badge-pending' }}">{{ $done ? 'Ditanggapi' : 'Belum lengkap' }}</span>
                                            </div>
                                            @if ($showReqInstruction)
                                                <div class="mt-2 max-w-[85%] rounded-xl rounded-tl-sm border border-border bg-bg-panel px-3 py-2" data-workspace-instruction>
                                                    <p class="text-xs font-semibold text-text-secondary">Balasan dosen</p>
                                                    <p class="mt-0.5 whitespace-pre-wrap break-words text-sm text-text-primary">{{ $reqInstruction }}</p>
                                                </div>
                                            @endif
                                            <p class="mt-1 break-words text-xs text-text-secondary">
                                                @if ($isGeneral)
                                                    Pesan umum dosen
                                                @elseif ($sourceOk)
                                                    Konteks lama: Hal. {{ $req['page_number'] ?? '—' }} · versi berkas {{ $req['source_file_version'] ?? '—' }}
                                                @else
                                                    Bukti lama tidak tersedia — teks tersimpan: {{ $req['text'] ?? '' }}
                                                @endif
                                            </p>
                                            @if ($resp && trim((string) ($resp['reason'] ?? '')) !== '')
                                                <p class="mt-2 min-w-0 whitespace-pre-wrap break-words text-sm text-text-primary">Tanggapan Anda: {{ $resp['reason'] }}@if ($respPage) · Hal. {{ $respPage }}@endif</p>
                                            @endif
                                        </div>
                                    @endforeach
                                @else
                                    <p class="rounded-lg border border-dashed border-border bg-bg-panel p-3 text-sm text-text-secondary">Belum ada permintaan terstruktur. Bila hanya ada pesan revisi umum, tandai PDF baru dan tulis satu tanggapan beranotasi. Baris tanpa tautan sah ditandai Perlu anotasi; teks kosong ditandai Belum lengkap.</p>
                                @endif
                            </div>

                            <p class="text-xs font-semibold uppercase tracking-widest text-text-secondary">Catatan</p>
                            <div class="space-y-2">
                                @forelse ($fallbackRows as $row)
                                    @php
                                        $candId = $row['anotasi_comment_id'] ?? $row['komentar_comment_id'] ?? null;
                                        $linked = $candId && !empty($row['tautan_valid']) && isset($annotationById[(int) $candId]) && empty($annotationById[(int) $candId]['is_dosen']) ? $annotationById[(int) $candId] : null;
                                        $pageNum = 0;
                                        if ($linked) {
                                            $selector = $linked['payload']['target']['selector']['value'] ?? '';
                                            if (preg_match('/page=(\d+)/', (string) $selector, $m)) { $pageNum = (int) $m[1]; }
                                            elseif (preg_match('/(\d+)/', (string) ($row['halaman'] ?? ''), $m)) { $pageNum = (int) $m[1]; }
                                        }
                                        $rowText = trim((string) ($row['perbaikan'] ?? ''));
                                        $rowBadge = !$linked ? 'Perlu anotasi' : ($rowText === '' ? 'Belum lengkap' : 'Anotasi hal. ' . ($pageNum ?: '—'));
                                    @endphp
                                    <div class="perbaikan-card rounded-lg border border-border bg-bg-panel p-3" data-row-id="{{ $row['row_id'] ?? '' }}">
                                        <div class="flex min-w-0 flex-wrap items-start justify-between gap-2">
                                            <span class="min-w-0 flex-1 whitespace-pre-wrap break-words text-sm text-text-primary">@if (is_array($legacyRequest) && count($requiredRequests) === 0)Tanggapan Anda: @endif{{ $row['perbaikan'] ?? '' }}</span>
                                            <span class="badge {{ $linked && $rowText !== '' ? 'badge-success' : 'badge-pending' }}">{{ $rowBadge }}</span>
                                        </div>
                                        @if (!empty($row['konflik_teks']) && isset($row['anotasi_text']))
                                            <div class="mt-1 rounded-md border border-status-pending/40 bg-status-pending/10 p-2 text-xs" data-text-conflict>
                                                <p>Teks kartu: {{ $row['perbaikan'] }}</p>
                                                <p>Teks anotasi: {{ $row['anotasi_text'] }}</p>
                                                <button type="button" class="font-semibold text-brand hover:underline" data-resolve-conflict="card">Pakai teks kartu</button>
                                                <button type="button" class="font-semibold text-brand hover:underline" data-resolve-conflict="annotation">Pakai teks anotasi</button>
                                            </div>
                                        @endif
                                    </div>
                                @empty
                                    <p class="text-sm text-text-secondary">Belum ada catatan — tandai PDF untuk membuat kartu beranotasi pada permintaan.</p>
                                @endforelse
                            </div>
                        </div>
                    </div>
                    <script type="application/json" id="student-workspace-config">{!! json_encode($ws, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
                @else
                    <div id="student-workspace-root" class="mt-4" data-mode="revision" data-pending="1">
                        <p class="mb-2 text-xs font-semibold uppercase tracking-widest text-text-secondary">Permintaan Wajib</p>
                        <div class="rounded-xl border border-dashed border-border bg-bg-panel p-6 text-center">
                            <p class="text-sm font-medium text-text-primary">Pilih sesi dan unggah PDF di langkah 1–2 untuk membuka ruang kerja tanggapan.</p>
                            <p class="mt-1 text-xs text-text-secondary">PDF, permintaan wajib, dan kartu tanggapan tampil di halaman ini.</p>
                            @foreach ($parentComments as $pc)
                                <p class="mt-2 text-xs text-text-secondary">Hal. {{ $pc->page_number ?: '—' }}: {{ $pc->comment }}</p>
                            @endforeach
                        </div>
                    </div>
                @endif

                <p id="kartu-hint" class="mt-3 text-xs text-status-pending" role="status" aria-live="polite"></p>

                <div class="mt-4 border-t border-border pt-5">
                    <div class="form-field form-field--stack">
                        <label class="form-field-label" for="progres_kendala">
                            Pesan untuk Dosen <span class="font-normal">(opsional)</span>
                        </label>
                        <div class="form-field-body">
                            <textarea name="progres_kendala" id="progres_kendala" rows="4" maxlength="500"
                                placeholder="mis. Kendala data lapangan — mohon saran metode alternatif"
                                class="form-control">{{ $defaultPesan }}</textarea>
                            <div class="mt-1 flex flex-wrap items-center justify-between gap-2">
                                <p class="text-xs text-text-secondary">Tambahan bila perlu — bukan pengganti tanggapan permintaan.</p>
                                <span class="text-xs text-text-secondary" id="pesan-counter">0/500</span>
                            </div>
                            @error('progres_kendala')
                                <p class="form-field-error">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="button" class="wizard-prev btn-ghost px-4 py-2 text-sm font-medium">← Kembali</button>
                    <div class="form-actions-end">
                        <button type="button" data-draft-save-trigger
                            class="btn-secondary inline-flex min-h-11 items-center gap-2 px-4 py-2 text-sm font-medium">
                            <x-icon name="save" class="icon-sm" /> Simpan Draf
                        </button>
                        <button type="button" class="wizard-next btn-primary inline-flex items-center gap-2 px-4 py-2 text-sm font-medium">
                            Lanjut
                            <x-icon name="arrow-right" class="icon-sm" />
                        </button>
                    </div>
                </div>
            </section>

            {{-- ===== STEP 4: Review & Kirim ===== --}}
            <section class="card form-workspace-card wizard-panel hidden p-6" data-panel="4">
                <div class="form-card-head">
                    <span class="icon-chip h-10 w-10" aria-hidden="true">
                        <x-icon name="list-checks" class="icon-md text-brand" />
                    </span>
                    <div class="min-w-0">
                        <h2 class="font-heading font-semibold text-text-primary">4. Review Ringkasan</h2>
                        <p class="text-caption text-text-secondary">Periksa ringkasan berikut sebelum revisi dikirim.</p>
                        @if ($summaryLine !== '')
                            <p class="mt-1 text-xs font-medium text-brand" id="review-jumlah">{{ $summaryLine }}</p>
                        @endif
                    </div>
                </div>

                <div class="mt-4 space-y-4">
                    <div class="rounded-xl border border-border bg-bg-panel p-4">
                        <p class="text-xs font-semibold uppercase tracking-widest text-text-secondary">Tujuan Revisi</p>
                        <div class="mt-2 space-y-3 text-sm">
                            <div>
                                <p class="text-xs text-text-secondary">Sesi yang dijawab</p>
                                <p class="text-text-primary" id="review-parent">—</p>
                            </div>
                            <div>
                                <p class="text-xs text-text-secondary">Dikirim kepada</p>
                                <p class="text-text-primary" id="review-penerima">—</p>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-xl border border-border bg-bg-panel p-4">
                        <p class="text-xs font-semibold uppercase tracking-widest text-text-secondary">Ringkasan Perbaikan</p>
                        <div class="mt-2 space-y-2" id="review-kartu-list" data-review-list></div>
                        <p class="mt-2 text-sm text-text-secondary" id="review-kartu-empty"></p>
                    </div>

                    <div class="rounded-xl border border-border bg-bg-panel p-4">
                        <p class="text-xs font-semibold uppercase tracking-widest text-text-secondary">File Revisi</p>
                        <div class="mt-2 space-y-3 text-sm">
                            <div>
                                <p class="text-xs text-text-secondary">File perbaikan</p>
                                <p class="break-all text-text-primary" id="review-file">{{ $draftLampiran['name'] ?? 'Belum dipilih' }}</p>
                            </div>
                            <div>
                                <p class="text-xs text-text-secondary">Tanggal pengiriman</p>
                                <p class="text-text-primary" id="review-tanggal">—</p>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-xl border border-border bg-bg-panel p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-xs font-semibold uppercase tracking-widest text-text-secondary">Pesan untuk Dosen</p>
                            <button type="button" class="text-xs font-semibold text-brand hover:underline" data-ubah-pesan>Ubah →</button>
                        </div>
                        <p class="mt-2 whitespace-pre-wrap text-sm text-text-primary" id="review-pesan">{{ filled($defaultPesan) ? $defaultPesan : 'Tidak ada pesan tambahan' }}</p>
                    </div>
                </div>

                <div id="kirim-konflik" data-kirim-konflik class="mb-3 hidden rounded-lg border border-status-pending/40 bg-status-pending/10 px-3 py-2 text-xs" role="alert">
                    <p>Data di tab lain lebih baru. Muat ulang dulu; isian Anda di halaman ini tetap dipakai saat Kirim.</p>
                    <p data-muat-ulang-galat class="mt-1 hidden text-status-danger"></p>
                    <button type="button" data-muat-ulang-server class="mt-2 inline-flex min-h-11 items-center justify-center rounded-md px-3 py-2 text-xs font-semibold disabled:cursor-not-allowed disabled:opacity-50" style="background: rgb(var(--brand)); color: rgb(var(--room-on-brand, 11 20 32));">Muat ulang dari server</button>
                </div>

                <div class="form-actions">
                    <button type="button" class="wizard-prev btn-ghost min-h-11 px-4 py-2 text-sm font-medium">← Kembali</button>
                    <div class="form-actions-end">
                        <button type="submit" name="submit" value="1" id="btn-kirim"
                            class="btn-primary inline-flex min-h-11 items-center gap-2 px-4 py-2 text-sm font-medium disabled:cursor-not-allowed disabled:opacity-50" aria-describedby="kirim-hint">
                            <span data-kirim-label>Kirim ke Dosen</span>
                            <x-icon name="send" class="icon-sm" />
                        </button>
                    </div>
                </div>
                <p id="kirim-hint" class="hidden mt-2 text-right text-xs text-status-danger" role="status" aria-live="polite"></p>
                <p id="kirim-terkirim" data-kirim-terkirim class="mt-2 hidden text-right text-xs" role="status">
                    <a data-lihat-terkirim class="font-semibold text-brand underline" rel="noopener"></a>
                </p>
            </section>
        </div>

        <button type="button" data-draft-save class="sr-only" tabindex="-1" aria-hidden="true">Simpan Draf</button>
        <p data-draft-status class="hidden" role="status" aria-live="polite"></p>
        <p data-draf-saved-at class="hidden"></p>
    </form>
    @endif
</div>
@endsection

@section('scripts')
@include('partials.form-workspace-script')
@include('partials.draft-autosave-script')
@vite(['resources/js/student-workspace.jsx'])
<script>
    // ===== Wizard revisi 4 langkah; tanggapan dikerjakan di ruang kerja yang sama =====
    var form = document.getElementById('revisi-form');
    var initialStep = {{ $initialStep ?? 1 }};
    var currentStep = initialStep;
    var totalSteps = 4;
    var stepButtons = document.querySelectorAll('.wizard-step');
    var panels = document.querySelectorAll('.wizard-panel');
    var workspaceRootEl = document.getElementById('student-workspace-root');
    var kirimHintEl = document.getElementById('kirim-hint');
    var fileInputEl = document.getElementById('lampiran');
    var uploadHintEl = document.getElementById('upload-hint');
    var tanggalEl = document.getElementById('tanggal_pengiriman');
    var pesanInput = document.getElementById('progres_kendala');
    var pesanCounter = document.getElementById('pesan-counter');
    var recipientSelect = document.getElementById('addressed_dosen_id');
    var parentSelect = document.getElementById('parent_entry_id');
    var draftHint = document.getElementById('draft-hint');
    var draftEntryId = @json($draft->id ?? null);
    // Unik tiap halaman dibuka: kirim ulang dari halaman yang sama dikenali server
    // sebagai operasi yang sama, sedangkan draf berikutnya tidak bentrok dengannya.
    var draftOperationKey = @json((string) \Illuminate\Support\Str::uuid());
    var draftSaver = null;
    var hasExistingFile = @json(!empty($draftLampiran));
    var fileReplaceImpactEl = document.getElementById('file-replace-impact');
    var replaceConfirmed = false;
    var savingDraft = false;
    var autoPullOnLoad = @json(!empty($autoPullOnLoad));
    var workspaceState = @json($workspaceStateJs);
    var kirimFeedback = null;
    var kirimPending = false;
    var kirimLocked = false;
    var kirimConflict = false;
    var reloadBusy = false;
    var kirimConflictEl = document.querySelector('[data-kirim-konflik]');
    var kirimConflictErrorEl = document.querySelector('[data-muat-ulang-galat]');
    var muatUlangBtn = document.querySelector('[data-muat-ulang-server]');
    var kirimTerkirimEl = document.querySelector('[data-kirim-terkirim]');
    var lihatTerkirimLink = document.querySelector('a[data-lihat-terkirim]');

    function safeSameOriginUrl(raw) {
        if (typeof raw !== 'string') return null;
        var trimmed = raw.trim();
        if (!trimmed || trimmed.indexOf('//') === 0 || trimmed.indexOf('\\\\') === 0) return null;
        try {
            var parsed = new URL(trimmed, window.location.origin);
            if (parsed.origin !== window.location.origin) return null;
            if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') return null;
            return trimmed.charAt(0) === '/' ? trimmed : parsed.href;
        } catch (e) {
            return null;
        }
    }

    function setTerkirimLink(url) {
        if (!kirimTerkirimEl || !lihatTerkirimLink) return;
        if (!url) {
            lihatTerkirimLink.removeAttribute('href');
            lihatTerkirimLink.textContent = '';
            kirimTerkirimEl.classList.add('hidden');
            return;
        }
        lihatTerkirimLink.setAttribute('href', url);
        lihatTerkirimLink.textContent = 'Lihat yang sudah terkirim';
        kirimTerkirimEl.classList.remove('hidden');
    }

    function renderKirimConflict() {
        var show = !!(kirimConflict || (workspaceState && workspaceState.saveStatus === 'conflict'));
        if (kirimConflictEl) kirimConflictEl.classList.toggle('hidden', !show);
        if (!show && kirimConflictErrorEl) {
            kirimConflictErrorEl.textContent = '';
            kirimConflictErrorEl.classList.add('hidden');
        }
        if (muatUlangBtn) {
            muatUlangBtn.disabled = reloadBusy;
            muatUlangBtn.textContent = reloadBusy ? 'Memuat…' : 'Muat ulang dari server';
            if (reloadBusy) muatUlangBtn.setAttribute('aria-busy', 'true');
            else muatUlangBtn.removeAttribute('aria-busy');
        }
    }

    function hasFile() {
        return !!(fileInputEl && fileInputEl.files && fileInputEl.files.length > 0);
    }
    function selectedReplacementFile() {
        return hasExistingFile && hasFile() ? fileInputEl.files[0] : null;
    }
    function fileReplaceImpactMessage(file) {
        if (!file || !fileReplaceImpactEl) return '';
        var rows = (workspaceState && workspaceState.rows) || [];
        var count = rows.filter(Boolean).length;
        var tpl = count > 0 ? fileReplaceImpactEl.dataset.impactTemplate : fileReplaceImpactEl.dataset.impactEmpty;
        return String(tpl || '').replace(/\{name\}/g, file.name).replace(/\{count\}/g, String(count));
    }
    function confirmReplacementIfNeeded() {
        var file = selectedReplacementFile();
        if (!file) return true;
        if (replaceConfirmed) return true;
        var impact = fileReplaceImpactMessage(file);
        var ok = window.confirm(impact + '\n\nLanjutkan mengganti PDF?');
        if (!ok) {
            fileInputEl.value = '';
            replaceConfirmed = false;
            if (uploadHintEl) uploadHintEl.classList.add('hidden');
            renderSteps();
            return false;
        }
        replaceConfirmed = true;
        return true;
    }
    // Input file asli sr-only (tabindex=-1); fokuskan tombol pilih file yang terlihat.
    function focusFilePicker() {
        var pickBtn = document.querySelector('[data-upload-pick="lampiran"]');
        if (pickBtn && pickBtn.offsetParent !== null) { pickBtn.focus(); return; }
        if (fileInputEl) fileInputEl.focus();
    }
    function fileValid() {
        if (hasFile()) return window.LbUpload ? window.LbUpload.isValid('lampiran') : true;
        return hasExistingFile;
    }
    function formatDate(value) {
        if (!value) return '—';
        var d = new Date(value + 'T00:00:00');
        if (isNaN(d.getTime())) return value;
        try { return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }); } catch (e) { return value; }
    }
    function stepComplete(n) {
        if (n === 1) return !!(parentSelect && parentSelect.value && recipientSelect && recipientSelect.value);
        if (n === 2) return fileValid();
        if (n === 3) return !!draftEntryId && fileValid();
        return false;
    }
    function summaryLine(summary) {
        if (!summary) return '0 tanggapan';
        if (summary.mode === 'revision') {
            if ((summary.required || 0) > 0) {
                return (summary.answered || 0) + ' dari ' + (summary.required || 0) + ' ditanggapi';
            }
            return (summary.notes_count || 0) + ' tanggapan';
        }
        return (summary.notes_count || 0) + ' catatan';
    }
    function rowComplete(row) {
        if (!row || typeof row !== 'object') return false;
        var annotationId = row.anotasi_comment_id || row.komentar_comment_id;
        if (annotationId === null || annotationId === undefined || String(annotationId).trim() === '') return false;
        if (row.tautan_valid !== true) return false;
        if (['basi', 'tidak_sah', 'hilang'].indexOf(row.tautan_status) !== -1) return false;
        return String(row.perbaikan == null ? '' : row.perbaikan).trim() !== '';
    }
    function syncSummaryPanel() {
        var setText = function (sel, val) { var el = document.querySelector(sel); if (el) el.textContent = val; };
        var recipientLabel = recipientSelect && recipientSelect.value && recipientSelect.selectedOptions[0]
            ? recipientSelect.selectedOptions[0].textContent.trim() : '—';
        var parentLabel = parentSelect && parentSelect.value && parentSelect.selectedOptions[0]
            ? parentSelect.selectedOptions[0].textContent.trim() : 'Belum dipilih';
        setText('[data-revisi-parent]', parentLabel);
        setText('#review-parent', parentLabel);
        setText('[data-revisi-penerima]', recipientLabel);
        setText('#review-penerima', recipientLabel);
        setText('[data-revisi-tanggal]', formatDate(tanggalEl ? tanggalEl.value : ''));
        setText('#review-tanggal', formatDate(tanggalEl ? tanggalEl.value : ''));
        var fileName = hasFile() ? fileInputEl.files[0].name : (hasExistingFile ? @json($draftLampiran['name'] ?? 'File revisi') + ' (sudah diunggah)' : 'Belum diunggah');
        setText('[data-revisi-file]', fileName);
        setText('#review-file', fileName);
        var pesan = pesanInput ? pesanInput.value.trim() : '';
        setText('#review-pesan', pesan || 'Tidak ada pesan tambahan');
        var view = workspaceState && workspaceState.list;
        var line = (view && view.countText) || summaryLine(workspaceState && workspaceState.summary);
        setText('#review-jumlah', line);
        setText('[data-revisi-kartu]', line);
        renderReviewList();
    }
    function renderReviewList() {
        var list = document.getElementById('review-kartu-list');
        var emptyEl = document.getElementById('review-kartu-empty');
        var view = workspaceState && workspaceState.list;
        if (list && view) list.innerHTML = view.bodyHtml || view.html || '';
        if (emptyEl && view) {
            emptyEl.textContent = view.isEmpty ? (view.emptyMessage || '') : '';
            emptyEl.classList.toggle('hidden', !view.isEmpty);
        }
        var hint = document.getElementById('kartu-hint');
        if (hint) {
            if (!draftEntryId) hint.textContent = 'Unggah file di langkah 2 untuk membuka ruang kerja tanggapan.';
            else hint.textContent = (view && view.countText) || summaryLine(workspaceState && workspaceState.summary);
        }
        updateUploadGate();
    }
    function firstMissingRequestItem() {
        var items = (workspaceState && workspaceState.requiredItems) || [];
        for (var i = 0; i < items.length; i++) {
            var item = items[i];
            if (item && !(item.response && item.response.valid)) return item;
        }
        return null;
    }
    function goToFirstMissingRequest() {
        var item = firstMissingRequestItem();
        if (!item) return;
        var requestId = item.requestId != null ? item.requestId : item.request_id;
        if (requestId === null || requestId === undefined || requestId === '') return;
        showStep(3);
        var detail = { review_request_id: requestId, highlight: true };
        window.setTimeout(function () {
            window.dispatchEvent(new CustomEvent('lb-workspace-focus-row', { detail: detail }));
        }, 0);
    }
    function goToRequestPanel() {
        showStep(3);
        var detail = { requestPanel: true, highlight: true };
        window.setTimeout(function () {
            window.dispatchEvent(new CustomEvent('lb-workspace-focus-row', { detail: detail }));
        }, 0);
    }
    function incompleteRowReason() {
        var gate = workspaceState && workspaceState.contentGate;
        if (gate && Array.isArray(gate.reasons)) {
            for (var i = gate.reasons.length - 1; i >= 0; i--) {
                if (gate.reasons[i] && gate.reasons[i].section === 'rows') return gate.reasons[i];
            }
        }
        var rows = (workspaceState && workspaceState.rows) || [];
        var missing = rows.filter(function (r) { return r && !rowComplete(r); });
        if (!missing.length) return null;
        return {
            section: 'rows',
            message: missing.length + ' tanggapan belum lengkap',
            rowIds: missing.map(function (r) { return r.row_id; }).filter(function (id) { return id !== null && id !== undefined && id !== ''; }),
            firstRowId: missing[0].row_id || null,
            firstAnnotationId: missing[0].anotasi_comment_id || null,
            firstRequestId: missing[0].review_request_id || null
        };
    }
    function goToIncompleteRow() {
        var reason = incompleteRowReason();
        if (!reason) return;
        showStep(3);
        var detail = {
            rowId: reason.firstRowId || null,
            annotationId: reason.firstAnnotationId || null,
            review_request_id: reason.firstRequestId || null,
            highlight: true
        };
        window.setTimeout(function () {
            window.dispatchEvent(new CustomEvent('lb-workspace-focus-row', { detail: detail }));
        }, 0);
    }
    function workspaceContentReasons() {
        var gate = workspaceState && workspaceState.contentGate;
        if (gate && Array.isArray(gate.reasons)) {
            return gate.reasons.filter(function (reason) {
                return reason && reason.section !== 'draft' && reason.section !== 'file';
            });
        }
        var reasons = [];
        var summary = (workspaceState && workspaceState.summary) || {};
        var rows = (workspaceState && workspaceState.rows) || [];
        if (summary.mode === 'revision') {
            var required = Number(summary.required || 0);
            if (required > 0 && summary.legacy_request) {
                if (!rows.some(function (r) { return rowComplete(r); })) {
                    reasons.push({ section: 'requests', message: 'Tandai dan tanggapi permintaan dosen untuk melengkapi kiriman.' });
                }
            } else if (required > 0) {
                var answered = Number(summary.answered || 0);
                if (answered < required) {
                    reasons.push({ section: 'requests', message: (required - answered) + ' permintaan wajib belum ditanggapi lengkap.', requestIds: [] });
                }
            } else if (!rows.some(function (r) { return rowComplete(r); })) {
                reasons.push({ section: 'requests', message: 'Tandai dan tanggapi pesan revisi umum untuk melengkapi kiriman.' });
            }
        } else if (!rows.some(function (r) { return rowComplete(r); })) {
            reasons.push({ section: 'catatan', message: 'Tandai PDF dan tulis sedikitnya satu catatan beranotasi.' });
        }
        var missing = rows.filter(function (r) { return r && !rowComplete(r); });
        if (missing.length) {
            reasons.push({
                section: 'rows',
                message: missing.length + ' tanggapan belum lengkap',
                rowIds: missing.map(function (r) { return r.row_id; }).filter(function (id) { return id !== null && id !== undefined && id !== ''; }),
                firstRowId: missing[0].row_id || null,
                firstAnnotationId: missing[0].anotasi_comment_id || null,
                firstRequestId: missing[0].review_request_id || null
            });
        }
        return reasons;
    }
    function hasOpenRequestReason() {
        var gate = workspaceState && workspaceState.contentGate;
        var reasons = gate && Array.isArray(gate.reasons)
            ? gate.reasons
            : workspaceContentReasons();
        return reasons.some(function (reason) {
            return reason && reason.section === 'requests'
                && !(Array.isArray(reason.requestIds) && reason.requestIds.length > 0);
        });
    }
    function updateUploadGate() {
        var reasons = [];
        if (!fileValid()) reasons.push({ section: 'file', message: 'unggah file jawaban di langkah 2' });
        else if (draftEntryId && hasFile()) reasons.push({ section: 'draft', message: 'simpan dulu PDF pengganti di langkah 2' });
        if (workspaceState && workspaceState.saveStatus && ['dirty', 'saving', 'error', 'conflict'].indexOf(workspaceState.saveStatus) !== -1) {
            reasons.push({ section: 'draft', message: 'tunggu perubahan terakhir tersimpan' });
        }
        if (workspaceState && workspaceState.localDirty) {
            reasons.push({ section: 'draft', message: 'simpan atau batalkan perubahan yang belum tersimpan' });
        }
        reasons = reasons.concat(workspaceContentReasons());
        var disabled = reasons.length > 0 || kirimPending || kirimLocked || kirimConflict;
        var kirim = document.getElementById('btn-kirim');
        if (kirim) { kirim.disabled = disabled; kirim.classList.toggle('opacity-60', disabled); }
        renderKirimConflict();
        var hint = document.getElementById('kirim-hint');
        if (!hint) return;
        hint.textContent = '';
        var feedbackText = kirimFeedback && kirimFeedback.message ? String(kirimFeedback.message) : '';
        if (!reasons.length && !feedbackText) {
            hint.classList.add('hidden');
            hint.setAttribute('data-clickable', '0');
            hint.style.cursor = '';
            return;
        }
        hint.classList.remove('hidden');
        if (reasons.length) {
            hint.appendChild(document.createTextNode('Belum bisa dikirim — '));
            var first = true;
            reasons.forEach(function (reason) {
                if (!first) hint.appendChild(document.createTextNode(' + '));
                first = false;
                var requestIds = Array.isArray(reason.requestIds) ? reason.requestIds : [];
                var openRequestPanel = reason.section === 'requests' && requestIds.length === 0;
                var gotoMissingRequest = reason.section === 'requests'
                    && requestIds.length > 0 && !!firstMissingRequestItem();
                if (openRequestPanel || gotoMissingRequest) {
                    var requestBtn = document.createElement('button');
                    requestBtn.type = 'button';
                    requestBtn.setAttribute('data-goto-missing-request', '');
                    requestBtn.className = 'font-semibold underline';
                    requestBtn.textContent = reason.message;
                    requestBtn.addEventListener('click', function (event) {
                        event.preventDefault();
                        event.stopPropagation();
                        if (openRequestPanel) goToRequestPanel();
                        else goToFirstMissingRequest();
                    });
                    hint.appendChild(requestBtn);
                } else if (reason.section === 'rows') {
                    var rowBtn = document.createElement('button');
                    rowBtn.type = 'button';
                    rowBtn.setAttribute('data-goto-missing-row', '');
                    rowBtn.className = 'font-semibold underline';
                    rowBtn.textContent = reason.message;
                    rowBtn.addEventListener('click', function (event) {
                        event.preventDefault();
                        event.stopPropagation();
                        goToIncompleteRow();
                    });
                    hint.appendChild(rowBtn);
                } else {
                    hint.appendChild(document.createTextNode(reason.message));
                }
            });
            var lastNode = hint.lastChild;
            var lastText = lastNode && lastNode.textContent ? String(lastNode.textContent) : '';
            if (!/[.!?]\s*$/.test(lastText)) hint.appendChild(document.createTextNode('.'));
        }
        if (feedbackText) {
            if (reasons.length) hint.appendChild(document.createTextNode(' '));
            hint.appendChild(document.createTextNode(feedbackText));
        }
        var clickable = reasons.some(function (reason) {
            if (reason.section === 'rows') return true;
            if (reason.section !== 'requests') return false;
            var ids = Array.isArray(reason.requestIds) ? reason.requestIds : [];
            return ids.length === 0 || !!firstMissingRequestItem();
        });
        hint.setAttribute('data-clickable', clickable ? '1' : '0');
        hint.style.cursor = clickable ? 'pointer' : '';
    }
    function renderStepperProgress() {
        // Panel ringkasan "Kemajuan": langkah sebelum langkah aktif dihitung selesai.
        var done = Math.max(0, currentStep - 1);
        var label = document.querySelector('[data-progress-label]');
        if (label) label.textContent = done + ' dari ' + totalSteps + ' langkah';
        document.querySelectorAll('[data-progress-segment]').forEach(function (seg) {
            var n = parseInt(seg.dataset.progressSegment);
            seg.setAttribute('data-state', n < currentStep ? 'completed' : (n === currentStep ? 'active' : 'upcoming'));
        });
    }
    function renderSteps() {
        panels.forEach(function (p) { p.classList.toggle('hidden', parseInt(p.dataset.panel) !== currentStep); });
        document.querySelectorAll('[data-wizard-draft-banner], [data-wizard-draft-badge]').forEach(function (el) {
            el.classList.toggle('hidden', currentStep <= 2);
        });
        stepButtons.forEach(function (b) {
            var n = parseInt(b.dataset.step);
            var state = (n === currentStep) ? 'active' : (n < currentStep ? 'completed' : 'upcoming');
            b.dataset.state = state;
            if (state === 'active') b.setAttribute('aria-current', 'step'); else b.removeAttribute('aria-current');
        });
        document.querySelectorAll('[data-step-status]').forEach(function (el) {
            var n = parseInt(el.dataset.stepStatus);
            el.textContent = (n === currentStep) ? '(sedang dibuka)' : (stepComplete(n) ? '(selesai)' : '(belum dikerjakan)');
        });
        renderStepperProgress();
        if (workspaceRootEl) workspaceRootEl.setAttribute('data-wizard-step', String(currentStep));
        syncSummaryPanel();
        try { window.dispatchEvent(new CustomEvent('lb-wizard-step', { detail: { step: currentStep } })); } catch (e) { /* abaikan */ }
    }
    function applyStepUrl(step, mode) {
        try {
            var url = new URL(window.location.href);
            url.searchParams.set('step', String(step));
            if (mode === 'push') window.history.pushState({ lbWizardStep: step }, '', url.toString());
            else if (mode === 'replace') window.history.replaceState({ lbWizardStep: step }, '', url.toString());
            else window.history.replaceState({ lbWizardStep: step }, '', window.location.href);
        } catch (e) { /* abaikan */ }
    }
    function stepFromLocation() {
        var stateStep = window.history.state ? parseInt(window.history.state.lbWizardStep, 10) : NaN;
        if (stateStep >= 1 && stateStep <= totalSteps) return stateStep;
        var queryStep = parseInt(new URL(window.location.href).searchParams.get('step'), 10);
        return (queryStep >= 1 && queryStep <= totalSteps) ? queryStep : 1;
    }
    function showStep(n, options) {
        if (typeof n !== 'number' || n < 1 || n > totalSteps) n = 1;
        if (n > 1 && !stepComplete(1)) n = 1;
        if (n === 3 && !draftEntryId) n = 2;
        if (n === 4 && !fileValid()) n = 2;
        var previous = currentStep;
        currentStep = n;
        if ((!options || !options.fromHistory) && (!options || !options.silent) && n !== previous) {
            applyStepUrl(n, 'push');
        }
        renderSteps();
        if (!options || !options.silent) window.scrollTo({ top: 0, behavior: 'smooth' });
    }
    function tryAdvance() {
        if (currentStep === 1 && !stepComplete(1)) {
            var warn = document.getElementById('step1-hint');
            if (warn) warn.classList.remove('hidden');
            if (parentSelect) parentSelect.focus();
            return;
        }
        if (currentStep === 2 && !fileValid()) {
            if (uploadHintEl) uploadHintEl.classList.remove('hidden');
            focusFilePicker();
            return;
        }
        if (currentStep === 2 && !confirmReplacementIfNeeded()) return;
        if (currentStep === 2 && !draftEntryId) { saveDraftAndOpenWorkspace(); return; }
        if (currentStep === 3 && !stepComplete(3)) return;
        openStep(currentStep + 1);
    }
    // Langkah 3 dan 4 membaca PDF dari server, jadi PDF yang baru dipilih harus
    // tersimpan dulu. Tanpa ini mahasiswa menandai dan mengirim PDF lama.
    function openStep(target) {
        if (target > 2 && hasFile() && fileValid()) { saveDraftAndOpenWorkspace(); return; }
        showStep(target);
    }
    document.querySelectorAll('.wizard-next').forEach(function (btn) { btn.addEventListener('click', tryAdvance); });
    document.querySelectorAll('[data-goto-step]').forEach(function (btn) {
        btn.addEventListener('click', function () { openStep(parseInt(btn.dataset.gotoStep)); });
    });
    document.querySelectorAll('.wizard-prev').forEach(function (btn) { btn.addEventListener('click', function () { showStep(currentStep - 1); }); });
    stepButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            var target = parseInt(btn.dataset.step);
            if (target > 1 && !stepComplete(1)) { showStep(1); return; }
            if (target > 2 && !stepComplete(2)) { showStep(2); return; }
            if (target > 3 && !stepComplete(3)) { showStep(3); return; }
            openStep(target);
        });
    });
    // Induk dari catatan seminar: penerima terkunci ke dosen pemberi catatan.
    // Opsi lain dinonaktifkan (bukan select-nya) agar nilainya tetap terkirim.
    function kunciPenerima() {
        if (!parentSelect || !recipientSelect) return;
        var opt = parentSelect.selectedOptions[0];
        var tetap = !!(opt && opt.hasAttribute('data-dosen-tetap'));
        if (tetap) recipientSelect.value = opt.dataset.dosenId;
        Array.prototype.forEach.call(recipientSelect.options, function (o) {
            o.disabled = tetap && o.value !== opt.dataset.dosenId;
        });
        var catatan = document.querySelector('[data-penerima-tetap]');
        if (catatan) catatan.classList.toggle('hidden', !tetap);
    }
    if (parentSelect) parentSelect.addEventListener('change', function () {
        var opt = parentSelect.selectedOptions[0];
        var dosenId = opt ? (opt.dataset.dosenId || '') : '';
        if (dosenId && recipientSelect && recipientSelect.querySelector('option[value="' + dosenId + '"]')) {
            recipientSelect.value = dosenId;
        }
        kunciPenerima();
        syncSummaryPanel();
    });
    kunciPenerima();
    if (recipientSelect) recipientSelect.addEventListener('change', syncSummaryPanel);
    if (tanggalEl) tanggalEl.addEventListener('change', syncSummaryPanel);
    if (pesanInput) pesanInput.addEventListener('input', function () {
        if (pesanCounter) pesanCounter.textContent = pesanInput.value.length + '/500';
        syncSummaryPanel();
    });
    if (fileInputEl) fileInputEl.addEventListener('change', function () {
        if (uploadHintEl) uploadHintEl.classList.add('hidden');
        replaceConfirmed = false;
        if (!confirmReplacementIfNeeded()) return;
        renderSteps();
    });
    var ubahPesan = document.querySelector('[data-ubah-pesan]');
    if (ubahPesan) ubahPesan.addEventListener('click', function () {
        showStep(3);
        if (pesanInput) { pesanInput.focus(); pesanInput.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
    });

    function setDraftHint(text) {
        if (!draftHint) return;
        if (!text) { draftHint.textContent = ''; draftHint.classList.add('hidden'); return; }
        draftHint.textContent = text;
        draftHint.classList.remove('hidden');
    }
    function saveDraftAndOpenWorkspace() {
        setDraftHint('');
        if (!fileValid()) {
            if (uploadHintEl) uploadHintEl.classList.remove('hidden');
            focusFilePicker();
            return;
        }
        if (!confirmReplacementIfNeeded()) return;
        if (savingDraft) return;
        if (draftSaver && draftSaver.isSaving()) { setDraftHint('Draf sedang disimpan. Tunggu sebentar, lalu coba lagi.'); return; }
        savingDraft = true;
        var btn = document.getElementById('lanjut-anotasi');
        var label = btn ? btn.querySelector('[data-lanjut-label]') : null;
        if (btn) { btn.disabled = true; btn.setAttribute('aria-busy', 'true'); }
        if (label) label.innerHTML = '<x-icon name="loader-circle" class="icon-sm" /> Menyimpan…';
        var fd = new FormData(form);
        fd.set('operation_id', 'lb-revisi-draft-' + draftOperationKey);
        var versions = draftEntryId ? window.LbDraft.versionsOf(workspaceState) : null;
        if (versions) {
            fd.set('content_version', versions.content_version);
            fd.set('file_version', versions.file_version);
        }
        fetch(btn.dataset.draftUrl, { method: 'POST', body: fd, headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (res) { return res.json().then(function (d) { return { ok: res.ok, status: res.status, d: d }; }); })
            .then(function (out) {
                if (!out.ok) {
                    var msg = (out.d && out.d.message) || 'Gagal menyimpan draf (kode ' + out.status + ').';
                    if (out.d && out.d.errors) { var first = Object.values(out.d.errors)[0]; if (first && first[0]) msg = first[0]; }
                    throw new Error(msg);
                }
                window.LbDraft.open({
                    draft_id: out.d.entry_id || draftEntryId,
                    step: 3,
                    parent_entry_id: parentSelect ? parentSelect.value : ''
                }, fileInputEl);
            })
            .catch(function (e) { setDraftHint(e.message || 'Gagal menyimpan draf. Coba lagi.'); })
            .finally(function () {
                savingDraft = false;
                if (btn) { btn.disabled = false; btn.removeAttribute('aria-busy'); }
                if (label) label.textContent = 'Lanjut menandai';
            });
    }
    var lanjutBtn = document.getElementById('lanjut-anotasi');
    if (lanjutBtn) lanjutBtn.addEventListener('click', function () {
        if (draftEntryId && fileValid() && !hasFile()) { showStep(3); return; }
        saveDraftAndOpenWorkspace();
    });
    var openRoomBtn = document.getElementById('workspace-open-room-btn');
    if (openRoomBtn) openRoomBtn.addEventListener('click', function () {
        window.dispatchEvent(new CustomEvent('lb-workspace-open-room'));
    });

    window.addEventListener('lb-workspace-state', function (event) {
        var detail = event.detail || {};
        workspaceState = Object.assign({}, workspaceState || {}, detail);
        renderReviewList();
        syncSummaryPanel();
    });

    if (muatUlangBtn) {
        muatUlangBtn.addEventListener('click', function () {
            if (reloadBusy) return;
            reloadBusy = true;
            if (kirimConflictErrorEl) {
                kirimConflictErrorEl.textContent = '';
                kirimConflictErrorEl.classList.add('hidden');
            }
            updateUploadGate();
            window.dispatchEvent(new CustomEvent('lb-workspace-reload-request'));
        });
    }
    window.addEventListener('lb-workspace-reload-done', function (event) {
        reloadBusy = false;
        var detail = event.detail || {};
        if (detail.ok) {
            kirimConflict = false;
            if (kirimFeedback && kirimFeedback.conflict) kirimFeedback = null;
            if (workspaceState && workspaceState.saveStatus === 'conflict') {
                workspaceState = Object.assign({}, workspaceState, { saveStatus: 'saved' });
            }
            if (kirimConflictErrorEl) {
                kirimConflictErrorEl.textContent = '';
                kirimConflictErrorEl.classList.add('hidden');
            }
        } else if (kirimConflictErrorEl) {
            kirimConflictErrorEl.textContent = detail.message || 'Gagal memuat data terbaru. Periksa koneksi, lalu coba lagi.';
            kirimConflictErrorEl.classList.remove('hidden');
        }
        updateUploadGate();
    });

    if (window.LbDraft) {
        draftSaver = window.LbDraft.init({
            form: form,
            buttons: document.querySelectorAll('[data-draft-save], [data-draft-save-trigger]'),
            statusEl: document.querySelector('[data-draft-status]'),
            entryInput: form.querySelector('[data-draft-id]'),
            url: @json(route('logbook.store-revisi-draft')),
            minFields: function () { return !!(parentSelect && parentSelect.value && tanggalEl && tanggalEl.value); },
            versions: function () { return draftEntryId ? window.LbDraft.versionsOf(workspaceState) : null; },
            busy: function () {
                return savingDraft || !!(workspaceState && ['dirty', 'saving'].indexOf(workspaceState.saveStatus) !== -1);
            },
            onSaved: function (data, sent) {
                if (sent.file) {
                    window.LbDraft.open({
                        draft_id: data.entry_id || draftEntryId,
                        step: currentStep,
                        parent_entry_id: parentSelect ? parentSelect.value : ''
                    }, fileInputEl);
                    return true;
                }
                workspaceState = window.LbDraft.adopt(workspaceState, data);
                return false;
            }
        });
        // Draf yang sudah ada: ketikan baru ikut tersimpan otomatis tanpa klik lagi.
        if (draftEntryId) draftSaver.start();
    }

    form.addEventListener('submit', function (event) {
        if (!draftEntryId || !workspaceState) return;
        event.preventDefault();
        updateUploadGate();
        var kirim = document.getElementById('btn-kirim');
        if (kirim && kirim.disabled) return;
        if (kirimPending || kirimLocked) return;
        if (!confirmReplacementIfNeeded()) return;
        var entry = workspaceState.entry || {};
        var payload = {
            content_version: entry.content_version,
            file_version: entry.file_version,
            operation_id: 'lb-revisi-submit-' + draftEntryId
        };
        if (pesanInput) payload.progres_kendala = pesanInput.value;
        if (tanggalEl) payload.tanggal_pengiriman = tanggalEl.value;
        if (recipientSelect) payload.addressed_dosen_id = recipientSelect.value;
        kirimPending = true;
        kirimFeedback = null;
        if (kirim) { kirim.disabled = true; kirim.classList.add('opacity-60'); }
        updateUploadGate();
        fetch(@json($ws['viewer']['urls']['submit'] ?? ''), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': form.querySelector('input[name="_token"]').value },
            credentials: 'same-origin',
            body: JSON.stringify(payload)
        }).then(function (res) {
            return res.text().then(function (text) {
                var data = null;
                if (text) {
                    try { data = JSON.parse(text); } catch (e) { data = null; }
                }
                return { ok: res.ok, status: res.status, d: data };
            });
        }).then(function (out) {
            if (out.ok) {
                kirimLocked = true;
                window.location.href = @json($ws['viewer']['urls']['show'] ?? route('logbook.index'));
                return;
            }
            var d = out.d;
            if (out.status === 409 && d && d.code === 'already_submitted') {
                kirimLocked = true;
                kirimFeedback = { message: d.message || 'Logbook ini sudah terkirim.' };
                setTerkirimLink(safeSameOriginUrl(d.show_url));
                return;
            }
            var msg = d && d.message ? d.message : '';
            if (d && d.errors) {
                var first = Object.values(d.errors)[0];
                if (first && first[0]) msg = first[0];
            }
            if (!msg) msg = 'Gagal mengirim (kode ' + out.status + '). Coba lagi.';
            kirimFeedback = { message: msg, conflict: out.status === 409 };
            if (out.status === 409) {
                kirimConflict = true;
                window.dispatchEvent(new CustomEvent('lb-workspace-reload'));
            }
        }).catch(function () {
            kirimFeedback = { message: 'Koneksi terputus. Isian Anda masih ada. Periksa koneksi, lalu tekan Kirim lagi.' };
        }).finally(function () {
            kirimPending = false;
            updateUploadGate();
        });
    });

    window.addEventListener('popstate', function () {
        showStep(stepFromLocation(), { silent: true, fromHistory: true });
    });
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) showStep(stepFromLocation(), { silent: true, fromHistory: true });
    });
    if (kirimHintEl) {
        kirimHintEl.addEventListener('click', function (event) {
            var target = event.target;
            if (target && target.closest && target.closest('[data-goto-missing-row]')) return;
            if (target && target.closest && target.closest('[data-goto-missing-request]')) return;
            if (kirimHintEl.getAttribute('data-clickable') === '1') {
                if (firstMissingRequestItem()) goToFirstMissingRequest();
                else if (hasOpenRequestReason()) goToRequestPanel();
                else goToIncompleteRow();
            }
        });
    }

    renderSteps();
    showStep(currentStep, { silent: true });
    applyStepUrl(currentStep, 'state');
    if (window.LbUpload && window.LbUpload.refreshAll) window.LbUpload.refreshAll();
</script>
@endsection
