@extends('layouts.app')

@section('title', 'Pengajuan '.$jenisLabel)

@section('content')
@php
    $typesLabel = strtoupper(implode(', ', $allowedTypes));
    $fileHint = $typesLabel.' • Maks. '.$maxMb.' MB';
    $reviewErrorTargets = [
        'jenis' => 'jenis',
        'tanggal' => 'tanggal',
        'waktu' => 'waktu',
        'lokasi' => 'lokasi',
        'meeting_link' => 'meeting_link',
        'undangan' => 'undangan',
        'undangan_kepada' => 'undangan-kepada',
        'materi_upload' => 'materi_upload',
        'materi_workspace_id' => 'materi_workspace_id',
        'dokumen_tambahan' => 'dokumen_tambahan',
        'tautan' => 'tautan-list',
        'catatan_keterangan' => 'catatan_keterangan',
    ];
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
                @foreach ($errors->getMessages() as $errorKey => $errorMessages)
                    @php
                        $baseErrorKey = explode('.', $errorKey)[0];
                        $errorTargetId = $reviewErrorTargets[$baseErrorKey] ?? $baseErrorKey;
                    @endphp
                    @foreach ($errorMessages as $errorMessage)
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

                <div class="mt-5 grid gap-4 sm:grid-cols-2">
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
                        <select name="materi_workspace_id" id="materi_workspace_id" class="form-control" @disabled(old('materi_source') !== 'workspace') onchange="toggleMateriSource('workspace')" @error('materi_workspace_id') aria-invalid="true" aria-describedby="materi_workspace_id-error" @enderror>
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
                    <div class="form-field-body" role="group" aria-labelledby="tautan-label" id="tautan-list">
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
        var pendingFocusKind = null;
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

        form.addEventListener('click', function (event) {
            if (!(event.target instanceof Element)) return;
            if (event.target.closest('button') && !event.target.closest('[data-review-jump], [data-review-open], [data-review-close]')) {
                markDirty();
            }
        });

        function observeList(list) {
            if (!list) return;
            var observer = new MutationObserver(function () { refresh(); });
            observer.observe(list, { childList: true, subtree: true });
        }

        var multiList = form.querySelector('[data-multi-list]');
        observeList(multiList);
        form.querySelectorAll('[data-tautan-list]').forEach(observeList);

        function targetFor(kind) {
            if (kind === 'jenis') return document.getElementById('jenis');
            if (kind === 'jadwal') return document.getElementById('tanggal');
            if (kind === 'undangan') return document.getElementById('undangan') || form.querySelector('[data-upload-pick="undangan"]');
            if (kind === 'materi') return form.querySelector('input[name="materi_source"]:checked') || document.getElementById('materi_upload');
            if (kind === 'tambahan') return document.getElementById('dokumen_tambahan');
            if (kind === 'catatan') return document.getElementById('catatan_keterangan');
            return null;
        }

        function focusTarget(kind) {
            var el = targetFor(kind);
            if (!el) return;
            try { el.focus({ preventScroll: true }); } catch (e) { el.focus(); }
            if (typeof el.scrollIntoView === 'function') {
                var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                el.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'center' });
            }
        }

        function openSheet(trigger) {
            if (!dialog) return;
            lastTrigger = trigger || openBtn || document.activeElement;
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

        if (openBtn) {
            openBtn.addEventListener('click', function (event) {
                event.preventDefault();
                openSheet(openBtn);
            });
        }

        if (dialog) {
            dialog.addEventListener('click', function (event) {
                if (!(event.target instanceof Element)) return;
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
                if (pendingFocusKind) {
                    var pendingKind = pendingFocusKind;
                    pendingFocusKind = null;
                    suppressRestoreFocus = false;
                    focusTarget(pendingKind);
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
                var inDialog = !!(dialog && jump.closest('[data-review-sheet]'));
                if (inDialog) {
                    pendingFocusKind = kind;
                    suppressRestoreFocus = true;
                    closeSheet();
                    if (!dialog || !dialog.open) {
                        // Fallback untuk browser tanpa event close native.
                        setTimeout(function () {
                            if (pendingFocusKind) {
                                var fallbackKind = pendingFocusKind;
                                pendingFocusKind = null;
                                suppressRestoreFocus = false;
                                focusTarget(fallbackKind);
                            }
                        }, 30);
                    }
                } else {
                    focusTarget(kind);
                }
                return;
            }

            var errorLink = event.target.closest('[data-review-error-link]');
            if (errorLink) {
                event.preventDefault();
                var href = errorLink.getAttribute('href') || '';
                var id = href.charAt(0) === '#' ? href.slice(1) : '';
                var target = id ? document.getElementById(id) : null;
                if (target) {
                    if (!target.hasAttribute('tabindex') && !/^(INPUT|SELECT|TEXTAREA|BUTTON|A)$/.test(target.tagName)) {
                        target.setAttribute('tabindex', '-1');
                    }
                    try { target.focus({ preventScroll: true }); } catch (e) { target.focus(); }
                    if (typeof target.scrollIntoView === 'function') {
                        target.scrollIntoView({ block: 'center' });
                    }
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

        function bindUploadError(inputId) {
            var input = document.getElementById(inputId);
            var uploadRoot = document.querySelector('[data-upload="' + inputId + '"]');
            if (!input || !uploadRoot) return;
            var errorEl = uploadRoot.querySelector('p.text-status-danger:not([data-upload-error])');
            if (!errorEl) return;
            if (!errorEl.id) errorEl.id = inputId + '-error';
            input.setAttribute('aria-invalid', 'true');
            var describedBy = (input.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
            if (describedBy.indexOf(errorEl.id) === -1) describedBy.push(errorEl.id);
            input.setAttribute('aria-describedby', describedBy.join(' '));
        }

        function init() {
            var checkedSource = form.querySelector('input[name="materi_source"]:checked');
            if (checkedSource && typeof window.toggleMateriSource === 'function') {
                window.toggleMateriSource(checkedSource.value);
            }
            refresh();
            bindUploadError('undangan');
            bindUploadError('materi_upload');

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
