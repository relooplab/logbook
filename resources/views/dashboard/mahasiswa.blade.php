@extends('layouts.app')
@section('title', 'Dashboard Mahasiswa')
@section('content')
@php
    $Step = \App\Support\MahasiswaNextStep::class;
    $hasProgram = $ta && ! $rejectedProgram;
    $onboarding = $Step::isOnboarding($nextStep);
    $continueTa = $ta && $ta->isKp() && $programs->where('jenis', 'ta')->isEmpty() && in_array($ta->fase, ['laporan', 'seminar_kp', 'selesai'], true) && ! session('lanjut_ta_dismissed');
    $recent = collect($timeline)->where('type', '!=', 'future')->take(4);
    $definitions = \App\Models\Achievement::definitions();
    $featured = collect($definitions)->filter(fn ($def, $code) => $unlockedCodes->contains($code))->take(4);
    $featured = $featured->union(collect($definitions)->reject(fn ($def, $code) => $unlockedCodes->contains($code))->take(max(0, 4 - $featured->count())));
    $greetingName = \Illuminate\Support\Str::of(auth()->user()->name)->explode(' ')->take(2)->join(' ');

    // ---- Ritme bimbingan (dulu label "Sehat/Risiko"): mengukur keteraturan, bukan progres ----
    $neverGuided = $ta && $regularityTooltip === 'Belum pernah bimbingan';
    [$ritmeLabel, $ritmeBadge] = match (true) {
        $neverGuided => ['Belum mulai', 'badge-neutral'],
        $regularity === 'green' => ['Teratur', 'badge-success'],
        $regularity === 'yellow' => ['Mulai jarang', 'badge-pending'],
        default => ['Lama tidak bimbingan', 'badge-danger'],
    };

    // ---- Milestone seminar/sidang (kartu utama atau butir "Perlu Tindakan") ----
    // Di tahap penyelesaian, jalur penyelesaian menggantikan milestone kirim bahan.
    $milestone = null;
    if ($seminarPhase && ! $completion) {
        $shown = $seminarSubmission ?? $seminarLatest;
        $hasOther = $seminarLatest && (! $seminarSubmission || $seminarLatest->id !== $seminarSubmission->id);
        $days = $shown?->tanggal ? (int) now()->startOfDay()->diffInDays($shown->tanggal->copy()->startOfDay(), false) : null;
        $current = $seminarSubmission ?? $seminarLatest;
        $milestone = [
            'title' => $current ? 'Bahan '.$current->jenisLabel().': '.$current->statusLabel() : 'Kirim Bahan '.$ta->faseLabel(),
            'desc' => $shown
                ? 'Jadwal: '.($shown->tanggal?->translatedFormat('d M Y') ?? 'Belum ditentukan').' · '.($shown->waktu?->format('H:i') ?? 'Belum ditentukan').($shown->lokasi ? ' · '.$shown->lokasi : '')
                : 'Unggah dokumen yang diminta untuk '.$ta->faseLabel().'.',
            'when' => $days === null || $days < 0 ? null : ($days === 0 ? 'hari ini' : $days.' hari lagi'),
            // TA punya beberapa jenis bahan (proposal/hasil/sidang): mahasiswa tetap bisa
            // mengajukan jenis lain walau bahan fase ini sudah ada. Aksi mengirim bahan
            // selalu ditonjolkan; melihat bahan yang sudah dikirim cukup tautan sekunder.
            'primary' => match (true) {
                $seminarSubmission && $ta->isTa() => ['Kirim Bahan Seminar/Sidang', route('seminar-submission.create', $ta)],
                (bool) $seminarSubmission => ['Lihat Detail', route('seminar-submission.show', $seminarSubmission)],
                default => ['Kirim Bahan', route('seminar-submission.create', $ta)],
            },
            'others' => array_values(array_filter([
                $seminarSubmission && $ta->isTa() ? ['Lihat Detail', route('seminar-submission.show', $seminarSubmission)] : null,
                $hasOther ? ['Lihat '.$seminarLatest->jenisLabel(), route('seminar-submission.show', $seminarLatest)] : null,
                // Kelengkapan akhir setelah sidang: halaman finalisasi tidak punya
                // tautan di menu, jadi tampilkan di kartu langkah saat fase sidang.
                $ta->isTa() && $ta->fase === 'sidang' ? ['Finalisasi TA', route('finalization.index', $ta)] : null,
            ])),
            'hint' => $ta->isTa(),
        ];
    }

    // ---- Kartu "Perlu Tindakan": hanya hal yang benar-benar tertunda; langkah di kartu utama tidak diulang ----
    // Pengecualian: berkas finalisasi selalu tercantum sampai terkirim, agar kartu ini tidak
    // pernah terbaca "sudah beres" sebelum program Selesai.
    $tasks = $completion ? $completion->tasks : [];
    // Hal yang sedang menunggu dosen: ditampilkan, tetapi bukan tugas mahasiswa (tidak dihitung).
    $waitingRows = $completion ? $completion->waiting : [];
    if ($profileIncomplete && $nextStep !== $Step::PROFILE) {
        $tasks[] = ['tone' => 'pending', 'icon' => 'badge', 'title' => 'Lengkapi Profil Anda', 'desc' => 'Isi NIM, WhatsApp dan afiliasi akademik.', 'cta' => ['Isi Profil', route('profile.index')]];
    }
    if ($missingDetail && $nextStep !== $Step::MISSING_DETAIL) {
        $tasks[] = ['tone' => 'danger', 'icon' => 'edit_note', 'title' => 'Lengkapi '.($ta->isKp() ? 'Tempat Kerja Praktek' : 'Judul Tugas Akhir').' Anda', 'desc' => 'Data wajib diisi agar program dapat diproses.', 'cta' => ['Isi di Profil', route('profile.index')]];
    }
    if ($hasProgram && $draftCount > 0) {
        $tasks[] = ['tone' => 'pending', 'icon' => 'draft', 'title' => $draftCount.' draf belum dikirim', 'desc' => 'Lanjutkan dan kirim agar dosen bisa mereview.', 'cta' => ['Buka Draf', route('logbook.index', ['status' => 'draft', 'program' => $ta->jenis])]];
    }
    if ($hasProgram && $unresolvedActionItems > 0) {
        $tasks[] = ['tone' => 'pending', 'icon' => 'checklist', 'title' => $unresolvedActionItems.' action item belum selesai', 'desc' => 'Tugas dari feedback dosen yang belum ditandai selesai.', 'cta' => ['Lihat Feedback', route('logbook.feedback', ['program' => $ta->jenis])]];
    }
    $milestoneInList = $milestone && $nextStep !== $Step::SEMINAR;
    $taskCount = count($tasks) + ($milestoneInList ? 1 : 0) + $unreadAnnouncements->count() + ($continueTa ? 1 : 0);
    $chipTone = fn (string $tone) => match ($tone) {
        'danger' => 'bg-status-danger/10 text-status-danger',
        'pending' => 'bg-status-pending/15 text-status-pending',
        'success' => 'bg-status-success/15 text-status-success',
        default => 'bg-brand/10 text-brand',
    };
    $focusRing = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';
