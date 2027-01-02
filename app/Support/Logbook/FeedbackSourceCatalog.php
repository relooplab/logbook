<?php

namespace App\Support\Logbook;

use App\Models\LogbookEntry;
use App\Models\PdfComment;
use App\Models\User;
use App\Policies\LogbookEntryPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sumber umpan balik dosen untuk satu entri (dan rantai induknya):
 *  - catatan dosen reviewer sendiri, selesai maupun belum ditinjau;
 *  - tanggapan dosen reviewer pada catatan mahasiswa (utas balasan);
 *  - tanggapan dosen per baris jawaban mahasiswa (kolom dosen_reply).
 *
 * Catatan mahasiswa tanpa tanggapan dosen hanya ditampilkan sebagai konteks
 * beratribusi, tidak pernah otomatis menjadi masukan dosen. Milik dosen lain
 * tidak pernah masuk katalog maupun hasil susunan.
 */
class FeedbackSourceCatalog
{
    public const GUIDANCE = 'Anda belum menulis catatan atau tanggapan. Tambahkan catatan pada PDF atau tanggapi catatan mahasiswa untuk menyusun umpan balik.';

    private const STATUS_LABELS = [
        PdfComment::STATUS_OPEN => 'Baru',
        PdfComment::STATUS_ADDRESSED => 'Dibalas',
        PdfComment::STATUS_RESOLVED => 'Ditinjau',
    ];

    public function statusLabel(?string $status): string
    {
        return self::STATUS_LABELS[$status ?: PdfComment::STATUS_OPEN] ?? 'Baru';
    }

    private function pageLabel($page): string
    {
        return filled($page) ? 'Hal. '.$page : 'Tanpa halaman';
    }

    /**
     * Rantai entri dari entri aktif sampai induk terjauh (dibatasi 50 agar
     * data siklik rusak tidak membuat loop tanpa akhir).
     *
     * @return array<int, LogbookEntry>
     */
    public function chain(LogbookEntry $entry, ?User $viewer = null): array
    {
        $chain = [];
        $seen = [];
        $cursor = $entry;
        while ($cursor && count($chain) < 50 && ! in_array((int) $cursor->id, $seen, true)) {
            $seen[] = (int) $cursor->id;
            $chain[] = $cursor;
            $cursor = $cursor->parent_entry_id ? LogbookEntry::find($cursor->parent_entry_id) : null;
        }

        if ($viewer === null) {
            return $chain;
        }

        $policy = app(LogbookEntryPolicy::class);

        return array_values(array_filter(
            $chain,
            fn (LogbookEntry $node) => $policy->view($viewer, $node)
        ));
    }

    /** Komentar dianggap aktif bila entri segar & versinya sesuai berkas aktif. */
    private function activeForEntry(PdfComment $comment, LogbookEntry $entry): bool
    {
        if ((int) $comment->logbook_entry_id !== (int) $entry->id) {
            return false;
        }
        if ($comment->file_type === PdfComment::FILE_TYPE_DRAFT && $comment->file_version !== null) {
            return (int) $comment->file_version === max(1, (int) ($entry->file_version ?? 1));
        }

        return true;
    }

