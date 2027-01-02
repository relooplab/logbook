<?php

namespace App\Services\Logbook;

use App\Models\LogbookEntry;
use App\Models\PdfComment;
use App\Models\PdfCommentReply;
use App\Models\User;
use App\Policies\LogbookEntryPolicy;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Satu aturan penerbitan komentar/balasan PDF:
 * - komentar/balasan dosen saat utas sedang direview (ada entri submitted)
 *   disimpan sebagai draf (published_at null);
 * - komentar/balasan mahasiswa dan yang dibuat saat tidak ada review selalu
 *   langsung terbit;
 * - draf seluruh utas diterbitkan bersama saat keputusan, kecuali masih ada
 *   entri lain di utas yang submitted.
 */
class PdfCommentPublicationService
{
    public const DRAFT_REPLY_KEY = 'dosen_reply_draft';

    /**
     * Draf dosen hanya untuk admin dan dosen peserta entri. Tanpa entri
     * (penyaringan umum) cukup dilihat perannya.
     */
    public function canSeeUnpublished(?User $viewer, ?LogbookEntry $entry = null): bool
    {
        if ($viewer === null) {
            return false;
        }
        if ($viewer->isAdmin()) {
            return true;
        }

        return $viewer->isDosen()
            && ($entry === null || app(LogbookEntryPolicy::class)->participates($viewer, $entry));
    }

    public function canSeeComment(PdfComment $comment, ?User $viewer): bool
    {
        if ($comment->getAttribute('published_at') !== null) {
            return true;
        }

        return $viewer !== null
            && ((int) $comment->user_id === (int) $viewer->id
                || $this->canSeeUnpublished($viewer, $comment->entry));
    }

    public function canSeeReply(PdfCommentReply $reply, ?User $viewer): bool
    {
        if ($reply->getAttribute('published_at') !== null) {
            return true;
        }

        return $viewer !== null
            && ((int) $reply->user_id === (int) $viewer->id
                || $this->canSeeUnpublished($viewer, $reply->comment?->entry));
    }

    /** Apakah entri ini atau entri lain di utas revisi yang sama sedang submitted. */
    public function isUnderReview(LogbookEntry|int $entry): bool
    {
        $entry = $entry instanceof LogbookEntry
            ? ($entry->fresh() ?? $entry)
            : LogbookEntry::find($entry);
        if (! $entry) {
            return false;
        }

        $ids = app(ReviewRoundService::class)->threadEntryIds($entry);

        return LogbookEntry::whereIn('id', $ids)
            ->where('status', LogbookEntry::STATUS_SUBMITTED)
            ->exists();
    }

    public function publishedAtForNewComment(?int $userId, ?int $entryId): ?Carbon
    {
        $author = $userId ? User::find($userId) : null;
        if (! $author?->isDosen()) {
            return now();
        }
        if ($entryId && $this->isUnderReview($entryId)) {
            return null;
        }

        return now();
    }

    public function publishedAtForNewReply(?int $userId, ?int $commentId): ?Carbon
    {
        $author = $userId ? User::find($userId) : null;
        if (! $author?->isDosen()) {
            return now();
        }
        $comment = $commentId ? PdfComment::find($commentId) : null;
        if ($comment && $comment->logbook_entry_id && $this->isUnderReview((int) $comment->logbook_entry_id)) {
            return null;
        }

        return now();
    }

    public function rowHasDraftReply(array $row): bool
    {
        return ! empty($row[self::DRAFT_REPLY_KEY]);
    }

    /**
     * Baris untuk penonton: non-dosen tidak melihat balasan per baris yang
     * masih draf (field balasan dan penandanya dianggap tidak ada).
     */
    public function sanitizeRow(array $row, ?User $viewer, ?LogbookEntry $entry = null): array
    {
        if (! $this->rowHasDraftReply($row) || $this->canSeeUnpublished($viewer, $entry)) {
            return $row;
        }

        unset(
            $row['dosen_reply'],
            $row['dosen_reply_at'],
            $row['dosen_reply_ack'],
            $row['dosen_reply_ack_at'],
            $row[self::DRAFT_REPLY_KEY]
        );

        return $row;
    }

    /**
     * @param  array<int|string,mixed>  $rows
     * @return array<int|string,mixed>
     */
    public function rowsForViewer(array $rows, ?User $viewer, ?LogbookEntry $entry = null): array
    {
        $out = [];
        foreach ($rows as $key => $row) {
            $out[$key] = is_array($row) ? $this->sanitizeRow($row, $viewer, $entry) : $row;
        }

        return $out;
    }

    /**
     * Terbitkan semua komentar + balasan draf di seluruh utas dan hapus
     * penanda dosen_reply_draft. Tidak melakukan apa pun bila masih ada entri
     * lain di utas yang submitted. Dipanggil di dalam transaksi keputusan.
     *
     * @return array<int,int> ID entri yang balasan per barisnya baru terbit
     */
    public function publishThread(LogbookEntry $entry): array
    {
        $entry = $entry->fresh() ?? $entry;
        $threadIds = app(ReviewRoundService::class)->threadEntryIds($entry);

        if (LogbookEntry::whereIn('id', $threadIds)
            ->where('status', LogbookEntry::STATUS_SUBMITTED)
            ->exists()) {
            return [];
        }

        $now = now();

        // Query builder: hanya published_at yang berubah, updated_at tetap.
        DB::table('pdf_comments')
            ->whereIn('logbook_entry_id', $threadIds)
            ->whereNull('published_at')
            ->update(['published_at' => $now]);

        DB::table('pdf_comment_replies')
            ->whereIn('pdf_comment_id', function ($q) use ($threadIds) {
                $q->select('id')
                    ->from('pdf_comments')
                    ->whereIn('logbook_entry_id', $threadIds);
            })
            ->whereNull('published_at')
            ->update(['published_at' => $now]);

        $changedIds = [];
        $entries = LogbookEntry::whereIn('id', $threadIds)->get();
        foreach ($entries as $threadEntry) {
            $rows = $threadEntry->riwayat_perbaikan;
            if (! is_array($rows)) {
                continue;
            }

            $changed = false;
            foreach ($rows as $index => $row) {
                if (is_array($row) && array_key_exists(self::DRAFT_REPLY_KEY, $row)) {
                    unset($rows[$index][self::DRAFT_REPLY_KEY]);
                    $changed = true;
                }
            }

            if ($changed) {
                $threadEntry->timestamps = false;
                $threadEntry->riwayat_perbaikan = array_values($rows);
                $threadEntry->save();
                $threadEntry->timestamps = true;
                $changedIds[] = (int) $threadEntry->id;
            }
        }

        return $changedIds;
    }

    /**
     * Segarkan PDF catatan perbaikan hanya untuk entri yang balasannya baru
     * terbit; berkas entri lain di utas tidak disentuh.
     *
     * @param  array<int,int>  $entryIds
     */
    public function regenerateStoredNotes(array $entryIds): void
    {
        if ($entryIds === []) {
            return;
        }

        foreach (LogbookEntry::whereIn('id', $entryIds)->get() as $threadEntry) {
            if (filled($threadEntry->catatan_perbaikan_path) && ! empty($threadEntry->riwayat_perbaikan)) {
                app(CatatanPerbaikanExporter::class)->generate($threadEntry);
            }
        }
    }
}
