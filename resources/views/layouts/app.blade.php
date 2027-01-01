@php
    $user = auth()->user();
    // Desain sidebar: satu warna brand konteks (--brand) untuk state aktif,
    // ikon netral untuk non-aktif. Pill aktif + batang kiri = penanda "di sini".
    $active = fn ($name) => request()->routeIs($name)
        ? 'bg-brand-light text-brand font-semibold before:content-[""] before:absolute before:left-0 before:top-1/2 before:-translate-y-1/2 before:h-5 before:w-[3px] before:rounded-full before:bg-brand'
        : 'text-text-secondary hover:bg-bg-hover hover:text-text-primary';
    $aria = fn ($name) => request()->routeIs($name) ? 'aria-current="page"' : '';
    $navLink = 'relative flex items-center gap-3 px-3 h-11 rounded-lg text-sm font-medium transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';
    // Label grup sidebar (dipakai dengan pola text-xs uppercase tracking-widest).
    $groupLabel = 'px-3 pt-4 pb-1 text-xs font-medium uppercase tracking-wider text-text-secondary sidebar-label';
    // Badge "belum dibaca" untuk dosen pada menu Agenda Seminar/Sidang.
    $unreadSeminarCount = 0;
    if ($user?->isDosen()) {
        $dosenTaIds = \App\Models\MahasiswaTa::where(fn ($q) => $q->where('pembimbing_1_id', $user->id)
            ->orWhere('pembimbing_2_id', $user->id)
            ->orWhere('penguji_1_id', $user->id)
            ->orWhere('penguji_2_id', $user->id))->pluck('id');
        $unreadSeminarCount = \App\Models\SeminarSubmission::whereIn('mahasiswa_ta_id', $dosenTaIds)
            ->where('status', \App\Models\SeminarSubmission::STATUS_SUBMITTED)
            ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->id))
            ->count();
    }

    // Jumlah mahasiswa yang berkas finalisasinya menunggu persetujuan dosen ini (sama dengan
    // pil "Finalisasi" di kotak masuk dan kolom "Menunggu Anda"; dihitung sekali per request).
    $pendingFinalizationCount = 0;
    if ($user?->isDosen()) {
        $pendingFinalizationCount = \App\Models\ThesisFinalization::awaitingFor($user)->count();
    }

    // Papan peringatan: dosen dengan mahasiswa pending menunggu keputusan.
    $pendingApprovals = ($user?->isDosen()) ? $user->pendingApprovals() : collect();
@endphp
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('app.name')) · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon-32x32.png') }}" sizes="32x32" type="image/png">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Geist:wght@400..600&family=Geist+Mono:wght@400..700&display=swap" rel="stylesheet">
    <style>
        .icon { display: inline-block; width: 1em; height: 1em; vertical-align: middle; flex-shrink: 0; }
        .icon-sm { font-size: 16px; }
        .icon-md { font-size: 20px; }
        .icon-lg { font-size: 24px; }
    </style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script>
        // Default dark; persist toggle via localStorage.
        (function () {
            var saved = localStorage.getItem('lbta-theme');
            if (saved === 'light') document.documentElement.classList.remove('dark');
        })();
        // Sidebar collapse state; persist toggle via localStorage.
        (function () {
            if (localStorage.getItem('lbta-sidebar-collapsed') === '1') {
                document.documentElement.classList.add('sidebar-collapsed');
            }
        })();
    </script>
    <link rel="stylesheet" href="{{ asset('css/global.css') }}?v={{ @filemtime(public_path('css/global.css')) }}">
    <style>
        .progress-bar { transition: width .4s ease; }
        @media (min-width: 768px) {
            html.sidebar-collapsed #sidebar { width: 72px; }
            html.sidebar-collapsed #main-wrap { margin-left: 72px; }
            html.sidebar-collapsed .sidebar-label { display: none; }
            /* Rel ciut: ikon tetap di tengah dengan tinggi baris dipadatkan. */
            html.sidebar-collapsed #sidebar nav { padding-top: 36px; }
            html.sidebar-collapsed #sidebar nav a,
            html.sidebar-collapsed #sidebar nav button[data-program-group-toggle] { height: 36px; justify-content: center; }
            html.sidebar-collapsed #sidebar nav button[data-program-group-toggle] { padding-inline: 0; }
            html.sidebar-collapsed #sidebar nav .space-y-0\.5 > * + * { margin-top: 0; }
            html.sidebar-collapsed #sidebar nav > div[data-program-wrap] { margin-top: 0; padding-bottom: 0; }
            html.sidebar-collapsed #sidebar nav > div[data-program-wrap] > .sidebar-program-head { display: none; }
            html.sidebar-collapsed #sidebar [data-program-group] { margin-left: 0; border-left-width: 0; }
            /* Tombol ciutkan pindah ke tengah atas rel (24 px = (72 - 24) / 2) agar tidak menonjol keluar sidebar. */
            html.sidebar-collapsed #sidebar-collapse-btn { top: 6px; right: auto; left: 24px; }
        }
        /* ===== Perbaikan mobile ===== */
        /* Dropdown notifikasi & profil agar tidak overflow di layar kecil */
        @media (max-width: 767px) {
            #notif-dropdown, #global-search-results {
                position: fixed !important;
                left: 0.75rem !important;
                right: 0.75rem !important;
                top: 4rem !important;
                width: auto !important;
                max-width: none !important;
            }
            #profile-menu-dropdown {
                position: fixed !important;
                right: 0.75rem !important;
                top: 4rem !important;
                width: 14rem !important;
            }
        }
        /* Tabel responsif: sembunyikan kolom kurang penting di layar kecil */
        @media (max-width: 639px) {
            .table-col-email, .table-col-nim, .table-col-tanggal, .table-col-jenis,
            .table-col-pembimbing2, .table-col-penguji, .table-col-target { display: none; }
        }
        @media (max-width: 1023px) {
            .table-col-penguji { display: none; }
        }
        /* Tombol aksi header agar tidak overflow */
        .header-actions { flex-wrap: wrap; }
        @media (prefers-reduced-motion: reduce) {
            #sidebar, #main-wrap, #sidebar-collapse-icon, .progress-bar { transition: none !important; }
        }
        /* Fokus keyboard yang terlihat pada seluruh kontrol shell. */
        #sidebar button:focus-visible, #sidebar a:focus-visible,
        #main-wrap button:focus-visible, #main-wrap a:focus-visible, #main-wrap input:focus-visible {
            outline: 2px solid rgb(var(--brand)); outline-offset: 2px;
        }
    </style>
    @yield('head')
</head>
<body class="bg-bg-base text-text-primary min-h-screen font-sans antialiased {{ $user?->isDosen() ? 'ctx-dosen' : ($user?->isAdmin() ? 'ctx-admin' : 'ctx-mahasiswa') }}">

