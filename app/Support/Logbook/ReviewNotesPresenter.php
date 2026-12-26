<?php

namespace App\Support\Logbook;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewRequest;
use App\Models\PdfComment;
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
