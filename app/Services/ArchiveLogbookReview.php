<?php

namespace App\Services;

use App\Models\LogbookEntry;
use App\Models\User;
use App\Services\Logbook\ReviewDecisionService;

/**
 * Arsipkan entri dari jalur satuan. Keputusan tetap lewat satu pintu
 * ReviewDecisionService; arsip bukan persetujuan.
 */
class ArchiveLogbookReview
{
    public function __construct(private ReviewDecisionService $decisions)
    {
    }

    public function archive(LogbookEntry $entry, User $reviewer, ?string $reason): void
    {
        $this->decisions->archive($entry, $reviewer, $reason);
    }
}
