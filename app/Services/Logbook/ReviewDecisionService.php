<?php

namespace App\Services\Logbook;

use App\Events\EntryStatusChanged;
use App\Models\LogbookEntry;
use App\Models\LogbookReviewAssessment;
use App\Models\LogbookReviewDecision;
use App\Models\LogbookReviewRequest;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\ReviewDraft;
use App\Models\ReviewDraftVersion;
use App\Models\User;
use App\Notifications\ActivityNotification;
use App\Policies\LogbookEntryPolicy;
use App\Services\AchievementService;
use App\Services\LogbookReviewTransition;
use App\Support\Audit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satu pintu keputusan review (approve / minta revisi / arsip) dengan
 * transaksi, kunci berurutan program -> entri, pemeriksaan ulang state aktual,
 * token versi, matriks persetujuan, dan efek samping sekali setelah sukses.
 */
class ReviewDecisionService
{
    public const RESULT_OK = 'ok';

    public const RESULT_STALE = 'stale';

    public const RESULT_REPLAY = 'replay';

    public const RESULT_BLOCKED = 'blocked';

    public const RESULT_CONFIRMATION = 'confirmation_required';

    public const RESULT_CONFLICT = 'conflict';

    public const RESULT_FORBIDDEN = 'forbidden';

    public function __construct(
        private ReviewRoundService $rounds,
        private LogbookReviewTransition $transition
    ) {
    }

    public function approve(LogbookEntry $routeEntry, User $actor, array $data, array $options = []): array
    {
        $admin = (bool) ($options['admin'] ?? false);
        $outcome = null;

        try {
            $outcome = DB::transaction(function () use ($routeEntry, $actor, $data, $admin, $options) {
                [$ta, $entry] = $this->lockProgramThenEntry($routeEntry);
                $entry->setRelation('mahasiswaTa', $ta);

                if (! $this->allowedToDecide($actor, $entry, $admin)) {
                    return $this->outcome(self::RESULT_FORBIDDEN, $entry, 403, 'Anda tidak berwenang mereview entri ini.');
                }
                if (! in_array($ta?->status_ta, [MahasiswaTa::STATUS_AKTIF, MahasiswaTa::STATUS_PENDING_APPROVAL], true)) {
                    return $this->outcome(self::RESULT_FORBIDDEN, $entry, 403, 'Program belum aktif atau ditolak.');
                }

                if ($entry->status !== LogbookEntry::STATUS_SUBMITTED) {
                    return $this->staleOrReplay($entry);
                }

                if (! $this->tokenMatches($entry, $data)) {
                    if ($this->tokenAbsent($data)
                        && $this->rounds->hasStructuredState($entry)
                        && $this->truthy($data['confirm_unreviewed'] ?? null)) {
                        $matrix = $this->rounds->approvalMatrix($entry);
                        $noteCount = $this->rounds->autoRequestComments($entry, $actor)->count();
                        if ($matrix['blocked'] === 0 && ($matrix['pending'] > 0 || $noteCount > 0)) {
                            return $this->confirmationOutcome($entry, $matrix, 'Konfirmasi memerlukan review_token keadaan review terkini.', $noteCount);
                        }
                    }

                    return $this->outcome(self::RESULT_CONFLICT, $entry, 409, 'Keadaan review sudah berubah. Muat ulang halaman lalu coba lagi.');
                }

                $matrix = $this->rounds->approvalMatrix($entry);
                if ($matrix['blocked'] > 0) {
                    return $this->blockedOutcome($entry, $matrix);
                }
                $noteCount = $this->rounds->autoRequestComments($entry, $actor)->count();
                if ($matrix['pending'] > 0 || $noteCount > 0) {
                    $confirm = $this->truthy($data['confirm_unreviewed'] ?? null);
                    $tokenProvided = isset($data['review_token']) && is_string($data['review_token']) && $data['review_token'] !== '';
                    if (! $confirm) {
                        return $this->confirmationOutcome($entry, $matrix, null, $noteCount);
                    }
                    // Konfirmasi harus mengikat keadaan review terkini (token).
                    if (! $tokenProvided) {
                        return $this->confirmationOutcome($entry, $matrix, 'Konfirmasi memerlukan review_token keadaan review terkini.', $noteCount);
                    }
                }

                $feedback = $data['feedback_dosen'] ?? null;
                $newStateVersion = ((int) ($entry->review_state_version ?? 1)) + 1;
                $applied = $this->transition->tryApply($entry, LogbookEntry::STATUS_APPROVED, [
                    'feedback_dosen' => $feedback,
                    'reviewed_at' => now(),
                    'review_state_version' => $newStateVersion,
                ]);
                if (! $applied) {
                    return $this->staleOrReplay($entry->fresh() ?? $entry);
                }

                $fresh = $entry->fresh();
                LogbookReviewDecision::create([
                    'logbook_entry_id' => $fresh->id,
                    'reviewer_id' => $actor->id,
                    'cycle' => $this->rounds->cycle($fresh),
                    'decision' => LogbookReviewDecision::DECISION_APPROVE,
                    'feedback_snapshot' => $feedback,
                ]);

                $this->transition->reconcileApprovedChain($fresh);
                $this->resolveCommentsOnApproval($fresh);
                $this->publishThreadDrafts($fresh);
                $this->deleteOwnDraft($fresh, $actor);

                return $this->outcome(self::RESULT_OK, $fresh, 200, 'Entri disetujui.', [
                    'entry' => $fresh,
                ]);
            });
        } catch (LogbookConflictException $e) {
            return $this->conflictOutcome($routeEntry, $e->getMessage());
        } catch (UniqueConstraintViolationException $e) {
            return $this->conflictOutcome($routeEntry, 'Keputusan lain sudah tercatat untuk entri ini.');
        }

        if (($outcome['result'] ?? null) === self::RESULT_OK) {
            $this->refreshStoredNotes();
            $this->afterApproved($outcome['entry'], $actor, $options);
        }

        return $outcome;
    }

