<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Models\MahasiswaTa;
use App\Models\SeminarSubmission;
use App\Models\SeminarSubmissionDocument;
use App\Models\Sidang;
use App\Models\WorkspaceFile;
use App\Notifications\SeminarSubmissionNotification;
use App\Services\SeminarAnnotationService;
use App\Services\SeminarRevisionHistory;
use App\Services\StorageUsageService;
use App\Support\ProgramContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SeminarSubmissionController extends Controller
{
    /**
     * Batas dokumen tambahan (satu sumber untuk validasi + tampilan):
     * maks file dan total ukuran seluruh file tambahan.
     */
    private const TAMBAHAN_MAX_FILES = 3;

    private const TAMBAHAN_MAX_TOTAL_MB = 10;

    private const TAUTAN_MAX_LINKS = 10;

    /**
     * Mapping fase aktif -> jenis seminar. (Delegasi ke model agar satu sumber.)
     */
    private function jenisFromFase(MahasiswaTa $ta): string
    {
        return SeminarSubmission::jenisFromFase($ta);
    }

    /**
     * Form isi pemberian bahan seminar/sidang.
     */
    /**
     * Riwayat/rekap bahan seminar/sidang mahasiswa untuk program aktif:
     * daftar pengajuan + status, jalan ke detail/edit, dan tombol tambah bahan.
     */
    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        // Halaman ini khusus mahasiswa. Dosen punya menu sendiri
        // "Agenda Seminar/Sidang" (dosen.seminar-jadwal).
        if (! $user->isMahasiswa()) {
            return $user->isDosen()
                ? redirect()->route('dosen.seminar-jadwal')
                : redirect()->route('dashboard');
        }

        $program = ProgramContext::resolve($user, $request);

        if (! $program) {
            return redirect()->route('dashboard')
                ->with('warning', 'Anda belum memiliki program TA/KP, jadi belum ada riwayat seminar/sidang.');
        }

        $isMember = $program->isMember($user);

        abort_unless($isMember, 403);

        $submissions = $program->seminarSubmissions()
            ->withCount('documents')
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->get();

        // Rekap ringkas untuk kartu di atas daftar.
        $rekap = [
            'total' => $submissions->count(),
            'dikirim' => $submissions->where('status', SeminarSubmission::STATUS_SUBMITTED)->count(),
            'terjadwal' => $submissions->filter(fn ($s) => $s->tanggal && $s->tanggal->isFuture())->count(),
            'arsip' => WorkspaceFile::where('mahasiswa_ta_id', $program->id)->archived()->count(),
        ];

        return view('seminar-submission.index', compact('program', 'submissions', 'rekap', 'isMember'));
    }

    public function create(Request $request, MahasiswaTa $mahasiswaTa): View
    {
        abort_unless($mahasiswaTa->isMember($request->user()), 403);
        $this->authorize('viewWorkspace', $mahasiswaTa);

        $jenis = old('jenis', $this->jenisFromFase($mahasiswaTa));
        $jenisOptions = SeminarSubmission::jenisOptionsFor($mahasiswaTa);
        if (! array_key_exists($jenis, $jenisOptions)) {
            $jenis = $this->jenisFromFase($mahasiswaTa);
        }
        // Catatan per jenis (sesuai fase / memajukan fase / perbaikan berkas)
        // supaya mahasiswa tahu bahwa jenis lain selain default memang boleh.
        $jenisNotes = SeminarSubmission::jenisNotesFor($mahasiswaTa);
        $jenisLabel = (new SeminarSubmission(['jenis' => $jenis]))->jenisLabel();
        $institution = Institution::current();
        $defaultCatatan = (string) ($institution->seminar_hardcopy_note ?: '');
        $maxMb = $institution->maxUploadSizeMb();
        $allowedTypes = $institution->allowedFileTypes();
        $fileAccept = $institution->fileAccept();

        // Daftar dosen untuk pilihan "undangan sebagai".
        $undanganOptions = $this->undanganOptions($mahasiswaTa);

        // File workspace untuk pilihan materi (hanya jenis yang diizinkan institusi).
        $workspaceFiles = $this->materiWorkspaceFiles($mahasiswaTa, $allowedTypes);

        // Relasi konteks sidebar (mahasiswa, pembimbing/penguji) — satu query.
        $mahasiswaTa->loadMissing(['mahasiswa', 'pembimbing1', 'pembimbing2', 'penguji1', 'penguji2']);

        $tambahanMaxFiles = self::TAMBAHAN_MAX_FILES;
        $tambahanMaxTotalMb = self::TAMBAHAN_MAX_TOTAL_MB;
        $tautanMaxLinks = self::TAUTAN_MAX_LINKS;

        return view('seminar-submission.create', compact(
            'mahasiswaTa', 'jenis', 'jenisLabel', 'jenisOptions', 'jenisNotes', 'defaultCatatan',
            'undanganOptions', 'workspaceFiles', 'maxMb', 'allowedTypes', 'fileAccept',
            'tambahanMaxFiles', 'tambahanMaxTotalMb', 'tautanMaxLinks'
        ));
    }

    /**
     * Simpan submission.
     */
    public function store(Request $request, MahasiswaTa $mahasiswaTa): RedirectResponse
    {
        abort_unless($mahasiswaTa->isMember($request->user()), 403);
        $this->authorize('viewWorkspace', $mahasiswaTa);

        $institution = Institution::current();
        $maxMb = $institution->maxUploadSizeMb();
        $allowedTypes = $institution->allowedFileTypes();
        $mimes = implode(',', array_map(fn ($t) => $t === 'pdf' ? 'pdf' : $t, $allowedTypes));

        $allowedJenis = array_keys(SeminarSubmission::jenisOptionsFor($mahasiswaTa));

        $data = $request->validate([
            'jenis' => ['sometimes', 'nullable', 'string', Rule::in($allowedJenis)],
            'tanggal' => ['required', 'date', 'after_or_equal:today'],
            'waktu' => ['required', 'date_format:H:i'],
            'lokasi' => ['nullable', 'string', 'max:255'],
            'meeting_link' => ['nullable', 'url', 'max:2048'],
            'undangan' => ['required', 'file', 'mimes:'.$mimes, 'max:'.($maxMb * 1024)],
            'undangan_kepada' => ['required', 'array', 'min:1'],
            'undangan_kepada.*' => ['in:pembimbing_1,pembimbing_2,penguji_1,penguji_2'],
            'materi_upload' => ['nullable', 'file', 'mimes:'.$mimes, 'max:'.($maxMb * 1024)],
            'materi_workspace_id' => ['nullable', 'integer', 'exists:workspace_files,id'],
            'catatan_keterangan' => ['nullable', 'string'],
            'dokumen_tambahan' => ['nullable', 'array', 'max:'.self::TAMBAHAN_MAX_FILES],
            'dokumen_tambahan.*' => ['file', 'mimes:pdf,doc,docx,xls,xlsx', 'max:'.(self::TAMBAHAN_MAX_TOTAL_MB * 1024)],
            'tautan' => ['nullable', 'array', 'max:'.self::TAUTAN_MAX_LINKS],
            'tautan.*' => ['nullable', 'url', 'max:2048'],
        ]);

        // Form selalu mengirim jenis eksplisit; bila tidak ada (klien lama),
        // jatuh kembali ke derivasi fase seperti perilaku sebelumnya.
        $jenis = $data['jenis'] ?? $this->jenisFromFase($mahasiswaTa);

        // Tolak kirim ganda: sudah ada submission sejenis yang masih aktif
        // (belum dikonversi ke sidang dan jadwal belum lewat).
        $duplikatAktif = SeminarSubmission::where('mahasiswa_ta_id', $mahasiswaTa->id)
            ->where('jenis', $jenis)
            ->whereNull('sidang_id')
            ->whereDate('tanggal', '>=', now()->toDateString())
            ->exists();
        if ($duplikatAktif) {
            return back()->withErrors([
                'jenis' => 'Sudah ada pengajuan '.(SeminarSubmission::jenisOptionsFor($mahasiswaTa)[$jenis] ?? $jenis).' yang masih aktif.',
            ])->withInput();
        }

        // Dokumen tambahan: total seluruh file maks TAMBAHAN_MAX_TOTAL_MB.
        $tambahanFiles = array_values(array_filter((array) $request->file('dokumen_tambahan')));
        $tambahanSize = array_sum(array_map(fn ($f) => $f->getSize(), $tambahanFiles));
        if ($tambahanSize > self::TAMBAHAN_MAX_TOTAL_MB * 1024 * 1024) {
            return back()->withErrors(['dokumen_tambahan' => 'Total ukuran file tambahan maksimal '.self::TAMBAHAN_MAX_TOTAL_MB.' MB.'])->withInput();
        }
        $tautanList = collect((array) $request->input('tautan', []))
            ->map(fn ($u) => trim((string) $u))->filter()->unique()->values()->all();

        // Materi wajib: salah satu dari upload baru ATAU dari workspace.
        if ($request->file('materi_upload') === null && !$request->filled('materi_workspace_id')) {
            return back()->withErrors(['materi_upload' => 'Pilih salah satu: upload file materi atau ambil dari workspace.'])->withInput();
        }

        // Workspace menerima semua jenis berkas; materi dari workspace tetap
        // harus berjenis yang diizinkan institusi dan milik program ini.
        if ($request->filled('materi_workspace_id') && $request->file('materi_upload') === null
            && ! $this->materiWorkspaceFileAllowed(WorkspaceFile::find($request->input('materi_workspace_id')), $mahasiswaTa->id, $allowedTypes)) {
            return back()->withErrors(['materi_workspace_id' => $this->materiWorkspaceError($allowedTypes)])->withInput();
        }

        $defaultCatatan = (string) ($institution->seminar_hardcopy_note ?: '');

        // Cek kuota target pembebanan (dosen pembimbing saat aktif, mahasiswa 100 MB saat pending).
        $dosen = $mahasiswaTa->storageChargeTarget();

        $createSubmission = function () use ($request, $mahasiswaTa, $jenis, $data, $defaultCatatan, $tambahanFiles, $tautanList) {
            // Materi: upload baru ATAU dari workspace (salah satu, tidak boleh keduanya kosong).
            $materiPath = null;
            $materiOriginal = null;
            $materiWorkspaceId = null;

            if ($request->filled('materi_workspace_id') && $request->file('materi_upload') === null) {
                $file = WorkspaceFile::find($request->input('materi_workspace_id'));
                if ($file && $file->mahasiswa_ta_id === $mahasiswaTa->id) {
                    $materiPath = $file->path;
                    $materiOriginal = $file->original_name;
                    $materiWorkspaceId = $file->id;
                }
            } elseif ($request->file('materi_upload')) {
                $materiPath = $request->file('materi_upload')->store('seminar-materials/'.$mahasiswaTa->id, 'local');
                $materiOriginal = $request->file('materi_upload')->getClientOriginalName();
            }

            $undanganPath = $request->file('undangan')->store('seminar-materials/'.$mahasiswaTa->id, 'local');

            $submission = SeminarSubmission::create([
                'mahasiswa_ta_id' => $mahasiswaTa->id,
                'jenis' => $jenis,
                'tanggal' => $data['tanggal'],
                'waktu' => $data['waktu'],
                'lokasi' => $data['lokasi'] ?? null,
                'meeting_link' => $data['meeting_link'] ?? null,
                'undangan_path' => $undanganPath,
                'undangan_original_name' => $request->file('undangan')->getClientOriginalName(),
                'undangan_kepada' => $data['undangan_kepada'],
                'materi_path' => $materiPath,
                'materi_original_name' => $materiOriginal,
                'materi_workspace_file_id' => $materiWorkspaceId,
                'catatan_hardcopy' => $defaultCatatan,
                'catatan_keterangan' => $data['catatan_keterangan'] ?? null,
                'status' => SeminarSubmission::STATUS_SUBMITTED,
            ]);

            $this->storeTambahanDocuments($submission, $tambahanFiles, $tautanList);

            return $submission;
        };

        if ($dosen) {
            $incoming = $request->file('undangan')->getSize()
                + ($request->file('materi_upload') ? $request->file('materi_upload')->getSize() : 0)
                + $tambahanSize;
            $submission = app(StorageUsageService::class)->withUploadLock($dosen, $incoming, $createSubmission);
        } else {
            $submission = $createSubmission();
        }

        // Fase mengikuti jenis yang dikirim — hanya maju, tidak pernah mundur
        // otomatis (kirim jenis lama saat fase sudah di depan = perbaikan berkas,
        // bukan penurunan fase).
        $faseBaru = SeminarSubmission::faseFromJenis($submission->jenis);
        if ($faseBaru !== null
            && SeminarSubmission::faseIndexOf($mahasiswaTa, $faseBaru) > SeminarSubmission::faseIndexOf($mahasiswaTa, $mahasiswaTa->fase)) {
            $mahasiswaTa->update(['fase' => $faseBaru]);
        }

        // Notifikasi ke dosen terkait.
        $this->notifyDosen($mahasiswaTa, $submission);

        // Kirim notifikasi & email yang sama ke mahasiswa pengirim sebagai
        // bukti/salinan bahan yang telah dikirim (sapaan dibedakan via peran).
        if ($mahasiswa = $mahasiswaTa->mahasiswa) {
            $this->bestEffort(fn () => $mahasiswa->notify(new SeminarSubmissionNotification($submission, 'mahasiswa')));
        }

        return redirect()->route('seminar-submission.show', $submission)
            ->with('success', 'Bahan seminar/sidang berhasil dikirim.');
    }

    /**
     * Detail submission.
     */
    public function show(Request $request, SeminarSubmission $submission): View|RedirectResponse
    {
        if ($r = $this->authorizeView($request->user(), $submission)) {
            return $r;
        }

        $submission->load(['mahasiswaTa.mahasiswa', 'mahasiswaTa.pembimbing1', 'mahasiswaTa.pembimbing2', 'mahasiswaTa.penguji1', 'mahasiswaTa.penguji2', 'workspaceFile', 'sidang.grades.user', 'documents']);

        $isDosen = $request->user()->isDosen();
        $isMember = $submission->mahasiswaTa->isMember($request->user());

        // Tandai sudah dibaca oleh dosen (untuk badge "Baru" di Agenda Seminar/Sidang).
        if ($isDosen) {
            $submission->markReadBy($request->user());
        }

        $meetingLink = $submission->effectiveMeetingLink();
        $locationText = $submission->locationText();
        $jenisOptions = SeminarSubmission::jenisOptionsFor($submission->mahasiswaTa);
        $jenisFaseIndex = [];
        foreach (array_keys($jenisOptions) as $j) {
            $jenisFaseIndex[$j] = SeminarSubmission::faseIndexOf($submission->mahasiswaTa, SeminarSubmission::faseFromJenis($j));
        }
        $faseIndexNow = SeminarSubmission::faseIndexOf($submission->mahasiswaTa, $submission->mahasiswaTa->fase);

        $annotations = app(SeminarAnnotationService::class);
        $canAnnotate = $annotations->canAnnotate($request->user(), $submission)
            && ($annotations->hasPdfMateri($submission)
                || $annotations->olderVersionsFor($request->user(), $submission, null)->isNotEmpty());

        $revisionRows = app(SeminarRevisionHistory::class)->statusRows($request->user(), $submission);

        return view('seminar-submission.show', compact('submission', 'revisionRows', 'canAnnotate', 'isDosen', 'isMember', 'meetingLink', 'locationText', 'jenisOptions', 'jenisFaseIndex', 'faseIndexNow'));
    }

    /**
     * Form edit (mahasiswa).
     */
    public function edit(Request $request, SeminarSubmission $submission): View
    {
        abort_unless($submission->mahasiswaTa->isMember($request->user()), 403);
        // Submission hanya bisa diubah selama belum dikonversi ke riwayat sidang
        // DAN jadwal seminar/sidang belum lewat.
        abort_unless($submission->isUpdatableByStudent(), 403, 'Submisi sudah lewat jadwal/dikonversi ke sidang dan tidak dapat diubah.');

        $institution = Institution::current();
        $maxMb = $institution->maxUploadSizeMb();
        $allowedTypes = $institution->allowedFileTypes();
        $fileAccept = $institution->fileAccept();

        $undanganOptions = $this->undanganOptions($submission->mahasiswaTa);
        $workspaceFiles = $this->materiWorkspaceFiles(
            $submission->mahasiswaTa,
            $allowedTypes,
            $submission->materi_workspace_file_id ? (int) $submission->materi_workspace_file_id : null
        );

        // Relasi konteks sidebar + dokumen existing — satu query.
        $submission->loadMissing(['documents', 'mahasiswaTa.mahasiswa', 'mahasiswaTa.pembimbing1', 'mahasiswaTa.pembimbing2', 'mahasiswaTa.penguji1', 'mahasiswaTa.penguji2']);

        $tambahanMaxFiles = self::TAMBAHAN_MAX_FILES;
        $tambahanMaxTotalMb = self::TAMBAHAN_MAX_TOTAL_MB;
        $tautanMaxLinks = self::TAUTAN_MAX_LINKS;

        return view('seminar-submission.edit', compact('submission', 'undanganOptions', 'workspaceFiles', 'maxMb', 'allowedTypes', 'fileAccept', 'tambahanMaxFiles', 'tambahanMaxTotalMb', 'tautanMaxLinks'));
    }

    /**
     * Update submission (mahasiswa).
     */
    public function update(Request $request, SeminarSubmission $submission): RedirectResponse
    {
        abort_unless($submission->mahasiswaTa->isMember($request->user()), 403);
        // Editable selama fase program belum maju dan belum jadi riwayat sidang
        // (jadwal lewat TIDAK mengunci; lihat isUpdatableByStudent()).
        abort_unless($submission->isUpdatableByStudent(), 403, 'Bahan ini sudah melewati fase program dan tidak dapat diubah.');

        $institution = Institution::current();
        $maxMb = $institution->maxUploadSizeMb();
        $allowedTypes = $institution->allowedFileTypes();
        $mimes = implode(',', array_map(fn ($t) => $t === 'pdf' ? 'pdf' : $t, $allowedTypes));

        $tanggalTersimpan = $submission->tanggal?->toDateString();

        $data = $request->validate([
            // Tanggal kegiatan yang sudah tersimpan boleh dipertahankan apa adanya
            // (mis. memperbaiki berkas setelah acara berlangsung). Tanggal BARU
            // tetap tidak boleh di masa lalu.
            'tanggal' => ['required', 'date', function ($attribute, $value, $fail) use ($tanggalTersimpan) {
                $tanggal = \Illuminate\Support\Carbon::parse($value);
                $samaDenganTersimpan = $tanggalTersimpan !== null
                    && $tanggal->toDateString() === $tanggalTersimpan;

                if (! $samaDenganTersimpan && $tanggal->lt(now()->startOfDay())) {
                    $fail('Tanggal kegiatan tidak boleh di masa lalu.');
                }
            }],
            'waktu' => ['required', 'date_format:H:i'],
            'lokasi' => ['nullable', 'string', 'max:255'],
            'meeting_link' => ['nullable', 'url', 'max:2048'],
            'undangan' => ['nullable', 'file', 'mimes:'.$mimes, 'max:'.($maxMb * 1024)],
            'undangan_kepada' => ['required', 'array', 'min:1'],
            'undangan_kepada.*' => ['in:pembimbing_1,pembimbing_2,penguji_1,penguji_2'],
            'materi_upload' => ['nullable', 'file', 'mimes:'.$mimes, 'max:'.($maxMb * 1024)],
            'materi_workspace_id' => ['nullable', 'integer', 'exists:workspace_files,id'],
            'catatan_keterangan' => ['nullable', 'string'],
            'dokumen_tambahan' => ['nullable', 'array', 'max:'.self::TAMBAHAN_MAX_FILES],
            'dokumen_tambahan.*' => ['file', 'mimes:pdf,doc,docx,xls,xlsx', 'max:'.(self::TAMBAHAN_MAX_TOTAL_MB * 1024)],
            'hapus_dokumen' => ['nullable', 'array'],
            'hapus_dokumen.*' => ['integer', 'exists:seminar_submission_documents,id'],
            'tautan' => ['nullable', 'array', 'max:'.self::TAUTAN_MAX_LINKS],
            'tautan.*' => ['nullable', 'url', 'max:2048'],
        ]);

        // Dokumen tambahan: file dipertahankan + file baru maks 3, total maks 10 MB.
        $submission->loadMissing('documents');
        $hapusIds = collect((array) $request->input('hapus_dokumen', []))->map(fn ($v) => (int) $v)->all();
        $keptFiles = $submission->documents->where('type', SeminarSubmissionDocument::TYPE_FILE)
            ->reject(fn ($d) => in_array($d->id, $hapusIds, true));
        $newFiles = array_values(array_filter((array) $request->file('dokumen_tambahan')));
        if ($keptFiles->count() + count($newFiles) > self::TAMBAHAN_MAX_FILES) {
            return back()->withErrors(['dokumen_tambahan' => 'Jumlah file tambahan maksimal '.self::TAMBAHAN_MAX_FILES.' file.'])->withInput();
        }
        $totalTambahan = $keptFiles->sum('size') + array_sum(array_map(fn ($f) => $f->getSize(), $newFiles));
        if ($totalTambahan > self::TAMBAHAN_MAX_TOTAL_MB * 1024 * 1024) {
            return back()->withErrors(['dokumen_tambahan' => 'Total ukuran file tambahan maksimal '.self::TAMBAHAN_MAX_TOTAL_MB.' MB.'])->withInput();
        }
        $tautanList = collect((array) $request->input('tautan', []))
            ->map(fn ($u) => trim((string) $u))->filter()->unique()->values()->all();

        if ($request->filled('materi_workspace_id') && $request->file('materi_upload') === null
            && ! $this->materiWorkspaceFileAllowed(
                WorkspaceFile::find($request->input('materi_workspace_id')),
                (int) $submission->mahasiswa_ta_id,
                $allowedTypes,
                $submission->materi_workspace_file_id ? (int) $submission->materi_workspace_file_id : null
            )) {
            return back()->withErrors(['materi_workspace_id' => $this->materiWorkspaceError($allowedTypes)])->withInput();
        }

        $payload = [
            'tanggal' => $data['tanggal'],
            'waktu' => $data['waktu'],
            'lokasi' => $data['lokasi'] ?? null,
            'meeting_link' => $data['meeting_link'] ?? null,
            'undangan_kepada' => $data['undangan_kepada'],
            'catatan_keterangan' => $data['catatan_keterangan'] ?? null,
        ];

        // Ringkasan perubahan untuk notifikasi (dibandingkan sebelum update).
        $changedFields = $this->diffSubmissionChanges($submission, $data, $request);
        $oldLinks = $submission->documents->where('type', SeminarSubmissionDocument::TYPE_LINK)->pluck('url')->sort()->values()->all();
        if (! empty($newFiles) || ! empty($hapusIds) || array_values($tautanList) !== array_values($oldLinks)) {
            $changedFields[] = 'Dokumen tambahan';
        }

        // Cek kuota target pembebanan (dosen pembimbing saat aktif, mahasiswa 100 MB saat pending).
        $dosen = $submission->mahasiswaTa->storageChargeTarget();

        // Arsip hanya berlaku setelah dosen menandai seminar/sidang SELESAI.
        // Sebelum itu mahasiswa bebas mengganti berkas tanpa meninggalkan arsip.
        $arsipkan = $submission->arsipkanSaatDiganti();

        $applyUpdate = function () use ($request, $submission, $payload, $newFiles, $hapusIds, $tautanList, $arsipkan) {
            // Ganti undangan bila ada file baru.
            if ($request->file('undangan')) {
                $arsipkan ? $this->archiveUndangan($submission) : $this->purgeUndangan($submission);
                $payload['undangan_path'] = $request->file('undangan')->store('seminar-materials/'.$submission->mahasiswa_ta_id, 'local');
                $payload['undangan_original_name'] = $request->file('undangan')->getClientOriginalName();
            }

            // Ganti materi bila ada pilihan baru.
            if ($request->filled('materi_workspace_id') && $request->file('materi_upload') === null) {
                $file = WorkspaceFile::find($request->input('materi_workspace_id'));
                if ($file && $file->mahasiswa_ta_id === $submission->mahasiswa_ta_id) {
                    $arsipkan ? $this->archiveMateri($submission) : $this->purgeMateri($submission);
                    $payload['materi_path'] = $file->path;
                    $payload['materi_original_name'] = $file->original_name;
                    $payload['materi_workspace_file_id'] = $file->id;
                }
            } elseif ($request->file('materi_upload')) {
                $arsipkan ? $this->archiveMateri($submission) : $this->purgeMateri($submission);
                $payload['materi_path'] = $request->file('materi_upload')->store('seminar-materials/'.$submission->mahasiswa_ta_id, 'local');
                $payload['materi_original_name'] = $request->file('materi_upload')->getClientOriginalName();
                $payload['materi_workspace_file_id'] = null;
            }

            $submission->update($payload);

            // Dokumen tambahan: yang dicentang diarsipkan (tidak dimusnahkan),
            // file baru ditambahkan, tautan diganti seluruhnya.
            foreach ($submission->documents()->whereIn('id', $hapusIds)->get() as $doc) {
                $arsipkan
                    ? $this->archiveTambahanDocument($submission, $doc)
                    : $this->purgeTambahanDocument($doc);
            }
            if (! empty($newFiles)) {
                $this->storeTambahanDocuments($submission, $newFiles, []);
            }
            $submission->documents()->where('type', SeminarSubmissionDocument::TYPE_LINK)->delete();
            $this->storeTambahanDocuments($submission, [], $tautanList);
        };

        $incoming = ($request->file('undangan') ? $request->file('undangan')->getSize() : 0)
            + ($request->file('materi_upload') ? $request->file('materi_upload')->getSize() : 0)
            + array_sum(array_map(fn ($f) => $f->getSize(), $newFiles));

        if ($dosen && $incoming > 0) {
            app(StorageUsageService::class)->withUploadLock($dosen, $incoming, $applyUpdate);
        } else {
            $applyUpdate();
        }

        $submission->refresh();

        // Notifikasi perubahan ke dosen terkait + salinan ke mahasiswa pengirim,
        // dibedakan dari notifikasi kiriman pertama (subject/isi "Perubahan").
        $this->notifyDosen($submission->mahasiswaTa, $submission, true, $changedFields);
        if ($mahasiswa = $submission->mahasiswaTa->mahasiswa) {
            $this->bestEffort(fn () => $mahasiswa->notify(new SeminarSubmissionNotification($submission, 'mahasiswa', true, $changedFields)));
        }

        return redirect()->route('seminar-submission.show', $submission)
            ->with('success', 'Bahan seminar/sidang berhasil diperbarui.');
    }

    /**
     * Dosen menahan status otomatis: seminar/sidang dianggap BELUM selesai
     * sampai penahanan dilepas (mahasiswa bisa mengedit bebas lagi).
     */
    public function batalSelesai(Request $request, SeminarSubmission $submission): RedirectResponse
    {
        $this->authorizeDosenPengampu($request->user(), $submission);

        // Satu-satunya aksi dosen: menahan status otomatis (selesai 1 hari
        // setelah kegiatan) sampai dilepas kembali.
        $submission->forceFill([
            'selesai_dikecualikan' => true,
            'selesai_dikecualikan_at' => now(),
            'selesai_dikecualikan_by' => $request->user()->id,
            'edit_requested_at' => null,
            'edit_request_note' => null,
            'edit_approved_at' => null,
            'edit_approved_by' => null,
        ])->save();

        return back()->with('success', 'Status dikembalikan ke belum selesai (otomatis ditahan).');
    }

    /**
     * Dosen melepas penahanan: status mengikuti aturan otomatis (selesai 1 hari
     * setelah kegiatan).
     */
    public function ikutiOtomatis(Request $request, SeminarSubmission $submission): RedirectResponse
    {
        $this->authorizeDosenPengampu($request->user(), $submission);

        $submission->forceFill([
            'selesai_dikecualikan' => false,
            'selesai_dikecualikan_at' => null,
            'selesai_dikecualikan_by' => null,
        ])->save();

        return back()->with('success', 'Status mengikuti aturan otomatis (selesai 1 hari setelah kegiatan).');
    }

    /**
     * Mahasiswa meminta izin mengedit bahan yang sudah dinyatakan selesai.
     */
    public function mintaEdit(Request $request, SeminarSubmission $submission): RedirectResponse
    {
        abort_unless($submission->mahasiswaTa?->isMember($request->user()), 403);
        abort_unless($submission->bisaMintaEdit(), 403, 'Permintaan edit tidak dapat dikirim sekarang.');

        $data = $request->validate([
            'edit_request_note' => ['nullable', 'string', 'max:500'],
        ]);

        // Permintaan baru membatalkan izin lama (mis. izin yang sudah kedaluwarsa)
        // agar tidak otomatis memberi akses sebelum dosen memutuskan.
        $submission->forceFill([
            'edit_requested_at' => now(),
            'edit_request_note' => $data['edit_request_note'] ?? null,
            'edit_approved_at' => null,
            'edit_approved_by' => null,
        ])->save();

        $this->bestEffort(fn () => $this->notifyDosen($submission->mahasiswaTa, $submission, true, ['permintaan izin edit']));

        return back()->with('success', 'Permintaan izin edit dikirim ke dosen.');
    }

    /**
     * Salah satu dosen menyetujui permintaan edit (cukup satu). Izin berlaku
     * EDIT_APPROVAL_DAYS hari; setelah itu mahasiswa perlu mengajukan lagi.
     */
    public function setujuiEdit(Request $request, SeminarSubmission $submission): RedirectResponse
    {
        $this->authorizeDosenPengampu($request->user(), $submission);
        abort_unless($submission->isMenungguPersetujuanEdit(), 403, 'Tidak ada permintaan edit yang menunggu.');

        $submission->forceFill([
            'edit_approved_at' => now(),
            'edit_approved_by' => $request->user()->id,
        ])->save();

        if ($mahasiswa = $submission->mahasiswaTa?->mahasiswa) {
            $this->bestEffort(fn () => $mahasiswa->notify(
                new SeminarSubmissionNotification($submission, 'mahasiswa', true, ['izin edit disetujui'])
            ));
        }

        return back()->with('success', 'Permintaan edit disetujui.');
    }

    /**
     * Dosen menolak permintaan edit; mahasiswa dapat mengajukan lagi.
     */
    public function tolakEdit(Request $request, SeminarSubmission $submission): RedirectResponse
    {
        $this->authorizeDosenPengampu($request->user(), $submission);
        abort_unless($submission->isMenungguPersetujuanEdit(), 403, 'Tidak ada permintaan edit yang menunggu.');

        $submission->forceFill([
            'edit_requested_at' => null,
            'edit_request_note' => null,
        ])->save();

        return back()->with('success', 'Permintaan edit ditolak.');
    }

    /**
     * Hanya dosen pembimbing/penguji program tersebut (atau admin).
     */
    private function authorizeDosenPengampu($user, SeminarSubmission $submission): void
    {
        $ta = $submission->mahasiswaTa;

        abort_unless($user && $user->isDosen(), 403);
        abort_unless(
            $user->isAdmin() || ($ta && ($ta->isPembimbing($user) || $ta->isPenguji($user))),
            403,
            'Anda bukan pembimbing/penguji program ini.'
        );
    }

    /**
     * Dosen mengoreksi jenis bahan. Fase program diset persis mengikuti
     * jenis baru (boleh maju maupun mundur — keputusan eksplisit reviewer).
     */
    public function koreksiJenis(Request $request, SeminarSubmission $submission): RedirectResponse
    {
        if ($r = $this->authorizeDosen($request->user(), $submission)) {
            return $r;
        }

        $ta = $submission->mahasiswaTa;
        $allowed = array_keys(SeminarSubmission::jenisOptionsFor($ta));
        $data = $request->validate([
            'jenis' => ['required', 'string', Rule::in($allowed)],
        ]);

        if ($data['jenis'] === $submission->jenis) {
            return back()->with('success', 'Jenis bahan tidak berubah.');
        }

        $jenisLamaLabel = $submission->jenisLabel();
        $submission->update(['jenis' => $data['jenis']]);

        $faseBaru = SeminarSubmission::faseFromJenis($data['jenis']);
        if ($faseBaru !== null && $faseBaru !== $ta->fase) {
            $ta->update(['fase' => $faseBaru]);
        }

        $labelBaru = $submission->fresh()->jenisLabel();
        $this->notifyDosen($ta, $submission->fresh(), true, ['Jenis bahan ('.$jenisLamaLabel.' → '.$labelBaru.')']);
        if ($mahasiswa = $ta->mahasiswa) {
            $this->bestEffort(fn () => $mahasiswa->notify(new SeminarSubmissionNotification($submission->fresh(), 'mahasiswa', true, ['Jenis bahan ('.$jenisLamaLabel.' → '.$labelBaru.')'])));
        }

        return back()->with('success', 'Jenis bahan dikoreksi menjadi '.$labelBaru.'.');
    }

    /**
     * Dosen mengedit catatan hardcopy.
     */
    public function updateHardcopyNote(Request $request, SeminarSubmission $submission): RedirectResponse
    {
        if ($r = $this->authorizeDosen($request->user(), $submission)) {
            return $r;
        }

        $validated = $request->validate([
            'catatan_hardcopy' => ['required', 'string'],
        ]);

        $submission->update(['catatan_hardcopy' => $validated['catatan_hardcopy']]);

        return back()->with('success', 'Catatan hardcopy diperbarui.');
    }

    /**
     * Download surat undangan.
     */
    public function downloadUndangan(Request $request, SeminarSubmission $submission)
    {
        if ($r = $this->authorizeView($request->user(), $submission)) {
            return $r;
        }

        return Storage::disk('local')->download($submission->undangan_path, $submission->undangan_original_name);
    }

    /**
     * Download materi.
     */
    public function downloadMateri(Request $request, SeminarSubmission $submission)
    {
        if ($r = $this->authorizeView($request->user(), $submission)) {
            return $r;
        }

        return Storage::disk('local')->download($submission->materi_path, $submission->materi_original_name);
    }

    /**
     * Download file dokumen tambahan.
     */
    public function downloadDokumen(Request $request, SeminarSubmission $submission, SeminarSubmissionDocument $document)
    {
        if ($r = $this->authorizeView($request->user(), $submission)) {
            return $r;
        }
        abort_unless($document->seminar_submission_id === $submission->id && $document->isFile(), 404);

        return Storage::disk('local')->download($document->path, $document->original_name);
    }

    /**
     * Preview surat undangan di browser — PDF dirender inline tanpa unduhan,
     * non-PDF otomatis diunduh sebagai attachment.
     */
    public function previewUndangan(Request $request, SeminarSubmission $submission)
    {
        if ($r = $this->authorizeView($request->user(), $submission)) {
            return $r;
        }

        if (! $submission->undangan_path || ! Storage::disk('local')->exists($submission->undangan_path)) {
            abort(404);
        }

        return $this->streamOrInline(
            $submission->undangan_path,
            $submission->undangan_original_name,
            $submission->isUndanganPdf()
        );
    }

    /**
     * Preview dokumen materi di browser — PDF dirender inline tanpa unduhan,
     * non-PDF otomatis diunduh sebagai attachment.
     */
    public function previewMateri(Request $request, SeminarSubmission $submission)
    {
        if ($r = $this->authorizeView($request->user(), $submission)) {
            return $r;
        }

        if (! $submission->materi_path || ! Storage::disk('local')->exists($submission->materi_path)) {
            abort(404);
        }

        return $this->streamOrInline(
            $submission->materi_path,
            $submission->materi_original_name,
            $submission->isMateriPdf()
        );
    }

    /**
     * Download surat undangan via tautan berbagi (signed URL) — tanpa login.
     * Dipakai oleh email notifikasi bahan seminar/sidang. Signature & masa
     * berlaku tautan sudah divalidasi middleware `signed`.
     */
    public function sharedDownloadUndangan(SeminarSubmission $submission)
    {
        if (! $submission->undangan_path || ! Storage::disk('local')->exists($submission->undangan_path)) {
            abort(404);
        }

        return $this->streamOrInline(
            $submission->undangan_path,
            $submission->undangan_original_name,
            $submission->isUndanganPdf()
        );
    }

    /**
     * Download materi via tautan berbagi (signed URL) — tanpa login.
     */
    public function sharedDownloadMateri(SeminarSubmission $submission)
    {
        if (! $submission->materi_path || ! Storage::disk('local')->exists($submission->materi_path)) {
            abort(404);
        }

        return $this->streamOrInline(
            $submission->materi_path,
            $submission->materi_original_name,
            $submission->isMateriPdf()
        );
    }

    /**
     * Kirim file: PDF ditampilkan inline di browser (preview tanpa unduhan),
     * sedangkan non-PDF tetap diunduh sebagai attachment.
     */
    private function streamOrInline(string $path, string $name, bool $isPdf)
    {
        if (! $isPdf) {
            return Storage::disk('local')->download($path, $name);
        }

        $fullPath = Storage::disk('local')->path($path);
        $size = (int) filesize($fullPath);

        return response()->streamDownload(function () use ($fullPath) {
            readfile($fullPath);
        }, $name, [
            'Content-Type' => 'application/pdf',
            'Content-Length' => $size,
            'Cache-Control' => 'private, no-transform',
        ], 'inline');
    }

    /**
     * File workspace yang boleh dipilih sebagai materi: jenisnya termasuk
     * allowedFileTypes() institusi. $keepId mempertahankan pilihan lama
     * (submisi yang dibuat sebelum aturan ini) agar tidak hilang dari form.
     */
    private function materiWorkspaceFiles(MahasiswaTa $ta, array $allowedTypes, ?int $keepId = null)
    {
        return $ta->workspaceFiles()->orderByDesc('created_at')->get()
            ->filter(fn (WorkspaceFile $f) => ($keepId !== null && $f->id === $keepId)
                || in_array($f->extension(), $this->normalizedTypes($allowedTypes), true))
            ->values();
    }

    private function materiWorkspaceFileAllowed(?WorkspaceFile $file, int $mahasiswaTaId, array $allowedTypes, ?int $keepId = null): bool
    {
        if (! $file || (int) $file->mahasiswa_ta_id !== $mahasiswaTaId) {
            return false;
        }

        return ($keepId !== null && $file->id === $keepId)
            || in_array($file->extension(), $this->normalizedTypes($allowedTypes), true);
    }

    private function materiWorkspaceError(array $allowedTypes): string
    {
        return 'File workspace untuk materi harus berjenis: '
            .strtoupper(implode(', ', $this->normalizedTypes($allowedTypes))).'.';
    }

    private function normalizedTypes(array $allowedTypes): array
    {
        return array_values(array_map(fn ($t) => strtolower(ltrim(trim((string) $t), '.')), $allowedTypes));
    }

    /**
     * Daftar pilihan "undangan sebagai" dari data mahasiswa.
     */
    private function undanganOptions(MahasiswaTa $ta): array
    {
        $options = [];
        if ($ta->pembimbing1) {
            $options['pembimbing_1'] = 'Pembimbing 1 — '.$ta->pembimbing1->name;
        }
        if ($ta->pembimbing2) {
            $options['pembimbing_2'] = 'Pembimbing 2 — '.$ta->pembimbing2->name;
        }
        if ($ta->penguji1) {
            $options['penguji_1'] = 'Penguji 1 — '.$ta->penguji1->name;
        }
        if ($ta->penguji2) {
            $options['penguji_2'] = 'Penguji 2 — '.$ta->penguji2->name;
        }

        return $options;
    }

    /**
     * Notifikasi ke dosen terkait (pembimbing + penguji).
     */
    private function notifyDosen(MahasiswaTa $ta, SeminarSubmission $submission, bool $isUpdate = false, array $changedFields = []): void
    {
        foreach ($ta->allDosenIds() as $dosenId) {
            if ($dosen = \App\Models\User::find($dosenId)) {
                $this->bestEffort(fn () => $dosen->notify(new SeminarSubmissionNotification($submission, 'dosen', $isUpdate, $changedFields)));
            }
        }
    }

    /**
     * Bandingkan nilai lama vs baru untuk ringkasan "yang berubah" pada notifikasi.
     *
     * @return string[]
     */
    private function diffSubmissionChanges(SeminarSubmission $submission, array $data, Request $request): array
    {
        $changed = [];

        $oldTanggal = $submission->tanggal?->toDateString();
        $newTanggal = isset($data['tanggal']) ? date('Y-m-d', strtotime((string) $data['tanggal'])) : null;
        if ($newTanggal !== null && $newTanggal !== $oldTanggal) {
            $changed[] = 'Tanggal';
        }

        $oldWaktu = $submission->waktu?->format('H:i');
        if (isset($data['waktu']) && $data['waktu'] !== $oldWaktu) {
            $changed[] = 'Waktu';
        }

        if (($data['lokasi'] ?? null) !== $submission->lokasi) {
            $changed[] = 'Lokasi';
        }

        if (($data['meeting_link'] ?? null) !== $submission->meeting_link) {
            $changed[] = 'Tautan video conference';
        }

        $oldKepada = (array) ($submission->undangan_kepada ?? []);
        $newKepada = (array) ($data['undangan_kepada'] ?? []);
        sort($oldKepada);
        sort($newKepada);
        if ($oldKepada !== $newKepada) {
            $changed[] = 'Daftar undangan';
        }

        if (($data['catatan_keterangan'] ?? null) !== $submission->catatan_keterangan) {
            $changed[] = 'Catatan';
        }

        if ($request->file('undangan')) {
            $changed[] = 'Surat undangan';
        }

        if ($request->file('materi_upload') || $request->filled('materi_workspace_id')) {
            $changed[] = 'Materi';
        }

        return array_values(array_unique($changed));
    }

    /**
     * Arsipkan berkas yang diganti: TIDAK dihapus, tapi dicatat sebagai berkas
     * workspace di grup "Arsip" milik mahasiswa. Berkas fisik yang sama
     * diadopsi (tidak digandakan), sehingga riwayat tetap utuh dan hanya dosen
     * pembimbing/penguji (atau admin) yang boleh memusnahkannya.
     */
    private function archiveFile(
        SeminarSubmission $submission,
        ?string $path,
        ?string $originalName,
        string $label,
        string $field = WorkspaceFile::FIELD_DOKUMEN_TAMBAHAN
    ): ?WorkspaceFile {
        if (! $path) {
            return null;
        }

        $note = sprintf(
            '%s %s #%d — diganti %s',
            $label,
            $submission->jenisLabel(),
            $submission->id,
            now()->translatedFormat('d M Y H:i')
        );

        // Berkas yang sudah tercatat di workspace (materi dari workspace) cukup
        // ditandai arsip, tidak dibuatkan baris baru.
        $existing = WorkspaceFile::where('path', $path)->first();

        if ($existing) {
            $existing->update([
                'is_archived' => true,
                'archived_at' => now(),
                'archive_note' => $note,
                'archive_field' => $field,
                'bab' => WorkspaceFile::BAB_ARSIP,
            ]);

            $this->pruneArchive($submission->mahasiswa_ta_id, $field);

            return $existing;
        }

        $disk = Storage::disk('local');

        if (! $disk->exists($path)) {
            return null;
        }

        $archived = WorkspaceFile::create([
            'mahasiswa_ta_id' => $submission->mahasiswa_ta_id,
            'uploaded_by' => $submission->mahasiswaTa?->user_id ?? $submission->mahasiswaTa?->mahasiswa?->id,
            'bab' => WorkspaceFile::BAB_ARSIP,
            'original_name' => $originalName ?: basename($path),
            'path' => $path,
            'mime_type' => $disk->mimeType($path) ?: 'application/octet-stream',
            'size' => (int) $disk->size($path),
            'is_archived' => true,
            'archived_at' => now(),
            'archive_note' => $note,
            'archive_field' => $field,
        ]);

        $this->pruneArchive($submission->mahasiswa_ta_id, $field);

        return $archived;
    }

    /**
     * Batasi riwayat arsip per field: sisakan maksimal MAX_ARSIP_PER_FIELD
     * berkas terbaru, berkas paling lama ditimpa (dihapus) saat terlampaui.
     *
     * Berkas yang masih dipakai (submission aktif, dokumen tambahan aktif, atau
     * berkas workspace non-arsip) tidak pernah dihapus.
     */
    private function pruneArchive(int $mahasiswaTaId, string $field): void
    {
        $archives = WorkspaceFile::where('mahasiswa_ta_id', $mahasiswaTaId)
            ->archivedOfField($field)
            ->orderByDesc('archived_at')
            ->orderByDesc('id')
            ->get();

        foreach ($archives->slice(WorkspaceFile::MAX_ARSIP_PER_FIELD) as $old) {
            if ($this->isPathStillUsed($old->path)) {
                continue;
            }

            Storage::disk('local')->delete($old->path);
            $old->delete();
        }
    }

    /**
     * Apakah sebuah path masih dirujuk oleh data aktif.
     */
    private function isPathStillUsed(string $path): bool
    {
        return SeminarSubmission::where('undangan_path', $path)
            ->orWhere('materi_path', $path)
            ->exists()
            || SeminarSubmissionDocument::where('path', $path)->exists()
            || WorkspaceFile::where('path', $path)->where('is_archived', false)->exists();
    }

    /**
     * Hapus undangan lama saat berkas diganti SEBELUM tanggal kegiatan
     * (tidak perlu riwayat arsip).
     */
    private function purgeUndangan(SeminarSubmission $submission): void
    {
        if ($submission->undangan_path) {
            Storage::disk('local')->delete($submission->undangan_path);
        }
    }

    /**
     * Hapus materi lama saat diganti sebelum tanggal kegiatan. Materi yang
     * berasal dari workspace tidak dihapus (milik mahasiswa).
     */
    private function purgeMateri(SeminarSubmission $submission): void
    {
        if (! $submission->materiFromWorkspace() && $submission->materi_path) {
            Storage::disk('local')->delete($submission->materi_path);
        }
    }

    /**
     * Hapus dokumen tambahan permanen (dipakai saat belum lewat tanggal kegiatan).
     */
    private function purgeTambahanDocument(SeminarSubmissionDocument $document): void
    {
        if ($document->isFile() && $document->path) {
            Storage::disk('local')->delete($document->path);
        }
        $document->delete();
    }

    /**
     * Arsipkan undangan lama sebelum diganti.
     */
    private function archiveUndangan(SeminarSubmission $submission): void
    {
        $this->archiveFile(
            $submission,
            $submission->undangan_path,
            $submission->undangan_original_name,
            'Undangan',
            WorkspaceFile::FIELD_UNDANGAN
        );
    }

    /**
     * Arsipkan materi lama sebelum diganti.
     */
    private function archiveMateri(SeminarSubmission $submission): void
    {
        $this->archiveFile(
            $submission,
            $submission->materi_path,
            $submission->materi_original_name,
            'Materi',
            WorkspaceFile::FIELD_MATERI
        );
    }

    /**
     * Simpan dokumen tambahan (file + tautan) untuk submission.
     *
     * @param  array  $files  UploadedFile[]
     * @param  array  $links  string URL[]
     */
    private function storeTambahanDocuments(SeminarSubmission $submission, array $files, array $links): void
    {
        foreach ($files as $file) {
            $submission->documents()->create([
                'type' => SeminarSubmissionDocument::TYPE_FILE,
                'path' => $file->store('seminar-materials/'.$submission->mahasiswa_ta_id.'/tambahan', 'local'),
                'original_name' => $file->getClientOriginalName(),
                'size' => $file->getSize(),
            ]);
        }

        foreach ($links as $url) {
            $submission->documents()->create([
                'type' => SeminarSubmissionDocument::TYPE_LINK,
                'url' => $url,
            ]);
        }
    }

    /**
     * Hapus satu dokumen tambahan file (record + berkas fisik).
     */
    private function archiveTambahanDocument(SeminarSubmission $submission, SeminarSubmissionDocument $document): void
    {
        // Berkasnya diarsipkan (tidak dimusnahkan); tautan tidak punya berkas
        // sehingga cukup catatannya yang dihapus.
        if ($document->isFile() && $document->path) {
            $this->archiveFile($submission, $document->path, $document->original_name, 'Dokumen tambahan', WorkspaceFile::FIELD_DOKUMEN_TAMBAHAN);
        }
        $document->delete();
    }

    /**
     * Admin hanya boleh mengakses program milik institusinya sendiri.
     * system_admin dan admin tanpa institution_id (level platform) lintas institusi.
     */
    private function adminDapatAkses($user, $ta): bool
    {
        return $user->isSystemAdmin()
            || $user->institution_id === null
            || ($ta && (int) $ta->institution_id === (int) $user->institution_id);
    }

    /**
     * Otorisasi akses view. Mengembalikan redirect bila dosen belum
     * menyetujui program (arahkan ke halaman persetujuan), selain itu null/403.
     */
    private function authorizeView($user, SeminarSubmission $submission): ?RedirectResponse
    {
        $ta = $submission->mahasiswaTa;

        if ($ta && $ta->isMember($user)) {
            return null;
        }

        // Admin yang juga pembimbing/penguji program lintas institusi lanjut ke cek dosen.
        if ($user->isAdmin() && $this->adminDapatAkses($user, $ta)) {
            return null;
        }

        if ($user->isDosen() && $ta && ($ta->isPembimbing($user) || $ta->isPenguji($user))) {
            if ($ta->dosenHasGrantedAccess()) {
                return null;
            }

            return redirect()->route('approval.index')
                ->with('warning', 'Mahasiswa ini belum disetujui. Setujui programnya untuk mengakses materinya.');
        }

        abort(403);
    }

    /**
     * Otorisasi dosen terkait (pembimbing/penguji) atau admin.
     * Redirect ke halaman persetujuan bila program belum disetujui.
     */
    private function authorizeDosen($user, SeminarSubmission $submission): ?RedirectResponse
    {
        $ta = $submission->mahasiswaTa;

        // Admin yang juga pembimbing/penguji program lintas institusi lanjut ke cek dosen.
        if ($user->isAdmin() && $this->adminDapatAkses($user, $ta)) {
            return null;
        }

        if ($user->isDosen() && $ta && ($ta->isPembimbing($user) || $ta->isPenguji($user))) {
            if ($ta->dosenHasGrantedAccess()) {
                return null;
            }

            return redirect()->route('approval.index')
                ->with('warning', 'Mahasiswa ini belum disetujui. Setujui programnya untuk mengakses materinya.');
        }

        abort(403);
    }

}
