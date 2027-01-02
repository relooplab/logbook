<?php

namespace App\Models;

use App\Notifications\ActivityNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class LogbookEntry extends Model
{
    use HasFactory;

    /** Jenis submission. */
    public const JENIS_LOGBOOK = 'logbook';

    public const JENIS_REVISI = 'revisi';

    /** Status workflow. */
    public const STATUS_DRAFT = 'draft';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REVISI = 'revisi';

    public const STATUS_ARCHIVED = 'archived';

    public const STATUS_REVISION_IN_PROGRESS = 'revision_in_progress';

    /** Status perbaikan pada tabel riwayat perbaikan. */
    public const PERBAIKAN_SUDAH = 'Sudah';

    public const PERBAIKAN_SEBAGIAN = 'Sebagian';

    public const PERBAIKAN_BELUM = 'Belum';

    public const PERBAIKAN_DRAF = 'Draf';

    public const PERBAIKAN_STATUSES = [self::PERBAIKAN_SUDAH, self::PERBAIKAN_SEBAGIAN, self::PERBAIKAN_BELUM, self::PERBAIKAN_DRAF];

    public const PERBAIKAN_DRAF_LABEL = 'Draf (dari anotasi, perlu dilengkapi)';

    /** Pesan galat wajib anotasi (ID) saat kirim. */
    public const ANOTASI_REQUIRED_MESSAGE = 'Setiap jawaban harus berasal dari anotasi di PDF. Tandai di PDF lalu klik Salin.';
    public const ANOTASI_MIN_MESSAGE = 'Buat minimal 1 anotasi di PDF lalu klik Salin.';
    public const REVISI_REASON_REQUIRED_MESSAGE = 'Tuliskan tanggapan perbaikan untuk setiap baris.';
    public const ANOTASI_EMPTY_MESSAGE = 'Catatan anotasi tidak boleh kosong. Tulis catatan pada PDF lalu kirim ulang.';
    public const KATEGORI_INVALID_MESSAGE = 'Kategori hanya boleh Progres, Pertanyaan, atau Kendala.';
    public const STALE_VERSION_MESSAGE = 'Data sudah berubah di tab lain. Muat ulang lalu coba lagi.';
    public const FILE_VERSION_CONFLICT_MESSAGE = 'Berkas PDF sudah berubah versi. Muat ulang halaman lalu tandai ulang.';
    public const DRAFT_RETRY_CONFLICT_MESSAGE = 'Draf dari percobaan sebelumnya sudah tersimpan. Muat ulang halaman untuk melanjutkannya.';
    public const TEXT_CONFLICT_MESSAGE = 'Teks kartu dan teks anotasi berbeda. Pilih salah satu teks sebelum mengirim.';
    public const INVALID_ANNOTATION_MESSAGE = 'Anotasi tidak valid untuk entri, program, atau versi berkas ini.';
    public const INVALID_PLACEMENT_MESSAGE = 'Tandai lokasi di PDF yang valid (halaman dan area) sebelum menyimpan anotasi.';
    public const INVALID_SOURCE_MESSAGE = 'Komentar dosen sumber tidak sah untuk entri dan versi ini.';
    public const INVALID_ANNOTATION_PAYLOAD_MESSAGE = 'Payload anotasi tidak valid untuk dokumen ini. Tandai ulang lokasi di PDF lalu simpan.';
    public const VERSION_REQUIRED_MESSAGE = 'Versi data belum dikirim. Muat ulang halaman lalu coba lagi.';

    public const KARTU_BELUM_LENGKAP_MESSAGE = 'Lengkapi kartu jawabannya dulu (buka PDF, tandai, lalu salin) sebelum dikirim.';

    public const MAX_REVISION_ROUND = 3;

    public const JENISES = [self::JENIS_LOGBOOK, self::JENIS_REVISI];

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SUBMITTED,
        self::STATUS_APPROVED,
        self::STATUS_REVISI,
        self::STATUS_ARCHIVED,
        self::STATUS_REVISION_IN_PROGRESS,
    ];

    /**
     * Label status operasional (bahasa yang jelas & tidak ambigu).
     */
    public const STATUS_LABELS = [
        self::STATUS_DRAFT => 'Draf',
        self::STATUS_SUBMITTED => 'Menunggu Review',
        self::STATUS_APPROVED => 'Disetujui',
        self::STATUS_REVISI => 'Revisi Diminta',
        self::STATUS_ARCHIVED => 'Diarsipkan',
        self::STATUS_REVISION_IN_PROGRESS => 'Revisi Sedang Dikerjakan',
    ];

    /**
     * Label status tampilan. Entri yang sudah punya revisi anak (terkunci)
     * ditampilkan "Terkunci" — semua perbaikan lewat jalur revisi baru.
     */
    public function statusLabel(): string
    {
        if ($this->status !== self::STATUS_ARCHIVED && $this->isLockedByActiveRevision()) {
            return 'Terkunci';
        }

        return self::STATUS_LABELS[$this->status] ?? ucfirst(str_replace('_', ' ', $this->status));
    }

    protected $fillable = [
        'mahasiswa_ta_id',
        'parent_entry_id',
        'seminar_submission_id',
        'revision_round',
        'dosen_id',
        'tanggal_bimbingan',
        'tanggal_pengiriman',
        'topik',
        'sesi_ke',
        'jenis',
        'progres_kendala',
        'riwayat_perbaikan',
        'lampiran_path',
        'lampiran_size',
        'lampiran_original_name',
        'catatan_perbaikan_path',
        'catatan_perbaikan_size',
        'catatan_original_name',
        'feedback_dosen',
        'archive_reason',
        'archived_at',
        'archived_by',
        'feedback_note',
        'status',
        'submitted_at',
        'reviewed_at',
        'review_opened_at',
        'review_opened_by',
        'content_version',
        'file_version',
        'operation_id',
        'operation_actor_id',
        'review_cycle',
        'review_state_version',
        'review_source_cycle',
        'operation_hash',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_bimbingan' => 'date',
            'tanggal_pengiriman' => 'date',
            'sesi_ke' => 'integer',
            'revision_round' => 'integer',
            'riwayat_perbaikan' => 'array',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'archived_at' => 'datetime',
            'review_opened_at' => 'datetime',
            'content_version' => 'integer',
            'file_version' => 'integer',
            'review_cycle' => 'integer',
            'review_state_version' => 'integer',
            'review_source_cycle' => 'integer',
        ];
    }

    public function mahasiswaTa(): BelongsTo
    {
        return $this->belongsTo(MahasiswaTa::class);
    }

    /** Entri asal yang direvisi oleh entri ini (parent). */
    protected static function booted(): void
    {
        // Rantai revisi dari catatan seminar: jawaban mewarisi asalnya dan
        // selalu ditujukan ke dosen pemberi catatan.
        static::saving(function (LogbookEntry $entry) {
            if ($entry->exists && ! $entry->isDirty(['parent_entry_id', 'dosen_id'])) {
                return;
            }
            if (! $entry->parent_entry_id) {
                // Draf jawaban yang dilepas dari induknya bukan lagi bagian rantai.
                if ($entry->exists && $entry->isDirty('parent_entry_id')) {
                    $entry->seminar_submission_id = null;
                }

                return;
            }
            $parent = static::query()->find($entry->parent_entry_id);
            if (! $parent?->seminar_submission_id) {
                if ($entry->seminar_submission_id) {
                    $entry->seminar_submission_id = null;
                }

                return;
            }
            $entry->seminar_submission_id = $parent->seminar_submission_id;
            if ($reviewerId = $parent->exclusiveReviewerId()) {
                $entry->dosen_id = $reviewerId;
            }
        });
    }

    public function seminarSubmission(): BelongsTo
    {
        return $this->belongsTo(SeminarSubmission::class, 'seminar_submission_id');
    }

    /** Nama rantai revisi dari materi seminar, null untuk entri lain. */
    public function seminarLabel(): ?string
    {
        if (! $this->seminar_submission_id) {
            return null;
        }

        return 'Catatan '.($this->seminarSubmission?->jenisLabel() ?? 'Seminar');
    }

    /** Entri pembuka yang dibuat dosen dari catatan materi, bukan sesi mahasiswa. */
    public function isSeminarRoot(): bool
    {
        return (bool) $this->seminar_submission_id && ! $this->parent_entry_id;
    }

    /**
     * Dosen pemberi catatan seminar adalah satu-satunya yang memutuskan rantai
     * ini. Bila ia tidak lagi bertugas di program, aturan biasa berlaku.
     */
    public function exclusiveReviewerId(): ?int
    {
        if (! $this->seminar_submission_id || ! $this->dosen_id) {
            return null;
        }
        $assigned = array_map('intval', $this->mahasiswaTa?->allDosenIds() ?? []);

        return in_array((int) $this->dosen_id, $assigned, true) ? (int) $this->dosen_id : null;
    }

    /** Padanan SQL dari exclusiveReviewerId() untuk antrean review. */
    public function scopeReviewableBy(Builder $query, int $userId): Builder
    {
        $table = $this->getTable();

        return $query->where(function (Builder $q) use ($table, $userId) {
            $q->whereNull($table.'.seminar_submission_id')
                ->orWhereNull($table.'.dosen_id')
                ->orWhere($table.'.dosen_id', $userId)
                ->orWhereNotExists(function ($sub) use ($table) {
                    $sub->selectRaw('1')->from((new MahasiswaTa)->getTable().' as seminar_ta')
                        ->whereColumn('seminar_ta.id', $table.'.mahasiswa_ta_id')
                        ->where(function ($assigned) use ($table) {
                            foreach (['pembimbing_1_id', 'pembimbing_2_id', 'penguji_1_id', 'penguji_2_id'] as $column) {
                                $assigned->orWhereColumn('seminar_ta.'.$column, $table.'.dosen_id');
                            }
                        });
                });
        });
    }

    public function parentEntry(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_entry_id');
    }

    /** Entri-entri revisi yang merujuk ke entri ini (children). */
    public function revisionChildren(): HasMany
    {
        return $this->hasMany(self::class, 'parent_entry_id');
    }

    public function dosen(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dosen_id');
    }

    /** Reviewer terakhir yang membuka PDF entri ini (sinyal sejawat). */
    public function reviewOpener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'review_opened_by');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(PdfComment::class, 'logbook_entry_id');
    }

    public function actionItems(): HasMany
    {
        return $this->hasMany(ActionItem::class, 'logbook_entry_id');
    }

    /** Permintaan dosen yang sudah terbit pada entri ini (semua siklus). */
    public function reviewRequests(): HasMany
    {
        return $this->hasMany(LogbookReviewRequest::class, 'logbook_entry_id');
    }

    /**
     * Umpan balik dosen dalam satu teks. Dosen bisa meminta revisi hanya lewat
     * tanda di PDF tanpa pesan tertulis; isinya diambil dari permintaan
     * perbaikan yang terbit pada siklus review berjalan.
     */
    public function feedbackText(): string
    {
        $message = trim((string) $this->feedback_dosen);
        if ($message !== '') {
            return $message;
        }

        $cycle = max(1, (int) ($this->review_cycle ?? 1));
        $requests = $this->reviewRequests
            ->filter(fn (LogbookReviewRequest $r) => $r->isPerbaikan() && $r->published_at !== null && $r->cycle === $cycle)
            ->sortBy('id')
            ->map(function (LogbookReviewRequest $r): string {
                $text = trim((string) ($r->instruction ?: $r->text_snapshot));

                return $text === '' ? '' : ($r->page_number ? '(Hal. '.$r->page_number.') ' : '').$text;
            })
            ->filter()
            ->values();

        return $requests->count() > 1
            ? $requests->map(fn (string $text, int $i) => ($i + 1).'. '.$text)->implode("\n")
            : (string) $requests->first();
    }

    public function scopeJenis($query, $jenis): Builder
    {
        return $query->where('jenis', $jenis);
    }

    public function scopeStatus($query, $status): Builder
    {
        return $query->where('status', $status);
    }

    /**
     * Draf belum dikirim: submitted_at kosong DAN status draft, atau status
     * revision_in_progress khusus jenis revisi. Sama dengan aturan induk sah
     * RevisionChain::isValidParent(). Induk lama berjenis logbook berstatus
     * revision_in_progress dengan submitted_at kosong BUKAN draf.
     */
    public function isUnsentDraft(): bool
    {
        return $this->submitted_at === null
            && ($this->status === self::STATUS_DRAFT
                || ($this->status === self::STATUS_REVISION_IN_PROGRESS && $this->jenis === self::JENIS_REVISI));
    }

    /**
     * Scope kebalikan isUnsentDraft(): keluarkan draf belum dikirim dari
     * query daftar/ringkasan yang dibaca dosen. Entri revision_in_progress
     * dengan submitted_at terisi atau berjenis logbook (induk lama) tetap lolos.
     */
    /** Padanan kueri LogbookEntryPolicy::assignedDosen(). */
    public function scopeAssignedTo(Builder $query, int $dosenId): Builder
    {
        return $query->where(function (Builder $q) use ($dosenId) {
            $q->where('dosen_id', $dosenId)
                ->orWhereHas('mahasiswaTa', fn ($ta) => $ta->where(fn ($w) => $w
                    ->where('pembimbing_1_id', $dosenId)
                    ->orWhere('pembimbing_2_id', $dosenId)
                    ->orWhere('penguji_1_id', $dosenId)
                    ->orWhere('penguji_2_id', $dosenId)))
                ->orWhere(fn (Builder $w) => $w->whereNull('dosen_id')
                    ->whereHas('parentEntry', fn ($parent) => $parent->where('dosen_id', $dosenId)))
                ->orWhereHas('revisionChildren', fn ($child) => $child->excludeUnsentDrafts()->where('dosen_id', $dosenId));
        });
    }

    public function scopeExcludeUnsentDrafts(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->whereNotNull('submitted_at')
                ->orWhereNotIn('status', [self::STATUS_DRAFT, self::STATUS_REVISION_IN_PROGRESS])
                ->orWhere(function (Builder $q) {
                    $q->where('status', self::STATUS_REVISION_IN_PROGRESS)
                        ->where(function (Builder $q) {
                            $q->whereNull('jenis')->orWhere('jenis', '!=', self::JENIS_REVISI);
                        });
                });
        });
    }

    /**
     * Rantai leluhur (induk langsung ke akar) yang boleh dirender untuk
     * pembaca. Untuk dosen bukan admin, rantai dipotong pada leluhur pertama
     * yang belum terkirim (isUnsentDraft()); node itu dan di atasnya tidak
     * termasuk. Mahasiswa/admin melihat rantai apa adanya.
     *
     * @return array<int, self>
     */
    public function visibleAncestorChain(?User $viewer = null): array
    {
        $viewer ??= auth()->user();
        $hideUnsentDrafts = $viewer && $viewer->isDosen() && ! $viewer->isAdmin();

        $chain = [];
        $seen = [(int) $this->id => true];
        $cursor = $this->parentEntry;
        $depth = 0;
        while ($cursor && $depth < 5) {
            $id = (int) $cursor->id;
            if (isset($seen[$id])) {
                break;
            }
            if ($hideUnsentDrafts && $cursor->isUnsentDraft()) {
                break;
            }
            $seen[$id] = true;
            $chain[] = $cursor;
            $cursor = $cursor->parentEntry;
            $depth++;
        }

        return $chain;
    }

    /**
     * True when the entry still allows editing by the owner (draft).
     * Begitu entri sudah masuk alur review (submitted/approved/revisi),
     * entri tidak boleh diedit langsung; perbaikan harus lewat jalur revisi baru.
     */
    public function isEditable(): bool
    {
        if ($this->submitted_at !== null) {
            return false;
        }

        if ($this->isLockedByActiveRevision()) {
            return false;
        }

        // Hak edit tidak bergantung pada definisi draf dosen: semua entri
        // berstatus draft / revision_in_progress yang belum terkirim dapat diedit.
        return $this->status === self::STATUS_DRAFT
            || $this->status === self::STATUS_REVISION_IN_PROGRESS;
    }

    /**
     * Entri dikunci permanen dari edit/submit ulang bila sudah pernah menjadi
     * parent revisi. Semua perbaikan selanjutnya harus lewat jalur revisi baru.
     */
    public function isLockedByActiveRevision(): bool
    {
        if (array_key_exists('revision_children_exists', $this->attributes)) {
            return (bool) $this->attributes['revision_children_exists'];
        }

        return $this->revisionChildren()->exists();
    }

    /**
     * Revisi yang masih menggantung untuk satu program: entri berstatus
     * "revisi diminta" yang belum punya anak revisi aktif, ditambah draf
     * revisi (draft / sedang dikerjakan, belum dikirim) milik mahasiswa.
     * Satu definisi tunggal — dipakai gerbang logbook baru, dashboard,
     * banner, dan test agar tidak ada tiga definisi berbeda.
     *
     * @return \Illuminate\Support\Collection<int, self>
     */
    public static function pendingRevisionsFor(?MahasiswaTa $ta): \Illuminate\Support\Collection
    {
        if (! $ta) {
            return collect();
        }

        $activeChildStatuses = [self::STATUS_REVISION_IN_PROGRESS, self::STATUS_SUBMITTED];

        // Induk yang diminta revisi tapi belum dijawab revisi aktif.
        $requested = $ta->entries()
            ->where('status', self::STATUS_REVISI)
            ->whereDoesntHave('revisionChildren', function ($q) use ($activeChildStatuses) {
                $q->whereIn('status', $activeChildStatuses);
            })
            ->orderByDesc('reviewed_at')
            ->orderByDesc('id')
            ->get();

        // Draf revisi yang belum dikirim (termasuk mandiri tanpa induk).
        $drafts = $ta->entries()
            ->where('jenis', self::JENIS_REVISI)
            ->whereIn('status', [self::STATUS_DRAFT, self::STATUS_REVISION_IN_PROGRESS])
            ->whereNull('submitted_at')
            ->orderByDesc('id')
            ->get()
            ->filter(fn (self $e) => $e->isEditable());

        // Tindak lanjut: jawaban revisi yang sudah dikirim dan dosen
        // memberi feedback terbuka TANPA keputusan formal — tanpa ini
        // mahasiswa pathless (bukan draf, bukan 'revisi diminta').
        $followUps = $ta->entries()
            ->where('jenis', self::JENIS_REVISI)
            ->whereNotNull('submitted_at')
            ->whereIn('status', [self::STATUS_SUBMITTED, self::STATUS_REVISION_IN_PROGRESS])
            ->whereDoesntHave('revisionChildren', function ($q) use ($activeChildStatuses) {
                $q->whereIn('status', $activeChildStatuses);
            })
            ->whereHas('comments', function ($q) {
                $q->whereNotNull('published_at')
                    ->where('resolution_status', \App\Models\PdfComment::STATUS_OPEN)
                    ->whereHas('user', fn ($u) => $u->role('dosen'));
            })
            ->orderByDesc('reviewed_at')
            ->orderByDesc('id')
            ->get();

        return $requested->concat($drafts)->concat($followUps)->unique('id')->values();
    }

    /**
     * Ada feedback dosen yang masih terbuka pada entri ini.
     */
    public function hasOpenDosenFeedback(): bool
    {
        return $this->comments()
            ->whereNotNull('published_at')
            ->where('resolution_status', \App\Models\PdfComment::STATUS_OPEN)
            ->whereHas('user', fn ($q) => $q->role('dosen'))
            ->exists();
    }

    /**
     * Jawaban revisi yang sudah dikirim tapi dosen memberi feedback
     * terbuka tanpa keputusan formal: layak dijawab ronde lanjutan
     * (tanpa anak revisi aktif). Cegah status buntu revision_in_progress
     * yang sudah submit — bukan draf, bukan 'revisi diminta'.
     */
    public function needsFollowUpAnswer(): bool
    {
        if ($this->jenis !== self::JENIS_REVISI || $this->submitted_at === null) {
            return false;
        }
        if (! in_array($this->status, [self::STATUS_SUBMITTED, self::STATUS_REVISION_IN_PROGRESS], true)) {
            return false;
        }
        $activeChildStatuses = [self::STATUS_REVISION_IN_PROGRESS, self::STATUS_SUBMITTED];
        if ($this->revisionChildren()->whereIn('status', $activeChildStatuses)->exists()) {
            return false;
        }

        return $this->hasOpenDosenFeedback();
    }

    /**
     * Revisi pending dikelompokkan per-thread (satu akar rantai = satu item).
     * Badge navigasi menghitung aksi yang bisa diklik, bukan baris DB:
     * induk + anak revisinya di utas yang sama dihitung 1.
     * Tiap item: ['root' => akar rantai, 'items' => koleksi pending di utas itu].
     *
     * @return \Illuminate\Support\Collection<int, array{root: self, items: \Illuminate\Support\Collection<int, self>}>
     */
    public static function pendingRevisionThreadsFor(?MahasiswaTa $ta): \Illuminate\Support\Collection
    {
        $pending = self::pendingRevisionsFor($ta);
        if ($pending->isEmpty()) {
            return collect();
        }

        $threads = [];
        foreach ($pending as $entry) {
            $root = $entry;
            $guard = 0;
            while ($root->parent_entry_id && $guard < 20) {
                $parent = $root->parentEntry;
                if (! $parent) {
                    break;
                }
                $root = $parent;
                $guard++;
            }
            // Induk di luar daftar pending tetap jadi kunci thread.
            $threads[$root->id] ??= ['root' => $root, 'items' => collect()];
            if (! $threads[$root->id]['items']->contains('id', $entry->id)) {
                $threads[$root->id]['items']->push($entry);
            }
        }

        return collect(array_values($threads))
            ->sortBy(fn (array $t) => $t['root']->id)
            ->values();
    }

    /**
     * Satu aksi lanjutan paling relevan untuk revisi pending: lanjutkan draf
     * bila ada, sonst buat revisi dari induk yang diminta revisi, sonst
     * jawab tindak lanjut (jawaban terkirim + feedback dosen terbuka).
     * Label memakai satu nama: "Kirim Perbaikan".
     */
    public static function pendingRevisionActionFor(?MahasiswaTa $ta): ?array
    {
        $pending = self::pendingRevisionsFor($ta);
        if ($pending->isEmpty()) {
            return null;
        }

        $draft = $pending->first(fn (self $e) => $e->jenis === self::JENIS_REVISI && $e->isEditable());
        if ($draft) {
            return [
                'label' => 'Kirim Perbaikan',
                'url' => route('logbook.edit', $draft),
                'entry' => $draft,
                'kind' => 'draft',
            ];
        }

        $parent = $pending->first(fn (self $e) => $e->status === self::STATUS_REVISI);
        if ($parent) {
            return [
                'label' => 'Kirim Perbaikan',
                'url' => route('logbook.create-revisi', [
                    'parent_entry_id' => $parent->id,
                    'program' => $parent->mahasiswaTa?->jenis,
                ]),
                'entry' => $parent,
                'kind' => 'parent',
            ];
        }

        $followUp = $pending->first(fn (self $e) => $e->needsFollowUpAnswer());
        if ($followUp) {
            return [
                'label' => 'Kirim Perbaikan',
                'url' => route('logbook.create-revisi', [
                    'parent_entry_id' => $followUp->id,
                    'program' => $followUp->mahasiswaTa?->jenis,
                ]),
                'entry' => $followUp,
                'kind' => 'parent',
            ];
        }

        return null;
    }

    /**
     * Judul pendek entri untuk banner: "Sesi 3" untuk logbook,
     * "Jawaban Sesi 3" untuk revisi berinduk, "Jawaban baru" bila yatim.
     */
    public function shortTitle(): string
    {
        if ($label = $this->seminarLabel()) {
            return $this->parent_entry_id ? 'Jawaban '.$label : $label;
        }

        if ($this->jenis === self::JENIS_REVISI) {
            $parentSesi = $this->parentEntry?->sesi_ke;
            return $parentSesi ? 'Jawaban Sesi '.$parentSesi : 'Jawaban baru';
        }

        return $this->sesi_ke ? 'Sesi '.$this->sesi_ke : 'Logbook';
    }

    /**
     * Apakah entri ini sudah melewati batas sesi revisi yang wajar.
     */
    public function exceedsRevisionRoundLimit(): bool
    {
        return $this->jenis === self::JENIS_REVISI
            && $this->revision_round >= self::MAX_REVISION_ROUND;
    }

    /**
     * Tanggal yang ditampilkan: Tanggal Bimbingan untuk logbook,
     * Tanggal Pengiriman untuk revisi (agar tidak kosong).
     */
    public function getTanggalTampilAttribute(): ?Carbon
    {
        // toDate() mengembalikan CarbonDateTime (bukan Carbon) sehingga
        // melanggar return type — pakai copy()->startOfDay() yang setipe.
        return $this->jenis === self::JENIS_REVISI
            ? ($this->tanggal_pengiriman ?? $this->submitted_at?->copy()->startOfDay())
            : $this->tanggal_bimbingan;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    /**
     * Entri yang sudah disetujui masih bisa dibuka kembali oleh dosen
     * pembimbing (batal ke menunggu-review atau minta revisi lagi).
     */
    public function isReopenable(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    /**
     * Penerima yang dipilih mahasiswa tersimpan di dosen_id untuk logbook dan
     * revisi. Entri lama tanpa dosen_id tetap jatuh ke pembimbing program.
     */
    public function reviewDosen(): ?User
    {
        $ta = $this->mahasiswaTa;

        if ($this->dosen_id) {
            return $this->dosen;
        }

        if ($ta) {
            if ($ta->pembimbing_1_id) {
                return User::find($ta->pembimbing_1_id);
            }
            if ($ta->pembimbing_2_id) {
                return User::find($ta->pembimbing_2_id);
            }
        }

        // Entri revisi tanpa dosen_id: pakai dosen_id entri asal (parent).
        if ($this->parent_entry_id) {
            return $this->parentEntry?->dosen;
        }

        return null;
    }

    /**
     * Notify pemilik TA + pembimbing (DB + email) dengan pesan tertentu.
     */
    public function notifyParties(string $message, ?string $url = null, string $subject = 'Pemberitahuan Logbook'): void
    {
        $recipients = [];
        if ($ownerId = $this->mahasiswaTa?->user_id) {
            $recipients[] = $ownerId;
        }
        // Draf belum dikirim tidak boleh mengirim tautan entri ke dosen.
        if (! $this->isUnsentDraft() && ($dosen = $this->reviewDosen())) {
            $recipients[] = $dosen->id;
        }

        $recipients = array_unique(array_filter($recipients));

        foreach ($recipients as $id) {
            if ($user = User::find($id)) {
                try {
                    $user->notify(new ActivityNotification($message, $url, $subject));
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }
    }

    /**
     * Notify pembimbing bahwa ada entri baru menunggu review.
     */
    public function notifyDosen(string $message, ?string $url = null, string $subject = 'Entri Baru Menunggu Review'): void
    {
        if ($this->isUnsentDraft()) {
            return;
        }

        if ($dosen = $this->reviewDosen()) {
            try {
                $dosen->notify(new ActivityNotification($message, $url, $subject));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * Notify penerima entri dan pembimbing program (CC) tanpa duplikasi.
     */
    public function notifyReviewers(string $message, ?string $url = null, string $subject = 'Entri Baru Menunggu Review'): void
    {
        if ($this->isUnsentDraft()) {
            return;
        }

        $recipients = [$this->reviewDosen()?->id];

        $recipients[] = $this->mahasiswaTa?->pembimbing_1_id;
        $recipients[] = $this->mahasiswaTa?->pembimbing_2_id;

        $recipients = array_unique(array_filter($recipients));

        foreach ($recipients as $id) {
            if ($user = User::find($id)) {
                try {
                    $user->notify(new ActivityNotification($message, $url, $subject));
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }
    }

    /**
     * Status klaim mahasiswa yang berlaku pada baris; null untuk tanpa status
     * maupun data lama berstatus Draf.
     */
    public static function perbaikanStatus(mixed $row): ?string
    {
        $row = is_array($row) ? $row : [];
        $status = $row['status'] ?? null;

        return in_array($status, [self::PERBAIKAN_SUDAH, self::PERBAIKAN_SEBAGIAN, self::PERBAIKAN_BELUM], true)
            ? $status
            : null;
    }

    /**
     * Kriteria "baris perbaikan lengkap" untuk kiriman lama: halaman +
     * komentar dosen + perbaikan. Hanya untuk hitungan klaim kiriman lama,
     * bukan gerbang kirim atau peringatan jawaban belum dijawab;
     * ReviewRoundService memakainya untuk data lama.
     */
    public static function isPerbaikanRowComplete(mixed $row): bool
    {
        $row = is_array($row) ? $row : [];

        return filled($row['halaman'] ?? null)
            && filled($row['komentar_dosen'] ?? null)
            && filled($row['perbaikan'] ?? null);
    }

    public function completePerbaikanRows(): \Illuminate\Support\Collection
    {
        return collect($this->riwayat_perbaikan ?? [])->filter(fn ($row) => self::isPerbaikanRowComplete($row));
    }

    /**
     * ID anotasi efektif satu kartu: field baru anotasi_comment_id; fallback
     * komentar_comment_id untuk kartu pull lama (hanya sah bila ID itu
     * memang PdfComment mahasiswa pada entri ini — dicek pemanggil).
     */
    public function rowAnotasiCommentId(array $row): ?int
    {
        foreach (['anotasi_comment_id', 'komentar_comment_id'] as $key) {
            $value = $row[$key] ?? null;
            if ($value !== null && $value !== '' && (int) $value > 0) {
                return (int) $value;
            }
        }

        return null;
    }

    /**
     * ID anotasi mahasiswa pada entri ini yang sah untuk baris kartu.
     *
     * @param  array<int,int>  $allowedIds
     */
    public function resolveRowAnotasiId(array $row, array $allowedIds): ?int
    {
        $id = $this->rowAnotasiCommentId($row);

        return ($id && in_array($id, array_map('intval', $allowedIds), true)) ? $id : null;
    }

    /**
     * Peta id => page_number anotasi mahasiswa (file_type draft) pada entri ini.
     *
     * @return array<int,int>
     */
    public function annotationPages(?int $userId = null): array
    {
        $query = $this->comments()->where('file_type', PdfComment::FILE_TYPE_DRAFT);
        if ($userId !== null) {
            $query->where('user_id', $userId);
        }

        return $query->pluck('page_number', 'id')
            ->mapWithKeys(fn ($page, $id) => [(int) $id => (int) ($page ?? 0)])
            ->all();
    }

    /**
     * Validasi server kartu jawaban saat kirim: min 1, lengkap (aturan lama),
     * setiap kartu terhubung ke anotasi mahasiswa pengirim pada entri ini,
     * dan tidak ada anotasi yang dipakai dua kartu.
     *
     * @return string|null pesan galat pertama, atau null bila valid
     */
    public function cardValidationError(array $rows, ?int $userId = null): ?string
    {
        $rows = collect($rows)->filter(fn ($row) => is_array($row))->values()->all();
        if (count($rows) === 0) {
            return self::ANOTASI_MIN_MESSAGE;
        }

        $userId ??= $this->mahasiswaTa?->user_id;
        $allowedIds = $this->comments()
            ->where('file_type', PdfComment::FILE_TYPE_DRAFT)
            ->where('user_id', $userId)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $seen = [];
        $incomplete = false;
        foreach ($rows as $row) {
            if (! self::isPerbaikanRowComplete($row)) {
                $incomplete = true;
            }
            $id = $this->rowAnotasiCommentId($row);
            if (! $id || ! in_array($id, $allowedIds, true) || isset($seen[$id])) {
                return self::ANOTASI_REQUIRED_MESSAGE;
            }
            $seen[$id] = true;
        }

        return $incomplete ? self::KARTU_BELUM_LENGKAP_MESSAGE : null;
    }

    /**
     * Hapus kartu yang merujuk anotasi tertentu dari draf ini (dipakai saat
     * anotasi mahasiswa dihapus). Entri terkirim tidak disentuh.
     */
    public function removeCardsForAnnotation(int $commentId): bool
    {
        if (! $this->isEditable()) {
            return false;
        }

        $rows = collect($this->riwayat_perbaikan ?? [])
            ->filter(fn ($row) => is_array($row))
            ->values();
        $filtered = $rows->reject(function ($row) use ($commentId) {
            return (int) ($row['anotasi_comment_id'] ?? 0) === $commentId
                || (int) ($row['komentar_comment_id'] ?? 0) === $commentId;
        })->values()->all();

        if (count($filtered) === $rows->count()) {
            return false;
        }

        $this->update(['riwayat_perbaikan' => $filtered ?: null]);

        return true;
    }

    public function incompletePerbaikanCount(): int
    {
        return collect($this->riwayat_perbaikan ?? [])->count() - $this->completePerbaikanRows()->count();
    }

    /** Isi notifikasi pengiriman entri, termasuk identitas mahasiswa pemilik program. */
    public function reviewSubmissionMessage(?string $recipientRole = null): string
    {
        $student = $this->mahasiswaTa?->mahasiswa;
        $identity = $student?->name ?: 'Mahasiswa';
        if ($student?->nim) {
            $identity .= ' (NIM '.$student->nim.')';
        }

        $entry = $this->jenis === self::JENIS_REVISI
            ? 'entri revisi'
            : 'entri logbook sesi '.$this->sesi_ke;

        return $identity.' mengirim '.$entry.' untuk direview'
            .($recipientRole ? ' oleh '.$recipientRole : '').'.';
    }
}
