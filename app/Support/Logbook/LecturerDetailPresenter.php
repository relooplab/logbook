<?php

namespace App\Support\Logbook;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewRequest;
use App\Models\PdfComment;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Data halaman detail logbook untuk dosen. Aturan isi mengikuti halaman
 * mahasiswa; yang berbeda hanya sudut pandang, penilaian, dan tindakan.
 */
class LecturerDetailPresenter extends StudentDetailPresenter
{
    private ?int $viewerId = null;

    /** @var array<int,int|null> */
    private array $requestAuthors = [];

    /** @var array<string,PdfComment|null> */
    private array $sources = [];

    /**
     * @param  array<string,mixed>  $projection
     * @param  array<int,array<string,mixed>>  $requests
     * @param  Collection<int,LogbookEntry>  $otherPending
     * @return array<string,mixed>
     */
    public function data(LogbookEntry $entry, User $viewer, array $projection, array $requests, Collection $otherPending): array
    {
        $this->viewerId = (int) $viewer->id;
        $this->requestAuthors = $this->loadRequestAuthors($entry, $projection);

        $detail = parent::data($entry, $viewer, $projection, [], $otherPending);
        $program = $entry->mahasiswaTa;
        $review = $projection['review'] ?? null;
        $canReview = $viewer->can('review', $entry);
        $rows = array_values($entry->riwayat_perbaikan ?? []);

        // Catatan mahasiswa yang berupa baris tetap bisa dibalas satu per satu.
        [, $ownNotes, $answerCommentIds] = $this->rows($entry, $viewer);
        $comments = $entry->jenis === LogbookEntry::JENIS_LOGBOOK
            ? $this->comments($entry, [], $viewer)->get((int) $entry->id, collect())
            : collect();
        $detail['main']['notes'] = $this->studentNotes($comments, [], array_merge($answerCommentIds, array_column($ownNotes, 'comment_id')));
        $detail['main']['note_items'] = array_column($ownNotes, 'item');

        foreach (['answers', 'note_items'] as $key) {
            $detail['main'][$key] = array_map(
                fn (array $item) => $this->withReviewState($item, is_array($rows[$item['index']] ?? null) ? $rows[$item['index']] : [], $entry, $viewer, $review, $canReview),
                $detail['main'][$key]
            );
        }

        $feedbackSpeaker = $this->replySpeaker($entry, $viewer);
        $detail['main']['feedback_title'] = $feedbackSpeaker['name'] === 'Anda' ? 'Pesan Anda' : 'Pesan Dosen';
        $detail['main']['message_title'] = 'Pesan mahasiswa';
        $detail['main']['answers_title'] = 'Jawaban mahasiswa';
        $detail['main']['notes_title'] = 'Catatan mahasiswa';
        $detail['has_main'] = $detail['has_main'] || $detail['main']['note_items'] !== [];

        return array_merge($detail, [
            'is_kp' => false,
            'ack_url' => null,
            'pending_review' => $canReview && $detail['main']['answers'] !== [] ? (int) ($review['pending'] ?? 0) : null,
            'reply_url' => $canReview ? route('logbook.jawaban-reply', $entry) : null,
            'can_review' => $canReview,
            'can_reopen' => $viewer->can('reopen', $entry),
            'program' => $program ? $this->program($entry, $viewer) : null,
        ]);
    }

    /**
     * @param  array<string,mixed>  $item
     * @param  array<string,mixed>  $row
     * @param  array<string,mixed>|null  $review
     * @return array<string,mixed>
     */
    private function withReviewState(array $item, array $row, LogbookEntry $entry, User $viewer, ?array $review, bool $canReview): array
    {
        $pointId = (int) ($row['point_id'] ?? 0);
        $source = $canReview ? $this->source($entry, $row, $viewer) : null;

        return array_merge($item, [
            'point_id' => $pointId,
            // Kiriman lama: dosen melihat semua tanda, termasuk "Sudah".
            'claim' => LogbookEntry::perbaikanStatus($row),
            'verdict' => match (true) {
                $pointId <= 0 || $review === null => null,
                in_array($pointId, array_map('intval', $review['blocking_point_ids'] ?? []), true) => 'blocked',
                in_array($pointId, array_map('intval', $review['accepted_point_ids'] ?? []), true) => 'accepted',
                default => null,
            },
            'can_reply' => $canReview,
            'can_resolve' => $source !== null && $source->resolution_status !== PdfComment::STATUS_RESOLVED,
        ]);
    }

    /** @return array{primary:?array<string,string>,secondary:?array<string,string>,chat_url:?string,can_add_item:bool,can_delete:bool} */
    protected function actions(LogbookEntry $entry, User $viewer): array
    {
        $program = $entry->mahasiswaTa;
        $student = $program?->mahasiswa;
        $canChat = $student && $student->id !== $viewer->id && $viewer->isDosen()
            && ($program->isPembimbing($viewer) || $program->isPenguji($viewer));

        return [
            // Reviewer entri terkirim memakai tombol ruang anotasi dari React.
            'primary' => ! $viewer->can('review', $entry) && ($entry->lampiran_path || $entry->catatan_perbaikan_path)
                ? ['key' => 'pdf', 'label' => 'Buka PDF', 'url' => route('logbook.pdf-viewer', $entry)]
                : null,
            'secondary' => null,
            'chat_url' => $canChat
                ? route('chat.start', ['user' => $student->id, 'ta' => $entry->mahasiswa_ta_id, 'entry' => $entry->id])
                : null,
            'can_add_item' => $viewer->can('manageActionItems', $entry),
            'can_delete' => false,
        ];
    }

