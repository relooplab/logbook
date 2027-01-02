<?php

namespace App\Support\Logbook;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewRequest;
use App\Models\PdfComment;
use App\Models\User;
use App\Policies\LogbookEntryPolicy;
use App\Services\Logbook\LogbookEvidenceService;
use App\Services\Logbook\PdfCommentPublicationService;

/**
 * Aturan presentasi kartu Jawaban (partial review/notes):
 * - klasifikasi baris modern mahasiswa vs kartu lama berdasarkan isi baris,
 *   bukan sekadar ada/tidaknya anotasi_comment_id;
 * - sumber komentar dosen memakai aturan sah server yang sama
 *   (LogbookEvidenceService::isSourceCommentValid dan aturan request pada
 *   LogbookController::findRowSourceComment), tanpa pencocokan teks.
 */
class ReviewNotesPresenter
{
    public function __construct(private LogbookEvidenceService $evidence)
    {
    }

    /**
     * Baris jawaban modern milik mahasiswa pada logbook progres: berasal dari
     * anotasi mahasiswa dan tidak membawa isi kartu lama apa pun. Kartu lama
     * (komentar dosen, status, balasan, sumber, poin/permintaan) tetap tampil
     * walau mendapat anotasi_comment_id lewat "Tandai untuk baris ini".
     */
    public function isStudentAnswerRow(array $row, ?User $viewer = null): bool
    {
        if (empty($row['anotasi_comment_id']) || (int) $row['anotasi_comment_id'] <= 0) {
            return false;
        }
        if (func_num_args() < 2) {
            $viewer = auth()->user();
        }
        $row = app(PdfCommentPublicationService::class)->sanitizeRow($row, $viewer);
        if (trim((string) ($row['komentar_dosen'] ?? '')) !== '') {
            return false;
        }
        if (trim((string) ($row['dosen_reply'] ?? '')) !== '') {
            return false;
        }
        foreach (['komentar_comment_id', 'review_request_id', 'point_id'] as $key) {
            if (! empty($row[$key])) {
                return false;
            }
        }
        if (LogbookEntry::perbaikanStatus($row) !== null) {
            return false;
        }

        return true;
    }

