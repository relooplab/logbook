<?php

namespace App\Support;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\SeminarSubmission;
use App\Models\Sidang;
use App\Models\ThesisFinalization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Tahap penyelesaian di dashboard mahasiswa (setelah bahan sidang dikirim).
 *
 * Menyusun jalur 4 langkah + garis finish:
 *   Sidang → Perbaikan pasca-sidang → Berkas akhir → Persetujuan dosen → Selesai
 * dan memilih SATU fokus (aksi mahasiswa yang paling mendesak, atau apa yang sedang
 * ditunggu dari dosen). Keadaan langkah: done | now | wait | action | todo | optional | skip | goal.
 */
final class TaCompletion
{
    public const STATE_LABELS = [
        'done' => 'Selesai',
        'now' => 'Sekarang',
        'wait' => 'Menunggu dosen',
        'action' => 'Perlu tindakan',
        'todo' => 'Berikutnya',
        'optional' => 'Bila ada',
        'skip' => 'Tidak diperlukan',
        'goal' => 'Tujuan akhir',
    ];

    /** @var array<int, array{key: string, label: string, state: string, meta: string}> */
    public array $steps = [];

    /** @var array{tone: string, eyebrow: string, title: string, desc: ?string, note: ?string, primary: ?array, links: array} */
    public array $focus;

    /** Tugas mahasiswa untuk kartu "Perlu Tindakan". */
    public array $tasks = [];

    /** Hal yang sedang menunggu dosen (tidak dihitung sebagai tugas mahasiswa). */
    public array $waiting = [];

    public readonly bool $finished;

    public readonly bool $sidangDone;

    public readonly ?Carbon $sidangDate;

    /** Hasil sidang terakhir 'mengulang': sidang belum dianggap selesai. */
    public readonly bool $sidangMengulang;

    private readonly array $items;

    /** Finalisasi program, atau instance kosong bila belum dibuat (untuk item & label). */
    private readonly ThesisFinalization $berkas;

    private readonly array $counts;

    private readonly string $jenis;

    private readonly string $finalUrl;

    private function __construct(
        public readonly MahasiswaTa $ta,
        public readonly ?SeminarSubmission $submission,
        public readonly ?Sidang $sidang,
        public readonly ?ThesisFinalization $finalization,
        private readonly Collection $postEntries,
        private readonly ?array $revisionAction,
    ) {
        $this->finished = $ta->isFinalFase();
        $this->jenis = $ta->jenisLabel();
        $this->finalUrl = route('finalization.index', $ta);
        $this->berkas = $finalization ?? new ThesisFinalization;
        $this->items = $this->berkas->itemsFor($ta);
        $this->counts = $finalization
            ? $finalization->stateCounts()
            : ['empty' => count($this->items)];

        $date = $sidang?->tanggal ?? $submission?->tanggal;
        $this->sidangDate = $date ? Carbon::parse($date) : null;
        $this->sidangMengulang = ! $this->finished && $sidang?->hasil === Sidang::HASIL_MENGULANG;
        $this->sidangDone = $this->finished || (! $this->sidangMengulang && ($sidang !== null
            || ($this->sidangDate && $this->sidangDate->copy()->startOfDay()->lt(today()))));

        $this->buildSteps();
        $this->focus = $this->finished ? $this->finishedFocus() : $this->pickFocus();
        $this->buildTasks();
    }

    /** @param  array|null  $revisionAction  hasil LogbookEntry::pendingRevisionActionFor() */
    public static function for(MahasiswaTa $ta, ?array $revisionAction = null): self
    {
        $jenis = $ta->isKp() ? SeminarSubmission::JENIS_SEMINAR_KP : SeminarSubmission::JENIS_SIDANG;
        $submission = $ta->seminarSubmissions()
            ->where('jenis', $jenis)
            ->where('status', SeminarSubmission::STATUS_SUBMITTED)
            ->latest('tanggal')
            ->first();
        $sidang = $ta->isTa()
            ? $ta->sidangs()->where('jenis', Sidang::JENIS_SIDANG)->latest('tanggal')->first()
            : null;
        $finalization = $ta->finalization()->with('approvals.pembimbing')->first();
        $finalization?->setRelation('mahasiswaTa', $ta);

        $since = $sidang?->tanggal ?? $submission?->tanggal;
        $postEntries = $since
            ? $ta->entries()
                ->where('created_at', '>=', Carbon::parse($since)->startOfDay())
                ->where('status', '!=', LogbookEntry::STATUS_ARCHIVED)
                ->get(['id', 'status', 'created_at', 'submitted_at', 'reviewed_at'])
            : collect();

        return new self($ta, $submission, $sidang, $finalization, $postEntries, $revisionAction && ! empty($revisionAction['url']) ? $revisionAction : null);
    }

