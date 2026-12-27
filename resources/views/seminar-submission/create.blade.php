@extends('layouts.app')

@section('title', 'Pengajuan '.$jenisLabel)

@section('content')
@php
    $typesLabel = strtoupper(implode(', ', $allowedTypes));
    $fileHint = $typesLabel.' • Maks. '.$maxMb.' MB';
    $materiSourceOld = old('materi_source', 'upload');
    $materiErrorTarget = $materiSourceOld === 'workspace' ? 'materi_workspace_id' : 'materi_upload';
    $workspaceHasError = $errors->has('materi_workspace_id') || ($materiSourceOld === 'workspace' && $errors->has('materi_upload'));
    $workspaceErrorIds = [];
    if ($errors->has('materi_workspace_id')) {
        $workspaceErrorIds[] = 'materi_workspace_id-error';
    }
    if ($materiSourceOld === 'workspace' && $errors->has('materi_upload')) {
        $workspaceErrorIds[] = 'materi_upload-error';
    }
    $reviewErrorTargets = [
        'jenis' => 'jenis',
        'tanggal' => 'tanggal',
        'waktu' => 'waktu',
        'lokasi' => 'lokasi',
        'meeting_link' => 'meeting_link',
        'undangan' => 'undangan',
        'undangan_kepada' => 'undangan-kepada',
        'materi_upload' => $materiErrorTarget,
        'materi_workspace_id' => 'materi_workspace_id',
        'dokumen_tambahan' => 'dokumen_tambahan',
        'tautan' => 'tautan-list',
        'catatan_keterangan' => 'catatan_keterangan',
    ];
    $tautanErrorKeys = [];
    foreach (['tautan', 'tautan.*'] as $tautanErrorKey) {
        if ($errors->has($tautanErrorKey)) {
            $tautanErrorKeys[] = $tautanErrorKey;
        }
    }