    public function requestRevisi(LogbookEntry $routeEntry, User $actor, array $data, array $options = []): array
    {
        $admin = (bool) ($options['admin'] ?? false);
        $outcome = null;

        try {
            $outcome = DB::transaction(function () use ($routeEntry, $actor, $data, $admin) {
                [$ta, $entry] = $this->lockProgramThenEntry($routeEntry);
                $entry->setRelation('mahasiswaTa', $ta);

                if (! $this->allowedToDecide($actor, $entry, $admin)) {
                    return $this->outcome(self::RESULT_FORBIDDEN, $entry, 403, 'Anda tidak berwenang mereview entri ini.');
                }
                if (! in_array($ta?->status_ta, [MahasiswaTa::STATUS_AKTIF, MahasiswaTa::STATUS_PENDING_APPROVAL], true)) {
                    return $this->outcome(self::RESULT_FORBIDDEN, $entry, 403, 'Program belum aktif atau ditolak.');
                }
                if ($entry->status !== LogbookEntry::STATUS_SUBMITTED) {
                    return $this->staleOrReplay($entry);
                }
                if (! $this->tokenMatches($entry, $data)) {
                    return $this->outcome(self::RESULT_CONFLICT, $entry, 409, 'Keadaan review sudah berubah. Muat ulang halaman lalu coba lagi.');
                }

                $feedback = (string) ($data['feedback_dosen'] ?? '');
                $cycle = $this->rounds->cycle($entry);
                // Catatan PDF reviewer yang belum dinilai otomatis menjadi
                // penilaian perlu_perbaikan lalu diterbitkan jalur yang sama.
                $this->rounds->createAutomaticAssessments($entry, $actor, $cycle);
                $published = $this->rounds->publishFromAssessments($entry, $actor, $cycle);
                // Pesan hanya wajib bila ia satu-satunya isi revisi. Exception
                // di dalam transaksi membatalkan penilaian otomatis di atas.
                if (mb_strlen(trim($feedback)) < 20 && ! $this->rounds->hasActiveRevisionRequest($entry, $cycle)) {
                    throw ValidationException::withMessages([
                        'feedback_dosen' => 'Belum ada permintaan revisi, jadi pesan wajib diisi minimal 20 huruf.',
                    ]);
                }
                $general = $this->rounds->publishGeneralRevisionRequest($entry, $actor, $feedback, $cycle);
                if ($general) {
                    $published[] = $general;
                }

                $newStateVersion = ((int) ($entry->review_state_version ?? 1)) + 1;
                $applied = $this->transition->tryApply($entry, LogbookEntry::STATUS_REVISI, [
                    'feedback_dosen' => $feedback,
                    'reviewed_at' => now(),
                    'review_state_version' => $newStateVersion,
                ]);
                if (! $applied) {
                    // Rollback transaksi bila CAS kalah; jangan tinggalkan request yatim.
                    throw new LogbookConflictException('Entri sudah diproses reviewer lain.');
                }

                $fresh = $entry->fresh();
                LogbookReviewDecision::create([
                    'logbook_entry_id' => $fresh->id,
                    'reviewer_id' => $actor->id,
                    'cycle' => $cycle,
                    'decision' => LogbookReviewDecision::DECISION_REVISI,
                    'feedback_snapshot' => $feedback,
                ]);
                $this->publishThreadDrafts($fresh);
                $this->deleteOwnDraft($fresh, $actor);

                return $this->outcome(self::RESULT_OK, $fresh, 200, 'Entri dikembalikan untuk revisi.', [
                    'entry' => $fresh,
                    'published_requests' => array_map(fn ($r) => (int) $r->id, $published),
                ]);
            });
        } catch (LogbookConflictException $e) {
            return $this->conflictOutcome($routeEntry, $e->getMessage());
        } catch (UniqueConstraintViolationException $e) {
            return $this->conflictOutcome($routeEntry, 'Keputusan lain sudah tercatat untuk entri ini.');
        }

        if (($outcome['result'] ?? null) === self::RESULT_OK) {
            $fresh = $outcome['entry'];
            $this->refreshStoredNotes();
            $notice = filled($fresh->feedback_dosen)
                ? 'Entri Anda diminta revisi: '.$fresh->feedback_dosen
                : 'Entri Anda diminta revisi. Lihat daftar permintaan.';
            $this->bestEffort(fn () => EntryStatusChanged::dispatch($fresh, $notice));
            $fresh->notifyParties(
                $notice,
                route('logbook.show', $fresh),
                'Permintaan Revisi',
            );
        }

        return $outcome;
    }

