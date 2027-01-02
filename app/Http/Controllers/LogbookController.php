<?php

namespace App\Http\Controllers;

use App\Events\EntryStatusChanged;
use App\Events\PdfCommentCreated;
use App\Http\Requests\StoreLogbookEntryRequest;
use App\Http\Requests\StoreRevisiRequest;
use App\Http\Requests\UpdateLogbookEntryRequest;
use App\Models\FeedbackTemplate;
use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\ReviewDraft;
use App\Models\User;
use App\Notifications\ActivityNotification;
use App\Services\AchievementService;
use App\Services\ArchiveLogbookReview;
use App\Services\Logbook\LogbookEvidenceService;
use App\Services\Logbook\PdfCommentPublicationService;
use App\Services\Logbook\OperationFingerprint;
use App\Services\Logbook\RevisionChain;
use App\Services\LogbookReviewTransition;
use App\Services\StorageUsageService;
use App\Support\Logbook\ViewerReturnTo;
use App\Support\ProgramContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use setasign\Fpdi\Fpdi;

class LogbookController extends Controller
{
    // ---------------------------------------------------------------- create

    public function create(Request $request): View
    {
        $ta = ProgramContext::resolve($request->user(), $request);
        abort_unless($ta, 403, 'Anda belum memiliki program aktif (TA/KP).');

        // Auto-fill: sesi berikutnya & topik sebelumnya.
        $lastEntry = $ta->entries()
            ->where('jenis', LogbookEntry::JENIS_LOGBOOK)
            ->orderByDesc('sesi_ke')
            ->first();

        $nextSesi = ($lastEntry?->sesi_ke ?? 0) + 1;
        $lastTopik = $lastEntry?->topik;
        $dosenOptions = $ta->dosenRecipientOptions();
        $defaultRecipientId = old('addressed_dosen_id', $ta->pembimbing_1_id ?: array_key_first($dosenOptions));

        // Daftar draf logbook program ini yang masih bisa dikelola
        // (isEditable: draf yang belum dikirim) untuk kartu Kelola Draf.
        $deletableEntries = $ta->entries()
            ->with('parentEntry')
            ->withExists('revisionChildren')
            ->where('jenis', LogbookEntry::JENIS_LOGBOOK)
            ->whereIn('status', [LogbookEntry::STATUS_DRAFT, LogbookEntry::STATUS_REVISION_IN_PROGRESS])
            ->latest('id')
            ->limit(50)
            ->get()
            ->filter(fn (LogbookEntry $e) => $e->isEditable())
            ->values();

        // Gerbang lunak: revisi yang masih menggantung + satu aksi lanjutan.
        // Dipakai banner + checkbox konfirmasi agar jawaban revisi tidak
        // dikirim diam-diam lewat sesi logbook baru.
        $pendingRevisions = LogbookEntry::pendingRevisionsFor($ta);
        $pendingRevisionAction = LogbookEntry::pendingRevisionActionFor($ta);
        $pendingRevisionThreads = LogbookEntry::pendingRevisionThreadsFor($ta);

        // Mode lanjutkan draf (?draft_id=): wizard memuat draf logbook yang
        // sudah ada. Draf harus milik user + editable.
        // Kembali dari viewer (?step=3&autopull=1): wizard langsung buka
        // langkah 3 dan menarik yang ditandai di PDF jadi ringkasan.
        $requestedStep = (int) $request->query('step', 0);
        $requestedStep = ($requestedStep >= 1 && $requestedStep <= 4) ? $requestedStep : 0;
        $autoPullOnLoad = $request->boolean('autopull');
        $draft = null;
        $draftId = $request->query('draft_id');
        if ($draftId) {
            $candidate = LogbookEntry::with('mahasiswaTa')->find($draftId);
            $ownsDraft = $candidate && $request->user()->allPrograms()->where('id', $candidate->mahasiswa_ta_id)->exists();
            abort_unless($candidate && $candidate->jenis === LogbookEntry::JENIS_LOGBOOK && $ownsDraft, 404);
            abort_unless($request->user()->can('update', $candidate), 403);
            $draft = $candidate;
            if ($draft->mahasiswaTa && $draft->mahasiswaTa->id !== $ta->id) {
                $ta = $draft->mahasiswaTa;
            }
        }

        // Resume cepat: draf logbook terakhir yang masih bisa diedit (bukan
        // yang sedang dibuka ?draft_id=) agar mahasiswa bisa melanjutkan
        // pekerjaan yang tersimpan sebelumnya dari header wizard.
        $resumeDraft = null;
        if (! $draft) {
            $candidate = $ta->entries()
                ->where('jenis', LogbookEntry::JENIS_LOGBOOK)
                ->where('status', LogbookEntry::STATUS_DRAFT)
                ->whereNull('submitted_at')
                ->latest('id')
                ->first();
            if ($candidate && $candidate->isEditable()) {
                $resumeDraft = $candidate;
            }
        }

        // Kalimat status gabungan aside (alur + simpan + kirim), bahasa
        // pengguna tanpa jargon infrastruktur.
        $workflowLabel = 'Draf';
        $combinedStatus = $draft
            ? (LogbookEntry::STATUS_LABELS[$draft->status] ?? 'Draf').' · tersimpan '.($draft->updated_at?->diffForHumans() ?? 'baru saja').' · belum dikirim'
            : ($resumeDraft
                ? 'Draf #'.$resumeDraft->id.' tersimpan '.($resumeDraft->updated_at?->diffForHumans() ?? 'baru saja').' · belum dikirim'
                : 'Belum ada simpanan — mulai mengisi');

        // Nilai awal form: draf yang dilanjutkan menang atas default baru.
        $defaultTanggal = old('tanggal_bimbingan', $draft?->tanggal_bimbingan?->format('Y-m-d') ?? now()->format('Y-m-d'));
        $defaultTopik = old('topik', $draft?->topik ?? $lastTopik);
        $defaultProgres = old('progres_kendala', $draft?->progres_kendala);
        $defaultRecipient = old('addressed_dosen_id', $draft?->dosen_id ?: $defaultRecipientId);
        $draftLampiran = $draft?->lampiran_path
            ? ['name' => $draft->lampiran_original_name ?: basename($draft->lampiran_path), 'url' => route('logbook.pdf', $draft)]
            : null;
        $draftBoot = $draft ? [
            'entry_id' => $draft->id,
            'viewer_url' => route('logbook.pdf-viewer', $draft),
            'pull_url' => route('logbook.annotations.pull', $draft),
            'file_name' => $draftLampiran['name'] ?? null,
            'has_file' => (bool) $draftLampiran,
        ] : null;
        $draftAnnotationPages = $draft ? $draft->annotationPages($request->user()->id) : [];
        $workspace = $draft ? app(\App\Support\Logbook\StudentWorkspacePresenter::class)->configFor($draft, $request->user()) : null;

        return view('logbook.create', compact('ta', 'nextSesi', 'lastTopik', 'dosenOptions', 'defaultRecipientId', 'deletableEntries', 'pendingRevisions', 'pendingRevisionAction', 'pendingRevisionThreads', 'draft', 'defaultTanggal', 'defaultTopik', 'defaultProgres', 'defaultRecipient', 'draftLampiran', 'draftBoot', 'draftAnnotationPages', 'requestedStep', 'autoPullOnLoad', 'resumeDraft', 'workflowLabel', 'combinedStatus', 'workspace'));
    }

    public function createRevisi(Request $request): View
    {
        $ta = ProgramContext::resolve($request->user(), $request);
        abort_unless($ta, 403, 'Anda belum memiliki program aktif (TA/KP).');

        // Mode lanjutkan draf (?draft_id=): wizard memuat draf revisi yang
        // sudah ada (satu pintu editor). Draf harus milik user + editable.
        // Kembali dari viewer (?step=3&autopull=1): wizard langsung buka
        // langkah 3 dan menarik yang ditandai di PDF jadi isian form.
        $requestedStep = (int) $request->query('step', 0);
        $requestedStep = ($requestedStep >= 1 && $requestedStep <= 4) ? $requestedStep : 0;
        $autoPullOnLoad = $request->boolean('autopull');
        $draft = null;
        $draftId = $request->query('draft_id');
        if ($draftId) {
            $candidate = LogbookEntry::with([
                'mahasiswaTa',
                'comments' => fn ($q) => $q->visibleTo($request->user())->with('user'),
            ])->find($draftId);
            $ownsDraft = $candidate && $request->user()->allPrograms()->where('id', $candidate->mahasiswa_ta_id)->exists();
            abort_unless($candidate && $candidate->jenis === LogbookEntry::JENIS_REVISI && $ownsDraft, 404);
            abort_unless($request->user()->can('update', $candidate), 403);
            $draft = $candidate;
            if ($draft->mahasiswaTa && $draft->mahasiswaTa->id !== $ta->id) {
                $ta = $draft->mahasiswaTa;
            }
        }

        // Bila parent entry diberikan, program mengikuti parent agar tautan
        // dari feedback/detail logbook selalu mengarah ke program yang benar
        // meskipun query ?program= tidak dibawa.
        $selectedParentId = $draft?->parent_entry_id ?: $request->query('parent_entry_id');
        if ($selectedParentId) {
            $parent = LogbookEntry::with('mahasiswaTa')->find($selectedParentId);
            if ($parent && $parent->mahasiswaTa && $parent->mahasiswaTa->id !== $ta->id) {
                $ownsProgram = $request->user()->allPrograms()->where('id', $parent->mahasiswa_ta_id)->exists();
                if ($ownsProgram) {
                    $ta = $parent->mahasiswaTa;
                }
            }
        }

        // Mahasiswa dapat membuat entri revisi tanpa harus ada logbook dulu.
        // Daftar parent (entri berstatus revisi / revisi sedang dikerjakan)
        // tetap tersedia untuk dipilih.
        $parents = $ta->entries()
            ->whereIn('status', [LogbookEntry::STATUS_REVISI, LogbookEntry::STATUS_REVISION_IN_PROGRESS])
            ->whereDoesntHave('revisionChildren')
            ->with([
                'comments' => fn ($q) => $q->visibleTo($request->user())->with('user'),
                'parentEntry',
            ])
            ->latest('reviewed_at')
            ->get();

        // Induk milik draf yang dilanjutkan ikut ditampilkan (terkunci untuk
        // induk lain, tapi valid sebagai jawaban draf ini).
        if ($draft?->parentEntry && ! $parents->firstWhere('id', $draft->parentEntry->id)) {
            $draft->parentEntry->loadMissing('parentEntry');
            $draft->parentEntry->load([
                'comments' => fn ($q) => $q->visibleTo($request->user())->with('user'),
            ]);
            $parents->push($draft->parentEntry);
        }

        // Draf yang sedang dibuka tidak boleh menjadi induk bagi dirinya sendiri.
        if ($draft) {
            $parents = $parents->reject(fn ($p) => $p->id === $draft->id)->values();
        }


        $selectedParent = $selectedParentId
            ? $parents->firstWhere('id', $selectedParentId)
            : null;

        $parentComments = collect();
        $parentRequests = [];
        if ($selectedParent) {
            $parentComments = $selectedParent->comments()
                ->visibleTo($request->user())
                ->where('resolution_status', '!=', PdfComment::STATUS_RESOLVED)
                ->get();
            // Permintaan yang sudah terbit untuk induk ini, dengan aturan
            // proyeksi yang sama dengan viewer PDF mahasiswa. Ini hanya
            // konteks baca; penilaian draf/internal tidak ikut.
            $parentRequests = app(\App\Support\Logbook\StudentPdfViewerPresenter::class)
                ->configFor($selectedParent, $request->user())['requests'] ?? [];
        }

        // Pilihan penerima revisi: pembimbing 1/2 ATAU dosen penguji 1/2.
        // Default: penerima draf (mode lanjutkan), penerima entri induk
        // (bila ada), selain itu pembimbing 1.
        $dosenOptions = $ta->dosenRecipientOptions();
        $defaultRecipientId = old('addressed_dosen_id')
            ?: ($draft?->dosen_id ?: ($selectedParent?->dosen_id ?: $ta->pembimbing_1_id));

        if ($defaultRecipientId && ! isset($dosenOptions[(int) $defaultRecipientId])) {
            // Dosen default sudah tidak lagi terkait program (mis. penguji diganti).
            $defaultRecipientId = $ta->pembimbing_1_id ?: array_key_first($dosenOptions);
        }

        // Draf aktif yang menghalangi (untuk kotak aksi "Lanjutkan draf"):
        // dari submit yang baru ditolak, atau dari pilihan induk yang sudah
        // terkunci (tab basi / query parent_entry_id langsung).
        $activeRevision = null;
        $flashed = session('active_revision');
        if (is_array($flashed) && ! empty($flashed['id'])) {
            $child = $ta->entries()->whereKey($flashed['id'])->first();
            if ($child && $child->parent_entry_id && in_array($child->status, [LogbookEntry::STATUS_DRAFT, LogbookEntry::STATUS_SUBMITTED, LogbookEntry::STATUS_REVISI, LogbookEntry::STATUS_REVISION_IN_PROGRESS], true)) {
                $activeRevision = $this->activeRevisionPayload($child);
            }
        }
        if (! $activeRevision) {
            $attemptedParentId = $request->old('parent_entry_id', $selectedParentId);
            if ($attemptedParentId && ! $parents->firstWhere('id', (int) $attemptedParentId)) {
                $blockedParent = $ta->entries()->whereKey($attemptedParentId)->first();
                if ($blockedParent && ($child = $this->activeRevisionChild($blockedParent))) {
                    $activeRevision = $this->activeRevisionPayload($child);
                }
            }
        }

        // Nilai awal form: draf yang dilanjutkan menang atas default baru.
        $defaultTanggal = old('tanggal_pengiriman', $draft?->tanggal_pengiriman?->format('Y-m-d') ?? now()->format('Y-m-d'));
        $defaultPesan = old('progres_kendala', $draft?->progres_kendala);
        $draftLampiran = $draft?->lampiran_path
            ? ['name' => $draft->lampiran_original_name ?: basename($draft->lampiran_path), 'url' => route('logbook.pdf', $draft)]
            : null;
        $draftBoot = $draft ? [
            'entry_id' => $draft->id,
            'viewer_url' => route('logbook.pdf-viewer', $draft),
            'pull_url' => route('logbook.annotations.pull', $draft),
            'file_name' => $draftLampiran['name'] ?? null,
            'has_file' => (bool) $draftLampiran,
        ] : null;
        $draftAnnotationPages = $draft ? $draft->annotationPages($request->user()->id) : [];
        $workspace = $draft ? app(\App\Support\Logbook\StudentWorkspacePresenter::class)->configFor($draft, $request->user()) : null;

        // Wizard hanya punya target bila ada draf lanjutan, induk yang bisa
        // dijawab, atau konflik aktif. Tanpa ketiganya, blade menampilkan
        // kartu kosong ("tidak ada yang perlu direvisi"), bukan wizard buntu.
        $hasRevisionTarget = (bool) ($draft || $parents->isNotEmpty() || $activeRevision);

        // Resume cepat: draf revisi terakhir yang masih bisa diedit (bukan
        // yang sedang dibuka ?draft_id=, bukan saat kotak "induk terkunci"
        // sudah menawarkan Lanjutkan draf #id) agar tidak dobel.
        $resumeDraft = null;
        if (! $draft && ! $activeRevision) {
            $candidate = $ta->entries()
                ->where('jenis', LogbookEntry::JENIS_REVISI)
                ->where('status', LogbookEntry::STATUS_REVISION_IN_PROGRESS)
                ->whereNull('submitted_at')
                ->latest('id')
                ->first();
            if ($candidate && $candidate->isEditable()) {
                $resumeDraft = $candidate;
            }
        }

        // Kalimat status gabungan aside (alur + simpan + kirim), bahasa
        // pengguna tanpa jargon infrastruktur.
        $workflowLabel = 'Revisi Sedang Dikerjakan';
        $combinedStatus = $draft
            ? (LogbookEntry::STATUS_LABELS[$draft->status] ?? 'Revisi Sedang Dikerjakan').' · tersimpan '.($draft->updated_at?->diffForHumans() ?? 'baru saja').' · belum dikirim'
            : ($resumeDraft
                ? 'Draf #'.$resumeDraft->id.' tersimpan '.($resumeDraft->updated_at?->diffForHumans() ?? 'baru saja').' · belum dikirim'
                : 'Belum ada simpanan — mulai mengisi');

        // Daftar draf revisi program ini untuk kartu Kelola Draf.
        $deletableEntries = $ta->entries()
            ->with('parentEntry')
            ->withExists('revisionChildren')
            ->where('jenis', LogbookEntry::JENIS_REVISI)
            ->whereIn('status', [LogbookEntry::STATUS_DRAFT, LogbookEntry::STATUS_REVISION_IN_PROGRESS])
            ->latest('id')
            ->limit(50)
            ->get()
            ->filter(fn (LogbookEntry $e) => $e->isEditable())
            ->values();

        return view('logbook.create-revisi', compact(
            'ta', 'parents', 'selectedParentId', 'selectedParent', 'parentComments', 'parentRequests', 'dosenOptions', 'defaultRecipientId', 'activeRevision',
            'draft', 'defaultTanggal', 'defaultPesan', 'draftLampiran', 'draftBoot', 'draftAnnotationPages', 'requestedStep', 'autoPullOnLoad',
            'hasRevisionTarget', 'resumeDraft', 'deletableEntries', 'workflowLabel', 'combinedStatus', 'workspace'
        ));
    }

    /**
     * Simpan satu file lampiran ke draf (dipakai store/storeRevisiDraft/
     * storeLogbookDraft) dengan kunci kuota target pembebanan.
     */
    private function storeDraftLampiran(MahasiswaTa $ta, LogbookEntry $entry, $file): void
    {
        $dosen = $ta->storageChargeTarget();
        $storeLampiran = function () use ($file, $entry) {
            $entry->update([
                'lampiran_path' => $this->storeUniqueFile($file, 'lampiran', $entry->id),
                'lampiran_original_name' => $file->getClientOriginalName(),
                'lampiran_size' => $file->getSize(),
            ]);
        };

        if ($dosen) {
            app(StorageUsageService::class)->withUploadLock($dosen, $file->getSize(), $storeLampiran);
        } else {
            $storeLampiran();
        }
    }

    // ---------------------------------------------------------------- index

    public function index(Request $request): View
    {
        $user = $request->user();
        $request->validate([
            'status' => ['nullable', 'string', 'in:'.implode(',', LogbookEntry::STATUSES)],
            'jenis' => ['nullable', 'in:logbook,revisi'],
            'keyword' => ['nullable', 'string', 'max:200'],
            'mahasiswa_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'per_page' => ['nullable', 'in:20,50,100'],
        ]);
        $filters = $request->only(['status', 'jenis', 'date_from', 'date_to', 'keyword', 'mahasiswa_id', 'per_page']);

        if ($user->isMahasiswa()) {
            $ta = ProgramContext::resolve($user, $request);
            $query = $ta
                ? $ta->entries()->with(['comments' => fn ($q) => $q->visibleTo($user)])
                : LogbookEntry::query()->whereRaw('1 = 0');
        } elseif ($user->isDosen()) {
            // Semua entry dari TA yang dibimbing dosen ini.
            // TA di mana dosen adalah pembimbing ATAU penguji.
            $taIds = MahasiswaTa::where('pembimbing_1_id', $user->id)
                ->orWhere('pembimbing_2_id', $user->id)
                ->orWhere('penguji_1_id', $user->id)
                ->orWhere('penguji_2_id', $user->id)
                ->pluck('id');

            // TA dari dosen lain yang punya hubungan langsung (grup/TA bersama).
            $relatedDosenIds = $user->relatedDosenIds();
            $relatedTaIds = MahasiswaTa::where(function ($q) use ($relatedDosenIds) {
                $q->whereIn('pembimbing_1_id', $relatedDosenIds)
                    ->orWhereIn('pembimbing_2_id', $relatedDosenIds)
                    ->orWhereIn('penguji_1_id', $relatedDosenIds)
                    ->orWhereIn('penguji_2_id', $relatedDosenIds);
            })->pluck('id');

            $query = LogbookEntry::where(fn ($q) => $q->whereIn('mahasiswa_ta_id', $taIds)
                ->orWhereIn('mahasiswa_ta_id', $relatedTaIds)
                ->orWhere('dosen_id', $user->id))
                ->excludeUnsentDrafts()
                ->with(['mahasiswaTa.mahasiswa', 'dosen']);
        } else {
            $query = LogbookEntry::with(['mahasiswaTa.mahasiswa']);
        }

        // All aggregates and student options inherit the same visibility scope.
        $summary = (clone $query)->reorder()->selectRaw(
            'COUNT(*) as total, SUM(CASE WHEN jenis = ? THEN 1 ELSE 0 END) as logbook, '
            .'SUM(CASE WHEN jenis = ? THEN 1 ELSE 0 END) as revisi, '
            .'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending, '
            .'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as revision_requested',
            [LogbookEntry::JENIS_LOGBOOK, LogbookEntry::JENIS_REVISI, LogbookEntry::STATUS_SUBMITTED, LogbookEntry::STATUS_REVISI]
        )->toBase()->first();
        $students = User::query()->whereIn('id', MahasiswaTa::query()
            ->select('user_id')->whereIn('id', (clone $query)->select('mahasiswa_ta_id')->toBase()))
            ->orderBy('name')->get(['id', 'name', 'nim']);

        // Filter tanggal memakai tanggal tampil: tanggal_bimbingan untuk
        // logbook, tanggal_pengiriman untuk revisi (revisi punya
        // tanggal_bimbingan NULL sehingga filter kolom tunggal menyembunyikannya).
        $query->when($request->filled('status'), fn ($q) => $q->status($request->query('status')))
            ->when($request->filled('jenis'), fn ($q) => $q->jenis($request->query('jenis')))
            ->when($request->filled('mahasiswa_id'), fn ($q) => $q->whereHas('mahasiswaTa', fn ($ta) => $ta->where('user_id', $request->query('mahasiswa_id'))))
            ->when($request->filled('date_from'), function ($q) use ($request) {
                $from = $request->query('date_from');
                $q->where(function ($qq) use ($from) {
                    $qq->whereDate('tanggal_bimbingan', '>=', $from)
                        ->orWhereDate('tanggal_pengiriman', '>=', $from);
                });
            })
            ->when($request->filled('date_to'), function ($q) use ($request) {
                $to = $request->query('date_to');
                $q->where(function ($qq) use ($to) {
                    $qq->whereDate('tanggal_bimbingan', '<=', $to)
                        ->orWhereDate('tanggal_pengiriman', '<=', $to);
                });
            })
            ->when($request->filled('keyword'), function ($q) use ($request) {
                $kw = $request->query('keyword');
                $q->where(function ($qq) use ($kw) {
                    $qq->where('topik', 'like', "%{$kw}%")
                        ->orWhere('progres_kendala', 'like', "%{$kw}%")
                        ->orWhereHas('mahasiswaTa.mahasiswa', fn ($m) => $m->where(fn ($identity) => $identity
                            ->where('name', 'like', "%{$kw}%")->orWhere('nim', 'like', "%{$kw}%")));
                });
            });

        if (! $user->isMahasiswa()) {
            $query->select(['id', 'mahasiswa_ta_id', 'dosen_id', 'jenis', 'sesi_ke', 'topik', 'status',
                'tanggal_bimbingan', 'tanggal_pengiriman', 'submitted_at', 'created_at']);
        }
        $isDosenViewer = $user->isDosen() && ! $user->isAdmin();
        $entriesQuery = $query->with(['mahasiswaTa.mahasiswa.universities', 'dosen']);
        if ($isDosenViewer) {
            // Anak revisi yang masih draf tidak ikut dihitung untuk dosen.
            $entriesQuery->withExists(['revisionChildren' => fn ($q) => $q->excludeUnsentDrafts()]);
        } else {
            $entriesQuery->withExists('revisionChildren');
        }
        $entries = $entriesQuery
            ->latest()->orderByDesc('id')->paginate((int) $request->query('per_page', 20))->withQueryString();

        // Banner daftar mahasiswa: revisi pending + satu aksi lanjutan.
        $pendingRevisions = $user->isMahasiswa() ? LogbookEntry::pendingRevisionsFor($ta ?? null) : collect();
        $pendingRevisionAction = $user->isMahasiswa() ? LogbookEntry::pendingRevisionActionFor($ta ?? null) : null;
        $pendingRevisionThreads = $user->isMahasiswa() ? LogbookEntry::pendingRevisionThreadsFor($ta ?? null) : collect();

        return view('logbook.index', compact('entries', 'filters', 'summary', 'students', 'pendingRevisions', 'pendingRevisionAction', 'pendingRevisionThreads'));
    }

