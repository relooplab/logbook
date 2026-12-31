<?php

namespace App\Services\Logbook;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewAssessment;
use App\Models\LogbookReviewDecision;
use App\Models\LogbookReviewPoint;
use App\Models\LogbookReviewRequest;
use App\Models\PdfComment;
use App\Models\User;
use App\Support\Logbook\ReviewThreadPresenter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * G1b domain: poin review stabil lintas versi, permintaan dosen per putaran,
 * jawaban/bukti per versi, penilaian internal per reviewer, keputusan akhir.
 * Semua jalur rute memakai layanan ini (bukan hook yang hanya didaftarkan tes).
 */
class ReviewRoundService
{
    public const COVERAGE_REQUIRED_MESSAGE = 'Setiap permintaan perbaikan wajib dijawab dengan satu bukti beranotasi sah di PDF versi baru.';

    public const BINDING_INVALID_MESSAGE = 'Permintaan atau poin yang ditunjuk tidak sah untuk entri, putaran, atau program ini.';

    public const POINT_INVALID_MESSAGE = 'Poin review tidak sah untuk entri, putaran, atau program ini.';

    public function __construct(private LogbookEvidenceService $evidence)
    {
    }

    public function token(LogbookEntry $entry): string
    {
        return substr(hash('sha256', implode('|', [
            'g1b', (int) $entry->id, (string) $entry->status,
            (int) ($entry->review_cycle ?? 1),
            (int) ($entry->review_state_version ?? 1),
            (int) ($entry->content_version ?? 1),
            (int) ($entry->file_version ?? 1),
            (int) ($entry->submitted_at?->timestamp ?? 0),
            (int) ($entry->reviewed_at?->timestamp ?? 0),
        ])), 0, 40);
    }

    public function cycle(LogbookEntry $entry): int
    {
        return max(1, (int) ($entry->review_cycle ?? 1));
    }

    /** Apakah entri/putaran ini memakai state review terstruktur G1b. */
    public function hasStructuredState(LogbookEntry $entry): bool
    {
        if (LogbookReviewRequest::where('logbook_entry_id', $entry->id)->exists()
            || LogbookReviewAssessment::where('logbook_entry_id', $entry->id)->exists()
            || LogbookReviewDecision::where('logbook_entry_id', $entry->id)->exists()) {
            return true;
        }
        if (LogbookReviewPoint::where('mahasiswa_ta_id', $entry->mahasiswa_ta_id)
            ->where('origin_entry_id', $entry->id)->exists()) {
            return true;
        }
        $source = $this->obligationEntry($entry);
        if ($source) {
            $cycle = $this->obligationCycle($entry, $source);
            if (LogbookReviewRequest::where('logbook_entry_id', $source->id)->where('cycle', $cycle)->exists()
                || LogbookReviewAssessment::where('logbook_entry_id', $source->id)->where('cycle', $cycle)->exists()) {
                return true;
            }
        }

        return false;
    }

    public function programIsActive(?LogbookEntry $entry): bool
    {
        $status = $entry?->mahasiswaTa?->status_ta;

        return in_array($status, ['aktif', 'pending_approval'], true);
    }

    /** @return array<int,int> id entri pada satu rantai/thread (induk, entri ini, turunan). */
    public function threadEntryIds(LogbookEntry $entry): array
    {
        $entry = $entry->fresh() ?? $entry;
        $ids = [(int) $entry->id];

        $cursor = $entry;
        $guard = 0;
        while ($cursor?->parent_entry_id && $guard < 25) {
            $parent = LogbookEntry::find($cursor->parent_entry_id);
            if (! $parent || (int) $parent->mahasiswa_ta_id !== (int) $entry->mahasiswa_ta_id) {
                break;
            }
            $ids[] = (int) $parent->id;
            $cursor = $parent;
            $guard++;
        }

        $rootId = (int) end($ids);
        $all = LogbookEntry::where('mahasiswa_ta_id', $entry->mahasiswa_ta_id)
            ->get(['id', 'parent_entry_id', 'mahasiswa_ta_id']);
        $byId = $all->keyBy('id');
        foreach ($all as $candidate) {
            $walk = $candidate;
            $g = 0;
            while ($walk?->parent_entry_id && $g < 25) {
                if ((int) $walk->parent_entry_id === $rootId) {
                    $ids[] = (int) $candidate->id;
                    break;
                }
                $walk = $byId->get($walk->parent_entry_id);
                $g++;
            }
        }

        return array_values(array_unique($ids));
    }

    /** Entri sumber kewajiban jawaban untuk entri ini (induk untuk revisi). */
    public function obligationEntry(LogbookEntry $entry): ?LogbookEntry
    {
        if ($entry->jenis !== LogbookEntry::JENIS_REVISI || ! $entry->parent_entry_id) {
            return null;
        }

        $parent = $entry->parentEntry ?? LogbookEntry::find($entry->parent_entry_id);
        if (! $parent || (int) $parent->mahasiswa_ta_id !== (int) $entry->mahasiswa_ta_id) {
            return null;
        }

        return $parent;
    }

    /** Siklus putaran terbit yang menjadi dasar kewajiban entri revisi. */
    public function obligationCycle(LogbookEntry $entry, LogbookEntry $source): int
    {
        if ($entry->jenis === LogbookEntry::JENIS_REVISI && $entry->review_source_cycle !== null) {
            return max(1, (int) $entry->review_source_cycle);
        }

        return $this->cycle($source);
    }

    /** @return Collection<int, LogbookReviewRequest> permintaan aktif putaran berjalan induk. */
    public function obligationsFor(LogbookEntry $entry): Collection
    {
        $source = $this->obligationEntry($entry);
        if (! $source) {
            return collect();
        }

        return LogbookReviewRequest::where('logbook_entry_id', $source->id)
            ->where('cycle', $this->obligationCycle($entry, $source))
            ->where('kind', LogbookReviewRequest::KIND_PERBAIKAN)
            ->where('status', LogbookReviewRequest::STATUS_ACTIVE)
            ->orderBy('id')
            ->get();
    }

    /** Semua permintaan (perbaikan + informatif) untuk sumber putaran berjalan. */
    public function sourceRequests(LogbookEntry $entry): Collection
    {
        $source = $this->obligationEntry($entry);
        if (! $source) {
            return collect();
        }

        return LogbookReviewRequest::where('logbook_entry_id', $source->id)
            ->where('cycle', $this->obligationCycle($entry, $source))
            ->orderBy('id')
            ->get();
    }

    /**
     * Satu predikat permintaan lama: revisi yang sumbernya punya feedback_dosen
     * tidak kosong tetapi belum punya permintaan terstruktur (sourceRequests kosong).
     */
    public function hasLegacyRequest(LogbookEntry $entry): bool
    {
        $source = $this->obligationEntry($entry);
        if (! $source) {
            return false;
        }
        if (trim((string) ($source->feedback_dosen ?? '')) === '') {
            return false;
        }

        return $this->sourceRequests($entry)->isEmpty();
    }

    public function pointInThread(LogbookReviewPoint $point, LogbookEntry $entry): bool
    {
        if ((int) $point->mahasiswa_ta_id !== (int) $entry->mahasiswa_ta_id) {
            return false;
        }
        $ids = $this->threadEntryIds($entry);
        if ($point->origin_entry_id && in_array((int) $point->origin_entry_id, $ids, true)) {
            return true;
        }
        if (LogbookReviewRequest::where('point_id', $point->id)->whereIn('logbook_entry_id', $ids)->exists()) {
            return true;
        }
        if (LogbookReviewAssessment::where('point_id', $point->id)->whereIn('logbook_entry_id', $ids)->exists()) {
            return true;
        }

        return false;
    }

    public function isSourceCommentValidForEntry(PdfComment $comment, LogbookEntry $entry): bool
    {
        $author = $comment->user;
        if (! $author || ! $author->isDosen()) {
            return false;
        }
        if ((int) $comment->logbook_entry_id !== (int) $entry->id
            || $comment->file_type !== PdfComment::FILE_TYPE_DRAFT) {
            return false;
        }
        $current = $this->evidence->currentFileVersion($entry);
        if ($comment->file_version === null) {
            return $current <= 1;
        }

        return (int) $comment->file_version === $current;
    }

