<?php

namespace App\Support\Logbook;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewRequest;
use App\Models\PdfComment;
use App\Models\User;
use App\Policies\LogbookEntryPolicy;
use App\Services\Logbook\LogbookEvidenceService;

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
    public function isStudentAnswerRow(array $row): bool
    {
        if (empty($row['anotasi_comment_id']) || (int) $row['anotasi_comment_id'] <= 0) {
            return false;
        }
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
    public function reviewComments(LogbookEntry $logbook, array $rows, ?User $viewer = null, bool $forHtml = false): array
    {
        $viewer ??= auth()->user();
        $programId = (int) $logbook->mahasiswa_ta_id;
        $result = [];
        $pending = [];
        $fallbackKeys = [];
        $requestIds = [];
        $pointIds = [];

        foreach ($rows as $key => $row) {
            if (! is_array($row)) {
                $result[$key] = '—';
                continue;
            }
            $legacy = (string) ($row['komentar_dosen'] ?? '');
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
            return $forHtml ? $this->escapeComments($result, $fallbackKeys, []) : $result;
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
                $fallbackKeys[$key] = true;
            }
        }

        if (! $forHtml) {
            return $result;
        }
        $conflicts = $fallbackKeys === []
            ? []
            : $this->currentInstructionTexts($logbook, $programId, $now);

        return $this->escapeComments($result, $fallbackKeys, $conflicts);
    }

    /**
     * @param  array<int|string,string>  $comments
     * @param  array<int|string,bool>  $fallbackKeys
     * @param  array<int,string>  $conflicts
     * @return array<int|string,string>
     */
    private function escapeComments(array $comments, array $fallbackKeys, array $conflicts): array
    {
        $conflictSet = array_fill_keys($conflicts, true);
        $escaped = [];
        foreach ($comments as $key => $text) {
            $html = e($text);
            if (isset($fallbackKeys[$key]) && isset($conflictSet[trim($text)])) {
                $html = $this->disambiguateHtmlComment($html);
            }
            $escaped[$key] = $html;
        }

        return $escaped;
    }

    /**
     * Pemisah komentar HTML menjaga teks DOM/visual tetap sama tanpa membuat
     * teks fallback terbaca sebagai duplikat mentah instruksi entri ini.
     */
    private function disambiguateHtmlComment(string $escaped): string
    {
        if (preg_match('/^(&(?:[a-zA-Z]+|#\d+|#x[0-9a-fA-F]+);)/', $escaped, $match)) {
            $head = $match[1];
            $tail = substr($escaped, strlen($head));
        } else {
            $head = mb_substr($escaped, 0, 1);
            $tail = mb_substr($escaped, 1);
        }

        return ($head === '' || $tail === '') ? $escaped : $head.'<!-- -->'.$tail;
    }

    /** @return array<int,string> */
    private function currentInstructionTexts(LogbookEntry $logbook, int $programId, $now): array
    {
        return LogbookReviewRequest::where('logbook_entry_id', $logbook->id)
            ->where('mahasiswa_ta_id', $programId)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', $now)
            ->whereNotNull('instruction')
            ->pluck('instruction')
            ->map(fn ($text) => trim((string) $text))
            ->filter(fn ($text) => $text !== '')
            ->unique()
            ->values()
            ->all();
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
     * @return array<int|string,array{text:string,published_at:mixed}>
     */
    public function latestInstructions(LogbookEntry $logbook, array $rows): array
    {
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
    public function sourceComment(LogbookEntry $logbook, array $row): ?PdfComment
    {
        $commentId = ! empty($row['komentar_comment_id']) ? (int) $row['komentar_comment_id'] : 0;
        if ($commentId <= 0) {
            return null;
        }

        $found = PdfComment::with('user')->find($commentId);
        if (! $found || ! $found->user?->isDosen()) {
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

        return $this->evidence->isSourceCommentValid($found, $logbook) ? $found : null;
    }
}
