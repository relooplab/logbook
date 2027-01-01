@extends('layouts.app')

@section('title', 'Tambah Entri Logbook')
@section('main-class', ($ta ?? null)?->isKp() ? 'pgm-kp' : '')

@section('content')
@php
    $inst = \App\Models\Institution::current();
    $maxMb = $inst->maxUploadSizeMb();
    $accept = $inst->fileAccept();
    $allowedTypes = $inst->allowedFileTypes();
    $typesLabel = strtoupper(implode(', ', $allowedTypes));
    $fileHint = $typesLabel . ' • Maks. ' . $maxMb . ' MB';
    $userId = auth()->id();
    $programId = $ta->id ?? 0;
    $hasPendingRevision = ($pendingRevisions ?? collect())->isNotEmpty();
    $ws = $workspace ?? null;
    $annotationById = collect($ws['annotations'] ?? [])->keyBy('id');
    $fallbackRows = $ws['rows'] ?? [];
    $legacyRequest = $ws['legacyRequest'] ?? null;
    $workspaceStateJs = $ws ? ['ok' => true, 'rows' => $fallbackRows, 'summary' => $ws['summary'], 'entry' => $ws['entry'], 'hasFile' => $ws['hasFile'], 'localDirty' => false, 'legacyRequest' => $legacyRequest] : null;

    $errorStep = 1;
    if ($errors->has('lampiran')) {
        $errorStep = 2;
    }
    if ($errors->has('progres_kendala') || collect($errors->getMessages())->keys()->contains(fn ($k) => str_starts_with($k, 'riwayat_perbaikan'))) {
        $errorStep = 3;
    }
    $initialStep = $errorStep;
    if (!empty($requestedStep) && !$errors->any()) {
        $initialStep = $requestedStep;
    }

    $steps = [
        1 => ['Info Bimbingan', 'messages-square', 'Penerima, tanggal & topik'],
        2 => ['Upload File', 'file-up', 'Unggah file bimbingan'],
        3 => ['Jawaban', 'wrench', 'Tandai & tulis catatan di PDF'],
        4 => ['Review & Kirim', 'send', 'Periksa lalu kirim'],
    ];
