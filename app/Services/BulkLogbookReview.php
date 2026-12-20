<?php

namespace App\Services;

use App\Models\LogbookEntry;
use App\Models\User;
use App\Services\Logbook\ReviewDecisionService;

/**
 * Aksi massal pada antrean review bahan (/review-bahan): setujui & arsipkan.
 * Semua keputusan tetap melewati satu pintu ReviewDecisionService (matriks
 * persetujuan, kunci, token, keputusan unik per siklus, efek samping sekali).
 */
class BulkLogbookReview
{
    public function __construct(private ReviewDecisionService $decisions)
    {
    }

    /**
     * Coba setujui satu entri. Mengembalikan outcome lengkap agar batch dapat
     * membedakan siap/diproses, perlu konfirmasi, diblokir, dan dilewati.
     */
    public function attemptApprove(LogbookEntry $entry, User $reviewer, ?string $confirmToken = null): array
    {
        $data = [];
        if ($confirmToken !== null && $confirmToken !== '') {
            $data['review_token'] = $confirmToken;
            $data['confirm_unreviewed'] = true;
        }

        return $this->decisions->approve($entry, $reviewer, $data);
    }

    /**
     * Setujui entri. False bila tidak diproses (konflik/perlu konfirmasi/diblokir).
     */
    public function approve(LogbookEntry $entry, User $reviewer): bool
    {
        return $this->attemptApprove($entry, $reviewer)['result'] === ReviewDecisionService::RESULT_OK;
    }

    /**
     * Arsipkan entri tanpa memusnahkan berkas. False bila sudah diproses.
     */
    public function archive(LogbookEntry $entry, User $reviewer, ?string $reason = null): bool
    {
        $outcome = $this->decisions->archive($entry, $reviewer, $reason, [
            'audit_label' => 'Dosen arsipkan entri logbook (massal)',
        ]);

        return $outcome['result'] === ReviewDecisionService::RESULT_OK;
    }
}
