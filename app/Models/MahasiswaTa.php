<?php

namespace App\Models;

use App\Models\Scopes\InstitutionScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class MahasiswaTa extends Model
{
    use HasFactory;

    protected $table = 'mahasiswa_ta';

    /**
     * Mode institusi: batasi query ke institusi aktif (tenant scope).
     */
    protected static function booted(): void
    {
        static::addGlobalScope(new InstitutionScope());
    }

    /** Jenis program mahasiswa. */
    public const JENIS_TA = 'ta';
    public const JENIS_KP = 'kp';
    public const JENISES = [self::JENIS_TA, self::JENIS_KP];

    /** Fase perjalanan TA. */
    public const FASES = [
        'penyusunan_proposal' => 'Penyusunan Proposal',
        'proposal' => 'Seminar Proposal',
        'pengumpulan_data' => 'Pengumpulan Data',
        'penyusunan_laporan' => 'Penyusunan Laporan',
        'seminar_hasil' => 'Seminar Hasil',
        'draft_sidang' => 'Draft Sidang',
        'sidang' => 'Sidang',
        'achievement' => 'Selesai',
    ];

    /** Fase perjalanan KP. */
    public const FASES_KP = [
        'pelaksanaan' => 'Pelaksanaan',
        'laporan' => 'Penyusunan Laporan',
        'seminar_kp' => 'Seminar KP',
        'selesai' => 'Selesai',
    ];

    /** Status siklus TA. */
    public const STATUS_AKTIF = 'aktif';
    public const STATUS_TAMAT = 'tamat';
    public const STATUS_NONAKTIF = 'nonaktif';
    public const STATUS_PENDING_APPROVAL = 'pending_approval';
    public const STATUS_DITOLAK = 'ditolak';
    public const STATUS_TA = [
        self::STATUS_AKTIF,
        self::STATUS_TAMAT,
        self::STATUS_NONAKTIF,
        self::STATUS_PENDING_APPROVAL,
        self::STATUS_DITOLAK,
    ];

    protected $fillable = [
        'institution_id',
        'user_id',
        'jenis',
        'judul_ta',
        'tempat_kp',
        'alamat_perusahaan',
        'jenis_instansi',
        'profil_perusahaan',
        'pembimbing_1_id',
        'pembimbing_2_id',
        'pembimbing_lapangan',
        'penguji_1_id',
        'penguji_2_id',
        'target_sesi',
        'periode_mulai',
        'periode_selesai',
        'fase',
        'status_ta',
        'alasan_ditolak',
        'selesai_at',
        'selesai_oleh_id',
        'selesai_cara',
        'selesai_catatan',
        'revisi_dibuka_at',
    ];

    /** Cara program mencapai fase akhir (kolom `selesai_cara`). */
    public const SELESAI_FINALISASI = 'finalisasi';

    public const SELESAI_DITETAPKAN = 'ditetapkan';

    protected function casts(): array
    {
        return [
            'target_sesi' => 'integer',
            'periode_mulai' => 'date',
            'periode_selesai' => 'date',
            'selesai_at' => 'datetime',
            'revisi_dibuka_at' => 'datetime',
        ];
    }

    /** Dosen yang menyetujui berkas terakhir atau menetapkan program selesai. */
    public function selesaiOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'selesai_oleh_id');
    }

    /** Kunci fase terakhir sesuai jenis program (TA: achievement, KP: selesai). */
    public function finalFaseKey(): string
    {
        $keys = array_keys($this->isKp() ? self::FASES_KP : self::FASES);

        return end($keys);
    }

    /** Fase tepat sebelum fase terakhir (TA: sidang, KP: seminar_kp). */
    public function preFinalFaseKey(): string
    {
        $keys = array_keys($this->isKp() ? self::FASES_KP : self::FASES);

        return $keys[count($keys) - 2];
    }

    public function isFinalFase(): bool
    {
        return $this->fase === $this->finalFaseKey();
    }

    /** Sidang TA terakhir berhasil 'mengulang' — belum boleh dianggap selesai. */
    public function sidangTerakhirMengulang(): bool
    {
        if (! $this->isTa()) {
            return false;
        }

        return $this->sidangs()->where('jenis', Sidang::JENIS_SIDANG)->orderByDesc('tanggal')->orderByDesc('id')->value('hasil') === Sidang::HASIL_MENGULANG;
    }

    /**
     * Tahap penyelesaian: program aktif yang sudah mengirim bahan sidang (TA) /
     * seminar KP, atau yang sudah di fase akhir. Dashboard mahasiswa dan menu
     * Finalisasi memakai aturan yang sama.
     *
     * Sengaja hanya "bahan sidang dikirim" (bukan "ada baris Sidang"): baris sidang
     * bisa dibuat dosen untuk mahasiswa yang masih di fase lain (mis. jadwal sidang
     * lama), dan itu tidak boleh mengubah dashboard mahasiswa.
     */
    public function inCompletionStage(): bool
    {
        if ($this->status_ta !== self::STATUS_AKTIF) {
            return false;
        }
        if ($this->isFinalFase()) {
            return true;
        }

        // Perbaikan pasca-unlock (Opsi A) tetap dapat diakses walau program
        // sebelumnya Selesai manual tanpa record bahan sidang/seminar. Pengecualian
        // ini hanya didasarkan pada penanda eksplisit buka-kembali dari fase akhir
        // (`revisi_dibuka_at`) di fase sesudah dibuka (TA: sidang, KP: seminar_kp),
        // sehingga bertahan saat draf/kirim ulang tanpa mengubah aturan pra-sidang
        // biasa maupun reject/unlock yang terjadi sebelum pernah Selesai.
        if ($this->fase === $this->preFinalFaseKey() && $this->revisi_dibuka_at !== null) {
            return true;
        }

        $jenis = $this->isKp() ? SeminarSubmission::JENIS_SEMINAR_KP : SeminarSubmission::JENIS_SIDANG;

        return $this->seminarSubmissions()
            ->where('jenis', $jenis)
            ->where('status', SeminarSubmission::STATUS_SUBMITTED)
            ->exists();
    }

    public function isTa(): bool
    {
        return $this->jenis === self::JENIS_TA;
    }

    public function isKp(): bool
    {
        return $this->jenis === self::JENIS_KP;
    }

    /**
     * Label program: "TA" atau "KP" (bisa dikustom per prodi/departemen).
     */
    public function jenisLabel(): string
    {
        return app(\App\Services\ProgramNamingService::class)->jenisLabel($this);
    }

    public function jenisLabelLengkap(): string
    {
        return app(\App\Services\ProgramNamingService::class)->jenisLabelLengkap($this);
    }

    public function faseLabel(): string
    {
        return app(\App\Services\ProgramNamingService::class)->faseLabel($this);
    }

    public function faseIndex(): int
    {
        $keys = $this->isKp() ? array_keys(self::FASES_KP) : array_keys(self::FASES);
        $i = array_search($this->fase, $keys, true);
        return $i === false ? 0 : $i;
    }

    /**
     * Scope: filter program berdasarkan jenis (ta/kp).
     */
    public function scopeJenis($q, string $jenis)
    {
        return $q->where('jenis', $jenis);
    }

    public function mahasiswa(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Anggota tambahan kelompok (khusus KP). Pemilik utama tetap di user_id.
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'mahasiswa_ta_members', 'mahasiswa_ta_id', 'user_id')
            ->withTimestamps();
    }

    /**
     * Apakah user adalah anggota program ini (pemilik utama ATAU anggota pivot).
     */
    public function isMember(User $user): bool
    {
        if ($this->user_id === $user->id) {
            return true;
        }

        return $this->members()->where('user_id', $user->id)->exists();
    }

    /**
     * Semua anggota program (pemilik utama + anggota pivot), tanpa duplikasi.
     */
    public function allMembers()
    {
        $members = $this->members()->get();

        if ($this->mahasiswa && !$members->contains('id', $this->user_id)) {
            $members = $members->prepend($this->mahasiswa);
        }

        return $members->values();
    }

    /**
     * Apakah kandidat layak digabung ke kelompok KP.
     *
     * Aturan satu program KP per mahasiswa:
     *  - Harus ber-role mahasiswa.
     *  - Tidak boleh sudah menjadi pemilik/anggota kelompok ini.
     *  - Tidak boleh menjadi anggota pivot kelompok KP non-ditolak LAIN
     *    (keterlibatan ganda yang tidak bisa disatukan).
     *
     * Kandidat yang menjadi PEMILIK program KP-nya sendiri tetap dianggap
     * layak, karena program lamanya akan dinonaktifkan saat digabung
     * (histori data tetap tersimpan).
     */
    public static function kpCandidateEligible(User $candidate, ?int $ignoreProgramId = null): bool
    {
        if (! $candidate->isMahasiswa()) {
            return false;
        }

        $isMemberOfOtherGroup = \DB::table('mahasiswa_ta_members')
            ->join('mahasiswa_ta', 'mahasiswa_ta.id', '=', 'mahasiswa_ta_members.mahasiswa_ta_id')
            ->where('mahasiswa_ta_members.user_id', $candidate->id)
            ->where('mahasiswa_ta.jenis', self::JENIS_KP)
            ->where('mahasiswa_ta.status_ta', '!=', self::STATUS_DITOLAK)
            ->when($ignoreProgramId, fn ($w) => $w->where('mahasiswa_ta.id', '!=', $ignoreProgramId))
            ->exists();

        return ! $isMemberOfOtherGroup;
    }

    /**
     * Nonaktifkan program KP milik $member (sebagai pemilik) selain program
     * yang ditunjuk. Dipakai saat mahasiswa digabung ke kelompok — program
     * lamanya dinonaktifkan agar tidak ada program ganda, tanpa menghapus data
     * (logbook/sesi/workspace lama tetap tersimpan).
     */
    public static function deactivateKpExcept(User $member, ?int $exceptProgramId): void
    {
        self::where('jenis', self::JENIS_KP)
            ->where('user_id', $member->id)
            ->where('id', '!=', $exceptProgramId)
            ->whereIn('status_ta', [self::STATUS_AKTIF, self::STATUS_PENDING_APPROVAL])
            ->update(['status_ta' => self::STATUS_NONAKTIF]);
    }

    /**
     * Daftar mahasiswa yang layak ditambahkan sebagai anggota kelompok ini
     * (untuk dropdown UI). Difilter ke perguruan tinggi pemilik bila tersedia
     * agar opsi yang ditampilkan relevan.
     */
    public function eligibleMemberCandidates(): \Illuminate\Support\Collection
    {
        $q = User::role('mahasiswa')->orderBy('name');

        $owner = $this->mahasiswa;
        if ($owner?->universities()->exists()) {
            $ownerUniv = $owner->universities()->orderByDesc('user_university.is_primary')->first()->id;
            $q->whereHas('universities', fn ($w) => $w->whereKey($ownerUniv));
        }

        return $q->get()
            ->reject(fn (User $u) => $u->id === $this->user_id)
            ->filter(fn (User $u) => static::kpCandidateEligible($u, $this->id))
            ->values();
    }

    /**
     * Kandidat anggota untuk pembuatan KP baru (alur Pilih Dosen).
     */
    public static function kpNewMemberCandidates(?User $owner = null): \Illuminate\Support\Collection
    {
        $q = User::role('mahasiswa')->orderBy('name');

        if ($owner?->universities()->exists()) {
            $ownerUniv = $owner->universities()->orderByDesc('user_university.is_primary')->first()->id;
            $q->whereHas('universities', fn ($w) => $w->whereKey($ownerUniv));
        }

        return $q->get()
            ->reject(fn (User $u) => $owner && $u->id === $owner->id)
            ->filter(fn (User $u) => static::kpCandidateEligible($u))
            ->values();
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function pembimbing1(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pembimbing_1_id');
    }

    public function pembimbing2(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pembimbing_2_id');
    }

    public function penguji1(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penguji_1_id');
    }

    public function penguji2(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penguji_2_id');
    }

    /**
     * Both pembimbings (non-null), in order.
     */
    public function pembimbings()
    {
        return $this->pembimbing1 ?? $this->pembimbing2;
    }

    public function entries(): HasMany
    {
        return $this->hasMany(LogbookEntry::class, 'mahasiswa_ta_id');
    }

    /**
     * Logbook harian KP (kegiatan lapangan).
     */
    public function logbookHarian(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\LogbookHarianKp::class, 'mahasiswa_ta_id');
    }

    public function inactivityNotifications(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\InactivityNotification::class, 'mahasiswa_ta_id');
    }

    public function workspaceFiles(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\WorkspaceFile::class, 'mahasiswa_ta_id');
    }

    public function sidangs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\Sidang::class, 'mahasiswa_ta_id');
    }

    public function seminarSubmissions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\SeminarSubmission::class, 'mahasiswa_ta_id');
    }

    public function finalization(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(\App\Models\ThesisFinalization::class);
    }

    /**
     * Scope: TA di mana user adalah pembimbing (P1/P2) ATAU penguji.
     */
    public function scopeBimbinganOleh($q, User $user)
    {
        return $q->where(function ($w) use ($user) {
            $w->where('pembimbing_1_id', $user->id)
                ->orWhere('pembimbing_2_id', $user->id)
                ->orWhere('penguji_1_id', $user->id)
                ->orWhere('penguji_2_id', $user->id);
        });
    }

    public function scopeAktif($q)
    {
        return $q->where('status_ta', self::STATUS_AKTIF);
    }

    public function scopeTamat($q)
    {
        return $q->where('status_ta', self::STATUS_TAMAT);
    }

    /**
     * Data regularity (di-cache 6 jam) — satu sumber untuk status & tooltip.
     * Status health bimbingan:
     *   - green  : selisih hari sejak bimbingan terakhir < 15 hari
     *   - yellow : 15 <= selisih <= 40 hari
     *   - red    : selisih > 40 hari (atau belum pernah bimbingan)
     */
    public function regularityData(): array
    {
        return Cache::remember(
            self::regularityCacheKey($this->id),
            now()->addHours(6),
            fn () => $this->computeRegularity()
        );
    }

    public static function regularityCacheKey(int $id): string
    {
        // Dihapus LogbookEntryObserver saat entri berubah.
        return "regularity2:{$id}";
    }

    /**
     * Isi cache regularity banyak program sekaligus (1 query), untuk daftar/dashboard.
     * Hasilnya identik dengan computeRegularity() per program.
     *
     * @param  \Illuminate\Support\Collection<int, self>  $tas
     */
    public static function primeRegularity(\Illuminate\Support\Collection $tas): void
    {
        $keys = $tas->mapWithKeys(fn (self $ta) => [$ta->id => self::regularityCacheKey($ta->id)]);
        $cached = Cache::many($keys->values()->all());
        $missing = $keys->filter(fn ($key) => ($cached[$key] ?? null) === null)->keys();
        if ($missing->isEmpty()) {
            return;
        }

        $dates = LogbookEntry::whereIn('mahasiswa_ta_id', $missing)
            ->whereNotNull('tanggal_bimbingan')
            ->orderByDesc('tanggal_bimbingan')
            ->get(['mahasiswa_ta_id', 'tanggal_bimbingan'])
            ->groupBy('mahasiswa_ta_id');

        foreach ($missing as $id) {
            $taDates = ($dates->get($id) ?? collect())->take(5)->pluck('tanggal_bimbingan');
            Cache::put(self::regularityCacheKey($id), self::regularityFromDates($taDates), now()->addHours(6));
        }
    }

    public function getRegularityStatusAttribute(): string
    {
        return $this->regularityData()['status'];
    }

    /**
     * Tooltip: "Terakhir bimbingan X hari lalu (biasanya tiap Y hari)".
     */
    public function getRegularityTooltipAttribute(): string
    {
        $data = $this->regularityData();

        if ($data['days_since'] === null) {
            return 'Belum pernah bimbingan';
        }

        return "Terakhir bimbingan {$data['days_since']} hari lalu (biasanya tiap {$data['avg_interval']} hari)";
    }

    /**
     * Hitung status + data regularity.
     */
    public function computeRegularity(): array
    {
        return self::regularityFromDates(
            $this->entries()
                ->whereNotNull('tanggal_bimbingan')
                ->orderByDesc('tanggal_bimbingan')
                ->limit(5)
                ->pluck('tanggal_bimbingan')
        );
    }

    /**
     * Status regularity dari maksimal 5 tanggal bimbingan terbaru (urut terbaru dulu).
     *
     * @param  \Illuminate\Support\Collection<int, \Carbon\CarbonInterface>  $dates
     */
    public static function regularityFromDates(\Illuminate\Support\Collection $dates): array
    {
        $now = now();
        $last = $dates->first();

        if (! $last) {
            return ['status' => 'red', 'days_since' => null, 'avg_interval' => null];
        }

        // Guard: tanggal di masa depan (data lama/impor) dianggap "bimbingan hari ini".
        $daysSinceLast = (int) max(0, $last->copy()->startOfDay()
            ->diffInDays($now->copy()->startOfDay()));

        $avgInterval = 14; // asumsi 2 minggu untuk mahasiswa baru
        if ($dates->count() > 1) {
            // diffInDays bisa negatif tergantung urutan (first lebih baru).
            $span = abs($dates->first()->diffInDays($dates->last()));
            $avgInterval = $span / ($dates->count() - 1);
            if ($avgInterval < 1) {
                $avgInterval = 1;
            }
        }

        if ($daysSinceLast < 15) {
            $status = 'green';
        } elseif ($daysSinceLast <= 40) {
            $status = 'yellow';
        } else {
            $status = 'red';
        }

        return [
            'status' => $status,
            'days_since' => $daysSinceLast,
            'avg_interval' => (int) round($avgInterval),
        ];
    }

    /**
     * Apakah mahasiswa ini sudah dikirimi email inaktivitas (ikon ⚠).
     */
    public function wasWarnedInactive(): bool
    {
        return $this->inactivityNotifications()->exists();
    }

    /**
     * A dosen is a pembimbing of this TA when they are pembimbing_1,
     * pembimbing_2 or both.
     */
    public function isPembimbing(User $dosen): bool
    {
        return $this->pembimbing_1_id === $dosen->id
            || $this->pembimbing_2_id === $dosen->id;
    }

    /**
     * A dosen is a penguji of this TA when they are penguji_1 or penguji_2.
     */
    public function isPenguji(User $dosen): bool
    {
        return $this->penguji_1_id === $dosen->id
            || $this->penguji_2_id === $dosen->id;
    }

    /**
     * Semua dosen terkait TA ini (pembimbing + penguji), tanpa duplikasi.
     */
    public function allDosenIds(): array
    {
        return array_values(array_unique(array_filter([
            $this->pembimbing_1_id,
            $this->pembimbing_2_id,
            $this->penguji_1_id,
            $this->penguji_2_id,
        ])));
    }

    /**
     * Label peran dosen pada program ini, mis. "Pembimbing 1", "Penguji 2",
     * atau "Pembimbing 2 & Penguji 1" bila satu dosen memegang dua peran
     * (mode individual). Null bila dosen tidak terkait program ini.
     */
    public function dosenRoleLabel(User $dosen): ?string
    {
        $roles = [];
        if ($this->pembimbing_1_id === $dosen->id) {
            $roles[] = 'Pembimbing 1';
        }
        if ($this->pembimbing_2_id === $dosen->id) {
            $roles[] = 'Pembimbing 2';
        }
        if ($this->penguji_1_id === $dosen->id) {
            $roles[] = 'Penguji 1';
        }
        if ($this->penguji_2_id === $dosen->id) {
            $roles[] = 'Penguji 2';
        }

        return $roles ? implode(' & ', $roles) : null;
    }

    /**
     * Pilihan dosen penerima revisi (pembimbing/penguji) dengan label perannya.
     * Urutan: Pembimbing 1, Pembimbing 2, Penguji 1, Penguji 2 — namun dosen
     * yang memegang dua peran hanya muncul sekali (label digabung).
     *
     * @return array<int, string> [user_id => 'Pembimbing 1 — Nama']
     */
    public function dosenRecipientOptions(): array
    {
        $options = [];
        $this->loadMissing(['pembimbing1', 'pembimbing2', 'penguji1', 'penguji2']);

        foreach ([
            $this->pembimbing1,
            $this->pembimbing2,
            $this->penguji1,
            $this->penguji2,
        ] as $dosen) {
            if (!$dosen || isset($options[$dosen->id])) {
                continue;
            }

            $options[$dosen->id] = ($this->dosenRoleLabel($dosen) ?? 'Dosen').' — '.$dosen->name;
        }

        return $options;
    }

    /**
     * Target kuota penyimpanan untuk data program ini.
     * - Program yang sudah disetujui (aktif/tamat/nonaktif): dibebankan ke dosen
     *   pembimbing (pembimbing 1, fallback pembimbing 2).
     * - Program yang masih menunggu persetujuan dosen (pending_approval) atau
     *   ditolak: dibebankan ke mahasiswa pemilik dengan kuota sementara 100 MB.
     */
    public function storageChargeTarget(): ?User
    {
        if (!in_array($this->status_ta, [self::STATUS_PENDING_APPROVAL, self::STATUS_DITOLAK], true)) {
            return $this->pembimbing1 ?: $this->pembimbing2;
        }

        return $this->mahasiswa;
    }

    /**
     * Apakah dosen sudah "diberi akses" ke data program ini.
     * Program masih PENDING/DITOLAK belum dianggap milik dosen →
     * akses materi/workspace ditunda sampai disetujui.
     */
    public function dosenHasGrantedAccess(): bool
    {
        return ! in_array($this->status_ta, [self::STATUS_PENDING_APPROVAL, self::STATUS_DITOLAK], true);
    }
}