    /**
     * @return array{sources: array<int, array<string, mixed>>, student_notes: array<int, array<string, mixed>>, guidance: ?string}
     */
    public function catalog(LogbookEntry $entry, User $viewer): array
    {
        $entry = $entry->fresh() ?? $entry;
        $chain = $this->chain($entry, $viewer);
        $entriesById = [];
        foreach ($chain as $node) {
            $entriesById[(int) $node->id] = $node;
        }
        $entryIds = array_keys($entriesById);
        $memberIds = [];
        $ta = $entry->mahasiswaTa;
        if ($ta) {
            $memberIds = $ta->allMembers()->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        }

        $comments = PdfComment::with([
            'user',
            'replies' => fn ($q) => $q->visibleTo($viewer)->with('user'),
        ])
            ->whereIn('logbook_entry_id', $entryIds)
            ->visibleTo($viewer)
            ->orderBy('page_number')
            ->orderBy('id')
            ->get()
            ->filter(fn (PdfComment $c) => $this->activeForEntry($c, $entriesById[(int) $c->logbook_entry_id] ?? $entry))
            ->values();

        $sources = [];
        $studentNotes = [];
        $replySources = [];

        // 1. Catatan dosen milik reviewer sendiri (semua status diskusi).
        foreach ($comments as $comment) {
            if ((int) $comment->user_id !== (int) $viewer->id || ! $comment->user?->isDosen()) {
                continue;
            }
            $lines = [$comment->comment.' | '.$this->pageLabel($comment->page_number)];
            $seenBodies = [];
            foreach ($comment->replies as $reply) {
                $role = $reply->user && $reply->user->isDosen() ? 'dosen' : 'mahasiswa';
                $lines[] = '   → dibalas '.$role.': '.$reply->body;
                $seenBodies[] = [$reply->user_id, $reply->body];
            }
            if ($comment->reply && ! collect($seenBodies)->contains(fn ($seen) => $seen[1] === $comment->reply)) {
                $lines[] = '   → dibalas mahasiswa: '.$comment->reply;
            }
            $status = $comment->resolution_status ?: ($comment->is_resolved ? PdfComment::STATUS_RESOLVED : PdfComment::STATUS_OPEN);
            $sources[] = [
                'id' => 'comment:'.$comment->id,
                'kind' => 'note',
                'label' => 'Catatan Anda',
                'body' => $comment->comment,
                'page' => $comment->page_number,
                'page_label' => $this->pageLabel($comment->page_number),
                'version' => $comment->file_version !== null ? (int) $comment->file_version : (int) ($entriesById[(int) $comment->logbook_entry_id]->file_version ?? 1),
                'status' => $status,
                'status_label' => $this->statusLabel($status),
                'context' => null,
                'preview' => implode("\n", $lines),
            ];
        }

        // 2. Tanggapan reviewer pada catatan mahasiswa + konteks catatan mahasiswa.
        foreach ($comments as $comment) {
            $author = $comment->user;
            $isStudentNote = $author && ! $author->isDosen()
                && in_array((int) $comment->user_id, $memberIds, true);
            if (! $isStudentNote) {
                continue;
            }
            $status = $comment->resolution_status ?: ($comment->is_resolved ? PdfComment::STATUS_RESOLVED : PdfComment::STATUS_OPEN);
            $commentEntry = $entriesById[(int) $comment->logbook_entry_id] ?? $entry;
            $canReviewEntry = app(LogbookEntryPolicy::class)->isReviewer($viewer, $commentEntry);
            $studentNotes[] = [
                'id' => (int) $comment->id,
                'body' => $comment->comment,
                'page' => $comment->page_number,
                'page_label' => $this->pageLabel($comment->page_number),
                'version' => $comment->file_version !== null ? (int) $comment->file_version : (int) ($entriesById[(int) $comment->logbook_entry_id]->file_version ?? 1),
                'status' => $status,
                'status_label' => $this->statusLabel($status),
                'can_reply' => $canReviewEntry,
                'can_reopen' => $canReviewEntry && $status === PdfComment::STATUS_RESOLVED,
                'replied_by_me' => $comment->replies->contains(fn ($r) => (int) $r->user_id === (int) $viewer->id),
            ];
            foreach ($comment->replies as $reply) {
                if ((int) $reply->user_id !== (int) $viewer->id) {
                    continue;
                }
                $replySources[] = [
                    'id' => 'reply:'.$reply->id,
                    'kind' => 'reply',
                    'label' => 'Tanggapan Anda',
                    'body' => $reply->body,
                    'page' => $comment->page_number,
                    'page_label' => $this->pageLabel($comment->page_number),
                    'version' => $comment->file_version !== null ? (int) $comment->file_version : (int) ($entriesById[(int) $comment->logbook_entry_id]->file_version ?? 1),
                    'status' => $status,
                    'status_label' => $this->statusLabel($status),
                    'context' => 'Catatan mahasiswa: '.$comment->comment,
                    'preview' => 'Tanggapan Anda: '.$reply->body.' | '.$this->pageLabel($comment->page_number)
                        ."\n".'   → catatan mahasiswa: '.$comment->comment,
                ];
            }
        }
        foreach ($replySources as $source) {
            $sources[] = $source;
        }

        // 3. Tanggapan dosen per baris jawaban mahasiswa (kontrak lama).
        $rows = array_values(array_filter($entry->riwayat_perbaikan ?? [], 'is_array'));
        $rows = app(\App\Services\Logbook\PdfCommentPublicationService::class)
            ->rowsForViewer($rows, $viewer, $entry);
        $rowComments = app(\App\Support\Logbook\ReviewNotesPresenter::class)
            ->reviewComments($entry, $rows, $viewer);
        foreach ($rows as $index => $row) {
            $replyText = trim((string) ($row['dosen_reply'] ?? ''));
            if ($replyText === '') {
                continue;
            }
            $pageLabel = $this->pageLabel($row['halaman'] ?? null);
            $commentText = $rowComments[$index] ?? '—';
            $preview = $commentText.' → '.($row['perbaikan'] ?? '—').' → '.$replyText.' | '.$pageLabel;
            $hash = substr(sha1(json_encode([
                'entry' => (int) $entry->id,
                'index' => $index,
                'halaman' => $row['halaman'] ?? null,
                'komentar' => $row['komentar_dosen'] ?? null,
                'perbaikan' => $row['perbaikan'] ?? null,
                'reply' => $replyText,
            ], JSON_UNESCAPED_UNICODE)), 0, 12);
            $claim = (string) (LogbookEntry::perbaikanStatus($row) ?? '');
            $sources[] = [
                'id' => 'row:'.$entry->id.':'.$hash,
                'kind' => 'row_reply',
                'label' => 'Tanggapan Anda per baris',
                'body' => $replyText,
                'page' => $row['halaman'] ?? null,
                'page_label' => $pageLabel,
                'version' => (int) ($entry->file_version ?? 1),
                'status' => $claim !== '' ? $claim : null,
                'status_label' => $claim !== '' ? 'Klaim mahasiswa: '.$claim : 'Jawaban mahasiswa',
                'context' => $commentText.' → '.($row['perbaikan'] ?? '—'),
                'preview' => $preview,
            ];
        }

        return [
            'sources' => $sources,
            'student_notes' => $studentNotes,
            'guidance' => empty($sources) ? self::GUIDANCE : null,
        ];
    }

