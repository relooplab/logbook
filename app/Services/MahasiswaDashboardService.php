<?php

namespace App\Services;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\User;
use App\Services\Logbook\PdfCommentPublicationService;
use Carbon\Carbon;

/**
 * Logika bersama untuk data dashboard mahasiswa (stats, timeline, heatmap).
 * Dipakai oleh DashboardController (mahasiswa) & MahasiswaTaController (profil dosen).
 */
class MahasiswaDashboardService
{
    /** Buang entri pembuka catatan seminar: dibuat dosen, bukan sesi mahasiswa. */
    private function studentActivity($entries)
    {
        return collect($entries)->reject(fn ($e) => $e->isSeminarRoot())->values();
    }

    public function buildStats(?MahasiswaTa $ta, $entries): array
    {
        // Revisi yang menunggu dijawab tetap dihitung; rasio, waktu tunggu, dan
        // konsistensi hanya dari aktivitas mahasiswa.
        $revisi = $entries->where('status', LogbookEntry::STATUS_REVISI)->count();
        $submitted = $entries->where('status', LogbookEntry::STATUS_SUBMITTED);
        $draft = $entries->where('status', LogbookEntry::STATUS_DRAFT)->count();
        $entries = $this->studentActivity($entries);

        // Rasio revisi: entri yang pernah direvisi / total.
        $ratioRevisi = $entries->count() > 0
            ? (int) round($revisi / $entries->count() * 100)
            : 0;

        // Rata-rata hari menunggu review (submitted_at -> reviewed_at). Entry yang
        // dikirim ulang dan belum direview lagi (reviewed_at masih lama) tidak dihitung.
        // Carbon 3: a->diffInX(b) = b - a, jadi mulai dari waktu yang lebih awal.
        $reviewed = $entries->whereNotNull('reviewed_at')->whereNotNull('submitted_at')
            ->filter(fn ($e) => $e->reviewed_at->greaterThanOrEqualTo($e->submitted_at));
        $avgWait = $reviewed->isNotEmpty()
            ? (int) round($reviewed->avg(fn ($e) => $e->submitted_at->diffInHours($e->reviewed_at) / 24))
            : null;

        // Kecepatan merespons revisi (reviewed_at revisi -> submitted_at ulang).
        // Hanya entry yang benar-benar sudah diresubmit (submitted_at > reviewed_at)
        // yang dihitung; hindari nilai negatif dari entry masih berstatus REVISI.
        // Pesan tertulis dosen opsional, jadi tidak dijadikan syarat.
        $responses = $entries
            ->whereNotNull('submitted_at')
            ->whereNotNull('reviewed_at')
            ->filter(fn ($e) => $e->submitted_at->greaterThan($e->reviewed_at));
        $avgResponse = $responses->isNotEmpty()
            ? (int) round($responses->avg(fn ($e) => $e->reviewed_at->diffInDays($e->submitted_at)))
            : null;

        // Streak konsistensi (minggu beruntun dengan >= 1 bimbingan).
        $streak = $this->weekStreak($ta, $entries);

        return compact('revisi', 'submitted', 'draft', 'ratioRevisi', 'avgWait', 'avgResponse', 'streak');
    }

    public function weekStreak(?MahasiswaTa $ta, $entries): int
    {
        $dates = $this->studentActivity($entries)->pluck('created_at')
            ->filter()
            ->map(fn ($d) => $d->startOfWeek()->toDateString())
            ->unique()
            ->sortDesc()
            ->values();

        if ($dates->isEmpty()) {
            return 0;
        }

        $streak = 0;
        $current = now()->startOfWeek();
        foreach ($dates as $week) {
            $w = Carbon::parse($week);
            if ($w->eq($current) || $w->eq($current->copy()->subWeek())) {
                $streak++;
                $current = $w->copy()->subWeek();
            } else {
                break;
            }
        }

        return $streak;
    }