    public function archive(LogbookEntry $routeEntry, User $actor, ?string $reason, array $options = [], array $data = []): array
    {
        $admin = (bool) ($options['admin'] ?? false);
        $auditLabel = $options['audit_label'] ?? 'Dosen arsipkan entri logbook';
        $outcome = null;

        try {
            $outcome = DB::transaction(function () use ($routeEntry, $actor, $reason, $admin, $auditLabel, $data) {
                [$ta, $entry] = $this->lockProgramThenEntry($routeEntry);
                $entry->setRelation('mahasiswaTa', $ta);

                if (! $this->allowedToDecide($actor, $entry, $admin)) {
                    return $this->outcome(self::RESULT_FORBIDDEN, $entry, 403, 'Anda tidak berwenang mereview entri ini.');
                }
                if (! in_array($ta?->status_ta, [MahasiswaTa::STATUS_AKTIF, MahasiswaTa::STATUS_PENDING_APPROVAL], true)) {
                    return $this->outcome(self::RESULT_FORBIDDEN, $entry, 403, 'Program belum aktif atau ditolak.');
                }
                if ($entry->status !== LogbookEntry::STATUS_SUBMITTED) {
                    return $this->staleOutcome($entry);
                }
                if (! $this->tokenMatches($entry, $data)) {
                    return $this->outcome(self::RESULT_CONFLICT, $entry, 409, 'Keadaan review sudah berubah. Muat ulang halaman lalu coba lagi.');
                }

                $archivedAt = now();
                $newStateVersion = ((int) ($entry->review_state_version ?? 1)) + 1;
                $applied = $this->transition->tryApply($entry, LogbookEntry::STATUS_ARCHIVED, [
                    'archive_reason' => $reason,
                    'archived_by' => $actor->id,
                    'archived_at' => $archivedAt,
                    'reviewed_at' => $archivedAt,
                    'review_state_version' => $newStateVersion,
                ]);
                if (! $applied) {
                    return $this->staleOrReplay($entry->fresh() ?? $entry);
                }

                $fresh = $entry->fresh();
                LogbookReviewDecision::create([
                    'logbook_entry_id' => $fresh->id,
                    'reviewer_id' => $actor->id,
                    'cycle' => $this->rounds->cycle($fresh),
                    'decision' => LogbookReviewDecision::DECISION_ARCHIVE,
                    'feedback_snapshot' => $reason,
                ]);
                $this->publishThreadDrafts($fresh);
                $this->deleteOwnDraft($fresh, $actor);

                Audit::log($auditLabel, [
                    'entry_id' => $fresh->id,
                    'archived_by' => $actor->id,
                    'reason' => $reason,
                ]);

                return $this->outcome(self::RESULT_OK, $fresh, 200, 'Entri diarsipkan.', ['entry' => $fresh]);
            });
        } catch (LogbookConflictException $e) {
            return $this->conflictOutcome($routeEntry, $e->getMessage());
        } catch (UniqueConstraintViolationException $e) {
            return $this->conflictOutcome($routeEntry, 'Keputusan lain sudah tercatat untuk entri ini.');
        }

        if (($outcome['result'] ?? null) === self::RESULT_OK) {
            $fresh = $outcome['entry'];
            $this->refreshStoredNotes();
            $this->bestEffort(fn () => EntryStatusChanged::dispatch($fresh, 'Entri Anda diarsipkan oleh dosen.'));
            $fresh->notifyParties(
                'Entri '.($fresh->jenis === LogbookEntry::JENIS_REVISI ? 'revisi' : 'logbook sesi '.$fresh->sesi_ke)
                    .' diarsipkan oleh dosen.'.($fresh->archive_reason ? ' Alasan: '.$fresh->archive_reason : ''),
                route('logbook.show', $fresh),
                'Entri Diarsipkan',
            );
        }

        return $outcome;
    }