@endphp
<div class="form-workspace seminar-review" data-review-root>
    <x-page-header subtitle="Seminar" title="Pengajuan {{ $jenisLabel }}"
        description="Periksa kembali isian dan dokumen sebelum mengirim pengajuan." class="mb-5">
        <x-slot:actions>
            <a href="{{ route('dashboard') }}"
                class="btn-ghost inline-flex items-center gap-2 px-4 py-2 text-sm font-medium" data-review-leave>
                <span class="material-symbols-outlined icon-sm" aria-hidden="true">arrow_back</span> Dashboard
            </a>
        </x-slot:actions>
    </x-page-header>

    @if ($errors->any())
        <div class="seminar-review-errors" data-review-errors role="alert" tabindex="-1"
            aria-labelledby="seminar-review-errors-title">
            <h2 id="seminar-review-errors-title" class="seminar-review-errors-title">Periksa kembali pengajuan Anda</h2>
            <ul class="seminar-review-errors-list">
                @foreach ($errors->getMessages() as $validationKey => $validationMessages)
                    @php
                        $baseErrorKey = explode('.', $validationKey)[0];
                        $errorTargetId = $reviewErrorTargets[$baseErrorKey] ?? $baseErrorKey;
                    @endphp
                    @foreach ($validationMessages as $errorMessage)
                        <li>
                            <a href="#{{ $errorTargetId }}" data-review-error-link="{{ $errorTargetId }}">{{ $errorMessage }}</a>
                        </li>
                    @endforeach
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('seminar-submission.store', $mahasiswaTa) }}"
        enctype="multipart/form-data" id="seminar-form" class="form-workspace-grid">
        @csrf

        <div class="form-workspace-column">
            {{-- ===== 0. Jenis Bahan ===== --}}
            <section class="card form-workspace-card p-6" aria-labelledby="seminar-jenis-title">
                <div class="form-card-head">
                    <span class="icon-chip h-10 w-10" aria-hidden="true">
                        <span class="material-symbols-outlined icon-md text-brand">category</span>
                    </span>
                    <div class="min-w-0 flex-1">
                        <h2 id="seminar-jenis-title" class="font-heading font-semibold text-text-primary">Jenis Bahan</h2>
                        <p class="text-caption text-text-secondary">Otomatis mengikuti fase Anda; ubah bila perlu.</p>
                    </div>
                </div>
                <div class="form-field mt-4">
                    <label class="form-field-label" for="jenis"><span class="seminar-review-required">Jenis Bahan <span class="text-status-danger" aria-hidden="true">*</span></span></label>
                    <div class="form-field-body">
                        <select name="jenis" id="jenis" required class="form-control" data-jenis-labels='@json($jenisOptions)' data-jenis-notes='@json($jenisNotes ?? [])' @error('jenis') aria-invalid="true" aria-describedby="jenis-error" @enderror>
                            @foreach ($jenisOptions as $value => $label)
                                @php $note = ($jenisNotes ?? [])[$value] ?? ''; @endphp
                                <option value="{{ $value }}" @selected(old('jenis', $jenis) === $value)>{{ $label }}{{ $note !== '' ? ' — '.$note : '' }}</option>
                            @endforeach
                        </select>
                        @php
                            $selectedJenis = old('jenis', $jenis);
                            $selectedNote = ($jenisNotes ?? [])[$selectedJenis] ?? '';
                        @endphp
                        <p class="form-field-hint">Anda akan mengajukan: <strong data-jenis-sekarang>{{ $jenisOptions[$selectedJenis] ?? $jenisLabel }}</strong><span data-jenis-catatan>{{ $selectedNote !== '' ? ' — '.$selectedNote : '' }}</span>.</p>
                        @if (count($jenisOptions) > 1)
                            <p class="form-field-hint text-text-secondary">Default mengikuti fase program Anda. Boleh pilih jenis lain bila sudah siap lebih awal — memilih jenis yang lebih maju akan memajukan fase program secara otomatis, sedangkan jenis sebelumnya hanya memperbaiki berkas.</p>
                        @endif
                        @error('jenis') <p class="form-field-error" id="jenis-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </section>

            <script>
                (function () {
                    var sel = document.getElementById('jenis');
                    if (!sel) return;
                    var out = document.querySelector('[data-jenis-sekarang]');
                    var catatan = document.querySelector('[data-jenis-catatan]');
                    var map = {};
                    var notes = {};
                    try { map = JSON.parse(sel.dataset.jenisLabels || '{}'); } catch (e) { map = {}; }
                    try { notes = JSON.parse(sel.dataset.jenisNotes || '{}'); } catch (e) { notes = {}; }
                    sel.addEventListener('change', function () {
                        if (out) out.textContent = map[sel.value] || sel.value;
                        if (catatan) {
                            var n = notes[sel.value] || '';
                            catatan.textContent = n ? ' — ' + n : '';
                        }
                    });
                })();
            </script>

            {{-- ===== 1. Jadwal Seminar ===== --}}
            <section class="card form-workspace-card p-6" aria-labelledby="seminar-jadwal-title">
                <div class="form-card-head">
                    <span class="icon-chip h-10 w-10" aria-hidden="true">
                        <span class="material-symbols-outlined icon-md text-brand">calendar_month</span>
                    </span>
                    <div class="min-w-0">
                        <h2 id="seminar-jadwal-title" class="font-heading font-semibold text-text-primary">1. Jadwal Seminar</h2>
                        <p class="text-caption text-text-secondary">Tentukan waktu dan tempat pelaksanaan.</p>
                    </div>
                </div>

                <div class="mt-5 grid gap-4 sm:grid-cols-2 seminar-review-schedule-fields">
                    <div class="form-field form-field--stack">
                        <label class="form-field-label" for="tanggal"><span class="seminar-review-required">Tanggal <span class="text-status-danger" aria-hidden="true">*</span></span></label>
                        <div class="form-field-body">
                            <input type="date" name="tanggal" id="tanggal" required value="{{ old('tanggal') }}" class="form-control" @error('tanggal') aria-invalid="true" aria-describedby="tanggal-error" @enderror>
                            @error('tanggal') <p class="form-field-error" id="tanggal-error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="form-field form-field--stack">
                        <label class="form-field-label" for="waktu"><span class="seminar-review-required">Waktu <span class="text-status-danger" aria-hidden="true">*</span></span></label>
                        <div class="form-field-body">
                            <input type="time" name="waktu" id="waktu" required value="{{ old('waktu') }}" class="form-control" @error('waktu') aria-invalid="true" aria-describedby="waktu-error" @enderror>
                            @error('waktu') <p class="form-field-error" id="waktu-error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>
                <div class="form-field mt-4">
                    <label class="form-field-label" for="lokasi">Lokasi</label>
                    <div class="form-field-body">
                        <input type="text" name="lokasi" id="lokasi" value="{{ old('lokasi') }}" placeholder="Gedung A, Ruang Sidang 2" class="form-control" @error('lokasi') aria-invalid="true" aria-describedby="lokasi-error" @enderror>
                        @error('lokasi') <p class="form-field-error" id="lokasi-error">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div class="form-field mt-4">
                    <label class="form-field-label" for="meeting_link">Tautan video conference</label>
                    <div class="form-field-body">
                        <input type="url" name="meeting_link" id="meeting_link" value="{{ old('meeting_link') }}" placeholder="https://zoom.us/j/... / https://meet.google.com/..." class="form-control" @error('meeting_link') aria-invalid="true" aria-describedby="meeting_link-error" @enderror>
                        @error('meeting_link') <p class="form-field-error" id="meeting_link-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </section>

            {{-- ===== 2. Surat Undangan ===== --}}
            <section class="card form-workspace-card p-6" aria-labelledby="seminar-undangan-title">
                <div class="form-card-head">
                    <span class="icon-chip h-10 w-10" aria-hidden="true">
                        <span class="material-symbols-outlined icon-md text-brand">mail</span>
                    </span>
                    <div class="min-w-0 flex-1">
                        <h2 id="seminar-undangan-title" class="font-heading font-semibold text-text-primary"><span class="seminar-review-required">2. Surat Undangan <span class="text-status-danger" aria-hidden="true">*</span></span></h2>
                        <p class="text-caption text-text-secondary">Surat undangan resmi pelaksanaan seminar.</p>
                    </div>
                </div>

                <div class="form-field mt-5">
                    <span class="form-field-label" id="undangan-label">File Surat Undangan</span>
                    <div class="form-field-body" role="group" aria-labelledby="undangan-label">
                        <x-file-upload input="undangan" title="Upload Surat Undangan" :hint="$fileHint"
                            :accept="$fileAccept" :max-mb="$maxMb" :types="$allowedTypes" :required="true" />
                    </div>
                </div>

                <div class="form-field mt-5">
                    <span class="form-field-label" id="undangan-kepada-label"><span class="seminar-review-required">Diundang (penerima surat) <span class="text-status-danger" aria-hidden="true">*</span></span></span>
                    <div class="form-field-body" role="group" aria-labelledby="undangan-kepada-label" @error('undangan_kepada') aria-invalid="true" aria-describedby="undangan_kepada-error" @enderror>
                        <div class="space-y-2" id="undangan-kepada" tabindex="-1">
                            @foreach ($undanganOptions as $key => $label)
                                <label class="seminar-recipient flex cursor-pointer items-start gap-3 rounded-xl border border-border bg-bg-panel px-3 py-2.5 transition hover:border-brand/40">
                                    <input type="checkbox" name="undangan_kepada[]" value="{{ $key }}"
                                        data-recipient-name="{{ trim(explode(' — ', $label)[0]) }}"
                                        @checked(in_array($key, old('undangan_kepada', []))) class="mt-1 shrink-0 accent-brand">
                                    <span class="min-w-0 text-sm font-medium text-text-primary">{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                        <p class="form-field-hint">Pilih satu atau lebih dosen yang namanya tercantum di surat undangan.</p>
                        @error('undangan_kepada') <p class="form-field-error" id="undangan_kepada-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </section>

            {{-- ===== 3. Dokumen Materi ===== --}}
            <section class="card form-workspace-card p-6" aria-labelledby="seminar-materi-title">
                <div class="form-card-head">
                    <span class="icon-chip h-10 w-10" aria-hidden="true">
                        <span class="material-symbols-outlined icon-md text-brand">picture_as_pdf</span>
                    </span>
                    <div class="min-w-0 flex-1">
                        <h2 id="seminar-materi-title" class="font-heading font-semibold text-text-primary">3. Dokumen Materi <span class="seminar-review-required">{{ $jenisLabel }} <span class="text-status-danger" aria-hidden="true">*</span></span></h2>
                        <p class="text-caption text-text-secondary">Pilih salah satu sumber materi.</p>
                    </div>
                </div>

                <div class="mt-5 grid gap-3 sm:grid-cols-2" role="radiogroup" aria-label="Sumber materi">
                    <label class="seminar-review-choice cursor-pointer">
                        <input type="radio" name="materi_source" value="upload" class="seminar-review-radio peer" @checked(old('materi_source', 'upload') === 'upload') onchange="toggleMateriSource(this.value)">
                        <span class="seminar-review-choice-card block h-full rounded-xl border border-border bg-bg-panel p-4 transition">
                            <span class="flex items-center gap-2 pr-6 text-sm font-semibold text-text-primary">
                                <span class="material-symbols-outlined icon-sm text-brand" aria-hidden="true">upload_file</span> Upload file baru
                            </span>
                            <span class="mt-1 block text-xs text-text-secondary">Pilih file dari perangkat Anda.</span>
                            <span class="seminar-review-choice-check" aria-hidden="true"><span class="material-symbols-outlined icon-sm">check_circle</span></span>
                        </span>
                    </label>
                    <label class="seminar-review-choice cursor-pointer">
                        <input type="radio" name="materi_source" value="workspace" class="seminar-review-radio peer" @checked(old('materi_source', 'upload') === 'workspace') onchange="toggleMateriSource(this.value)">
                        <span class="seminar-review-choice-card block h-full rounded-xl border border-border bg-bg-panel p-4 transition">
                            <span class="flex items-center gap-2 pr-6 text-sm font-semibold text-text-primary">
                                <span class="material-symbols-outlined icon-sm text-brand" aria-hidden="true">folder_shared</span> Ambil dari Workspace
                            </span>
                            <span class="mt-1 block text-xs text-text-secondary">Gunakan file yang sudah tersimpan.</span>
                            <span class="seminar-review-choice-check" aria-hidden="true"><span class="material-symbols-outlined icon-sm">check_circle</span></span>
                        </span>
                    </label>
                </div>

                <div class="form-field mt-4 {{ old('materi_source') === 'workspace' ? 'hidden' : '' }}" data-materi-upload>
                    <span class="form-field-label" id="materi-upload-label">File dari perangkat</span>
                    <div class="form-field-body" role="group" aria-labelledby="materi-upload-label">
                        <x-file-upload input="materi_upload" title="Upload Materi" :hint="$fileHint"
                            :accept="$fileAccept" :max-mb="$maxMb" :types="$allowedTypes" />
                    </div>
                </div>

                <div class="form-field mt-4 {{ old('materi_source') === 'workspace' ? '' : 'hidden' }}" data-materi-workspace>
                    <label class="form-field-label" for="materi_workspace_id">File Workspace</label>
                    <div class="form-field-body">
                        <select name="materi_workspace_id" id="materi_workspace_id" class="form-control" @disabled($materiSourceOld !== 'workspace') onchange="toggleMateriSource('workspace')" @if ($workspaceHasError) aria-invalid="true" @endif @if (count($workspaceErrorIds) > 0) aria-describedby="{{ implode(' ', $workspaceErrorIds) }}" @endif>
                            <option value="">— Pilih file workspace —</option>
                            @foreach ($workspaceFiles as $file)
                                <option value="{{ $file->id }}" data-name="{{ $file->original_name }}" @selected(old('materi_workspace_id') == $file->id)>
                                    {{ $file->original_name }} ({{ $file->sizeHuman() }})
                                </option>
                            @endforeach
                        </select>
                        @if ($workspaceFiles->isEmpty())
                            <p class="form-field-hint">Belum ada file yang sesuai di Workspace.</p>
                        @endif
                    </div>
                </div>
                @error('materi_upload') <p class="form-field-error" id="materi_upload-error">{{ $message }}</p> @enderror
                @error('materi_workspace_id') <p class="form-field-error" id="materi_workspace_id-error">{{ $message }}</p> @enderror
            </section>

            {{-- ===== 4. Dokumen Tambahan (opsional) ===== --}}
            <section class="card form-workspace-card p-6" aria-labelledby="seminar-tambahan-title">
                <div class="form-card-head">
                    <span class="icon-chip h-10 w-10" aria-hidden="true">
                        <span class="material-symbols-outlined icon-md text-brand">attach_file</span>
                    </span>
                    <div class="min-w-0 flex flex-wrap items-center gap-2">
                        <h2 id="seminar-tambahan-title" class="font-heading font-semibold text-text-primary">4. Dokumen Tambahan</h2>
                        <span class="badge badge-neutral">Opsional</span>
                    </div>
                </div>

                <div class="form-field mt-5">
                    <span class="form-field-label" id="tambahan-label">File tambahan</span>
                    <div class="form-field-body" role="group" aria-labelledby="tambahan-label">
                        @include('seminar-submission.partials.tambahan-picker', [
                            'typesLabel' => 'PDF, DOC, Excel',
                            'maxFiles' => $tambahanMaxFiles,
                            'maxTotalMb' => $tambahanMaxTotalMb,
                        ])
                    </div>
                </div>

                <div class="form-field mt-5">
                    <span class="form-field-label" id="tautan-label">Tautan</span>
                    <div class="form-field-body" role="group" aria-labelledby="tautan-label" id="tautan-list"
                        @if (count($tautanErrorKeys) > 0) aria-invalid="true" aria-describedby="{{ implode(' ', array_map(fn ($key) => $key === 'tautan' ? 'tautan-error' : 'tautan-items-error', $tautanErrorKeys)) }}" data-review-error-keys="{{ implode(' ', $tautanErrorKeys) }}" @endif>
                        @include('seminar-submission.partials.tautan-rows', [
                            'values' => old('tautan', ['']),
                            'maxLinks' => $tautanMaxLinks,
                        ])
                    </div>
                </div>
            </section>

            {{-- ===== 5. Catatan (opsional) ===== --}}
            <section class="card form-workspace-card p-6" aria-labelledby="seminar-catatan-title">
                <div class="form-card-head">
                    <span class="icon-chip h-10 w-10" aria-hidden="true">
                        <span class="material-symbols-outlined icon-md text-brand">notes</span>
                    </span>
                    <div class="min-w-0 flex flex-wrap items-center gap-2">
                        <h2 id="seminar-catatan-title" class="font-heading font-semibold text-text-primary">5. Catatan Keterangan</h2>
                        <span class="badge badge-neutral">Opsional</span>
                    </div>
                </div>
                <div class="form-field form-field--stack mt-5">
                    <label class="form-field-label sr-only" for="catatan_keterangan">Catatan Keterangan</label>
                    <div class="form-field-body">
                        <textarea name="catatan_keterangan" id="catatan_keterangan" rows="3" class="form-control" @error('catatan_keterangan') aria-invalid="true" aria-describedby="catatan_keterangan-error" @enderror
                            placeholder="Tambahkan catatan atau informasi tambahan...">{{ old('catatan_keterangan') }}</textarea>
                        @error('catatan_keterangan') <p class="form-field-error" id="catatan_keterangan-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </section>

            @if ($defaultCatatan)
                <section class="card form-workspace-card p-5" aria-labelledby="seminar-hardcopy-title">
                    <div class="form-card-head">
                        <span class="icon-chip h-10 w-10" aria-hidden="true">
                            <span class="material-symbols-outlined icon-md text-brand">info</span>
                        </span>
                        <div class="min-w-0">
                            <h2 id="seminar-hardcopy-title" class="font-heading font-semibold text-text-primary">Catatan Penting</h2>
                        </div>
                    </div>
                    <p class="mt-4 whitespace-pre-line text-sm text-text-secondary">{{ $defaultCatatan }}</p>
                </section>
            @endif

            {{-- ===== Action bar (desktop) / sticky bottom bar (ponsel) ===== --}}
            <div class="card form-workspace-card seminar-review-mobilebar flex flex-wrap items-center gap-2 p-5" data-review-mobilebar>
                <a href="{{ route('dashboard') }}" class="btn-ghost px-4 py-2 text-sm font-medium" data-review-leave>Batal</a>
                <button type="button" class="btn-secondary px-4 py-2 text-sm font-medium" data-review-open aria-haspopup="dialog" aria-controls="seminar-review-sheet">Lihat ringkasan</button>
                <button type="submit" class="btn-primary ml-auto inline-flex items-center gap-2 px-5 py-2 text-sm font-medium" data-review-submit>
                    <span data-review-submit-label>Kirim Pengajuan</span>
                </button>
            </div>
        </div>

        <aside class="form-workspace-panel seminar-review-panel" data-review-panel aria-label="Ringkasan pengajuan">
            @include('seminar-submission.partials.review-summary', [
                'reviewMode' => 'panel',
                'mahasiswaTa' => $mahasiswaTa,
                'jenis' => $jenis,
                'jenisOptions' => $jenisOptions,
                'undanganOptions' => $undanganOptions,
                'workspaceFiles' => $workspaceFiles,
            ])
        </aside>
    </form>

    <dialog class="seminar-review-sheet" id="seminar-review-sheet" data-review-sheet
        aria-labelledby="seminar-review-title-sheet" aria-modal="true">
        @include('seminar-submission.partials.review-summary', [
            'reviewMode' => 'sheet',
            'mahasiswaTa' => $mahasiswaTa,
            'jenis' => $jenis,
            'jenisOptions' => $jenisOptions,
            'undanganOptions' => $undanganOptions,
            'workspaceFiles' => $workspaceFiles,
        ])
    </dialog>
</div>
@endsection

@section('scripts')
@include('partials.form-workspace-script')
<script>
    function toggleMateriSource(source) {
        var upload = document.getElementById('materi_upload');
        var workspace = document.getElementById('materi_workspace_id');
        var blockUpload = document.querySelector('[data-materi-upload]');
        var blockWorkspace = document.querySelector('[data-materi-workspace]');
        var radioWorkspace = document.querySelector('input[name="materi_source"][value="workspace"]');
        var radioUpload = document.querySelector('input[name="materi_source"][value="upload"]');
        var isWorkspace = source === 'workspace';
        if (radioWorkspace) radioWorkspace.checked = isWorkspace;
        if (radioUpload) radioUpload.checked = !isWorkspace;
        if (blockUpload) blockUpload.classList.toggle('hidden', isWorkspace);
        if (blockWorkspace) blockWorkspace.classList.toggle('hidden', !isWorkspace);
        if (upload) upload.disabled = isWorkspace;
        if (workspace) workspace.disabled = !isWorkspace;
        if (typeof window.seminarReviewRefresh === 'function') window.seminarReviewRefresh();
        if (typeof window.seminarReviewSyncErrorState === 'function') window.seminarReviewSyncErrorState();
    }
</script>
<script>
    (function () {
        'use strict';

        var root = document.querySelector('[data-review-root]');
        var form = document.getElementById('seminar-form');
        if (!root || !form) return;

        var dialog = root.querySelector('[data-review-sheet]');
        var openBtn = root.querySelector('[data-review-open]');
        var lastTrigger = null;
        var suppressRestoreFocus = false;
        var pendingAfterClose = null;
        var dirty = false;
        var submitting = false;
        var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

        function formatDate(value) {
            if (!value) return '';
            var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(value);
            if (!m) return value;
            var month = parseInt(m[2], 10);
            return parseInt(m[3], 10) + ' ' + (MONTHS[month - 1] || m[2]) + ' ' + m[1];
        }

        function formatTime(value) {
            if (!value) return '';
            var m = /^(\d{1,2}):(\d{2})/.exec(value);
            if (!m) return value;
            return ('0' + m[1]).slice(-2) + '.' + m[2] + ' WIB';
        }

        function valueOf(selector) {
            var el = form.querySelector(selector);
            return el ? (el.value || '') : '';
        }

        function setReviewValue(name, text) {
            root.querySelectorAll('[data-review-value="' + name + '"]').forEach(function (el) {
                el.textContent = text;
            });
        }

        function setReviewStatus(missing) {
            var text = missing === 0 ? 'Semua wajib lengkap' : 'Ada ' + missing + ' isian wajib belum lengkap';
            root.querySelectorAll('[data-review-status]').forEach(function (el) {
                el.textContent = text;
                el.setAttribute('data-state', missing === 0 ? 'complete' : 'incomplete');
            });
        }

        function refresh() {
            if (!form) return;

            var jenisSelect = document.getElementById('jenis');
            var jenisMap = {};
            try { jenisMap = JSON.parse(jenisSelect ? (jenisSelect.dataset.jenisLabels || '{}') : '{}'); } catch (e) { jenisMap = {}; }
            var jenisText = '';
            if (jenisSelect) {
                if (jenisMap[jenisSelect.value]) {
                    jenisText = jenisMap[jenisSelect.value];
                } else if (jenisSelect.options && jenisSelect.selectedIndex >= 0 && jenisSelect.options[jenisSelect.selectedIndex]) {
                    jenisText = jenisSelect.options[jenisSelect.selectedIndex].textContent.split(' — ')[0].trim();
                } else {
                    jenisText = jenisSelect.value || '';
                }
            }
            setReviewValue('jenis', jenisText);

            var tanggal = valueOf('#tanggal');
            var waktu = valueOf('#waktu');
            var lokasi = valueOf('#lokasi').trim();
            var tanggalWaktu = [formatDate(tanggal), formatTime(waktu)].filter(Boolean).join(' · ');
            var jadwalParts = [];
            if (tanggalWaktu) jadwalParts.push(tanggalWaktu);
            if (lokasi) jadwalParts.push(lokasi);
            setReviewValue('jadwal', jadwalParts.length ? jadwalParts.join('\n') : 'Belum dijadwalkan');

            var undanganInput = document.getElementById('undangan');
            var undanganFile = undanganInput && undanganInput.files && undanganInput.files.length ? undanganInput.files[0].name : '';
            var recipients = Array.prototype.slice.call(form.querySelectorAll('input[name="undangan_kepada[]"]:checked'));
            var recipientNames = recipients.map(function (cb) {
                return cb.getAttribute('data-recipient-name') || cb.value || '';
            });
            var undanganText = (undanganFile || 'Belum diunggah') + ' · ' + recipients.length + ' penerima';
            if (recipientNames.length) undanganText += ' (' + recipientNames.join(', ') + ')';
            setReviewValue('undangan', undanganText);

            var sourceRadio = form.querySelector('input[name="materi_source"]:checked');
            var source = sourceRadio ? sourceRadio.value : 'upload';
            var materiText = 'Belum dipilih';
            var materiComplete = false;
            if (source === 'workspace') {
                var ws = document.getElementById('materi_workspace_id');
                if (ws && ws.value && ws.selectedIndex >= 0) {
                    var opt = ws.options[ws.selectedIndex];
                    var rawName = opt ? (opt.getAttribute('data-name') || opt.textContent.split(' (')[0]) : ws.value;
                    materiText = rawName.trim();
                    materiComplete = true;
                }
            } else {
                var materiUpload = document.getElementById('materi_upload');
                if (materiUpload && materiUpload.files && materiUpload.files.length) {
                    materiText = materiUpload.files[0].name;
                    materiComplete = true;
                }
            }
            setReviewValue('materi', materiText);

            var tambahanInput = document.getElementById('dokumen_tambahan');
            var fileCount = tambahanInput && tambahanInput.files ? tambahanInput.files.length : 0;
            var linkCount = 0;
            form.querySelectorAll('input[name="tautan[]"]').forEach(function (el) {
                if ((el.value || '').trim() !== '') linkCount++;
            });
            setReviewValue('tambahan', (fileCount === 0 && linkCount === 0)
                ? 'Belum ditambahkan'
                : fileCount + ' file · ' + linkCount + ' tautan');

            var catatanRaw = valueOf('#catatan_keterangan').replace(/\s+/g, ' ').trim();
            var catatanText = catatanRaw === ''
                ? 'Belum diisi'
                : (catatanRaw.length > 80 ? catatanRaw.slice(0, 80).trim() + '…' : catatanRaw);
            setReviewValue('catatan', catatanText);

            var missing = 0;
            if (!jenisSelect || !jenisSelect.value) missing++;
            if (!tanggal) missing++;
            if (!waktu) missing++;
            if (!(undanganInput && undanganInput.files && undanganInput.files.length)) missing++;
            if (recipients.length === 0) missing++;
            if (!materiComplete) missing++;
            setReviewStatus(missing);
            syncListDirty();
        }

        window.seminarReviewRefresh = refresh;

        function markDirty() {
            if (!submitting) dirty = true;
        }

        form.addEventListener('input', function () {
            markDirty();
            refresh();
        });

        form.addEventListener('change', function () {
            markDirty();
            refresh();
        });

        function listState() {
            var tautanValues = Array.prototype.map.call(form.querySelectorAll('input[name="tautan[]"]'), function (el) {
                return el.value;
            }).join('\u0001');
            var multiInput = document.getElementById('dokumen_tambahan');
            var fileNames = multiInput && multiInput.files
                ? Array.prototype.map.call(multiInput.files, function (file) {
                    return file.name + ':' + file.size + ':' + file.lastModified;
                }).join('\u0001')
                : '';
            return tautanValues + '\u0002' + fileNames;
        }

        var lastListState = null;

        function syncListDirty() {
            var state = listState();
            if (lastListState === null) {
                lastListState = state;
                return;
            }
            if (state !== lastListState) {
                lastListState = state;
                markDirty();
            }
        }

        var clickListSnapshot = null;
        var clickInsideList = false;

        form.addEventListener('click', function (event) {
            if (!(event.target instanceof Element)) return;
            clickInsideList = !!event.target.closest('#tautan-list, [data-multi-upload]');
            clickListSnapshot = clickInsideList && event.target.closest('button') ? listState() : null;
        }, true);

        form.addEventListener('click', function (event) {
            if (!(event.target instanceof Element)) return;
            if (!clickInsideList) {
                clickListSnapshot = null;
                return;
            }
            clickInsideList = false;
            if (clickListSnapshot !== null) {
                if (listState() !== clickListSnapshot) {
                    markDirty();
                }
                clickListSnapshot = null;
            }
            refresh();
        });

        function observeList(list) {
            if (!list) return;
            var observer = new MutationObserver(function () { refresh(); });
            observer.observe(list, { childList: true, subtree: true });
        }

        var multiList = form.querySelector('[data-multi-list]');
        observeList(multiList);
        form.querySelectorAll('[data-tautan-list]').forEach(observeList);

        function isTargetUsable(el) {
            if (!el || !(el instanceof Element)) return false;
            if (el.closest('[hidden], .hidden, [aria-hidden="true"]')) return false;
            if (typeof el.matches === 'function' && el.matches(':disabled')) return false;
            if (typeof el.getClientRects === 'function' && el.getClientRects().length === 0) return false;
            return true;
        }

        function firstUsableTarget(candidates) {
            for (var i = 0; i < candidates.length; i++) {
                if (isTargetUsable(candidates[i])) return candidates[i];
            }
            return null;
        }

        function materiSourceValue() {
            var checked = form.querySelector('input[name="materi_source"]:checked');
            return checked ? checked.value : 'upload';
        }

        function materiTargets() {
            var checked = form.querySelector('input[name="materi_source"]:checked');
            var radios = Array.prototype.slice.call(form.querySelectorAll('input[name="materi_source"]'));
            var upload = document.getElementById('materi_upload');
            var workspace = document.getElementById('materi_workspace_id');
            if (materiSourceValue() === 'workspace') {
                return [workspace, checked, upload].concat(radios);
            }
            return [upload, checked, workspace].concat(radios);
        }

        function targetFor(kind) {
            if (kind === 'jenis') return firstUsableTarget([document.getElementById('jenis')]);
            if (kind === 'jadwal') return firstUsableTarget([document.getElementById('tanggal'), document.getElementById('waktu'), document.getElementById('lokasi')]);
            if (kind === 'undangan') return firstUsableTarget([document.getElementById('undangan'), form.querySelector('[data-upload-pick="undangan"]')]);
            if (kind === 'materi') {
                var checked = form.querySelector('input[name="materi_source"]:checked');
                var radios = Array.prototype.slice.call(form.querySelectorAll('input[name="materi_source"]'));
                if (materiSourceValue() === 'workspace') {
                    return firstUsableTarget([document.getElementById('materi_workspace_id'), checked].concat(radios));
                }
                return firstUsableTarget([checked, document.getElementById('materi_upload')].concat(radios));
            }
            if (kind === 'tambahan') return firstUsableTarget([document.getElementById('dokumen_tambahan'), form.querySelector('[data-multi-drop]')]);
            if (kind === 'catatan') return firstUsableTarget([document.getElementById('catatan_keterangan')]);
            return null;
        }

        function resolveErrorTarget(id) {
            if (id === 'materi_upload' || id === 'materi_workspace_id') {
                return firstUsableTarget(materiTargets());
            }
            var candidates = [document.getElementById(id)];
            if (id === 'tautan-list') {
                candidates = candidates.concat(Array.prototype.slice.call(form.querySelectorAll('#tautan-list input[name="tautan[]"]')));
            } else if (id === 'dokumen_tambahan') {
                candidates.push(form.querySelector('[data-multi-drop]'));
            } else if (id === 'undangan-kepada') {
                candidates = candidates.concat(Array.prototype.slice.call(form.querySelectorAll('input[name="undangan_kepada[]"]')));
            }
            return firstUsableTarget(candidates);
        }

        function focusElement(el, smooth) {
            if (!el) return;
            if (!el.hasAttribute('tabindex') && !/^(INPUT|SELECT|TEXTAREA|BUTTON|A)$/.test(el.tagName)) {
                el.setAttribute('tabindex', '-1');
            }
            try { el.focus({ preventScroll: true }); } catch (e) { el.focus(); }
            if (typeof el.scrollIntoView === 'function') {
                var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                el.scrollIntoView({ behavior: (smooth && !reduce) ? 'smooth' : 'auto', block: 'center' });
            }
        }

        function focusTarget(kind) {
            focusElement(targetFor(kind), true);
        }

        function openSheet(trigger) {
            if (!dialog) return;
            lastTrigger = trigger || openBtn || document.activeElement;
            pendingAfterClose = null;
            suppressRestoreFocus = false;
            if (typeof dialog.showModal === 'function') {
                if (!dialog.open) dialog.showModal();
            } else {
                dialog.setAttribute('open', 'open');
            }
            var closeBtn = dialog.querySelector('[data-review-close]');
            if (closeBtn) closeBtn.focus();
        }

        function closeSheet() {
            if (!dialog) return;
            if (typeof dialog.close === 'function' && dialog.open) {
                dialog.close();
            } else {
                dialog.removeAttribute('open');
            }
        }

        function afterSheetClosed(action) {
            if (!dialog) {
                action();
                return;
            }
            pendingAfterClose = action;
            suppressRestoreFocus = true;
            closeSheet();
            if (!dialog.open) {
                setTimeout(function () {
                    if (!pendingAfterClose) return;
                    var run = pendingAfterClose;
                    pendingAfterClose = null;
                    run();
                }, 30);
            }
        }

        if (openBtn) {
            openBtn.addEventListener('click', function (event) {
                event.preventDefault();
                openSheet(openBtn);
            });
        }

        if (dialog) {
            dialog.addEventListener('click', function (event) {
                if (!(event.target instanceof Element)) return;

                var sheetSubmit = event.target.closest('[data-review-submit]');
                if (sheetSubmit && dialog.contains(sheetSubmit)) {
                    event.preventDefault();
                    if (submitting || pendingAfterClose) return;
                    var valid = form.checkValidity();
                    var firstInvalid = valid ? null : form.querySelector(':invalid');
                    afterSheetClosed(function () {
                        if (valid) {
                            if (submitting) return;
                            if (typeof form.requestSubmit === 'function') {
                                form.requestSubmit();
                            } else {
                                var submitEvent = new Event('submit', { bubbles: true, cancelable: true });
                                if (form.dispatchEvent(submitEvent)) form.submit();
                            }
                        } else {
                            try { form.reportValidity(); } catch (e) {}
                            focusElement(firstInvalid, true);
                        }
                    });
                    return;
                }

                if (event.target.closest('[data-review-close]')) {
                    event.preventDefault();
                    closeSheet();
                    return;
                }
                if (event.target === dialog) {
                    closeSheet();
                }
            });

            dialog.addEventListener('close', function () {
                var trigger = lastTrigger;
                lastTrigger = null;
                if (pendingAfterClose) {
                    var run = pendingAfterClose;
                    pendingAfterClose = null;
                    suppressRestoreFocus = false;
                    run();
                    return;
                }
                if (!suppressRestoreFocus && trigger && typeof trigger.focus === 'function') {
                    trigger.focus();
                }
                suppressRestoreFocus = false;
            });
        }

        document.addEventListener('click', function (event) {
            if (!(event.target instanceof Element)) return;

            var jump = event.target.closest('[data-review-jump]');
            if (jump) {
                event.preventDefault();
                var kind = jump.getAttribute('data-review-jump');
                if (dialog && jump.closest('[data-review-sheet]')) {
                    afterSheetClosed(function () { focusTarget(kind); });
                } else {
                    focusTarget(kind);
                }
                return;
            }

            var errorLink = event.target.closest('[data-review-error-link]');
            if (errorLink) {
                event.preventDefault();
                var href = errorLink.getAttribute('href') || '';
                var id = href.charAt(0) === '#' ? href.slice(1) : (errorLink.getAttribute('data-review-error-link') || '');
                var target = resolveErrorTarget(id);
                if (target) {
                    focusElement(target, false);
                }
            }
        });

        function confirmLeave(event) {
            if (submitting || !dirty) return;
            if (!window.confirm('Perubahan belum tersimpan. Yakin ingin meninggalkan halaman?')) {
                event.preventDefault();
                event.stopPropagation();
                return;
            }
            dirty = false;
        }

        root.querySelectorAll('[data-review-leave]').forEach(function (el) {
            el.addEventListener('click', confirmLeave);
        });

        window.addEventListener('beforeunload', function (event) {
            if (!dirty || submitting) return;
            event.preventDefault();
            event.returnValue = '';
        });

        form.addEventListener('submit', function () {
            if (submitting) return;
            submitting = true;
            dirty = false;
            root.querySelectorAll('[data-review-submit]').forEach(function (btn) {
                btn.disabled = true;
                btn.setAttribute('aria-busy', 'true');
                var label = btn.querySelector('[data-review-submit-label]');
                if (label) {
                    label.textContent = 'Mengirim…';
                } else {
                    btn.textContent = 'Mengirim…';
                }
            });
        });

        var materiUploadDescribedBase = null;
        var materiWorkspaceDescribedBase = null;

        function describedByTokens(el) {
            if (!el) return [];
            return (el.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
        }

        function addDescribedBy(el, id) {
            if (!el || !id) return;
            var tokens = describedByTokens(el);
            if (tokens.indexOf(id) === -1) tokens.push(id);
            el.setAttribute('aria-describedby', tokens.join(' '));
        }

        function ensureErrorId(el, preferredId) {
            if (!el) return '';
            if (el.id) return el.id;
            var base = preferredId || 'field-error';
            var id = base;
            var suffix = 2;
            while (document.getElementById(id)) {
                id = base + '-' + suffix++;
            }
            el.id = id;
            return id;
        }

        function bindUploadError(inputId, preferredId) {
            var input = document.getElementById(inputId);
            var uploadRoot = document.querySelector('[data-upload="' + inputId + '"]');
            if (!input || !uploadRoot) return null;
            var errorEl = uploadRoot.querySelector('p.text-status-danger:not([data-upload-error])');
            if (!errorEl) return null;
            var errorId = ensureErrorId(errorEl, preferredId || (inputId + '-error'));
            input.setAttribute('aria-invalid', 'true');
            if (inputId !== 'materi_upload') addDescribedBy(input, errorId);
            return errorEl;
        }

        function bindGroupErrors() {
            var multiRoot = document.querySelector('[data-multi-upload="dokumen_tambahan"]');
            var multiInput = document.getElementById('dokumen_tambahan');
            if (multiRoot && multiInput) {
                var multiErrors = Array.prototype.filter.call(multiRoot.querySelectorAll('p.text-status-danger'), function (p) {
                    return !p.hasAttribute('data-multi-error');
                });
                var multiIds = multiErrors.map(function (p, index) {
                    return ensureErrorId(p, index === 0 ? 'dokumen_tambahan-error' : 'dokumen_tambahan-files-error');
                });
                if (multiIds.length) {
                    multiInput.setAttribute('aria-invalid', 'true');
                    multiIds.forEach(function (id) { addDescribedBy(multiInput, id); });
                }
            }

            var tautanList = document.getElementById('tautan-list');
            if (tautanList) {
                var tautanErrors = Array.prototype.slice.call(tautanList.querySelectorAll('p.text-status-danger'));
                var errorKeys = (tautanList.getAttribute('data-review-error-keys') || '').split(/\s+/).filter(Boolean);
                var tautanIds = tautanErrors.map(function (p, index) {
                    var key = errorKeys[index] || '';
                    var preferred = key === 'tautan.*'
                        ? 'tautan-items-error'
                        : (key === 'tautan' ? 'tautan-error' : (index === 0 ? 'tautan-error' : 'tautan-error-' + (index + 1)));
                    return ensureErrorId(p, preferred);
                });
                if (tautanIds.length) {
                    tautanList.setAttribute('aria-invalid', 'true');
                    tautanIds.forEach(function (id) { addDescribedBy(tautanList, id); });
                }
            }
        }

        function syncMateriErrorAria() {
            var isWorkspace = materiSourceValue() === 'workspace';
            var upload = document.getElementById('materi_upload');
            var workspace = document.getElementById('materi_workspace_id');
            var uploadRoot = document.querySelector('[data-upload="materi_upload"]');
            var componentError = uploadRoot ? uploadRoot.querySelector('p.text-status-danger:not([data-upload-error])') : null;
            var outerError = document.getElementById('materi_upload-error');

            if (upload) {
                var uploadTokens = (materiUploadDescribedBase || []).slice();
                if (!isWorkspace && componentError) {
                    var componentId = ensureErrorId(componentError, 'materi_upload-component-error');
                    if (uploadTokens.indexOf(componentId) === -1) uploadTokens.push(componentId);
                }
                if (uploadTokens.length) upload.setAttribute('aria-describedby', uploadTokens.join(' '));
                else upload.removeAttribute('aria-describedby');
            }

            if (workspace) {
                var workspaceTokens = (materiWorkspaceDescribedBase || []).slice();
                if (isWorkspace && outerError) {
                    var outerId = ensureErrorId(outerError, 'materi_upload-error');
                    if (workspaceTokens.indexOf(outerId) === -1) workspaceTokens.push(outerId);
                }
                if (workspaceTokens.length) workspace.setAttribute('aria-describedby', workspaceTokens.join(' '));
                else workspace.removeAttribute('aria-describedby');
            }
        }

        window.seminarReviewSyncErrorState = syncMateriErrorAria;

        function init() {
            bindUploadError('undangan');
            bindUploadError('materi_upload', 'materi_upload-component-error');
            bindGroupErrors();

            var uploadInput = document.getElementById('materi_upload');
            var uploadRoot = document.querySelector('[data-upload="materi_upload"]');
            var componentError = uploadRoot ? uploadRoot.querySelector('p.text-status-danger:not([data-upload-error])') : null;
            var workspaceSelect = document.getElementById('materi_workspace_id');
            var componentErrorId = componentError ? ensureErrorId(componentError, 'materi_upload-component-error') : '';
            materiUploadDescribedBase = describedByTokens(uploadInput).filter(function (token) {
                return token !== 'materi_upload-error' && token !== componentErrorId;
            });
            materiWorkspaceDescribedBase = describedByTokens(workspaceSelect).filter(function (token) {
                return token !== 'materi_upload-error';
            });
            syncMateriErrorAria();

            var checkedSource = form.querySelector('input[name="materi_source"]:checked');
            if (checkedSource && typeof window.toggleMateriSource === 'function') {
                window.toggleMateriSource(checkedSource.value);
            }
            refresh();

            var errorsBox = root.querySelector('[data-review-errors]');
            if (errorsBox) {
                try { errorsBox.focus({ preventScroll: false }); } catch (e) { errorsBox.focus(); }
            }
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', init);
        } else {
            init();
        }
    })();
</script>
@endsection
