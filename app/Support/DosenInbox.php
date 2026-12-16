<?php

namespace App\Support;

use App\Models\DosenChangeApproval;
use App\Models\DosenChangeRequest;
use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\SeminarSubmission;
use App\Models\Sidang;
use App\Models\SidangGrade;
use App\Models\ThesisFinalization;
use App\Models\User;
use App\Services\MaterialsReviewQueue;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Kotak masuk dashboard dosen: semua yang menunggu keputusan dosen, dalam satu daftar.
 *
 * Urutan: persetujuan mahasiswa → usulan penguji → nilai sidang → hasil sidang belum dicatat
 * (FIFO) → review logbook/revisi (FIFO) → bahan seminar/sidang belum dibaca (FIFO) → finalisasi
 * menunggu persetujuan (FIFO). Review dan bahan seminar dipotong di dashboard; sisanya ada di
 * Antrean Review. Hitungan per jenis selalu total penuh.
 *
 * Model dimuat sekali per jenis; baris tampilan (label program/fase yang butuh relasi afiliasi)
 * hanya dibangun untuk item yang benar-benar ditampilkan.
 */
class DosenInbox
{
    public const APPROVAL = 'approval';
    public const PENGUJI = 'penguji';
    public const GRADE = 'grade';
    public const HASIL_SIDANG = 'hasil_sidang';
    public const REVIEW = 'review';
    public const SEMINAR = 'seminar';
    public const FINALISASI = 'finalisasi';

    public const KINDS = [
        self::APPROVAL,
        self::PENGUJI,
        self::GRADE,
        self::HASIL_SIDANG,
        self::REVIEW,
        self::SEMINAR,
        self::FINALISASI,
    ];

    /** Batas jumlah baris per jenis yang ditampilkan di dashboard. */
    public const LIMITS = [self::REVIEW => 5, self::SEMINAR => 3];

    /** @var array<string, Collection<int, mixed>> semua item per jenis (model atau baris finalisasi) */
    private array $raw;

    public function __construct(private readonly User $user, MaterialsReviewQueue $queue)
    {
        $this->raw = [
            self::APPROVAL => $user->pendingApprovals()->load('mahasiswa.universities'),
            self::PENGUJI => DosenChangeRequest::where('status', DosenChangeRequest::STATUS_PENDING)
                ->whereHas('approvals', fn ($q) => $q->where('dosen_id', $user->id)->where('status', DosenChangeApproval::STATUS_PENDING))
                ->with(['mahasiswaTa.mahasiswa', 'proposedDosen'])
                ->orderBy('created_at')
                ->get(),
            self::GRADE => SidangGrade::where('user_id', $user->id)
                ->whereNull('filled_at')
                ->whereHas('sidang')
                ->with('sidang.mahasiswaTa.mahasiswa.universities')
                ->get()
                ->sortBy(fn (SidangGrade $g) => $g->sidang->tanggal?->timestamp ?? PHP_INT_MAX)
                ->values(),
            self::HASIL_SIDANG => $this->pendingHasilSidang(),
            self::REVIEW => $queue->pendingLogbook($user),
            self::SEMINAR => $queue->pendingSeminar($user)->load('mahasiswaTa.mahasiswa.universities'),
            self::FINALISASI => ThesisFinalization::awaitingFor($user),
        ];
    }