    /** Batalkan persetujuan: approved -> submitted pada siklus baru. */
    public function reopen(LogbookEntry $routeEntry, User $actor, array $data = []): array
    {
        $outcome = null;
        try {
            $outcome = DB::transaction(function () use ($routeEntry, $actor, $data) {
                [$ta, $entry] = $this->lockProgramThenEntry($routeEntry);
                $entry->setRelation('mahasiswaTa', $ta);
                if (! app(LogbookEntryPolicy::class)->reopen($actor, $entry)) {
                    return $this->outcome(self::RESULT_FORBIDDEN, $entry, 403, 'Tidak berwenang membuka kembali entri ini.');
                }
                if (! in_array($ta?->status_ta, [MahasiswaTa::STATUS_AKTIF, MahasiswaTa::STATUS_PENDING_APPROVAL], true)) {
                    return $this->outcome(self::RESULT_FORBIDDEN, $entry, 403, 'Program belum aktif atau ditolak.');
                }
                if (! $this->tokenMatches($entry, $data)) {
                    return $this->outcome(self::RESULT_CONFLICT, $entry, 409, 'Keadaan review sudah berubah. Muat ulang halaman lalu coba lagi.');
                }
                $updated = LogbookEntry::whereKey($entry->id)
                    ->where('status', LogbookEntry::STATUS_APPROVED)
                    ->where('review_cycle', $entry->review_cycle ?? 1)
                    ->update([
                        'status' => LogbookEntry::STATUS_SUBMITTED,
                        'reviewed_at' => null,
                        'review_cycle' => ((int) ($entry->review_cycle ?? 1)) + 1,
                        'review_state_version' => ((int) ($entry->review_state_version ?? 1)) + 1,
                    ]);
                if ($updated !== 1) {
                    return $this->staleOrReplay($entry->fresh() ?? $entry);
                }

                return $this->outcome(self::RESULT_OK, $entry->fresh(), 200, 'Persetujuan dibatalkan. Entri kembali menunggu review.', [
                    'entry' => $entry->fresh(),
                ]);
            });
        } catch (LogbookConflictException $e) {
            return $this->conflictOutcome($routeEntry, $e->getMessage());
        }

        if (($outcome['result'] ?? null) === self::RESULT_OK) {
            $fresh = $outcome['entry'];
            $this->bestEffort(fn () => EntryStatusChanged::dispatch($fresh, 'Persetujuan entri Anda dibatalkan dosen, kini kembali menunggu review.'));
            $fresh->notifyParties(
                'Persetujuan entri '.($fresh->jenis === 'revisi' ? 'revisi' : 'logbook sesi '.$fresh->sesi_ke).' dibatalkan dosen. Entri kembali menunggu review.',
                route('logbook.show', $fresh),
                'Persetujuan Dibatalkan',
            );
        }

        return $outcome;
    }