    public function buildTimeline(?MahasiswaTa $ta, $entries, ?User $viewer = null): array
    {
        $publication = app(PdfCommentPublicationService::class);
        $canSeeAll = $publication->canSeeUnpublished($viewer);
        $items = [];
        $recentEntries = $entries->take(8);

        // Eager load induk revisi untuk 8 entri yang dipakai (hindari N+1).
        if ($recentEntries instanceof \Illuminate\Database\Eloquent\Collection) {
            $recentEntries->loadMissing('parentEntry');
        } else {
            $parentIds = collect($recentEntries)->pluck('parent_entry_id')->filter()->unique()->values();
            $parents = $parentIds->isNotEmpty()
                ? LogbookEntry::whereIn('id', $parentIds)->get()->keyBy('id')
                : collect();
            foreach ($recentEntries as $entry) {
                if (! $entry->relationLoaded('parentEntry')) {
                    $entry->setRelation('parentEntry', $entry->parent_entry_id ? $parents->get($entry->parent_entry_id) : null);
                }
            }
        }

        foreach ($recentEntries as $e) {
            if ($e->isSeminarRoot()) {
                $label = $e->shortTitle();
            } elseif ($e->jenis === LogbookEntry::JENIS_REVISI) {
                $label = $e->shortTitle();
                if ((int) ($e->revision_round ?? 0) > 0) {
                    $label .= ' · putaran '.$e->revision_round;
                }
                if (! $e->parentEntry && filled($e->topik)) {
                    $label .= ' "'.$e->topik.'"';
                }
            } else {
                $label = 'Entri #'.$e->sesi_ke.' "'.($e->topik ?: 'Logbook').'"';
            }
            $items[] = [
                'date' => $e->created_at->translatedFormat('d M'),
                'ts' => $e->created_at->timestamp,
                'label' => $label,
                'status' => $e->status,
                'type' => 'entry',
                'url' => route('logbook.show', $e),
            ];
            // Tambah sub-item untuk komentar PDF pada entry tersebut.
            $commentCount = $e->comments
                ->filter(fn ($comment) => $canSeeAll || $comment->getAttribute('published_at') !== null)
                ->count();
            if ($commentCount > 0) {
                $items[] = [
                    'date' => $e->created_at->translatedFormat('d M'),
                    'ts' => $e->created_at->timestamp,
                    'label' => "Komentar pada draft ({$commentCount} area)",
                    'status' => 'comment',
                    'type' => 'comment',
                    'url' => route('logbook.show', $e),
                ];
            }
        }

        // Item workspace (upload file baru).
        if ($ta) {
            foreach ($ta->workspaceFiles()->with('uploader')->latest()->take(3)->get() as $wf) {
                $items[] = [
                    'date' => $wf->created_at->translatedFormat('d M'),
                    'ts' => $wf->created_at->timestamp,
                    'label' => '📁 '.($wf->bab ? $wf->bab.' — ' : '').'File diunggah oleh '.($wf->uploader?->name ?? ''),
                    'status' => 'comment',
                    'type' => 'workspace',
                ];
            }
        }

        // Item "masa depan" sesi berikutnya (selalu di paling bawah),
        // dihitung dari entri yang diterima (sudah difilter sesuai peran).
        $next = $ta ? collect($entries)->where('jenis', LogbookEntry::JENIS_LOGBOOK)->count() + 1 : 1;
        $last = $entries->first();
        $daysSince = $last ? (int) $last->created_at->diffInDays(now()) : null;
        $items[] = [
            'date' => 'Akan datang',
            'ts' => PHP_INT_MIN, // selalu di paling bawah setelah sort menurun
            'label' => "Sesi {$next} — belum ada bimbingan".($daysSince ? " ({$daysSince} hari sejak sesi terakhir)" : ''),
            'status' => 'future',
            'type' => 'future',
        ];

        // Urutkan kronologis menurun (terbaru dulu), item "Akan datang" di paling bawah.
        usort($items, fn ($a, $b) => $b['ts'] <=> $a['ts']);

        return $items;
    }

    public function buildHeatmap(?MahasiswaTa $ta, $entries): array
    {
        // Hitung dari entri yang diterima (sudah difilter sesuai peran),
        // bukan query ulang semua entri program.
        $counts = $this->studentActivity($entries)
            ->filter(fn ($e) => $e->created_at !== null)
            ->groupBy(fn ($e) => $e->created_at->toDateString())
            ->map(fn ($group) => $group->count())
            ->all();

        // 7 kolom x ~52 minggu (12 bulan).
        $weeks = [];
        $end = now()->endOfWeek();
        $start = $end->copy()->subWeeks(51)->startOfWeek();

        $cursor = $start->copy();
        while ($cursor <= $end) {
            $days = [];
            for ($i = 0; $i < 7; $i++) {
                $d = $cursor->copy()->addDays($i);
                $key = $d->toDateString();
                $days[] = [
                    'date' => $key,
                    'count' => $counts[$key] ?? 0,
                ];
            }
            $weeks[] = $days;
            $cursor->addWeek();
        }

        return $weeks;
    }
}
