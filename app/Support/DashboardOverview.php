<?php

namespace App\Support;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\SeminarSubmission;
use App\Models\User;
use App\Services\MahasiswaDashboardService;
use App\Services\ProgramNamingService;
use Illuminate\Support\Collection;

/**
 * Data dashboard mahasiswa gaya "KP + TA · Academic Minimal":
 * area bersama (tugas, jadwal, posisi, menunggu dosen, aktivitas) + satu kartu per program.
 * Semua angka dihitung sekali di sini agar view tinggal menampilkan.
 */
final class DashboardOverview
{
    /** @return array<string, mixed> */
    public static function build(User $user, Collection $programs): array
    {
        $svc = app(MahasiswaDashboardService::class);
        $naming = app(ProgramNamingService::class);

        $programs = $programs->sortBy(fn (MahasiswaTa $p) => $p->isKp() ? 0 : 1)->values();
        $running = $programs->reject(fn (MahasiswaTa $p) => $p->status_ta === MahasiswaTa::STATUS_TAMAT);
        $multi = $running->count() > 1;

        $cards = [];
        $positions = [];
        $tasks = [];
        $waiting = [];
        $activities = [];
        $agenda = [];
        $kpDone = false;
        $kpApproved = 0;

        $programById = $programs->keyBy('id');

        foreach ($programs as $p) {
            $tag = strtoupper($p->jenis);
            $isKp = $p->isKp();
            $finished = $p->status_ta === MahasiswaTa::STATUS_TAMAT;
            $active = $p->status_ta === MahasiswaTa::STATUS_AKTIF;
            $pending = $p->status_ta === MahasiswaTa::STATUS_PENDING_APPROVAL;

            // ---- Data 12 bulan untuk heatmap + hitungan sesi ----
            $entries = $p->entries()->where('created_at', '>=', now()->subMonths(13)->startOfMonth())->get();
            $approved = $p->entries()->where('jenis', LogbookEntry::JENIS_LOGBOOK)->where('status', LogbookEntry::STATUS_APPROVED)->count();
            if ($isKp) {
                $kpDone = $finished;
                $kpApproved = $approved;
            }
            $target = max(1, (int) ($p->target_sesi ?: 7));
            $weeks = $svc->buildHeatmap($p, $entries);
            $total = 0;
            foreach ($weeks as $week) {
                foreach ($week as $day) {
                    if ($day['date'] <= now()->toDateString()) {
                        $total += (int) $day['count'];
                    }
                }
            }

            $cards[$tag] = [
                'key' => $tag,
                'is_kp' => $isKp,
                'label' => $p->isKp() ? 'Kerja Praktik' : 'Tugas Akhir',
                'sub' => $isKp
                    ? ($p->tempat_kp ?: 'Tempat KP belum diisi')
                    : ($p->judul_ta ?: 'Judul TA belum diisi'),
                'approved' => $approved,
                'target' => $target,
                'percent' => min(100, (int) round($approved / $target * 100)),
                'total' => $total,
                'weeks' => $weeks,
                'finished' => $finished,
                'pending' => $pending,
                'detail_url' => route('dashboard.detail', $p),
                'add_url' => route('logbook.create', ['program' => $p->jenis]),
            ];

            // ---- Posisi fase ----
            if ($finished) {
                // Program tamat tidak ditampilkan di kartu posisi.
            } elseif ($pending) {
                $positions[] = [
                    'key' => $tag, 'is_kp' => $isKp,
                    'pending' => true,
                    'title' => 'Menunggu persetujuan dosen',
                    'sub' => 'Anda sudah bisa mencatat sesi pertama.',
                ];
            } elseif ($p->inCompletionStage()) {
                $completion = TaCompletion::for($p, LogbookEntry::pendingRevisionActionFor($p));
                $steps = [];
                foreach ($completion->steps as $step) {
                    $steps[] = [
                        'label' => $step['label'],
                        'meta' => $step['meta'],
                        'state' => match ($step['state']) {
                            'done' => 'done',
                            'now', 'action' => 'now',
                            'wait' => 'wait',
                            default => 'todo',
                        },
                    ];
                }
                $positions[] = [
                    'key' => $tag, 'is_kp' => $isKp,
                    'final' => true,
                    'title' => 'Menuju selesai: '.$completion->doneCount().' dari 4 langkah',
                    'steps' => $steps,
                ];
            } elseif ($active) {
                $keys = array_keys($isKp ? MahasiswaTa::FASES_KP : MahasiswaTa::FASES);
                $labels = $naming->faseLabels($p);
                $idx = array_search($p->fase, $keys, true);
                if ($idx === false) {
                    $idx = 0;
                }
                $next = $keys[$idx + 1] ?? null;
                $steps = [];
                foreach ($keys as $i => $key) {
                    $steps[] = [
                        'label' => $labels[$key] ?? $key,
                        'state' => $i < $idx ? 'done' : ($i === $idx ? 'now' : 'todo'),
                    ];
                }
                $positions[] = [
                    'key' => $tag, 'is_kp' => $isKp,
                    'title' => $p->faseLabel(),
                    'sub' => 'Fase '.($idx + 1).' dari '.count($keys).($next ? '. Berikutnya: '.($labels[$next] ?? $next) : ''),
                    'steps' => $steps,
                ];
            }

            if (! $active && ! $pending) {
                continue;
            }

            // ---- Tugas per program (urut prioritas) ----
            $rev = LogbookEntry::pendingRevisionActionFor($p);
            if ($rev && ! empty($rev['url'])) {
                $threads = LogbookEntry::pendingRevisionThreadsFor($p);
                $isDraft = ($rev['kind'] ?? null) === 'draft';
                $entry = $rev['entry'];
                // Catatan seminar bisa berasal dari dosen mana pun, termasuk penguji.
                $seminar = $entry->seminarLabel();
                $who = ($seminar ? $entry->reviewDosen()?->name : $p->pembimbing1?->name) ?? 'Dosen';
                $topik = $entry->topik && $entry->topik !== $seminar ? ' — '.$entry->topik : '';
                $since = $entry->reviewed_at ?? $entry->updated_at;
                $tasks[] = [
                    'step' => 'revision',
                    'program' => $tag, 'is_kp' => $isKp, 'tone' => 'danger', 'icon' => 'triangle-alert',
                    'state' => $isDraft ? 'Draf revisi' : 'Revisi diminta',
                    'title' => ($isDraft ? 'Kirim draf jawaban revisi' : 'Perbaiki '.$entry->shortTitle().$topik),
                    'desc' => $isDraft
                        ? 'Jawaban revisi sudah ditulis tetapi belum dikirim ke dosen.'
                        : $who.' meminta perbaikan'.($since ? ' '.$since->diffForHumans() : '').($seminar ? ' dari materi seminar Anda.' : '. Ada '.max(1, $threads->count()).' catatan yang perlu dijawab.'),
                    'cta' => [$rev['label'] ?? 'Kirim Perbaikan', $rev['url']],
                ];
            }

            if ($active && $p->inCompletionStage()) {
                $completion = TaCompletion::for($p, $rev);
                foreach ($completion->tasks as $t) {
                    $tasks[] = [
                        'step' => 'completion',
                        'program' => $tag, 'is_kp' => $isKp,
                        'tone' => $t['tone'] === 'danger' ? 'danger' : 'warning',
                        'icon' => $t['tone'] === 'danger' ? 'triangle-alert' : 'clock',
                        'state' => $t['tone'] === 'danger' ? 'Perlu diperbaiki' : 'Tahap akhir',
                        'title' => $t['title'],
                        'desc' => $t['desc'],
                        'cta' => $t['cta'],
                    ];
                }
            } elseif ($active && self::seminarPhase($p) && ! self::bahanTerkirim($p)) {
                $sub = SeminarSubmission::where('mahasiswa_ta_id', $p->id)
                    ->where('status', SeminarSubmission::STATUS_SUBMITTED)
                    ->where('tanggal', '>=', now()->toDateString())
                    ->orderBy('tanggal')->first();
                $days = $sub?->tanggal ? (int) now()->startOfDay()->diffInDays($sub->tanggal->copy()->startOfDay(), false) : null;
                $label = $p->isKp() ? 'Seminar KP' : 'Seminar/Sidang';
                $tasks[] = [
                    'program' => $tag, 'is_kp' => $isKp, 'tone' => 'warning', 'icon' => 'clock',
                    'state' => $days === null ? 'Tahap seminar' : ($days <= 0 ? 'Hari ini' : $days.' hari lagi'),
                    'title' => 'Kirim bahan '.mb_strtolower($p->faseLabel()),
                    'desc' => $days === null
                        ? 'Bahan untuk '.mb_strtolower($p->faseLabel()).' belum dikirim.'
                        : $label.' dijadwalkan '.$sub->tanggal->translatedFormat('d M Y').'.',
                    'cta' => ['Kirim Bahan '.$tag, route('seminar-submission.create', $p)],
                ];
            }

            if ($isKp && $active) {
                $filledToday = $p->logbookHarian()->whereDate('tanggal', today())->exists();
                if (! $filledToday) {
                    $tasks[] = [
                        'program' => $tag, 'is_kp' => true, 'tone' => 'muted', 'icon' => 'calendar-days',
                        'state' => '',
                        'title' => 'Isi logbook harian',
                        'desc' => 'Catatan hari ini belum diisi.',
                        'cta' => ['Isi Logbook Harian', route('logbook-harian.index', $p)],
                    ];
                }
            }

            $draftCount = $p->entries()->where('status', LogbookEntry::STATUS_DRAFT)
                ->where('jenis', '!=', LogbookEntry::JENIS_REVISI)->count();
            if ($draftCount > 0) {
                $tasks[] = [
                    'program' => $tag, 'is_kp' => $isKp, 'tone' => 'warning', 'icon' => 'clock',
                    'state' => $draftCount.' draf',
                    'title' => $draftCount.' draf belum dikirim',
                    'desc' => 'Lanjutkan dan kirim agar dosen bisa mereview.',
                    'cta' => ['Buka Draf', route('logbook.index', ['status' => 'draft', 'program' => $p->jenis])],
                ];
            }

            // ---- Menunggu dosen ----
            foreach ($p->entries()->with('parentEntry')->where('status', LogbookEntry::STATUS_SUBMITTED)->latest()->limit(2)->get() as $e) {
                $waiting[] = [
                    'program' => $tag, 'is_kp' => $isKp,
                    'title' => $e->shortTitle(),
                    'sub' => trim(($p->pembimbing1?->name ?? 'Dosen').', dikirim '.($e->submitted_at ?? $e->created_at)?->diffForHumans()),
                    'url' => route('logbook.show', $e),
                ];
            }

            // ---- Aktivitas terbaru ----
            foreach ($p->entries()->with('parentEntry')->latest()->limit(3)->get() as $e) {
                $activities[] = [
                    'program' => $tag, 'is_kp' => $isKp,
                    'title' => $e->shortTitle(),
                    'sub' => (LogbookEntry::STATUS_LABELS[$e->status] ?? $e->status).', '.$e->created_at?->diffForHumans(),
                    'ts' => $e->created_at?->timestamp ?? 0,
                    'url' => route('logbook.show', $e),
                ];
            }
        }

        // ---- Agenda terdekat (semua program) ----
        $agendaRows = SeminarSubmission::whereIn('mahasiswa_ta_id', $programs->pluck('id'))
            ->where('status', SeminarSubmission::STATUS_SUBMITTED)
            ->where('tanggal', '>=', now()->toDateString())
            ->orderBy('tanggal')->orderBy('waktu')->limit(3)->get();
        foreach ($agendaRows as $s) {
            $p = $programById->get($s->mahasiswa_ta_id);
            $agenda[] = [
                'program' => $p ? strtoupper($p->jenis) : null,
                'is_kp' => (bool) $p?->isKp(),
                'day' => $s->tanggal->translatedFormat('j'),
                'month' => $s->tanggal->translatedFormat('M'),
                'title' => $s->jenisLabel(),
                'sub' => trim(($s->waktu?->format('H:i') ?? 'Jam belum ditentukan').($s->lokasi ? ', '.$s->lokasi : '')),
                'url' => route('seminar-submission.show', $s),
            ];
        }

        // Aktivitas: terbaru dulu, maksimal 4.
        usort($activities, fn ($a, $b) => $b['ts'] <=> $a['ts']);
        $activities = array_slice($activities, 0, 4);

        $announcement = $user->announcements()->with('sender')
            ->wherePivotNull('read_at')->orderByDesc('created_at')->first();

        // ---- Ringkasan sapaan ----
        $counts = collect($tasks)->countBy('program');
        $totalTasks = count($tasks);
        $summary = match (true) {
            $totalTasks === 0 => 'Tidak ada yang perlu dikerjakan saat ini.',
            $multi && $counts->count() > 1 => $totalTasks.' hal perlu dikerjakan: '.collect(['KP', 'TA'])
                ->filter(fn ($t) => $counts->has($t))->map(fn ($t) => $counts[$t].' '.$t)->join(', '),
            $counts->count() === 1 => $totalTasks.' hal perlu dikerjakan di '.($counts->keys()->first() === 'KP' ? 'Kerja Praktik' : 'Tugas Akhir'),
            default => $totalTasks ? $totalTasks.' hal perlu dikerjakan' : 'Tidak ada yang perlu dikerjakan saat ini.',
        };

        return [
            'greeting' => 'Halo, '.\Illuminate\Support\Str::of($user->name)->explode(' ')->take(2)->join(' '),
            'summary' => $summary,
            'tasks' => $tasks,
            'agenda' => $agenda,
            'announcement' => $announcement,
            'positions' => $positions,
            'waiting' => $waiting,
            'activities' => $activities,
            'cards' => $cards,
            'multi' => $multi,
            'kp_done' => $kpDone,
            'kp_approved' => $kpApproved,
            'kp_target' => $cards['KP']['target'] ?? 7,
        ];
    }

    /** Apakah bahan untuk fase seminar/sidang saat ini sudah dikirim (menunggu dosen). */
    private static function bahanTerkirim(MahasiswaTa $p): bool
    {
        $jenis = SeminarSubmission::jenisFromFase($p);

        return $jenis !== null && SeminarSubmission::where('mahasiswa_ta_id', $p->id)
            ->where('jenis', $jenis)
            ->where('status', SeminarSubmission::STATUS_SUBMITTED)
            ->exists();
    }

    private static function seminarPhase(MahasiswaTa $p): bool
    {
        return $p->isKp()
            ? $p->fase === 'seminar_kp'
            : in_array($p->fase, ['proposal', 'seminar_hasil', 'sidang'], true);
    }
}