    /**
     * Susun hanya sumber terpilih dari katalog. ID tidak dikenal (palsu,
     * usang, milik dosen lain, lintas entri/pengguna) ditolak; duplikat
     * dinormalisasi menjadi satu baris. Urutan mengikuti katalog.
     *
     * @param  array<int, mixed>  $selectedIds
     * @return array<int, array<string, mixed>> baris terpilih (tanpa nomor)
     */
    public function selected(array $catalogSources, array $selectedIds): array
    {
        $byId = [];
        foreach ($catalogSources as $source) {
            $byId[$source['id']] = $source;
        }
        $wanted = [];
        foreach ($selectedIds as $raw) {
            if (! is_string($raw) && ! is_int($raw)) {
                $this->reject();
            }
            $id = (string) $raw;
            if ($id === '' || ! isset($byId[$id])) {
                $this->reject();
            }
            $wanted[$id] = true;
        }
        if (empty($wanted)) {
            throw ValidationException::withMessages(['source_ids' => 'Pilih minimal satu catatan atau tanggapan.']);
        }
        $ordered = [];
        foreach ($catalogSources as $source) {
            if (isset($wanted[$source['id']])) {
                $ordered[] = $source;
            }
        }

        return $ordered;
    }

    private function reject(): never
    {
        throw ValidationException::withMessages([
            'source_ids' => 'Pilihan tidak sah atau bukan milik Anda pada entri ini.',
        ]);
    }

    /**
     * Teks umpan balik bernomor dari daftar sumber terpilih.
     *
     * @param  array<int, array<string, mixed>>  $sources
     */
    public function compose(array $sources): string
    {
        $lines = [];
        $n = 0;
        foreach ($sources as $source) {
            $n++;
            $body = (string) $source['preview'];
            $lines[] = $n.'. '.$body;
        }

        return implode("\n", $lines);
    }

    /**
     * Teks umpan balik dari pilihan ID untuk entri + reviewer (validasi penuh).
     *
     * @param  array<int, mixed>  $sourceIds
     */
    public function composeSelection(LogbookEntry $entry, User $viewer, array $sourceIds): string
    {
        $catalog = $this->catalog($entry, $viewer);
        $selected = $this->selected($catalog['sources'], $sourceIds);

        return $this->compose($selected);
    }

    /** Kontrak lama: semua sumber aktif yang boleh dipakai reviewer. */
    public function composeAll(LogbookEntry $entry, User $viewer): string
    {
        $catalog = $this->catalog($entry, $viewer);

        return $this->compose($catalog['sources']);
    }

    /**
     * Snapshot draf keputusan reviewer untuk siklus aktif.
     *
     * @return array{exists: bool, draft_version: int, review_cycle: int, feedback_dosen: ?string}
     */
    public function draftSnapshot(LogbookEntry $entry, User $viewer): array
    {
        $cycle = app(\App\Services\Logbook\ReviewRoundService::class)->cycle($entry);
        $draft = DB::table('review_drafts')
            ->where('logbook_entry_id', $entry->id)
            ->where('user_id', $viewer->id)
            ->where('cycle', $cycle)
            ->first();
        $version = (int) (DB::table('review_draft_versions')
            ->where('logbook_entry_id', $entry->id)
            ->where('user_id', $viewer->id)
            ->where('cycle', $cycle)
            ->value('version') ?? 0);

        return [
            'exists' => $draft !== null,
            'draft_version' => max($version, (int) ($draft->version ?? 0)),
            'review_cycle' => (int) $cycle,
            'feedback_dosen' => $draft->feedback_dosen ?? null,
        ];
    }
}