    // ---------------------------------------------------------------- feedback page

    /**
     * Halaman "Logbook Feedback": semua feedback dosen untuk mahasiswa ini.
     * Kolom: tanggal | topik | feedback | note (dapat diisi mahasiswa).
     */
    public function feedback(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->isMahasiswa(), 403);

        $ta = ProgramContext::resolve($user, $request);
        abort_unless($ta, 403, 'Anda belum memiliki program aktif (TA/KP).');

        // Muat seluruh entri program sekaligus (tanpa konten PDF — hanya path)
        // agar rantai parent -> revision dapat dibangun di memori tanpa N+1.
        $all = $ta->entries()
            ->with([
                'mahasiswaTa', 'dosen', 'actionItems', 'reviewRequests',
                'comments' => fn ($q) => $q->visibleTo($user)->with('user'),
            ])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $byId = $all->keyBy('id');
        $childrenMap = [];
        foreach ($all as $e) {
            if ($e->parent_entry_id) {
                $childrenMap[$e->parent_entry_id][] = $e;
            }
        }

        // Thread = seluruh rantai yang berakar pada ancestor teratas
        // (relasi parent_entry_id yang sudah ada — bukan tebakan).
        $rootOf = function (LogbookEntry $e) use ($byId): LogbookEntry {
            $seen = [];
            $cur = $e;
            while ($cur->parent_entry_id && isset($byId[$cur->parent_entry_id]) && ! isset($seen[$cur->id])) {
                $seen[$cur->id] = true;
                $cur = $byId[$cur->parent_entry_id];
            }

            return $cur;
        };

        $groups = [];
        foreach ($all as $e) {
            $groups[$rootOf($e)->id][] = $e;
        }

        $activeChildStatuses = [
            LogbookEntry::STATUS_DRAFT,
            LogbookEntry::STATUS_SUBMITTED,
            LogbookEntry::STATUS_REVISI,
            LogbookEntry::STATUS_REVISION_IN_PROGRESS,
        ];

        $hasFeedback = fn (LogbookEntry $e): bool => $e->feedbackText() !== '';

        $threads = [];
        foreach ($groups as $nodes) {
            $nodes = collect($nodes)
                ->sortBy(fn (LogbookEntry $e) => [($e->revision_round ?? 0), $e->created_at?->timestamp ?? 0, $e->id])
                ->values();

            // Halaman ini hanya menampilkan rantai yang punya umpan balik dosen.
            if (! $nodes->contains($hasFeedback)) {
                continue;
            }

            $isEditable = function (LogbookEntry $e) use ($childrenMap): bool {
                if (! empty($childrenMap[$e->id])) {
                    return false; // terkunci: sudah punya revisi anak
                }

                // Logika bd00cd2: draf ATAU revisi_in_progress yang belum
                // terkirim. Entri lama jenis=logbook dengan status itu tetap
                // bisa dilanjutkan; hanya draf dosen (isUnsentDraft) yang
                // disembunyikan dari dosen, bukan di sini.
                return $e->status === LogbookEntry::STATUS_DRAFT
                    || ($e->status === LogbookEntry::STATUS_REVISION_IN_PROGRESS && $e->submitted_at === null);
            };

            $canCreateRevision = function (LogbookEntry $e) use ($childrenMap, $activeChildStatuses): bool {
                if ($e->status !== LogbookEntry::STATUS_REVISI) {
                    return false;
                }
                foreach ($childrenMap[$e->id] ?? [] as $child) {
                    if (in_array($child->status, $activeChildStatuses, true)) {
                        return false;
                    }
                }

                return true;
            };

            $root = $nodes->first();
            $feedbacks = $nodes->filter($hasFeedback)->values();
            $revisions = $nodes->where('jenis', LogbookEntry::JENIS_REVISI)->values();

            // Aktivitas terakhir di seluruh rantai menentukan status & urutan thread.
            $latestEntry = $root;
            $latestAt = null;
            foreach ($nodes as $e) {
                foreach (['reviewed_at', 'submitted_at', 'created_at'] as $field) {
                    $t = $e->{$field};
                    // >= (bukan >): node diproses dari terlama ke terbaru,
                    // sehingga timestamp yang seri dimenangkan node terbaru.
                    if ($t && ($latestAt === null || ! $t->lt($latestAt))) {
                        $latestAt = $t;
                        $latestEntry = $e;
                    }
                }
            }

            // Satu aksi primer: draf yang bisa dilanjutkan > revisi baru >
            // menunggu dosen > selesai.
            $action = null;
            $actionInfo = null;
            $editable = $nodes->filter($isEditable)->last();
            if ($editable) {
                $action = ['label' => 'Lanjutkan Revisi', 'url' => route('logbook.edit', $editable)];
            } else {
                $revisionParent = $nodes->filter($canCreateRevision)->last();
                if ($revisionParent) {
                    $action = [
                        'label' => 'Buat Revisi',
                        'url' => route('logbook.create-revisi', [
                            'parent_entry_id' => $revisionParent->id,
                            'program' => $revisionParent->mahasiswaTa?->jenis,
                        ]),
                    ];
                } elseif (in_array($latestEntry->status, [LogbookEntry::STATUS_SUBMITTED, LogbookEntry::STATUS_REVISION_IN_PROGRESS], true)
                    && $latestEntry->submitted_at) {
                    $actionInfo = 'Menunggu review dosen';
                } elseif ($latestEntry->status === LogbookEntry::STATUS_APPROVED) {
                    $actionInfo = 'Selesai';
                }
            }

            $firstFeedback = $feedbacks->first();
            $reviewer = $firstFeedback?->dosen;

            $threads[] = [
                'key' => 'thread-'.$root->id,
                'root' => $root,
                'nodes' => $nodes,
                'title' => $root->topik ?: 'Rangkaian Revisi',
                'reviewerName' => $reviewer?->name,
                'reviewerRole' => $reviewer ? $ta->dosenRoleLabel($reviewer) : null,
                'firstFeedbackAt' => $firstFeedback?->reviewed_at,
                'feedbackCount' => $feedbacks->count(),
                'revisionCount' => $revisions->count(),
                'latestEntry' => $latestEntry,
                'latestAt' => $latestAt,
                'action' => $action,
                'actionInfo' => $actionInfo,
                'actionable' => $action !== null,
                'childrenMap' => $childrenMap,
            ];
        }

        $threads = collect($threads)
            ->sortByDesc(fn (array $t) => [$t['actionable'] ? 1 : 0, $t['latestAt']?->timestamp ?? 0])
            ->values();

        $summary = [
            'total' => $threads->count(),
            'menunggu' => $threads->where(fn (array $t) => $t['latestEntry']->status === LogbookEntry::STATUS_SUBMITTED)->count(),
            'diminta' => $threads->where(fn (array $t) => $t['latestEntry']->status === LogbookEntry::STATUS_REVISI)->count(),
            'selesai' => $threads->where(fn (array $t) => $t['latestEntry']->status === LogbookEntry::STATUS_APPROVED && ! $t['actionable'])->count(),
        ];