    /** Langkah 1–4 yang sudah tuntas (finish tidak dihitung). */
    public function doneCount(): int
    {
        return collect($this->steps)->take(4)->whereIn('state', ['done', 'skip'])->count();
    }

    public function count(string $state): int
    {
        return $this->counts[$state] ?? 0;
    }

    public function sentCount(): int
    {
        return $this->count('submitted') + $this->count('approved');
    }

    public function itemCount(): int
    {
        return count($this->items);
    }

    // ------------------------------------------------------------------ langkah

    private function buildSteps(): void
    {
        $sidangLabel = $this->ta->isKp() ? 'Seminar KP' : 'Sidang';

        // 1. Sidang / seminar KP
        if ($this->sidangMengulang) {
            $this->step('sidang', $sidangLabel, 'action', 'Hasil '.mb_strtolower($sidangLabel).': mengulang'.($this->sidangDate ? ' · '.$this->sidangDate->locale('id')->translatedFormat('d M Y') : ''));
        } elseif ($this->sidangDone) {
            $meta = $this->sidangDate ? $this->sidangDate->locale('id')->translatedFormat('d M Y') : 'Sudah dilaksanakan';
            $meta .= $this->sidang?->hasil ? ' · '.$this->sidang->hasilLabel() : ($this->ta->isTa() && ! $this->finished ? ' · hasil belum dicatat dosen' : '');
            $this->step('sidang', $sidangLabel, 'done', $meta);
        } else {
            $isToday = $this->sidangDate?->isToday();
            $this->step('sidang', $sidangLabel, 'now', $this->sidangDate
                ? ($isToday ? 'Hari ini' : 'Dijadwalkan '.$this->sidangDate->locale('id')->translatedFormat('d M Y')).($this->submission?->waktu ? ' · '.$this->submission->waktu->format('H:i') : '')
                : 'Jadwal belum ditentukan');
        }

        // 2. Perbaikan pasca-sidang (tidak memblokir finalisasi)
        $label = 'Perbaikan pasca-'.($this->ta->isKp() ? 'seminar' : 'sidang');
        $e = $this->postEntries;
        $revisi = $e->whereIn('status', [LogbookEntry::STATUS_REVISI, LogbookEntry::STATUS_REVISION_IN_PROGRESS]);
        $submitted = $e->where('status', LogbookEntry::STATUS_SUBMITTED);
        $approved = $e->where('status', LogbookEntry::STATUS_APPROVED);
        $drafts = $e->where('status', LogbookEntry::STATUS_DRAFT);
        match (true) {
            $this->finished => $this->step('perbaikan', $label, $approved->isNotEmpty() ? 'done' : 'skip', $approved->isNotEmpty() ? $approved->count().' sesi disetujui' : 'Tidak ada'),
            ! $this->sidangDone => $this->step('perbaikan', $label, 'todo', 'Setelah '.strtolower($this->ta->isKp() ? 'seminar' : 'sidang')),
            $revisi->isNotEmpty() => $this->step('perbaikan', $label, 'action', 'Dosen meminta revisi'),
            $submitted->isNotEmpty() => $this->step('perbaikan', $label, 'wait', $this->waitingSince($submitted, 'sesi menunggu review')),
            $drafts->isNotEmpty() => $this->step('perbaikan', $label, 'now', $drafts->count().' draf belum dikirim'),
            $approved->isNotEmpty() => $this->step('perbaikan', $label, 'done', trim('Disetujui '.($approved->max('reviewed_at') ? Carbon::parse($approved->max('reviewed_at'))->locale('id')->translatedFormat('d M') : ''))),
            default => $this->step('perbaikan', $label, 'optional', 'Catat perbaikan dari penguji sebagai sesi bimbingan'),
        };

        // 3. Berkas akhir
        $n = $this->itemCount();
        $rejected = $this->count('rejected');
        $sent = $this->sentCount();
        $draftItems = $this->count('draft');
        match (true) {
            $sent === $n => $this->step('berkas', 'Berkas akhir', 'done', $n.' berkas dikirim'),
            $this->finished => $this->step('berkas', 'Berkas akhir', 'skip', $sent.' dari '.$n.' dikirim'),
            $rejected > 0 => $this->step('berkas', 'Berkas akhir', 'action', $rejected.' berkas perlu diperbaiki'),
            default => $this->step('berkas', 'Berkas akhir', $this->sidangDone || $sent + $draftItems > 0 ? 'now' : 'todo', $sent.' dari '.$n.' dikirim'.($draftItems ? ' · '.$draftItems.' draf' : '')),
        };

        // 4. Persetujuan dosen (semua dosen terkait; nilai tetap pembimbing)
        $ok = $this->count('approved');
        $waitingNames = $this->waitingDosenNames();
        match (true) {
            $ok === $n => $this->step('persetujuan', 'Persetujuan dosen', 'done', 'Semua berkas disetujui'),
            $this->finished => $this->step('persetujuan', 'Persetujuan dosen', 'skip', $ok.' dari '.$n.' disetujui'),
            $this->count('submitted') > 0 => $this->step('persetujuan', 'Persetujuan dosen', 'wait', $ok.' dari '.$n.' disetujui'.($waitingNames ? ' · menunggu '.$waitingNames : '')),
            default => $this->step('persetujuan', 'Persetujuan dosen', 'todo', $ok > 0 ? $ok.' dari '.$n.' disetujui' : 'Setelah berkas dikirim'),
        };

        // 5. Selesai
        if ($this->finished) {
            $meta = $this->ta->selesai_at?->locale('id')->translatedFormat('d M Y') ?? 'Selesai';
            if ($this->ta->selesai_cara === MahasiswaTa::SELESAI_DITETAPKAN && $this->ta->selesaiOleh) {
                $meta .= ' · ditetapkan '.$this->ta->selesaiOleh->name;
            }
            $this->step('selesai', 'Selesai', 'done', $meta);
        } else {
            $this->step('selesai', 'Selesai', 'goal', 'Terbuka setelah semua berkas disetujui atau ditetapkan pembimbing/penguji');
        }
    }