    /**
     * Bahan sidang akhir yang sudah lewat jadwalnya tetapi hasil sidangnya belum dicatat.
     * Terlama dulu (FIFO berdasarkan tanggal sidang).
     */
    private function pendingHasilSidang(): Collection
    {
        $finalTa = array_key_last(MahasiswaTa::FASES);
        $finalKp = array_key_last(MahasiswaTa::FASES_KP);

        return SeminarSubmission::query()
            ->where('jenis', SeminarSubmission::JENIS_SIDANG)
            ->where('status', SeminarSubmission::STATUS_SUBMITTED)
            ->whereDate('tanggal', '<', now()->toDateString())
            ->whereHas('mahasiswaTa', function ($q) use ($finalTa, $finalKp) {
                $q->where('status_ta', MahasiswaTa::STATUS_AKTIF)
                    ->where(function ($w) {
                        $w->where('pembimbing_1_id', $this->user->id)
                            ->orWhere('pembimbing_2_id', $this->user->id)
                            ->orWhere('penguji_1_id', $this->user->id)
                            ->orWhere('penguji_2_id', $this->user->id);
                    })
                    ->where(function ($w) use ($finalTa, $finalKp) {
                        $w->where(fn ($t) => $t->where('jenis', MahasiswaTa::JENIS_TA)->where('fase', '!=', $finalTa))
                            ->orWhere(fn ($t) => $t->where('jenis', MahasiswaTa::JENIS_KP)->where('fase', '!=', $finalKp));
                    })
                    ->whereDoesntHave('sidangs', fn ($s) => $s->where('jenis', Sidang::JENIS_SIDANG)->whereNotNull('hasil'));
            })
            ->with('mahasiswaTa.mahasiswa')
            ->orderBy('tanggal')
            ->orderBy('id')
            ->get();
    }

    public static function for(User $user): self
    {
        return new self($user, app(MaterialsReviewQueue::class));
    }

    /** Item yang ditampilkan di dashboard (review/seminar dipotong). */
    public function visible(): Collection
    {
        return collect(self::KINDS)->flatMap(function ($kind) {
            $models = isset(self::LIMITS[$kind]) ? $this->raw[$kind]->take(self::LIMITS[$kind]) : $this->raw[$kind];

            return $models->map(fn ($model) => $this->toItem($kind, $model));
        })->values();
    }

    /** @return array<string, int> total per jenis */
    public function counts(): array
    {
        return collect(self::KINDS)->mapWithKeys(fn ($kind) => [$kind => $this->raw[$kind]->count()])->all();
    }

    public function total(): int
    {
        return array_sum($this->counts());
    }

    /** @return array<string, int> jumlah item yang tidak ditampilkan, per jenis */
    public function hidden(): array
    {
        return collect(self::LIMITS)->map(fn ($limit, $kind) => max(0, $this->raw[$kind]->count() - $limit))
            ->filter()->all();
    }

    /**
     * Jumlah item per program per jenis — untuk kolom "Menunggu Anda" di tabel mahasiswa.
     * Dihitung dari SEMUA item (bukan hanya yang tampil), sumber data sama dengan kotak masuk.
     *
     * @return array<int, array<string, int>>
     */
    public function waitingByProgram(): array
    {
        $out = [];
        foreach ($this->raw as $kind => $models) {
            foreach ($models as $model) {
                if ($taId = $this->programIdOf($kind, $model)) {
                    $out[$taId][$kind] = ($out[$taId][$kind] ?? 0) + 1;
                }
            }
        }

        return $out;
    }

    private function programIdOf(string $kind, $model): ?int
    {
        return match ($kind) {
            self::APPROVAL => $model->id,
            self::GRADE => $model->sidang?->mahasiswa_ta_id,
            self::FINALISASI => $model['finalization']->mahasiswa_ta_id,
            default => $model->mahasiswa_ta_id,
        };
    }

    private function toItem(string $kind, $model): array
    {
        return match ($kind) {
            self::APPROVAL => $this->approvalItem($model),
            self::PENGUJI => $this->pengujiItem($model),
            self::GRADE => $this->gradeItem($model),
            self::HASIL_SIDANG => $this->hasilSidangItem($model),
            self::REVIEW => $this->reviewItem($model),
            self::SEMINAR => $this->seminarItem($model),
            self::FINALISASI => $this->finalisasiItem($model),
        };
    }

