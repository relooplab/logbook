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
        $hasOther = $seminarLatest && (! $seminarSubmission || $seminarLatest->id !== $seminarSubmission->id);
        $days = $seminarSubmission?->tanggal ? (int) now()->startOfDay()->diffInDays($seminarSubmission->tanggal->copy()->startOfDay(), false) : null;
        $milestone = [
            'title' => $seminarSubmission ? 'Bahan '.$seminarSubmission->jenisLabel().': '.$seminarSubmission->statusLabel() : 'Kirim Bahan '.$ta->faseLabel(),
            'desc' => $seminarSubmission
                ? 'Jadwal: '.($seminarSubmission->tanggal?->translatedFormat('d M Y') ?? 'Belum ditentukan').' · '.($seminarSubmission->waktu?->format('H:i') ?? 'Belum ditentukan').($seminarSubmission->lokasi ? ' · '.$seminarSubmission->lokasi : '')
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
                $ta->isTa() && $ta->fase === 'sidang' ? ['Finalisasi Tugas Akhir', route('finalization.index', $ta)] : null,
            ])),
            'hint' => $ta->isTa(),
        ];
    }

    // ---- Kartu "Perlu Tindakan": hanya hal yang benar-benar tertunda; langkah di kartu utama tidak diulang ----
    // Pengecualian: berkas finalisasi selalu tercantum sampai terkirim, agar kartu ini tidak
    // pernah terbaca "sudah beres" sebelum program Selesai.
    $tasks = $completion ? $completion->tasks : [];
    // Hal yang sedang menunggu dosen: ditampilkan di kartu "Menunggu dosen", bukan tugas mahasiswa (tidak dihitung).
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
    $submittedEntries = $entries->where('status', \App\Models\LogbookEntry::STATUS_SUBMITTED)->sortBy([['created_at', 'desc'], ['id', 'desc']])->values();
    $submittedPreview = $submittedEntries->take(3);
    $hasWaiting = $waitingRows !== [] || $submittedEntries->isNotEmpty();
    $taskCount = count($tasks) + ($milestoneInList ? 1 : 0) + $unreadAnnouncements->count() + ($continueTa ? 1 : 0);
    $isCompletionCard = $completion && in_array($nextStep, [$Step::COMPLETION, $Step::FINISHED], true);
    $showTiles = $hasProgram && ! $onboarding;
    $stepInBento = $hasProgram && ! $onboarding && ! $isCompletionCard;
    $chipTone = fn (string $tone) => match ($tone) {
        'danger' => 'bg-status-danger/10 text-status-danger',
        'pending' => 'bg-status-pending/15 text-status-pending',
        'success' => 'bg-status-success/15 text-status-success',
        default => 'bg-brand/10 text-brand',
    };
    $focusRing = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';
@endphp
<div class="bento-mhs mx-auto max-w-[1200px] min-w-0 space-y-4 lg:space-y-5">
    <x-page-header :title="'Halo, '.$greetingName" :description="'Ringkasan bimbingan '.($ta?->jenisLabel() ?? 'TA/KP').' Anda.'" />
    @include('partials.program-selector', ['ta' => $ta, 'route' => 'dashboard'])

    @if ($showTiles)
        @include('dashboard.partials.mahasiswa-tiles')
    @endif

    @if (! $stepInBento)
        @include($isCompletionCard ? 'dashboard.partials.mahasiswa-completion' : 'dashboard.partials.mahasiswa-next-step')
    @endif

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
                            <p class="text-xs text-text-secondary">{{ match ($state) { 'done' => 'Selesai', 'now' => 'Sekarang', 'wait' => 'Menunggu dosen', default => 'Berikutnya' } }} · <a href="{{ route('petunjuk.show', $topic) }}" class="inline-flex min-h-[44px] items-center font-semibold text-brand hover:underline lg:min-h-0 {{ $focusRing }}">Petunjuk {{ strtoupper($topic) }}</a></p>
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    @if ($hasProgram)
        <div class="grid min-w-0 grid-cols-1 items-start gap-4 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)] lg:grid-rows-[auto_1fr]">
            {{-- Kiri atas: langkah berikutnya (bila belum di atas) lalu Perlu Tindakan --}}
            <div class="bento-left-top flex min-w-0 flex-col gap-4 lg:col-start-1 lg:row-start-1">
                @if ($stepInBento)
                    @include('dashboard.partials.mahasiswa-next-step')
                @endif
                @include('dashboard.partials.mahasiswa-actions')
            </div>

            {{-- Kanan: membentang dua baris kiri --}}
            <div class="bento-right flex min-w-0 flex-col gap-4 lg:col-start-2 lg:row-start-1 lg:row-span-2">
                @include('dashboard.partials.mahasiswa-agenda')
                @include('dashboard.partials.mahasiswa-journey')
                @include('dashboard.partials.mahasiswa-waiting')
                @include('dashboard.partials.mahasiswa-team')
            </div>

            {{-- Kiri bawah: Aktivitas Terbaru lalu Detail Program --}}
            <div class="flex min-w-0 flex-col gap-4 lg:col-start-1 lg:row-start-2">
                @include('dashboard.partials.mahasiswa-activity')
                @include('dashboard.partials.mahasiswa-details')
            </div>
        </div>

        @include('dashboard.partials.mahasiswa-statistik')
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
    // Kartu lipat ponsel (Agenda, Tim Pembimbing, Aktivitas): HTML server terbuka;
    // di < lg ditutup sebelum pengguna melihat, di lg selalu terbuka & tombol tak tampak.
    (function () {
        var mq = window.matchMedia('(min-width: 1024px)');
        var toggles = document.querySelectorAll('.bento-mhs [data-bento-toggle]');
        if (!toggles.length) return;
        function setOpen(toggle, open) {
            var body = document.getElementById(toggle.getAttribute('aria-controls'));
            if (!body) return;
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) {
                body.hidden = false;
                body.classList.remove('hidden');
            } else {
                body.hidden = true;
                body.classList.add('hidden');
            }
        }
        toggles.forEach(function (toggle) {
            toggle.addEventListener('click', function () {
                setOpen(toggle, toggle.getAttribute('aria-expanded') !== 'true');
            });
            setOpen(toggle, mq.matches);
        });
        function sync() {
            toggles.forEach(function (toggle) { setOpen(toggle, mq.matches); });
        }
        if (mq.addEventListener) {
            mq.addEventListener('change', sync);
        } else if (mq.addListener) {
            mq.addListener(sync);
        }
    })();
</script>
@endsection