    private function step(string $key, string $label, string $state, string $meta): void
    {
        $this->steps[] = compact('key', 'label', 'state', 'meta');
    }

    public function stepState(string $key): ?string
    {
        return collect($this->steps)->firstWhere('key', $key)['state'] ?? null;
    }

    // ------------------------------------------------------------------- fokus

    private function pickFocus(): array
    {
        $n = $this->itemCount();
        $rejectedItems = $this->itemsInState('rejected');

        // 1) Berkas ditolak: tindakan mahasiswa paling jelas.
        if ($rejectedItems) {
            $first = $rejectedItems[0];
            $reason = $this->rejection($first);

            return $this->focusArray(
                'danger',
                'Perlu diperbaiki',
                count($rejectedItems) === 1
                    ? 'Perbaiki '.mb_strtolower($this->berkas->itemLabel($first))
                    : 'Perbaiki '.count($rejectedItems).' berkas finalisasi',
                ($reason ? $reason['by'].($reason['at'] ? ', '.$reason['at'] : '').': '.$reason['alasan'] : 'Dosen meminta perbaikan berkas ini.')
                    .' Berkas lain yang sudah disetujui tidak perlu dikirim ulang.',
                null,
                ['Perbaiki berkas', $this->finalUrl],
            );
        }

        // 2) Revisi logbook yang harus dijawab.
        if ($this->revisionAction) {
            return $this->focusArray(
                'danger',
                'Perlu dijawab',
                $this->revisionAction['entry']->shortTitle().' diminta revisi — jawab sekarang',
                'Jawab lewat tombol di bawah agar perbaikan tercatat dalam satu utas dengan sesi aslinya.',
                null,
                [$this->revisionAction['label'] ?? 'Kirim Perbaikan', $this->revisionAction['url']],
                [['Lihat finalisasi', $this->finalUrl]],
            );
        }

        $waitNote = $this->stepState('perbaikan') === 'wait'
            ? 'Perbaikan pasca-'.($this->ta->isKp() ? 'seminar' : 'sidang').': '.collect($this->steps)->firstWhere('key', 'perbaikan')['meta'].'.'
            : null;

        // 3) Hasil sidang mengulang: yang harus dikerjakan adalah sidang ulang, bukan berkas akhir.
        if ($this->sidangMengulang) {
            return $this->focusArray(
                'danger',
                'Sidang mengulang',
                ($this->ta->isKp() ? 'Seminar KP' : 'Sidang').' perlu diulang',
                'Hasil sidang terakhir: mengulang. Siapkan perbaikan dan bahan sidang baru bersama pembimbing, lalu ajukan jadwal sidang berikutnya. Berkas finalisasi belum dihitung sampai sidang dinyatakan lulus.',
                $waitNote,
                $this->submission ? ['Lihat bahan sidang', route('seminar-submission.show', $this->submission)] : null,
                [['Lihat finalisasi', $this->finalUrl]],
            );
        }

        // 4) Sidang belum berlangsung.
        if (! $this->sidangDone) {
            $sidang = $this->ta->isKp() ? 'seminar KP' : 'sidang';

            return $this->focusArray(
                'brand',
                'Jadwal '.$sidang,
                $this->sidangDate
                    ? ucfirst($sidang).' '.($this->sidangDate->isToday() ? 'hari ini' : $this->sidangDate->locale('id')->translatedFormat('d M Y')).($this->submission?->waktu ? ' · '.$this->submission->waktu->format('H:i') : '')
                    : 'Menunggu jadwal '.$sidang,
                'Setelah '.$sidang.' masih ada tahap penyelesaian: '.$n.' berkas finalisasi harus disetujui dosen terkait — atau ditetapkan pembimbing/penguji — sebelum '.$this->jenis.' Anda berstatus Selesai. Anda boleh mulai menyiapkannya sekarang.',
                null,
                $this->submission ? ['Lihat bahan '.$sidang, route('seminar-submission.show', $this->submission)] : ['Mulai finalisasi', $this->finalUrl],
                $this->submission ? [['Mulai siapkan berkas finalisasi', $this->finalUrl]] : [],
            );
        }

        // 4) Berkas belum lengkap terkirim.
        $sent = $this->sentCount();
        if ($sent < $n) {
            $remaining = array_values(array_filter($this->items, fn ($i) => ! in_array($this->itemState($i), ['submitted', 'approved'], true)));
            $fresh = $sent === 0 && $this->count('draft') === 0;

            return $this->focusArray(
                'brand',
                'Langkah yang bisa dikerjakan sekarang',
                $fresh ? 'Lengkapi '.$n.' berkas finalisasi' : 'Kirim '.count($remaining).' berkas finalisasi yang tersisa',
                collect($remaining)->map(fn ($i) => $this->berkas->itemLabel($i))->join(', ', ' dan ').'. Setelah semua disetujui dosen terkait — atau ditetapkan pembimbing/penguji — '.$this->jenis.' Anda otomatis berstatus Selesai.',
                $waitNote,
                [$fresh ? 'Mulai finalisasi' : 'Lanjutkan finalisasi', $this->finalUrl],
            );
        }

        // 5) Semua terkirim, menunggu persetujuan.
        $waiting = $this->count('submitted');
        if ($waiting > 0) {
            $names = $this->waitingDosenNames();

            return $this->focusArray(
                'pending',
                'Menunggu dosen · belum selesai',
                $waiting.' berkas menunggu persetujuan'.($names ? ' '.$names : ' dosen terkait'),
                'Anda akan diberi tahu lewat notifikasi begitu berkas disetujui atau perlu diperbaiki. Status Selesai terbuka setelah semua disetujui atau ditetapkan pembimbing/penguji.',
                $waitNote,
                ['Lihat status berkas', $this->finalUrl],
            );
        }

        // 6) Semua disetujui tetapi fase belum berpindah (mis. bahan sidang dikirim lebih awal).
        return $this->focusArray(
            'success',
            'Hampir selesai',
            'Semua berkas finalisasi disetujui',
            'Tinggal penetapan status Selesai oleh dosen pembimbing atau penguji.',
            null,
            ['Lihat berkas akhir', $this->finalUrl],
        );
    }

