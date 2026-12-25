<?php

namespace App\Services;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\User;
use App\Policies\LogbookEntryPolicy;
use App\Services\Logbook\ReviewDecisionService;
use App\Services\Logbook\ReviewRoundService;

/**
 * Aksi massal pada antrean review bahan (/review-bahan): setujui, minta
 * revisi, dan arsipkan. Semua keputusan tetap melewati satu pintu
 * ReviewDecisionService (matriks persetujuan, kunci, token, keputusan unik
 * per siklus, efek samping sekali). Pratinjau klasifikasi batch memakai
 * aturan matriks yang sama (ReviewRoundService) — bukan salinan logika di JS.
 */
class BulkLogbookReview
{
    public function __construct(
        private ReviewDecisionService $decisions,
        private ReviewRoundService $rounds,
        private LogbookEntryPolicy $policy
    ) {
    }

    /**
     * Coba setujui satu entri. Mengembalikan outcome lengkap agar batch dapat
     * membedakan siap/diproses, perlu konfirmasi, diblokir, dan dilewati.
     */
    public function attemptApprove(LogbookEntry $entry, User $reviewer, ?string $confirmToken = null, bool $confirmed = false): array
    {
        $data = [];
        if ($confirmToken !== null && $confirmToken !== '') {
            $data['review_token'] = $confirmToken;
        }
        if ($confirmed) {
            $data['confirm_unreviewed'] = true;
        }

        return $this->decisions->approve($entry, $reviewer, $data);
    }

