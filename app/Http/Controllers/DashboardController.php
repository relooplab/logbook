<?php

namespace App\Http\Controllers;

use App\Models\Achievement;
use App\Models\ActionItem;
use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\SeminarSubmission;
use App\Models\SeminarSubmissionRead;
use App\Models\Sidang;
use App\Models\User;
use App\Services\MahasiswaDashboardService;
use App\Services\ProgramNamingService;
use App\Support\DashboardOverview;
use App\Support\DosenInbox;
use App\Support\DosenRoster;
use App\Support\MahasiswaNextStep;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private MahasiswaDashboardService $dashboardService) {}

    public function __invoke(Request $request): View
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            return $this->adminDashboard($user);
        }

        if ($user->isDosen()) {
            return $this->dosenDashboard($user);
        }

        return $this->mahasiswaDashboard($user);
    }

    private function adminDashboard(User $user): View
    {
        $stats = [
            'mahasiswa' => User::role('mahasiswa')->count(),
            'dosen' => User::role('dosen')->count(),
            'ta' => MahasiswaTa::count(),
            'menunggu_review' => LogbookEntry::where('status', LogbookEntry::STATUS_SUBMITTED)->count(),
        ];

        $tas = MahasiswaTa::with(['mahasiswa', 'pembimbing1', 'pembimbing2'])
            ->withCount('entries')
            ->latest()
            ->take(10)
            ->get();

        return view('dashboard.admin', compact('stats', 'tas'));
    }

    private function dosenDashboard(User $user): View
    {
        // Kotak masuk = satu sumber untuk semua yang menunggu keputusan dosen; kolom
        // "Menunggu Anda" di tabel mahasiswa memakai data yang sama agar angka selalu cocok.
        $inbox = DosenInbox::for($user);
        $roster = DosenRoster::rows($user, $inbox->waitingByProgram());

        $involved = MahasiswaTa::where(fn ($q) => $q->where('pembimbing_1_id', $user->id)
            ->orWhere('pembimbing_2_id', $user->id)
            ->orWhere('penguji_1_id', $user->id)
            ->orWhere('penguji_2_id', $user->id));

        // ---- Agenda 30 hari: seminar/sidang yang belum lewat (jam hari ini ikut dihitung) ----
        $today = now()->toDateString();
        $agendaQuery = SeminarSubmission::where('status', SeminarSubmission::STATUS_SUBMITTED)
            ->whereIn('mahasiswa_ta_id', (clone $involved)
                ->whereNotIn('status_ta', [MahasiswaTa::STATUS_PENDING_APPROVAL, MahasiswaTa::STATUS_DITOLAK])
                ->pluck('id'))
            ->whereBetween('tanggal', [$today, now()->addDays(30)->toDateString()])
            ->where(fn ($q) => $q->where('tanggal', '>', $today)
                ->orWhereNull('waktu')
                ->orWhere('waktu', '>=', now()->format('H:i')));
        $agendaCount = (clone $agendaQuery)->count();
        $agenda = $agendaQuery
            ->with(['mahasiswaTa.mahasiswa.universities'])
            ->orderBy('tanggal')
            ->orderBy('waktu')
            ->limit(4)
            ->get();

        // ---- Dosen baru: checklist C1–C3 sampai ada program/permintaan pertama ----
        $onboarding = null;
        if ($inbox->total() === 0 && ! (clone $involved)->exists()) {
            $affiliation = $user->primaryUniversity();
            $affiliationDone = $user->hasCompleteAffiliation();
            $hasSchedule = filled($user->jadwal_bimbingan_url);
            $onboarding = [
                ['topic' => 'c1', 'label' => 'Lengkapi afiliasi institusi', 'done' => $affiliationDone,
                    'detail' => $affiliationDone ? 'Afiliasi: '.$affiliation->name : 'Afiliasi belum lengkap sampai program studi',
                    'action' => 'Lihat afiliasi', 'url' => route('profile.affiliation')],
                ['topic' => 'c2', 'label' => 'Lengkapi profil & tautan jadwal bimbingan', 'done' => $hasSchedule,
                    'detail' => $hasSchedule ? 'Tautan jadwal bimbingan sudah diisi' : 'Tautan jadwal bimbingan belum diisi',
                    'action' => 'Isi profil', 'url' => route('profile.index')],
                ['topic' => 'c3', 'label' => 'Terima mahasiswa pertama', 'done' => false,
                    'detail' => 'Mahasiswa memilih Anda lewat Pilih Dosen; permintaannya muncul di Persetujuan. Anda juga bisa menambah mahasiswa manual lewat email.',
                    'action' => 'Buka Persetujuan', 'url' => route('approval.index')],
            ];
        }

        return view('dashboard.dosen', [
            'inbox' => $inbox->visible(),
            'inboxCounts' => $inbox->counts(),
            'inboxTotal' => $inbox->total(),
            'inboxHidden' => $inbox->hidden(),
            'roster' => $roster,
            'agenda' => $agenda,
            'agendaCount' => $agendaCount,
            'onboarding' => $onboarding,
        ]);
    }

    /**
     * List mahasiswa bimbingan dosen (filter status).
     */
    /**
     * Detail program mahasiswa (tautan "Detail KP/TA" di dashboard): ritme bimbingan, tim,
     * hasil seminar/sidang, pencapaian, periode, statistik ringkas, dan tautan rekap.
     */
    public function detail(Request $request, MahasiswaTa $mahasiswaTa): View
    {
        $user = $request->user();
        abort_unless($user->isMahasiswa() && $mahasiswaTa->isMember($user), 403);

        $ta = $mahasiswaTa->load(['pembimbing1', 'pembimbing2', 'penguji1', 'penguji2', 'members']);
        $entries = $ta->entries()->latest()->get();
        if ($entries->isNotEmpty()) {
            $entries->take(8)->load(['comments' => fn ($q) => $q->visibleTo($user)]);
        }
        $approved = $entries->where('jenis', LogbookEntry::JENIS_LOGBOOK)->where('status', LogbookEntry::STATUS_APPROVED)->count();
        $target = max(1, (int) ($ta->target_sesi ?: 7));
        $stats = $this->dashboardService->buildStats($ta, $entries);
        $regularity = $ta->regularity_status;
        $regularityTooltip = $ta->regularity_tooltip;
        [$ritmeLabel, $ritmeBadge] = match (true) {
            $ta->regularity_tooltip === 'Belum pernah bimbingan' => ['Belum mulai', 'badge-neutral'],
            $regularity === 'green' => ['Teratur', 'badge-success'],
            $regularity === 'yellow' => ['Mulai jarang', 'badge-pending'],
            default => ['Lama tidak bimbingan', 'badge-danger'],
        };
        $unlockedCodes = $ta->isTa() ? $user->achievements()->pluck('code')->map(fn ($c) => (string) $c) : collect();
        $achievementDefs = $ta->isTa() ? collect(\App\Models\Achievement::definitions()) : collect();
        $sidangs = $ta->isKp() ? collect() : $ta->sidangs()->orderByDesc('tanggal')->get();
        $logbookHarian = $ta->isKp() ? $ta->logbookHarian()->orderByDesc('tanggal')->limit(3)->get() : collect();
        $canChat = $ta->status_ta === MahasiswaTa::STATUS_AKTIF && (int) $ta->user_id === (int) $user->id;

        return view('dashboard.mahasiswa-detail', compact(
            'ta', 'approved', 'target', 'stats', 'ritmeLabel', 'ritmeBadge', 'regularityTooltip',
            'unlockedCodes', 'achievementDefs', 'sidangs', 'logbookHarian', 'canChat'
        ));
    }

    public function dosenMahasiswaList(Request $request): View
    {
        $user = $request->user();
        $status = $request->query('status', 'all');

        $query = MahasiswaTa::bimbinganOleh($user)
            ->with(['mahasiswa', 'pembimbing1', 'pembimbing2'])
            ->when(in_array($status, [MahasiswaTa::STATUS_AKTIF, MahasiswaTa::STATUS_TAMAT]), function ($q) use ($status) {
                $q->where('status_ta', $status);
            });

        // Urutkan berdasarkan urgensi: merah (butuh perhatian) di atas, lalu kuning, lalu hijau.
        $priority = ['red' => 0, 'yellow' => 1, 'green' => 2];

        $list = $query->latest()->get()
            ->map(function ($ta) {
                $regularity = \App\Support\DosenRoster::regularityFor($ta);

                return [
                    'ta' => $ta,
                    'regularity' => $regularity['status'],
                    'tooltip' => \App\Support\DosenRoster::regularityTooltip($regularity),
                ];
            })
            ->sortBy(fn ($item) => $priority[$item['regularity']] ?? 3)
            ->values();

        return view('dashboard.dosen-mahasiswa-list', compact('list', 'status', 'user'));
    }

    /** Workspace mahasiswa dosen: satu baris per program TA/KP, dengan semua peran terkait. */
    public function mahasiswaSaya(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->isDosen(), 403, 'Halaman ini khusus dosen.');

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'program' => ['nullable', 'in:'.implode(',', MahasiswaTa::JENISES)],
            'fase' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:'.implode(',', MahasiswaTa::STATUS_TA)],
            'peran' => ['nullable', 'in:pembimbing,penguji'],
            'tab' => ['nullable', 'in:semua,pembimbing,penguji'],
            'view' => ['nullable', 'in:daftar,fase'],
        ]);
        $filters['search'] = trim($filters['search'] ?? '');
        $filters['tab'] = $filters['tab'] ?? 'semua';
        $filters['view'] = $filters['view'] ?? 'daftar';

        $base = MahasiswaTa::query()
            ->where(fn ($q) => $q->where('pembimbing_1_id', $user->id)
                ->orWhere('pembimbing_2_id', $user->id)
                ->orWhere('penguji_1_id', $user->id)
                ->orWhere('penguji_2_id', $user->id));
        $supervised = fn ($q) => $q->where('pembimbing_1_id', $user->id)->orWhere('pembimbing_2_id', $user->id);
        $examined = fn ($q) => $q->where('penguji_1_id', $user->id)->orWhere('penguji_2_id', $user->id);

        $metrics = [
            'total' => (clone $base)->count(),
            'pembimbing' => (clone $base)->where($supervised)->count(),
            'penguji' => (clone $base)->where($examined)->count(),
            'aktif' => (clone $base)->where('status_ta', MahasiswaTa::STATUS_AKTIF)->count(),
            'nonaktif' => (clone $base)->where('status_ta', MahasiswaTa::STATUS_NONAKTIF)->count(),
        ];

        $programs = (clone $base)->distinct()->pluck('jenis')->all();
        $statuses = (clone $base)->distinct()->pluck('status_ta')->all();
        $phases = (clone $base)->select('jenis', 'fase')->distinct()->get();
        $phaseOptions = [];
        foreach (MahasiswaTa::JENISES as $jenis) {
            $definitions = $jenis === MahasiswaTa::JENIS_KP ? MahasiswaTa::FASES_KP : MahasiswaTa::FASES;
            foreach ($definitions as $key => $label) {
                if ($phases->contains(fn ($phase) => $phase->jenis === $jenis && $phase->fase === $key)) {
                    $phaseOptions[$jenis.':'.$key] = strtoupper($jenis).' · '.$label;
                }
            }
        }

        if (! empty($filters['fase']) && ! isset($phaseOptions[$filters['fase']])) {
            abort(422, 'Fase tidak tersedia untuk mahasiswa Anda.');
        }

        $query = clone $base;
        if ($filters['search'] !== '') {
            $query->whereHas('mahasiswa', fn ($q) => $q->where('name', 'like', '%'.$filters['search'].'%')
                ->orWhere('nim', 'like', '%'.$filters['search'].'%'));
        }
        if (! empty($filters['program'])) {
            $query->where('jenis', $filters['program']);
        }
        if (! empty($filters['fase']) && isset($phaseOptions[$filters['fase']])) {
            [$jenis, $fase] = explode(':', $filters['fase'], 2);
            $query->where('jenis', $jenis)->where('fase', $fase);
        }
        if (! empty($filters['status'])) {
            $query->where('status_ta', $filters['status']);
        }
        if ($filters['tab'] === 'pembimbing' || ($filters['peran'] ?? null) === 'pembimbing') {
            $query->where($supervised);
        }
        if ($filters['tab'] === 'penguji' || ($filters['peran'] ?? null) === 'penguji') {
            $query->where($examined);
        }

        // Distribution is over all matching programs, not only the current page.
        $distribution = (clone $query)->select('jenis', 'fase')
            ->selectRaw('COUNT(*) as total')->groupBy('jenis', 'fase')->get()
            ->keyBy(fn ($row) => $row->jenis.':'.$row->fase);
        // NamingService resolves labels via the student's university affiliation.
        $students = $query->with('mahasiswa.universities')->orderByDesc('id')->paginate(20)->withQueryString();
        $students->getCollection()->each(function ($ta) use ($user) {
            $ta->my_roles = collect([
                'Pembimbing 1' => $ta->pembimbing_1_id === $user->id,
                'Pembimbing 2' => $ta->pembimbing_2_id === $user->id,
                'Penguji 1' => $ta->penguji_1_id === $user->id,
                'Penguji 2' => $ta->penguji_2_id === $user->id,
            ])->filter()->keys()->all();
        });

        return view('dashboard.dosen-mahasiswa-saya', compact(
            'students', 'filters', 'metrics', 'programs', 'statuses', 'phaseOptions', 'distribution', 'user'
        ));
    }

    /**
     * Tutup (dismiss) card "Lanjut ke TA" di dashboard mahasiswa untuk sesi ini.
     * Link permanen tetap tersedia di halaman Profil.
     */
    public function dismissLanjutTa(Request $request): RedirectResponse
    {
        $request->session()->put('lanjut_ta_dismissed', true);

        return back();
    }

    /**
     * Riwayat menguji dosen.
     */
    public function dosenSidangList(Request $request): View
    {
        $user = $request->user();

        $sidangs = Sidang::where('penguji_id', $user->id)
            ->with(['mahasiswaTa.mahasiswa'])
            ->orderByDesc('tanggal')
            ->get();

        return view('dashboard.dosen-sidang-list', compact('sidangs', 'user'));
    }

    private function mahasiswaDashboard(User $user): View
    {
        // Program yang ditampilkan: default program aktif; bisa dipilih via ?program=kp|ta.
        $programs = $user->allPrograms()->with(['pembimbing1', 'pembimbing2', 'penguji1', 'penguji2', 'members'])->get();
        $activeProgram = $user->programAktif();

        $requested = request()->query('program');
        $program = $requested === 'kp' || $requested === 'ta'
            ? $programs->firstWhere('jenis', $requested)
            : null;

        $ta = $program ?: ($activeProgram ?: $programs->first());

        $entries = $ta
            ? $ta->entries()->latest()->get()
            : collect();
        // Hanya delapan entri terbaru yang dipakai oleh ringkasan aktivitas.
        if ($ta) {
            $entries->take(8)->load(['comments' => fn ($q) => $q->visibleTo($user)]);
        }

        $approved = $entries->where('jenis', LogbookEntry::JENIS_LOGBOOK)->where('status', LogbookEntry::STATUS_APPROVED)->count();
        $target = $ta?->target_sesi ?? 7;
        $progressPercent = $target > 0 ? (int) round($approved / $target * 100) : 0;

        // ---- Milestone fase ----
        $faseKeys = $ta && $ta->isKp() ? array_keys(MahasiswaTa::FASES_KP) : array_keys(MahasiswaTa::FASES);
        $faseIndex = $ta ? array_search($ta->fase, $faseKeys, true) : 0;
        if ($faseIndex === false) {
            $faseIndex = 0;
        }
        $faseLabels = $ta ? app(ProgramNamingService::class)->faseLabels($ta) : [];

        // ---- Achievement (unlocked + total) - hanya untuk TA ----
        $unlockedAchievements = $ta && $ta->isTa() ? $user->achievements()->get() : collect();
        $unlockedCodes = $unlockedAchievements->pluck('code')->map(fn ($c) => (string) $c);
        $totalAchievements = $ta && $ta->isTa() ? Achievement::count() : 0;

        // ---- Logbook harian (hanya KP) ----
        $logbookHarian = $ta && $ta->isKp()
            ? $ta->logbookHarian()->orderByDesc('tanggal')->limit(3)->get()
            : collect();

        // ---- Statistik & streak ----
        $stats = $this->dashboardService->buildStats($ta, $entries);

        // ---- Timeline aktivitas ----
        $timeline = $this->dashboardService->buildTimeline($ta, $entries, $user);

        // ---- Heatmap data (aktivitas per hari, 12 bulan) ----
        $heatmap = $this->dashboardService->buildHeatmap($ta, $entries);

        // ---- Health indicator (self-awareness) ----
        $regularity = $ta ? $ta->regularity_status : 'red';
        $regularityTooltip = $ta ? $ta->regularity_tooltip : 'Belum ada data';

        // ---- Pengumuman belum dibaca (banner) ----
        $unreadAnnouncements = $user->announcements()
            ->with('sender')
            ->wherePivotNull('read_at')
            ->orderByDesc('created_at')
            ->get();

        // ---- Ringkasan "Aksi Saya" untuk mahasiswa ----
        $draftCount = $entries->where('status', LogbookEntry::STATUS_DRAFT)
            // Draf jawaban revisi sudah diangkat di kartu "Langkah Berikutnya".
            ->where('jenis', '!=', LogbookEntry::JENIS_REVISI)
            ->count();
        $revisiCount = $entries->where('status', LogbookEntry::STATUS_REVISI)->count();
        // Gerbang lunak: satu aksi revisi paling relevan agar jalur benar
        // (Lanjutkan/Buat Revisi) selalu paling mudah dijangkau mahasiswa.
        $pendingRevisionAction = LogbookEntry::pendingRevisionActionFor($ta);
        // Badge/banner per-thread: satu utas = satu item yang bisa diklik.
        $pendingRevisionThreads = LogbookEntry::pendingRevisionThreadsFor($ta);
        $unresolvedActionItems = $ta
            ? ActionItem::whereHas('entry', fn ($q) => $q->where('mahasiswa_ta_id', $ta->id))
                ->where('is_done', false)
                ->count()
            : 0;

        // Informasi universitas untuk kartu dashboard mahasiswa.
        $university = $user->isMahasiswa()
            ? ($user->primaryUniversity() ?? $ta?->pembimbing1?->primaryUniversity())
            : $user->primaryUniversity();

        $nilai = $ta?->finalization?->nilai;

        // ---- Ringkasan hasil sidang/seminar (untuk dilihat mahasiswa sendiri) ----
        $sidangs = $ta
            ? $ta->sidangs()->orderByDesc('tanggal')->get()
            : collect();

        // ---- Agenda terdekat (jadwal seminar/sidang yang akan datang) ----
        $agendaTerdekat = $ta
            ? SeminarSubmission::where('mahasiswa_ta_id', $ta->id)
                ->where('status', SeminarSubmission::STATUS_SUBMITTED)
                ->where('tanggal', '>=', now()->toDateString())
                ->orderBy('tanggal')
                ->orderBy('waktu')
                ->limit(10)
                ->get()
            : collect();

        // ---- Submission untuk fase aktif (agar tombol "Kirim Bahan" muncul
        // lagi saat mahasiswa pindah ke milestone berikutnya) ----
        $seminarSubmission = $ta
            ? $ta->seminarSubmissions()
                ->where('jenis', SeminarSubmission::jenisFromFase($ta))
                ->latest()
                ->first()
            : null;
        // ---- Submission terbaru apa pun jenisnya: agar bahan berjenis
        // pilihan mahasiswa (yang mungkin beda dari fase) tetap terlihat
        // dan tidak tertutup tombol kirim.
        $seminarLatest = $ta
            ? $ta->seminarSubmissions()->latest()->first()
            : null;

        // ---- Status mahasiswa (aktif/verified) untuk banner ----
        $mahasiswaStatus = $user->registration_status;
        $pendingApproval = $ta && $ta->status_ta === MahasiswaTa::STATUS_PENDING_APPROVAL;
        // $ta bisa jatuh ke program yang sudah ditolak (allPrograms() tidak difilter status
        // saat programAktif() kosong) — tandai agar mahasiswa tetap diarahkan pilih dosen lagi.
        $rejectedProgram = $ta && $ta->status_ta === MahasiswaTa::STATUS_DITOLAK;

        // Profil dianggap belum lengkap jika NIM (identifier), WhatsApp, atau afiliasi
        // perguruan tinggi (sampai prodi) belum diisi mahasiswa.
        $profileIncomplete = blank($user->nim) || blank($user->whatsapp) || ! $user->primaryUniversity()?->pivot?->study_program_id;

        // ---- Satu langkah berikutnya untuk kartu utama dashboard ----
        $canCreate = $ta && in_array($ta->status_ta, [MahasiswaTa::STATUS_AKTIF, MahasiswaTa::STATUS_PENDING_APPROVAL], true);
        // 'verified' = pernah disetujui dosen; tetap boleh memilih dosen lagi bila program barunya ditolak.
        $selectDosen = in_array($mahasiswaStatus, ['active', 'verified'], true) && (! $profileIncomplete || $rejectedProgram) && (! $ta || $rejectedProgram);
        $missingDetail = $ta && $ta->status_ta === MahasiswaTa::STATUS_AKTIF && ($ta->isKp() ? blank($ta->tempat_kp) : blank($ta->judul_ta));
        // Milestone kirim bahan hanya untuk program aktif (program selesai/nonaktif tidak punya aksi).
        $seminarPhase = $ta && $ta->status_ta === MahasiswaTa::STATUS_AKTIF && ($ta->isKp() ? $ta->fase === 'seminar_kp' : in_array($ta->fase, ['proposal', 'seminar_hasil', 'sidang'], true));
        // Tahap penyelesaian (setelah bahan sidang dikirim): jalur menuju Selesai.
        $completion = $ta && $ta->inCompletionStage()
            ? \App\Support\TaCompletion::for($ta, $pendingRevisionAction)
            : null;
        $nextStep = MahasiswaNextStep::resolve(
            // Revisi hanya bisa dijawab saat program aktif/menunggu (sama dengan gerbang $canCreate).
            $ta, $profileIncomplete, $selectDosen, $canCreate && ! empty($pendingRevisionAction['url']), $missingDetail, $seminarPhase, $completion !== null,
        );

        // Dashboard KP + TA (Academic Minimal) untuk mahasiswa yang sudah punya program berjalan.
        // Tahap awal (profil, pilih dosen, menunggu persetujuan pertama) tetap memakai tampilan klasik.
        $hasProgram = $ta && ! $rejectedProgram;
        $useClassic = MahasiswaNextStep::isOnboarding($nextStep) || ! $hasProgram || $ta->status_ta === MahasiswaTa::STATUS_PENDING_APPROVAL;
        $overview = $useClassic ? null : DashboardOverview::build($user, $programs);

        return view($useClassic ? 'dashboard.mahasiswa-classic' : 'dashboard.mahasiswa', compact(
            'programs', 'activeProgram', 'ta', 'entries', 'approved', 'target', 'progressPercent',
            'faseKeys', 'faseIndex', 'faseLabels',
            'unlockedAchievements', 'unlockedCodes', 'totalAchievements',
            'logbookHarian',
            'stats', 'timeline', 'heatmap', 'regularity', 'regularityTooltip',
            'unreadAnnouncements',
            'draftCount', 'revisiCount', 'unresolvedActionItems', 'pendingRevisionAction', 'pendingRevisionThreads',
            'university', 'nilai', 'sidangs', 'agendaTerdekat', 'seminarSubmission', 'seminarLatest',
            'mahasiswaStatus', 'pendingApproval', 'rejectedProgram', 'profileIncomplete',
            'canCreate', 'selectDosen', 'missingDetail', 'seminarPhase', 'nextStep', 'completion', 'overview'
        ));
    }

    /**
     * Agenda Seminar/Sidang (dosen): daftar submission bahan + jadwal untuk
     * semua mahasiswa yang dosen ini bimbing/puji, diurutkan dari jadwal
     * terdekat. Menyertakan semua jenis (termasuk Seminar KP).
     */
    public function dosenSeminarJadwal(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->isDosen(), 403);

        $taIds = MahasiswaTa::where(fn ($q) => $q->where('pembimbing_1_id', $user->id)
            ->orWhere('pembimbing_2_id', $user->id)
            ->orWhere('penguji_1_id', $user->id)
            ->orWhere('penguji_2_id', $user->id))
            ->pluck('id');

        $tab = $request->query('tab', 'upcoming');
        $jenis = $request->query('jenis');
        $q = trim((string) $request->query('q', ''));
        $peran = $request->query('peran'); // pembimbing|penguji

        $query = SeminarSubmission::whereIn('mahasiswa_ta_id', $taIds)
            ->with(['mahasiswaTa.mahasiswa']);

        if ($jenis && in_array($jenis, SeminarSubmission::JENISES, true)) {
            $query->where('jenis', $jenis);
        }

        if ($q !== '') {
            $query->whereHas('mahasiswaTa.mahasiswa', fn ($qq) => $qq->where('name', 'like', '%'.$q.'%'));
        }

        if ($peran === 'pembimbing') {
            $query->whereHas('mahasiswaTa', fn ($qq) => $qq->where(fn ($w) => $w->where('pembimbing_1_id', $user->id)->orWhere('pembimbing_2_id', $user->id)));
        } elseif ($peran === 'penguji') {
            $query->whereHas('mahasiswaTa', fn ($qq) => $qq->where(fn ($w) => $w->where('penguji_1_id', $user->id)->orWhere('penguji_2_id', $user->id)));
        } else {
            $peran = null;
        }

        $today = now()->toDateString();
        $nowTime = now()->format('H:i');
        if ($tab === 'past') {
            $query->where(fn ($q) => $q->where('tanggal', '<', $today)
                ->orWhere(fn ($q2) => $q2->where('tanggal', $today)->where('waktu', '<', $nowTime)));
            // Riwayat: terbaru dulu.
            $query->orderByDesc('tanggal')->orderByDesc('waktu');
        } else { // upcoming
            $query->where(fn ($q) => $q->where('tanggal', '>', $today)
                ->orWhere(fn ($q2) => $q2->where('tanggal', $today)->where('waktu', '>=', $nowTime)));
            // Akan datang: terdekat dulu.
            $query->orderBy('tanggal')->orderBy('waktu');
        }

        $submissions = $query->paginate(15)->withQueryString();

        // Status "dibaca" untuk dosen ini.
        $readIds = SeminarSubmissionRead::where('user_id', $user->id)
            ->whereIn('seminar_submission_id', $submissions->pluck('id'))
            ->pluck('seminar_submission_id')
            ->all();

        $unreadCount = SeminarSubmission::whereIn('mahasiswa_ta_id', $taIds)
            ->where('status', SeminarSubmission::STATUS_SUBMITTED)
            ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->id))
            ->count();

        return view('dashboard.dosen-seminar-jadwal', compact('submissions', 'readIds', 'unreadCount', 'tab', 'jenis', 'q', 'peran'));
    }
}