    private function finishedFocus(): array
    {
        $ta = $this->ta;
        $date = $ta->selesai_at?->locale('id')->translatedFormat('d M Y');
        $desc = match (true) {
            $ta->selesai_cara === MahasiswaTa::SELESAI_DITETAPKAN => 'Ditetapkan selesai oleh '.($ta->selesaiOleh?->name ?? 'dosen').($date ? ' pada '.$date : '').'.',
            $ta->selesai_cara === MahasiswaTa::SELESAI_FINALISASI => 'Semua berkas finalisasi disetujui dosen terkait'.($date ? ' pada '.$date : '').'.',
            default => 'Seluruh tahap bimbingan sudah selesai.',
        };

        return $this->focusArray(
            'success',
            'Selesai',
            'Selamat! '.$this->jenis.' Anda selesai',
            $desc.' Simpan rekap bimbingan untuk berkas yudisium; riwayat bimbingan tetap tersimpan.',
            filled($ta->selesai_catatan) ? 'Catatan dosen: '.$ta->selesai_catatan : null,
            ($ta->pembimbing_1_id || $ta->pembimbing_2_id) ? ['Unduh rekap bimbingan (PDF)', route('logbook.export.pdf', $ta)] : null,
            $this->finalization ? [['Lihat berkas akhir', $this->finalUrl]] : [],
        );
    }