    /**
     * Minta revisi satu entri lewat satu pintu keputusan: hanya poin
     * perlu_perbaikan/catatan milik reviewer yang ditandai yang diterbitkan
     * (atau pesan umum bila daftar kosong).
     */
    public function attemptRevisi(LogbookEntry $entry, User $reviewer, string $feedback, ?string $versionToken = null): array
    {
        $data = ['feedback_dosen' => $feedback];
        if ($versionToken !== null && $versionToken !== '') {
            $data['review_token'] = $versionToken;
        }

        return $this->decisions->requestRevisi($entry, $reviewer, $data);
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
    public function archive(LogbookEntry $entry, User $reviewer, ?string $reason = null, array $data = []): bool
    {
        $outcome = $this->decisions->archive($entry, $reviewer, $reason, [
            'audit_label' => 'Dosen arsipkan entri logbook (massal)',
        ], $data);

        return $outcome['result'] === ReviewDecisionService::RESULT_OK;
    }

    /** Outcome lengkap arsip massal untuk rincian per entri. */
    public function attemptArchive(LogbookEntry $entry, User $reviewer, ?string $reason = null, array $data = []): array
    {
        return $this->decisions->archive($entry, $reviewer, $reason, [
            'audit_label' => 'Dosen arsipkan entri logbook (massal)',
        ], $data);
    }

    /**
     * Pratinjau klasifikasi batch untuk ids[]: tiap entri → siap,
     * perlu_konfirmasi, terblokir, atau dilewati + alasan, daftar poin
     * terkait, dan review_token terkini (hanya entri non-dilewati; entri
     * dilewati tidak pernah membocorkan token/state). Setiap id selalu
     * memiliki tepat satu baris dan summary = jumlah baris per status.
     * Satu sumber aturan dengan ReviewDecisionService/ReviewRoundService
     * (matriks putaran aktif + catatan PDF reviewer yang belum dikirim).
     *
     * @param  array<int,int|string>  $ids
     * @return array{ok:bool,summary:array<string,int>,entries:array<int,array<string,mixed>>}
     */
    public function preview(array $ids, User $reviewer): array
    {
        $cleanIds = [];
        foreach ($ids as $id) {
            if (is_numeric($id)) {
                $cleanIds[] = (int) $id;
            }
        }
        $cleanIds = array_values(array_unique($cleanIds));

        $entries = LogbookEntry::with('mahasiswaTa')
            ->whereIn('id', $cleanIds)
            ->get()
            ->keyBy('id');

        $rows = [];

        foreach ($cleanIds as $id) {
            /** @var LogbookEntry|null $entry */
            $entry = $entries->get($id);
            if (! $entry) {
                $rows[] = [
                    'id' => (int) $id,
                    'status' => 'dilewati',
                    'alasan' => 'entri tidak ditemukan',
                    'point_ids' => [],
                    'blocking_point_ids' => [],
                    'pending_point_ids' => [],
                    'accepted_point_ids' => [],
                ];

                continue;
            }

            $programAktif = in_array(
                $entry->mahasiswaTa?->status_ta,
                [MahasiswaTa::STATUS_AKTIF, MahasiswaTa::STATUS_PENDING_APPROVAL],
                true
            );
            if (! $programAktif || ! $this->policy->isReviewer($reviewer, $entry) || $entry->status !== LogbookEntry::STATUS_SUBMITTED) {
                $rows[] = [
                    'id' => (int) $entry->id,
                    'status' => 'dilewati',
                    'alasan' => ! $programAktif ? 'Program belum aktif atau ditolak.' : 'sudah diproses atau bukan kewenangan Anda',
                    'point_ids' => [],
                    'blocking_point_ids' => [],
                    'pending_point_ids' => [],
                    'accepted_point_ids' => [],
                ];

                continue;
            }

            $matrix = $this->rounds->approvalMatrix($entry);
            $noteCount = $this->rounds->autoRequestComments($entry, $reviewer)->count();
            $base = [
                'id' => (int) $entry->id,
                'point_ids' => array_values(array_map('intval', array_unique(array_merge(
                    $matrix['accepted_points'],
                    $matrix['pending_points'],
                    $matrix['blocking_points']
                )))),
                'blocking_point_ids' => array_values(array_map('intval', $matrix['blocking_points'])),
                'pending_point_ids' => array_values(array_map('intval', $matrix['pending_points'])),
                'accepted_point_ids' => array_values(array_map('intval', $matrix['accepted_points'])),
                'review_token' => $this->rounds->token($entry),
                'review_state_version' => (int) ($entry->review_state_version ?? 1),
                'review_cycle' => $this->rounds->cycle($entry),
            ];

            if ($matrix['blocked'] > 0) {
                $rows[] = array_merge($base, [
                    'status' => 'terblokir',
                    'alasan' => 'Masih ada '.$matrix['blocked'].' poin berstatus Perlu perbaikan pada putaran aktif. Selesaikan atau minta revisi; persetujuan diblokir.',
                    'blocking_count' => $matrix['blocked'],
                    'pending_count' => $matrix['pending'],
                ]);
            } elseif ($matrix['pending'] > 0 || $noteCount > 0) {
                if ($matrix['pending'] > 0 && $noteCount > 0) {
                    $alasan = 'Masih ada '.$matrix['pending'].' poin belum ditinjau atau ditunda serta '.$noteCount.' catatan PDF belum dikirim. Konfirmasi eksplisit diperlukan untuk menyetujui.';
                } elseif ($noteCount > 0) {
                    $alasan = 'Masih ada '.$noteCount.' catatan PDF belum dikirim. Konfirmasi eksplisit diperlukan untuk menyetujui tanpa menjadikannya permintaan revisi.';
                } else {
                    $alasan = 'Masih ada '.$matrix['pending'].' poin belum ditinjau atau ditunda. Konfirmasi eksplisit diperlukan untuk menyetujui tanpa menandai poin tersebut diterima.';
                }
                $rows[] = array_merge($base, [
                    'status' => 'perlu_konfirmasi',
                    'alasan' => $alasan,
                    'pending_count' => $matrix['pending'],
                    'note_count' => $noteCount,
                ]);
            } else {
                $rows[] = array_merge($base, [
                    'status' => 'siap',
                    'alasan' => null,
                    'accepted_count' => $matrix['accepted'],
                ]);
            }
        }

        $summary = ['siap' => 0, 'perlu_konfirmasi' => 0, 'terblokir' => 0, 'dilewati' => 0];
        foreach ($rows as $row) {
            if (isset($summary[$row['status']])) {
                $summary[$row['status']]++;
            }
        }

        return [
            'ok' => true,
            'summary' => $summary,
            'entries' => $rows,
        ];
    }
}