    /**
     * Teks komentar dosen per baris jawaban. Satu kali ambil permintaan untuk
     * semua baris (tanpa query per baris).
     *
     * Aturan:
     * - komentar_dosen yang terisi (setelah trim) dipertahankan apa adanya;
     * - bila kosong, pakai text_snapshot permintaan review_request_id baris;
     * - bila baris hanya punya point_id, pilih permintaan poin itu yang terbit
     *   paling akhir SEBELUM entri baris dikirim (permintaan yang terbit
     *   sesudah pengiriman bukan jawaban baris ini);
     * - hanya permintaan program yang sama, sudah terbit, dan entrinya boleh
     *   dilihat penonton; selain itu "—".
     *
     * @param  array<int|string,mixed>  $rows
     * @return array<int|string,string>
     */
    public function reviewComments(LogbookEntry $logbook, array $rows, ?User $viewer = null): array
    {
        if (func_num_args() < 3) {
            $viewer = auth()->user();
        }
        $publication = app(PdfCommentPublicationService::class);
        $rows = $publication->rowsForViewer($rows, $viewer, $logbook);
        $hiddenSourceIds = [];
        if (! $publication->canSeeUnpublished($viewer, $logbook)) {
            $sourceIds = [];
            foreach ($rows as $row) {
                $sourceId = is_array($row) ? (int) ($row['komentar_comment_id'] ?? 0) : 0;
                if ($sourceId > 0) {
                    $sourceIds[$sourceId] = true;
                }
            }
            if ($sourceIds !== []) {
                $published = PdfComment::whereIn('id', array_keys($sourceIds))
                    ->whereNotNull('published_at')
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
                foreach (array_keys($sourceIds) as $sourceId) {
                    if (! in_array((int) $sourceId, $published, true)) {
                        $hiddenSourceIds[(int) $sourceId] = true;
                    }
                }
            }
        }

        $programId = (int) $logbook->mahasiswa_ta_id;
        $result = [];
        $pending = [];
        $requestIds = [];
        $pointIds = [];

        foreach ($rows as $key => $row) {
            if (! is_array($row)) {
                $result[$key] = '—';
                continue;
            }
            $legacy = (string) ($row['komentar_dosen'] ?? '');
            $sourceId = (int) ($row['komentar_comment_id'] ?? 0);
            if ($sourceId > 0 && isset($hiddenSourceIds[$sourceId])) {
                $legacy = '';
            }
            if (trim($legacy) !== '') {
                $result[$key] = $legacy;
                continue;
            }

            $requestId = ! empty($row['review_request_id']) ? (int) $row['review_request_id'] : 0;
            $pointId = ! empty($row['point_id']) ? (int) $row['point_id'] : 0;
            $pending[$key] = ['request' => $requestId, 'point' => $pointId];
            $result[$key] = '—';

            if ($requestId > 0) {
                $requestIds[$requestId] = true;
            } elseif ($pointId > 0) {
                $pointIds[$pointId] = true;
            }
        }

        if ($pending === [] || ($requestIds === [] && $pointIds === [])) {
            return $result;
        }

        $now = now();
        $cutoff = $logbook->submitted_at && $logbook->submitted_at->lessThanOrEqualTo($now)
            ? $logbook->submitted_at
            : $now;
        $candidates = LogbookReviewRequest::query()
            ->where('mahasiswa_ta_id', $programId)
            ->where(function ($query) use ($requestIds, $pointIds, $now, $cutoff) {
                $hasRequest = false;
                if ($requestIds !== []) {
                    $query->where(function ($explicit) use ($requestIds, $now) {
                        $explicit->whereIn('id', array_keys($requestIds))
                            ->whereNotNull('published_at')
                            ->where('published_at', '<=', $now);
                    });
                    $hasRequest = true;
                }
                if ($pointIds !== []) {
                    $method = $hasRequest ? 'orWhere' : 'where';
                    $query->{$method}(function ($pointQuery) use ($pointIds, $cutoff) {
                        $pointQuery->whereIn('point_id', array_keys($pointIds))
                            ->whereNotNull('published_at')
                            ->where('published_at', '<=', $cutoff);
                    });
                }
            })
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get();

        $visible = [];
        if ($candidates->isNotEmpty()) {
            $entryIds = $candidates->pluck('logbook_entry_id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
            $entries = LogbookEntry::with(['mahasiswaTa'])
                ->whereIn('id', $entryIds)
                ->get()
                ->keyBy('id');
            $policy = $viewer ? app(LogbookEntryPolicy::class) : null;
            $allowedByEntry = [];

            foreach ($candidates as $request) {
                $entryId = (int) $request->logbook_entry_id;
                if (! array_key_exists($entryId, $allowedByEntry)) {
                    $entry = $entries->get($entryId);
                    $allowed = $entry !== null
                        && (int) $entry->mahasiswa_ta_id === $programId
                        && ! $entry->isUnsentDraft();
                    if ($allowed && $viewer && $policy) {
                        $allowed = $policy->view($viewer, $entry);
                    }
                    $allowedByEntry[$entryId] = $allowed;
                }
                if ($allowedByEntry[$entryId]) {
                    $visible[] = $request;
                }
            }
        }

        $byRequest = [];
        $byPoint = [];
        foreach ($visible as $request) {
            $byRequest[(int) $request->id] = $request;
            $pointId = (int) $request->point_id;
            if ($pointId > 0 && ! isset($byPoint[$pointId])) {
                $byPoint[$pointId] = $request;
            }
        }

        foreach ($pending as $key => $ids) {
            $request = $ids['request'] > 0
                ? ($byRequest[$ids['request']] ?? null)
                : ($ids['point'] > 0 ? ($byPoint[$ids['point']] ?? null) : null);
            if (! $request) {
                continue;
            }
            $text = (string) ($request->text_snapshot ?? '');
            if (trim($text) !== '') {
                $result[$key] = $text;
            }
        }

        return $result;
    }

    /**
     * Balasan dosen terbaru per baris jawaban mahasiswa, hanya dari
     * logbook_review_requests yang terbit pada entri dan program ini.
     * Poin baris: point_id baris; bila kosong, point_id milik
     * review_request_id baris (program yang sama). Satu kali ambil untuk
     * semua baris. Teks kosong/spasi atau sama dengan komentar awal
     * (text_snapshot) tidak ditampilkan; teks yang sama dengan dosen_reply
     * lama juga tidak digandakan.
     *
     * @param  array<int|string,mixed>  $rows
     * @return array<int|string,array{request_id:int,text:string,published_at:mixed}>
     */
    public function latestInstructions(LogbookEntry $logbook, array $rows, ?User $viewer = null): array
    {
        if (func_num_args() < 3) {
            $viewer = auth()->user();
        }
        $rows = app(PdfCommentPublicationService::class)->rowsForViewer($rows, $viewer);
        $programId = (int) $logbook->mahasiswa_ta_id;
        $entryId = (int) $logbook->id;
        $rowPoints = [];
        $requestIds = [];
        foreach ($rows as $key => $row) {
            if (! is_array($row)) {
                continue;
            }
            if (! empty($row['point_id']) && (int) $row['point_id'] > 0) {
                $rowPoints[$key] = (int) $row['point_id'];
            } elseif (! empty($row['review_request_id']) && (int) $row['review_request_id'] > 0) {
                $requestIds[$key] = (int) $row['review_request_id'];
            }
        }

        if ($requestIds !== []) {
            $requestPoints = LogbookReviewRequest::whereIn('id', array_values(array_unique($requestIds)))
                ->where('mahasiswa_ta_id', $programId)
                ->pluck('point_id', 'id')
                ->all();
            foreach ($requestIds as $key => $requestId) {
                $pointId = (int) ($requestPoints[$requestId] ?? 0);
                if ($pointId > 0) {
                    $rowPoints[$key] = $pointId;
                }
            }
        }

        if ($rowPoints === []) {
            return [];
        }

        $requests = LogbookReviewRequest::where('logbook_entry_id', $entryId)
            ->where('mahasiswa_ta_id', $programId)
            ->whereIn('point_id', array_values(array_unique($rowPoints)))
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->orderByDesc('id')
            ->get();
        $latestByPoint = [];
        foreach ($requests as $request) {
            $pointId = (int) $request->point_id;
            if (! isset($latestByPoint[$pointId])) {
                $latestByPoint[$pointId] = $request;
            }
        }

        $result = [];
        foreach ($rows as $key => $row) {
            $pointId = $rowPoints[$key] ?? null;
            $request = $pointId !== null ? ($latestByPoint[$pointId] ?? null) : null;
            if (! $request) {
                continue;
            }
            $instruction = (string) ($request->instruction ?? '');
            $trimmed = trim($instruction);
            if ($trimmed === '') {
                continue;
            }
            if ($trimmed === trim((string) ($request->text_snapshot ?? ''))) {
                continue;
            }
            $rowReply = is_array($row) ? trim((string) ($row['dosen_reply'] ?? '')) : '';
            if ($rowReply !== '' && $rowReply === $trimmed) {
                continue;
            }
            $result[$key] = [
                'request_id' => (int) $request->id,
                'text' => $trimmed,
                'published_at' => $request->published_at,
            ];
        }

        return $result;
    }

    /**
     * Komentar dosen sumber untuk satu baris. Hanya ID eksplisit
     * (komentar_comment_id) yang sah menurut aturan server; tanpa fallback
     * anotasi mahasiswa atau kecocokan teks.
     */
    public function sourceComment(LogbookEntry $logbook, array $row, ?User $viewer = null): ?PdfComment
    {
        $commentId = ! empty($row['komentar_comment_id']) ? (int) $row['komentar_comment_id'] : 0;
        if ($commentId <= 0) {
            return null;
        }

        if (func_num_args() < 3) {
            $viewer = auth()->user();
        }
        $publication = app(PdfCommentPublicationService::class);
        $found = PdfComment::with('user')->find($commentId);
        if (! $found || ! $found->user?->isDosen()) {
            return null;
        }
        if (! $publication->canSeeComment($found, $viewer)) {
            return null;
        }

        $request = null;
        if (! empty($row['review_request_id'])) {
            $request = LogbookReviewRequest::find((int) $row['review_request_id']);
            if ($request && ((int) $request->mahasiswa_ta_id !== (int) $logbook->mahasiswa_ta_id)) {
                $request = null;
            }
        }

        if ($request && $request->source_comment_id) {
            if ((int) $request->source_comment_id !== $commentId) {
                return null;
            }
            if (! $publication->canSeeUnpublished($viewer, $logbook) && $request->published_at === null) {
                return null;
            }
            $sourceEntryId = $request->source_entry_id ? (int) $request->source_entry_id : (int) $request->logbook_entry_id;
            $sourceEntry = LogbookEntry::find($sourceEntryId);
            $commentVersion = $found->file_version === null ? 1 : (int) $found->file_version;
            $sourceVersion = (int) $request->source_file_version;
            if (! $sourceEntry
                || (int) $found->logbook_entry_id !== $sourceEntryId
                || $commentVersion !== $sourceVersion
                || $this->evidence->currentFileVersion($sourceEntry) !== $sourceVersion
                || ! $found->user
                || ! app(\App\Policies\LogbookEntryPolicy::class)->view($found->user, $sourceEntry)) {
                return null;
            }

            return $found;
        }

        return $this->evidence->isSourceCommentValid($found, $logbook, ! $publication->canSeeUnpublished($viewer, $logbook)) ? $found : null;
    }
}