    private function approvalItem(MahasiswaTa $ta): array
    {
        $enforce = (bool) config('app.enforce_dosen_pending_approval');
        $days = max(1, (int) config('app.dosen_pending_approval_deadline_days', 4));
        $deadline = $ta->created_at?->copy()->addDays($days);
        $daysLeft = $deadline ? (int) floor(now()->startOfDay()->diffInDays($deadline->copy()->startOfDay(), false)) : null;

        return $this->item(self::APPROVAL, $ta->id, $ta->mahasiswa, [
            'title' => 'Permintaan bimbingan: '.($ta->mahasiswa?->name ?? 'Mahasiswa'),
            'detail' => $ta->jenisLabel().' · meminta Anda sebagai '.DosenRoster::roleLabel($this->user, $ta).' · menunggu persetujuan sejak '.$this->ago($ta->created_at),
            'when' => $enforce && $deadline ? $this->deadlineText($daysLeft, $deadline) : $this->ago($ta->created_at),
            'urgent' => $enforce && $daysLeft !== null && $daysLeft <= 1,
            'action' => 'Putuskan',
            'url' => route('approval.index'),
        ]);
    }

    private function pengujiItem(DosenChangeRequest $request): array
    {
        return $this->item(self::PENGUJI, $request->mahasiswa_ta_id, $request->mahasiswaTa?->mahasiswa, [
            'title' => 'Usulan penguji: '.($request->mahasiswaTa?->mahasiswa?->name ?? 'Mahasiswa'),
            'detail' => ($request->proposedDosen?->name ?? 'Dosen').' sebagai '.($request->proposed_role === DosenChangeRequest::ROLE_PENGUJI_2 ? 'Penguji 2' : 'Penguji 1'),
            'when' => $this->ago($request->created_at),
            'urgent' => false,
            'action' => 'Putuskan',
            'url' => route('approval.index'),
        ]);
    }

    private function gradeItem(SidangGrade $grade): array
    {
        $sidang = $grade->sidang;
        $student = $sidang->mahasiswaTa?->mahasiswa;
        $name = $student?->name ?? $sidang->mahasiswa_name ?? 'Mahasiswa';

        return $this->item(self::GRADE, $sidang->mahasiswa_ta_id, $student, [
            'title' => 'Isi nilai '.$sidang->jenisLabel(),
            'detail' => $name.($sidang->tanggal ? ' · '.$this->date($sidang->tanggal, 'j M Y') : ''),
            'when' => $sidang->tanggal ? $this->ago($sidang->tanggal) : '',
            'urgent' => (bool) $sidang->tanggal?->isPast(),
            'action' => 'Isi nilai',
            'url' => route('dosen-sidang.index').'#nilai-saya',
        ], $name);
    }

    private function reviewItem(LogbookEntry $entry): array
    {
        $isRevision = $entry->jenis === LogbookEntry::JENIS_REVISI;
        $label = $isRevision ? 'Jawaban revisi' : 'Logbook sesi '.$entry->sesi_ke;

        return $this->item(self::REVIEW, $entry->mahasiswa_ta_id, $entry->mahasiswaTa?->mahasiswa, [
            'title' => $label.($entry->topik ? ': '.$entry->topik : ''),
            'detail' => $entry->mahasiswaTa?->mahasiswa?->name ?? 'Mahasiswa',
            'when' => $entry->submitted_at ? $this->ago($entry->submitted_at) : '',
            'urgent' => false,
            'action' => 'Review',
            'url' => route('logbook.show', $entry),
            'revision' => $isRevision,
        ]);
    }

    private function seminarItem(SeminarSubmission $submission): array
    {
        $when = $submission->tanggal ? $this->date($submission->tanggal, 'j M Y') : null;

        return $this->item(self::SEMINAR, $submission->mahasiswa_ta_id, $submission->mahasiswaTa?->mahasiswa, [
            'title' => 'Bahan '.$submission->jenisLabel(),
            'detail' => ($submission->mahasiswaTa?->mahasiswa?->name ?? 'Mahasiswa').($when ? ' · jadwal '.$when : ''),
            'when' => $this->ago($submission->created_at),
            'urgent' => false,
            'action' => 'Baca bahan',
            'url' => route('seminar-submission.show', $submission),
        ]);
    }