<div class="flex min-h-screen">

    {{-- Overlay (mobile only, shown while sidebar drawer is open) --}}
    <div id="sidebar-overlay" aria-hidden="true" class="hidden fixed inset-0 bg-black/50 z-30 md:hidden"></div>

    {{-- ===================== SIDEBAR (fixed kiri) ===================== --}}
    <aside id="sidebar" class="fixed left-0 top-0 h-screen w-[252px] bg-bg-surface border-r border-border flex flex-col z-40 -translate-x-full md:translate-x-0 transition-all duration-200 ease-in-out">
        <button type="button" id="sidebar-collapse-btn" title="Ciutkan sidebar" aria-label="Ciutkan sidebar" aria-controls="sidebar" aria-expanded="true" class="hidden md:flex absolute -right-3 top-5 w-6 h-6 rounded-full bg-bg-surface border border-border items-center justify-center text-text-secondary hover:text-text-primary hover:bg-bg-hover z-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
            <x-icon name="chevron-left" class="icon-sm" id="sidebar-collapse-icon" />
        </button>
        <div class="flex justify-end px-3 pt-2 md:hidden">
            <button type="button" id="sidebar-close-btn" title="Tutup menu" aria-label="Tutup menu" class="inline-flex h-11 w-11 items-center justify-center rounded-lg text-text-secondary hover:bg-bg-hover hover:text-text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
                <x-icon name="x" class="icon-md" />
            </button>
        </div>

        @auth
            @php
                $showDosenMenu = $user->isDosen();
                $showAdminMenu = $user->isAdmin();
            @endphp
        @endauth

        <nav class="sidebar-scroll flex-1 px-2.5 space-y-0.5 overflow-y-auto mt-1" style="overscroll-behavior: contain;">
            <div class="{{ $groupLabel }}">Ringkasan</div>
            <a href="{{ route('dashboard') }}" class="{{ $navLink }} {{ $active('dashboard') }}" {!! $aria('dashboard') !!}>
                <x-icon name="layout-dashboard" class="icon-md" />
                <span class="sidebar-label">Dashboard</span>
            </a>
            <a href="{{ route('chat.index') }}" class="{{ $navLink }} {{ $active('chat.*') }}" {!! $aria('chat.*') !!}>
                <x-icon name="message-square" class="icon-md" />
                <span class="sidebar-label">Chat</span>
            </a>
            <a href="{{ route('announcements.index') }}" class="{{ $navLink }} {{ $active('announcements.*') }}" {!! $aria('announcements.*') !!}>
                <x-icon name="megaphone" class="icon-md" />
                <span class="sidebar-label">Pengumuman</span>
            </a>
            <a href="{{ route('petunjuk.index') }}" class="{{ $navLink }} {{ $active('petunjuk.*') }}" {!! $aria('petunjuk.*') !!}>
                <x-icon name="book-open" class="icon-md" />
                <span class="sidebar-label">Petunjuk</span>
            </a>

            @if ($user->isMahasiswa())
            <a href="{{ route('scheduling.index') }}" class="{{ $navLink }} {{ $active('scheduling.*') }}" {!! $aria('scheduling.*') !!}>
                <x-icon name="calendar" class="icon-md" />
                <span class="sidebar-label">Jadwalkan Bimbingan</span>
            </a>
            @php
                // Program yang sedang aktif (TA/KP) — dipakai untuk membuka form
                // pengajuan bahan seminar/sidang. Tanpa program, link disembunyikan.
                $seminarProgram = \App\Support\ProgramContext::resolve($user, request());
            @endphp
            @if ($seminarProgram)
            <a href="{{ route('seminar-submission.index') }}" class="{{ $navLink }} {{ $active('seminar-submission.*') }}" {!! $aria('seminar-submission.*') !!}>
                <x-icon name="presentation" class="icon-md" />
                <span class="sidebar-label">Seminar/sidang</span>
            </a>
            @endif
            @endif

            @if ($user->isMahasiswa())
                @php
                    $programs = \App\Support\ProgramContext::programs($user);
                    $currentProgram = \App\Support\ProgramContext::resolve($user, request());
                    $detailProgram = request()->routeIs('logbook.show') && isset($logbook) ? $logbook->mahasiswaTa : null;
                    if ($detailProgram?->isMember($user)) {
                        $currentProgram = $detailProgram;
                    } else {
                        $detailProgram = null;
                    }
                    $kp = \App\Support\ProgramContext::pick($programs, 'kp');
                    $hasTa = (bool) $user->mahasiswaTa;
                    $hasKp = (bool) $kp;
                    $hasProgram = $hasTa || $hasKp;
                    $profileIncomplete = blank($user->nim) || blank($user->whatsapp);
                @endphp
                <div class="{{ $groupLabel }}">Profil</div>
                @if ($profileIncomplete)
                    <a href="{{ route('profile.index') }}" class="{{ $navLink }} {{ $active('profile.index') }}" {!! $aria('profile.index') !!}>
                        <x-icon name="id-card" class="icon-md" />
                        <span class="sidebar-label">Lengkapi Profil</span>
                    </a>
                @endif
                <a href="{{ route('profile.profil-akademik') }}" class="{{ $navLink }} {{ $active('profile.profil-akademik*') }}" {!! $aria('profile.profil-akademik*') !!}>
                    <x-icon name="graduation-cap" class="icon-md" />
                    <span class="sidebar-label">Profil Akademik</span>
                </a>
                @if ($hasProgram)
                    @php
                        $programs = $programs->sortBy(fn ($p) => $p->isKp() ? 0 : 1)->values();
                        $programCount = $programs->count();
                        $kpProgram = $programs->first(fn ($p) => $p->isKp());
                        $taProgram = $programs->first(fn ($p) => $p->isTa());
                        $kpFinished = $kpProgram && $kpProgram->status_ta === \App\Models\MahasiswaTa::STATUS_TAMAT;
                        // Mode A (dua program berjalan): ikon program + garis warna di menu.
                        // Mode C (satu program saja): judul program berwarna, tanpa garis.
                        $modeA = $kpProgram && $taProgram && ! $kpFinished;
                    @endphp
                    @foreach ($programs as $p)
                        @php
                            $__isKp = $p->isKp();
                            $__finished = $p->status_ta === \App\Models\MahasiswaTa::STATUS_TAMAT;
                            $__chip = match ($p->status_ta) {
                                \App\Models\MahasiswaTa::STATUS_PENDING_APPROVAL => ['menunggu', 'text-status-pending'],
                                \App\Models\MahasiswaTa::STATUS_TAMAT => ['tamat', 'text-text-secondary'],
                                \App\Models\MahasiswaTa::STATUS_DITOLAK => ['ditolak', 'text-status-danger'],
                                \App\Models\MahasiswaTa::STATUS_NONAKTIF => ['nonaktif', 'text-status-danger'],
                                default => null,
                            };
                            $__headingLabel = $__isKp ? 'Kerja Praktik' : 'Tugas Akhir';
                            $__headingColor = $__finished ? 'text-text-secondary' : 'text-brand';
                            $__headingSize = $modeA ? 'text-sm font-medium normal-case' : 'text-xs font-medium uppercase tracking-wider';
                            $__hasMenu = ! ($__finished && $programCount > 1);
                        @endphp
                        <div class="{{ $__isKp ? 'pgm-kp' : '' }} {{ $programCount > 1 ? 'mt-2.5' : '' }} {{ $__hasMenu ? 'pb-2' : '' }}" data-program-wrap>
                            @if ($programCount > 1 && $__hasMenu)
                                <button type="button" data-program-group-toggle="{{ $p->jenis }}" @if($detailProgram?->id === $p->id) data-current-entry-program @endif data-default-open="1" aria-expanded="true" aria-controls="program-group-{{ $p->jenis }}"
                                    class="flex h-11 w-full items-center gap-2.5 rounded-lg pl-1.5 pr-3 text-left {{ $__headingColor }} transition-colors hover:bg-bg-hover">
                                    @if ($modeA)
                                        <span class="grid h-7 w-7 shrink-0 place-items-center rounded-md bg-brand-light" aria-hidden="true"><x-icon :name="$__isKp ? 'building' : 'graduation-cap'" class="icon-sm" /></span>
                                    @endif
                                    <span class="sidebar-label {{ $__headingSize }}">{{ $__headingLabel }}</span>
                                    @if ($__chip)
                                        <span class="sidebar-label text-xs font-normal {{ $__chip[1] }}">{{ $__chip[0] }}</span>
                                    @endif
                                    <x-icon name="chevron-down" class="icon-sm sidebar-label ml-auto shrink-0 text-text-secondary transition-transform" data-program-chevron="{{ $p->jenis }}" />
                                </button>
                            @else
                                <div class="sidebar-program-head flex h-11 items-center gap-2.5 pl-1.5 pr-3 {{ $__headingColor }}">
                                    @if ($modeA && ! $__finished)
                                        <span class="grid h-7 w-7 shrink-0 place-items-center rounded-md bg-brand-light" aria-hidden="true"><x-icon :name="$__isKp ? 'building' : 'graduation-cap'" class="icon-sm" /></span>
                                    @endif
                                    <span class="sidebar-label {{ $__headingSize }}">{{ $__headingLabel }}</span>
                                    @if ($__chip)
                                        <span class="sidebar-label text-xs font-normal {{ $__chip[1] }}">{{ $__chip[0] }}</span>
                                    @endif
                                    @if ($programCount > 1)
                                        <x-icon name="chevron-right" class="icon-sm sidebar-label ml-auto shrink-0 text-text-secondary" />
                                    @endif
                                </div>
                            @endif
                            @if ($__hasMenu)
                                @php
                                    $__routeProgram = $detailProgram?->jenis ?? request('program');
                                    $__routeMt = request()->route('mahasiswaTa');
                                    $__routeMtId = is_object($__routeMt) ? $__routeMt->id : $__routeMt;
                                    $__onProgram = $__routeProgram ? $__routeProgram === $p->jenis : ($__routeMtId ? (int) $__routeMtId === $p->id : ($currentProgram && $currentProgram->id === $p->id));
                                    $pActive = fn ($name) => (request()->routeIs($name) && $__onProgram) ? 'bg-brand-light text-brand font-semibold before:content-[""] before:absolute before:left-0 before:top-1/2 before:-translate-y-1/2 before:h-5 before:w-[3px] before:rounded-full before:bg-brand' : 'text-text-secondary hover:bg-bg-hover hover:text-text-primary';
                                    $__entryProgramActive = $detailProgram?->id === $p->id;
                                @endphp
                                <div id="program-group-{{ $p->jenis }}" class="space-y-0.5 {{ $modeA ? 'ml-[19px] border-l-2 border-brand pb-1' : '' }}" data-program-group="{{ $p->jenis }}" data-default-open="1">
                                    <a href="{{ route('logbook.index', ['program' => $p->jenis]) }}" @if($__entryProgramActive)aria-current="page"@endif class="{{ $navLink }} {{ $pActive($__entryProgramActive ? 'logbook.show' : 'logbook.index') }}">
                                        <x-icon name="book-open" class="icon-md" />
                                        <span class="sidebar-label">Logbook</span>
                                    </a>
                                    <a href="{{ route('logbook.create', ['program' => $p->jenis]) }}" class="{{ $navLink }} {{ $pActive('logbook.create') }}">
                                        <x-icon name="plus" class="icon-md" />
                                        <span class="sidebar-label">Tambah Logbook</span>
                                    </a>
                                    @php
                                        $__jawabActive = (request()->routeIs('logbook.create-revisi') && $__onProgram)
                                            || (request()->routeIs('logbook.index') && (request('status') === 'revisi') && $__onProgram);
                                        $__jawabCls = $__jawabActive ? 'bg-brand-light text-brand font-semibold before:content-[""] before:absolute before:left-0 before:top-1/2 before:-translate-y-1/2 before:h-5 before:w-[3px] before:rounded-full before:bg-brand' : 'text-text-secondary hover:bg-bg-hover hover:text-text-primary';
                                    @endphp
                                    <a href="{{ route('logbook.index', array_filter(['program' => $p->jenis, 'status' => 'revisi'])) }}" class="{{ $navLink }} {{ $__jawabCls }}">
                                        <x-icon name="notebook-pen" class="icon-md" />
                                        <span class="sidebar-label">Kirim Perbaikan</span>
                                        @php $pendingThreads = \App\Models\LogbookEntry::pendingRevisionThreadsFor($p); @endphp
                                        @if ($pendingThreads->isNotEmpty())
                                            <span data-short="{{ $pendingThreads->count() > 9 ? '9+' : $pendingThreads->count() }}" class="sidebar-count ml-auto rounded-full bg-status-danger/15 px-1.5 py-0.5 text-xs font-semibold text-status-danger">{{ $pendingThreads->count() }}</span>
                                        @endif
                                    </a>
                                    @if ($p->inCompletionStage())
                                        @php
                                            $__finalization = $p->finalization()->with('approvals')->first();
                                            $__finalizationRejected = ($__finalization && ! $p->isFinalFase())
                                                ? collect($__finalization->items())->filter(fn ($item) => $__finalization->itemState($item) === 'rejected')->count()
                                                : 0;
                                        @endphp
                                        <a href="{{ route('finalization.index', $p) }}" class="{{ $navLink }} {{ $pActive('finalization.index') }}">
                                            <x-icon name="circle-check-big" class="icon-md" />
                                            <span class="sidebar-label">Finalisasi {{ $p->jenisLabelLengkap() }}</span>
                                            @if ($__finalizationRejected > 0)
                                                <span data-short="{{ $__finalizationRejected > 9 ? '9+' : $__finalizationRejected }}" class="sidebar-count ml-auto rounded-full bg-status-danger/15 px-1.5 py-0.5 text-xs font-semibold text-status-danger">{{ $__finalizationRejected }}</span>
                                            @endif
                                        </a>
                                    @endif
                                    <a href="{{ route('logbook.feedback', ['program' => $p->jenis]) }}" class="{{ $navLink }} {{ $pActive('logbook.feedback') }}">
                                        <x-icon name="messages-square" class="icon-md" />
                                        <span class="sidebar-label">Pesan Dosen</span>
                                    </a>
                                    @if ($p->isKp())
                                        <a href="{{ route('logbook-harian.index', $p) }}" class="{{ $navLink }} {{ $pActive('logbook-harian.*') }}">
                                            <x-icon name="calendar-days" class="icon-md" />
                                            <span class="sidebar-label">Logbook Harian</span>
                                        </a>
                                        <a href="{{ route('profil-perusahaan.index', $p) }}" class="{{ $navLink }} {{ $pActive('profil-perusahaan.*') }}">
                                            <x-icon name="building" class="icon-md" />
                                            <span class="sidebar-label">Profil Perusahaan</span>
                                        </a>
                                    @endif
                                    <a href="{{ route('workspace.index', $p) }}" class="{{ $navLink }} {{ $pActive('workspace.*') }}">
                                        <x-icon name="layers" class="icon-md" />
                                        <span class="sidebar-label">Workspace</span>
                                    </a>
                                </div>
                            @endif
                        </div>
                    @endforeach
                @endif
            @elseif ($showDosenMenu)
                <div class="{{ $groupLabel }}">Bimbingan</div>
                <a href="{{ route('dosen.mahasiswa-saya') }}" class="{{ $navLink }} {{ $active('dosen.mahasiswa-saya') }}" {!! $aria('dosen.mahasiswa-saya') !!}>
                    <x-icon name="users" class="icon-md" />
                    <span class="sidebar-label">Mahasiswa Saya</span>
                </a>
                <a href="{{ route('logbook.index') }}" class="{{ $navLink }} {{ $active('logbook.index') }}" {!! $aria('logbook.index') !!}>
                    <x-icon name="history" class="icon-md" />
                    <span class="sidebar-label">Riwayat Bimbingan</span>
                </a>
                <a href="{{ route('materials-review.index') }}" class="{{ $navLink }} {{ $active('materials-review.*') }}" {!! $aria('materials-review.*') !!}>
                    <x-icon name="inbox" class="icon-md text-status-pending" />
                    <span class="sidebar-label">Antrean Review</span>
                </a>
                <a href="{{ route('dosen.seminar-jadwal') }}" class="{{ $navLink }} {{ $active('dosen.seminar-jadwal') }}" {!! $aria('dosen.seminar-jadwal') !!}>
                    <x-icon name="calendar-days" class="icon-md" />
                    <span class="sidebar-label">Agenda Seminar/Sidang</span>
                    @if (!empty($unreadSeminarCount))
                        <span data-short="{{ $unreadSeminarCount > 9 ? '9+' : $unreadSeminarCount }}" class="sidebar-count ml-auto rounded-full bg-status-danger text-on-accent text-xs font-semibold px-1.5 py-0.5">{{ $unreadSeminarCount }}</span>
                    @endif
                </a>
                <a href="{{ route('quick-review.index') }}" class="{{ $navLink }} {{ $active('quick-review.*') }}" {!! $aria('quick-review.*') !!}>
                    <x-icon name="zap" class="icon-md" />
                    <span class="sidebar-label">Quick Review</span>
                </a>
                <a href="{{ route('approval.index') }}" class="{{ $navLink }} {{ $active('approval.*') }}" {!! $aria('approval.*') !!}>
                    <x-icon name="circle-check" class="icon-md text-status-success" />
                    <span class="sidebar-label">Persetujuan</span>
                </a>
                <div class="{{ $groupLabel }}">Workspace &amp; Data</div>
                <a href="{{ route('workspace.role') }}" class="{{ $navLink }} {{ $active('workspace.role') }}" {!! $aria('workspace.role') !!}>
                    <x-icon name="folder" class="icon-md" />
                    <span class="sidebar-label">Workspace</span>
                </a>
                <a href="{{ route('storage.index') }}" class="{{ $navLink }} {{ $active('storage.*') }}" {!! $aria('storage.*') !!}>
                    <x-icon name="database" class="icon-md" />
                    <span class="sidebar-label">Workspace Mahasiswa</span>
                </a>
                <a href="{{ route('workspace-institusi.index') }}" class="{{ $navLink }} {{ $active('workspace-institusi.*') }}" {!! $aria('workspace-institusi.*') !!}>
                    <x-icon name="folder-symlink" class="icon-md" />
                    <span class="sidebar-label">Workspace Institusi</span>
                </a>
                <div class="{{ $groupLabel }}">Profil &amp; Komunitas</div>
                @if ($user->isDosen())
                    <a href="{{ route('profile.affiliation') }}" class="{{ $navLink }} {{ $active('profile.affiliation*') }}" {!! $aria('profile.affiliation*') !!}>
                        <x-icon name="landmark" class="icon-md" />
                        <span class="sidebar-label">Afiliasi Institusi</span>
                    </a>
                @endif
                <a href="{{ route('groups.index') }}" class="{{ $navLink }} {{ $active('groups.*') }}" {!! $aria('groups.*') !!}>
                    <x-icon name="users-round" class="icon-md" />
                    <span class="sidebar-label">Grup Dosen</span>
                </a>
                <a href="{{ route('dosen-sidang.index') }}" class="{{ $navLink }} {{ $active('dosen-sidang.*') }}" {!! $aria('dosen-sidang.*') !!}>
                    <x-icon name="badge-check" class="icon-md" />
                    <span class="sidebar-label">Riwayat Sidang</span>
                </a>
                <a href="{{ route('finalization.review') }}" class="{{ $navLink }} {{ $active('finalization.*') }}" {!! $aria('finalization.*') !!}>
                    <x-icon name="circle-check-big" class="icon-md" />
                    <span class="sidebar-label">Finalisasi</span>
                    @if ($pendingFinalizationCount > 0)
                        <span data-short="{{ $pendingFinalizationCount > 9 ? '9+' : $pendingFinalizationCount }}" class="sidebar-count ml-auto rounded-full bg-status-pending/15 px-1.5 py-0.5 text-xs font-semibold text-status-pending">{{ $pendingFinalizationCount }}</span>
                    @endif
                </a>
            @endif

            @if ($showAdminMenu)
                <div class="px-3 pt-4 pb-1 text-xs uppercase tracking-widest text-text-secondary sidebar-label">Administrasi</div>
                @if ($user->isAdmin())
                    <a href="{{ route('affiliation-approval.index') }}" class="{{ $navLink }} {{ $active('affiliation-approval.*') }}" {!! $aria('affiliation-approval.*') !!}>
                        <x-icon name="user-plus" class="icon-md" />
                        <span class="sidebar-label">Persetujuan Afiliasi</span>
                    </a>
                @endif
                @if ($user->isSystemAdmin())
                    @can('system.admins')
                        <a href="{{ route('admin.system.admins') }}" class="{{ $navLink }} {{ $active('admin.system.admins') }}" {!! $aria('admin.system.admins') !!}>
                            <x-icon name="shield-user" class="icon-md" />
                            <span class="sidebar-label">Kelola Admin</span>
                        </a>
                    @endcan
                    <a href="{{ route('admin.system.permissions') }}" class="{{ $navLink }} {{ $active('admin.system.permissions') }}" {!! $aria('admin.system.permissions') !!}>
                        <x-icon name="lock" class="icon-md" />
                        <span class="sidebar-label">Kelola Hak Akses</span>
                    </a>
                    <a href="{{ route('admin.system.settings') }}" class="{{ $navLink }} {{ $active('admin.system.settings*') }}" {!! $aria('admin.system.settings*') !!}>
                        <x-icon name="settings" class="icon-md" />
                        <span class="sidebar-label">Pengaturan</span>
                    </a>
                    <a href="{{ route('admin.system.directory') }}" class="{{ $navLink }} {{ $active('admin.system.directory*') }}" {!! $aria('admin.system.directory*') !!}>
                        <x-icon name="list-tree" class="icon-md" />
                        <span class="sidebar-label">Direktori</span>
                    </a>
                    <a href="{{ route('admin.system.directory-subscriptions') }}" class="{{ $navLink }} {{ $active('admin.system.directory-subscriptions*') }}" {!! $aria('admin.system.directory-subscriptions*') !!}>
                        <x-icon name="square-play" class="icon-md" />
                        <span class="sidebar-label">Langganan Direktori</span>
                    </a>
                    <a href="{{ route('admin.system.backup') }}" class="{{ $navLink }} {{ $active('admin.system.backup*') }}" {!! $aria('admin.system.backup*') !!}>
                        <x-icon name="cloud-download" class="icon-md" />
                        <span class="sidebar-label">Backup &amp; Restore</span>
                    </a>
                @endif
                @can('admin.users')
                    <a href="{{ route('admin.users') }}" class="{{ $navLink }} {{ $active('admin.users') }}" {!! $aria('admin.users') !!}>
                        <x-icon name="users" class="icon-md" />
                        <span class="sidebar-label">Pengguna</span>
                    </a>
                @endcan
                @can('admin.tas')
                    <a href="{{ route('admin.tas') }}" class="{{ $navLink }} {{ $active('admin.tas') }}" {!! $aria('admin.tas') !!}>
                        <x-icon name="archive" class="icon-md" />
                        <span class="sidebar-label">Data TA</span>
                    </a>
                @endcan
                @can('admin.bulk-review')
                    <a href="{{ route('admin.entries') }}" class="{{ $navLink }} {{ $active('admin.entries') }}" {!! $aria('admin.entries') !!}>
                        <x-icon name="list-checks" class="icon-md" />
                        <span class="sidebar-label">Review Massal</span>
                    </a>
                @endcan
                @can('admin.sidangs')
                    <a href="{{ route('admin.sidangs') }}" class="{{ $navLink }} {{ $active('admin.sidangs') }}" {!! $aria('admin.sidangs') !!}>
                        <x-icon name="gavel" class="icon-md" />
                        <span class="sidebar-label">Sidang</span>
                    </a>
                @endcan
                @can('admin.institution')
                    <a href="{{ route('admin.institution') }}" class="{{ $navLink }} {{ $active('admin.institution') }}" {!! $aria('admin.institution') !!}>
                        <x-icon name="building-2" class="icon-md" />
                        <span class="sidebar-label">Institusi</span>
                    </a>
                    <a href="{{ route('admin.program-naming') }}" class="{{ $navLink }} {{ $active('admin.program-naming') }}" {!! $aria('admin.program-naming') !!}>
                        <x-icon name="notebook-pen" class="icon-md" />
                        <span class="sidebar-label">Penamaan Program</span>
                    </a>
                @endcan
            @endif
        </nav>
    </aside>

    {{-- ===================== MAIN CONTENT ===================== --}}
    <div id="main-wrap" class="flex-1 md:ml-[252px] min-w-0 transition-all duration-200 ease-in-out">
        <header class="sticky top-0 z-30 h-[66px] bg-bg-surface border-b border-border px-3 md:px-9 grid grid-cols-[1fr_auto] md:grid-cols-[1fr_auto_1fr] items-center gap-2 md:gap-3">
            <div class="flex items-center gap-2 md:gap-3 min-w-0">
                <button type="button" id="sidebar-open-btn" title="Buka menu" aria-label="Buka menu" aria-expanded="false" aria-controls="sidebar" class="md:hidden p-2 rounded-lg bg-bg-panel text-text-secondary hover:text-text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand shrink-0">
                    <x-icon name="menu" class="icon-md" />
                </button>
                @yield('header-title', '')
            </div>
            @php
                $headerAppName = config('app.name');
                $headerWords = explode(' ', $headerAppName);
                $headerLast = array_pop($headerWords);
                $headerFirst = implode(' ', $headerWords);
            @endphp
            <a href="{{ route('dashboard') }}" class="hidden md:flex items-center gap-2 px-2 min-w-0 justify-center" title="{{ $headerAppName }}">
                <span class="w-8 h-8 md:w-9 md:h-9 flex items-center justify-center shrink-0">
                    @include('partials.logo-mark')
                </span>
                <span class="hidden sm:flex flex-col min-w-0 leading-tight">
                    @if ($headerFirst !== '')
                        <span class="font-heading font-semibold text-sm md:text-base text-text-primary truncate">{{ $headerFirst }}</span>
                        <span class="text-xs md:text-xs font-semibold text-brand truncate">{{ $headerLast }}</span>
                    @else
                        <span class="font-heading font-semibold text-sm md:text-base text-text-primary truncate">{{ $headerLast }}</span>
                    @endif
                </span>
            </a>
            <div class="flex items-center justify-end gap-3">
                <div class="relative hidden md:block">
                    <input type="text" id="global-search-input" placeholder="Cari (Ctrl+K)…" aria-label="Pencarian global"
                        class="w-56 h-10 rounded-lg border border-control bg-bg-base px-3.5 text-sm text-text-primary placeholder:text-text-secondary focus:outline-none focus:ring-2 focus:ring-brand/40">
                    <div id="global-search-results" class="hidden absolute right-0 mt-2 w-80 bg-bg-surface rounded-card shadow-lg border border-border overflow-hidden"></div>
                </div>

                <div class="relative">
                    <button type="button" id="notif-bell" class="relative p-2.5 rounded-xl bg-bg-hover text-text-secondary hover:text-text-primary" title="Notifikasi" aria-label="Notifikasi" aria-expanded="false">
                        <x-icon name="bell" class="icon-md" />
                        <span id="notif-badge" class="hidden absolute -top-1 -right-1 h-4 w-4 rounded-full bg-status-danger text-xs text-on-accent items-center justify-center"></span>
                    </button>
                    <div id="notif-dropdown" class="hidden absolute right-0 mt-2 w-80 bg-bg-surface rounded-card shadow-lg border border-border overflow-hidden">
                        <div class="flex items-center justify-between px-4 py-2.5 border-b border-border">
                            <span class="text-sm font-semibold text-text-primary">Notifikasi</span>
                            <a href="{{ route('notifications.index') }}" class="text-xs text-brand hover:underline">Lihat semua</a>
                        </div>
                        <div id="notif-list" class="max-h-80 overflow-y-auto text-sm">
                            <div class="px-4 py-3 text-text-secondary">Memuat…</div>
                        </div>
                    </div>
                </div>

                <button type="button" id="theme-toggle" class="p-2.5 rounded-xl bg-bg-hover text-text-secondary hover:text-text-primary" title="Mode gelap/terang" aria-label="Ganti mode gelap atau terang">
                    <x-icon name="moon" class="icon-md" id="icon-dark" />
                    <x-icon name="sun" class="icon-md hidden" id="icon-light" />
                </button>

                @auth
                <div class="relative" id="profile-menu-wrap">
                    <button type="button" id="profile-menu-btn" title="{{ $user->name }}" aria-label="Menu profil" aria-haspopup="menu" aria-expanded="false" class="avatar w-9 h-9 text-xs overflow-hidden hover:ring-2 hover:ring-brand/40 transition shrink-0 {{ trim($__env->yieldContent('main-class')) === 'pgm-kp' ? 'pgm-kp' : '' }}">
                        @if ($user->photoUrl())
                            <img src="{{ $user->photoUrl() }}" class="h-full w-full object-cover" alt="Foto profil">
                        @else
                            {{ $user->initials() }}
                        @endif
                    </button>
                    <div id="profile-menu-dropdown" class="hidden absolute right-0 mt-2 w-56 bg-bg-surface rounded-xl shadow-lg border border-border overflow-hidden">
                        <div class="px-4 py-3 border-b border-border">
                            <div class="text-sm font-medium text-text-primary truncate">{{ $user->name }}</div>
                            <div class="text-xs text-text-secondary truncate">{{ $user->email }}</div>
                        </div>
                        <a href="{{ route('profile.index') }}" class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-text-secondary hover:bg-bg-hover hover:text-text-primary">
                            <x-icon name="user" class="icon-sm" />
                            Profil
                        </a>
                        <a href="https://reloop.notion.site/3b1155a221e880829514df5d0a8dcfd6" target="_blank" rel="noopener"
                            class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-text-secondary hover:bg-bg-hover hover:text-text-primary"
                            title="Laporkan masalah atau kirim ide untuk pengembangan aplikasi">
                            <x-icon name="message-circle" class="icon-sm" />
                            Kirim Masukan
                        </a>
                        <p class="border-t border-border px-4 py-2.5 text-xs text-text-secondary" title="Versi rilis perangkat lunak">
                            Versi v{{ \App\Support\ReleaseVersion::get() }}
                        </p>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm text-text-secondary hover:bg-bg-hover hover:text-status-danger">
                                <x-icon name="log-out" class="icon-sm text-status-danger" />
                                Keluar
                            </button>
                        </form>
                    </div>
                </div>
                @endauth
            </div>
        </header>

        <main class="px-4 py-6 md:px-9 md:py-9 @yield('main-class')">
            <div class="mx-auto w-full min-w-0 max-w-[1600px]">
            @if (session('success'))
                <div class="mb-5 px-4 py-3 rounded-xl bg-status-success/10 text-status-success border border-status-success/20 flex items-start gap-2.5">
                    <x-icon name="circle-check" class="icon-md mt-0.5 text-status-success" /><span>{{ session('success') }}</span>
                </div>
            @endif
            @if (session('error'))
                <div class="mb-5 px-4 py-3 rounded-xl bg-status-danger/10 text-status-danger border border-status-danger/20 flex items-start gap-2.5">
                    <x-icon name="triangle-alert" class="icon-md mt-0.5 text-status-danger" /><span>{{ session('error') }}</span>
                </div>
            @endif
            @if (session('warning'))
                <div class="mb-5 px-4 py-3 rounded-xl bg-status-pending/10 text-status-pending border border-status-pending/20 flex items-start gap-2.5">
                    <x-icon name="info" class="icon-md mt-0.5 text-status-pending" /><span>{{ session('warning') }}</span>
                </div>
            @endif
            @if (session('import_errors'))
                <div class="mb-5 px-4 py-3 rounded-xl bg-status-pending/10 text-status-pending border border-status-pending/20">
                    <div class="flex items-start gap-2.5 font-medium">
                        <x-icon name="info" class="icon-md mt-0.5 text-status-pending" />
                        <span>Sebagian baris dilewati saat import:</span>
                    </div>
                    <ul class="mt-2 ml-8 list-disc space-y-1 text-sm">
                        @foreach (session('import_errors') as $importError)
                            <li>{{ $importError }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Di dashboard dosen, persetujuan sudah tampil di Kotak masuk (dengan batas waktunya). --}}
            @if ($pendingApprovals->isNotEmpty() && ! request()->routeIs('dashboard'))
                <div class="mb-4 px-4 py-3 rounded-xl border border-status-pending/40 bg-status-pending/10 text-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-status-pending font-medium">
                            <x-icon name="hourglass" class="icon-sm align-text-bottom" />
                            Anda punya {{ $pendingApprovals->count() }} mahasiswa yang menunggu persetujuan. Mohon diproses sebelum melewati {{ config('app.dosen_pending_approval_deadline_days', 4) }} hari agar akses tidak terkunci.
                        </p>
                        <a href="{{ route('approval.index') }}"
                            class="px-3 py-1.5 rounded-xl bg-brand text-on-accent text-xs font-semibold hover:opacity-90">Keputusan Persetujuan →</a>
                    </div>
                </div>
            @endif

            @yield('content')
            </div>
        </main>
    </div>