    /** Minta revisi lagi atas entri approved: approved -> revisi pada siklus baru. */
    public function reopenRevisi(LogbookEntry $routeEntry, User $actor, string $feedback, array $data = []): array
    {
        $outcome = null;
        try {
            $outcome = DB::transaction(function () use ($routeEntry, $actor, $feedback, $data) {
                [$ta, $entry] = $this->lockProgramThenEntry($routeEntry);
                $entry->setRelation('mahasiswaTa', $ta);
                if (! app(LogbookEntryPolicy::class)->reopen($actor, $entry)) {
                    return $this->outcome(self::RESULT_FORBIDDEN, $entry, 403, 'Tidak berwenang membuka kembali entri ini.');
                }
                if (! in_array($ta?->status_ta, [MahasiswaTa::STATUS_AKTIF, MahasiswaTa::STATUS_PENDING_APPROVAL], true)) {
                    return $this->outcome(self::RESULT_FORBIDDEN, $entry, 403, 'Program belum aktif atau ditolak.');
                }
                if (! $this->tokenMatches($entry, $data)) {
                    return $this->outcome(self::RESULT_CONFLICT, $entry, 409, 'Keadaan review sudah berubah. Muat ulang halaman lalu coba lagi.');
                }
                $updated = LogbookEntry::whereKey($entry->id)
                    ->where('status', LogbookEntry::STATUS_APPROVED)
                    ->where('review_cycle', $entry->review_cycle ?? 1)
                    ->update([
                        'status' => LogbookEntry::STATUS_REVISI,
                        'feedback_dosen' => $feedback,
                        'reviewed_at' => now(),
                        'review_cycle' => ((int) ($entry->review_cycle ?? 1)) + 1,
                        'review_state_version' => ((int) ($entry->review_state_version ?? 1)) + 1,
                    ]);
                if ($updated !== 1) {
                    return $this->staleOrReplay($entry->fresh() ?? $entry);
                }

                $freshRevisi = $entry->fresh();
                $cycle = $this->rounds->cycle($freshRevisi);
                // Siklus baru: catatan PDF reviewer yang belum dinilai ikut
                // menjadi penilaian lalu diterbitkan sebelum pesan umum.
                $this->rounds->createAutomaticAssessments($freshRevisi, $actor, $cycle);
                $published = $this->rounds->publishFromAssessments($freshRevisi, $actor, $cycle);
                $general = $this->rounds->publishGeneralRevisionRequest($freshRevisi, $actor, $feedback, $cycle);
                if ($general) {
                    $published[] = $general;
                }
                $freshRevisi = $freshRevisi->fresh();

                // Keputusan approved lama tetap immutable; reopenRevisi
                // mencatat keputusan baru pada siklus baru.
                LogbookReviewDecision::create([
                    'logbook_entry_id' => $freshRevisi->id,
                    'reviewer_id' => $actor->id,
                    'cycle' => $cycle,
                    'decision' => LogbookReviewDecision::DECISION_REVISI,
                    'feedback_snapshot' => $feedback,
                ]);
                $this->publishThreadDrafts($freshRevisi);

                return $this->outcome(self::RESULT_OK, $freshRevisi, 200, 'Entri dibuka kembali dan dikembalikan untuk revisi.', [
                    'entry' => $freshRevisi,
                    'published_requests' => array_map(fn ($r) => (int) $r->id, $published),
                ]);
            });
        } catch (LogbookConflictException $e) {
            return $this->conflictOutcome($routeEntry, $e->getMessage());
        }

        if (($outcome['result'] ?? null) === self::RESULT_OK) {
            $fresh = $outcome['entry'];
            $this->refreshStoredNotes();
            $this->bestEffort(fn () => EntryStatusChanged::dispatch($fresh, 'Entri yang sudah disetujui diminta revisi kembali: '.$feedback));
            $fresh->notifyParties(
                'Entri yang sudah disetujui diminta revisi kembali: '.$feedback,
                route('logbook.show', $fresh),
                'Permintaan Revisi Kembali',
            );
        }

        return $outcome;
    }

    // ------------------------------------------------------------ internals