    /**
     * @param  array{finalization: ThesisFinalization, items: array<int, string>}  $row
     */
    private function finalisasiItem(array $row): array
    {
        $finalization = $row['finalization'];
        $items = $row['items'];
        $student = $finalization->mahasiswaTa?->mahasiswa;
        $name = $student?->name ?? 'Mahasiswa';

        // Tanggal kirim = submitted_at versi berjalan item yang menunggu (fallback
        // ke approval pending terbaru untuk data lama tanpa submitted_at).
        $sent = collect($items)
            ->map(fn ($item) => $finalization->submittedAt($item))
            ->filter()
            ->sortBy(fn ($time) => $time->timestamp)
            ->first();
        if (! $sent) {
            $pending = $finalization->approvals
                ->filter(fn ($a) => (int) $a->pembimbing_id === (int) $this->user->id
                    && $a->status === 'pending'
                    && in_array($a->item, $items, true))
                ->sortByDesc(fn ($a) => ($a->updated_at ?? $a->created_at)?->timestamp ?? 0);
            $latest = $pending->first();
            $sent = $latest?->updated_at ?? $latest?->created_at ?? $finalization->updated_at;
        }

        return $this->item(self::FINALISASI, $finalization->mahasiswa_ta_id, $student, [
            'title' => 'Finalisasi: '.$name,
            'detail' => count($items).' berkas menunggu persetujuan Anda'
                .($sent ? ' · dikirim '.$this->date($sent, 'j M Y') : ''),
            'when' => $this->ago($sent),
            'urgent' => false,
            'action' => 'Periksa',
            'url' => route('finalization.review').'#finalisasi-'.$finalization->id,
        ]);
    }

    private function hasilSidangItem(SeminarSubmission $submission): array
    {
        $student = $submission->mahasiswaTa?->mahasiswa;
        $name = $student?->name ?? 'Mahasiswa';
        $days = $submission->tanggal
            ? (int) $submission->tanggal->copy()->startOfDay()->diffInDays(now()->startOfDay())
            : 0;
        $days = max(0, $days);

        return $this->item(self::HASIL_SIDANG, $submission->mahasiswa_ta_id, $student, [
            'title' => 'Catat hasil sidang: '.$name,
            'detail' => 'Sidang '.($submission->tanggal ? $this->date($submission->tanggal, 'j M Y') : '—')
                .' · sudah lewat '.$days.' hari, hasil belum dicatat',
            'when' => $submission->tanggal ? $this->ago($submission->tanggal) : '',
            'urgent' => true,
            'action' => 'Catat',
            'url' => route('dosen-sidang.index', ['submission' => $submission->id]),
        ]);
    }

    private function item(string $kind, ?int $taId, ?User $student, array $data, ?string $fallbackName = null): array
    {
        return $data + [
            'kind' => $kind,
            'ta_id' => $taId,
            'initials' => $student?->initials() ?: mb_strtoupper(mb_substr($fallbackName ?? 'M', 0, 1)),
            'revision' => false,
        ];
    }

    private function deadlineText(int $daysLeft, CarbonInterface $deadline): string
    {
        return match (true) {
            $daysLeft < 0 => 'Lewat batas',
            $daysLeft === 0 => 'Batas hari ini',
            $daysLeft === 1 => 'Batas besok',
            default => 'Batas '.$this->date($deadline, 'j M'),
        };
    }

    /** Tanggal berbahasa Indonesia apa pun APP_LOCALE (prod = en). */
    private function date(CarbonInterface $time, string $format): string
    {
        return $time->copy()->locale('id')->translatedFormat($format);
    }

    private function ago(?CarbonInterface $time): string
    {
        return $time ? $time->copy()->locale('id')->diffForHumans() : '';
    }
}