</div>

<script src="https://js.pusher.com/7.2/pusher.min.js"></script>
<script>
    // Realtime notifikasi (Reverb via protokol Pusher)
    (function () {
        var userId = {{ auth()->id() ?? 'null' }};
        if (!userId) return;
        var rKey = @json(config('broadcasting.connections.reverb.key')) || 'lbta-key';
        // Endpoint WS sisi BROWSER. `options.host/port/scheme` menunjuk alamat
        // internal yang hanya bisa di-resolve di jaringan Docker — bukan untuk
        // klien. Default-nya host/port halaman itu sendiri (nginx mem-proxy
        // /app/ ke Reverb); REVERB_CLIENT_* dipakai bila WS beda domain/port.
        var rHost = @json(config('broadcasting.connections.reverb.client_host')) || window.location.hostname;
        var rScheme = @json(config('broadcasting.connections.reverb.client_scheme')) || (window.location.protocol === 'https:' ? 'https' : 'http');
        var rPort = @json(config('broadcasting.connections.reverb.client_port'))
            || (window.location.protocol === 'https:' ? 443 : 8080);
        var pusher;
        try {
            pusher = new Pusher(rKey, {
                wsHost: rHost,
                wsPort: rPort,
                wssPort: rPort,
                forceTLS: rScheme === 'https',
                encrypted: rScheme === 'https',
                enabledTransports: ['ws', 'wss'],
                disableStats: true,
                authEndpoint: '/broadcasting/auth',
                auth: { headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content } }
            });
        } catch (e) { return; }

        function toast(msg) {
            var el = document.createElement('div');
            el.className = 'fixed bottom-4 right-4 z-50 max-w-sm px-4 py-3 rounded-card shadow-lg bg-bg-surface border border-border text-sm text-text-primary';
            el.textContent = msg;
            document.body.appendChild(el);
            setTimeout(function () { el.remove(); }, 5000);
        }
        function bump() {
            var b = document.getElementById('notif-badge');
            b.classList.remove('hidden');
            b.classList.add('flex');
            var n = parseInt(b.textContent || '0', 10) + 1;
            b.textContent = n > 9 ? '9+' : n;
        }

        // Event dikirim ke PrivateChannel, jadi nama channel wajib berawalan `private-`.
        var ch = pusher.subscribe('private-user.' + userId);
        ch.bind('entry.status.changed', function (data) { if (data.pelaku_id === userId) return; bump(); toast(data.message); });
        ch.bind('pdf.comment.created', function (data) { if (data.pelaku_id === userId) return; bump(); toast('Komentar baru pada PDF.'); });
    })();