    /** @return array{0:?MahasiswaTa,1:LogbookEntry} */
    private function lockProgramThenEntry(LogbookEntry $routeEntry): array
    {
        // Program -> entri -> (state putaran). Jangan membaca entri biasa di
        // dalam transaksi sebelum kunci program (snapshot repeatable read).
        $programId = (int) $routeEntry->mahasiswa_ta_id;
        $ta = MahasiswaTa::whereKey($programId)->lockForUpdate()->first();
        $entry = LogbookEntry::whereKey($routeEntry->id)->lockForUpdate()->firstOrFail();
        if ((int) $entry->mahasiswa_ta_id !== $programId) {
            throw new LogbookConflictException('Relasi program entri berubah. Muat ulang halaman lalu coba lagi.');
        }

        return [$ta, $entry];
    }

    private function allowedToDecide(User $actor, LogbookEntry $entry, bool $admin): bool
    {
        if ($admin) {
            return $actor->isAdmin() || $actor->isSystemAdmin();
        }

        return app(LogbookEntryPolicy::class)->isReviewer($actor, $entry);
    }

    private function tokenAbsent(array $data): bool
    {
        return ! array_key_exists('review_token', $data)
            || $data['review_token'] === null
            || $data['review_token'] === '';
    }

    private function tokenMatches(LogbookEntry $entry, array $data): bool
    {
        if (! $this->tokenAbsent($data)) {
            $token = $data['review_token'];

            return is_string($token) && hash_equals($this->rounds->token($entry), $token);
        }

        // Tanpa versi hanya untuk jalur legacy betulan: siklus pertama dan
        // tanpa state review terstruktur. Siklus >1/terstruktur wajib versi.
        if ($this->rounds->cycle($entry) > 1) {
            return false;
        }

        return ! $this->rounds->hasStructuredState($entry);
    }

