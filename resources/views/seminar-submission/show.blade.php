@extends('layouts.app')

@section('title', 'Detail '.$submission->jenisLabel())

@section('content')
@php
    // Tautan video conference kini kolom tersendiri; fallback parse dari
    // `lokasi` hanya untuk data lama yang belum termigrasi.
    $meetingLink = $meetingLink ?? $submission->effectiveMeetingLink();
    $locationText = $locationText ?? $submission->locationText();
@endphp

<div class="detail-workspace space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <h1 class="font-heading font-semibold text-page text-text-primary">Detail {{ $submission->jenisLabel() }}</h1>
            <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-text-secondary">
                <span class="font-medium text-text-primary">{{ $submission->mahasiswaTa->mahasiswa?->name }}</span>
                <span>{{ $submission->tanggal?->translatedFormat('d M Y') ?? '—' }} · {{ $submission->waktu?->format('H:i') ?? '—' }}</span>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($isMember && $submission->isUpdatableByStudent())
                <a href="{{ route('seminar-submission.edit', $submission) }}" class="px-4 py-2 rounded-xl bg-bg-hover text-text-primary text-sm font-medium hover:bg-border">Edit</a>
            @elseif ($isMember && $submission->isEditApproved())
                <span class="self-center text-xs text-status-info">
                    Izin edit berlaku sampai {{ $submission->editApprovalExpiresAt()?->translatedFormat('d M Y') }}.
                </span>
            @elseif ($isMember && $submission->isMenungguPersetujuanEdit())
                <span class="self-center text-xs text-status-pending">
                    Permintaan izin edit sedang menunggu persetujuan dosen.
                </span>
            @elseif ($isMember && $submission->bisaMintaEdit())
                <form method="POST" action="{{ route('seminar-submission.minta-edit', $submission) }}"
                      onsubmit="return confirm('Edit bahan ini? Karena seminar/sidang sudah selesai, perubahan perlu persetujuan dosen lebih dulu.')">
                    @csrf
                    <button class="px-4 py-2 rounded-xl bg-bg-hover text-text-primary text-sm font-medium hover:bg-border"
                            title="Perubahan setelah selesai perlu persetujuan dosen">
                        Edit
                    </button>
                </form>
            @elseif ($isMember)
                <span class="self-center text-xs text-text-secondary">
                    Bahan {{ $submission->jenisLabel() }} sudah melewati fase program saat ini — hanya dapat dilihat.
                </span>
            @endif
            <a href="{{ route('dashboard') }}" class="px-4 py-2 rounded-xl bg-bg-hover text-text-primary text-sm font-medium hover:bg-border">← Dashboard</a>
        </div>
    </div>

    <div class="detail-workspace-grid">
        <div class="space-y-5 min-w-0">
            <section class="card p-5 sm:p-6" aria-labelledby="seminar-schedule-title">
                <div class="flex flex-wrap items-start justify-between gap-3 mb-5"><div><h2 id="seminar-schedule-title" class="font-heading font-semibold text-lg text-text-primary">Jadwal {{ $submission->jenisLabel() }}</h2><p class="text-sm text-text-secondary mt-1">Informasi jadwal dan tempat pelaksanaan.</p></div><span class="badge badge-info">{{ $submission->statusLabel() }}</span></div>
                <div class="seminar-schedule-grid text-sm">
                    <div class="rounded-xl bg-bg-panel border border-border p-4 min-w-0"><x-icon name="calendar" class="text-status-info icon-md" /><p class="text-xs text-text-secondary mt-2">Tanggal</p><p class="font-semibold text-text-primary mt-1">{{ $submission->tanggal?->translatedFormat('d M Y') ?? '—' }}</p><p class="text-xs text-text-secondary">{{ $submission->tanggal?->locale('id')->translatedFormat('l') }}</p></div>
                    <div class="rounded-xl bg-bg-panel border border-border p-4 min-w-0"><x-icon name="clock" class="text-status-info icon-md" /><p class="text-xs text-text-secondary mt-2">Waktu</p><p class="font-semibold text-text-primary mt-1">{{ $submission->waktu?->format('H:i') ?? '—' }} WIB</p></div>
                    <div class="rounded-xl bg-bg-panel border border-border p-4 min-w-0 detail-workspace-card"><x-icon name="map-pin" class="text-status-info icon-md" /><p class="text-xs text-text-secondary mt-2">Lokasi</p><p class="font-semibold text-text-primary mt-1">{{ $locationText !== '' ? $locationText : ($meetingLink ? 'Pertemuan daring' : '—') }}</p></div>
                    <div class="rounded-xl bg-bg-panel border border-border p-4 min-w-0"><x-icon name="video" class="text-status-info icon-md" /><p class="text-xs text-text-secondary mt-2">Video Conference</p><p class="font-semibold text-text-primary mt-1">{{ $meetingLink ? 'Tersedia' : 'Tidak tersedia' }}</p></div>
                </div>
                @if ($meetingLink)
                    <div class="mt-4 rounded-xl border border-border bg-bg-panel p-4 flex flex-wrap items-center justify-between gap-3 min-w-0">
                        <div class="min-w-0"><p class="text-xs text-text-secondary">Link pertemuan</p><p class="text-sm text-status-info truncate" title="{{ $meetingLink }}">{{ $meetingLink }}</p></div>
                        <div class="flex flex-wrap gap-2">
                            <a href="{{ $meetingLink }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-brand text-on-accent text-sm font-medium hover:opacity-90 detail-workspace-card">
                                <x-icon name="external-link" class="icon-sm" /> Buka Tautan
                            </a>
                        </div>
                    </div>
                @endif
            </section>

            <section class="card p-5 sm:p-6 space-y-4" aria-labelledby="seminar-documents-title">
                <h2 id="seminar-documents-title" class="font-heading font-semibold text-text-primary">Dokumen</h2>
                <article class="rounded-xl bg-bg-panel border border-border p-4 detail-workspace-card seminar-document-row">
                    <div class="flex items-start gap-3 min-w-0">
                        <x-icon name="file-text" class="text-accent-blue" />
                        <div class="min-w-0">
                            <h3 class="text-sm font-semibold text-text-primary">Surat Undangan</h3>
                            <p class="text-sm text-text-primary mt-1 truncate" title="{{ $submission->undangan_original_name ?: 'Dokumen undangan' }}">{{ $submission->undangan_original_name ?: 'Dokumen undangan' }}</p>
                            <p class="text-xs text-text-secondary mt-1">Diundang: {{ $submission->undanganKepadaLabel() }}</p>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2 shrink-0">
                        @if ($submission->isUndanganPdf())
                            <a href="{{ route('seminar-submission.undangan-preview', $submission) }}" target="_blank" rel="noopener noreferrer" class="px-3 py-2 rounded-xl bg-bg-hover text-text-primary text-sm font-medium hover:bg-border">Buka PDF</a>
                        @endif
                        <a href="{{ route('seminar-submission.undangan-download', $submission) }}" class="px-3 py-2 rounded-xl bg-bg-hover text-text-primary text-sm font-medium hover:bg-border">Download</a>
                    </div>
                </article>
                @if ($submission->materi_path)
                    <article class="rounded-xl bg-bg-panel border border-border p-4 detail-workspace-card seminar-document-row">
                        <div class="flex items-start gap-3 min-w-0">
                            <x-icon name="file-text" class="text-accent-orange" />
                            <div class="min-w-0">
                                <h3 class="text-sm font-semibold text-text-primary">Dokumen Materi</h3>
                                <p class="text-sm text-text-primary mt-1 truncate" title="{{ $submission->materi_original_name ?: 'Dokumen materi' }}">{{ $submission->materi_original_name ?: 'Dokumen materi' }}</p>
                                <p class="text-xs text-text-secondary mt-1">{{ $submission->materiFromWorkspace() ? 'Dari workspace' : 'Upload baru' }}</p>
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-2 shrink-0">
                            @if ($canAnnotate)
                                <a href="{{ route('seminar-annotation.show', $submission) }}" class="px-3 py-2 rounded-xl bg-brand text-on-accent text-sm font-medium hover:opacity-90" data-buka-anotasi>Buka &amp; Anotasi</a>
                            @endif
                            @if ($submission->isMateriPdf())
                                <a href="{{ route('seminar-submission.materi-preview', $submission) }}" target="_blank" rel="noopener noreferrer" class="px-3 py-2 rounded-xl bg-bg-hover text-text-primary text-sm font-medium hover:bg-border">Buka PDF</a>
                            @endif
                            <a href="{{ route('seminar-submission.materi-download', $submission) }}" class="px-3 py-2 rounded-xl bg-bg-hover text-text-primary text-sm font-medium hover:bg-border">Download</a>
                        </div>
                    </article>
                @else
                    <p class="text-sm text-text-secondary">Belum ada dokumen materi.</p>
                    @if ($canAnnotate)
                        <a href="{{ route('seminar-annotation.show', $submission) }}" class="text-sm text-brand hover:underline" data-buka-anotasi>Buka catatan pada materi versi lama</a>
                    @endif
                @endif
            </section>

            @if ($revisionRows->isNotEmpty())
                <section class="card p-5 sm:p-6 space-y-3" aria-labelledby="seminar-revisi-title" data-seminar-revisi>
                    <h2 id="seminar-revisi-title" class="font-heading font-semibold text-text-primary">Revisi dari materi ini</h2>
                    @foreach ($revisionRows as $row)
                        <article class="rounded-xl bg-bg-panel border border-border p-4 detail-workspace-card seminar-document-row">
                            <div class="min-w-0 space-y-1">
                                <h3 class="text-sm font-semibold text-text-primary">{{ $row['dosen']?->name ?? 'Dosen' }}</h3>
                                <p class="text-xs text-text-secondary">
                                    {{ $row['dosen'] ? $submission->mahasiswaTa->dosenRoleLabel($row['dosen']) : '' }}
                                    · Putaran {{ $row['round'] }} · dikirim {{ $row['sentAt']?->translatedFormat('d M Y') ?? '—' }}
                                </p>
                                <div>@include('partials.status-badge', ['status' => $row['entry']->status, 'entry' => $row['entry']])</div>
                            </div>
                            <div class="flex flex-wrap gap-2 shrink-0">
                                <a href="{{ route('logbook.show', $row['entry']) }}" class="px-3 py-2 rounded-xl bg-bg-hover text-text-primary text-sm font-medium hover:bg-border">Lihat entri</a>
                                @if ($row['dosen'] && $revisionRows->first(fn ($r) => $r['dosen']?->id === $row['dosen']->id)['entry']->id === $row['entry']->id)
                                    <a href="{{ route('seminar-revision.recap', [$submission, $row['dosen']]) }}" class="px-3 py-2 rounded-xl bg-bg-hover text-text-primary text-sm font-medium hover:bg-border">Unduh rekap</a>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </section>
            @endif

            @php
                $dokumenFiles = $submission->documents->where('type', 'file');
                $dokumenLinks = $submission->documents->where('type', 'link');
            @endphp
            @if ($dokumenFiles->isNotEmpty() || $dokumenLinks->isNotEmpty())
                <section class="card p-5 sm:p-6 space-y-4" aria-labelledby="seminar-tambahan-title">
                    <h2 id="seminar-tambahan-title" class="font-heading font-semibold text-text-primary">Dokumen Tambahan</h2>
                    @foreach ($dokumenFiles as $doc)
                        <article class="rounded-xl bg-bg-panel border border-border p-4 detail-workspace-card seminar-document-row">
                            <div class="flex items-start gap-3 min-w-0">
                                <x-icon name="file-text" class="text-accent-teal" />
                                <div class="min-w-0">
                                    <p class="text-sm text-text-primary mt-1 truncate" title="{{ $doc->original_name }}">{{ $doc->original_name }}</p>
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-2 shrink-0">
                                <a href="{{ route('seminar-submission.dokumen-download', [$submission, $doc]) }}" class="px-3 py-2 rounded-xl bg-bg-hover text-text-primary text-sm font-medium hover:bg-border">Download</a>
                            </div>
                        </article>
                    @endforeach
                    @foreach ($dokumenLinks as $doc)
                        <article class="rounded-xl bg-bg-panel border border-border p-4 detail-workspace-card seminar-document-row">
                            <div class="flex items-start gap-3 min-w-0">
                                <x-icon name="link" class="text-accent-blue" />
                                <div class="min-w-0">
                                    <a href="{{ $doc->url }}" target="_blank" rel="noopener noreferrer" class="text-sm text-brand hover:underline break-all">{{ $doc->url }}</a>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </section>
            @endif

            @if ($submission->catatan_keterangan)
                <section class="card p-5 sm:p-6 detail-workspace-card">
                    <div class="flex flex-wrap items-start justify-between gap-3 mb-2">
                        <h2 class="font-heading font-semibold text-text-primary">Catatan Keterangan</h2>
                        @if ($isDosen && $submission->mahasiswaTa)
                            <a href="{{ route('chat.start', ['user' => $submission->mahasiswaTa->user_id, 'ta' => $submission->mahasiswa_ta_id, 'seminar' => $submission->id, 'quote' => 'catatan']) }}"
                                class="px-3 py-1.5 rounded-xl bg-bg-hover text-text-primary text-xs font-medium hover:bg-border inline-flex items-center gap-1.5">
                                <x-icon name="message-square" class="icon-sm" /> Balas via Chat
                            </a>
                        @endif
                    </div>
                    <p class="text-sm text-text-secondary whitespace-pre-line">{{ $submission->catatan_keterangan }}</p>
                </section>
            @endif

            @if ($submission->sidang_id && $submission->sidang)
                @php $sidangR = $submission->sidang; @endphp
                <section class="card p-5 sm:p-6">
                    <h2 class="font-heading font-semibold text-text-primary mb-3">Hasil & Nilai {{ $sidangR->jenisLabel() }}</h2>
                    <p class="text-sm mb-2">Hasil: <span class="font-medium">{{ $sidangR->hasilLabel() }}</span></p>
                    @php $grades = $sidangR->loadMissing('grades.user')->grades; @endphp
                    @if ($grades->isNotEmpty())
                        <ul class="space-y-1 text-sm">
                            @foreach ($grades as $g)
                                <li class="flex items-center justify-between gap-2">
                                    <span>{{ $g->user?->name }} <span class="text-xs text-text-secondary">({{ ucfirst($g->role) }})</span></span>
                                    <span class="font-medium">{{ $g->filled_at ? $g->nilai : 'Belum dinilai' }}</span>
                                </li>
                            @endforeach
                        </ul>
                        @if ($sidangR->nilaiFinal() !== null)
                            <p class="mt-2 font-semibold text-text-primary">Rerata: {{ $sidangR->nilaiFinal() }}</p>
                        @else
                            <p class="mt-2 text-xs text-text-secondary">Nilai belum lengkap — menunggu dosen terkait melengkapi.</p>
                        @endif
                    @else
                        <p class="text-xs text-text-secondary">Belum ada penilaian dicatat untuk sidang ini.</p>
                    @endif
                </section>
            @endif
        </div>

        <aside class="detail-workspace-panel space-y-4" aria-label="Ringkasan dan tindakan seminar">
            <section class="card p-5 detail-workspace-card">
                <h2 class="font-heading font-semibold text-text-primary mb-4">Ringkasan</h2>
                <dl class="grid grid-cols-[80px_minmax(0,1fr)] gap-x-3 gap-y-3 text-sm">
                    <dt class="text-text-secondary">Jenis</dt><dd class="font-medium">{{ $submission->jenisLabel() }}</dd>
                    <dt class="text-text-secondary">Tanggal</dt><dd class="font-medium">{{ $submission->tanggal?->translatedFormat('d M Y') ?? '—' }}</dd>
                    <dt class="text-text-secondary">Waktu</dt><dd class="font-medium">{{ $submission->waktu?->format('H:i') ?? '—' }} WIB</dd>
                    <dt class="text-text-secondary">Lokasi</dt><dd class="font-medium">{{ $locationText !== '' ? $locationText : ($meetingLink ? 'Pertemuan daring' : '—') }}</dd>
                    <dt class="text-text-secondary">Daring</dt><dd class="font-medium">{{ $meetingLink ? 'Tersedia' : 'Tidak tersedia' }}</dd>
                </dl>
            </section>

            <section class="card p-5 detail-workspace-card">
                <h2 class="font-heading font-semibold text-text-primary mb-3">Catatan Hardcopy</h2>
                <p class="text-sm text-text-secondary mb-3">Catatan pribadi terkait dokumen fisik atau hal lainnya.</p>
                @if ($isDosen)
                    <form method="POST" action="{{ route('seminar-submission.hardcopy-note', $submission) }}" class="space-y-3">
                        @csrf
                        @method('PUT')
                        <label for="catatan-hardcopy" class="sr-only">Catatan Hardcopy</label>
                        <textarea id="catatan-hardcopy" name="catatan_hardcopy" rows="4" required placeholder="Tulis catatan di sini..." class="w-full rounded-xl border border-border bg-bg-surface px-3.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-brand/40">{{ old('catatan_hardcopy', $submission->catatan_hardcopy) }}</textarea>
                        @error('catatan_hardcopy') <p class="text-status-danger text-xs">{{ $message }}</p> @enderror
                        <button type="submit" class="px-4 py-2 rounded-xl bg-bg-hover text-text-primary text-sm font-medium hover:bg-border">Simpan Catatan</button>
                    </form>
                @else
                    <p class="text-sm text-text-secondary whitespace-pre-line">{{ $submission->catatan_hardcopy ?: 'Belum ada catatan.' }}</p>
                @endif
            </section>

            @if ($isDosen)
                <section class="card p-5 detail-workspace-card">
                    <h2 class="font-heading font-semibold text-text-primary mb-1">Jenis Bahan</h2>
                    <p class="text-sm text-text-secondary mb-3">Koreksi bila jenis yang dikirim mahasiswa tidak tepat. Fase program ikut disesuaikan.</p>
                    <form method="POST" action="{{ route('seminar-submission.koreksi-jenis', $submission) }}" data-koreksi-jenis data-fase-now="{{ $faseIndexNow ?? -1 }}">
                        @csrf
                        @method('PUT')
                        <label for="koreksi-jenis" class="sr-only">Jenis Bahan</label>
                        <select id="koreksi-jenis" name="jenis" class="form-control" data-jenis-fase-index='@json($jenisFaseIndex ?? [])'>
                            @foreach (($jenisOptions ?? []) as $value => $label)
                                <option value="{{ $value }}" data-fase-index="{{ ($jenisFaseIndex ?? [])[$value] ?? -1 }}" @selected($submission->jenis === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('jenis') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
                        <button type="submit" class="mt-3 px-4 py-2 rounded-xl bg-bg-hover text-text-primary text-sm font-medium hover:bg-border">Simpan Jenis</button>
                    </form>
                    <script>
                        (function () {
                            var form = document.querySelector('[data-koreksi-jenis]');
                            if (!form) return;
                            var sel = form.querySelector('#koreksi-jenis');
                            form.addEventListener('submit', function (e) {
                                var now = parseInt(form.dataset.faseNow, 10);
                                var opt = sel && sel.selectedOptions ? sel.selectedOptions[0] : null;
                                var next = opt ? parseInt(opt.dataset.faseIndex, 10) : NaN;
                                if (!isNaN(now) && !isNaN(next) && next >= 0 && next < now) {
                                    if (!confirm('Jenis baru ini memundurkan fase program. Lanjutkan?')) {
                                        e.preventDefault();
                                    }
                                }
                            });
                        })();
                    </script>
                </section>
            @endif

            @if ($isDosen && !$submission->sidang_id)
                <section class="card p-5 detail-workspace-card">
                    <h2 class="font-heading font-semibold text-text-primary mb-2">Setelah Seminar</h2>
                    <p class="text-sm text-text-secondary mb-3">Setelah sidang/seminar berlangsung, catat hasilnya ke Riwayat Sidang. Pembimbing & penguji akan mengisi nilai.</p>
                    <a href="{{ route('dosen-sidang.index', ['submission' => $submission->id]) }}" class="block text-center px-4 py-2 rounded-xl bg-brand text-on-accent text-sm font-medium hover:opacity-90">Catat Hasil Sidang / Seminar</a>
                </section>
            @endif
        </aside>
    </div>
</div>
@endsection