    /**
     * Anotasi mahasiswa sah untuk entri dan dirujuk baris jawaban/catatan
     * bebas (teks tidak kosong, tanpa review_request_id/point_id).
     */
    public function isStudentSourceCommentValidForEntry(PdfComment $comment, LogbookEntry $entry): bool
    {
        $memberIds = $this->evidence->memberIds($entry);
        if (! $this->evidence->isStudentAnnotationValid($comment, $entry, $memberIds)) {
            return false;
        }

        $commentId = (int) $comment->id;
        foreach (($entry->riwayat_perbaikan ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $annotationId = (int) ($row['anotasi_comment_id'] ?? 0);
            if ($annotationId > 0) {
                if ($annotationId !== $commentId) {
                    continue;
                }
            } else {
                $legacyId = (int) ($row['komentar_comment_id'] ?? 0);
                if ($legacyId <= 0 || $legacyId !== $commentId) {
                    continue;
                }
                if ($comment->user?->isDosen() ?? false) {
                    continue;
                }
            }
            if (trim((string) ($row['perbaikan'] ?? '')) === '') {
                continue;
            }
            if (! empty($row['review_request_id']) || ! empty($row['point_id'])) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * Anotasi sah pada baris bebas sesuai urutan riwayat_perbaikan.
     *
     * @return array<int,PdfComment>
     */
    private function eligibleStudentCommentsInRowOrder(LogbookEntry $entry): array
    {
        $memberIds = $this->evidence->memberIds($entry);
        $rows = array_values(array_filter($entry->riwayat_perbaikan ?? [], 'is_array'));
        $candidateIds = [];
        foreach ($rows as $row) {
            $commentId = (int) ($row['anotasi_comment_id'] ?? 0);
            if ($commentId <= 0) {
                $commentId = (int) ($row['komentar_comment_id'] ?? 0);
            }
            if ($commentId > 0) {
                $candidateIds[$commentId] = true;
            }
        }
        $loaded = $candidateIds === []
            ? collect()
            : PdfComment::with('user')->whereIn('id', array_keys($candidateIds))->get()->keyBy('id');

        $comments = [];
        foreach ($rows as $row) {
            $commentId = (int) ($row['anotasi_comment_id'] ?? 0);
            $legacy = false;
            if ($commentId <= 0) {
                $commentId = (int) ($row['komentar_comment_id'] ?? 0);
                $legacy = true;
            }
            if ($commentId <= 0 || isset($comments[$commentId])) {
                continue;
            }
            if (trim((string) ($row['perbaikan'] ?? '')) === '') {
                continue;
            }
            if (! empty($row['review_request_id']) || ! empty($row['point_id'])) {
                continue;
            }
            $comment = $loaded->get($commentId);
            if (! $comment) {
                continue;
            }
            if ($legacy && ($comment->user?->isDosen() ?? false)) {
                continue;
            }
            if (! $this->evidence->isStudentAnnotationValid($comment, $entry, $memberIds)) {
                continue;
            }
            $comments[$commentId] = $comment;
        }

        return array_values($comments);
    }

    /**
     * @return array{comment:PdfComment,point:?LogbookReviewPoint}
     */
    private function resolveStudentSourceAnchor(LogbookEntry $entry, PdfComment $sourceComment): array
    {
        if ($this->hasLegacyRequest($entry)) {
            $eligible = $this->eligibleStudentCommentsInRowOrder($entry);
            $ids = array_map(fn (PdfComment $comment) => (int) $comment->id, $eligible);
            $existingBySource = $ids === []
                ? collect()
                : LogbookReviewPoint::where('mahasiswa_ta_id', $entry->mahasiswa_ta_id)
                    ->whereIn('source_comment_id', $ids)
                    ->orderBy('id')
                    ->get()
                    ->keyBy(fn (LogbookReviewPoint $point) => (int) $point->source_comment_id);
            foreach ($eligible as $comment) {
                $existing = $existingBySource->get((int) $comment->id);
                if ($existing) {
                    if (! $this->pointInThread($existing, $entry)) {
                        throw ValidationException::withMessages(['source_comment_id' => self::POINT_INVALID_MESSAGE]);
                    }

                    return ['comment' => $comment, 'point' => $existing];
                }
            }
            if ($eligible === []) {
                throw ValidationException::withMessages(['source_comment_id' => LogbookEntry::INVALID_SOURCE_MESSAGE]);
            }

            return ['comment' => $eligible[0], 'point' => null];
        }

        $existing = LogbookReviewPoint::where('mahasiswa_ta_id', $entry->mahasiswa_ta_id)
            ->where('source_comment_id', $sourceComment->id)
            ->first();
        if ($existing) {
            if (! $this->pointInThread($existing, $entry)) {
                throw ValidationException::withMessages(['source_comment_id' => self::POINT_INVALID_MESSAGE]);
            }

            return ['comment' => $sourceComment, 'point' => $existing];
        }

        return ['comment' => $sourceComment, 'point' => null];
    }

    /**
     * Validasi & normalisasi binding baris jawaban (draft maupun submit).
     *
     * @param  array<int,array>  $rows
     * @return array<int,array>
     */
    public function validateRowBindings(LogbookEntry $entry, array $rows): array
    {
        $source = $this->obligationEntry($entry);
        $sourceRequests = collect();
        if ($source) {
            $sourceRequests = LogbookReviewRequest::where('logbook_entry_id', $source->id)
                ->where('cycle', $this->cycle($source))
                ->whereIn('kind', [LogbookReviewRequest::KIND_PERBAIKAN, LogbookReviewRequest::KIND_INFORMATIF])
                ->get()
                ->keyBy('id');
        }

        $seenRequests = [];
        $seenPoints = [];
        foreach ($rows as $i => $row) {
            if (! is_array($row)) {
                continue;
            }
            $requestId = isset($row['review_request_id']) && $row['review_request_id'] !== null && $row['review_request_id'] !== ''
                ? (int) $row['review_request_id'] : null;
            $pointId = isset($row['point_id']) && $row['point_id'] !== null && $row['point_id'] !== ''
                ? (int) $row['point_id'] : null;

            if ($requestId !== null && $requestId <= 0) {
                $this->failBinding();
            }
            if ($pointId !== null && $pointId <= 0) {
                $this->failBinding();
            }

            if ($requestId !== null) {
                $request = $sourceRequests->get($requestId);
                if (! $request || ! $source) {
                    $this->failBinding();
                }
                // Bind program, entri induk, jenis, penulis & putaran.
                if ((int) $request->mahasiswa_ta_id !== (int) $entry->mahasiswa_ta_id
                    || (int) $request->logbook_entry_id !== (int) $source->id
                    || (int) $request->cycle !== $this->obligationCycle($entry, $source)
                    || $request->jenis !== $source->jenis) {
                    $this->failBinding();
                }
                if ($request->isPerbaikan() ? $request->status !== LogbookReviewRequest::STATUS_ACTIVE : $request->status !== LogbookReviewRequest::STATUS_INFORMATIONAL) {
                    $this->failBinding();
                }
                if ($pointId !== null && (int) $request->point_id !== $pointId) {
                    $this->failBinding();
                }
                // Jika baris menyebut komentar sumber, harus pasangan aktif
                // milik request ini (bukan sekadar thread/teks yang mirip).
                if (array_key_exists('komentar_comment_id', $row) && $row['komentar_comment_id'] !== null && $row['komentar_comment_id'] !== '') {
                    if ((int) $row['komentar_comment_id'] !== (int) ($request->source_comment_id ?? 0)) {
                        $this->failBinding();
                    }
                }
                $pointId = (int) $request->point_id;
                $row['point_id'] = $pointId;
                if (isset($seenRequests[$requestId])) {
                    $this->failBinding();
                }
                $seenRequests[$requestId] = true;
            }

            if ($pointId !== null) {
                $point = LogbookReviewPoint::find($pointId);
                if (! $point || ! $this->pointInThread($point, $entry)) {
                    $this->failBinding();
                }
                if ($requestId === null && $source
                    && ! $sourceRequests->contains(fn ($r) => (int) $r->point_id === $pointId)) {
                    $this->failBinding();
                }
                if ($requestId !== null && isset($seenPoints[$pointId])) {
                    $this->failBinding();
                }
                if (isset($seenPoints[$pointId])) {
                    $this->failBinding();
                }
                $seenPoints[$pointId] = true;
                $row['point_id'] = $pointId;
            }

            $rows[$i] = $row;
        }

        return array_values($rows);
    }

    /**
     * Cek kelengkapan jawaban revisi: setiap permintaan perbaikan aktif pada
     * induk/putaran berjalan wajib punya tepat satu baris bertanda
     * review_request_id dengan bukti anotasi sah pada entri versi baru.
     *
     * @param  array<int,array>  $rows
     */
    public function assertCoverage(LogbookEntry $entry, array $rows): void
    {
        $obligations = $this->obligationsFor($entry);
        if ($obligations->isEmpty()) {
            return; // legacy / pesan umum: aturan lama tetap berlaku
        }

        $rows = array_values(array_filter($rows, 'is_array'));
        $answered = [];
        foreach ($rows as $row) {
            $rid = (int) ($row['review_request_id'] ?? 0);
            $pid = (int) ($row['point_id'] ?? 0);
            if ($rid <= 0) {
                continue;
            }
            if (isset($answered[$rid])) {
                $this->failCoverage();
            }
            $answered[$rid] = $row;
            $annId = (int) ($row['anotasi_comment_id'] ?? 0);
            if ($annId <= 0) {
                $this->failCoverage();
            }
        }

        foreach ($obligations as $request) {
            if (! isset($answered[(int) $request->id])) {
                $this->failCoverage();
            }
            $row = $answered[(int) $request->id];
            if ((int) ($row['point_id'] ?? 0) !== (int) $request->point_id) {
                $this->failCoverage();
            }
        }
    }

    private function failBinding(): never
    {
        throw ValidationException::withMessages(['riwayat_perbaikan' => self::BINDING_INVALID_MESSAGE]);
    }

    private function failCoverage(): never
    {
        throw ValidationException::withMessages(['riwayat_perbaikan' => self::COVERAGE_REQUIRED_MESSAGE]);
    }

    // ------------------------------------------------------------ otomatis

    /**
     * Satu-satunya penentu catatan PDF reviewer yang otomatis menjadi
     * permintaan perbaikan pada entri + putaran berjalan. Dipakai bersama
     * oleh penerbitan (requestRevisi) dan proyeksi (note_requests).
     *
     * @return Collection<int, PdfComment>
     */
    public function autoRequestComments(LogbookEntry $entry, User $reviewer): Collection
    {
        $cycle = $this->cycle($entry);
        $comments = PdfComment::with('user')
            ->where('logbook_entry_id', $entry->id)
            ->where('user_id', $reviewer->id)
            ->where('file_type', PdfComment::FILE_TYPE_DRAFT)
            ->orderBy('id')
            ->get();

        $commentIds = $comments->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($commentIds === []) {
            return collect();
        }

        $points = LogbookReviewPoint::whereIn('source_comment_id', $commentIds)
            ->get(['id', 'source_comment_id']);
        $pointSource = [];
        foreach ($points as $point) {
            $pointSource[(int) $point->id] = (int) $point->source_comment_id;
        }

        $blocked = [];
        $assessments = LogbookReviewAssessment::where('logbook_entry_id', $entry->id)
            ->where('cycle', $cycle)
            ->where('reviewer_id', $reviewer->id)
            ->get(['source_comment_id', 'point_id']);
        foreach ($assessments as $assessment) {
            if ($assessment->source_comment_id) {
                $blocked[(int) $assessment->source_comment_id] = true;
            }
            if ($assessment->point_id && isset($pointSource[(int) $assessment->point_id])) {
                $blocked[$pointSource[(int) $assessment->point_id]] = true;
            }
        }

        $published = LogbookReviewRequest::where('logbook_entry_id', $entry->id)
            ->get(['source_comment_id', 'point_id']);
        foreach ($published as $request) {
            if ($request->source_comment_id) {
                $blocked[(int) $request->source_comment_id] = true;
            }
            if ($request->point_id && isset($pointSource[(int) $request->point_id])) {
                $blocked[$pointSource[(int) $request->point_id]] = true;
            }
        }

        return $comments->filter(function (PdfComment $comment) use ($entry, $blocked) {
            $id = (int) $comment->id;
            if (isset($blocked[$id])) {
                return false;
            }
            if (! $this->isSourceCommentValidForEntry($comment, $entry)) {
                return false;
            }
            if ($comment->isResolved()) {
                return false;
            }

            return trim((string) $comment->comment) !== '';
        })->values();
    }

    private function pointForSourceComment(LogbookEntry $entry, PdfComment $sourceComment, User $reviewer): LogbookReviewPoint
    {
        $point = LogbookReviewPoint::where('mahasiswa_ta_id', $entry->mahasiswa_ta_id)
            ->where('source_comment_id', $sourceComment->id)
            ->first();
        if (! $point) {
            $point = LogbookReviewPoint::create([
                'mahasiswa_ta_id' => $entry->mahasiswa_ta_id,
                'origin_entry_id' => $entry->id,
                'source_comment_id' => $sourceComment->id,
                'created_by' => $reviewer->id,
            ]);
        } elseif (! $this->pointInThread($point, $entry)) {
            throw ValidationException::withMessages(['source_comment_id' => self::POINT_INVALID_MESSAGE]);
        }

        return $point;
    }

    /**
     * Catatan PDF yang lolos penentu dijadikan penilaian perlu_perbaikan
     * (tanpa catatan) agar ikut diterbitkan lewat jalur penilaian yang ada.
     */
    public function createAutomaticAssessments(LogbookEntry $entry, User $reviewer, int $cycle): int
    {
        $created = 0;
        foreach ($this->autoRequestComments($entry, $reviewer) as $comment) {
            $point = $this->pointForSourceComment($entry, $comment, $reviewer);
            LogbookReviewAssessment::firstOrCreate(
                [
                    'logbook_entry_id' => $entry->id,
                    'cycle' => $cycle,
                    'point_id' => $point->id,
                    'reviewer_id' => $reviewer->id,
                ],
                [
                    'review_request_id' => null,
                    'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
                    'note' => null,
                    'source_comment_id' => $comment->id,
                ]
            );
            $created++;
        }

        return $created;
    }

    public function hasActiveRevisionRequest(LogbookEntry $entry, int $cycle): bool
    {
        return LogbookReviewRequest::where('logbook_entry_id', $entry->id)
            ->where('cycle', $cycle)
            ->where('kind', LogbookReviewRequest::KIND_PERBAIKAN)
            ->where('status', LogbookReviewRequest::STATUS_ACTIVE)
            ->exists();
    }

    /**
     * Bila belum ada permintaan perbaikan aktif pada entri + putaran itu,
     * pesan umum dosen menjadi satu poin tanpa sumber dan satu permintaan.
     */
    public function publishGeneralRevisionRequest(LogbookEntry $entry, User $reviewer, string $feedback, int $cycle): ?LogbookReviewRequest
    {
        if ($this->hasActiveRevisionRequest($entry, $cycle)) {
            return null;
        }

        $point = LogbookReviewPoint::create([
            'mahasiswa_ta_id' => $entry->mahasiswa_ta_id,
            'origin_entry_id' => $entry->id,
            'source_comment_id' => null,
            'created_by' => $reviewer->id,
        ]);

        $request = LogbookReviewRequest::create([
            'point_id' => $point->id,
            'mahasiswa_ta_id' => $entry->mahasiswa_ta_id,
            'logbook_entry_id' => $entry->id,
            'parent_entry_id' => $entry->parent_entry_id,
            'jenis' => $entry->jenis,
            'author_id' => $reviewer->id,
            'author_name' => $reviewer->name,
            'source_comment_id' => null,
            'source_entry_id' => $entry->id,
            'source_author_name' => null,
            'source_file_version' => $this->evidence->currentFileVersion($entry),
            'source_file_path' => $entry->lampiran_path,
            'round' => (int) ($entry->revision_round ?? 0),
            'cycle' => $cycle,
            'kind' => LogbookReviewRequest::KIND_PERBAIKAN,
            'status' => LogbookReviewRequest::STATUS_ACTIVE,
            'text_snapshot' => $feedback,
            'instruction' => null,
            'page_number' => null,
            'location' => null,
            'published_at' => now(),
        ]);

        $entry->review_state_version = ((int) ($entry->review_state_version ?? 1)) + 1;
        $entry->save();

        return $request->fresh();
    }

    // ------------------------------------------------------------ assessment

    /**
     * Simpan penilaian internal per reviewer per poin (bukan keputusan akhir,
     * tidak menerbitkan tugas, tidak mengirim notifikasi).
     *
     * @return array assessment payload untuk reviewer sendiri
     */
    public function saveAssessment(LogbookEntry $entry, User $reviewer, array $data): array
    {
        $decision = $data['decision'];
        $note = isset($data['note']) && is_string($data['note']) ? trim($data['note']) : null;
        $note = $note === '' ? null : $note;
        if (in_array($decision, [LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN, LogbookReviewAssessment::DECISION_CATATAN], true) && $note === null) {
            throw ValidationException::withMessages(['note' => 'Tuliskan catatan/instruksi untuk keputusan ini.']);
        }
        if ($note !== null && mb_strlen($note) > 2000) {
            throw ValidationException::withMessages(['note' => 'Catatan maksimal 2000 karakter.']);
        }

        $sourceComment = null;
        $studentSource = false;
        if (! empty($data['source_comment_id'])) {
            $sourceComment = PdfComment::with('user')->find((int) $data['source_comment_id']);
            if (! $sourceComment) {
                throw ValidationException::withMessages(['source_comment_id' => LogbookEntry::INVALID_SOURCE_MESSAGE]);
            }
            if ($this->isSourceCommentValidForEntry($sourceComment, $entry)) {
                $studentSource = false;
            } elseif ($this->isStudentSourceCommentValidForEntry($sourceComment, $entry)) {
                $studentSource = true;
            } else {
                throw ValidationException::withMessages(['source_comment_id' => LogbookEntry::INVALID_SOURCE_MESSAGE]);
            }
        }

        $request = null;
        if (! empty($data['review_request_id'])) {
            $request = LogbookReviewRequest::find((int) $data['review_request_id']);
            if (! $request || ! $this->requestInThread($request, $entry)) {
                throw ValidationException::withMessages(['review_request_id' => self::POINT_INVALID_MESSAGE]);
            }
        }

        $point = null;
        if (! empty($data['point_id'])) {
            $point = LogbookReviewPoint::find((int) $data['point_id']);
            if (! $point || ! $this->pointInThread($point, $entry)) {
                throw ValidationException::withMessages(['point_id' => self::POINT_INVALID_MESSAGE]);
            }
        }

        if ($studentSource) {
            $anchor = $this->resolveStudentSourceAnchor($entry, $sourceComment);
            $anchorPoint = $anchor['point'];
            if ($point && (! $anchorPoint || (int) $point->id !== (int) $anchorPoint->id)) {
                throw ValidationException::withMessages(['point_id' => self::POINT_INVALID_MESSAGE]);
            }
            if ($request && (! $anchorPoint || (int) $request->point_id !== (int) $anchorPoint->id)) {
                throw ValidationException::withMessages(['review_request_id' => self::POINT_INVALID_MESSAGE]);
            }
            if (! $anchorPoint) {
                $anchorPoint = $this->pointForSourceComment($entry, $anchor['comment'], $reviewer);
            }
            $point = $anchorPoint;
        } else {
            if ($request) {
                if ($point && (int) $point->id !== (int) $request->point_id) {
                    throw ValidationException::withMessages(['review_request_id' => self::POINT_INVALID_MESSAGE]);
                }
                $point = $request->point;
            }

            if (! $point && $sourceComment) {
                $point = $this->pointForSourceComment($entry, $sourceComment, $reviewer);
            }
        }

        if (! $point) {
            throw ValidationException::withMessages(['point_id' => 'Pilih poin atau anotasi dosen sumber.']);
        }

        if ($sourceComment && ! $studentSource && (int) $point->mahasiswa_ta_id !== (int) $entry->mahasiswa_ta_id) {
            throw ValidationException::withMessages(['source_comment_id' => self::POINT_INVALID_MESSAGE]);
        }

        $assessment = LogbookReviewAssessment::updateOrCreate(
            [
                'logbook_entry_id' => $entry->id,
                'cycle' => $this->cycle($entry),
                'point_id' => $point->id,
                'reviewer_id' => $reviewer->id,
            ],
            [
                'review_request_id' => $request?->id,
                'decision' => $decision,
                'note' => $note,
                'source_comment_id' => $studentSource ? null : $sourceComment?->id,
            ]
        );

        $entry->review_state_version = ((int) ($entry->review_state_version ?? 1)) + 1;
        $entry->save();

        return $this->assessmentPayload($assessment->fresh(), true);
    }

    private function requestInThread(LogbookReviewRequest $request, LogbookEntry $entry): bool
    {
        if ((int) $request->mahasiswa_ta_id !== (int) $entry->mahasiswa_ta_id) {
            return false;
        }
        $ids = $this->threadEntryIds($entry);
        if (! in_array((int) $request->logbook_entry_id, $ids, true)) {
            return false;
        }

        return $this->pointInThread($request->point, $entry);
    }

    public function assessmentPayload(LogbookReviewAssessment $assessment, bool $own): array
    {
        $payload = [
            'id' => $assessment->id,
            'entry_id' => $assessment->logbook_entry_id,
            'point_id' => $assessment->point_id,
            'review_request_id' => $assessment->review_request_id,
            'cycle' => $assessment->cycle,
            'decision' => $assessment->decision,
            'source_comment_id' => $assessment->source_comment_id,
            'saved_at' => $assessment->updated_at?->toIso8601String(),
        ];
        if ($own) {
            $payload['note'] = $assessment->note;
            $payload['reviewer_id'] = $assessment->reviewer_id;
        }

        return $payload;
    }

    /** Titik review terstruktur pada entri+putaran (dipakai matriks persetujuan). */
    public function reviewPointIds(LogbookEntry $entry): array
    {
        $cycle = $this->cycle($entry);
        $ids = [];

        foreach (LogbookReviewAssessment::where('logbook_entry_id', $entry->id)->where('cycle', $cycle)->pluck('point_id') as $id) {
            $ids[(int) $id] = true;
        }
        foreach ($entry->riwayat_perbaikan ?? [] as $row) {
            if (is_array($row) && ! empty($row['point_id'])) {
                $ids[(int) $row['point_id']] = true;
            }
        }
        foreach (LogbookReviewRequest::where('logbook_entry_id', $entry->id)->where('cycle', $cycle)->where('kind', LogbookReviewRequest::KIND_PERBAIKAN)->where('status', LogbookReviewRequest::STATUS_ACTIVE)->pluck('point_id') as $id) {
            $ids[(int) $id] = true;
        }

        return array_values(array_map('intval', array_keys($ids)));
    }

    /**
     * Matriks persetujuan per poin pada entri+putaran aktif. Tidak membuka
     * teks penilaian pribadi reviewer lain — hanya status agregat.
     *
     * @return array{points:int,accepted:int,pending:int,blocked:int,accepted_points:array<int,int>,pending_points:array<int,int>,blocking_points:array<int,int>}
     */
    public function approvalMatrix(LogbookEntry $entry): array
    {
        $cycle = $this->cycle($entry);
        $pointIds = $this->reviewPointIds($entry);
        $assessments = LogbookReviewAssessment::where('logbook_entry_id', $entry->id)
            ->where('cycle', $cycle)
            ->whereIn('point_id', $pointIds ?: [0])
            ->get();

        $blocked = [];
        $accepted = [];
        $pending = [];
        foreach ($pointIds as $pointId) {
            $forPoint = $assessments->where('point_id', $pointId);
            if ($forPoint->contains('decision', LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN)) {
                $blocked[] = $pointId;
            } elseif ($forPoint->contains('decision', LogbookReviewAssessment::DECISION_TERIMA)) {
                $accepted[] = $pointId;
            } else {
                $pending[] = $pointId;
            }
        }

        return [
            'points' => count($pointIds),
            'accepted' => count($accepted),
            'pending' => count($pending),
            'blocked' => count($blocked),
            'accepted_points' => $accepted,
            'pending_points' => $pending,
            'blocking_points' => $blocked,
        ];
    }

    // ------------------------------------------------------------ publish

    /**
     * Terbitkan permintaan dari penilaian reviewer yang mengambil keputusan
     * (hanya miliknya; bukan draf reviewer lain, bukan seluruh komentar).
     * Dipanggil di dalam transaksi keputusan setelah status terkunci.
     *
     * @return array<int,LogbookReviewRequest>
     */
    public function publishFromAssessments(LogbookEntry $entry, User $reviewer, int $cycle): array
    {
        $assessments = LogbookReviewAssessment::with(['point.sourceComment.user', 'sourceComment.user'])
            ->where('logbook_entry_id', $entry->id)
            ->where('cycle', $cycle)
            ->where('reviewer_id', $reviewer->id)
            ->whereIn('decision', [
                LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
                LogbookReviewAssessment::DECISION_CATATAN,
            ])
            ->orderBy('point_id')
            ->get();

        $published = [];
        foreach ($assessments as $assessment) {
            $point = $assessment->point;
            if (! $point || (int) $point->mahasiswa_ta_id !== (int) $entry->mahasiswa_ta_id
                || ! $this->pointInThread($point, $entry)) {
                throw ValidationException::withMessages(['point_id' => self::POINT_INVALID_MESSAGE]);
            }

            $kind = $assessment->decision === LogbookReviewAssessment::DECISION_CATATAN
                ? LogbookReviewRequest::KIND_INFORMATIF : LogbookReviewRequest::KIND_PERBAIKAN;
            $existing = LogbookReviewRequest::where('point_id', $point->id)
                ->where('logbook_entry_id', $entry->id)
                ->where('cycle', $cycle)
                ->first();
            if ($existing) {
                $published[] = $existing;
                continue;
            }

            $sourceComment = $assessment->sourceComment;
            $sourceValid = $sourceComment && $this->isSourceCommentValidForEntry($sourceComment, $entry);
            if ($sourceValid && (int) $sourceComment->logbook_entry_id !== (int) $entry->id) {
                $sourceValid = false;
            }

            $studentAnchor = $point->source_comment_id ? $point->sourceComment : null;
            $studentAnchorValid = $studentAnchor
                && $this->evidence->isStudentAnnotationValid($studentAnchor, $entry, $this->evidence->memberIds($entry));

            $previous = LogbookReviewRequest::where('point_id', $point->id)
                ->whereIn('logbook_entry_id', $this->threadEntryIds($entry))
                ->orderByDesc('id')
                ->first();

            $page = null;
            $location = null;
            $sourceEntryId = (int) $entry->id;
            $sourceCommentId = null;
            $sourceFileVersion = $this->evidence->currentFileVersion($entry);
            $sourceFilePath = $entry->lampiran_path;
            $sourceAuthorName = null;
            $text = null;
            $instruction = $assessment->note;

            if ($sourceValid) {
                $sourceDoc = LogbookEntry::find((int) $sourceComment->logbook_entry_id) ?? $entry;
                $sourceEntryId = (int) $sourceComment->logbook_entry_id;
                $sourceCommentId = (int) $sourceComment->id;
                $text = (string) $sourceComment->comment;
                $page = $sourceComment->page_number !== null ? (int) $sourceComment->page_number : null;
                $sourceFileVersion = $this->evidence->currentFileVersion($sourceDoc);
                $sourceFilePath = $sourceDoc->lampiran_path;
                $sourceAuthorName = $sourceComment->user?->name;
                if ($sourceComment->pos_x !== null && $sourceComment->pos_y !== null && $sourceComment->x2 !== null && $sourceComment->y2 !== null) {
                    $location = [
                        'x1' => (float) $sourceComment->pos_x,
                        'y1' => (float) $sourceComment->pos_y,
                        'x2' => (float) $sourceComment->x2,
                        'y2' => (float) $sourceComment->y2,
                    ];
                }
            } elseif ($previous) {
                // Lanjutan poin: salin snapshot sumber asli, jangan pakai
                // berkas/halaman entri penerbit yang baru.
                $sourceEntryId = $previous->source_entry_id ? (int) $previous->source_entry_id : (int) $previous->logbook_entry_id;
                $sourceCommentId = $previous->source_comment_id ? (int) $previous->source_comment_id : null;
                $page = $previous->page_number;
                $location = $previous->location;
                $sourceFileVersion = (int) ($previous->source_file_version ?: 1);
                $sourceFilePath = $previous->source_file_path;
                $sourceAuthorName = $previous->source_author_name;
                $text = $previous->text_snapshot;
            } elseif ($studentAnchorValid) {
                $isLegacy = $this->hasLegacyRequest($entry);
                $page = $studentAnchor->page_number !== null ? (int) $studentAnchor->page_number : null;
                if ($studentAnchor->pos_x !== null && $studentAnchor->pos_y !== null
                    && $studentAnchor->x2 !== null && $studentAnchor->y2 !== null) {
                    $location = [
                        'x1' => (float) $studentAnchor->pos_x,
                        'y1' => (float) $studentAnchor->pos_y,
                        'x2' => (float) $studentAnchor->x2,
                        'y2' => (float) $studentAnchor->y2,
                    ];
                }
                $sourceEntryId = (int) $entry->id;
                $sourceCommentId = null;
                $sourceFileVersion = $this->evidence->currentFileVersion($entry);
                $sourceFilePath = $entry->lampiran_path;
                $sourceAuthorName = $reviewer->name;
                if ($isLegacy) {
                    $source = $this->obligationEntry($entry);
                    $text = trim((string) ($source?->feedback_dosen ?? ''));
                    $instruction = $assessment->note;
                } else {
                    $text = (string) ($assessment->note ?? '');
                    $instruction = null;
                }
            }

            if ($text === null || trim($text) === '') {
                $text = (string) ($assessment->note ?? '');
            }
            if (trim((string) $text) === '') {
                $text = 'Perlu perbaikan.';
            }

            $request = LogbookReviewRequest::create([
                'point_id' => $point->id,
                'mahasiswa_ta_id' => $entry->mahasiswa_ta_id,
                'logbook_entry_id' => $entry->id,
                'parent_entry_id' => $entry->parent_entry_id,
                'jenis' => $entry->jenis,
                'author_id' => $reviewer->id,
                'author_name' => $reviewer->name,
                'source_comment_id' => $sourceCommentId,
                'source_entry_id' => $sourceEntryId,
                'source_author_name' => $sourceAuthorName,
                'source_file_version' => $sourceFileVersion,
                'source_file_path' => $sourceFilePath,
                'round' => (int) ($entry->revision_round ?? 0),
                'cycle' => $cycle,
                'kind' => $kind,
                'status' => $kind === LogbookReviewRequest::KIND_PERBAIKAN
                    ? LogbookReviewRequest::STATUS_ACTIVE : LogbookReviewRequest::STATUS_INFORMATIONAL,
                'text_snapshot' => $text,
                'instruction' => $instruction,
                'page_number' => $page,
                'location' => $location,
                'published_at' => now(),
            ]);

            $published[] = $request->fresh();
        }

        if ($published !== []) {
            $entry->review_state_version = ((int) ($entry->review_state_version ?? 1)) + 1;
            $entry->save();
        }

        return $published;
    }

    /**
     * Status tautan sumber yang benar: komentar dosen pada entri/versi sumber
     * yang masih sama. Tidak pernah menautkan berkas/versi lain.
     *
     * @return array{source_entry_id:int,source_author_name:?string,source_file_version:int,source_file_available:bool,source_link_valid:bool}
     */
    private function requestSourceInfo(LogbookReviewRequest $request): array
    {
        $sourceEntryId = $request->source_entry_id ? (int) $request->source_entry_id : (int) $request->logbook_entry_id;
        $sourceVersion = (int) ($request->source_file_version ?: 1);
        $sourceEntry = LogbookEntry::find($sourceEntryId);
        $sourceComment = $request->source_comment_id ? PdfComment::with('user')->find((int) $request->source_comment_id) : null;
        $sourceAuthorName = $request->source_author_name ?: $sourceComment?->user?->name;

        $linkValid = false;
        if ($sourceEntry && $sourceComment && $sourceComment->user) {
            $commentVersion = $sourceComment->file_version === null ? 1 : (int) $sourceComment->file_version;
            $linkValid = (int) $sourceComment->logbook_entry_id === $sourceEntryId
                && $sourceComment->file_type === PdfComment::FILE_TYPE_DRAFT
                && $sourceComment->user->isDosen()
                && $commentVersion === $sourceVersion
                && $sourceVersion === $this->evidence->currentFileVersion($sourceEntry);
        }
        if (! $linkValid && ! $request->source_comment_id && $sourceEntry && $request->point_id) {
            $anchorId = LogbookReviewPoint::whereKey((int) $request->point_id)->value('source_comment_id');
            $anchor = $anchorId ? PdfComment::find((int) $anchorId) : null;
            if ($anchor) {
                $anchorVersion = $anchor->file_version === null ? 1 : (int) $anchor->file_version;
                $linkValid = (int) $anchor->logbook_entry_id === $sourceEntryId
                    && $anchor->file_type === PdfComment::FILE_TYPE_DRAFT
                    && in_array((int) $anchor->user_id, $this->evidence->memberIds($sourceEntry), true)
                    && $anchorVersion === $sourceVersion
                    && $sourceVersion === $this->evidence->currentFileVersion($sourceEntry);
            }
        }

        return [
            'source_entry_id' => $sourceEntryId,
            'source_author_name' => $sourceAuthorName,
            'source_file_version' => $sourceVersion,
            'source_file_available' => $linkValid && $sourceEntry !== null && filled($sourceEntry->lampiran_path),
            'source_link_valid' => $linkValid,
        ];
    }

    // ------------------------------------------------------------ projection

    /**
     * Proyeksi domain untuk kedua peran. Informasi privat (catatan penilaian
     * reviewer lain, draf keputusan) tidak pernah diserialisasi.
     */
    public function projection(LogbookEntry $entry, User $viewer, ?string $filter = null): array
    {
        $entry = $entry->fresh() ?? $entry;
        $this->evidence->memberIds($entry); // pastikan relasi siap
        $entry->loadMissing('mahasiswaTa.mahasiswa', 'parentEntry');

        $policy = app(\App\Policies\LogbookEntryPolicy::class);
        $isDosen = $viewer->isDosen();
        $isReviewer = $isDosen && $policy->isReviewer($viewer, $entry);
        $isMember = in_array((int) $viewer->id, $this->evidence->memberIds($entry), true);

        $threadIds = $this->threadEntryIds($entry);
        // Periksa izin tiap entri sebelum serialisasi (termasuk riwayat).
        $entries = LogbookEntry::whereIn('id', $threadIds)->orderBy('id')->get()->keyBy('id')
            ->filter(fn (LogbookEntry $e) => $policy->view($viewer, $e));
        $visibleIds = array_values(array_map('intval', array_keys($entries->all())));
        if (! in_array((int) $entry->id, $visibleIds, true)) {
            $entries->put($entry->id, $entry);
            $visibleIds[] = (int) $entry->id;
        }
        $cycle = $this->cycle($entry);
        $sourceEntry = $this->obligationEntry($entry);
        $sourceEntry?->loadMissing('dosen');
        $sourceRequests = $sourceEntry && in_array((int) $sourceEntry->id, $visibleIds, true)
            ? LogbookReviewRequest::where('logbook_entry_id', $sourceEntry->id)
                ->where('cycle', $this->obligationCycle($entry, $sourceEntry))->orderBy('id')->get()
            : collect();
        $obligations = $sourceEntry ? $sourceRequests->filter(fn ($r) => $r->isActiveObligation())->values() : collect();

        $points = LogbookReviewPoint::where('mahasiswa_ta_id', $entry->mahasiswa_ta_id)
            ->where(function ($q) use ($visibleIds) {
                $q->whereIn('origin_entry_id', $visibleIds)
                    ->orWhereHas('requests', fn ($r) => $r->whereIn('logbook_entry_id', $visibleIds))
                    ->orWhereHas('assessments', fn ($a) => $a->whereIn('logbook_entry_id', $visibleIds));
            })
            ->orderBy('id')
            ->get();

        $requestsByPoint = LogbookReviewRequest::with(['author', 'sourceComment'])
            ->whereIn('point_id', $points->pluck('id')->all() ?: [0])
            ->whereIn('logbook_entry_id', $visibleIds)
            ->orderBy('id')->get()->groupBy('point_id');

        $revisionDecisions = LogbookReviewDecision::with('reviewer')
            ->whereIn('logbook_entry_id', $visibleIds)
            ->where('decision', LogbookReviewDecision::DECISION_REVISI)
            ->orderBy('id')
            ->get(['id', 'logbook_entry_id', 'reviewer_id', 'cycle', 'feedback_snapshot']);
        $decisionFeedbacks = $revisionDecisions
            ->mapWithKeys(fn ($decision) => [
                (int) $decision->logbook_entry_id.':'.(int) $decision->cycle => $decision->feedback_snapshot,
            ]);

        // Penilaian internal terkait poin pada seluruh thread (untuk histori
        // verifikasi per poin); matriks persetujuan tetap hanya putaran aktif.
        $threadAssessments = LogbookReviewAssessment::whereIn('logbook_entry_id', array_keys($entries->all()))
            ->whereIn('point_id', $points->pluck('id')->all() ?: [0])
            ->orderBy('id')
            ->get();
        $assessmentsByPoint = $threadAssessments->groupBy('point_id');
        $currentAssessmentsByPoint = $threadAssessments
            ->where('logbook_entry_id', $entry->id)
            ->where('cycle', $cycle)
            ->groupBy('point_id');

        $rowsByEntry = [];
        foreach ($entries as $eid => $e) {
            $rowsByEntry[$eid] = array_values(array_filter($e->riwayat_perbaikan ?? [], 'is_array'));
        }

        $memberIdsByEntry = [];
        foreach ($entries as $eid => $e) {
            $memberIdsByEntry[(int) $eid] = $this->evidence->memberIds($e);
        }
        if ($sourceEntry && ! isset($memberIdsByEntry[(int) $sourceEntry->id])) {
            $memberIdsByEntry[(int) $sourceEntry->id] = $this->evidence->memberIds($sourceEntry);
        }
        $commentIds = [];
        foreach ($points as $point) {
            if ($point->source_comment_id) {
                $commentIds[] = (int) $point->source_comment_id;
            }
        }
        foreach ($rowsByEntry as $rows) {
            foreach ($rows as $row) {
                foreach (['anotasi_comment_id', 'komentar_comment_id'] as $key) {
                    if (isset($row[$key]) && (int) $row[$key] > 0) {
                        $commentIds[] = (int) $row[$key];
                    }
                }
            }
        }
        $comments = $commentIds === []
            ? collect()
            : PdfComment::with('user')->whereIn('id', array_values(array_unique($commentIds)))->get()->keyBy('id');
        $publication = app(PdfCommentPublicationService::class);
        $comments = $comments->filter(fn (PdfComment $comment) => $publication->canSeeComment($comment, $viewer));

        // Normalkan salinan lokal baris kartu format lama (komentar_comment_id
        // yang menunjuk anotasi mahasiswa sah) tanpa mengubah data tersimpan.
        foreach ($entries as $eid => $e) {
            if (! $e instanceof LogbookEntry) {
                continue;
            }
            foreach ($rowsByEntry[$eid] ?? [] as $index => $row) {
                if ($row['anotasi_comment_id'] ?? 0) {
                    continue;
                }
                $commentId = (int) ($row['komentar_comment_id'] ?? 0);
                if ($commentId <= 0) {
                    continue;
                }
                $this->evidence->publicRow($row, $e, $comments->get($commentId), true, $viewer);
                $rowsByEntry[$eid][$index] = $row;
            }
        }

        $requestsByEntry = [];
        foreach ($requestsByPoint as $pointRequests) {
            foreach ($pointRequests as $requestRow) {
                $requestsByEntry[(int) $requestRow->logbook_entry_id][] = $requestRow;
            }
        }
        $legacyOriginEntryIds = [];
        foreach ($entries as $eid => $e) {
            if (! $e instanceof LogbookEntry || $e->jenis !== LogbookEntry::JENIS_REVISI || ! $e->parent_entry_id) {
                continue;
            }
            $parent = $entries->get((int) $e->parent_entry_id);
            if (! $parent instanceof LogbookEntry
                || (int) $parent->mahasiswa_ta_id !== (int) $e->mahasiswa_ta_id
                || trim((string) ($parent->feedback_dosen ?? '')) === '') {
                continue;
            }
            $sourceCycle = $e->review_source_cycle !== null
                ? max(1, (int) $e->review_source_cycle)
                : $this->cycle($parent);
            $hasStructuredRequest = false;
            foreach ($requestsByEntry[(int) $parent->id] ?? [] as $parentRequest) {
                if ((int) $parentRequest->cycle === $sourceCycle) {
                    $hasStructuredRequest = true;
                    break;
                }
            }
            if (! $hasStructuredRequest) {
                $legacyOriginEntryIds[(int) $e->id] = true;
            }
        }

        $pointAnchors = [];
        $pointsBySource = [];
        foreach ($points as $point) {
            $anchor = $point->source_comment_id ? $comments->get((int) $point->source_comment_id) : null;
            $isStudentAnchor = false;
            if ($anchor) {
                $anchorEntry = $entries->get((int) $anchor->logbook_entry_id)
                    ?? (($sourceEntry && (int) $sourceEntry->id === (int) $anchor->logbook_entry_id) ? $sourceEntry : null);
                if ($anchorEntry) {
                    $isStudentAnchor = $anchor->file_type === PdfComment::FILE_TYPE_DRAFT
                        && in_array((int) $anchor->user_id, $memberIdsByEntry[(int) $anchorEntry->id] ?? [], true);
                } else {
                    $isStudentAnchor = $anchor->file_type === PdfComment::FILE_TYPE_DRAFT
                        && $anchor->user !== null && ! $anchor->user->isDosen();
                }
            }
            $pointAnchors[(int) $point->id] = [
                'comment' => $anchor,
                'is_student' => $isStudentAnchor,
                'is_legacy' => $isStudentAnchor && isset($legacyOriginEntryIds[(int) $point->origin_entry_id]),
            ];
            if ($point->source_comment_id) {
                $pointsBySource[(int) $point->source_comment_id] = $point;
            }
        }

        $pointPayloads = [];
        $legacyPayloads = [];
        $coveredRequestIds = [];
        $validResponseRequestIds = [];
        $claimCounts = ['Sudah' => 0, 'Sebagian' => 0, 'Belum' => 0];
        $requestPayloadsById = [];
        $studentAnchorNoteMeta = [];

        foreach ($points as $point) {
            $requests = $requestsByPoint->get($point->id, collect());
            $anchorInfo = $pointAnchors[(int) $point->id] ?? ['comment' => null, 'is_student' => false, 'is_legacy' => false];
            $isStudentAnchor = (bool) $anchorInfo['is_student'];
            $hasRequests = $requests->isNotEmpty();
            if ($isStudentAnchor && ! $hasRequests) {
                $studentAnchorNoteMeta[(int) $point->source_comment_id] = [
                    'point' => $point,
                    'current_assessments' => $currentAssessmentsByPoint->get($point->id, collect()),
                ];

                continue;
            }
            if (! $isReviewer && ! $hasRequests) {
                continue;
            }
            $requestIds = $requests->pluck('id')->map(fn ($id) => (int) $id)->all();
            $requiredRequests = $obligations->where('point_id', $point->id)->values();

            $requestPayloads = [];
            foreach ($requests as $request) {
                $text = $request->text_snapshot;
                $sourceInfo = $this->requestSourceInfo($request);
                $decisionKey = (int) $request->logbook_entry_id.':'.(int) $request->cycle;
                $isGeneral = empty($request->source_comment_id)
                    && empty($point->source_comment_id)
                    && $decisionFeedbacks->has($decisionKey)
                    && (string) ($decisionFeedbacks->get($decisionKey) ?? '') === (string) $text;
                $requestPayload = [
                    'id' => (int) $request->id,
                    'point_id' => (int) $request->point_id,
                    'entry_id' => (int) $request->logbook_entry_id,
                    'parent_entry_id' => $request->parent_entry_id ? (int) $request->parent_entry_id : null,
                    'program_id' => (int) $request->mahasiswa_ta_id,
                    'jenis' => $request->jenis,
                    'author_id' => $request->author_id ? (int) $request->author_id : null,
                    'author_name' => $request->author_name ?: $request->author?->name,
                    'source_comment_id' => $request->source_comment_id ? (int) $request->source_comment_id : null,
                    'source_entry_id' => $sourceInfo['source_entry_id'],
                    'source_author_name' => $sourceInfo['source_author_name'],
                    'source_file_version' => $sourceInfo['source_file_version'],
                    'source_file_available' => $sourceInfo['source_file_available'],
                    'source_link_valid' => $sourceInfo['source_link_valid'],
                    'round' => (int) $request->round,
                    'cycle' => (int) $request->cycle,
                    'kind' => $request->kind,
                    'status' => $request->status,
                    'text' => $text,
                    'instruction' => $request->instruction,
                    'page_number' => $request->page_number,
                    'location' => $sourceInfo['source_link_valid'] ? $request->location : null,
                    'location_available' => $sourceInfo['source_link_valid'] && ($request->page_number !== null || $request->location !== null),
                    'published_at' => $request->published_at?->toIso8601String(),
                    'required' => $request->isActiveObligation() && $request->logbook_entry_id === ($sourceEntry?->id) && $request->cycle === ($sourceEntry ? $this->obligationCycle($entry, $sourceEntry) : 0),
                    'is_current_round' => $sourceEntry ? ((int) $request->logbook_entry_id === (int) $sourceEntry->id && (int) $request->cycle === $this->obligationCycle($entry, $sourceEntry)) : false,
                    'is_general' => $isGeneral,
                ];
                $requestPayloads[] = $requestPayload;
                $requestPayloadsById[(int) $request->id] = $requestPayload;
            }

            $responsePayloads = [];
            foreach ($entries as $eid => $e) {
                foreach ($rowsByEntry[$eid] as $row) {
                    $rowPoint = isset($row['point_id']) ? (int) $row['point_id'] : 0;
                    $rowRequest = isset($row['review_request_id']) ? (int) $row['review_request_id'] : 0;
                    if ($rowPoint !== (int) $point->id && ! in_array($rowRequest, $requestIds, true)) {
                        continue;
                    }
                    $ann = $this->commentForRow($row, $comments);
                    $public = $this->evidence->publicRow($row, $e, $ann, true, $viewer);
                    $annValid = $public['tautan_valid'] ?? false;
                    $locationAvailable = $annValid && $ann && $ann->page_number !== null;
                    $location = $locationAvailable ? [
                        'page' => (int) $ann->page_number,
                        'x1' => $ann->pos_x !== null ? (float) $ann->pos_x : null,
                        'y1' => $ann->pos_y !== null ? (float) $ann->pos_y : null,
                        'x2' => $ann->x2 !== null ? (float) $ann->x2 : null,
                        'y2' => $ann->y2 !== null ? (float) $ann->y2 : null,
                    ] : null;
                    $valid = $annValid && trim((string) ($row['perbaikan'] ?? '')) !== '';
                    $responsePayloads[] = array_merge($public, [
                        'entry_id' => (int) $e->id,
                        'entry_jenis' => $e->jenis,
                        'entry_status' => $e->status,
                        'revision_round' => (int) ($e->revision_round ?? 0),
                        'cycle' => $this->cycle($e),
                        'content_version' => (int) ($e->content_version ?? 1),
                        'file_version' => (int) ($e->file_version ?? 1),
                        'submitted' => $e->submitted_at !== null,
                        'is_current_entry' => (int) $e->id === (int) $entry->id,
                        'review_request_id' => $rowRequest > 0 ? $rowRequest : null,
                        'point_id' => $rowPoint > 0 ? $rowPoint : null,
                        'reason' => (string) ($row['perbaikan'] ?? ''),
                        'valid' => $valid,
                        'evidence_available' => $ann !== null && $annValid,
                        'annotation_id' => $ann && $annValid ? (int) $ann->id : null,
                        'location' => $location,
                        'location_available' => $locationAvailable,
                    ]);

                    if ((int) $e->id === (int) $entry->id && in_array($rowRequest, $obligations->pluck('id')->map(fn ($v) => (int) $v)->all(), true)) {
                        $key = (string) (LogbookEntry::perbaikanStatus($row) ?? '');
                        if (isset($claimCounts[$key])) {
                            $claimCounts[$key]++;
                        }
                        if ($valid && ! isset($coveredRequestIds[$rowRequest])) {
                            $coveredRequestIds[$rowRequest] = true;
                            $validResponseRequestIds[$rowRequest] = true;
                        }
                    }
                }
            }

            // Satu aturan per entri + siklus + poin. Blokir menang atas
            // Terima lintas reviewer; penilaian putaran/entri lain tidak
            // dibawa sebagai status aktif. Penerimaan lama tetap terbaca
            // sebagai histori bila poin hanya diteruskan.
            $verification = 'pending';
            $pointAssessments = $assessmentsByPoint->get($point->id, collect());
            $currentPointAssessments = $currentAssessmentsByPoint->get($point->id, collect());
            if ($currentPointAssessments->contains('decision', LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN)) {
                $verification = 'blocked';
            } elseif ($currentPointAssessments->contains('decision', LogbookReviewAssessment::DECISION_TERIMA)) {
                $verification = 'accepted';
            } elseif ($currentPointAssessments->isEmpty()
                && $pointAssessments->contains(fn ($a) => $a->decision === LogbookReviewAssessment::DECISION_TERIMA
                    && ((int) $a->logbook_entry_id !== (int) $entry->id || (int) $a->cycle !== $cycle))) {
                $verification = 'accepted';
            }
            // Penilaian internal yang belum diterbitkan privat untuk non-reviewer.
            if (! $isReviewer) {
                $verification = 'pending';
            }

            $latestRequest = $requests->last();
            $originComment = $point->source_comment_id ? $comments->get((int) $point->source_comment_id) : null;
            $text = $latestRequest?->text_snapshot ?? $originComment?->comment;
            $page = $latestRequest?->page_number ?? $originComment?->page_number;
            $location = $latestRequest?->location;
            if ($location === null && $originComment && $originComment->pos_x !== null && $originComment->pos_y !== null
                && $originComment->x2 !== null && $originComment->y2 !== null) {
                $location = [
                    'x1' => (float) $originComment->pos_x, 'y1' => (float) $originComment->pos_y,
                    'x2' => (float) $originComment->x2, 'y2' => (float) $originComment->y2,
                ];
            }

            $requiredIds = $requiredRequests->pluck('id')->map(fn ($v) => (int) $v)->all();
            $answeredCount = count(array_filter($requiredIds, fn ($id) => isset($validResponseRequestIds[$id])));

            $payload = [
                'legacy' => false,
                'point_id' => (int) $point->id,
                'origin_entry_id' => $point->origin_entry_id ? (int) $point->origin_entry_id : null,
                'source_comment_id' => $isStudentAnchor
                    ? null
                    : ($point->source_comment_id ? (int) $point->source_comment_id : null),
                'origin' => 'dosen',
                'text' => $text,
                'page_number' => $page,
                'location' => $location,
                'location_available' => $page !== null || $location !== null,
                'requests' => $requestPayloads,
                'responses' => $responsePayloads,
                'verification' => $verification,
                'required_count' => count($requiredIds),
                'answered_count' => $answeredCount,
            ];
            if ($isReviewer) {
                $own = $pointAssessments
                    ->where('logbook_entry_id', $entry->id)
                    ->where('cycle', $cycle)
                    ->where('reviewer_id', $viewer->id)
                    ->sortByDesc('id')->first();
                if ($own) {
                    $payload['own_assessment'] = $this->assessmentPayload($own, true);
                }
            }
            $pointPayloads[] = $payload;
        }

        // Baris tanpa point_id: catatan modern beranotasi tetap punya tautan
        // sah; teks legacy tanpa anotasi sah tidak diberi lokasi palsu.
        $notePayloads = [];
        foreach ($entries as $eid => $e) {
            foreach ($rowsByEntry[$eid] as $row) {
                if (! empty($row['point_id']) || ! empty($row['review_request_id'])) {
                    continue;
                }
                $ann = $this->commentForRow($row, $comments);
                $public = $this->evidence->publicRow($row, $e, $ann, true, $viewer);
                $annValid = $public['tautan_valid'] ?? false;
                $locationAvailable = $annValid && $ann && $ann->page_number !== null;
                $location = $locationAvailable ? [
                    'page' => (int) $ann->page_number,
                    'x1' => $ann->pos_x !== null ? (float) $ann->pos_x : null,
                    'y1' => $ann->pos_y !== null ? (float) $ann->pos_y : null,
                    'x2' => $ann->x2 !== null ? (float) $ann->x2 : null,
                    'y2' => $ann->y2 !== null ? (float) $ann->y2 : null,
                ] : null;
                $rowText = (string) (($row['perbaikan'] ?? '') !== ''
                    ? $row['perbaikan']
                    : ($public['komentar_dosen'] ?? ''));
                $response = array_merge($public, [
                    'entry_id' => (int) $e->id,
                    'entry_jenis' => $e->jenis,
                    'entry_status' => $e->status,
                    'revision_round' => (int) ($e->revision_round ?? 0),
                    'cycle' => $this->cycle($e),
                    'content_version' => (int) ($e->content_version ?? 1),
                    'file_version' => (int) ($e->file_version ?? 1),
                    'submitted' => $e->submitted_at !== null,
                    'is_current_entry' => (int) $e->id === (int) $entry->id,
                    'review_request_id' => null,
                    'point_id' => null,
                    'reason' => (string) ($row['perbaikan'] ?? ''),
                    'valid' => $annValid && trim((string) ($row['perbaikan'] ?? '')) !== '',
                    'evidence_available' => $ann !== null && $annValid,
                    'annotation_id' => $ann && $annValid ? (int) $ann->id : null,
                    'location' => $location,
                    'location_available' => $locationAvailable,
                ]);

                if ($annValid) {
                    $noteItem = [
                        // Kontrak lama: baris tanpa point_id tetap item legacy,
                        // tetapi catatan modern beranotasi sah punya tautan/lokasi.
                        'legacy' => true,
                        'point_id' => null,
                        'origin_entry_id' => (int) $e->id,
                        'source_comment_id' => null,
                        'origin' => 'catatan',
                        'text' => $rowText,
                        'page_number' => $ann->page_number !== null ? (int) $ann->page_number : null,
                        'location' => $location,
                        'location_available' => $locationAvailable,
                        'requests' => [],
                        'responses' => [$response],
                        'verification' => 'pending',
                        'required_count' => 0,
                        'answered_count' => 0,
                    ];

                    $anchorMeta = $isReviewer ? ($studentAnchorNoteMeta[(int) $ann->id] ?? null) : null;
                    if ($anchorMeta !== null && $anchorMeta['current_assessments']->isNotEmpty()) {
                        $currentForPoint = $anchorMeta['current_assessments'];
                        $verification = 'pending';
                        if ($currentForPoint->contains('decision', LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN)) {
                            $verification = 'blocked';
                        } elseif ($currentForPoint->contains('decision', LogbookReviewAssessment::DECISION_TERIMA)) {
                            $verification = 'accepted';
                        }
                        $noteItem['legacy'] = false;
                        $noteItem['point_id'] = (int) $anchorMeta['point']->id;
                        $noteItem['verification'] = $verification;
                        $own = $currentForPoint
                            ->where('reviewer_id', $viewer->id)
                            ->sortByDesc('id')->first();
                        if ($own) {
                            $noteItem['own_assessment'] = $this->assessmentPayload($own, true);
                        }
                    }
                    $notePayloads[] = $noteItem;

                    continue;
                }

                $legacyPayloads[] = [
                    'legacy' => true,
                    'point_id' => null,
                    'origin_entry_id' => (int) $e->id,
                    'source_comment_id' => null,
                    'origin' => 'legacy',
                    'text' => $rowText,
                    'page_number' => null,
                    'location' => null,
                    'location_available' => false,
                    'requests' => [],
                    'responses' => [array_merge($response, [
                        'valid' => false,
                        'evidence_available' => false,
                        'annotation_id' => null,
                        'location' => null,
                        'location_available' => false,
                    ])],
                    'verification' => 'pending',
                    'required_count' => 0,
                    'answered_count' => 0,
                ];
            }
        }

        $allPoints = array_merge($pointPayloads, $notePayloads, $legacyPayloads);

        $filter = $filter !== null && $filter !== '' ? $filter : null;
        $filteredPoints = $allPoints;
        if (is_string($filter) && $filter !== '') {
            $filteredPoints = array_values(array_filter($allPoints, function ($p) use ($filter) {
                return match ($filter) {
                    'required', 'unanswered', 'active' => ($p['required_count'] ?? 0) > ($p['answered_count'] ?? 0),
                    'answered', 'done' => ($p['required_count'] ?? 0) > 0 && ($p['answered_count'] ?? 0) >= ($p['required_count'] ?? 0),
                    'blocked', 'perlu_perbaikan' => ($p['verification'] ?? '') === 'blocked' && $p['legacy'] === false,
                    'accepted', 'terima' => ($p['verification'] ?? '') === 'accepted' && $p['legacy'] === false,
                    'pending', 'tinjau' => ($p['verification'] ?? '') === 'pending' && $p['legacy'] === false,
                    'legacy' => $p['legacy'] === true,
                    default => true,
                };
            }));
        }

        $matrix = $this->approvalMatrix($entry);
        $isRevision = $sourceEntry !== null;
        $legacyRequest = $isRevision && $this->hasLegacyRequest($entry);
        $required = $isRevision ? $obligations->count() : 0;
        $answered = $isRevision ? count(array_filter(
            $obligations->pluck('id')->map(fn ($v) => (int) $v)->all(),
            fn ($id) => isset($validResponseRequestIds[$id])
        )) : 0;
        if ($legacyRequest) {
            $required = 1;
            $answered = $this->entryHasValidResponseRow($entry, $rowsByEntry[(int) $entry->id] ?? [], $comments, $viewer) ? 1 : 0;
            $claimCounts = ['Sudah' => 0, 'Sebagian' => 0, 'Belum' => 0];
            foreach ($rowsByEntry[(int) $entry->id] ?? [] as $row) {
                if (! LogbookEntry::isPerbaikanRowComplete($row)) {
                    continue;
                }
                $key = (string) (LogbookEntry::perbaikanStatus($row) ?? '');
                if (isset($claimCounts[$key])) {
                    $claimCounts[$key]++;
                }
            }
        }

        $summary = [
            'mode' => $isRevision ? 'revision' : 'logbook',
            'required' => $required,
            'answered' => $answered,
            'legacy_request' => $legacyRequest,
            'claims' => $claimCounts,
            'claims_sudah' => $claimCounts['Sudah'],
            'claims_sebagian' => $claimCounts['Sebagian'],
            'claims_belum' => $claimCounts['Belum'],
            'verified_accepted' => $isReviewer ? $matrix['accepted'] : 0,
            'notes_count' => count($rowsByEntry[(int) $entry->id] ?? []),
        ];

        $documents = [];
        foreach ([$entry, $entry->parentEntry] as $doc) {
            if (! $doc || ! $entries->has($doc->id)) {
                continue;
            }
            $doc->refresh();
            $documents[] = [
                'entry_id' => (int) $doc->id,
                'jenis' => $doc->jenis,
                'status' => $doc->status,
                'revision_round' => (int) ($doc->revision_round ?? 0),
                'file_version' => (int) ($doc->file_version ?? 1),
                'content_version' => (int) ($doc->content_version ?? 1),
                'has_file' => filled($doc->lampiran_path),
                'file_name' => $doc->lampiran_original_name ?: ('dokumen-' . $doc->id . '.pdf'),
                'pdf_url' => route('logbook.pdf', ['logbook' => $doc->id, 'v' => (int) ($doc->file_version ?? 1)]),
                'viewer_url' => route('logbook.pdf-viewer', ['logbook' => $doc->id, 'v' => (int) ($doc->file_version ?? 1)]),
                'comments_url' => route('logbook.pdf.comments', ['logbook' => $doc->id, 'file_version' => (int) ($doc->file_version ?? 1)]),
            ];
        }

        $payload = [
            'ok' => true,
            'role' => $isReviewer ? 'dosen' : ($isMember ? 'mahasiswa' : 'viewer'),
            'entry' => [
                'id' => (int) $entry->id,
                'jenis' => $entry->jenis,
                'status' => $entry->status,
                'revision_round' => (int) ($entry->revision_round ?? 0),
                'review_cycle' => $cycle,
                'review_state_version' => (int) ($entry->review_state_version ?? 1),
                'review_token' => $this->token($entry),
                'content_version' => (int) ($entry->content_version ?? 1),
                'file_version' => (int) ($entry->file_version ?? 1),
                'parent_entry_id' => $entry->parent_entry_id && in_array((int) $entry->parent_entry_id, $visibleIds, true)
                    ? (int) $entry->parent_entry_id
                    : null,
                'program_id' => (int) $entry->mahasiswa_ta_id,
            ],
            'summary' => $summary,
            'documents' => $documents,
            'points' => $filteredPoints,
            'all_points_count' => count($allPoints),
            'filter' => $filter,
        ];

        if ($isReviewer) {
            $noteRequests = [];
            $requestCount = 0;
            if ($entry->status === LogbookEntry::STATUS_SUBMITTED) {
                $noteRequests = $this->autoRequestComments($entry, $viewer)->map(fn (PdfComment $comment) => [
                    'comment_id' => (int) $comment->id,
                    'page_number' => $comment->page_number !== null ? (int) $comment->page_number : null,
                    'text' => (string) $comment->comment,
                ])->values()->all();
                $requestCount = LogbookReviewAssessment::where('logbook_entry_id', $entry->id)
                    ->where('cycle', $cycle)
                    ->where('reviewer_id', $viewer->id)
                    ->where('decision', LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN)
                    ->count() + count($noteRequests);
            }

            $legacyInfo = ['author_id' => null, 'author_name' => null];
            $legacyThreadVisible = $legacyRequest && $sourceEntry
                && in_array((int) $sourceEntry->id, $visibleIds, true);
            if ($legacyThreadVisible && $sourceEntry) {
                $decision = $revisionDecisions
                    ->where('logbook_entry_id', $sourceEntry->id)
                    ->sortByDesc('id')->first();
                if ($decision && $decision->reviewer_id) {
                    $legacyInfo['author_id'] = (int) $decision->reviewer_id;
                    $legacyInfo['author_name'] = $decision->reviewer?->name;
                }
                if (! $legacyInfo['author_name']) {
                    $dosen = $sourceEntry->dosen;
                    if (! $legacyInfo['author_id']) {
                        $legacyInfo['author_id'] = $sourceEntry->dosen_id
                            ? (int) $sourceEntry->dosen_id
                            : ($dosen?->id ? (int) $dosen->id : null);
                    }
                    $legacyInfo['author_name'] = $dosen?->name ?: $sourceEntry->reviewDosen()?->name;
                }
            }
            $threadData = app(ReviewThreadPresenter::class)->build([
                'entry' => $entry,
                'viewer' => $viewer,
                'viewer_id' => (int) $viewer->id,
                'cycle' => $cycle,
                'source_entry' => $sourceEntry,
                'source_requests' => $sourceRequests,
                'request_payloads' => $requestPayloadsById,
                'requests_by_point' => $requestsByPoint,
                'points_by_id' => $points->keyBy('id'),
                'points_by_source_comment' => $pointsBySource,
                'point_anchors' => $pointAnchors,
                'entries' => $entries,
                'rows_by_entry' => $rowsByEntry,
                'comments' => $comments,
                'member_ids_by_entry' => $memberIdsByEntry,
                'current_assessments_by_point' => $currentAssessmentsByPoint,
                'legacy_request' => $legacyThreadVisible,
                'has_legacy_request' => $legacyRequest,
                'legacy_info' => $legacyInfo,
                'owner_name' => $entry->mahasiswaTa?->mahasiswa?->name ?? '',
            ]);

            $payload['review'] = [
                'points' => $matrix['points'],
                'accepted' => $matrix['accepted'],
                'pending' => $matrix['pending'],
                'blocked' => $matrix['blocked'],
                'blocking_point_ids' => $matrix['blocking_points'],
                'pending_point_ids' => $matrix['pending_points'],
                'accepted_point_ids' => $matrix['accepted_points'],
                'can_approve' => $matrix['blocked'] === 0 && $matrix['pending'] === 0,
                'requires_confirmation' => $matrix['blocked'] === 0
                    && ($matrix['pending'] > 0 || count($noteRequests) > 0),
                'approval_blocked' => $matrix['blocked'] > 0,
                'note_requests' => $noteRequests,
                'request_count' => $requestCount,
                'threads' => $threadData['threads'],
                'thread_counts' => $threadData['thread_counts'],
            ];
        }

        return $payload;
    }

    private function commentForRow(array $row, Collection $comments): ?PdfComment
    {
        $commentId = (int) ($row['anotasi_comment_id'] ?? 0);
        if ($commentId <= 0) {
            $commentId = (int) ($row['komentar_comment_id'] ?? 0);
        }

        return $commentId > 0 ? $comments->get($commentId) : null;
    }

    /** Minimal satu baris entri ini punya tautan anotasi sah + teks tidak kosong. */
    private function entryHasValidResponseRow(LogbookEntry $entry, array $rows, Collection $comments, ?User $viewer = null): bool
    {
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            if (trim((string) ($row['perbaikan'] ?? '')) === '') {
                continue;
            }
            $ann = $this->commentForRow($row, $comments);
            $public = $this->evidence->publicRow($row, $entry, $ann, true, $viewer);
            if ($public['tautan_valid'] ?? false) {
                return true;
            }
        }

        return false;
    }
}