</script>
<script>
    // Dark mode toggle
    var toggle = document.getElementById('theme-toggle');
    var isDark = function () { return document.documentElement.classList.contains('dark'); };
    function syncIcons() {
        document.getElementById('icon-dark').classList.toggle('hidden', !isDark());
        document.getElementById('icon-light').classList.toggle('hidden', isDark());
    }
    syncIcons();
    toggle.addEventListener('click', function () {
        if (isDark()) document.documentElement.classList.remove('dark');
        else document.documentElement.classList.add('dark');
        localStorage.setItem('lbta-theme', isDark() ? 'dark' : 'light');
        syncIcons();
    });
</script>
<script>
    // ---- Dropdown notifikasi ----
    (function () {
        var bell = document.getElementById('notif-bell');
        var drop = document.getElementById('notif-dropdown');
        var list = document.getElementById('notif-list');
        if (!bell || !drop) return;

        function esc(s) {
            return String(s || '').replace(/[&<>"']/g, function (c) {
                return { '&': '&', '<': '<', '>': '>', '"': '"', "'": '&#39;' }[c];
            });
        }
        function load() {
            fetch('{{ route("notifications.dropdown") }}', { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    var badge = document.getElementById('notif-badge');
                    if (data.unread > 0) {
                        badge.classList.remove('hidden');
                        badge.classList.add('flex');
                        badge.textContent = data.unread > 9 ? '9+' : data.unread;
                    } else {
                        badge.classList.add('hidden');
                    }
                    if (!data.items.length) {
                        list.innerHTML = '<div class="px-4 py-3 text-text-secondary">Tidak ada notifikasi.</div>';
                        return;
                    }
                    list.innerHTML = data.items.map(function (n) {
                        var unread = !n.read_at;
                        return '<a href="' + esc(n.url || '{{ route("notifications.index") }}') + '" class="flex items-start gap-2 px-4 py-2.5 border-b border-border hover:bg-bg-hover ' + (unread ? 'bg-brand/5' : '') + '">' +
                            '<span class="mt-1 h-2 w-2 rounded-full flex-shrink-0 ' + (unread ? 'bg-brand' : 'bg-text-secondary/40') + '"></span>' +
                            '<span class="min-w-0"><span class="block text-xs leading-snug text-text-primary">' + esc(n.message) + '</span>' +
                            '<span class="block text-xs text-text-secondary">' + esc(n.created_at) + '</span></span></a>';
                    }).join('') +
                    '<a href="{{ route("notifications.index") }}" class="block px-4 py-2 text-center text-xs text-brand hover:underline">Lihat semua</a>';
                });
        }
        bell.addEventListener('click', function (e) {
            e.stopPropagation();
            var open = !drop.classList.contains('hidden');
            drop.classList.toggle('hidden');
            bell.setAttribute('aria-expanded', open ? 'false' : 'true');
            if (!open) load();
        });
        document.addEventListener('click', function () { drop.classList.add('hidden'); });
        fetch('{{ route("notifications.dropdown") }}', { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                var badge = document.getElementById('notif-badge');
                if (d.unread > 0) { badge.classList.remove('hidden'); badge.classList.add('flex'); badge.textContent = d.unread > 9 ? '9+' : d.unread; }
            });
    })();

    // ---- Sidebar drawer (mobile) ----
    (function () {
        var sidebar = document.getElementById('sidebar');
        var overlay = document.getElementById('sidebar-overlay');
        var openBtn = document.getElementById('sidebar-open-btn');
        var closeBtn = document.getElementById('sidebar-close-btn');
        if (!sidebar || !overlay) return;

        function openSidebar() {
            sidebar.classList.remove('-translate-x-full');
            overlay.classList.remove('hidden');
            if (openBtn) openBtn.setAttribute('aria-expanded', 'true');
            var first = sidebar.querySelector('a, button');
            if (first) first.focus();
        }
        function closeSidebar(restoreFocus) {
            sidebar.classList.add('-translate-x-full');
            overlay.classList.add('hidden');
            if (openBtn) {
                openBtn.setAttribute('aria-expanded', 'false');
                if (restoreFocus) openBtn.focus();
            }
        }
        if (openBtn) openBtn.addEventListener('click', openSidebar);
        if (closeBtn) closeBtn.addEventListener('click', function () { closeSidebar(true); });
        overlay.addEventListener('click', function () { closeSidebar(true); });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !overlay.classList.contains('hidden')) closeSidebar(true);
        });
        sidebar.querySelectorAll('a').forEach(function (a) {
            a.addEventListener('click', function () {
                if (window.matchMedia('(max-width: 767px)').matches) closeSidebar(false);
            });
        });
        window.addEventListener('resize', function () {
            if (window.matchMedia('(min-width: 768px)').matches) overlay.classList.add('hidden');
        });
    })();

    // ---- Sidebar collapse (desktop) ----
    (function () {
        var collapseBtn = document.getElementById('sidebar-collapse-btn');
        if (!collapseBtn) return;
        var root = document.documentElement;
        // Label tombol mengikuti keadaan: "Ciutkan sidebar" saat terbuka, "Buka sidebar" saat ciut.
        function syncCollapseButton() {
            var collapsed = root.classList.contains('sidebar-collapsed');
            var text = collapsed ? 'Buka sidebar' : 'Ciutkan sidebar';
            collapseBtn.title = text;
            collapseBtn.setAttribute('aria-label', text);
            collapseBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        }
        // Saat collapsed (ikon saja), label dipakai sebagai nama aksesibel dan tooltip.
        function syncTitles() {
            var collapsed = root.classList.contains('sidebar-collapsed');
            document.querySelectorAll('#sidebar nav a').forEach(function (a) {
                var label = a.querySelector('.sidebar-label');
                if (!label) return;
                var count = a.querySelector('.sidebar-count');
                // Menu TA dan KP bernama sama; saat ciut, sebutkan programnya.
                var group = a.closest('[data-program-group]');
                var program = group && document.querySelectorAll('[data-program-group]').length > 1
                    ? ' ' + group.getAttribute('data-program-group').toUpperCase() : '';
                var text = label.textContent.trim() + program + (count ? ' (' + count.textContent.trim() + ')' : '');
                if (collapsed) {
                    a.setAttribute('data-tip', text);
                    if (!a.hasAttribute('data-aria-orig')) {
                        a.setAttribute('data-aria-orig', a.getAttribute('aria-label') || '');
                        a.setAttribute('aria-label', text);
                    }
                } else {
                    a.removeAttribute('data-tip');
                    if (a.hasAttribute('data-aria-orig')) {
                        var orig = a.getAttribute('data-aria-orig');
                        if (orig) a.setAttribute('aria-label', orig); else a.removeAttribute('aria-label');
                        a.removeAttribute('data-aria-orig');
                    }
                }
            });
        }
        syncCollapseButton();
        syncTitles();

        // Tooltip ditaruh di body agar tidak terpotong area gulir sidebar.
        var tip = document.createElement('div');
        tip.id = 'sidebar-tip';
        tip.hidden = true;
        tip.setAttribute('aria-hidden', 'true');
        document.body.appendChild(tip);
        var nav = document.querySelector('#sidebar nav');
        var desktop = window.matchMedia('(min-width: 768px)');
        function hideTip() { tip.hidden = true; }
        function showTip(e) {
            var a = e.target.closest('a[data-tip]');
            if (!a || !desktop.matches) return hideTip();
            if (e.type === 'focusin' && !a.matches(':focus-visible')) return;
            var r = a.getBoundingClientRect();
            tip.textContent = a.getAttribute('data-tip');
            tip.style.left = (r.right + 14) + 'px';
            tip.style.top = (r.top + r.height / 2) + 'px';
            tip.hidden = false;
        }
        nav.addEventListener('mouseover', showTip);
        nav.addEventListener('focusin', showTip);
        nav.addEventListener('mouseleave', hideTip);
        nav.addEventListener('focusout', hideTip);
        nav.addEventListener('scroll', hideTip);
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') hideTip(); });

        collapseBtn.addEventListener('click', function () {
            hideTip();
            var collapsed = root.classList.toggle('sidebar-collapsed');
            localStorage.setItem('lbta-sidebar-collapsed', collapsed ? '1' : '0');
            syncCollapseButton();
            syncTitles();
        });

        // Grup program (TA/KP) dapat dilipat; state disimpan per program.
        document.querySelectorAll('[data-program-group-toggle]').forEach(function (btn) {
            var key = btn.getAttribute('data-program-group-toggle');
            var panel = document.getElementById(btn.getAttribute('aria-controls'));
            var chevron = document.querySelector('[data-program-chevron="' + key + '"]');
            if (!panel) return;
            var stored = localStorage.getItem('lbta-sidebar-group-' + key);
            var open = stored !== null ? stored === '1' : btn.getAttribute('data-default-open') === '1';
            var apply = function (isOpen) {
                panel.classList.toggle('hidden', !isOpen);
                btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
                if (chevron) chevron.style.transform = isOpen ? '' : 'rotate(-90deg)';
            };
            apply(open);
            btn.addEventListener('click', function () {
                var isOpen = btn.getAttribute('aria-expanded') !== 'true';
                apply(isOpen);
                localStorage.setItem('lbta-sidebar-group-' + key, isOpen ? '1' : '0');
            });
        });
        syncTitles();
    })();

    // ---- Profile dropdown ----
    (function () {
        var btn = document.getElementById('profile-menu-btn');
        var drop = document.getElementById('profile-menu-dropdown');
        if (!btn || !drop) return;
        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            var open = !drop.classList.contains('hidden');
            drop.classList.toggle('hidden');
            btn.setAttribute('aria-expanded', open ? 'false' : 'true');
        });
        document.addEventListener('click', function () {
            drop.classList.add('hidden');
            btn.setAttribute('aria-expanded', 'false');
        });
    })();

    // ---- Global search (Ctrl+K) ----
    (function () {
        var input = document.getElementById('global-search-input');
        if (!input) return;
        var results = document.getElementById('global-search-results');
        var timer;
        function esc(s) {
            return String(s || '').replace(/[&<>"']/g, function (c) {
                return { '&': '&', '<': '<', '>': '>', '"': '"', "'": '&#39;' }[c];
            });
        }
        document.addEventListener('keydown', function (e) {
            if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                input.focus();
            }
        });
        input.addEventListener('input', function () {
            clearTimeout(timer);
            var q = input.value.trim();
            if (q.length < 2) { results.classList.add('hidden'); return; }
            timer = setTimeout(function () {
                fetch('{{ route("global-search") }}?q=' + encodeURIComponent(q), { credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        var html = '';
                        if (d.users.length) {
                            html += '<p class="px-4 py-1 text-xs uppercase tracking-wider text-text-secondary">Mahasiswa/Dosen</p>';
                            d.users.forEach(function (u) {
                                html += '<a href="' + esc(u.url) + '" class="flex items-center gap-2 px-4 py-2 hover:bg-bg-hover text-sm"><span class="w-6 h-6 rounded-full bg-brand-light text-brand flex items-center justify-center text-xs font-semibold">' + esc((u.name || '?').charAt(0)) + '</span><span class="min-w-0"><span class="block text-text-primary truncate">' + esc(u.name) + '</span><span class="block text-xs text-text-secondary">' + esc(u.nim || '') + '</span></span></a>';
                            });
                        }
                        if (d.entries.length) {
                            html += '<p class="px-4 py-1 text-xs uppercase tracking-wider text-text-secondary">Entri</p>';
                            d.entries.forEach(function (e) {
                                html += '<a href="' + esc(e.url) + '" class="block px-4 py-2 hover:bg-bg-hover text-sm text-text-primary"><x-icon name="file-text" class="icon-sm align-text-bottom" /> ' + esc(e.title) + ' <span class="text-xs text-text-secondary">' + esc(e.student || '') + '</span></a>';
                            });
                        }
                        if (d.files.length) {
                            html += '<p class="px-4 py-1 text-xs uppercase tracking-wider text-text-secondary">File Workspace</p>';
                            d.files.forEach(function (f) {
                                html += '<a href="' + esc(f.url) + '" class="block px-4 py-2 hover:bg-bg-hover text-sm text-text-primary"><x-icon name="folder" class="icon-sm align-text-bottom" /> ' + esc(f.name) + '</a>';
                            });
                        }
                        if (!html) html = '<div class="px-4 py-3 text-text-secondary">Tidak ada hasil.</div>';
                        results.innerHTML = html;
                        results.classList.remove('hidden');
                    });
            }, 300);
        });
        document.addEventListener('click', function (e) {
            if (!results.contains(e.target) && e.target !== input) results.classList.add('hidden');
        });
    })();
</script>
@yield('scripts')
</body>
</html>