    private function focusArray(string $tone, string $eyebrow, string $title, ?string $desc, ?string $note, ?array $primary, array $links = []): array
    {
        return compact('tone', 'eyebrow', 'title', 'desc', 'note', 'primary', 'links');
    }

    // ---------------------------------------------------------- tugas & tunggu

    private function buildTasks(): void
    {
        if ($this->finished) {
            return;
        }

        $rejected = $this->itemsInState('rejected');
        if ($rejected) {
            $reason = $this->rejection($rejected[0]);
            $this->tasks[] = ['tone' => 'danger', 'icon' => 'error', 'kind' => 'finalisasi',
                'title' => 'Perbaiki '.collect($rejected)->map(fn ($i) => mb_strtolower($this->berkas->itemLabel($i)))->join(', ', ' dan '),
                'desc' => $reason ? 'Diminta '.$reason['by'].($reason['at'] ? ', '.$reason['at'] : '') : 'Berkas finalisasi ditolak dosen.',
                'cta' => ['Perbaiki', $this->finalUrl]];
        } elseif ($this->sentCount() < $this->itemCount() && ($this->sidangDone || $this->sentCount() + $this->count('draft') > 0)) {
            $left = $this->itemCount() - $this->sentCount();
            $this->tasks[] = ['tone' => 'brand', 'icon' => 'upload_file', 'kind' => 'finalisasi',
                'title' => 'Lengkapi '.$left.' berkas finalisasi',
                'desc' => 'Langkah wajib sebelum '.$this->jenis.' dinyatakan selesai.',
                'cta' => [$this->sentCount() + $this->count('draft') > 0 ? 'Lanjutkan' : 'Mulai', $this->finalUrl]];
        }

        if ($this->stepState('perbaikan') === 'wait') {
            $this->waiting[] = ['icon' => 'hourglass_top', 'kind' => 'perbaikan',
                'title' => 'Menunggu dosen: perbaikan pasca-'.($this->ta->isKp() ? 'seminar' : 'sidang'),
                'desc' => collect($this->steps)->firstWhere('key', 'perbaikan')['meta'],
                'cta' => ['Lihat', route('logbook.index', ['program' => $this->ta->jenis, 'status' => LogbookEntry::STATUS_SUBMITTED])]];
        }
        if ($this->count('submitted') > 0) {
            $names = $this->waitingDosenNames();
            $this->waiting[] = ['icon' => 'hourglass_top', 'kind' => 'finalisasi',
                'title' => 'Menunggu dosen: '.$this->count('submitted').' berkas finalisasi',
                'desc' => ($names ? $names.' · ' : '').'Anda akan diberi tahu begitu diputuskan.',
                'cta' => ['Lihat', $this->finalUrl]];
        }
    }

    // ----------------------------------------------------------------- bantuan

    private function itemState(string $item): string
    {
        return $this->finalization?->itemState($item) ?? 'empty';
    }

    private function itemsInState(string $state): array
    {
        return array_values(array_filter($this->items, fn ($i) => $this->itemState($i) === $state));
    }

    /** Alasan penolakan terbaru untuk item: ['by', 'at', 'alasan']. */
    private function rejection(string $item): ?array
    {
        $row = $this->finalization?->approvals
            ->where('item', $item)
            ->where('status', 'rejected')
            ->sortByDesc('updated_at')
            ->first();

        return $row ? [
            'by' => $row->pembimbing?->name ?? 'Dosen',
            'at' => $row->updated_at?->locale('id')->translatedFormat('d M'),
            'alasan' => (string) $row->alasan,
        ] : null;
    }

    /** Nama dosen terkait saat ini yang masih harus memutuskan berkas yang sudah dikirim. */
    private function waitingDosenNames(): ?string
    {
        if (! $this->finalization) {
            return null;
        }
        $names = collect($this->items)
            ->flatMap(fn ($item) => $this->finalization->pendingDosenFor($item))
            ->unique('id')
            ->pluck('name');

        return $names->isEmpty() ? null : $names->join(', ', ' dan ');
    }

    private function waitingSince(Collection $entries, string $what): string
    {
        $oldest = $entries->map(fn ($e) => $e->submitted_at ?? $e->created_at)->filter()->min();
        $days = $oldest ? (int) Carbon::parse($oldest)->startOfDay()->diffInDays(today()) : null;

        return $entries->count().' '.$what.($oldest ? ' sejak '.Carbon::parse($oldest)->locale('id')->translatedFormat('d M').' ('.$days.' hari)' : '');
    }
}