    /** @param array<int,LogbookEntry> $chain */
    protected function meta(LogbookEntry $entry, array $chain): string
    {
        $parts = [$entry->mahasiswaTa?->mahasiswa?->name ?? 'Mahasiswa'];
        $label = $entry->jenis === LogbookEntry::JENIS_REVISI
            ? 'revisi'.($entry->revision_round ? ' ke-'.$entry->revision_round : '')
            : ($entry->sesi_ke ? 'Sesi '.$entry->sesi_ke : 'logbook');
        if ($entry->jenis === LogbookEntry::JENIS_REVISI) {
            foreach ($chain as $ancestor) {
                if ($ancestor->jenis !== LogbookEntry::JENIS_REVISI && $ancestor->sesi_ke) {
                    $label .= ' dari Sesi '.$ancestor->sesi_ke;
                    break;
                }
            }
        }
        $parts[] = $label;
        $sent = $this->date($entry->submitted_at ?? $entry->tanggal_tampil);
        if ($sent !== '') {
            $parts[] = ($entry->isSeminarRoot() ? 'dibuat ' : 'dikirim ').$sent;
        }

        return implode(', ', $parts);
    }

    /** Tanggal kirim sudah ada di kepala halaman. */
    protected function history(LogbookEntry $entry, array $chain): array
    {
        return array_values(array_filter(
            parent::history($entry, $chain),
            fn (array $event) => $event['title'] !== 'Dikirim'
        ));
    }

    protected function speaker(bool $isDosen, ?int $authorId): array
    {
        if (! $isDosen) {
            return ['name' => 'Mahasiswa', 'role' => 'student'];
        }

        return ['name' => $authorId !== null && $authorId === $this->viewerId ? 'Anda' : 'Dosen', 'role' => 'lecturer'];
    }

    protected function questionSpeaker(LogbookEntry $entry, array $row, User $viewer): array
    {
        $requestId = (int) ($row['review_request_id'] ?? 0);
        if (array_key_exists($requestId, $this->requestAuthors)) {
            return $this->speaker(true, $this->requestAuthors[$requestId]);
        }

        return $this->speaker(true, $this->source($entry, $row, $viewer)?->user_id
            ?? $entry->parentEntry?->dosen_id
            ?? $entry->dosen_id);
    }

    /** @param array<string,mixed> $row */
    private function source(LogbookEntry $entry, array $row, User $viewer): ?PdfComment
    {
        $key = ((int) ($row['komentar_comment_id'] ?? 0)).'-'.((int) ($row['review_request_id'] ?? 0));

        return $this->sources[$key] ??= $this->notes->sourceComment($entry, $row, $viewer);
    }

    protected function replySpeaker(LogbookEntry $entry, User $viewer): array
    {
        return $this->speaker(true, $entry->reviewDosen()?->id);
    }

    protected function instructions(LogbookEntry $entry, array $rows, User $viewer): array
    {
        return [];
    }

    protected function showsUnanswered(LogbookEntry $entry, User $viewer): bool
    {
        return $viewer->can('review', $entry);
    }

    /**
     * @param  array<string,mixed>  $projection
     * @return array<int,int|null>
     */
    private function loadRequestAuthors(LogbookEntry $entry, array $projection): array
    {
        $ids = array_filter(array_map(
            fn ($row) => is_array($row) ? (int) ($row['review_request_id'] ?? 0) : 0,
            $entry->riwayat_perbaikan ?? []
        ));
        foreach ($projection['points'] ?? [] as $point) {
            foreach ($point['requests'] ?? [] as $request) {
                $ids[] = (int) ($request['id'] ?? 0);
            }
        }

        return $ids === [] ? [] : LogbookReviewRequest::whereIn('id', array_unique($ids))
            ->pluck('author_id', 'id')
            ->map(fn ($id) => $id === null ? null : (int) $id)
            ->all();
    }

    /** @return array{label:string,title:string,text:string,url:?string} */
    private function program(LogbookEntry $entry, User $viewer): array
    {
        $program = $entry->mahasiswaTa;
        $student = $program->mahasiswa;
        $canOpen = $viewer->isAdmin()
            ? ($viewer->isSystemAdmin() || $viewer->institution_id === null || $program->institution_id === $viewer->institution_id)
            : ($program->isPembimbing($viewer) || $program->isPenguji($viewer));

        return [
            'label' => $program->isKp() ? 'Kerja Praktik' : 'Tugas Akhir',
            'title' => trim((string) $program->judul_ta) ?: ($student?->name ?? 'Mahasiswa'),
            'text' => $student?->nim ? 'NIM '.$student->nim : '',
            'url' => $canOpen ? route($program->isKp() ? 'mahasiswa-kp.show' : 'mahasiswa-ta.show', $program) : null,
        ];
    }
}
