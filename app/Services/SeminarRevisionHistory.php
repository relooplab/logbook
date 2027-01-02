<?php

namespace App\Services;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewRequest;
use App\Models\SeminarSubmission;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Riwayat revisi yang berasal dari catatan materi seminar: status per
 * permintaan (halaman seminar) dan isi rekap per dosen.
 */
class SeminarRevisionHistory
{
    /** Dosen yang rantai revisinya boleh dilihat $viewer: null = semua, 0 = tidak ada. */
    private function visibleDosenId(User $viewer, SeminarSubmission $submission): ?int
    {
        if ($viewer->isAdmin() || $submission->mahasiswaTa->isMember($viewer)) {
            return null;
        }

        return $viewer->isDosen() ? (int) $viewer->id : 0;
    }

    /**
     * Satu baris per permintaan revisi (satu kali kirim), status diambil dari
     * entri terkirim paling akhir di rantainya.
     *
     * @return Collection<int,array{dosen:?User,entry:LogbookEntry,round:int,sentAt:mixed}>
     */
    public function statusRows(User $viewer, SeminarSubmission $submission): Collection
    {
        return $this->chains($submission, $this->visibleDosenId($viewer, $submission))
            ->map(fn (Collection $chain) => [
                'dosen' => $chain->first()->dosen,
                'entry' => $chain->last(),
                'round' => max(1, $this->requestsFor($chain)->pluck('logbook_entry_id')->unique()->count()),
                'sentAt' => $chain->first()->submitted_at,
            ])
            ->values();
    }

    /** Apakah $viewer boleh mengunduh rekap milik dosen ini. */
    public function canSeeRecap(User $viewer, SeminarSubmission $submission, User $dosen): bool
    {
        $visible = $this->visibleDosenId($viewer, $submission);

        return $visible === null || $visible === (int) $dosen->id;
    }

    /**
     * Isi rekap: satu kelompok per putaran (per permintaan yang diterbitkan),
     * nomor berlanjut antar kelompok.
     *
     * @return array<int,array{round:int,date:mixed,message:string,rows:array<int,array{no:int,page:?int,comment:string}>}>
     */
    public function recap(SeminarSubmission $submission, User $dosen): array
    {
        $groups = [];
        $no = 0;

        foreach ($this->chains($submission, (int) $dosen->id) as $chain) {
            $round = 0;
            $byEntry = $this->requestsFor($chain)->groupBy('logbook_entry_id');
            foreach ($chain as $entry) {
                $requests = $byEntry->get($entry->id);
                if (! $requests) {
                    continue;
                }
                $rows = [];
                foreach ($requests as $request) {
                    $comment = trim((string) $request->text_snapshot);
                    if (filled($request->instruction)) {
                        $comment .= "\nInstruksi: ".trim((string) $request->instruction);
                    }
                    if ($request->kind === LogbookReviewRequest::KIND_INFORMATIF) {
                        $comment .= ' (informasi)';
                    }
                    $rows[] = ['no' => ++$no, 'page' => $request->page_number, 'comment' => $comment];
                }
                $message = trim((string) $entry->feedback_dosen);

                $groups[] = [
                    'round' => ++$round,
                    'date' => $requests->first()->published_at,
                    'message' => $requests->contains(fn ($r) => trim((string) $r->text_snapshot) === $message) ? '' : $message,
                    'rows' => $rows,
                ];
            }
        }

        return $groups;
    }

    /**
     * Rantai entri (pembuka + jawaban) yang sudah terkirim, per permintaan.
     *
     * @return Collection<int,Collection<int,LogbookEntry>>
     */
    private function chains(SeminarSubmission $submission, ?int $dosenId): Collection
    {
        $entries = LogbookEntry::with('dosen')
            ->where('seminar_submission_id', $submission->id)
            ->when($dosenId !== null, fn ($q) => $q->where('dosen_id', $dosenId))
            ->excludeUnsentDrafts()
            ->orderBy('id')
            ->get();
        $rootOf = [];

        return $entries
            ->groupBy(function (LogbookEntry $entry) use (&$rootOf) {
                // Urut id: induk selalu diproses sebelum jawabannya.
                return $rootOf[$entry->id] = $rootOf[$entry->parent_entry_id] ?? $entry->id;
            })
            ->values();
    }

    /** @return Collection<int,LogbookReviewRequest> */
    private function requestsFor(Collection $chain): Collection
    {
        return LogbookReviewRequest::whereIn('logbook_entry_id', $chain->pluck('id'))
            ->orderByRaw('page_number is null, page_number')
            ->orderBy('id')
            ->get();
    }
}