    private function truthy(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 'true', 'on', 'yes'], true);
    }

    private function staleOutcome(LogbookEntry $entry): array
    {
        return $this->outcome(self::RESULT_STALE, $entry, 409, 'Entri ini sudah diputuskan ('.$entry->statusLabel().'). Keputusan Anda tidak terkirim.');
    }

    private function staleOrReplay(LogbookEntry $entry): array
    {
        $decided = LogbookReviewDecision::where('logbook_entry_id', $entry->id)
            ->where('cycle', $this->rounds->cycle($entry))
            ->exists();
        if ($decided) {
            return $this->outcome(self::RESULT_REPLAY, $entry, 403, 'Entri ini sudah diputuskan ('.$entry->statusLabel().'). Keputusan kedua tidak diproses.');
        }

        return $this->outcome(self::RESULT_STALE, $entry, 409, 'Entri ini sudah diputuskan ('.$entry->statusLabel().'). Keputusan Anda tidak terkirim.');
    }

    private function blockedOutcome(LogbookEntry $entry, array $matrix): array
    {
        return $this->outcome(self::RESULT_BLOCKED, $entry, 409,
            'Masih ada '.$matrix['blocked'].' poin berstatus Perlu perbaikan pada putaran aktif. Selesaikan atau minta revisi; persetujuan diblokir.',
            [
                'blocked' => true,
                'blocking_count' => $matrix['blocked'],
                'blocking_point_ids' => $matrix['blocking_points'],
                'pending_count' => $matrix['pending'],
                'pending_point_ids' => $matrix['pending_points'],
            ]
        );
    }

    private function confirmationOutcome(LogbookEntry $entry, array $matrix, ?string $message = null, int $noteCount = 0): array
    {
        if ($message === null) {
            if ($matrix['pending'] > 0 && $noteCount > 0) {
                $message = 'Masih ada '.$matrix['pending'].' poin belum ditinjau atau ditunda serta '.$noteCount.' catatan PDF belum dikirim. Konfirmasi eksplisit diperlukan untuk menyetujui.';
            } elseif ($noteCount > 0) {
                $message = 'Masih ada '.$noteCount.' catatan PDF belum dikirim. Konfirmasi eksplisit diperlukan untuk menyetujui tanpa menjadikannya permintaan revisi.';
            } else {
                $message = 'Masih ada '.$matrix['pending'].' poin belum ditinjau atau ditunda. Konfirmasi eksplisit diperlukan untuk menyetujui tanpa menandai poin tersebut diterima.';
            }
        }

        return $this->outcome(self::RESULT_CONFIRMATION, $entry, 409,
            $message,
            [
                'confirmation_required' => true,
                'pending_count' => $matrix['pending'],
                'pending_point_ids' => $matrix['pending_points'],
                'blocking_count' => $matrix['blocked'],
                'note_request_count' => $noteCount,
            ]
        );
    }

    private function outcome(string $result, LogbookEntry $entry, int $status, string $message, array $extra = []): array
    {
        $fresh = ($extra['entry'] ?? null) instanceof LogbookEntry ? $extra['entry'] : $entry->fresh();
        unset($extra['entry']);

        return array_merge([
            'result' => $result,
            'http_status' => $status,
            'message' => $message,
            'entry' => $fresh,
            'payload' => array_merge([
                'ok' => $result === self::RESULT_OK,
                'entry_id' => $fresh->id,
                'status' => $fresh->status,
                'review_cycle' => $this->rounds->cycle($fresh),
                'review_state_version' => (int) ($fresh->review_state_version ?? 1),
                'review_token' => $this->rounds->token($fresh),
                'review_state' => [
                    'status' => $fresh->status,
                    'reviewed_at' => $fresh->reviewed_at?->toIso8601String(),
                    'submitted_at' => $fresh->submitted_at?->toIso8601String(),
                    'content_version' => (int) ($fresh->content_version ?? 1),
                    'file_version' => (int) ($fresh->file_version ?? 1),
                ],
            ], $extra),
        ], ['extra' => $extra]);
    }

    private function conflictOutcome(LogbookEntry $routeEntry, string $message): array
    {
        $entry = $routeEntry->fresh() ?? $routeEntry;

        return $this->outcome(self::RESULT_CONFLICT, $entry, 409, $message);
    }

    private function afterApproved(LogbookEntry $entry, User $actor, array $options): void
    {
        $message = $options['event_message'] ?? 'Entri Anda telah disetujui'.($actor->name ? ' oleh '.$actor->name : ' oleh dosen').'.';
        $this->bestEffort(fn () => EntryStatusChanged::dispatch($entry, $message));
        $entry->notifyParties(
            'Entri '.($entry->jenis === 'revisi' ? 'revisi' : 'logbook sesi '.$entry->sesi_ke).' telah disetujui.',
            route('logbook.show', $entry),
            'Entri Disetujui',
        );
        if ($owner = $entry->mahasiswaTa?->mahasiswa) {
            app(AchievementService::class)->evaluateForUser($owner);
        }
    }

    private function resolveCommentsOnApproval(LogbookEntry $logbook): void
    {
        $entries = collect([$logbook, $logbook->parentEntry])->filter();

        foreach ($entries as $entry) {
            $entry->comments()
                ->where('resolution_status', '!=', PdfComment::STATUS_RESOLVED)
                ->get()
                ->each(function (PdfComment $comment) {
                    $comment->setResolutionStatus(PdfComment::STATUS_RESOLVED);
                    $comment->timestamps = false;
                    $comment->save();
                });
        }
    }

    private function deleteOwnDraft(LogbookEntry $entry, User $actor): void
    {
        $cycle = $this->rounds->cycle($entry);
        $draft = ReviewDraft::where('logbook_entry_id', $entry->id)
            ->where('user_id', $actor->id)
            ->where('cycle', $cycle)
            ->first();
        if (! $draft) {
            return;
        }
        $variant = ReviewDraftVersion::where('logbook_entry_id', $entry->id)
            ->where('user_id', $actor->id)
            ->where('cycle', $cycle)
            ->lockForUpdate()
            ->first();
        $newVersion = max((int) ($variant?->version ?? 0), (int) $draft->version) + 1;
        if ($variant) {
            $variant->update(['version' => $newVersion]);
        } else {
            ReviewDraftVersion::create([
                'logbook_entry_id' => $entry->id,
                'user_id' => $actor->id,
                'cycle' => $cycle,
                'version' => $newVersion,
            ]);
        }
        $draft->delete();
    }

    /** @var array<int,int> Entri yang balasan per barisnya terbit pada keputusan berjalan. */
    private array $publishedRowEntryIds = [];

    private function publishThreadDrafts(LogbookEntry $entry): void
    {
        $this->publishedRowEntryIds = app(PdfCommentPublicationService::class)->publishThread($entry);
    }

    private function refreshStoredNotes(): void
    {
        $entryIds = $this->publishedRowEntryIds;
        $this->publishedRowEntryIds = [];
        app(PdfCommentPublicationService::class)->regenerateStoredNotes($entryIds);
    }

    private function bestEffort(callable $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