@endphp
<div class="mx-auto max-w-[1200px] min-w-0 space-y-4 lg:space-y-5">
    <x-page-header :title="'Halo, '.$greetingName" :description="'Ringkasan bimbingan '.($ta?->jenisLabel() ?? 'TA/KP').' Anda.'" />
    @include('partials.program-selector', ['ta' => $ta, 'route' => 'dashboard'])

    @include($completion && in_array($nextStep, [$Step::COMPLETION, $Step::FINISHED], true) ? 'dashboard.partials.mahasiswa-completion' : 'dashboard.partials.mahasiswa-next-step')

    @if ($onboarding)
        @php
            $approvedProgram = $hasProgram && $ta->status_ta !== \App\Models\MahasiswaTa::STATUS_PENDING_APPROVAL;
            $steps = [
                ['Lengkapi profil dan afiliasi', $profileIncomplete ? 'now' : 'done', 'b1'],
                ['Pilih dosen pembimbing', $approvedProgram ? 'done' : ($pendingApproval ? 'wait' : ($nextStep === $Step::SELECT_DOSEN ? 'now' : 'todo')), 'b2'],
                ['Tulis logbook pertama', $entries->isNotEmpty() ? 'done' : ($pendingApproval ? 'now' : 'todo'), 'b3'],
            ];
        @endphp
        <section class="card min-w-0 p-4 sm:p-5" aria-labelledby="onboarding-heading">
            <h2 id="onboarding-heading" class="font-semibold text-text-primary">Mulai di Logbook</h2>
            <p class="text-sm text-text-secondary">Tiga langkah awal sebelum bimbingan berjalan.</p>
            <ol class="mt-3 divide-y divide-border">
                @foreach ($steps as $i => [$label, $state, $topic])
                    <li class="flex items-start gap-3 py-3">
                        <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full border-2 text-xs font-bold {{ $state === 'done' ? 'border-status-success bg-status-success/15 text-status-success' : ($state === 'todo' ? 'border-border text-text-secondary' : 'border-brand bg-brand/10 text-brand') }}" aria-hidden="true">@if ($state === 'done')<span class="material-symbols-outlined icon-sm">check</span>@else{{ $i + 1 }}@endif</span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm {{ $state === 'todo' ? 'text-text-secondary' : 'font-semibold text-text-primary' }}">{{ $label }}</p>
                            <p class="text-xs text-text-secondary">{{ match ($state) { 'done' => 'Selesai', 'now' => 'Sekarang', 'wait' => 'Menunggu dosen', default => 'Berikutnya' } }} · <a href="{{ route('petunjuk.show', $topic) }}" class="font-semibold text-brand hover:underline {{ $focusRing }}">Petunjuk {{ strtoupper($topic) }}</a></p>
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    @if ($hasProgram)
        <div class="grid min-w-0 gap-4 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
            {{-- Perlu Tindakan --}}
            <section class="card min-w-0 p-4 sm:p-5" aria-labelledby="actions-heading">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="actions-heading" class="font-semibold text-text-primary">Perlu Tindakan <span class="font-normal text-text-secondary">({{ $taskCount }})</span></h2>
                    <a href="{{ route('logbook.index', ['program' => $ta->jenis]) }}" class="text-xs font-semibold text-brand hover:underline {{ $focusRing }}">Semua Entri →</a>
                </div>
                @if ($taskCount === 0 && $waitingRows === [])
                    <div class="mt-3 flex items-center gap-3 rounded-control bg-bg-panel p-3">
                        <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-control {{ $chipTone('success') }}" aria-hidden="true"><span class="material-symbols-outlined icon-sm">task_alt</span></span>
                        @if ($completion?->finished)
                            <p class="text-sm text-text-secondary"><strong class="block text-text-primary">Semua tahap selesai</strong>Tidak ada lagi yang perlu dikerjakan di Logbook.</p>
                        @else
                            <p class="text-sm text-text-secondary"><strong class="block text-text-primary">Tidak ada tindakan lain yang tertunda</strong>Draf, action item, dan pengumuman sudah beres.</p>
                        @endif
                    </div>
                @else
                    <ul class="mt-1 divide-y divide-border">
                        @if ($milestoneInList)
                            <li class="flex items-start gap-3 py-3">
                                <span class="mt-0.5 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-control {{ $chipTone('brand') }}" aria-hidden="true"><span class="material-symbols-outlined icon-sm">event</span></span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-xs font-semibold text-brand">Milestone Berikutnya{{ $milestone['when'] ? ' · '.$milestone['when'] : '' }}</p>
                                    <p class="break-words text-sm font-semibold text-text-primary">{{ $milestone['title'] }}</p>
                                    <p class="break-words text-xs text-text-secondary">{{ $milestone['desc'] }}</p>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <a href="{{ $milestone['primary'][1] }}" class="btn-secondary inline-flex min-h-[36px] items-center px-3 py-1.5 text-xs font-semibold {{ $focusRing }}">{{ $milestone['primary'][0] }}</a>
                                        @foreach ($milestone['others'] as [$label, $href])
                                            <a href="{{ $href }}" class="btn-ghost inline-flex min-h-[36px] items-center px-3 py-1.5 text-xs font-semibold {{ $focusRing }}">{{ $label }}</a>
                                        @endforeach
                                    </div>
                                    @if ($milestone['hint'])
                                        <p class="mt-2 text-xs text-text-secondary">Bisa juga mengajukan jenis lain (mis. <strong>Sidang</strong>) bila sudah siap lebih awal — pilih di bagian “Jenis Bahan” pada formulir.</p>
                                    @endif
                                </div>
                            </li>
                        @endif
                        @foreach ($tasks as $task)
                            <li class="flex flex-wrap items-start gap-3 py-3 sm:flex-nowrap" @isset($task['kind']) data-task="{{ $task['kind'] }}" @endisset>
                                <span class="mt-0.5 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-control {{ $chipTone($task['tone']) }}" aria-hidden="true"><span class="material-symbols-outlined icon-sm">{{ $task['icon'] }}</span></span>
                                <div class="min-w-0 flex-1 basis-[calc(100%-3rem)] sm:basis-0">
                                    <p class="break-words text-sm font-semibold text-text-primary">{{ $task['title'] }}</p>
                                    <p class="break-words text-xs text-text-secondary">{{ $task['desc'] }}</p>
                                </div>
                                <a href="{{ $task['cta'][1] }}" class="ml-12 shrink-0 text-sm font-semibold text-brand hover:underline sm:ml-0 {{ $focusRing }}">{{ $task['cta'][0] }} →</a>
                            </li>
                        @endforeach
                        @foreach ($unreadAnnouncements as $a)
                            <li class="flex flex-wrap items-start gap-3 py-3 sm:flex-nowrap">
                                <span class="mt-0.5 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-control {{ $chipTone('pending') }}" aria-hidden="true"><span class="material-symbols-outlined icon-sm">campaign</span></span>
                                <div class="min-w-0 flex-1 basis-[calc(100%-3rem)] sm:basis-0">
                                    <p class="break-words text-sm font-semibold text-text-primary">{{ $a->title }}</p>
                                    <p class="line-clamp-3 break-words text-xs text-text-secondary">{{ $a->body }}</p>
                                    <p class="mt-0.5 text-xs text-text-secondary">Pengumuman dari {{ $a->sender?->name }} · {{ $a->created_at?->diffForHumans() }}</p>
                                </div>
                                <form method="POST" action="{{ route('announcements.read', $a) }}" class="ml-12 shrink-0 sm:ml-0">@csrf<button class="btn-ghost min-h-[36px] px-3 py-1.5 text-xs font-semibold {{ $focusRing }}">Tandai Dibaca</button></form>
                            </li>
                        @endforeach
                        @if ($continueTa)
                            <li class="flex items-start gap-3 py-3">
                                <span class="mt-0.5 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-control {{ $chipTone('brand') }}" aria-hidden="true"><span class="material-symbols-outlined icon-sm">school</span></span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-semibold text-text-primary">Selesai KP? Lanjut ke Tugas Akhir</p>
                                    <a href="{{ route('profile.select-dosen') }}" class="text-xs font-semibold text-brand hover:underline {{ $focusRing }}">Buat program TA →</a>
                                </div>
                                <form method="POST" action="{{ route('dashboard.lanjut-ta.dismiss') }}">@csrf<button type="submit" aria-label="Tutup pengingat lanjut ke TA" class="rounded-control p-2 text-text-secondary hover:bg-bg-hover {{ $focusRing }}"><span class="material-symbols-outlined icon-sm" aria-hidden="true">close</span></button></form>
                            </li>
                        @endif
                        @foreach ($waitingRows as $row)
                            <li class="flex flex-wrap items-start gap-3 py-3 sm:flex-nowrap" data-waiting="{{ $row['kind'] }}">
                                <span class="mt-0.5 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-control {{ $chipTone('pending') }}" aria-hidden="true"><span class="material-symbols-outlined icon-sm">{{ $row['icon'] }}</span></span>
                                <div class="min-w-0 flex-1 basis-[calc(100%-3rem)] sm:basis-0">
                                    <p class="break-words text-sm font-semibold text-text-primary">{{ $row['title'] }}</p>
                                    <p class="break-words text-xs text-text-secondary">{{ $row['desc'] }}</p>
                                </div>
                                <a href="{{ $row['cta'][1] }}" class="ml-12 shrink-0 text-sm font-semibold text-brand hover:underline sm:ml-0 {{ $focusRing }}">{{ $row['cta'][0] }} →</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Perjalanan: posisi fase + progres sesi + ritme --}}
            <section class="card min-w-0 p-4 sm:p-5" aria-labelledby="journey-heading">
                <h2 id="journey-heading" class="font-semibold text-text-primary">Perjalanan {{ $ta->jenisLabel() }}</h2>
                <div class="mt-3 flex gap-1" aria-hidden="true">
                    @foreach ($faseKeys as $i => $key)
                        <span title="{{ $faseLabels[$key] ?? $key }}" class="h-2 flex-1 rounded-full {{ $i < $faseIndex ? 'bg-status-success' : ($i === $faseIndex ? 'bg-brand' : 'bg-bg-hover') }}"></span>
                    @endforeach
                </div>
                <ol class="sr-only">
                    @foreach ($faseKeys as $i => $key)
                        <li>{{ $faseLabels[$key] ?? $key }}: {{ $i < $faseIndex ? 'selesai' : ($i === $faseIndex ? 'saat ini' : 'akan datang') }}</li>
                    @endforeach
                </ol>
                @php
                    $finalFaseLabel = $faseLabels[end($faseKeys)] ?? 'Selesai';
                @endphp
                @if ($completion && $completion->finished)
                    <p class="mt-2 text-sm font-semibold text-text-primary">Fase {{ $faseIndex + 1 }} dari {{ count($faseKeys) }}: {{ $ta->faseLabel() }}</p>
                    <p class="text-xs text-text-secondary">Riwayat bimbingan tetap tersimpan dan bisa direkap kapan saja.</p>
                @elseif ($completion)
                    <p class="mt-2 text-sm font-semibold text-text-primary">Fase {{ $faseIndex + 1 }} dari {{ count($faseKeys) }}: {{ $ta->faseLabel() }} · tahap penyelesaian</p>
                    <p class="text-xs text-text-secondary">Fase {{ $finalFaseLabel }} terbuka otomatis setelah semua berkas finalisasi disetujui dosen terkait, atau ditetapkan dosen pembimbing/penguji.</p>
                @else
                    <p class="mt-2 text-sm font-semibold text-text-primary">Fase {{ $faseIndex + 1 }} dari {{ count($faseKeys) }}: {{ $ta->faseLabel() }}</p>
                    <p class="text-xs text-text-secondary">@if (isset($faseKeys[$faseIndex + 1]))Berikutnya: {{ $faseLabels[$faseKeys[$faseIndex + 1]] ?? $faseKeys[$faseIndex + 1] }} · @endif Fase ditetapkan oleh dosen pembimbing.</p>
                @endif

                @if ($completion && $completion->finished)
                    <p class="mt-4 text-sm text-text-secondary">Tahap penyelesaian sudah dilalui; riwayat bimbingan tetap dapat direkap kapan saja.</p>
                @elseif ($completion)
                    @php
                        $doneSteps = $completion->doneCount();
                    @endphp
                    <div class="mt-4 flex justify-between text-sm"><span class="text-text-secondary">Penyelesaian: {{ $doneSteps }} dari 4 langkah</span><strong class="tabular-nums text-text-primary">{{ $doneSteps * 25 }}%</strong></div>
                    <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-bg-hover" role="progressbar" aria-label="Langkah penyelesaian" aria-valuemin="0" aria-valuemax="4" aria-valuenow="{{ $doneSteps }}" aria-valuetext="{{ $doneSteps }} dari 4 langkah penyelesaian"><div class="h-full rounded-full bg-status-success" style="width: {{ $doneSteps * 25 }}%"></div></div>
                    <p class="mt-2 text-xs text-text-secondary">{{ $approved }} sesi bimbingan disetujui sepanjang {{ $ta->jenisLabel() }}.</p>
                @else
                    <div class="mt-4 flex justify-between text-sm"><span class="text-text-secondary">{{ $approved }} / {{ $target }} sesi disetujui</span><strong class="tabular-nums text-text-primary">{{ $progressPercent }}%</strong></div>
                    <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-bg-hover" role="progressbar" aria-label="Sesi bimbingan disetujui" aria-valuemin="0" aria-valuemax="{{ max(1, $target) }}" aria-valuenow="{{ min($approved, max(1, $target)) }}" aria-valuetext="{{ $approved }} dari {{ $target }} sesi disetujui"><div class="h-full rounded-full bg-brand" style="width: {{ min(100, max(0, $progressPercent)) }}%"></div></div>
                    <div class="mt-3 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs"><span class="badge {{ $ritmeBadge }}">Ritme: {{ $ritmeLabel }}</span><span class="text-text-secondary">{{ $regularityTooltip }}</span></div>
                @endif

                <div class="mt-4 border-t border-border pt-3 text-xs text-text-secondary">{{ $ta->isKp() ? 'Tempat Kerja Praktek' : 'Judul TA' }}: <strong class="break-words text-text-primary">{{ ($ta->isKp() ? $ta->tempat_kp : $ta->judul_ta) ?: 'Belum diisi' }}</strong>@if ($ta->isKp() && $ta->periode_mulai) · {{ $ta->periode_mulai->translatedFormat('d M Y') }} – {{ $ta->periode_selesai?->translatedFormat('d M Y') ?? 'sekarang' }} @endif</div>
                @if ($ta->isKp() && $ta->members->isNotEmpty())<p class="mt-2 break-words text-xs text-text-secondary">Anggota Kelompok: {{ $ta->allMembers()->pluck('name')->join(', ') }}</p>@endif
                <div class="mt-3 flex flex-wrap gap-x-4 gap-y-2 text-xs font-semibold text-brand">
                    @if ($ta->pembimbing1 || $ta->pembimbing2)
                        <a href="{{ route('logbook.export.pdf', $ta) }}" class="hover:underline {{ $focusRing }}">Rekap PDF</a>
                        <a href="{{ route('logbook.export.excel', $ta) }}" class="hover:underline {{ $focusRing }}">Excel</a>
                    @endif
                    @if ($ta->isKp())
                        <a href="{{ route('logbook-harian.index', $ta) }}" class="hover:underline {{ $focusRing }}">Logbook Harian</a>
                        <a href="{{ route('profil-perusahaan.index', $ta) }}" class="hover:underline {{ $focusRing }}">Profil Perusahaan</a>
                    @endif
                </div>
            </section>
        </div>

        @if ($agendaTerdekat->isNotEmpty() || $sidangs->isNotEmpty())
            <section class="card min-w-0 p-4 sm:p-5" aria-label="Agenda dan hasil program"><div class="grid gap-4 {{ $agendaTerdekat->isNotEmpty() && $sidangs->isNotEmpty() ? 'md:grid-cols-2' : '' }}">
                @if ($agendaTerdekat->isNotEmpty())<div class="min-w-0"><h2 class="mb-2 font-semibold text-text-primary">Agenda Terdekat</h2><div class="space-y-2">@foreach ($agendaTerdekat as $agenda)<a href="{{ route('seminar-submission.show', $agenda) }}" class="block rounded-control bg-bg-panel p-2 text-sm hover:text-brand {{ $focusRing }}">{{ $agenda->jenisLabel() }} · {{ $agenda->tanggal->translatedFormat('d M Y') }} · {{ $agenda->waktu?->format('H:i') }}{{ $agenda->lokasi ? ' · '.$agenda->lokasi : '' }}</a>@endforeach</div></div>@endif
                @if ($sidangs->isNotEmpty())<div class="min-w-0"><h2 class="mb-2 font-semibold text-text-primary">Hasil {{ $ta->isKp() ? 'Seminar KP' : 'Sidang' }}</h2><div class="space-y-2">@foreach ($sidangs as $sidang)<div class="flex flex-wrap items-center gap-2 rounded-control bg-bg-panel p-2 text-sm"><span class="min-w-0 flex-1 basis-full sm:basis-0">{{ $sidang->jenisLabel() }} · {{ $sidang->tanggal?->translatedFormat('d M Y') }}</span><span class="badge {{ $sidang->hasil === 'lulus' ? 'badge-success' : ($sidang->hasil === 'lulus_revisi' ? 'badge-pending' : ($sidang->hasil === 'mengulang' ? 'badge-danger' : 'badge-neutral')) }}">{{ $sidang->hasil ? $sidang->hasilLabel() : 'Belum ada hasil' }}</span>
                    @php
                        $sidang->loadMissing('grades.user');
                        $grades = $sidang->grades->whereNotNull('filled_at');
                    @endphp
                    <span class="text-xs text-text-secondary">{{ $grades->isNotEmpty() ? $grades->count().'/'.$sidang->grades->count().' dinilai'.($sidang->nilaiFinal() !== null ? ' · rerata '.$sidang->nilaiFinal() : '') : 'Nilai belum diisi dosen' }}</span></div>@endforeach</div></div>@endif
            </div></section>
        @endif

        <div class="grid min-w-0 gap-4 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
            <section class="card min-w-0 p-4 sm:p-5" aria-labelledby="activity-heading"><div class="mb-2 flex flex-wrap items-baseline justify-between gap-2"><h2 id="activity-heading" class="font-semibold text-text-primary">Aktivitas Terbaru</h2><a href="{{ route('logbook.index') }}" class="text-xs font-semibold text-brand hover:underline {{ $focusRing }}">Lihat Semua →</a></div>
                @if ($recent->isEmpty())<p class="rounded-control bg-bg-panel p-3 text-sm text-text-secondary">Belum ada aktivitas terbaru.</p>@else<div class="divide-y divide-border">@foreach ($recent as $item)<div class="flex min-w-0 items-center gap-3 py-2.5"><span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-control bg-bg-panel text-text-secondary" aria-hidden="true"><span class="material-symbols-outlined icon-sm">{{ match ($item['type']) { 'comment' => 'forum', 'workspace' => 'folder', default => ($item['status'] === 'approved' ? 'check_circle' : 'description') } }}</span></span><div class="min-w-0 flex-1">@if (!empty($item['url']))<a href="{{ $item['url'] }}" class="block break-words text-sm font-medium text-text-primary hover:text-brand hover:underline {{ $focusRing }}">{{ $item['label'] }}</a>@else<span class="block break-words text-sm text-text-primary">{{ $item['label'] }}</span>@endif<span class="text-xs text-text-secondary">{{ \App\Models\LogbookEntry::STATUS_LABELS[$item['status']] ?? ($item['type'] === 'comment' ? 'Komentar diterima' : 'File workspace') }}</span></div><time class="shrink-0 text-xs text-text-secondary">{{ $item['date'] }}</time></div>@endforeach</div>@endif
                @if ($ta->isKp())<div class="mt-3 border-t border-border pt-3"><div class="flex items-center justify-between gap-2"><h3 class="text-xs font-semibold text-text-primary">Catatan Harian KP</h3><a href="{{ route('logbook-harian.index', $ta) }}" class="text-xs font-semibold text-brand hover:underline {{ $focusRing }}">Lihat Semua →</a></div>@forelse ($logbookHarian as $lh)<p class="mt-2 text-xs text-text-secondary">{{ $lh->tanggal->translatedFormat('d M Y') }} · {{ \Illuminate\Support\Str::limit($lh->kegiatan, 90) }}</p>@empty<p class="mt-2 text-xs text-text-secondary">Belum ada catatan harian.</p>@endforelse</div>@endif
            </section>

            <section class="card min-w-0 p-4 sm:p-5" aria-labelledby="team-heading">
                <h2 id="team-heading" class="font-semibold text-text-primary">Tim Pembimbing</h2>
                @php
                    $initials = function (string $name): string {
                        $core = trim(preg_replace('/,.*$/', '', $name));
                        $words = collect(preg_split('/\s+/', $core))->reject(fn ($w) => str_ends_with($w, '.'))->values();

                        return mb_strtoupper($words->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->join('')) ?: '?';
                    };
                    // Chat dosen hanya untuk pemilik program (ChatController menolak anggota kelompok KP).
                    $canChat = $ta->status_ta === \App\Models\MahasiswaTa::STATUS_AKTIF && (int) $ta->user_id === (int) auth()->id();
                @endphp
                <ul class="mt-3 space-y-3">
                    @foreach ([['Pembimbing 1', $ta->pembimbing1], ['Pembimbing 2', $ta->pembimbing2]] as [$label, $lecturer])
                        <li class="flex min-w-0 items-center gap-3">
                            <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full {{ $lecturer ? 'bg-brand-light text-text-primary' : 'border border-dashed border-border text-text-secondary' }} text-xs font-bold" aria-hidden="true">{{ $lecturer ? $initials($lecturer->name) : '–' }}</span>
                            <div class="min-w-0 flex-1">
                                @if ($lecturer)
                                    <a href="{{ route('profile.show', $lecturer) }}" class="block break-words text-sm font-semibold text-text-primary hover:text-brand hover:underline {{ $focusRing }}">{{ $lecturer->name }}</a>
                                @else
                                    <span class="block text-sm text-text-secondary">Belum ditentukan</span>
                                @endif
                                <span class="text-xs text-text-secondary">{{ $label }}</span>
                            </div>
                            @if ($lecturer && $canChat)
                                <a href="{{ route('chat.start', ['user' => $lecturer->id, 'ta' => $ta->id]) }}" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-control text-text-secondary hover:bg-bg-hover hover:text-brand {{ $focusRing }}" aria-label="Chat dengan {{ $lecturer->name }}" title="Chat"><span class="material-symbols-outlined icon-sm" aria-hidden="true">chat</span></a>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <dl class="mt-4 grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-2 border-t border-border pt-3 text-xs">
                    @if ($ta->isKp())
                        <dt class="text-text-secondary">Pembimbing Lapangan</dt><dd class="min-w-0 break-words text-text-primary">{{ $ta->pembimbing_lapangan ?: 'Belum ditentukan' }}</dd>
                    @else
                        @foreach ([['Penguji 1', $ta->penguji1], ['Penguji 2', $ta->penguji2]] as [$label, $lecturer])
                            <dt class="text-text-secondary">{{ $label }}</dt><dd class="min-w-0 break-words text-text-primary">@if ($lecturer)<a href="{{ route('profile.show', $lecturer) }}" class="hover:text-brand hover:underline {{ $focusRing }}">{{ $lecturer->name }}</a>@else Belum ditentukan @endif</dd>
                        @endforeach
                    @endif
                </dl>
            </section>
        </div>

        {{-- Statistik, pencapaian, dan heatmap dilipat agar tugas & posisi tetap di layar pertama. --}}
        <details class="card group min-w-0" data-persist-open="dashboard-mahasiswa-statistik">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 rounded-card p-4 sm:p-5 [&::-webkit-details-marker]:hidden {{ $focusRing }}">
                <h2 class="min-w-0 font-semibold text-text-primary">Statistik &amp; Pencapaian @if ($ta->isTa())<span class="text-sm font-normal text-text-secondary">· {{ $unlockedAchievements->count() }}/{{ $totalAchievements }} pencapaian terbuka</span>@endif</h2>
                <span class="material-symbols-outlined shrink-0 text-text-secondary transition-transform group-open:rotate-180 motion-reduce:transition-none" aria-hidden="true">expand_more</span>
            </summary>
            <div class="grid min-w-0 gap-5 border-t border-border p-4 sm:p-5 lg:grid-cols-2">
                <section class="min-w-0" aria-labelledby="stats-heading"><h3 id="stats-heading" class="font-semibold text-text-primary">Statistik Ringkas</h3><div class="mt-3 grid grid-cols-2 gap-2 text-xs">
                    @foreach ([['Streak konsistensi', $stats['streak'].' minggu'], ['Rasio revisi', $stats['ratioRevisi'].'%'], ['Rata-rata tunggu review', $stats['avgWait'] === null ? 'Belum ada data' : $stats['avgWait'].' hari'], ['Rata-rata respons revisi', $stats['avgResponse'] === null ? 'Belum ada data revisi' : $stats['avgResponse'].' hari']] as [$label, $value])<div class="min-w-0 rounded-control bg-bg-panel p-2.5"><strong class="block break-words text-base tabular-nums text-text-primary">{{ $value }}</strong><span class="text-text-secondary">{{ $label }}</span></div>@endforeach
                </div><div class="mt-3 flex flex-wrap gap-1.5 text-xs"><span class="rounded-full bg-bg-hover px-2 py-1 text-text-primary">Draf: {{ $stats['draft'] }}</span><span class="rounded-full bg-status-pending/10 px-2 py-1 text-status-pending">Dikirim: {{ $stats['submitted']->count() }}</span><span class="rounded-full bg-status-danger/10 px-2 py-1 text-status-danger">Revisi: {{ $stats['revisi'] }}</span></div></section>
                @if ($ta->isTa())<section class="min-w-0" aria-labelledby="achievements-heading"><h3 id="achievements-heading" class="font-semibold text-text-primary">Pencapaian <span class="text-sm font-normal text-text-secondary">{{ $unlockedAchievements->count() }} / {{ $totalAchievements }} tercapai</span></h3>@if ($totalAchievements === 0)<p class="mt-3 text-sm text-text-secondary">Belum ada pencapaian yang tersedia.</p>@else<div class="mt-3 space-y-1.5">@foreach ($featured as $code => [$icon, $name, $desc])<div class="flex min-w-0 items-center gap-2 rounded-control bg-bg-panel px-3 py-2"><span aria-hidden="true" class="{{ $unlockedCodes->contains($code) ? '' : 'grayscale' }}">{{ $icon }}</span><span class="min-w-0 flex-1"><strong class="block truncate text-xs text-text-primary" title="{{ $name }}">{{ $name }}</strong><span class="block text-xs text-text-secondary">{{ $unlockedCodes->contains($code) ? 'Terbuka' : 'Terkunci' }} · {{ $desc }}</span></span></div>@endforeach</div>@if (count($definitions) > $featured->count())<p class="mt-2 text-xs text-text-secondary">+{{ count($definitions) - $featured->count() }} pencapaian lainnya</p>@endif @endif</section>@endif
                <section class="min-w-0 lg:col-span-2" aria-labelledby="heatmap-heading"><h3 id="heatmap-heading" class="font-semibold text-text-primary">Aktivitas 12 Bulan</h3><p class="mb-3 text-xs text-text-secondary">Intensitas logbook dan bimbingan Anda dalam 12 bulan terakhir.</p>@include('partials.heatmap', ['heatmap' => $heatmap])</section>
            </div>
        </details>
    @endif
</div>
@endsection

@section('scripts')
<script>
    // Ingat apakah panel "Statistik & Pencapaian" dibuka (per perangkat).
    document.querySelectorAll('details[data-persist-open]').forEach(function (el) {
        var key = 'logbook:' + el.dataset.persistOpen;
        try { if (localStorage.getItem(key) === '1') { el.open = true; } } catch (e) {}
        el.addEventListener('toggle', function () {
            try { localStorage.setItem(key, el.open ? '1' : '0'); } catch (e) {}
        });
    });
</script>
@endsection