        return view('logbook.feedback', compact('threads', 'summary', 'ta'));
    }

    /**
     * Simpan catatan (note) mahasiswa untuk feedback dosen tertentu.
     * Pemilik TA dapat mengisi/mengubah note kapan saja (tidak terbatas
     * oleh status entri draft/revisi).
     */
    public function updateFeedbackNote(Request $request, LogbookEntry $logbook): RedirectResponse
    {
        $this->authorize('owner', $logbook);

        $validated = $request->validate([
            'feedback_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $logbook->update(['feedback_note' => $validated['feedback_note'] ?? null]);

        return back()->with('success', 'Catatan feedback berhasil disimpan.');
    }

    // ---------------------------------------------------------------- show

    public function show(Request $request, LogbookEntry $logbook): View
    {
        $this->authorize('view', $logbook);
        $isDosenViewer = $request->user()->isDosen() && ! $request->user()->isAdmin();

        $viewer = $request->user();
        $logbook->load([
            'mahasiswaTa.mahasiswa', 'mahasiswaTa.pembimbing1', 'mahasiswaTa.pembimbing2', 'dosen',
            'parentEntry.parentEntry', 'revisionChildren',
            'actionItems', 'reviewOpener',
        ]);
        $logbook->load(['comments' => fn ($q) => $q->visibleTo($viewer)->with('user')]);

        $visibleAncestors = $logbook->visibleAncestorChain($request->user());
        if ($logbook->parentEntry && (int) ($visibleAncestors[0]->id ?? 0) !== (int) $logbook->parentEntry->id) {
            $logbook->setRelation('parentEntry', null);
        }
        foreach ($visibleAncestors as $visibleAncestor) {
            $visibleAncestor->load(['comments' => fn ($q) => $q->visibleTo($viewer)->with('user')]);
        }

        if ($isDosenViewer) {
            $visibleChildren = $logbook->revisionChildren
                ->reject(fn (LogbookEntry $child) => $child->isUnsentDraft())
                ->values();
            $logbook->setRelation('revisionChildren', $visibleChildren);
            $logbook->setAttribute('revision_children_exists', $visibleChildren->isNotEmpty());
        }

        $draftPdf = $logbook->lampiran_path ? Storage::disk('local')->path($logbook->lampiran_path) : null;
        $catatanPdf = $logbook->catatan_perbaikan_path ? Storage::disk('local')->path($logbook->catatan_perbaikan_path) : null;

        // Fitur keputusan review (template + pakai-ulang) disamakan dengan quick-review.
        $templates = FeedbackTemplate::where('user_id', $request->user()->id)->get();
        $lastFeedback = LogbookEntry::where('mahasiswa_ta_id', $logbook->mahasiswa_ta_id)
            ->whereNotNull('feedback_dosen')
            ->excludeUnsentDrafts()
            ->orderByDesc('id')
            ->value('feedback_dosen');

        // Konteks untuk reviewer: bila program masih punya revisi pending di
        // thread lain, dosen diberi tahu agar tidak mereview duplikat —
        // arahkan mahasiswa menjawab lewat jalur revisi.
        $otherPendingRevisions = LogbookEntry::pendingRevisionsFor($logbook->mahasiswaTa)
            ->reject(fn (LogbookEntry $e) => $e->id === $logbook->id || $e->parent_entry_id === $logbook->id)
            ->reject(fn (LogbookEntry $e) => $isDosenViewer && $e->isUnsentDraft())
            ->values();

        // Draf keputusan milik reviewer saat ini untuk siklus aktif saja.
        $reviewDraft = ReviewDraft::where('logbook_entry_id', $logbook->id)
            ->where('user_id', $request->user()->id)
            ->where('cycle', app(\App\Services\Logbook\ReviewRoundService::class)->cycle($logbook))
            ->first();

        // Ruang kerja review baru hanya untuk reviewer sah entri submitted;
        // mahasiswa & non-reviewer tetap memakai halaman lama tanpa data reviewer.
        $reviewWorkspace = null;
        if ($request->user()->can('review', $logbook)) {
            $isViewerEntry = $request->attributes->get('logbook_viewer_entry') === true;
            $reviewWorkspace = app(\App\Support\Logbook\ReviewWorkspacePresenter::class)
                ->config($logbook, $request->user(), 'detail', [], $this->reviewWorkspaceOptions($request, $logbook, $isViewerEntry));
        }

        // Token keadaan review terkini hanya untuk reviewer/reopen yang sah;
        // mahasiswa dan non-reviewer tidak pernah menerimanya lewat view.
        $reviewToken = null;
        if ($request->user()->can('review', $logbook) || $request->user()->can('reopen', $logbook)) {
            $reviewToken = app(\App\Services\Logbook\ReviewRoundService::class)->token($logbook);
        }

        // Satu ringkasan domain untuk semua peran; angka tidak dihitung ulang
        // di tampilan dan data privat reviewer tidak ikut untuk non-reviewer.
        $projection = $reviewWorkspace['projection'] ?? app(\App\Services\Logbook\ReviewRoundService::class)
            ->projection($logbook, $request->user());
        $reviewSummary = $projection['summary'] ?? [];
        $reviewMatrix = $projection['review'] ?? null;
        $reviewIsReviewer = $request->user()->can('review', $logbook);

        $publication = app(PdfCommentPublicationService::class);
        if (! $publication->canSeeUnpublished($viewer, $logbook)) {
            $logbook->setAttribute('riwayat_perbaikan', $publication->rowsForViewer(
                $logbook->riwayat_perbaikan ?? [],
                $viewer,
                $logbook
            ));
        }

        // Permintaan terstruktur yang sudah terbit untuk pemilik entri saat
        // status revisi. Dipakai kartu "Permintaan perbaikan" di detail agar
        // mahasiswa membaca butir wajib sebelum membuka PDF. Berlaku juga untuk
        // entri revisi: permintaan bisa hanya berupa tanda di PDF, tanpa pesan.
        $studentRequests = [];
        if ($logbook->status === LogbookEntry::STATUS_REVISI
            && $viewer->isMahasiswa()
            && $logbook->mahasiswaTa?->isMember($viewer)) {
            $studentRequests = app(\App\Support\Logbook\StudentPdfViewerPresenter::class)
                ->ownRequests($logbook, $projection);
        }

        // Mahasiswa pemilik/anggota memakai susunan halaman sendiri.
        $studentDetail = $viewer->isMahasiswa() && $logbook->mahasiswaTa?->isMember($viewer)
            ? app(\App\Support\Logbook\StudentDetailPresenter::class)
                ->data($logbook, $viewer, $projection, $studentRequests, $otherPendingRevisions)
            : null;
        $lecturerDetail = $studentDetail === null
            ? app(\App\Support\Logbook\LecturerDetailPresenter::class)
                ->data($logbook, $viewer, $projection, [], $otherPendingRevisions)
            : null;

        return view('logbook.show', compact('logbook', 'draftPdf', 'catatanPdf', 'templates', 'lastFeedback', 'otherPendingRevisions', 'reviewDraft', 'reviewWorkspace', 'reviewSummary', 'reviewMatrix', 'reviewIsReviewer', 'reviewToken', 'studentDetail', 'lecturerDetail'));
    }

    // ---------------------------------------------------------------- edit

    public function edit(Request $request, LogbookEntry $logbook): RedirectResponse
    {
        $this->authorize('update', $logbook);

        // Satu pintu editor: kedua jenis draf dilanjutkan lewat wizard
        // (?draft_id=) agar layout & perilakunya sama.
        if ($logbook->jenis === LogbookEntry::JENIS_REVISI) {
            return redirect()->route('logbook.create-revisi', array_filter([
                'draft_id' => $logbook->id,
                'program' => $logbook->mahasiswaTa?->jenis,
            ]));
        }

        return redirect()->route('logbook.create', array_filter([
            'draft_id' => $logbook->id,
            'program' => $logbook->mahasiswaTa?->jenis,
        ]));
    }

    /**
     * Hapus catatan perbaikan (hanya status draft/revisi). File lama di-orphan.
     */
    public function removeCatatan(Request $request, LogbookEntry $logbook): RedirectResponse
    {
        $this->authorize('update', $logbook);

        if ($logbook->jenis === LogbookEntry::JENIS_REVISI) {
            return back()->with('error', 'Entri revisi wajib memiliki catatan perbaikan.');
        }

        $oldPath = $logbook->catatan_perbaikan_path;
        $logbook->update(['catatan_perbaikan_path' => null, 'catatan_original_name' => null, 'catatan_perbaikan_size' => null]);
        $resolvedCount = $this->resolveCommentsForType($logbook, PdfComment::FILE_TYPE_CATATAN);
        $this->logAttachmentChange($logbook, 'catatan_perbaikan_path', $oldPath, null, $resolvedCount);

        return back()->with('success', 'Catatan perbaikan dihapus.');
    }

    /**
     * Hapus entri logbook — hanya pemilik & hanya saat masih dapat diedit
     * (draf / revisi sedang dikerjakan). Komentar PDF & action items
     * terhapus otomatis (cascade), file dihapus dari penyimpanan lokal.
     */
    public function destroy(LogbookEntry $logbook): RedirectResponse
    {
        $this->authorize('delete', $logbook);
        abort_unless($logbook->isEditable(), 403, 'Hanya entri yang masih berupa draf yang dapat dihapus.');

        // Lepas relasi anak revisi agar FK tidak menghalangi penghapusan.
        $logbook->revisionChildren()->update(['parent_entry_id' => null]);

        // Hapus file dari penyimpanan lokal.
        foreach (['lampiran_path', 'catatan_perbaikan_path'] as $field) {
            if ($logbook->{$field}) {
                Storage::disk('local')->delete($logbook->{$field});
            }
        }

        $parent = $logbook->parentEntry;
        $logbook->delete();

        // Bila ini revisi aktif terakhir milik induk, kembalikan induk yatim
        // ke "revisi" agar tidak menggantung tanpa aksi (kasus entri #25).
        $this->restoreStrandedParent($parent);

        return redirect()->route('logbook.index')->with('success', 'Entri logbook berhasil dihapus.');
    }

    /**
     * Simpan balasan dosen untuk satu baris kartu Jawaban Mahasiswa
     * (riwayat_perbaikan). Hanya reviewer entri submitted; balasan kosong
     * menghapus balasan yang ada.
     */
    public function saveJawabanReply(Request $request, LogbookEntry $logbook): JsonResponse
    {
        $this->authorize('review', $logbook);

        $validated = $request->validate([
            'index' => ['required', 'integer', 'min:0'],
            'reply' => ['nullable', 'string', 'max:2000'],
            'resolve_source' => ['nullable', 'boolean'],
        ]);

        $rows = collect($logbook->riwayat_perbaikan ?? [])
            ->map(fn ($row) => is_array($row) ? $row : [])
            ->values()->all();
        abort_if(! array_key_exists($validated['index'], $rows), 404);

        // Spasi saja dianggap kosong (hindari bubble berlabel tanpa isi).
        $replyText = trim((string) ($validated['reply'] ?? ''));
        if ($replyText === '') {
            unset($rows[$validated['index']]['dosen_reply'], $rows[$validated['index']]['dosen_reply_at'],
                $rows[$validated['index']]['dosen_reply_ack'], $rows[$validated['index']]['dosen_reply_ack_at'],
                $rows[$validated['index']][PdfCommentPublicationService::DRAFT_REPLY_KEY]);
        } else {
            // Balasan baru menggugurkan tanda tindak lanjut yang lama.
            if (trim((string) ($rows[$validated['index']]['dosen_reply'] ?? '')) !== $replyText) {
                unset($rows[$validated['index']]['dosen_reply_ack'], $rows[$validated['index']]['dosen_reply_ack_at']);
            }
            $rows[$validated['index']]['dosen_reply'] = $replyText;
            $rows[$validated['index']]['dosen_reply_at'] = now()->toIso8601String();
            $rows[$validated['index']][PdfCommentPublicationService::DRAFT_REPLY_KEY] = true;
        }
        $logbook->update(['riwayat_perbaikan' => array_values($rows)]);
        $savedAt = $logbook->fresh()->updated_at?->toIso8601String();

        // PDF catatan perbaikan tersimpan harus memakai versi aman (tanpa draf).
        $freshForExport = $logbook->fresh();
        if (filled($freshForExport?->catatan_perbaikan_path) && ! empty($freshForExport->riwayat_perbaikan)) {
            $this->bestEffort(fn () => app(\App\Services\Logbook\CatatanPerbaikanExporter::class)->generate($freshForExport));
        }

        // Opsional: tandai anotasi sumber selesai (terverifikasi milik
        // entri ini / induknya, hanya reviewer yang lolos authorize di atas).
        $sourceResolved = false;
        if (! empty($validated['resolve_source'])) {
            $source = $this->findRowSourceComment($logbook, $rows[$validated['index']] ?? []);
            if ($source && $source->resolution_status !== PdfComment::STATUS_RESOLVED) {
                $source->setResolutionStatus(PdfComment::STATUS_RESOLVED);
                $source->save();
                $sourceResolved = true;
            }
        }

        return response()->json([
            'ok' => true,
            'saved_at' => $savedAt,
            'source_resolved' => $sourceResolved,
        ]);
    }

    /**
     * Cari anotasi SUMBER dosen untuk aksi verifikasi (tandai selesai).
     * Hanya ID tersimpan pada request/baris yang sah; tidak pernah mencocokkan
     * komentar berdasarkan kemiripan teks.
     */
    private function findRowSourceComment(LogbookEntry $logbook, array $row): ?PdfComment
    {
        $evidence = $this->lbEvidence();
        $request = null;
        if (! empty($row['review_request_id'])) {
            $request = \App\Models\LogbookReviewRequest::find((int) $row['review_request_id']);
            if ($request && ((int) $request->mahasiswa_ta_id !== (int) $logbook->mahasiswa_ta_id)) {
                $request = null;
            }
        }

        $commentId = ! empty($row['komentar_comment_id']) ? (int) $row['komentar_comment_id'] : null;
        if ($request && $request->source_comment_id) {
            if ($commentId !== null && $commentId !== (int) $request->source_comment_id) {
                return null;
            }
            $commentId = (int) $request->source_comment_id;
        }
        if (! $commentId) {
            return null;
        }

        $found = PdfComment::with('user')->find($commentId);
        if (! $found || ! $found->user?->isDosen()) {
            return null;
        }

        if ($request) {
            $sourceEntryId = $request->source_entry_id ? (int) $request->source_entry_id : (int) $request->logbook_entry_id;
            $sourceEntry = LogbookEntry::find($sourceEntryId);
            $commentVersion = $found->file_version === null ? 1 : (int) $found->file_version;
            $sourceVersion = (int) $request->source_file_version;
            if (! $sourceEntry
                || (int) $found->logbook_entry_id !== $sourceEntryId
                || $commentVersion !== $sourceVersion
                || $evidence->currentFileVersion($sourceEntry) !== $sourceVersion
                || ! app(\App\Policies\LogbookEntryPolicy::class)->view($found->user, $sourceEntry)) {
                return null;
            }

            return $found;
        }

        return $evidence->isSourceCommentValid($found, $logbook) ? $found : null;
    }

    /**
     * Tandai balasan dosen sudah ditindaklanjuti oleh pemilik program.
     * Menutup loop pertanyaan → tindak lanjut di kartu Jawaban.
     */
    public function ackJawabanReply(Request $request, LogbookEntry $logbook): JsonResponse
    {
        abort_unless($logbook->mahasiswaTa?->user_id === $request->user()->id, 403);

        $validated = $request->validate([
            'index' => ['required', 'integer', 'min:0'],
        ]);

        $rows = collect($logbook->riwayat_perbaikan ?? [])
            ->map(fn ($row) => is_array($row) ? $row : [])
            ->values()->all();
        abort_if(
            ! array_key_exists($validated['index'], $rows)
            || empty($rows[$validated['index']]['dosen_reply'])
            || ! empty($rows[$validated['index']][PdfCommentPublicationService::DRAFT_REPLY_KEY]),
            404
        );

        $rows[$validated['index']]['dosen_reply_ack'] = true;
        $rows[$validated['index']]['dosen_reply_ack_at'] = now()->toIso8601String();
        $logbook->update(['riwayat_perbaikan' => array_values($rows)]);

        $dosenId = $logbook->dosen_id;
        if ($dosenId && ! $logbook->isUnsentDraft()) {
            $this->bestEffort(fn () => \App\Models\User::find($dosenId)?->notify(new ActivityNotification(
                'Mahasiswa menindaklanjuti balasan Anda (baris '.($validated['index'] + 1).').',
                route('logbook.show', $logbook).'#jawaban-baris-'.$validated['index'],
                'Tindak Lanjut Balasan',
            )));
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Hapus massal entri logbook — hanya pemilik & hanya entri yang masih
     * dapat diedit (isEditable: draf / revisi sedang dikerjakan yang belum
     * dikirim). Entri yang tidak memenuhi syarat dilewati (tidak 403) agar
     * satu pilihan yang kedaluwarsa tidak menggagalkan seluruh aksi.
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'distinct', 'exists:logbook_entries,id'],
        ]);

        $entries = LogbookEntry::whereIn('id', $validated['ids'])
            ->with('mahasiswaTa')
            ->withExists('revisionChildren')
            ->get();

        $user = $request->user();
        $deleted = 0;
        $skipped = 0;
        $deletedIds = [];

        DB::transaction(function () use ($entries, $user, &$deleted, &$skipped, &$deletedIds) {
            $parentIds = [];
            foreach ($entries as $entry) {
                if (! $user->can('delete', $entry) || ! $entry->isEditable()) {
                    $skipped++;
                    continue;
                }

                // Lepas relasi anak revisi agar FK tidak menghalangi penghapusan.
                $entry->revisionChildren()->update(['parent_entry_id' => null]);

                // Hapus file dari penyimpanan lokal.
                foreach (['lampiran_path', 'catatan_perbaikan_path'] as $field) {
                    if ($entry->{$field}) {
                        Storage::disk('local')->delete($entry->{$field});
                    }
                }

                if ($entry->parent_entry_id) {
                    $parentIds[] = $entry->parent_entry_id;
                }
                $deletedIds[] = $entry->id;
                $entry->delete();
                $deleted++;
            }

            // Kembalikan induk yatim ke "revisi" (lihat destroy()).
            foreach (array_unique($parentIds) as $parentId) {
                $this->restoreStrandedParent(LogbookEntry::find($parentId));
            }
        });

        if ($deleted === 0) {
            return back()->with('error', 'Tidak ada entri yang dihapus. Hanya draf / revisi sedang dikerjakan yang bisa dihapus.');
        }

        $message = $deleted.' entri berhasil dihapus.';
        if ($skipped > 0) {
            $message .= ' '.$skipped.' entri dilewati (sudah tidak bisa dihapus).';
        }

        // Bila draf yang sedang dibuka ikut terhapus, jangan kembali ke URL
        // ?draft_id= yatim (404) — mulai wizard bersih dengan pesan yang jelas.
        $previous = (string) url()->previous();
        $prevPath = trim((string) parse_url($previous, PHP_URL_PATH), '/');
        if (in_array($prevPath, ['logbook/create', 'logbook/create-revisi'], true)) {
            parse_str((string) parse_url($previous, PHP_URL_QUERY), $prevQuery);
            $openDraftId = isset($prevQuery['draft_id']) ? (int) $prevQuery['draft_id'] : 0;
            if ($openDraftId && in_array($openDraftId, $deletedIds, true)) {
                unset($prevQuery['draft_id']);
                $message .= ' Draf yang sedang dibuka ikut terhapus — mulai baru.';
                $clean = '/'.$prevPath.($prevQuery ? '?'.http_build_query($prevQuery) : '');

                return redirect()->to($clean)->with('success', $message);
            }
        }

        return back()->with('success', $message);
    }

    /**
     * Anak revisi aktif terbaru milik induk (draf / menunggu review / diminta
     * revisi / sedang dikerjakan). Dipakai agar penolakan "revisi aktif" bisa
     * menunjuk draf mana yang dimaksud, bukan sekadar pesan umum.
     */
    private function activeRevisionChild(LogbookEntry $parent, ?int $exceptId = null): ?LogbookEntry
    {
        return $parent->revisionChildren()
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->whereIn('status', [LogbookEntry::STATUS_DRAFT, LogbookEntry::STATUS_SUBMITTED, LogbookEntry::STATUS_REVISI, LogbookEntry::STATUS_REVISION_IN_PROGRESS])
            ->latest('id')
            ->first();
    }

    /**
     * Payload draf aktif untuk kotak aksi di halaman create-revisi
     * (link "Lanjutkan draf" + info status/tanggal).
     */
    private function activeRevisionPayload(LogbookEntry $child): array
    {
        return [
            'id' => $child->id,
            'parent_id' => $child->parent_entry_id,
            'status' => $child->status,
            'status_label' => LogbookEntry::STATUS_LABELS[$child->status] ?? $child->status,
            'tanggal' => $child->tanggal_tampil?->translatedFormat('d M Y') ?? '—',
            'edit_url' => route('logbook.edit', $child),
            'editable' => $child->isEditable(),
        ];
    }

    /**
     * Pesan penolakan yang menyebut draf aktifnya (id + status) agar
     * mahasiswa tahu harus melanjutkan draf mana.
     */
    private function activeRevisionMessage(LogbookEntry $parent, ?LogbookEntry $activeChild = null): string
    {
        $activeChild ??= $this->activeRevisionChild($parent);

        if (! $activeChild) {
            return 'Entri induk sudah memiliki revisi aktif. Pilih entri induk lain.';
        }

        $label = LogbookEntry::STATUS_LABELS[$activeChild->status] ?? $activeChild->status;

        return 'Entri induk sudah memiliki revisi aktif (draf #'.$activeChild->id.', '.$label.'). Lanjutkan draf tersebut, bukan membuat baru.';
    }

    /**
     * Kembalikan induk yatim ke "Revisi Diminta" bila revisi aktif terakhirnya
     * dihapus: induk revision_in_progress tanpa anak aktif dan tidak editable
     * tidak bisa diapa-apakan (mati permanen). Tanpa suara (tanpa notifikasi).
     */
    private function restoreStrandedParent(?LogbookEntry $parent): void
    {
        $parent = $parent?->fresh();
        if (! $parent || $parent->status !== LogbookEntry::STATUS_REVISION_IN_PROGRESS) {
            return;
        }
        if ($parent->isEditable()) {
            return;
        }
        $hasActive = $parent->revisionChildren()
            ->whereIn('status', [LogbookEntry::STATUS_DRAFT, LogbookEntry::STATUS_SUBMITTED, LogbookEntry::STATUS_REVISI, LogbookEntry::STATUS_REVISION_IN_PROGRESS])
            ->exists();
        if (! $hasActive) {
            $parent->update(['status' => LogbookEntry::STATUS_REVISI]);
        }
    }

    /**
     * Simpan file ke path unik {dir}/{entry_id}/{uuid}.ext (anti tabrakan nama).
     */
    private function storeUniqueFile($file, string $dir, ?int $entryId): string
    {
        $ext = $file->getClientOriginalExtension() ?: 'pdf';
        $id = $entryId ?: uniqid('e', false);
        $name = $id.'/'.(string) Str::uuid().'.'.$ext;

        return $file->storeAs($dir.'/'.$id, basename($name), 'local');
    }

    /**
     * Generate PDF catatan perbaikan otomatis dari tabel riwayat_perbaikan.
     * PDF disimpan ke catatan_perbaikan_path (agar tampil di tab "Catatan"
     * PDF viewer & bisa diunduh). File lama di-orphan (tidak dihapus).
     */
    private function generateCatatanPerbaikanPdf(LogbookEntry $logbook): void
    {
        if (empty($logbook->riwayat_perbaikan)) {
            return;
        }

        app(\App\Services\Logbook\CatatanPerbaikanExporter::class)->generate($logbook);
    }

    /**
     * Auto-resolve semua komentar PDF untuk file_type tertentu.
     * Mengembalikan jumlah yang di-resolve.
     */
    private function resolveCommentsForType(LogbookEntry $logbook, string $fileType): int
    {
        $count = $logbook->comments()
            ->fileType($fileType)
            ->whereIn('resolution_status', [PdfComment::STATUS_OPEN, PdfComment::STATUS_ADDRESSED])
            ->update([
                'resolution_status' => PdfComment::STATUS_RESOLVED,
                'is_resolved' => true,
            ]);

        return (int) $count;
    }

    /**
     * Catat pergantian lampiran/catatan di audit channel.
     */
    private function logAttachmentChange(LogbookEntry $logbook, string $field, ?string $old, ?string $new, int $resolved): void
    {
        Log::channel('audit')->info('Attachment replaced', [
            'entry_id' => $logbook->id,
            'field' => $field,
            'old' => $old ? basename($old) : null,
            'new' => $new ? basename($new) : null,
            'by' => auth()->id(),
            'comments_auto_resolved' => $resolved,
            'waktu' => now()->toDateTimeString(),
        ]);
    }

    // ---------------------------------------------------------------- workflow

    /**
     * Halaman keputusan basi (entri sudah diputuskan sejawat selagi form
     * terbuka): kembalikan pesan ramah, bukan 403 mentah.
     */
    private function staleDecisionRedirect(Request $request, LogbookEntry $logbook): ?RedirectResponse
    {
        if ($logbook->status === LogbookEntry::STATUS_SUBMITTED) {
            return null;
        }

        return back()->with('error', 'Entri ini sudah diputuskan ('.$logbook->statusLabel().'). Keputusan Anda tidak terkirim.');
    }

    /** Petakan outcome ReviewDecisionService ke respons HTTP HTML/JSON. */
    private function lbDecisionResponse(Request $request, array $outcome): RedirectResponse|JsonResponse
    {
        $result = $outcome['result'];
        $payload = $outcome['payload'];
        if ($result === \App\Services\Logbook\ReviewDecisionService::RESULT_OK) {
            if ($request->expectsJson()) {
                return response()->json($payload, 200);
            }

            return back()->with('success', $outcome['message']);
        }

        if ($result === \App\Services\Logbook\ReviewDecisionService::RESULT_FORBIDDEN) {
            abort(403, $outcome['message']);
        }

        $status = $outcome['http_status'];
        if ($request->expectsJson()) {
            return response()->json(array_merge($payload, [
                'error' => $result,
                'conflict' => true,
                'message' => $outcome['message'],
            ]), $status);
        }

        if ($result === \App\Services\Logbook\ReviewDecisionService::RESULT_REPLAY) {
            abort(403, $outcome['message']);
        }

        return back()->with('error', $outcome['message'])->with('review_conflict', $payload);
    }

    public function approve(Request $request, LogbookEntry $logbook, \App\Services\Logbook\ReviewDecisionService $decisions): RedirectResponse|JsonResponse
    {
        $this->authorize('view', $logbook);

        $validated = $request->validate([
            'feedback_dosen' => ['nullable', 'string', 'max:5000'],
            'review_token' => ['nullable', 'string', 'max:100'],
            'confirm_unreviewed' => ['nullable'],
        ]);

        $outcome = $decisions->approve($logbook, $request->user(), $validated);

        return $this->lbDecisionResponse($request, $outcome);
    }

    public function requestRevisi(Request $request, LogbookEntry $logbook, \App\Services\Logbook\ReviewDecisionService $decisions): RedirectResponse|JsonResponse
    {
        $this->authorize('view', $logbook);

        $validated = $request->validate([
            'feedback_dosen' => ['nullable', 'string', 'max:5000'],
            'review_token' => ['nullable', 'string', 'max:100'],
        ]);

        $outcome = $decisions->requestRevisi($logbook, $request->user(), $validated);

        return $this->lbDecisionResponse($request, $outcome);
    }

    public function archive(Request $request, LogbookEntry $logbook, \App\Services\Logbook\ReviewDecisionService $decisions): RedirectResponse|JsonResponse
    {
        $this->authorize('view', $logbook);

        $validated = $request->validate([
            'archive_reason' => ['nullable', 'string', 'max:5000'],
            'review_token' => ['nullable', 'string', 'max:100'],
        ]);

        $outcome = $decisions->archive($logbook, $request->user(), $validated['archive_reason'] ?? null, [], $validated);

        return $this->lbDecisionResponse($request, $outcome);
    }

    /**
     * Batalkan persetujuan: approved → submitted agar masuk antrean review lagi.
     */
    public function reopen(Request $request, LogbookEntry $logbook, \App\Services\Logbook\ReviewDecisionService $decisions): RedirectResponse|JsonResponse
    {
        $this->authorize('view', $logbook);

        $validated = $request->validate([
            'review_token' => ['nullable', 'string', 'max:100'],
        ]);

        $outcome = $decisions->reopen($logbook, $request->user(), $validated);

        return $this->lbDecisionResponse($request, $outcome);
    }

    /**
     * Minta revisi lagi pada entri yang sudah disetujui: approved → revisi.
     */
    public function reopenRevisi(Request $request, LogbookEntry $logbook, \App\Services\Logbook\ReviewDecisionService $decisions): RedirectResponse|JsonResponse
    {
        $this->authorize('view', $logbook);

        $validated = $request->validate([
            'feedback_dosen' => ['required', 'string', 'min:20'],
            'review_token' => ['nullable', 'string', 'max:100'],
        ]);

        $outcome = $decisions->reopenRevisi($logbook, $request->user(), $validated['feedback_dosen'], $validated);

        return $this->lbDecisionResponse($request, $outcome);
    }

    // ---------------------------------------------------------------- pdf serve

    public function pdf(LogbookEntry $logbook)
    {
        $this->authorize('view', $logbook);
        abort_if(! $logbook->lampiran_path, 404, 'File perbaikan/draft tidak tersedia.');

        return $this->inlinePdf($logbook->lampiran_path);
    }

    public function catatanPdf(LogbookEntry $logbook)
    {
        $this->authorize('view', $logbook);
        abort_if(! $logbook->catatan_perbaikan_path, 404, 'Catatan perbaikan tidak tersedia.');

        return $this->inlinePdf($logbook->catatan_perbaikan_path);
    }

    /**
     * (Opsional) Unduh PDF dengan anotasi DIBAAKAR ke dalam file (bukan overlay DOM).
     * Menggunakan FPDI: mengimpor halaman asli lalu menggambar kotak + nomor
     * komentar berdasarkan geometri Web Annotation yang tersimpan.
     */
    public function burnPdf(Request $request, LogbookEntry $logbook)
    {
        $this->authorize('view', $logbook);

        $type = $request->query('type', PdfComment::FILE_TYPE_DRAFT);
        $field = $type === PdfComment::FILE_TYPE_CATATAN ? 'catatan_perbaikan_path' : 'lampiran_path';
        abort_if(! $logbook->{$field}, 404, 'File PDF tidak tersedia.');

        $source = Storage::disk('local')->path($logbook->{$field});
        abort_unless(is_file($source), 404, 'File PDF tidak ditemukan.');

        $commentQuery = $logbook->comments()->fileType($type)->visibleTo($request->user());
        $commentQuery = $this->lbEvidence()->filterCommentsForVersion($commentQuery, $logbook, null, $type);
        $comments = $commentQuery->with('user')->orderBy('page_number')->get();

        $pdf = new Fpdi;
        $pageCount = $pdf->setSourceFile($source);

        // Halaman daftar / legend komentar ditempatkan DI AWAL dokumen,
        // sebelum halaman-halaman asli. appendCommentList mengembalikan map
        // [comment_id => link] yang nanti diarahkan ke anotasi tujuan.
        $links = $this->appendCommentList($pdf, $comments, $type);
        $target = [];

        foreach (range(1, $pageCount) as $pageNo) {
            $pdf->AddPage();
            $tplId = $pdf->importPage($pageNo);
            $size = $pdf->getTemplateSize($tplId);
            $pdf->useTemplate($tplId, 0, 0, $size['width'], $size['height']);
            $currentPage = $pdf->PageNo(); // nomor halaman output (termasuk blok daftar di depan)

            $pageComments = $comments->where('page_number', $pageNo);
            $i = 0;
            foreach ($pageComments as $c) {
                if (! $c->isArea()) {
                    continue;
                }
                $i++;
                $x1 = $c->pos_x * $size['width'];
                $yTop = $c->pos_y * $size['height'];   // normalized top-origin
                $x2 = $c->x2 * $size['width'];
                $yBottom = $c->y2 * $size['height'];
                $w = $x2 - $x1;
                $h = $yBottom - $yTop;

                // Target navigasi untuk link "klik baris daftar → lompat ke anotasi":
                // halaman output + koordinat y (FPDF top-origin) di tengah kotak.
                $target[$c->id] = ['page' => $currentPage, 'y' => $yTop + ($h * 0.5)];

                // Konversi ke koordinat PDF (origin bottom-left).
                $pdfY1 = $size['height'] - $yTop - $h;

                // Warna outline: merah untuk anotasi (tanpa isian agar tulisan tidak tertutup).
                // Tetap menampilkan label nomor + nama + isi komentar di atas area.
                $color = $c->isResolved() ? [16, 185, 129] : ($c->resolution_status === PdfComment::STATUS_ADDRESSED ? [217, 119, 6] : [220, 38, 38]);
                [$r, $g, $b] = $color;
                $pdf->SetDrawColor($r, $g, $b);
                $pdf->SetFillColor($r, $g, $b);
                $pdf->SetLineWidth(0.6);
                // 'D' = Draw outline only (tidak mengisi), agar tulisan PDF di dalamnya tetap terlihat.
                $pdf->Rect($x1, $pdfY1, $w, $h, 'D');

                // Label nomor komentar di pojok atas kotak (background solid).
                $pdf->SetFillColor($r, $g, $b);
                $pdf->SetTextColor(255, 255, 255);
                $pdf->SetFont('Helvetica', 'B', 8);
                $labelY = $pdfY1 + $h;
                $pdf->Rect($x1, $labelY, 10, 6, 'F');
                $pdf->Text($x1 + 1, $labelY + 4.5, (string) $i);

                // Teks komentar ditaruh di LUAR kotak (di atasnya) dengan background putih
                // semi-transparan, sehingga tidak menutupi tulisan PDF di dalam area.
                $name = trim((string) ($c->user?->name ?? ''));
                $text = trim((string) $c->comment);
                $lineH = 3.2;

                // Tentukan posisi: tepat di atas kotak anotasi.
                // Lebar area teks = lebar area anotasi, tetapi maksimal 120 pt.
                $textW = min(120, max(40, $w));
                $tx = $x1;
                // Posisi Y (PDF, origin bottom-left): di atas label nomor.
                $ty = $labelY + 2;

                $pdf->SetFont('Helvetica', 'B', 7);
                $pdf->SetFontSize(7);
                $pdf->SetTextColor($r, $g, $b);
                $lines = [];
                if ($name !== '') {
                    $lines[] = mb_substr($name, 0, 40);
                }
                if ($text !== '') {
                    $wrapped = $this->wrapPdfText($text, $textW, function ($s) use ($pdf) {
                        return $pdf->GetStringWidth($s);
                    });
                    foreach ($wrapped as $ln) {
                        $lines[] = $ln;
                        if (count($lines) >= 3) {
                            break;
                        }
                    }
                }
                foreach ($lines as $idx => $ln) {
                    $pdf->Text($tx, $ty + ($idx * $lineH), $ln);
                }
            }
        }

        // Arahkan setiap link pada halaman daftar ke anotasi tujuan secara
        // internal (klik baris → lompat ke halaman & posisi anotasinya).
        foreach ($links as $cid => $link) {
            if (isset($target[$cid])) {
                $pdf->SetLink($link, $target[$cid]['y'], $target[$cid]['page']);
            }
        }

        $filename = 'anotasi-'.$logbook->mahasiswaTa?->mahasiswa?->nim.'-'.now()->format('Ymd').'.pdf';

        return response($pdf->Output('S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Tambah halaman daftar/legend seluruh komentar area (DI AWAL dokumen,
     * sebelum halaman-halaman asli). Setiap baris diberi link internal agar
     * bisa diklik untuk lompat ke anotasinya di halaman asli. Mengembalikan
     * map [comment_id => link] yang diarahkan burnPdf() via SetLink.
     */
    private function appendCommentList(Fpdi $pdf, $comments, string $type): array
    {
        $only = $comments->filter(fn ($c) => $c->isArea())->values();

        $pdf->AddPage();
        $pdf->SetY(20);
        $pdf->SetFont('Helvetica', 'B', 14);
        $pdf->SetTextColor(30, 41, 59);
        $pdf->Cell(0, 10, 'Daftar Anotasi ('.($type === PdfComment::FILE_TYPE_CATATAN ? 'Catatan Perbaikan' : 'File Perbaikan/Draft').')', 0, 1, 'C');

        $pdf->Ln(4);
        // Legend warna
        $pdf->SetFont('Helvetica', '', 9);
        $pdf->Cell(0, 7, 'Legenda:', 0, 1);
        $this->legendRow($pdf, [220, 38, 38], 'Area anotasi (outline merah)');
        $this->legendRow($pdf, [16, 185, 129], 'Sudah selesai (resolve)');

        $pdf->Ln(6);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->SetFillColor(226, 232, 240);
        $pdf->Cell(12, 8, 'No', 1, 0, 'C', true);
        $pdf->Cell(18, 8, 'Hal', 1, 0, 'C', true);
        $pdf->Cell(55, 8, 'Pemberi', 1, 0, 'C', true);
        $pdf->Cell(20, 8, 'Status', 1, 0, 'C', true);
        $pdf->Cell(0, 8, 'Komentar', 1, 1, 'C', true);

        $pdf->SetFont('Helvetica', '', 9);
        $pdf->SetFillColor(255, 255, 255);
        $row = 0;
        $links = [];
        foreach ($only as $idx => $c) {
            $num = $idx + 1;
            $status = $c->isResolved() ? 'Selesai' : ($c->resolution_status === PdfComment::STATUS_ADDRESSED ? 'Dijawab' : 'Terbuka');
            $statusColor = $c->isResolved() ? [16, 185, 129] : ($c->resolution_status === PdfComment::STATUS_ADDRESSED ? [217, 119, 6] : [245, 158, 11]);
            $name = trim((string) ($c->user?->name ?? '-'));
            $text = trim((string) $c->comment);

            // Buat link internal per baris; destinasi (halaman + posisi) diatur
            // nanti di burnPdf() via SetLink setelah semua halaman dirender.
            $link = $pdf->AddLink();
            $links[$c->id] = $link;

            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetFillColor(255, 255, 255);
            if ($row % 2 === 1) {
                $pdf->SetFillColor(248, 250, 252);
            }
            $pdf->Cell(12, 8, (string) $num, 1, 0, 'C', true);
            $pdf->Cell(18, 8, (string) $c->page_number, 1, 0, 'C', true);
            $pdf->Cell(55, 8, mb_substr($name, 0, 30), 1, 0, 'L', true);

            // status cell dengan warna
            $pdf->SetTextColor($statusColor[0], $statusColor[1], $statusColor[2]);
            $pdf->Cell(20, 8, $status, 1, 0, 'C', true);
            $pdf->SetTextColor(0, 0, 0);

            // komentar (multi-line, tinggi menyesuaikan)
            $lines = $this->wrapPdfText($text, 350, function ($s) use ($pdf) {
                return $pdf->GetStringWidth($s);
            });
            $lineH = 4.5;
            $rowH = max(8, count($lines) * $lineH);
            $x0 = $pdf->GetX();
            $y0 = $pdf->GetY();
            $pdf->Cell(0, $rowH, '', 1, 1, 'L', true);
            $pdf->SetXY($x0, $y0 + 1);
            $pdf->SetFont('Helvetica', '', 8);
            foreach ($lines as $ln) {
                $pdf->Cell(0, $lineH, $ln, 0, 1);
            }
            $pdf->SetFont('Helvetica', '', 9);

            // Jadikan seluruh baris klik-tabuh → lompat ke anotasi tujuan.
            // Margin FPDF bersifat protected; gunakan margin eksplisit yang sama
            // dengan tata letak tabel di atas (10 mm kiri/kanan).
            $rowTopY = $y0;
            $rowW = $pdf->GetPageWidth() - 20;
            $pdf->Link(10, $rowTopY, max(0, $rowW), $rowH, $link);

            if ($pdf->GetY() > 270) {
                $pdf->AddPage();
            }
            $row++;
        }

        return $links;
    }

    private function legendRow(Fpdi $pdf, array $color, string $label): void
    {
        [$r, $g, $b] = $color;
        $x = $pdf->GetX();
        $y = $pdf->GetY();
        $pdf->SetFillColor($r, $g, $b);
        $pdf->SetDrawColor($r, $g, $b);
        $pdf->Rect($x, $y, 12, 6, 'DF');
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetXY($x + 16, $y);
        $pdf->Cell(0, 6, $label, 0, 1);
    }

    /**
     * Bungkus teks ke beberapa baris sesuai lebar (unit PDF points).
     */
    private function wrapPdfText(string $text, float $maxWidth, callable $widthFn): array
    {
        $lines = [];
        $words = preg_split('/\s+/', trim($text));
        $current = '';
        foreach ($words as $word) {
            $candidate = $current === '' ? $word : $current.' '.$word;
            if ($widthFn($candidate) <= $maxWidth) {
                $current = $candidate;
            } else {
                if ($current !== '') {
                    $lines[] = $current;
                }
                $current = $word;
            }
        }
        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines ?: [''];
    }

    private function inlinePdf(string $path)
    {
        $fullPath = Storage::disk('local')->path($path);
        abort_unless(is_file($fullPath), 404, 'File PDF tidak ditemukan.');

        $size = filesize($fullPath);
        $name = basename($fullPath);

        // Streaming byte langsung + header eksplisit agar browser menampilkan
        // PDF di dalam halaman (inline), BUKAN mengunduhnya.
        return response()->streamDownload(function () use ($fullPath) {
            readfile($fullPath);
        }, $name, [
            'Content-Type' => 'application/pdf',
            'Content-Length' => $size,
            'Cache-Control' => 'private, no-transform',
        ], 'inline');
    }

    // ---------------------------------------------------------------- viewer + comments

    public function workspaceData(Request $request, LogbookEntry $logbook): JsonResponse
    {
        $this->authorize('view', $logbook);

        return response()->json(app(\App\Support\Logbook\StudentWorkspacePresenter::class)->configFor($logbook, $request->user()));
    }

    public function viewer(Request $request, LogbookEntry $logbook): View
    {
        $this->authorize('view', $logbook);
        if ($request->user()->isDosen() && $request->user()->can('review', $logbook)) {
            $logbook->update(['review_opened_at' => now(), 'review_opened_by' => $request->user()->id]);
        }

        // Satu ruang anotasi dosen: reviewer entri submitted PDF memakai
        // ReviewWorkspace mode detail yang sama dengan halaman detail (termasuk
        // ReviewThreadPanel), langsung terbuka tanpa klik kedua. Mahasiswa,
        // non-reviewer, non-PDF, draf, dan riwayat read-only tetap ke viewer lama.
        if ($this->viewerUsesReviewWorkspace($request, $logbook)) {
            $request->attributes->set('logbook_viewer_entry', true);

            return $this->show($request, $logbook);
        }

        $logbook->load(['comments' => fn ($q) => $q->visibleTo($request->user())->with('user')]);

        // Edge non-PDF: institusi bisa mengizinkan doc/docx — viewer hanya untuk PDF.
        // Beri tahu view agar menampilkan unduhan, bukan kanvas kosong.
        $draftName = (string) ($logbook->lampiran_original_name ?? '');
        $catatanName = (string) ($logbook->catatan_original_name ?? '');
        $isDraftPdf = ! $logbook->lampiran_path || str_ends_with(strtolower($draftName), '.pdf');
        $isCatatanPdf = ! $logbook->catatan_perbaikan_path || str_ends_with(strtolower($catatanName), '.pdf');

        // Konteks kembali eksplisit dari halaman non-detail (wizard/edit).
        // return_to tervalidasi menang atas fallback from= lama.
        $viewerReturn = ViewerReturnTo::resolve($request);

        // Konteks kembali ke wizard create-revisi (?from=create-revisi):
        // fallback tab-sama harus mendarat lagi di wizard langkah 3 dengan
        // autopull, bukan di halaman edit (konteks wizard hilang).
        $fromCreateRevisi = ! $viewerReturn && $request->query('from') === 'create-revisi' && $request->user()->can('update', $logbook);
        $fromCreateLogbook = ! $viewerReturn && $request->query('from') === 'create-logbook' && $request->user()->can('update', $logbook);
        $wizardParentId = null;
        $wizardDraftId = null;
        $wizardReturnUrl = null;
        if ($fromCreateRevisi) {
            if ($logbook->jenis === LogbookEntry::JENIS_REVISI && $logbook->parent_entry_id) {
                $wizardParentId = $logbook->parent_entry_id;
                $wizardDraftId = $logbook->id;
            } else {
                $wizardParentId = $logbook->id;
            }
            $wizardReturnUrl = route('logbook.create-revisi', array_filter([
                'program' => $logbook->mahasiswaTa?->jenis,
                'parent_entry_id' => $wizardParentId,
                'draft_id' => $wizardDraftId,
                'step' => 3,
                'autopull' => 1,
            ]));
        }

        // Konteks kembali ke wizard create logbook (?from=create-logbook):
        // sama — mendarat lagi di langkah 3 dengan autopull, bukan di halaman Edit (konteks wizard hilang).
        if ($fromCreateLogbook && $logbook->jenis === LogbookEntry::JENIS_LOGBOOK) {
            $wizardDraftId = $logbook->id;
            $wizardReturnUrl = route('logbook.create', array_filter([
                'program' => $logbook->mahasiswaTa?->jenis,
                'draft_id' => $logbook->id,
                'step' => 3,
                'autopull' => 1,
            ]));
        }

        // Mode banding: PDF induk (revisi) bila ada, boleh dilihat user ini,
        // dan berupa PDF. Viewer memakai ini untuk kolom "Berkas sebelumnya".
        $parent = $logbook->parentEntry;
        $parentPdfUrl = null;
        $parentCommentsUrl = null;
        $parentTitle = null;
        $parentEntryId = null;
        if ($parent && $request->user()->can('view', $parent) && $parent->lampiran_path) {
            $parentName = (string) ($parent->lampiran_original_name ?? '');
            if ($parentName === '' || str_ends_with(strtolower($parentName), '.pdf')) {
                $parentPdfUrl = route('logbook.pdf', $parent);
                $parentCommentsUrl = route('logbook.pdf.comments', $parent);
                $parentTitle = $parent->sesi_ke ? 'Sesi '.$parent->sesi_ke : 'Berkas sebelumnya';
                $parentEntryId = $parent->id;
            }
        }

        return view('logbook.pdf-viewer', compact('logbook', 'isDraftPdf', 'isCatatanPdf', 'viewerReturn', 'wizardParentId', 'wizardDraftId', 'wizardReturnUrl', 'parentPdfUrl', 'parentCommentsUrl', 'parentTitle', 'parentEntryId'));
    }

    /**
     * Reviewer sah entri submitted ber-PDF memakai ReviewWorkspace, bukan
     * viewer terpisah. Entri tanpa lampiran utama atau non-PDF tetap di viewer
     * lama agar unduhan/penanganan berkas khusus tidak hilang.
     */
    private function viewerUsesReviewWorkspace(Request $request, LogbookEntry $logbook): bool
    {
        if (! $request->user()->can('review', $logbook)) {
            return false;
        }
        if (! filled($logbook->lampiran_path)) {
            return false;
        }
        $name = (string) ($logbook->lampiran_original_name ?? '');
        if ($name !== '' && ! str_ends_with(strtolower($name), '.pdf')) {
            return false;
        }
        // Berkas catatan perbaikan tetap memakai viewer lama (PdfViewerApp)
        // agar anotasi catatan dapat dibaca, ditandai, dan dibalas seperti
        // sebelumnya. Pintu utama tanpa file=catatan tetap ruang terpadu.
        if ($request->query('file') === 'catatan' && filled($logbook->catatan_perbaikan_path)) {
            return false;
        }

        return true;
    }

    /**
     * Opsi konteks untuk ReviewWorkspace: buka langsung dari URL viewer lama
     * atau flag buka langsung, tujuan kembali (detail/Quick Review/wizard),
     * serta parameter file yang dipertahankan.
     *
     * @return array<string,mixed>
     */
    private function reviewWorkspaceOptions(Request $request, LogbookEntry $logbook, bool $viewerEntry): array
    {
        $user = $request->user();
        $canReview = $user->can('review', $logbook);
        $returnUrl = null;
        $returnLabel = null;
        $wizard = null;
        $viewerReturn = ViewerReturnTo::resolve($request);

        if ($viewerReturn) {
            $returnUrl = $viewerReturn['url'];
            $returnLabel = $viewerReturn['label'];
        } elseif ($request->boolean('quick_review') && $canReview) {
            $returnUrl = route('quick-review.index', ['item' => $logbook->id]);
            $returnLabel = 'Kembali ke peninjauan';
        } elseif ($request->query('from') === 'create-revisi' && $user->can('update', $logbook)) {
            $parentId = null;
            $draftId = null;
            if ($logbook->jenis === LogbookEntry::JENIS_REVISI && $logbook->parent_entry_id) {
                $parentId = $logbook->parent_entry_id;
                $draftId = $logbook->id;
            } else {
                $parentId = $logbook->id;
            }
            $returnUrl = route('logbook.create-revisi', array_filter([
                'program' => $logbook->mahasiswaTa?->jenis,
                'parent_entry_id' => $parentId,
                'draft_id' => $draftId,
                'step' => 3,
                'autopull' => 1,
            ]));
            $returnLabel = 'Kembali & Lengkapi';
            $wizard = ['from' => 'create-revisi', 'parentId' => $parentId, 'draftId' => $draftId];
        } elseif ($request->query('from') === 'create-logbook' && $user->can('update', $logbook)) {
            $returnUrl = route('logbook.create', array_filter([
                'program' => $logbook->mahasiswaTa?->jenis,
                'draft_id' => $logbook->id,
                'step' => 3,
                'autopull' => 1,
            ]));
            $returnLabel = 'Kembali & Salin';
            $wizard = ['from' => 'create-logbook', 'draftId' => $logbook->id];
        } elseif ($viewerEntry) {
            $returnUrl = route('logbook.show', $logbook);
            $returnLabel = 'Kembali ke peninjauan';
        }

        return [
            'openRoom' => $viewerEntry || $request->boolean('buka_ruang') || $request->boolean('open_room'),
            'viewerEntry' => $viewerEntry,
            'canonicalUrl' => route('logbook.show', $logbook),
            'returnUrl' => $returnUrl,
            'returnLabel' => $returnLabel,
            'wizard' => $wizard,
            'legacyViewerKeys' => $viewerEntry,
            'quickReviewContext' => $request->boolean('quick_review') && $canReview,
            'requestedFile' => $request->query('file'),
        ];
    }

    public function comments(Request $request, LogbookEntry $logbook): JsonResponse
    {
        $this->authorize('view', $logbook);

        $version = null;
        if ($request->filled('file_version')) {
            $request->validate(['file_version' => ['integer', 'min:1']]);
            $version = (int) $request->query('file_version');
        }
        $type = $request->query('type', PdfComment::FILE_TYPE_DRAFT);
        $service = $this->lbEvidence();
        $commentQuery = $logbook->comments()->fileType($type)->visibleTo($request->user());
        $commentQuery = $service->filterCommentsForVersion($commentQuery, $logbook, $version, $type);
        $comments = $commentQuery
            ->with([
                'user',
                'replies' => fn ($q) => $q->visibleTo($request->user())->with('user'),
                'entry.mahasiswaTa.mahasiswa',
            ])
            ->orderBy('created_at')
            ->get()
            ->map(function (PdfComment $c) use ($service, $request) {
                $status = $c->resolution_status ?: ($c->is_resolved ? PdfComment::STATUS_RESOLVED : PdfComment::STATUS_OPEN);
                // Pakai payload tersimpan bila ada (membawa `native`: tipe +
                // multi-rect presisi highlight teks), aman & tervalidasi untuk
                // viewer, lalu segarkan isi dan status dari kolom.
                $payload = $service->viewerPayload($c);
                if (is_array($payload) && isset($payload['body'][0]) && is_array($payload['body'][0])) {
                    $payload['body'][0]['value'] = $c->comment;
                    $payload['body'][0]['resolved'] = $status === PdfComment::STATUS_RESOLVED;
                    $payload['body'][0]['resolution_status'] = $status;
                } else {
                    $payload = $c->buildPayloadFromColumns();
                }

                return [
                    'id' => $c->id,
                    'user' => $c->user ? ['id' => (int) $c->user->id, 'name' => $c->user->name] : null,
                    'file_type' => $c->file_type,
                    'comment' => $c->comment,
                    'file_version' => $c->file_version,
                    'payload' => $payload,
                    'resolution_status' => $status,
                    'reply' => $c->reply,
                    'replies' => $c->repliesForViewer($request->user()),
                    'is_dosen' => (bool) ($c->user ? $c->user->isDosen() : false),
                    'created_at' => $c->created_at,
                ];
            });

        $freshEntry = $logbook->fresh() ?? $logbook;

        return response()->json($comments)
            ->header('X-Content-Version', (string) (int) ($freshEntry->content_version ?? 1))
            ->header('X-File-Version', (string) (int) ($freshEntry->file_version ?? 1));
    }

    /**
     * Anotasi dianggap sudah ada jawabannya bila punya balasan (model
     * replies maupun kolom legacy) — menariknya lagi hanya menduplikasi isi.
     */
    private function commentHasAnswer(PdfComment $comment): bool
    {
        if (filled($comment->reply)) {
            return true;
        }
        foreach ($comment->replies ?? [] as $reply) {
            if (filled($reply->body ?? null)) {
                return true;
            }
        }

        return false;
    }

    /** Resolve current and parent annotations when a review is approved. */
    private function resolveCommentsOnApproval(LogbookEntry $logbook): void
    {
        $entries = collect([$logbook, $logbook->parentEntry])->filter();

        foreach ($entries as $entry) {
            $entry->comments()
                ->where('resolution_status', '!=', PdfComment::STATUS_RESOLVED)
                ->get()
                ->each(function (PdfComment $comment) {
                    $comment->setResolutionStatus(PdfComment::STATUS_RESOLVED);
                    $comment->save();
                });
        }
    }

    // ============================================================ G1a evidence
    // Satu sumber aturan bukti/versi/kartu ada di LogbookEvidenceService.

    private function lbEvidence(): LogbookEvidenceService
    {
        return app(LogbookEvidenceService::class);
    }

    private function lbUrls(LogbookEntry $entry): array
    {
        return [
            'viewer_url' => route('logbook.pdf-viewer', $entry),
            'edit_url' => route('logbook.edit', $entry),
            'pull_url' => route('logbook.annotations.pull', $entry),
        ];
    }

    private function lbState(LogbookEntry $entry, array $extra = []): array
    {
        $fresh = $entry->fresh();

        return array_merge([
            'ok' => true,
            'entry_id' => $fresh->id,
            'draft' => $fresh->submitted_at === null,
            'saved_at' => now()->toIso8601String(),
            'content_version' => (int) ($fresh->content_version ?? 1),
            'file_version' => (int) ($fresh->file_version ?? 1),
            'rows' => $this->lbEvidence()->publicRows($fresh, null, auth()->user()),
        ], $extra);
    }

    private function lbConflict(Request $request, LogbookEntry $entry, string $message): never
    {
        $fresh = $entry->fresh() ?? $entry;
        $payload = array_merge($this->lbState($fresh), [
            'ok' => false,
            'conflict' => true,
            'message' => $message,
        ]);

        if ($request->expectsJson()) {
            throw new HttpResponseException(response()->json($payload, 409));
        }

        throw new HttpResponseException(back()->with('error', $message));
    }

    private function lbConflictNoEntry(Request $request, string $message, ?LogbookEntry $entry = null): never
    {
        if ($request->expectsJson()) {
            $payload = ['ok' => false, 'conflict' => true, 'message' => $message];
            if ($entry) {
                $payload = array_merge($this->lbState($entry), $payload);
            }
            throw new HttpResponseException(response()->json($payload, 409));
        }

        throw new HttpResponseException(back()->with('error', $message));
    }

    private function lbAssertVersions(Request $request, LogbookEntry $entry, array $data, bool $checkFile = true): void
    {
        if (array_key_exists('content_version', $data) && $data['content_version'] !== null
            && (int) $data['content_version'] !== (int) ($entry->content_version ?? 1)) {
            throw new \App\Services\Logbook\LogbookConflictException(LogbookEntry::STALE_VERSION_MESSAGE);
        }
        if ($checkFile && array_key_exists('file_version', $data) && $data['file_version'] !== null
            && (int) $data['file_version'] !== (int) ($entry->file_version ?? 1)) {
            throw new \App\Services\Logbook\LogbookConflictException(LogbookEntry::FILE_VERSION_CONFLICT_MESSAGE);
        }
    }

    /**
     * Satu kontrak versi untuk semua mutasi: data yang sudah berubah
     * (content_version/file_version > 1) wajib menyertakan versi aktif; field
     * hilang bukan pintasan. Pemanggil v1 awal (versi == 1) tetap aman.
     */
    private function lbRequireVersions(Request $request, LogbookEntry $entry, array $data): void
    {
        $hasContent = array_key_exists('content_version', $data) && $data['content_version'] !== null;
        $hasFile = array_key_exists('file_version', $data) && $data['file_version'] !== null;

        if ((int) ($entry->content_version ?? 1) > 1 && ! $hasContent) {
            throw new \App\Services\Logbook\LogbookConflictException(LogbookEntry::STALE_VERSION_MESSAGE);
        }
        if ((int) ($entry->file_version ?? 1) > 1 && ! $hasFile) {
            throw new \App\Services\Logbook\LogbookConflictException(LogbookEntry::FILE_VERSION_CONFLICT_MESSAGE);
        }
        $this->lbAssertVersions($request, $entry, $data);
    }

    private function lbRequireReplacementVersion(Request $request, LogbookEntry $entry, array $data): void
    {
        // PDF yang pernah diganti/dilepas wajib file_version aktif, termasuk
        // saat lampiran_path kini null.
        if ((int) ($entry->file_version ?? 1) > 1) {
            if (! array_key_exists('file_version', $data) || $data['file_version'] === null) {
                throw new \App\Services\Logbook\LogbookConflictException(LogbookEntry::FILE_VERSION_CONFLICT_MESSAGE);
            }

            return;
        }
        if (! empty($entry->lampiran_path)
            && (! array_key_exists('content_version', $data) || $data['content_version'] === null)
            && (! array_key_exists('file_version', $data) || $data['file_version'] === null)) {
            throw new \App\Services\Logbook\LogbookConflictException(LogbookEntry::FILE_VERSION_CONFLICT_MESSAGE);
        }
    }

    private function lbRowsInput(Request $request, array $data): ?array
    {
        if (! $request->exists('riwayat_perbaikan')) {
            return null;
        }

        return array_values(is_array($data['riwayat_perbaikan'] ?? null) ? $data['riwayat_perbaikan'] : []);
    }

    private function lbFindOperation(?string $opId, int $userId): ?LogbookEntry
    {
        if ($opId === null || $opId === '') {
            return null;
        }

        return LogbookEntry::where('operation_actor_id', $userId)
            ->where('operation_id', $opId)
            ->lockForUpdate()
            ->first();
    }

    private function lbFingerprint(string $action, array $parts): string
    {
        return OperationFingerprint::hash(array_merge(['action' => $action], $parts));
    }

    private function lbOperationMatches(LogbookEntry $opEntry, string $fingerprint): bool
    {
        return is_string($opEntry->operation_hash) && $opEntry->operation_hash !== ''
            && hash_equals($opEntry->operation_hash, $fingerprint);
    }

    /** Retry operasi create hanya sah bila seluruh identitas operasi sama persis
     *  dan hasil create masih berlaku (status, program, versi awal, lampiran asli). */
    private function lbReusableOperation(?LogbookEntry $opEntry, string $fingerprint, array $context = []): ?LogbookEntry
    {
        if (! $opEntry) {
            return null;
        }
        if (! $this->lbOperationMatches($opEntry, $fingerprint)) {
            throw new \App\Services\Logbook\LogbookConflictException(LogbookEntry::DRAFT_RETRY_CONFLICT_MESSAGE);
        }

        if ($context !== []) {
            $jenis = $context['jenis'] ?? $opEntry->jenis;
            $expectedStatus = $jenis === LogbookEntry::JENIS_REVISI
                ? LogbookEntry::STATUS_REVISION_IN_PROGRESS
                : LogbookEntry::STATUS_DRAFT;
            $expectedParent = $context['parent_id'] ?? null;
            $valid = (int) $opEntry->mahasiswa_ta_id === (int) ($context['program_id'] ?? $opEntry->mahasiswa_ta_id)
                && $opEntry->jenis === $jenis
                && $opEntry->status === $expectedStatus
                && $opEntry->submitted_at === null
                && $opEntry->isEditable()
                && (int) ($opEntry->content_version ?? 1) === 1
                && (int) ($opEntry->file_version ?? 1) === 1
                && (int) ($opEntry->parent_entry_id ?? 0) === (int) ($expectedParent ?? 0);

            $fileHash = $context['file_hash'] ?? null;
            if ($valid) {
                if ($fileHash !== null) {
                    if (blank($opEntry->lampiran_path)) {
                        $valid = false;
                    } else {
                        try {
                            $stored = Storage::disk('local')->get($opEntry->lampiran_path);
                            $valid = is_string($stored)
                                && hash_equals((string) $fileHash, hash('sha256', $stored));
                        } catch (\Throwable $e) {
                            $valid = false;
                        }
                    }
                } elseif (! blank($opEntry->lampiran_path)) {
                    $valid = false;
                }
            }

            if (! $valid) {
                throw new \App\Services\Logbook\LogbookConflictException(
                    'Permintaan sebelumnya sudah tidak berlaku. Muat ulang halaman untuk melihat keadaan terbaru.'
                );
            }
        }

        return $opEntry;
    }

    /** Endpoint update: operation_id tidak boleh dipakai ulang untuk isi/target lain. */
    private function lbAssertOperationUpdate(?string $opId, int $userId, int $selfEntryId, string $fingerprint): void
    {
        if ($opId === null || $opId === '') {
            return;
        }
        $opEntry = $this->lbFindOperation($opId, $userId);
        if (! $opEntry) {
            return;
        }
        if ((int) $opEntry->id !== $selfEntryId || ! $this->lbOperationMatches($opEntry, $fingerprint)) {
            throw new \App\Services\Logbook\LogbookConflictException(LogbookEntry::DRAFT_RETRY_CONFLICT_MESSAGE);
        }
    }

    private function lbFailActiveChild(LogbookEntry $parent, LogbookEntry $active): never
    {
        session()->flash('active_revision', $this->activeRevisionPayload($active));
        throw ValidationException::withMessages([
            'parent_entry_id' => $this->activeRevisionMessage($parent, $active),
        ]);
    }

    /**
     * Kunci & validasi induk revisi memakai satu aturan rantai.
     *
     * @return array{0:?LogbookEntry,1:bool} [induk terkunci, baru diikat]
     */
    private function lbResolveRevisionParent(LogbookEntry $entry, ?int $explicitParentId, int $programId): array
    {
        $boundId = $entry->parent_entry_id ? (int) $entry->parent_entry_id : null;
        if ($explicitParentId !== null) {
            if ($boundId !== null && $explicitParentId !== $boundId) {
                throw ValidationException::withMessages(['parent_entry_id' => 'Draf ini sudah terikat ke entri induk lain.']);
            }
            if ($boundId === null && $explicitParentId === (int) $entry->id) {
                throw ValidationException::withMessages(['parent_entry_id' => 'Entri tidak bisa menjadi induk dirinya sendiri.']);
            }
        }

        $targetId = $boundId ?? $explicitParentId;
        if ($targetId === null) {
            return [null, false];
        }

        $parent = LogbookEntry::whereKey($targetId)->lockForUpdate()->first();
        if (! $parent || (int) $parent->mahasiswa_ta_id !== $programId) {
            throw ValidationException::withMessages(['parent_entry_id' => RevisionChain::PARENT_INVALID_MESSAGE]);
        }
        if ($active = $this->activeRevisionChild($parent, (int) $entry->id)) {
            $this->lbFailActiveChild($parent, $active);
        }

        // Induk baru boleh masuk revision_in_progress setelah divalidasi.
        RevisionChain::assertParentEligible($entry, $parent, $programId);

        return [$parent, $boundId === null && $explicitParentId !== null];
    }

    private function lbLockRevisionParentForCreate(?int $parentId, int $programId): ?LogbookEntry
    {
        if ($parentId === null) {
            return null;
        }
        $parent = LogbookEntry::whereKey($parentId)->lockForUpdate()->first();
        if (! $parent || (int) $parent->mahasiswa_ta_id !== $programId) {
            throw ValidationException::withMessages(['parent_entry_id' => RevisionChain::PARENT_INVALID_MESSAGE]);
        }
        if ($active = $this->activeRevisionChild($parent)) {
            $this->lbFailActiveChild($parent, $active);
        }

        $probe = new LogbookEntry();
        $probe->setAttribute('id', 0);
        $probe->setAttribute('mahasiswa_ta_id', $programId);
        RevisionChain::assertParentEligible($probe, $parent, $programId);

        return $parent;
    }

    private function lbReusedResponse(Request $request, LogbookEntry $entry): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json($this->lbState($entry, array_merge([
                'reused' => true,
            ], $this->lbUrls($entry))));
        }

        return redirect()->route('logbook.index')
            ->with('success', 'Permintaan yang sama sudah tersimpan.');
    }

    private function lbStoreResponse(Request $request, LogbookEntry $entry, bool $submit): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json($this->lbState($entry, array_merge([
                'draft' => ! $submit,
            ], $this->lbUrls($entry))));
        }

        return redirect()->route('logbook.index')
            ->with('success', $submit ? 'Logbook terkirim.' : 'Tersimpan. Kirim kapan saja dari daftar.');
    }

    private function lbNotifySubmitted(LogbookEntry $entry, ?string $recipientRole = null): void
    {
        $this->bestEffort(fn () => EntryStatusChanged::dispatch($entry, 'Ada entri baru menunggu review.'));
        $entry->notifyReviewers(
            $entry->reviewSubmissionMessage($recipientRole),
            route('logbook.show', $entry),
            'Entri Baru Menunggu Review',
        );
    }

    private function lbCommentResponse(PdfComment $comment, LogbookEntry $entry, ?array $row = null): array
    {
        $comment->load('user');
        $fresh = $entry->fresh();

        return array_merge([
            'ok' => true,
            'id' => $comment->id,
            'user' => $comment->user ? ['id' => (int) $comment->user->id, 'name' => $comment->user->name] : null,
            'file_type' => $comment->file_type,
            'comment' => $comment->comment,
            'payload' => $this->lbEvidence()->viewerPayload($comment),
            'resolution_status' => $comment->resolution_status,
            'created_at' => $comment->created_at,
            'file_version' => (int) ($comment->file_version ?? $fresh->file_version ?? 1),
            'operation_id' => $comment->operation_id,
            'content_version' => (int) ($fresh->content_version ?? 1),
            'row' => $row ? $this->lbEvidence()->publicRow($row, $fresh, $comment, false, auth()->user()) : null,
        ], $this->lbUrls($fresh));
    }

    private function lbLockProgram(MahasiswaTa $ta): MahasiswaTa
    {
        return MahasiswaTa::whereKey($ta->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * Hak create aktual sesudah program terbaru dikunci: keanggotaan, status
     * program, policy create, dan penerima eksplisit yang masih sah.
     */
    private function lbAssertCanCreateNow(Request $request, MahasiswaTa $ta, array $data = []): void
    {
        $user = $request->user();
        abort_unless(
            $user
                && $user->can('create', [LogbookEntry::class, $ta])
                && $ta->isMember($user)
                && in_array($ta->status_ta, [MahasiswaTa::STATUS_AKTIF, MahasiswaTa::STATUS_PENDING_APPROVAL], true),
            403
        );

        if (! empty($data['addressed_dosen_id'])) {
            $allowed = array_map('intval', $ta->allDosenIds());
            if (! in_array((int) $data['addressed_dosen_id'], $allowed, true)) {
                throw ValidationException::withMessages([
                    'addressed_dosen_id' => 'Pilih pembimbing atau penguji programmu.',
                ]);
            }
        }
    }

    // ------------------------------------------------------------ store logbook

    public function store(StoreLogbookEntryRequest $request): RedirectResponse|JsonResponse
    {
        $ta = ProgramContext::resolve($request->user(), $request);
        abort_unless($ta, 403);

        $data = $request->validated();
        $submit = $request->boolean('submit');
        $service = $this->lbEvidence();
        $userId = (int) $request->user()->id;
        $opId = filled($data['operation_id'] ?? null) ? trim((string) $data['operation_id']) : null;
        $draftId = ! empty($data['draft_id']) ? (int) $data['draft_id'] : null;

        if (! $draftId && $submit) {
            throw ValidationException::withMessages(['riwayat_perbaikan' => LogbookEntry::ANOTASI_MIN_MESSAGE]);
        }
        if ($submit && $request->hasFile('lampiran')) {
            throw ValidationException::withMessages([
                'lampiran' => 'Simpan PDF baru sebagai draf, tandai ulang, lalu kirim.',
            ]);
        }

        $commonParts = [
            'ta_id' => (int) $ta->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'parent_id' => null,
            'tanggal' => isset($data['tanggal_bimbingan']) ? (string) $data['tanggal_bimbingan'] : null,
            'topik' => $data['topik'] ?? null,
            'progres' => $data['progres_kendala'] ?? null,
            'addressed_dosen_id' => isset($data['addressed_dosen_id']) ? (int) $data['addressed_dosen_id'] : null,
            'rows' => OperationFingerprint::rows($data['riwayat_perbaikan'] ?? []),
            'file_hash' => OperationFingerprint::fileHash($request->file('lampiran')),
            'submit' => $submit,
        ];
        $createFp = $this->lbFingerprint(OperationFingerprint::ACTION_LOGBOOK_CREATE, array_merge($commonParts, [
            'entry_id' => null, 'content_version' => null, 'file_version' => null,
        ]));
        $updateFp = fn (LogbookEntry $draft) => $this->lbFingerprint(OperationFingerprint::ACTION_LOGBOOK_UPDATE, array_merge($commonParts, [
            'entry_id' => (int) $draft->id,
            'content_version' => isset($data['content_version']) ? (int) $data['content_version'] : null,
            'file_version' => isset($data['file_version']) ? (int) $data['file_version'] : null,
        ]));

        $reused = false;
        try {
            $entry = DB::transaction(function () use ($request, $ta, $data, $submit, $service, $userId, $opId, $draftId, $createFp, $updateFp, &$reused) {
                $ta = $this->lbLockProgram($ta);
                $this->lbAssertCanCreateNow($request, $ta, $data);

                if (! $draftId) {
                    $opEntry = $this->lbReusableOperation($this->lbFindOperation($opId, $userId), $createFp, [
                        'program_id' => (int) $ta->id,
                        'jenis' => LogbookEntry::JENIS_LOGBOOK,
                        'parent_id' => null,
                        'file_hash' => OperationFingerprint::fileHash($request->file('lampiran')),
                    ]);
                    if ($opEntry) {
                        $reused = true;

                        return $opEntry->fresh();
                    }
                }

                if ($draftId) {
                    $draft = $ta->entries()
                        ->whereKey($draftId)
                        ->where('jenis', LogbookEntry::JENIS_LOGBOOK)
                        ->where('status', LogbookEntry::STATUS_DRAFT)
                        ->whereNull('submitted_at')
                        ->lockForUpdate()
                        ->first();
                    abort_unless($draft && $request->user()->can('update', $draft), 404);
                    $this->lbRequireVersions($request, $draft, $data);
                    $this->lbAssertOperationUpdate($opId, $userId, (int) $draft->id, $updateFp($draft));

                    $old = array_values(array_filter($draft->riwayat_perbaikan ?? [], 'is_array'));
                    $rowsInput = $this->lbRowsInput($request, $data);
                    $fileUpload = $request->hasFile('lampiran');
                    $newFileVersion = (int) ($draft->file_version ?? 1);
                    if ($fileUpload) {
                        $this->lbRequireReplacementVersion($request, $draft, $data);
                        $old = $service->invalidateRowsForFileChange($old, $draft);
                        // Naikkan versi di memori dulu; disimpan bersama update
                        // final agar kegagalan validasi tidak meninggalkan versi.
                        $newFileVersion++;
                        $draft->setAttribute('file_version', $newFileVersion);
                    }

                    $sesiKe = $draft->sesi_ke ?: ((int) $ta->entries()
                        ->where('jenis', LogbookEntry::JENIS_LOGBOOK)
                        ->whereNotNull('sesi_ke')
                        ->max('sesi_ke') + 1);

                    $final = [
                        'dosen_id' => $data['addressed_dosen_id'] ?? ($draft->dosen_id ?: $ta->pembimbing_1_id),
                        'tanggal_bimbingan' => $data['tanggal_bimbingan'] ?? $draft->tanggal_bimbingan,
                        'topik' => $data['topik'] ?? $draft->topik,
                        'sesi_ke' => $sesiKe,
                        'progres_kendala' => $data['progres_kendala'] ?? $draft->progres_kendala,
                    ];
                    $draft->fill($final);

                    if ($submit) {
                        $draft->setRelation('mahasiswaTa', $ta);
                        $service->assertSubmissionGuard($draft, [
                            'confirm_new' => $request->boolean('confirm_new_despite_revision'),
                        ]);
                        $rows = $service->prepareRows($draft, $rowsInput ?? $old, [
                            'for_submit' => true, 'old' => $old, 'user_id' => $userId,
                        ]);
                        $service->validateSubmission($draft, $rows, $userId);
                        $rows = $service->rowsForSubmittedEntry($draft, $rows);
                        $final['status'] = LogbookEntry::STATUS_SUBMITTED;
                        $final['submitted_at'] = now();
                    } else {
                        $rows = $rowsInput !== null
                            ? $service->prepareRows($draft, $rowsInput, ['old' => $old, 'user_id' => $userId])
                            : $old;
                        $final['status'] = LogbookEntry::STATUS_DRAFT;
                        $final['submitted_at'] = null;
                    }
                    $final['riwayat_perbaikan'] = $rows ?: null;
                    $final['content_version'] = ((int) ($draft->content_version ?? 1)) + 1;
                    $final['file_version'] = $newFileVersion;
                    if ($opId && ! $draft->operation_id) {
                        $final['operation_id'] = $opId;
                        $final['operation_actor_id'] = $userId;
                        $final['operation_hash'] = $updateFp($draft);
                    }
                    $draft->update($final);
                    if ($fileUpload) {
                        $this->storeDraftLampiran($ta, $draft->fresh(), $request->file('lampiran'));
                    }

                    return $draft->fresh();
                }

                // Draf logbook baru.
                $sesiKe = (int) $ta->entries()
                    ->where('jenis', LogbookEntry::JENIS_LOGBOOK)
                    ->max('sesi_ke') + 1;
                $new = $ta->entries()->create([
                    'dosen_id' => $data['addressed_dosen_id'] ?? $ta->pembimbing_1_id,
                    'tanggal_bimbingan' => $data['tanggal_bimbingan'],
                    'topik' => $data['topik'],
                    'sesi_ke' => $sesiKe,
                    'jenis' => LogbookEntry::JENIS_LOGBOOK,
                    'progres_kendala' => $data['progres_kendala'] ?? null,
                    'riwayat_perbaikan' => null,
                    'status' => LogbookEntry::STATUS_DRAFT,
                    'submitted_at' => null,
                    'content_version' => 1,
                    'file_version' => 1,
                    'operation_id' => $opId,
                    'operation_actor_id' => $opId ? $userId : null,
                    'operation_hash' => $opId ? $createFp : null,
                ]);
                $rowsInput = $this->lbRowsInput($request, $data);
                if ($rowsInput !== null) {
                    $rows = $service->prepareRows($new, $rowsInput, ['old' => [], 'user_id' => $userId]);
                    $new->update(['riwayat_perbaikan' => $rows ?: null]);
                }
                if ($request->hasFile('lampiran')) {
                    $this->storeDraftLampiran($ta, $new, $request->file('lampiran'));
                }

                return $new->fresh();
            });
        } catch (\App\Services\Logbook\LogbookConflictException $e) {
            $this->lbConflictNoEntry($request, $e->getMessage(), $draftId ? LogbookEntry::find($draftId) : null);
        } catch (UniqueConstraintViolationException $e) {
            $this->lbConflictNoEntry($request, 'Permintaan yang sama sedang diproses. Coba lagi.', $draftId ? LogbookEntry::find($draftId) : null);
        }

        if (! $reused) {
            if (! empty($entry->riwayat_perbaikan)) {
                $this->generateCatatanPerbaikanPdf($entry);
            }
            if ($submit) {
                $this->lbNotifySubmitted($entry);
            }
        }

        if ($reused) {
            return $this->lbReusedResponse($request, $entry);
        }

        return $this->lbStoreResponse($request, $entry, $submit);
    }

    // ------------------------------------------------------------ fast drafts

    public function storeLogbookDraft(Request $request): JsonResponse
    {
        $ta = ProgramContext::resolve($request->user(), $request);
        abort_unless($ta, 403);

        $inst = \App\Models\Institution::current();
        $maxKb = $inst->maxUploadSizeMb() * 1024;
        $mimes = implode(',', $inst->allowedFileTypes());
        $draftId = $request->filled('draft_id') ? (int) $request->input('draft_id') : null;

        $data = $request->validate(array_merge([
            'draft_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('logbook_entries', 'id')->where(function ($q) use ($ta) {
                $q->where('mahasiswa_ta_id', $ta->id)
                    ->where('jenis', LogbookEntry::JENIS_LOGBOOK)
                    ->where('status', LogbookEntry::STATUS_DRAFT);
            })],
            'tanggal_bimbingan' => ['required', 'date', 'before_or_equal:today'],
            'topik' => ['nullable', 'string', 'max:255'],
            'progres_kendala' => ['nullable', 'string', 'max:500'],
            'addressed_dosen_id' => ['nullable', \Illuminate\Validation\Rule::in($ta->allDosenIds())],
            'confirm_new_despite_revision' => ['nullable'],
            'lampiran' => [$draftId ? 'nullable' : 'required', 'file', 'mimes:'.$mimes, 'max:'.$maxKb],
        ], \App\Support\Logbook\ReviewEvidenceRules::rowRules(), \App\Support\Logbook\ReviewEvidenceRules::versionRules()), [
            'tanggal_bimbingan.required' => 'Isi tanggal bimbingan.',
            'tanggal_bimbingan.before_or_equal' => 'Tanggal jangan hari esok.',
            'lampiran.required' => 'Unggah file dulu.',
            'lampiran.mimes' => 'File harus '.strtoupper(implode(', ', $inst->allowedFileTypes())).'.',
            'lampiran.max' => 'File maks. '.$inst->maxUploadSizeMb().' MB.',
        ]);

        if (LogbookEntry::pendingRevisionsFor($ta)->isNotEmpty()
            && empty($data['confirm_new_despite_revision'])) {
            throw ValidationException::withMessages([
                'confirm_new_despite_revision' => 'Centang "Ini topik baru" dulu, atau jawab revisinya.',
            ]);
        }

        $service = $this->lbEvidence();
        $userId = (int) $request->user()->id;
        $opId = filled($data['operation_id'] ?? null) ? trim((string) $data['operation_id']) : null;

        $commonParts = [
            'ta_id' => (int) $ta->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'parent_id' => null,
            'tanggal' => isset($data['tanggal_bimbingan']) ? (string) $data['tanggal_bimbingan'] : null,
            'topik' => $data['topik'] ?? null,
            'progres' => $data['progres_kendala'] ?? null,
            'addressed_dosen_id' => isset($data['addressed_dosen_id']) ? (int) $data['addressed_dosen_id'] : null,
            'rows' => OperationFingerprint::rows($data['riwayat_perbaikan'] ?? []),
            'file_hash' => OperationFingerprint::fileHash($request->file('lampiran')),
        ];
        $createFp = $this->lbFingerprint(OperationFingerprint::ACTION_LOGBOOK_DRAFT_CREATE, array_merge($commonParts, [
            'entry_id' => null, 'content_version' => null, 'file_version' => null,
        ]));
        $updateFp = fn (LogbookEntry $entry) => $this->lbFingerprint(OperationFingerprint::ACTION_LOGBOOK_UPDATE, array_merge($commonParts, [
            'entry_id' => (int) $entry->id,
            'content_version' => isset($data['content_version']) ? (int) $data['content_version'] : null,
            'file_version' => isset($data['file_version']) ? (int) $data['file_version'] : null,
        ]));

        $reused = false;
        try {
            $entry = DB::transaction(function () use ($request, $ta, $data, $service, $userId, $opId, $draftId, $createFp, $updateFp, &$reused) {
                $ta = $this->lbLockProgram($ta);
                $this->lbAssertCanCreateNow($request, $ta, $data);

                if (! $draftId) {
                    $opEntry = $this->lbReusableOperation($this->lbFindOperation($opId, $userId), $createFp, [
                        'program_id' => (int) $ta->id,
                        'jenis' => LogbookEntry::JENIS_LOGBOOK,
                        'parent_id' => null,
                        'file_hash' => OperationFingerprint::fileHash($request->file('lampiran')),
                    ]);
                    if ($opEntry) {
                        $reused = true;

                        return $opEntry->fresh();
                    }
                }

                if ($draftId) {
                    $entry = $ta->entries()
                        ->whereKey($draftId)
                        ->where('jenis', LogbookEntry::JENIS_LOGBOOK)
                        ->where('status', LogbookEntry::STATUS_DRAFT)
                        ->whereNull('submitted_at')
                        ->lockForUpdate()
                        ->first();
                    abort_unless($entry && $request->user()->can('update', $entry), 404);
                    $this->lbRequireVersions($request, $entry, $data);
                    $this->lbAssertOperationUpdate($opId, $userId, (int) $entry->id, $updateFp($entry));

                    $old = array_values(array_filter($entry->riwayat_perbaikan ?? [], 'is_array'));
                    $rowsInput = $this->lbRowsInput($request, $data);
                    $fileUpload = $request->hasFile('lampiran');
                    $newFileVersion = (int) ($entry->file_version ?? 1);
                    if ($fileUpload) {
                        $this->lbRequireReplacementVersion($request, $entry, $data);
                        $old = $service->invalidateRowsForFileChange($old, $entry);
                        $newFileVersion++;
                        $entry->setAttribute('file_version', $newFileVersion);
                    }
                    // Draf endpoint wajib ber-PDF: tolak sebelum menulis apa pun.
                    if (! $fileUpload && blank($entry->lampiran_path)) {
                        throw ValidationException::withMessages(['lampiran' => 'Unggah file dulu.']);
                    }
                    $rows = $rowsInput !== null
                        ? $service->prepareRows($entry, $rowsInput, ['old' => $old, 'user_id' => $userId])
                        : $old;
                    $update = [
                        'content_version' => ((int) ($entry->content_version ?? 1)) + 1,
                        'file_version' => $newFileVersion,
                        'riwayat_perbaikan' => $rows ?: null,
                    ];
                    foreach (['tanggal_bimbingan', 'topik', 'progres_kendala'] as $key) {
                        if (array_key_exists($key, $data)) {
                            $update[$key] = $data[$key];
                        }
                    }
                    if (! empty($data['addressed_dosen_id'])) {
                        $update['dosen_id'] = $data['addressed_dosen_id'];
                    }
                    if ($opId && ! $entry->operation_id) {
                        $update['operation_id'] = $opId;
                        $update['operation_actor_id'] = $userId;
                        $update['operation_hash'] = $updateFp($entry);
                    }
                    $entry->update($update);
                    if ($fileUpload) {
                        $this->storeDraftLampiran($ta, $entry->fresh(), $request->file('lampiran'));
                    }

                    return $entry->fresh();
                }

                $new = $ta->entries()->create([
                    'dosen_id' => $data['addressed_dosen_id'] ?? $ta->pembimbing_1_id,
                    'tanggal_bimbingan' => $data['tanggal_bimbingan'],
                    'topik' => $data['topik'] ?? null,
                    'sesi_ke' => null,
                    'jenis' => LogbookEntry::JENIS_LOGBOOK,
                    'progres_kendala' => $data['progres_kendala'] ?? null,
                    'riwayat_perbaikan' => null,
                    'status' => LogbookEntry::STATUS_DRAFT,
                    'submitted_at' => null,
                    'content_version' => 1,
                    'file_version' => 1,
                    'operation_id' => $opId,
                    'operation_actor_id' => $opId ? $userId : null,
                    'operation_hash' => $opId ? $createFp : null,
                ]);
                $rowsInput = $this->lbRowsInput($request, $data);
                if ($rowsInput !== null) {
                    $rows = $service->prepareRows($new, $rowsInput, ['old' => [], 'user_id' => $userId]);
                    $new->update(['riwayat_perbaikan' => $rows ?: null]);
                }
                if ($request->hasFile('lampiran')) {
                    $this->storeDraftLampiran($ta, $new, $request->file('lampiran'));
                }

                return $new->fresh();
            });
        } catch (\App\Services\Logbook\LogbookConflictException $e) {
            $this->lbConflictNoEntry($request, $e->getMessage(), $draftId ? LogbookEntry::find($draftId) : null);
        } catch (UniqueConstraintViolationException $e) {
            $this->lbConflictNoEntry($request, 'Permintaan yang sama sedang diproses. Coba lagi.', $draftId ? LogbookEntry::find($draftId) : null);
        }

        return response()->json($this->lbState($entry, array_merge([
            'reused' => $reused,
        ], $this->lbUrls($entry))), $reused ? 200 : 201);
    }

    public function storeRevisiDraft(StoreRevisiRequest $request): JsonResponse
    {
        $ta = ProgramContext::resolve($request->user(), $request);
        abort_unless($ta, 403);

        $data = $request->validated();
        $service = $this->lbEvidence();
        $userId = (int) $request->user()->id;
        $opId = filled($data['operation_id'] ?? null) ? trim((string) $data['operation_id']) : null;
        $draftId = ! empty($data['draft_id']) ? (int) $data['draft_id'] : null;
        $parentId = ! empty($data['parent_entry_id']) ? (int) $data['parent_entry_id'] : null;

        $commonParts = [
            'ta_id' => (int) $ta->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'tanggal' => isset($data['tanggal_pengiriman']) ? (string) $data['tanggal_pengiriman'] : null,
            'progres' => $data['progres_kendala'] ?? null,
            'addressed_dosen_id' => isset($data['addressed_dosen_id']) ? (int) $data['addressed_dosen_id'] : null,
            'rows' => OperationFingerprint::rows($data['riwayat_perbaikan'] ?? []),
            'file_hash' => OperationFingerprint::fileHash($request->file('lampiran')),
        ];
        $createFp = $this->lbFingerprint(OperationFingerprint::ACTION_REVISI_DRAFT_CREATE, array_merge($commonParts, [
            'parent_id' => $parentId, 'entry_id' => null, 'content_version' => null, 'file_version' => null,
        ]));
        $updateFp = fn (LogbookEntry $entry) => $this->lbFingerprint(OperationFingerprint::ACTION_REVISI_UPDATE, array_merge($commonParts, [
            'parent_id' => $entry->parent_entry_id ? (int) $entry->parent_entry_id : $parentId,
            'entry_id' => (int) $entry->id,
            'content_version' => isset($data['content_version']) ? (int) $data['content_version'] : null,
            'file_version' => isset($data['file_version']) ? (int) $data['file_version'] : null,
        ]));

        $reused = false;
        try {
            $entry = DB::transaction(function () use ($request, $ta, $data, $service, $userId, $opId, $draftId, $parentId, $createFp, $updateFp, &$reused) {
                $ta = $this->lbLockProgram($ta);
                $this->lbAssertCanCreateNow($request, $ta, $data);

                if ($draftId) {
                    $entry = LogbookEntry::whereKey($draftId)
                        ->where('jenis', LogbookEntry::JENIS_REVISI)
                        ->lockForUpdate()
                        ->first();
                    abort_unless($entry && (int) $entry->mahasiswa_ta_id === (int) $ta->id, 404);
                    abort_unless($request->user()->can('update', $entry), 404);
                    abort_unless($entry->isEditable() && $entry->submitted_at === null, 404);
                    $this->lbRequireVersions($request, $entry, $data);
                    $this->lbAssertOperationUpdate($opId, $userId, (int) $entry->id, $updateFp($entry));

                    // Induk eksplisit wajib cocok; draf yatim boleh diikat sah di sini.
                    [$parent, $newlyBound] = $this->lbResolveRevisionParent($entry, $parentId, (int) $ta->id);

                    $old = array_values(array_filter($entry->riwayat_perbaikan ?? [], 'is_array'));
                    $rowsInput = $this->lbRowsInput($request, $data);
                    $fileUpload = $request->hasFile('lampiran');
                    $newFileVersion = (int) ($entry->file_version ?? 1);
                    if ($fileUpload) {
                        $this->lbRequireReplacementVersion($request, $entry, $data);
                        $old = $service->invalidateRowsForFileChange($old, $entry);
                        $newFileVersion++;
                        $entry->setAttribute('file_version', $newFileVersion);
                    }
                    if (! $fileUpload && blank($entry->lampiran_path)) {
                        throw ValidationException::withMessages(['lampiran' => 'File perbaikan wajib diunggah.']);
                    }
                    $rows = $rowsInput !== null
                        ? $service->prepareRows($entry, $rowsInput, ['old' => $old, 'user_id' => $userId])
                        : $old;
                    $update = [
                        'content_version' => ((int) ($entry->content_version ?? 1)) + 1,
                        'file_version' => $newFileVersion,
                        'riwayat_perbaikan' => $rows ?: null,
                    ];
                    foreach (['tanggal_pengiriman', 'progres_kendala'] as $key) {
                        if (array_key_exists($key, $data)) {
                            $update[$key] = $data[$key];
                        }
                    }
                    if (! empty($data['addressed_dosen_id'])) {
                        $update['dosen_id'] = $data['addressed_dosen_id'];
                    }
                    if ($parent) {
                        if ($newlyBound || ! $entry->parent_entry_id) {
                            $update['parent_entry_id'] = $parent->id;
                            $update['topik'] = $entry->topik ?? $parent->topik;
                        }
                        $update['revision_round'] = RevisionChain::expectedRound($parent);
                        if ($entry->review_source_cycle === null) {
                            $update['review_source_cycle'] = max(1, (int) ($parent->review_cycle ?? 1));
                        }
                    }
                    if ($opId && ! $entry->operation_id) {
                        $update['operation_id'] = $opId;
                        $update['operation_actor_id'] = $userId;
                        $update['operation_hash'] = $updateFp($entry);
                    }
                    $entry->update($update);
                    if ($parent && $parent->status === LogbookEntry::STATUS_REVISI) {
                        $parent->update(['status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS]);
                    }
                    if ($fileUpload) {
                        $this->storeDraftLampiran($ta, $entry->fresh(), $request->file('lampiran'));
                    }
                    $reused = true;

                    return $entry->fresh();
                }

                $opEntry = $this->lbReusableOperation($this->lbFindOperation($opId, $userId), $createFp, [
                    'program_id' => (int) $ta->id,
                    'jenis' => LogbookEntry::JENIS_REVISI,
                    'parent_id' => $parentId,
                    'file_hash' => OperationFingerprint::fileHash($request->file('lampiran')),
                ]);
                if ($opEntry) {
                    $reused = true;

                    return $opEntry->fresh();
                }

                $parent = $this->lbLockRevisionParentForCreate($parentId, (int) $ta->id);

                if (! $request->hasFile('lampiran')) {
                    throw ValidationException::withMessages(['lampiran' => 'File perbaikan wajib diunggah.']);
                }

                $new = $ta->entries()->create([
                    'parent_entry_id' => $parent?->id,
                    'revision_round' => RevisionChain::expectedRound($parent),
                    'sesi_ke' => null,
                    'jenis' => LogbookEntry::JENIS_REVISI,
                    'dosen_id' => $data['addressed_dosen_id']
                        ?? ($parent?->dosen_id ?: $parent?->reviewDosen()?->id ?: $ta->pembimbing_1_id),
                    'topik' => $parent?->topik,
                    'progres_kendala' => $data['progres_kendala'] ?? null,
                    'tanggal_pengiriman' => $data['tanggal_pengiriman'],
                    'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
                    'submitted_at' => null,
                    'content_version' => 1,
                    'file_version' => 1,
                    'review_source_cycle' => $parent ? max(1, (int) ($parent->review_cycle ?? 1)) : null,
                    'operation_id' => $opId,
                    'operation_actor_id' => $opId ? $userId : null,
                    'operation_hash' => $opId ? $createFp : null,
                ]);
                $rowsInput = $this->lbRowsInput($request, $data);
                if ($rowsInput !== null) {
                    $rows = $service->prepareRows($new, $rowsInput, ['old' => [], 'user_id' => $userId]);
                    $new->update(['riwayat_perbaikan' => $rows ?: null]);
                }
                if ($parent && $parent->status === LogbookEntry::STATUS_REVISI) {
                    $parent->update(['status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS]);
                }
                $this->storeDraftLampiran($ta, $new, $request->file('lampiran'));

                return $new->fresh();
            });
        } catch (\App\Services\Logbook\LogbookConflictException $e) {
            $this->lbConflictNoEntry($request, $e->getMessage(), $draftId ? LogbookEntry::find($draftId) : null);
        } catch (UniqueConstraintViolationException $e) {
            $this->lbConflictNoEntry($request, 'Permintaan yang sama sedang diproses. Coba lagi.', $draftId ? LogbookEntry::find($draftId) : null);
        }

        return response()->json($this->lbState($entry, array_merge([
            'reused' => $reused,
        ], $this->lbUrls($entry))), $reused ? 200 : 201);
    }

    private function lbSubmitFileIsSame(LogbookEntry $entry, $file): bool
    {
        if (! $entry->lampiran_path) {
            return false;
        }
        try {
            $stored = Storage::disk('local')->get($entry->lampiran_path);
            $uploaded = @file_get_contents($file->getRealPath());

            return is_string($stored) && is_string($uploaded)
                && hash('sha256', $stored) === hash('sha256', $uploaded);
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ------------------------------------------------------------ store revisi

    public function storeRevisi(StoreRevisiRequest $request): RedirectResponse|JsonResponse
    {
        $ta = ProgramContext::resolve($request->user(), $request);
        abort_unless($ta, 403);

        $data = $request->validated();
        $submit = $request->boolean('submit');
        $service = $this->lbEvidence();
        $userId = (int) $request->user()->id;
        $opId = filled($data['operation_id'] ?? null) ? trim((string) $data['operation_id']) : null;
        $draftId = ! empty($data['draft_id']) ? (int) $data['draft_id'] : null;
        $dataParentId = ! empty($data['parent_entry_id']) ? (int) $data['parent_entry_id'] : null;

        $commonParts = [
            'ta_id' => (int) $ta->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'tanggal' => isset($data['tanggal_pengiriman']) ? (string) $data['tanggal_pengiriman'] : null,
            'progres' => $data['progres_kendala'] ?? null,
            'addressed_dosen_id' => isset($data['addressed_dosen_id']) ? (int) $data['addressed_dosen_id'] : null,
            'addressed_comment_status' => OperationFingerprint::canonical($data['addressed_comment_status'] ?? []),
            'rows' => OperationFingerprint::rows($data['riwayat_perbaikan'] ?? []),
            'file_hash' => OperationFingerprint::fileHash($request->file('lampiran')),
            'submit' => $submit,
        ];
        $createFp = $this->lbFingerprint(OperationFingerprint::ACTION_REVISI_CREATE, array_merge($commonParts, [
            'parent_id' => $dataParentId, 'entry_id' => null, 'content_version' => null, 'file_version' => null,
        ]));
        $updateFp = fn (LogbookEntry $entry) => $this->lbFingerprint(OperationFingerprint::ACTION_REVISI_UPDATE, array_merge($commonParts, [
            'parent_id' => $entry->parent_entry_id ? (int) $entry->parent_entry_id : $dataParentId,
            'entry_id' => (int) $entry->id,
            'content_version' => isset($data['content_version']) ? (int) $data['content_version'] : null,
            'file_version' => isset($data['file_version']) ? (int) $data['file_version'] : null,
        ]));

        $reused = false;
        $parent = null;
        try {
            $entry = DB::transaction(function () use ($request, $ta, $data, $submit, $service, $userId, $opId, $draftId, $dataParentId, $createFp, $updateFp, &$reused, &$parent) {
                $ta = $this->lbLockProgram($ta);
                $this->lbAssertCanCreateNow($request, $ta, $data);

                if (! $draftId) {
                    $opEntry = $this->lbReusableOperation($this->lbFindOperation($opId, $userId), $createFp, [
                        'program_id' => (int) $ta->id,
                        'jenis' => LogbookEntry::JENIS_REVISI,
                        'parent_id' => $dataParentId,
                        'file_hash' => OperationFingerprint::fileHash($request->file('lampiran')),
                    ]);
                    if ($opEntry) {
                        $reused = true;

                        return $opEntry->fresh();
                    }
                }

                if ($draftId) {
                    $entry = LogbookEntry::whereKey($draftId)
                        ->where('jenis', LogbookEntry::JENIS_REVISI)
                        ->lockForUpdate()
                        ->first();
                    abort_unless($entry && (int) $entry->mahasiswa_ta_id === (int) $ta->id, 404);
                    abort_unless($request->user()->can('update', $entry), 404);
                    abort_unless($entry->isEditable() && $entry->submitted_at === null, 404);
                    $this->lbRequireVersions($request, $entry, $data);
                    $this->lbAssertOperationUpdate($opId, $userId, (int) $entry->id, $updateFp($entry));

                    if ($submit && $request->hasFile('lampiran')
                        && ! $this->lbSubmitFileIsSame($entry, $request->file('lampiran'))) {
                        throw ValidationException::withMessages([
                            'lampiran' => 'Simpan PDF baru sebagai draf, tandai ulang, lalu kirim.',
                        ]);
                    }

                    // Kunci induk setelah entri terkunci; ID eksplisit wajib cocok.
                    [$parent, $newlyBound] = $this->lbResolveRevisionParent($entry, $dataParentId, (int) $ta->id);

                    $old = array_values(array_filter($entry->riwayat_perbaikan ?? [], 'is_array'));
                    $rowsInput = $this->lbRowsInput($request, $data);
                    $fileUpload = $request->hasFile('lampiran') && ! $submit;
                    $newFileVersion = (int) ($entry->file_version ?? 1);
                    if ($fileUpload) {
                        $this->lbRequireReplacementVersion($request, $entry, $data);
                        $old = $service->invalidateRowsForFileChange($old, $entry);
                        $newFileVersion++;
                        $entry->setAttribute('file_version', $newFileVersion);
                    }

                    $dosenId = $data['addressed_dosen_id']
                        ?? ($entry->dosen_id ?: ($parent?->dosen_id ?: ($parent?->reviewDosen()?->id ?: $ta->pembimbing_1_id)));
                    $final = [
                        'dosen_id' => $dosenId,
                        'topik' => $parent?->topik ?? $entry->topik,
                        'progres_kendala' => $data['progres_kendala'] ?? null,
                        'tanggal_pengiriman' => $data['tanggal_pengiriman'],
                        'file_version' => $newFileVersion,
                    ];
                    if ($parent && ! $entry->parent_entry_id) {
                        $final['parent_entry_id'] = $parent->id;
                    }
                    if ($parent) {
                        $final['revision_round'] = RevisionChain::expectedRound($parent);
                        if ($entry->review_source_cycle === null) {
                            $final['review_source_cycle'] = max(1, (int) ($parent->review_cycle ?? 1));
                        }
                    }
                    $entry->fill($final);

                    if ($submit) {
                        $entry->setRelation('mahasiswaTa', $ta);
                        $service->assertSubmissionGuard($entry, ['parent' => $parent]);
                        $rows = $service->prepareRows($entry, $rowsInput ?? $old, [
                            'for_submit' => true, 'old' => $old, 'user_id' => $userId,
                        ]);
                        $service->validateSubmission($entry, $rows, $userId);
                        $rows = $service->rowsForSubmittedEntry($entry, $rows);
                        $final['status'] = LogbookEntry::STATUS_SUBMITTED;
                        $final['submitted_at'] = now();
                    } else {
                        $rows = $rowsInput !== null
                            ? $service->prepareRows($entry, $rowsInput, ['old' => $old, 'user_id' => $userId])
                            : $old;
                        $final['status'] = LogbookEntry::STATUS_REVISION_IN_PROGRESS;
                        $final['submitted_at'] = null;
                    }
                    $final['riwayat_perbaikan'] = $rows ?: null;
                    $final['content_version'] = ((int) ($entry->content_version ?? 1)) + 1;
                    if ($opId && ! $entry->operation_id) {
                        $final['operation_id'] = $opId;
                        $final['operation_actor_id'] = $userId;
                        $final['operation_hash'] = $updateFp($entry);
                    }
                    $entry->update($final);

                    if ($parent && $parent->status === LogbookEntry::STATUS_REVISI) {
                        $parent->update(['status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS]);
                    }

                    if ($fileUpload) {
                        $this->storeDraftLampiran($ta, $entry->fresh(), $request->file('lampiran'));
                    }
                    if ($submit && $parent) {
                        $rawStatus = $data['addressed_comment_status'] ?? [];
                        $commentIds = collect(is_array($rawStatus) ? $rawStatus : [])
                            ->filter()
                            ->keys()
                            ->map(fn ($k) => (int) $k)
                            ->filter()
                            ->values();
                        if ($commentIds->isNotEmpty()) {
                            // Hanya sumber sah masukan dosen aktif pada versi
                            // berlaku; bukan milik mahasiswa, versi lama, atau resolved.
                            $validIds = $parent->comments()
                                ->with('user')
                                ->visibleTo($request->user())
                                ->whereIn('id', $commentIds->all())
                                ->where('resolution_status', '!=', PdfComment::STATUS_RESOLVED)
                                ->get()
                                ->filter(fn (PdfComment $c) => $service->isSourceCommentValid($c, $parent, true))
                                ->map(fn (PdfComment $c) => (int) $c->id)
                                ->values()
                                ->all();
                            if ($validIds !== []) {
                                $parent->comments()->whereIn('id', $validIds)->update([
                                    'resolution_status' => PdfComment::STATUS_ADDRESSED,
                                    'is_resolved' => false,
                                ]);
                            }
                        }
                    }

                    return $entry->fresh();
                }

                // Tanpa draft_id: draf revisi baru.
                $parent = $this->lbLockRevisionParentForCreate($dataParentId, (int) $ta->id);

                if ($submit) {
                    throw ValidationException::withMessages([
                        'lampiran' => 'Simpan PDF baru sebagai draf, tandai ulang, lalu kirim.',
                    ]);
                }

                $new = $ta->entries()->create([
                    'parent_entry_id' => $parent?->id,
                    'revision_round' => RevisionChain::expectedRound($parent),
                    'sesi_ke' => null,
                    'jenis' => LogbookEntry::JENIS_REVISI,
                    'dosen_id' => $data['addressed_dosen_id']
                        ?? ($parent?->dosen_id ?: $parent?->reviewDosen()?->id ?: $ta->pembimbing_1_id),
                    'topik' => $parent?->topik,
                    'progres_kendala' => $data['progres_kendala'] ?? null,
                    'tanggal_pengiriman' => $data['tanggal_pengiriman'],
                    'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
                    'submitted_at' => null,
                    'content_version' => 1,
                    'file_version' => 1,
                    'review_source_cycle' => $parent ? max(1, (int) ($parent->review_cycle ?? 1)) : null,
                    'operation_id' => $opId,
                    'operation_actor_id' => $opId ? $userId : null,
                    'operation_hash' => $opId ? $createFp : null,
                ]);
                $rowsInput = $this->lbRowsInput($request, $data);
                if ($rowsInput !== null) {
                    $rows = $service->prepareRows($new, $rowsInput, ['old' => [], 'user_id' => $userId]);
                    $new->update(['riwayat_perbaikan' => $rows ?: null]);
                }
                if ($parent && $parent->status === LogbookEntry::STATUS_REVISI) {
                    $parent->update(['status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS]);
                }
                if ($request->hasFile('lampiran')) {
                    $this->storeDraftLampiran($ta, $new, $request->file('lampiran'));
                }

                return $new->fresh();
            });
        } catch (\App\Services\Logbook\LogbookConflictException $e) {
            $this->lbConflictNoEntry($request, $e->getMessage(), $draftId ? LogbookEntry::find($draftId) : null);
        } catch (UniqueConstraintViolationException $e) {
            $this->lbConflictNoEntry($request, 'Permintaan yang sama sedang diproses. Coba lagi.', $draftId ? LogbookEntry::find($draftId) : null);
        }

        if (! $reused) {
            if (! empty($entry->riwayat_perbaikan)) {
                $this->generateCatatanPerbaikanPdf($entry);
            }
        }

        $recipient = $entry->reviewDosen();
        $recipientRole = $recipient ? $ta->dosenRoleLabel($recipient) : null;
        if ($submit && ! $reused) {
            $this->lbNotifySubmitted($entry, $recipientRole);
        }

        if ($reused) {
            if ($request->expectsJson()) {
                return response()->json($this->lbState($entry, array_merge(['reused' => true], $this->lbUrls($entry))));
            }

            return redirect()->route('logbook.index')->with('success', 'Permintaan yang sama sudah tersimpan.');
        }

        if ($request->expectsJson()) {
            return response()->json($this->lbState($entry, array_merge([
                'draft' => ! $submit,
            ], $this->lbUrls($entry))));
        }

        if ($submit) {
            $recipientLabel = $recipient
                ? (($recipientRole ? $recipientRole.' — ' : '').$recipient->name)
                : 'dosen';

            return redirect()->route('logbook.show', $entry)
                ->with('success', 'Entri revisi dikirim ke '.$recipientLabel.'.');
        }

        return redirect()->route('logbook.edit', $entry)
            ->with('success', 'Draf tersimpan. Buka PDF, tandai, lalu salin.');
    }

    // ------------------------------------------------------------ update/remove

    public function update(UpdateLogbookEntryRequest $request, LogbookEntry $logbook): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        if ($request->boolean('submit')) {
            throw ValidationException::withMessages([
                'submit' => 'Gunakan tombol/endpoint kirim (POST /logbook/{id}/submit) untuk mengirim entri.',
            ]);
        }

        $service = $this->lbEvidence();
        $userId = (int) $request->user()->id;
        $taId = (int) $logbook->mahasiswa_ta_id;

        try {
            $result = DB::transaction(function () use ($request, $logbook, $data, $service, $userId, $taId) {
                MahasiswaTa::whereKey($taId)->lockForUpdate()->first();
                $fresh = LogbookEntry::whereKey($logbook->id)->lockForUpdate()->firstOrFail();
                abort_unless((int) $fresh->mahasiswa_ta_id === $taId, 404);
                abort_unless($request->user()->can('update', $fresh), 403);
                $this->lbRequireVersions($request, $fresh, $data);

                // Simpan draf revisi tunduk pada aturan rantai yang sama:
                // induk sah, tanpa siklus, dan putaran = induk + 1.
                $revisionParent = null;
                if ($fresh->jenis === LogbookEntry::JENIS_REVISI) {
                    [$revisionParent] = $this->lbResolveRevisionParent($fresh, null, $taId);
                }

                $old = array_values(array_filter($fresh->riwayat_perbaikan ?? [], 'is_array'));
                $rowsInput = $this->lbRowsInput($request, $data);
                $fileUpload = $request->hasFile('lampiran');
                $newFileVersion = (int) ($fresh->file_version ?? 1);
                if ($fileUpload) {
                    $this->lbRequireReplacementVersion($request, $fresh, $data);
                    $old = $service->invalidateRowsForFileChange($old, $fresh);
                    $newFileVersion++;
                    $fresh->setAttribute('file_version', $newFileVersion);
                }

                $rows = $rowsInput !== null
                    ? $service->prepareRows($fresh, $rowsInput, ['old' => $old, 'user_id' => $userId])
                    : $old;

                $update = [
                    'content_version' => ((int) ($fresh->content_version ?? 1)) + 1,
                    'file_version' => $newFileVersion,
                ];
                $resolvedCount = 0;
                if ($fresh->jenis === LogbookEntry::JENIS_REVISI) {
                    $update['tanggal_pengiriman'] = $data['tanggal_pengiriman'];
                    $update['progres_kendala'] = $data['progres_kendala'] ?? null;
                    $update['riwayat_perbaikan'] = $rows ?: null;
                    if ($revisionParent) {
                        $expectedRound = RevisionChain::expectedRound($revisionParent);
                        if ((int) ($fresh->revision_round ?? 0) !== (int) $expectedRound) {
                            $update['revision_round'] = $expectedRound;
                        }
                    }
                } else {
                    $update['tanggal_bimbingan'] = $data['tanggal_bimbingan'];
                    $update['topik'] = $data['topik'];
                    $update['progres_kendala'] = $data['progres_kendala'] ?? null;
                    if ($rowsInput !== null || $fileUpload) {
                        $update['riwayat_perbaikan'] = $rows ?: null;
                    }
                }

                if ($fileUpload) {
                    $oldPath = $fresh->lampiran_path;
                    $newPath = $this->storeUniqueFile($request->file('lampiran'), 'lampiran', $fresh->id);
                    try {
                        $update['lampiran_path'] = $newPath;
                        $update['lampiran_original_name'] = $request->file('lampiran')->getClientOriginalName();
                        $update['lampiran_size'] = $request->file('lampiran')->getSize();
                        $fresh->update($update);
                        $resolvedCount = $this->resolveCommentsForType($fresh, PdfComment::FILE_TYPE_DRAFT);
                        $this->logAttachmentChange($fresh, 'lampiran_path', $oldPath, $newPath, $resolvedCount);
                    } catch (\Throwable $e) {
                        // Jangan tinggalkan file yatim bila penyimpanan gagal.
                        Storage::disk('local')->delete($newPath);
                        throw $e;
                    }
                } else {
                    $fresh->update($update);
                }

                return ['entry' => $fresh->fresh(), 'resolved' => $resolvedCount];
            });
        } catch (\App\Services\Logbook\LogbookConflictException $e) {
            $this->lbConflict($request, $logbook, $e->getMessage());
        }

        $fresh = $result['entry'];
        $resolvedCount = $result['resolved'];
        if (! empty($fresh->riwayat_perbaikan)) {
            $this->generateCatatanPerbaikanPdf($fresh);
        }

        if ($request->expectsJson()) {
            return response()->json($this->lbState($fresh, array_merge([
                'entry_id' => $fresh->id,
                'draft' => $fresh->submitted_at === null,
            ], $this->lbUrls($fresh))));
        }

        return redirect()->route('logbook.show', $fresh)
            ->with('success', $resolvedCount > 0
                ? "Entri berhasil diperbarui. {$resolvedCount} komentar PDF di-resolve otomatis karena file diganti."
                : 'Entri berhasil diperbarui.');
    }

    public function removeLampiran(Request $request, LogbookEntry $logbook): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'content_version' => ['sometimes', 'integer', 'min:1'],
            'file_version' => ['sometimes', 'integer', 'min:1'],
        ]);

        $service = $this->lbEvidence();
        try {
            $result = DB::transaction(function () use ($request, $logbook, $service, $validated) {
                MahasiswaTa::whereKey($logbook->mahasiswa_ta_id)->lockForUpdate()->first();
                $fresh = LogbookEntry::whereKey($logbook->id)->lockForUpdate()->firstOrFail();
                abort_unless($request->user()?->can('update', $fresh), 403);
                abort_unless($fresh->isEditable() && $fresh->submitted_at === null, 403);
                if ($fresh->jenis === LogbookEntry::JENIS_REVISI) {
                    throw ValidationException::withMessages([
                        'lampiran' => 'Entri revisi wajib memiliki file perbaikan. Gunakan "Ganti" untuk mengganti file.',
                    ]);
                }
                $this->lbRequireVersions($request, $fresh, $validated);
                $this->lbRequireReplacementVersion($request, $fresh, $validated);

                $oldPath = $fresh->lampiran_path;
                $rows = array_values(array_filter($fresh->riwayat_perbaikan ?? [], 'is_array'));
                $rows = $service->invalidateRowsForFileChange($rows, $fresh);
                $fresh->update([
                    'lampiran_path' => null,
                    'lampiran_original_name' => null,
                    'lampiran_size' => null,
                    'file_version' => ((int) ($fresh->file_version ?? 1)) + 1,
                    'content_version' => ((int) ($fresh->content_version ?? 1)) + 1,
                    'riwayat_perbaikan' => $rows ?: null,
                ]);
                $resolved = $this->resolveCommentsForType($fresh, PdfComment::FILE_TYPE_DRAFT);

                return ['entry' => $fresh->fresh(), 'resolved' => $resolved, 'old' => $oldPath];
            });
        } catch (\App\Services\Logbook\LogbookConflictException $e) {
            $this->lbConflict($request, $logbook, $e->getMessage());
        }

        $this->logAttachmentChange($result['entry'], 'lampiran_path', $result['old'], null, $result['resolved']);

        if ($request->expectsJson()) {
            return response()->json($this->lbState($result['entry'], array_merge(['ok' => true], $this->lbUrls($result['entry']))));
        }

        return back()->with('success', 'Lampiran dihapus. Teks kartu dipertahankan untuk ditautkan ulang.');
    }

    // ------------------------------------------------------------ submit

    public function submit(Request $request, LogbookEntry $logbook): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'content_version' => ['sometimes', 'integer', 'min:1'],
            'file_version' => ['sometimes', 'integer', 'min:1'],
            'parent_entry_id' => ['nullable', 'integer', 'min:1'],
            'confirm_new_despite_revision' => ['nullable', 'boolean'],
            'operation_id' => ['nullable', 'string', 'max:100', 'not_in:0'],
        ]);

        $service = $this->lbEvidence();
        $userId = (int) $request->user()->id;
        $explicitParent = isset($validated['parent_entry_id']) ? (int) $validated['parent_entry_id'] : null;
        $opId = filled($validated['operation_id'] ?? null) ? trim((string) $validated['operation_id']) : null;
        $reused = false;

        try {
            $entry = DB::transaction(function () use ($request, $logbook, $service, $userId, $validated, $explicitParent, $opId, &$reused) {
                // Urutan kunci konsisten: program -> entri -> induk/putaran.
                $entryPreview = LogbookEntry::findOrFail($logbook->id);
                $ta = MahasiswaTa::whereKey($entryPreview->mahasiswa_ta_id)->lockForUpdate()->firstOrFail();
                $fresh = LogbookEntry::whereKey($logbook->id)->lockForUpdate()->firstOrFail();
                $fresh->setRelation('mahasiswaTa', $ta);

                // Replay kirim dengan operation_id yang sama setelah sukses:
                // kembalikan keadaan yang sama tanpa mutasi, versi, atau notifikasi baru.
                if ($opId !== null && $fresh->submitted_at !== null && $fresh->status === LogbookEntry::STATUS_SUBMITTED) {
                    $fp = $this->lbFingerprint(OperationFingerprint::ACTION_LOGBOOK_SUBMIT, [
                        'entry_id' => (int) $fresh->id,
                        'parent_entry_id' => $explicitParent,
                    ]);
                    if ((int) ($fresh->operation_actor_id ?? 0) === $userId
                        && is_string($fresh->operation_id) && hash_equals($fresh->operation_id, $opId)
                        && $this->lbOperationMatches($fresh, $fp)) {
                        if ($this->lbSubmitContentDiffers($request, $fresh)) {
                            $this->lbAlreadySubmittedConflict($request, $fresh);
                        }
                        $reused = true;

                        return $fresh;
                    }
                }

                abort_unless($request->user()->can('submit', $fresh), 403);
                abort_unless($fresh->isEditable() && $fresh->submitted_at === null, 403);
                $this->lbRequireVersions($request, $fresh, $validated);

                // Induk selalu dibaca dari bunyi entri terkunci; ID eksplisit wajib cocok.
                $parent = null;
                if ($fresh->jenis === LogbookEntry::JENIS_REVISI) {
                    if ($explicitParent !== null && (int) $fresh->parent_entry_id !== $explicitParent) {
                        throw ValidationException::withMessages([
                            'parent_entry_id' => 'Entri induk pada permintaan tidak sama dengan entri yang dijawab draf ini.',
                        ]);
                    }
                    $parent = $fresh->parent_entry_id
                        ? LogbookEntry::whereKey($fresh->parent_entry_id)->lockForUpdate()->first()
                        : null;
                } elseif ($explicitParent !== null) {
                    throw ValidationException::withMessages([
                        'parent_entry_id' => 'Entri logbook tidak memiliki entri induk revisi.',
                    ]);
                }

                if ($fresh->jenis === LogbookEntry::JENIS_LOGBOOK && ! $fresh->sesi_ke) {
                    $fresh->sesi_ke = (int) $ta->entries()
                        ->where('jenis', LogbookEntry::JENIS_LOGBOOK)
                        ->max('sesi_ke') + 1;
                }

                $contentFields = $this->lbSubmitContentFields($request, $fresh, $ta);
                foreach ($contentFields as $column => $value) {
                    $fresh->setAttribute($column, $value);
                }

                $fresh->setRelation('mahasiswaTa', $ta);
                $service->assertSubmissionGuard($fresh, [
                    'confirm_new' => $request->boolean('confirm_new_despite_revision'),
                    'parent' => $parent,
                ]);

                $rows = $service->prepareRows($fresh, $fresh->riwayat_perbaikan ?? [], [
                    'for_submit' => true,
                    'old' => $fresh->riwayat_perbaikan ?? [],
                    'user_id' => $userId,
                ]);
                $service->validateSubmission($fresh, $rows, $userId);
                $rows = $service->rowsForSubmittedEntry($fresh, $rows);

                $update = [
                    'status' => LogbookEntry::STATUS_SUBMITTED,
                    'submitted_at' => now(),
                    'sesi_ke' => $fresh->sesi_ke,
                    'riwayat_perbaikan' => $rows ?: null,
                    'content_version' => ((int) ($fresh->content_version ?? 1)) + 1,
                ];
                foreach ($contentFields as $column => $value) {
                    $update[$column] = $value;
                }
                if ($opId !== null) {
                    $update['operation_id'] = $opId;
                    $update['operation_actor_id'] = $userId;
                    $update['operation_hash'] = $this->lbFingerprint(OperationFingerprint::ACTION_LOGBOOK_SUBMIT, [
                        'entry_id' => (int) $fresh->id,
                        'parent_entry_id' => $explicitParent,
                    ]);
                }
                $fresh->update($update);

                if ($fresh->jenis === LogbookEntry::JENIS_REVISI && $parent) {
                    $parent->update(['status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS]);
                }

                return $fresh->fresh();
            });
        } catch (\App\Services\Logbook\LogbookConflictException $e) {
            $this->lbConflict($request, $logbook, $e->getMessage());
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                throw $e;
            }

            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        if (! $reused) {
            if ($entry->jenis === LogbookEntry::JENIS_REVISI && ! empty($entry->riwayat_perbaikan)) {
                $this->bestEffort(fn () => $this->generateCatatanPerbaikanPdf($entry));
            }
            $this->lbNotifySubmitted($entry);
        }

        if ($request->expectsJson()) {
            return response()->json($this->lbState($entry, array_merge([
                'draft' => false,
                'reused' => $reused,
            ], $this->lbUrls($entry))));
        }

        return back()->with('success', 'Entri dikirim ke dosen.');
    }

    /**
     * Validasi field isi formulir opsional pada submit sesuai jenis entri.
     * Field yang tidak dikirim tidak divalidasi dan tidak mengubah apa pun;
     * field milik jenis entri lain diabaikan.
     *
     * @return array<string, mixed> kolom entri yang perlu diperbarui
     */
    private function lbSubmitContentFields(Request $request, LogbookEntry $entry, MahasiswaTa $ta): array
    {
        $rules = [];
        $messages = [];
        $allowedDosenIds = $ta->allDosenIds();
        $isLogbook = $entry->jenis === LogbookEntry::JENIS_LOGBOOK;
        $isRevisi = $entry->jenis === LogbookEntry::JENIS_REVISI;

        if ($isLogbook || $isRevisi) {
            if ($request->exists('progres_kendala')) {
                $rules['progres_kendala'] = ['nullable', 'string', 'max:500'];
                $messages['progres_kendala.max'] = $isLogbook
                    ? 'Pesan untuk dosen maksimal 500 karakter.'
                    : 'Pesan maks. 500 huruf.';
            }
            if ($request->exists('addressed_dosen_id')) {
                $rules['addressed_dosen_id'] = ['nullable', \Illuminate\Validation\Rule::in($allowedDosenIds)];
                $messages['addressed_dosen_id.in'] = 'Pilih pembimbing atau penguji programmu.';
            }
        }

        if ($isLogbook) {
            if ($request->exists('topik')) {
                $rules['topik'] = ['required', 'string', 'max:255'];
                $messages['topik.required'] = 'Isi topik.';
            }
            if ($request->exists('tanggal_bimbingan')) {
                $rules['tanggal_bimbingan'] = ['required', 'date', 'before_or_equal:today'];
                $messages['tanggal_bimbingan.required'] = 'Isi tanggal bimbingan.';
                $messages['tanggal_bimbingan.before_or_equal'] = 'Tanggal jangan hari esok.';
            }
        } elseif ($isRevisi) {
            if ($request->exists('tanggal_pengiriman')) {
                $rules['tanggal_pengiriman'] = ['required', 'date', 'before_or_equal:today'];
                $messages['tanggal_pengiriman.required'] = 'Isi tanggal kirim.';
                $messages['tanggal_pengiriman.before_or_equal'] = 'Tanggal jangan hari esok.';
            }
        }

        if ($rules === []) {
            return [];
        }

        $data = validator($request->all(), $rules, $messages)->validate();
        $fields = [];

        if (($isLogbook || $isRevisi) && $request->exists('progres_kendala')) {
            $value = $data['progres_kendala'] ?? null;
            $fields['progres_kendala'] = $value === '' ? null : $value;
        }
        if ($isLogbook) {
            if ($request->exists('topik')) {
                $fields['topik'] = $data['topik'];
            }
            if ($request->exists('tanggal_bimbingan')) {
                $fields['tanggal_bimbingan'] = $data['tanggal_bimbingan'];
            }
        } elseif ($isRevisi && $request->exists('tanggal_pengiriman')) {
            $fields['tanggal_pengiriman'] = $data['tanggal_pengiriman'];
        }
        if (($isLogbook || $isRevisi) && $request->exists('addressed_dosen_id')
            && filled($data['addressed_dosen_id'] ?? null)) {
            $fields['dosen_id'] = (int) $data['addressed_dosen_id'];
        }

        return $fields;
    }

    private function lbAlreadySubmittedConflict(Request $request, LogbookEntry $entry): never
    {
        $message = ($entry->jenis === LogbookEntry::JENIS_REVISI ? 'Revisi ini' : 'Logbook ini')
            .' sudah terkirim. Perubahan terakhir Anda tidak ikut tersimpan.';

        if ($request->expectsJson()) {
            throw new HttpResponseException(response()->json([
                'code' => 'already_submitted',
                'message' => $message,
                'show_url' => route('logbook.show', $entry, false),
            ], 409));
        }

        throw new HttpResponseException(back()->with('error', $message));
    }

    private function lbSubmitContentDiffers(Request $request, LogbookEntry $entry): bool
    {
        $isLogbook = $entry->jenis === LogbookEntry::JENIS_LOGBOOK;
        $isRevisi = $entry->jenis === LogbookEntry::JENIS_REVISI;
        $sent = [];

        if ($isLogbook || $isRevisi) {
            if ($request->exists('progres_kendala')) {
                $sent['progres_kendala'] = $this->lbNormalizeSubmitText($request->input('progres_kendala'));
            }
            if ($request->exists('addressed_dosen_id') && filled($request->input('addressed_dosen_id'))) {
                $rawRecipient = $request->input('addressed_dosen_id');
                $sent['dosen_id'] = is_numeric($rawRecipient) ? (int) $rawRecipient : $rawRecipient;
            }
        }

        if ($isLogbook) {
            if ($request->exists('topik')) {
                $sent['topik'] = $this->lbNormalizeSubmitText($request->input('topik'));
            }
            if ($request->exists('tanggal_bimbingan')) {
                $sent['tanggal_bimbingan'] = $this->lbNormalizeSubmitDate($request->input('tanggal_bimbingan'));
            }
        } elseif ($isRevisi && $request->exists('tanggal_pengiriman')) {
            $sent['tanggal_pengiriman'] = $this->lbNormalizeSubmitDate($request->input('tanggal_pengiriman'));
        }

        foreach ($sent as $column => $value) {
            $stored = match ($column) {
                'progres_kendala', 'topik' => $this->lbNormalizeSubmitText($entry->getAttribute($column)),
                'tanggal_bimbingan', 'tanggal_pengiriman' => $this->lbNormalizeSubmitDate($entry->getAttribute($column)),
                'dosen_id' => $entry->getAttribute('dosen_id') === null ? null : (int) $entry->getAttribute('dosen_id'),
                default => $entry->getAttribute($column),
            };
            if ($value !== $stored) {
                return true;
            }
        }

        return false;
    }

    private function lbNormalizeSubmitText(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = trim(is_scalar($value) ? (string) $value : '');

        return $text === '' ? null : $text;
    }

    private function lbNormalizeSubmitDate(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        $text = trim(is_scalar($value) ? (string) $value : '');
        if ($text === '') {
            return null;
        }
        try {
            return \Illuminate\Support\Carbon::parse($text)->format('Y-m-d');
        } catch (\Throwable $e) {
            return $text;
        }
    }

    // ------------------------------------------------------------ annotations

    public function storeComment(Request $request, LogbookEntry $logbook): JsonResponse
    {
        $this->authorize('view', $logbook);
        $validated = $request->validate(\App\Support\Logbook\ReviewEvidenceRules::annotationRules());

        $service = $this->lbEvidence();
        $userId = (int) $request->user()->id;
        $fileType = $validated['file_type'];
        $opId = filled($validated['operation_id'] ?? null) ? trim((string) $validated['operation_id']) : null;

        try {
            $result = DB::transaction(function () use ($request, $logbook, $validated, $service, $userId, $fileType, $opId) {
                MahasiswaTa::whereKey($logbook->mahasiswa_ta_id)->lockForUpdate()->first();
                $entry = LogbookEntry::whereKey($logbook->id)->lockForUpdate()->firstOrFail();
                abort_unless($request->user()->can('view', $entry), 403);

                $memberIds = $service->memberIds($entry);
                $isMember = in_array($userId, $memberIds, true) && ! $request->user()->isDosen();
                $isStudentEvidence = $isMember && $fileType === PdfComment::FILE_TYPE_DRAFT;
                abort_unless(
                    $isMember || app(\App\Policies\LogbookEntryPolicy::class)->participates($request->user(), $entry),
                    403,
                    'Hanya pembimbing, penguji, atau penerima entri yang dapat menambah catatan.'
                );

                if ($isStudentEvidence) {
                    abort_unless(
                        $request->user()->can('update', $entry) && $entry->isEditable() && $entry->submitted_at === null,
                        403,
                        'Bukti yang sudah terkirim tidak dapat ditambah atau diubah.'
                    );
                } elseif ($isMember && ! $entry->isEditable()) {
                    // Izin diskusi tidak boleh berubah hanya karena field versi dikirim.
                    abort(403, 'Entri tidak dapat diubah.');
                }

                $norm = $service->normalizeAnnotationInput($validated, $entry, $fileType);

                $fingerprint = $this->lbFingerprint(OperationFingerprint::ACTION_ANNOTATION_CREATE, [
                    'entry_id' => (int) $entry->id,
                    'file_type' => $fileType,
                    'content_version' => isset($validated['content_version']) ? (int) $validated['content_version'] : null,
                    'file_version' => isset($validated['file_version']) ? (int) $validated['file_version'] : null,
                    'text' => $norm['text'],
                    'page' => $norm['page'],
                    'x1' => $norm['x1'], 'y1' => $norm['y1'], 'x2' => $norm['x2'], 'y2' => $norm['y2'],
                    'kategori' => $validated['kategori'] ?? null,
                    'row_id' => $validated['row_id'] ?? null,
                ]);

                if ($opId) {
                    $existing = PdfComment::where('user_id', $userId)
                        ->where('operation_id', $opId)
                        ->lockForUpdate()
                        ->first();
                    if ($existing) {
                        // Retry persis (kedua versi asli) setelah respons hilang:
                        // hasil sama tanpa mutasi, kartu, versi, atau notifikasi baru.
                        if ((int) $existing->logbook_entry_id !== (int) $entry->id
                            || $existing->file_type !== $fileType
                            || ! (is_string($existing->operation_hash) && $existing->operation_hash !== ''
                                && hash_equals($existing->operation_hash, $fingerprint))) {
                            throw new \App\Services\Logbook\LogbookConflictException('operation_id sudah dipakai untuk isi anotasi lain.');
                        }
                        $originalContent = isset($validated['content_version']) ? (int) $validated['content_version'] : null;
                        $originalFile = isset($validated['file_version']) ? (int) $validated['file_version'] : null;
                        if ($originalFile !== null && (int) $entry->file_version !== $originalFile) {
                            throw new \App\Services\Logbook\LogbookConflictException(LogbookEntry::FILE_VERSION_CONFLICT_MESSAGE);
                        }
                        if ($isStudentEvidence && $originalContent === null) {
                            throw new \App\Services\Logbook\LogbookConflictException(LogbookEntry::STALE_VERSION_MESSAGE);
                        }
                        if (($isStudentEvidence || $fileType === PdfComment::FILE_TYPE_DRAFT) && blank($entry->lampiran_path)) {
                            throw new \App\Services\Logbook\LogbookConflictException(LogbookEntry::STALE_VERSION_MESSAGE);
                        }
                        if ($isStudentEvidence) {
                            $expectedNow = $originalContent + 1;
                            if ((int) $entry->file_version !== (int) $existing->file_version
                                || (int) $entry->content_version !== $expectedNow) {
                                throw new \App\Services\Logbook\LogbookConflictException(LogbookEntry::STALE_VERSION_MESSAGE);
                            }
                        } else {
                            if ((int) $entry->file_version !== (int) $existing->file_version) {
                                throw new \App\Services\Logbook\LogbookConflictException(LogbookEntry::FILE_VERSION_CONFLICT_MESSAGE);
                            }
                            if ($originalContent !== null && (int) $entry->content_version !== $originalContent) {
                                throw new \App\Services\Logbook\LogbookConflictException(LogbookEntry::STALE_VERSION_MESSAGE);
                            }
                        }
                        $existingRow = null;
                        foreach (($entry->riwayat_perbaikan ?? []) as $row) {
                            if (is_array($row) && (int) ($row['anotasi_comment_id'] ?? 0) === (int) $existing->id) {
                                $existingRow = $row;
                                break;
                            }
                        }

                        return ['comment' => $existing, 'row' => $existingRow, 'entry' => $entry, 'existing' => true, 'notify' => []];
                    }
                }

                if ($isStudentEvidence) {
                    $this->lbRequireVersions($request, $entry, $validated);
                    if (blank($entry->lampiran_path)) {
                        throw ValidationException::withMessages(['lampiran' => 'Unggah PDF versi aktif sebelum menandai.']);
                    }
                } elseif (array_key_exists('content_version', $validated) || array_key_exists('file_version', $validated)) {
                    $this->lbAssertVersions($request, $entry, $validated, true);
                }

                $comment = new PdfComment([
                    'user_id' => $userId,
                    'file_type' => $fileType,
                    'operation_id' => $opId,
                    'operation_hash' => $opId ? $fingerprint : null,
                    'file_version' => $service->currentFileVersion($entry),
                ]);
                $comment->payload = $norm['payload'];
                $comment->comment = $norm['text'];
                $comment->page_number = $norm['page'];
                $comment->pos_x = $norm['x1'];
                $comment->pos_y = $norm['y1'];
                $comment->x2 = $norm['x2'];
                $comment->y2 = $norm['y2'];
                $comment->is_resolved = false;
                $comment->resolution_status = PdfComment::STATUS_OPEN;

                $entry->comments()->save($comment);

                $row = null;
                if ($isStudentEvidence) {
                    $auto = $service->autoCreateCardForAnnotation(
                        $entry,
                        $comment,
                        $validated['kategori'] ?? null,
                        $validated['row_id'] ?? null
                    );
                    $row = $auto['row'];
                    $entry->update([
                        'riwayat_perbaikan' => $auto['rows'] ?: null,
                        'content_version' => ((int) ($entry->content_version ?? 1)) + 1,
                    ]);
                }
                $comment->refresh();

                $notifyTargets = [];
                if ($entry->submitted_at !== null) {
                    if ($ownerId = $entry->mahasiswaTa?->user_id) {
                        $notifyTargets[] = $ownerId;
                    }
                    if ($dosen = $entry->reviewDosen()) {
                        $notifyTargets[] = $dosen->id;
                    }
                    $notifyTargets = array_merge($notifyTargets, array_filter([
                        $entry->mahasiswaTa?->pembimbing_1_id,
                        $entry->mahasiswaTa?->pembimbing_2_id,
                    ]), $entry->revisionChildren()->excludeUnsentDrafts()->pluck('dosen_id')->all(), $entry->parentEntry ? [$entry->parentEntry->dosen_id] : []);
                }

                return [
                    'comment' => $comment,
                    'row' => $row,
                    'entry' => $entry,
                    'existing' => false,
                    'notify' => array_values(array_unique(array_filter($notifyTargets))),
                ];
            });
        } catch (\App\Services\Logbook\LogbookConflictException $e) {
            $this->lbConflict($request, $logbook, $e->getMessage());
        } catch (UniqueConstraintViolationException $e) {
            $this->lbConflict($request, $logbook, 'Permintaan anotasi yang sama sedang diproses. Coba lagi.');
        }

        $comment = $result['comment'];
        $entry = $result['entry'];
        if (! $result['existing'] && $entry->submitted_at === null
            && $comment->file_type === PdfComment::FILE_TYPE_DRAFT
            && $result['row'] !== null
            && ! $comment->user?->isDosen()) {
            // Ekspor catatan ikut memuat kartu/anotasi baru (sumber teks benar).
            $this->generateCatatanPerbaikanPdf($entry->fresh());
        }
        if (! $result['existing']) {
            $isDraftComment = $comment->getAttribute('published_at') === null;
            if ($entry->submitted_at !== null || $isDraftComment) {
                $this->bestEffort(fn () => PdfCommentCreated::dispatch($comment));
            }
            foreach ($result['notify'] ?? [] as $id) {
                if ($id === $userId || ! ($u = User::find($id))) {
                    continue;
                }
                // Draf hanya untuk dosen/admin; mahasiswa/anggota kelompok tidak diberi tahu.
                if ($isDraftComment && ! ($u->isDosen() || $u->isAdmin())) {
                    continue;
                }
                $this->bestEffort(fn () => $u->notify(new ActivityNotification(
                    'Komentar baru pada PDF entri Anda: '.$comment->comment,
                    route('logbook.show', $entry),
                    'Komentar PDF Baru',
                )));
            }
        }

        return response()->json(
            $this->lbCommentResponse($comment, $entry, $result['row']),
            $result['existing'] ? 200 : 201
        );
    }

    public function pullAnnotations(Request $request, LogbookEntry $logbook): JsonResponse
    {
        $validated = $request->validate([
            'content_version' => ['sometimes', 'integer', 'min:1'],
            'file_version' => ['sometimes', 'integer', 'min:1'],
        ]);
        $this->authorize('update', $logbook);
        $service = $this->lbEvidence();

        try {
            $result = DB::transaction(function () use ($request, $logbook, $service, $validated) {
                MahasiswaTa::whereKey($logbook->mahasiswa_ta_id)->lockForUpdate()->first();
                $entry = LogbookEntry::whereKey($logbook->id)->lockForUpdate()->firstOrFail();
                abort_unless($request->user()->can('update', $entry), 403);
                abort_unless($entry->isEditable() && $entry->submitted_at === null, 403);
                $this->lbRequireVersions($request, $entry, $validated);

                $memberIds = $service->memberIds($entry);
                $commentsQuery = $entry->comments()
                    ->with(['replies' => fn ($q) => $q->visibleTo($request->user())->select('id', 'pdf_comment_id', 'body', 'published_at')])
                    ->where('file_type', PdfComment::FILE_TYPE_DRAFT)
                    ->whereIn('user_id', $memberIds)
                    ->where('resolution_status', '!=', PdfComment::STATUS_RESOLVED)
                    ->orderBy('page_number')->orderBy('id');
                $comments = $service->filterCommentsForVersion($commentsQuery, $entry, null, PdfComment::FILE_TYPE_DRAFT)
                    ->get()
                    ->filter(fn (PdfComment $c) => $service->isStudentAnnotationValid($c, $entry, $memberIds))
                    ->values();

                $rows = array_values(array_filter($entry->riwayat_perbaikan ?? [], 'is_array'));
                $pulled = 0;
                $skippedEmpty = 0;
                $skippedAnswered = 0;

                foreach ($comments as $comment) {
                    $payload = is_array($comment->payload) ? $comment->payload : [];
                    $cardIndex = null;
                    foreach ($rows as $i => $row) {
                        if ((int) ($row['anotasi_comment_id'] ?? 0) === (int) $comment->id) {
                            $cardIndex = $i;
                            break;
                        }
                    }

                    if ($cardIndex !== null) {
                        if (empty($payload['pulled_to_riwayat'])) {
                            $payload['pulled_to_riwayat'] = true;
                            $comment->payload = $payload;
                            $comment->save();
                        }
                        continue;
                    }

                    if (! empty($payload['pulled_to_riwayat'])) {
                        if (empty($payload['pulled_empty']) && empty($payload['pulled_answered'])) {
                            unset($payload['pulled_to_riwayat']);
                            $comment->payload = $payload;
                            $comment->save();
                        } else {
                            continue;
                        }
                    }

                    if ($this->commentHasAnswer($comment)) {
                        $payload['pulled_to_riwayat'] = true;
                        $payload['pulled_answered'] = true;
                        $comment->payload = $payload;
                        $comment->save();
                        $skippedAnswered++;
                        continue;
                    }
                    if (trim((string) $comment->comment) === '') {
                        $payload['pulled_to_riwayat'] = true;
                        $payload['pulled_empty'] = true;
                        $comment->payload = $payload;
                        $comment->save();
                        $skippedEmpty++;
                        continue;
                    }

                    $entry->setAttribute('riwayat_perbaikan', $rows);
                    $auto = $service->autoCreateCardForAnnotation($entry, $comment, null, null);
                    $rows = $auto['rows'];
                    $payload['pulled_to_riwayat'] = true;
                    $comment->payload = $payload;
                    $comment->save();
                    $pulled++;
                }

                if ($pulled > 0) {
                    $entry->update([
                        'riwayat_perbaikan' => $rows ?: null,
                        'content_version' => ((int) ($entry->content_version ?? 1)) + 1,
                    ]);
                }

                return [
                    'entry' => $entry->fresh(),
                    'pulled' => $pulled,
                    'skipped_resolved' => 0,
                    'skipped_empty' => $skippedEmpty,
                    'skipped_answered' => $skippedAnswered,
                ];
            });
        } catch (\App\Services\Logbook\LogbookConflictException $e) {
            $this->lbConflict($request, $logbook, $e->getMessage());
        }

        $entry = $result['entry'];
        if ($result['pulled'] > 0) {
            $this->generateCatatanPerbaikanPdf($entry);
        }

        return response()->json([
            'ok' => true,
            'pulled' => $result['pulled'],
            'skipped_resolved' => $result['skipped_resolved'],
            'skipped_empty' => $result['skipped_empty'],
            'skipped_answered' => $result['skipped_answered'],
            'rows' => $service->publicRows($entry, null, $request->user()),
            'content_version' => (int) ($entry->content_version ?? 1),
            'file_version' => (int) ($entry->file_version ?? 1),
        ]);
    }
}