@endphp
<div class="form-workspace">
    <x-page-header subtitle="Bimbingan" title="Tambah Entri Logbook"
        description="Catat hasil dan tindak lanjut sesi bimbingan" class="mb-5">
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
            @if (!empty($draft))
                <span class="px-2 py-0.5 rounded-md text-xs font-medium bg-status-pending/10 text-status-pending">Melanjutkan draf #{{ $draft->id }}</span>
            @endif
        </p>
        @if (!empty($resumeDraft))
            <p class="mb-4 text-xs text-text-secondary">
                <a href="{{ route('logbook.create', array_filter(['draft_id' => $resumeDraft->id, 'program' => $ta->jenis])) }}"
                    class="font-medium text-brand hover:underline">Lanjutkan draf terakhir →</a>
                <span class="font-mono">#{{ $resumeDraft->id }}</span> · disimpan {{ $resumeDraft->updated_at?->diffForHumans() }}
            </p>
        @endif
    @endif

    @if (($pendingRevisions ?? collect())->isNotEmpty())
        <div class="mb-5 rounded-xl border border-status-danger/40 bg-status-danger/10 p-4" role="alert">
            <p class="font-semibold text-text-primary">
                @if (($pendingRevisionThreads ?? collect())->count() > 1)
                    {{ $pendingRevisionThreads->count() }} revisi menunggu jawabanmu
                @elseif (($pendingRevisionAction['kind'] ?? null) === 'draft')
                    {{ $pendingRevisionAction['entry']->shortTitle() ?? 'Revisi' }} belum dikirim — lanjutkan sekarang
                @else
                    {{ $pendingRevisionAction['entry']->shortTitle() ?? 'Revisi' }} diminta revisi — jawab sekarang
                @endif
            </p>
            @if (!empty($pendingRevisionAction['url']))
                <a href="{{ $pendingRevisionAction['url'] }}" class="mt-3 inline-flex items-center gap-2 rounded-xl bg-brand px-4 py-2 text-sm font-semibold text-on-accent hover:opacity-90">{{ $pendingRevisionAction['label'] ?? 'Kirim Perbaikan' }} →</a>
            @endif
            @if (($pendingRevisionThreads ?? collect())->count() > 1)
                <ul class="mt-3 space-y-1 text-sm">
                    @foreach ($pendingRevisionThreads as $thread)
                        <li>
                            <a href="{{ route('logbook.show', $thread['root']) }}" class="text-brand hover:underline">{{ $thread['root']->shortTitle() }}</a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    @if (($deletableEntries ?? collect())->count() > 1 || !empty($draft))
        <div class="mb-5">
            @include('logbook.partials.wizard.draft-manager', ['entries' => $deletableEntries ?? collect(), 'wizard' => 'logbook', 'currentDraftId' => $draft?->id, 'programJenis' => $ta?->jenis, 'formId' => 'bulk-delete-form-create'])
        </div>
    @endif

    @include('logbook.partials.wizard.stepper', ['steps' => $steps, 'ariaLabel' => 'Langkah pengisian entri logbook'])

    @if (!empty($combinedStatus))
        <p class="mb-4 rounded-lg bg-bg-panel px-3 py-2 text-xs text-text-secondary" data-status-combined
            data-workflow="{{ $workflowLabel ?? 'Draf' }}" role="status" aria-live="polite">{{ $combinedStatus }}</p>
    @endif

    <form method="POST" action="{{ route('logbook.store') }}" enctype="multipart/form-data" id="logbook-form"
        class="form-workspace-grid form-workspace-grid--single" data-workspace-form="logbook">
        @csrf
        <input type="hidden" name="program" value="{{ $ta?->jenis }}">
        <input type="hidden" name="draft_id" value="{{ $draft->id ?? '' }}" data-draft-id>

        <div class="form-workspace-column">
            {{-- ===== STEP 1: Info Bimbingan ===== --}}
            <section class="card form-workspace-card wizard-panel p-6" data-panel="1">
                <div class="form-card-head">
                    <span class="icon-chip h-10 w-10" aria-hidden="true">
                        <x-icon name="messages-square" class="icon-md text-brand" />
                    </span>
                    <div class="min-w-0">
                        <h2 class="font-heading font-semibold text-text-primary">1. Info Bimbingan</h2>
                        <p class="text-caption text-text-secondary">Tentukan penerima, tanggal, dan topik. Sesi {{ $nextSesi }} dibuat otomatis.</p>
                    </div>
                </div>

                <div class="form-field">
                    <label class="form-field-label" for="addressed_dosen_id">Penerima</label>
                    <div class="form-field-body">
                        <select name="addressed_dosen_id" id="addressed_dosen_id" required class="form-control">
                            @foreach ($dosenOptions as $dosenId => $label)
                                <option value="{{ $dosenId }}" @selected((string) ($defaultRecipient ?? $defaultRecipientId) === (string) $dosenId)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <p class="form-field-hint">Pilih pembimbing atau penguji program. Penerima dapat mereview entri setelah dikirim; pembimbing juga diberi tahu.</p>
                        @error('addressed_dosen_id')
                            <p class="form-field-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="form-field">
                    <label class="form-field-label" for="tanggal_bimbingan">
                        <x-icon name="calendar" class="icon-sm" /> Tanggal Bimbingan
                    </label>
                    <div class="form-field-body">
                        <input type="date" name="tanggal_bimbingan" id="tanggal_bimbingan" required
                            value="{{ $defaultTanggal }}" class="form-control">
                        @error('tanggal_bimbingan')
                            <p class="form-field-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="form-field">
                    <label class="form-field-label" for="topik">
                        <x-icon name="tag" class="icon-sm" /> Topik Bimbingan
                    </label>
                    <div class="form-field-body">
                        <input type="text" name="topik" id="topik" required value="{{ $defaultTopik }}"
                            placeholder="mis. Pembahasan Bab 2 — tinjauan pustaka" class="form-control">
                        @if ($lastTopik)
                            <p class="form-field-hint">Topik sebelumnya: {{ $lastTopik }}</p>
                        @endif
                        @error('topik')
                            <p class="form-field-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                @if ($hasPendingRevision)
                    <label class="mt-2 flex cursor-pointer items-start gap-2 rounded-xl border border-border bg-bg-panel p-3 text-sm">
                        <input type="checkbox" name="confirm_new_despite_revision" value="1" class="mt-1" data-revision-confirm @checked(old('confirm_new_despite_revision'))>
                        <span>Ini topik baru, bukan jawaban revisi.</span>
                    </label>
                    @error('confirm_new_despite_revision')
                        <p class="form-field-error mt-1">{{ $message }}</p>
                    @enderror
                @endif

                <div class="form-actions">
                    <div class="form-actions-end">
                        <p id="step1-hint" class="hidden w-full text-right text-xs text-status-danger" role="alert" aria-live="polite">Lengkapi penerima, tanggal, dan topik untuk melanjutkan.</p>
                        <button type="button" class="wizard-next btn-primary inline-flex items-center gap-2 px-4 py-2 text-sm font-medium">
                            Lanjut
                            <x-icon name="arrow-right" class="icon-sm" />
                        </button>
                    </div>
                </div>
            </section>

            {{-- ===== STEP 2: Upload File (wajib) ===== --}}
            <section class="card form-workspace-card wizard-panel hidden p-6" data-panel="2">
                <div class="form-card-head">
                    <span class="icon-chip h-10 w-10" aria-hidden="true">
                        <x-icon name="file-up" class="icon-md text-brand" />
                    </span>
                    <div class="min-w-0">
                        <h2 class="font-heading font-semibold text-text-primary">2. Upload File</h2>
                        <p class="text-caption text-text-secondary">File wajib diunggah. Lanjut untuk menandai di PDF pada halaman yang sama.</p>
                    </div>
                </div>

                <div class="form-field form-field--stack">
                    <span class="form-field-label">
                        <x-icon name="paperclip" class="icon-sm" />
                        Lampiran <span class="font-normal">(wajib)</span>
                    </span>
                    <div class="form-field-body">
                        @if (!empty($draftLampiran))
                            <div class="mb-3 flex items-center gap-3 rounded-xl border border-border bg-bg-panel px-3 py-2">
                                <x-icon name="file-text" class="icon-md text-brand" />
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium text-text-primary">{{ $draftLampiran['name'] }}</p>
                                    <p class="text-xs text-text-secondary">Sudah diunggah — biarkan bila tidak diganti.</p>
                                </div>
                                <a href="{{ $draftLampiran['url'] }}" target="_blank" rel="noopener noreferrer" class="text-xs font-semibold text-brand hover:underline">Lihat</a>
                            </div>
                        @endif
                        <x-file-upload input="lampiran" title="Unggah Lampiran" :hint="$fileHint"
                            :accept="$accept" :max-mb="$maxMb" :types="$allowedTypes" :required="empty($draftLampiran)" dropzone />
                        @if (!empty($draftLampiran))
                            <div id="file-replace-impact" class="hidden" data-file-replace
                                data-impact-template="Mengganti PDF dengan {name} mempertahankan teks {count} kartu, menandai semuanya Perlu anotasi, dan melepas tautan serta koordinat lama. Tandai ulang lokasinya pada PDF baru; koordinat versi lama tidak dipakai."
                                data-impact-empty="Mengganti PDF dengan {name}: belum ada kartu tersimpan, jadi tidak ada teks yang perlu ditandai ulang pada PDF baru."></div>
                        @endif
                        @error('lampiran')
                            <p class="form-field-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="form-actions">
                    <button type="button" class="wizard-prev btn-ghost min-h-11 px-4 py-2 text-sm font-medium">← Kembali</button>
                    <div class="form-actions-end">
                        <p id="upload-hint" class="hidden text-xs text-status-danger" role="alert">
                            Unggah file terlebih dahulu sebelum lanjut.
                        </p>
                        <p id="draft-hint" class="hidden w-full text-right text-xs text-status-danger" role="status"></p>
                        <button type="button" data-draft-save-trigger
                            class="btn-secondary inline-flex min-h-11 items-center gap-2 px-4 py-2 text-sm font-medium">
                            <x-icon name="save" class="icon-sm" /> Simpan Draf
                        </button>
                        <button type="button" id="lanjut-anotasi"
                            class="btn-primary inline-flex min-h-11 items-center gap-2 px-4 py-2 text-sm font-medium disabled:cursor-wait disabled:opacity-60"
                            data-draft-url="{{ route('logbook.store-draft') }}">
                            <span data-lanjut-label>Lanjut ke anotasi PDF</span>
                            <x-icon name="arrow-right" class="icon-sm" />
                        </button>
                    </div>
                </div>
            </section>

            {{-- ===== STEP 3: Ruang kerja anotasi PDF (satu halaman) ===== --}}
            <section class="card form-workspace-card wizard-panel hidden p-6" data-panel="3" id="workspace-panel">
                <div class="form-card-head">
                    <span class="icon-chip h-10 w-10" aria-hidden="true">
                        <x-icon name="wrench" class="icon-md text-brand" />
                    </span>
                    <div class="min-w-0">
                        <h2 class="font-heading font-semibold text-text-primary">3. Jawaban</h2>
                        <p class="text-caption text-text-secondary">Tandai bagian PDF atau sorot teks — kartu catatan dibuat otomatis di panel samping. Kategori Progres, Pertanyaan, Kendala opsional.</p>
                    </div>
                </div>

                @if ($ws)
                    <div id="student-workspace-root" class="mt-4" data-mode="logbook" data-can-edit="1" data-entry-id="{{ $ws['entryId'] }}" data-wizard-step="{{ $initialStep ?? 1 }}">
                        <div id="kartu-perbaikan" class="space-y-2" data-server-fallback>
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
                                        <span class="min-w-0 flex-1 whitespace-pre-wrap break-words text-sm text-text-primary">{{ $row['perbaikan'] ?? '' }}</span>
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
                                    @if (!empty($row['kategori']))
                                        <span class="badge badge-neutral">{{ $row['kategori'] }}</span>
                                    @endif
                                </div>
                            @empty
                                <p class="text-sm text-text-secondary">Belum ada catatan — tandai PDF untuk membuat kartu beranotasi.</p>
                            @endforelse
                        </div>
                    </div>
                    <script type="application/json" id="student-workspace-config">{!! json_encode($ws, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
                @else
                    <div id="student-workspace-root" class="mt-4" data-mode="logbook" data-pending="1">
                        <div class="rounded-xl border border-dashed border-border bg-bg-panel p-6 text-center">
                            <p class="text-sm font-medium text-text-primary">Unggah PDF di langkah 2 untuk membuka ruang kerja anotasi.</p>
                            <p class="mt-1 text-xs text-text-secondary">PDF dan catatan ditampilkan di halaman ini — tanpa tab baru dan tanpa menyalin manual.</p>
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
                                class="form-control">{{ $defaultProgres }}</textarea>
                            <div class="mt-1 flex flex-wrap items-center justify-between gap-2">
                                <p class="text-xs text-text-secondary">Pesan pengantar opsional — bukan pengganti anotasi.</p>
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
                        @if ($draft)
                            <a href="{{ route('logbook.pdf-viewer', ['logbook' => $draft, 'from' => 'create-logbook']) }}" target="_blank" rel="noopener noreferrer"
                                class="text-xs font-semibold text-brand hover:underline" data-anotasi-open>Buka viewer terpisah</a>
                        @endif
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
                        <p class="text-caption text-text-secondary">Periksa ringkasan berikut sebelum dikirim.</p>
                    </div>
                </div>

                <div class="mt-4 space-y-4">
                    <div class="rounded-xl border border-border bg-bg-panel p-4">
                        <p class="text-xs font-semibold uppercase tracking-widest text-text-secondary">Info Bimbingan</p>
                        <div class="mt-2 space-y-3 text-sm">
                            <div>
                                <p class="text-xs text-text-secondary">Sesi</p>
                                <p class="text-text-primary">Sesi {{ $nextSesi }}</p>
                            </div>
                            <div>
                                <p class="text-xs text-text-secondary">Dikirim kepada</p>
                                <p class="text-text-primary" id="review-penerima">—</p>
                            </div>
                            <div>
                                <p class="text-xs text-text-secondary">Tanggal bimbingan</p>
                                <p class="text-text-primary" id="review-tanggal">—</p>
                            </div>
                            <div>
                                <p class="text-xs text-text-secondary">Topik</p>
                                <p class="text-text-primary" id="review-topik">—</p>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-xl border border-border bg-bg-panel p-4">
                        <p class="text-xs font-semibold uppercase tracking-widest text-text-secondary">Catatan</p>
                        <p class="mt-2 text-sm text-text-primary" id="review-jumlah">{{ count($fallbackRows) }} catatan</p>
                        <div class="mt-2 space-y-2" id="review-kartu-list" data-review-list></div>
                        <p class="mt-2 hidden text-sm text-text-secondary" id="review-kartu-empty"></p>
                    </div>

                    <div class="rounded-xl border border-border bg-bg-panel p-4">
                        <p class="text-xs font-semibold uppercase tracking-widest text-text-secondary">Pesan untuk Dosen</p>
                        <p class="mt-2 whitespace-pre-wrap text-sm text-text-primary" id="review-pesan">{{ filled($defaultProgres) ? $defaultProgres : 'Tidak ada pesan tambahan' }}</p>
                    </div>

                    <div class="rounded-xl border border-border bg-bg-panel p-4">
                        <p class="text-xs font-semibold uppercase tracking-widest text-text-secondary">File Lampiran</p>
                        <p class="mt-2 break-all text-sm text-text-primary" id="review-file">{{ $draftLampiran['name'] ?? 'Belum dipilih' }}</p>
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
                            class="btn-primary inline-flex min-h-11 items-center gap-2 px-4 py-2 text-sm font-medium"
                            @if ($hasPendingRevision) data-require-revision-confirm @endif>
                            <span>Kirim ke Dosen</span>
                            <x-icon name="send" class="icon-sm" />
                        </button>
                    </div>
                </div>
                <p id="kirim-hint" class="mt-2 hidden text-right text-xs text-status-danger" role="status" aria-live="polite"></p>
                <p id="kirim-terkirim" data-kirim-terkirim class="mt-2 hidden text-right text-xs" role="status">
                    <a data-lihat-terkirim class="font-semibold text-brand underline" rel="noopener"></a>
                </p>
                <p class="mt-1 text-right"><button type="button" class="text-xs font-semibold text-brand hover:underline" data-goto-step="3">Periksa catatan di langkah 3 →</button></p>
                @if ($hasPendingRevision)
                    <p class="mt-2 text-right text-xs text-text-secondary">Centang "Ini topik baru" di langkah 1 untuk mengaktifkan tombol kirim.</p>
                @endif
            </section>
        </div>

        <button type="button" data-draft-save class="sr-only" tabindex="-1" aria-hidden="true">Simpan Draf</button>
        <p data-draft-status class="hidden" role="status" aria-live="polite"></p>
        <p data-draf-saved-at class="hidden"></p>
    </form>
</div>
@endsection

@section('scripts')
@include('partials.form-workspace-script')
@include('partials.draft-autosave-script')
@vite(['resources/js/student-workspace.jsx'])
<script>
    // ===== Wizard logbook 4 langkah; anotasi dilakukan di ruang kerja yang sama =====
    var form = document.getElementById('logbook-form');
    var currentStep = {{ $initialStep ?? 1 }};
    var totalSteps = 4;
    var stepButtons = document.querySelectorAll('.wizard-step');
    var panels = document.querySelectorAll('.wizard-panel');
    var workspaceRootEl = document.getElementById('student-workspace-root');
    var fileInputEl = document.getElementById('lampiran');
    var uploadHintEl = document.getElementById('upload-hint');
    var tanggalEl = document.getElementById('tanggal_bimbingan');
    var topikEl = document.getElementById('topik');
    var pesanInput = document.getElementById('progres_kendala');
    var pesanCounter = document.getElementById('pesan-counter');
    var recipientSelect = document.getElementById('addressed_dosen_id');
    var draftHint = document.getElementById('draft-hint');
    var confirmBox = document.querySelector('[data-revision-confirm]');
    var hasPendingRevision = @json($hasPendingRevision);
    var draftEntryId = @json($draft->id ?? null);
    // Unik tiap halaman dibuka: kirim ulang dari halaman yang sama dikenali server
    // sebagai operasi yang sama, sedangkan draf berikutnya tidak bentrok dengannya.
    var draftOperationKey = @json((string) \Illuminate\Support\Str::uuid());
    var draftSaver = null;
    var hasExistingFile = @json(!empty($draftLampiran));
    var fileReplaceImpactEl = document.getElementById('file-replace-impact');
    var replaceConfirmed = false;
    var workspaceState = @json($workspaceStateJs);
    var savingDraft = false;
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
        if (n === 1) {
            var base = !!(recipientSelect && recipientSelect.value && topikEl && topikEl.value.trim() && tanggalEl && tanggalEl.value);
            return hasPendingRevision ? base && !!(confirmBox && confirmBox.checked) : base;
        }
        if (n === 2) return fileValid();
        if (n === 3) return !!draftEntryId && fileValid();
        return false;
    }
    function summaryLine(summary) {
        return ((summary && summary.notes_count) || 0) + ' catatan';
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
        setText('[data-summary-tanggal]', formatDate(tanggalEl ? tanggalEl.value : ''));
        setText('[data-summary-topik]', topikEl && topikEl.value.trim() ? topikEl.value.trim() : 'Belum diisi');
        setText('[data-summary-penerima]', recipientLabel);
        var fileName = hasFile() ? fileInputEl.files[0].name : (hasExistingFile ? @json($draftLampiran['name'] ?? 'File draf') + ' (sudah diunggah)' : 'Belum diunggah');
        setText('[data-summary-file]', fileName);
        var view = workspaceState && workspaceState.list;
        var line = (view && view.countText) || summaryLine(workspaceState && workspaceState.summary);
        setText('[data-summary-kartu]', line);
        setText('#review-penerima', recipientLabel);
        setText('#review-tanggal', formatDate(tanggalEl ? tanggalEl.value : ''));
        setText('#review-topik', topikEl && topikEl.value.trim() ? topikEl.value.trim() : '—');
        setText('#review-file', fileName);
        var pesan = pesanInput ? pesanInput.value.trim() : '';
        setText('#review-pesan', pesan || 'Tidak ada pesan tambahan');
        setText('#review-jumlah', line);
        renderReviewList();
    }
    function renderReviewList() {
        var view = workspaceState && workspaceState.list;
        var list = document.getElementById('review-kartu-list');
        if (list && view) list.innerHTML = view.html || '';
        var emptyEl = document.getElementById('review-kartu-empty');
        if (emptyEl && view) {
            emptyEl.textContent = view.isEmpty ? (view.emptyMessage || '') : '';
            emptyEl.classList.toggle('hidden', !view.isEmpty);
        }
        var jumlah = document.getElementById('review-jumlah');
        if (jumlah) jumlah.textContent = (view && view.countText) || summaryLine(workspaceState && workspaceState.summary);
        var hint = document.getElementById('kartu-hint');
        if (hint) {
            if (!draftEntryId) hint.textContent = 'Unggah file di langkah 2 untuk membuka ruang kerja anotasi.';
            else if (view && view.isEmpty) hint.textContent = view.emptyMessage || 'Belum ada catatan — tandai PDF untuk membuat kartu beranotasi.';
            else hint.textContent = ((view && view.countText) || summaryLine(workspaceState && workspaceState.summary)) + ' siap diperiksa.';
        }
        updateUploadGate();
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
        var rows = (workspaceState && workspaceState.rows) || [];
        if (!rows.some(function (r) { return rowComplete(r); })) {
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
    function updateUploadGate() {
        var reasons = [];
        if (hasPendingRevision && !(confirmBox && confirmBox.checked)) {
            reasons.push({ section: 'confirm', message: 'centang "Ini topik baru" di langkah 1' });
        }
        if (!fileValid()) reasons.push({ section: 'file', message: 'unggah file bimbingan di langkah 2' });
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
                if (reason.section === 'rows') {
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
            hint.appendChild(document.createTextNode('.'));
        }
        if (feedbackText) {
            if (reasons.length) hint.appendChild(document.createTextNode(' '));
            hint.appendChild(document.createTextNode(feedbackText));
        }
        var clickable = reasons.some(function (reason) { return reason.section === 'rows'; });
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
        stepButtons.forEach(function (b) {
            var n = parseInt(b.dataset.step);
            var state = (n === currentStep) ? 'active' : (stepComplete(n) ? 'completed' : 'upcoming');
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
    function showStep(n, options) {
        if (typeof n !== 'number' || n < 1 || n > totalSteps) n = 1;
        if (n === 4 && !fileValid()) n = 2;
        if (n === 3 && !draftEntryId) n = 2;
        currentStep = n;
        renderSteps();
        if (!options || !options.silent) window.scrollTo({ top: 0, behavior: 'smooth' });
    }
    function tryAdvance() {
        if (currentStep === 1 && !stepComplete(1)) {
            var warn = document.getElementById('step1-hint');
            if (warn) warn.classList.remove('hidden');
            if (recipientSelect) recipientSelect.focus();
            return;
        }
        if (currentStep === 2 && !fileValid()) {
            if (uploadHintEl) uploadHintEl.classList.remove('hidden');
            focusFilePicker();
            return;
        }
        if (currentStep === 2 && !confirmReplacementIfNeeded()) return;
        if (currentStep === 2 && !draftEntryId) { saveDraftAndOpenWorkspace(); return; }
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
    if (recipientSelect) recipientSelect.addEventListener('change', function () { var w = document.getElementById('step1-hint'); if (w) w.classList.add('hidden'); renderSteps(); });
    if (confirmBox) confirmBox.addEventListener('change', function () { renderSteps(); });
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
    if (tanggalEl) tanggalEl.addEventListener('change', syncSummaryPanel);
    if (topikEl) topikEl.addEventListener('input', function () { renderSteps(); });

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
        if (label) label.textContent = 'Menyimpan…';
        var fd = new FormData(form);
        fd.set('operation_id', 'lb-logbook-draft-' + draftOperationKey);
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
                window.LbDraft.open({ draft_id: out.d.entry_id || draftEntryId, step: 3 }, fileInputEl);
            })
            .catch(function (e) { setDraftHint(e.message || 'Gagal menyimpan draf. Coba lagi.'); })
            .finally(function () {
                savingDraft = false;
                if (btn) { btn.disabled = false; btn.removeAttribute('aria-busy'); }
                if (label) label.textContent = 'Lanjut ke anotasi PDF';
            });
    }
    var lanjutBtn = document.getElementById('lanjut-anotasi');
    if (lanjutBtn) lanjutBtn.addEventListener('click', function () {
        if (draftEntryId && fileValid() && !hasFile()) { showStep(3); return; }
        saveDraftAndOpenWorkspace();
    });

    // Status ruang kerja (React) → ringkasan & gerbang kirim.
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

    // Simpan Draf dari panel ringkasan tetap lewat AJAX server.
    if (window.LbDraft) {
        draftSaver = window.LbDraft.init({
            form: form,
            buttons: document.querySelectorAll('[data-draft-save], [data-draft-save-trigger]'),
            statusEl: document.querySelector('[data-draft-status]'),
            entryInput: form.querySelector('[data-draft-id]'),
            url: @json(route('logbook.store-draft')),
            minFields: function () { return !!(topikEl && topikEl.value.trim() && tanggalEl && tanggalEl.value); },
            versions: function () { return draftEntryId ? window.LbDraft.versionsOf(workspaceState) : null; },
            busy: function () {
                return savingDraft || !!(workspaceState && ['dirty', 'saving'].indexOf(workspaceState.saveStatus) !== -1);
            },
            onSaved: function (data, sent) {
                if (sent.file) {
                    window.LbDraft.open({ draft_id: data.entry_id || draftEntryId, step: currentStep }, fileInputEl);
                    return true;
                }
                workspaceState = window.LbDraft.adopt(workspaceState, data);
                return false;
            }
        });
        // Draf yang sudah ada: ketikan baru ikut tersimpan otomatis tanpa klik lagi.
        if (draftEntryId) draftSaver.start();
    }

    // Kirim: pakai endpoint submit dengan versi segar bila draf sudah ada.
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
            confirm_new_despite_revision: confirmBox && confirmBox.checked ? 1 : 0,
            operation_id: 'lb-logbook-submit-' + draftEntryId
        };
        if (pesanInput) payload.progres_kendala = pesanInput.value;
        if (topikEl) payload.topik = topikEl.value;
        if (tanggalEl) payload.tanggal_bimbingan = tanggalEl.value;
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

    renderSteps();
    showStep(currentStep, { silent: true });
    if (window.LbUpload && window.LbUpload.refreshAll) window.LbUpload.refreshAll();
</script>
@endsection
