<?php

namespace App\Support\Logbook;

use App\Models\LogbookEntry;
use App\Models\PdfComment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Data halaman detail logbook untuk mahasiswa pemilik/anggota program.
 * Semua keputusan tampil ada di sini; Blade hanya menampilkan.
 * Aturan baris jawaban memakai ReviewNotesPresenter, dan status terjawab
 * memakai proyeksi ReviewRoundService (tidak dihitung ulang).
 * Halaman dosen (LecturerDetailPresenter) mewarisi aturan ini dan hanya
 * mengganti sudut pandang serta tindakannya.
 */
class StudentDetailPresenter
{
    public function __construct(protected ReviewNotesPresenter $notes)
    {
    }

    /**
     * @param  array<string,mixed>  $projection
     * @param  array<int,array<string,mixed>>  $requests
     * @param  Collection<int,LogbookEntry>  $otherPending
     * @return array<string,mixed>
     */
    public function data(LogbookEntry $entry, User $viewer, array $projection, array $requests, Collection $otherPending): array
    {
        $chain = $entry->visibleAncestorChain($viewer);
        $comments = $this->comments($entry, $chain, $viewer);
        $ownComments = $comments->get((int) $entry->id, collect());

        [$answers, $rowNotes, $answerCommentIds] = $this->rows($entry, $viewer);
        // Balasan dosen atas poin lama sudah tampil di utas jawabannya, jadi
        // daftar permintaan hanya memuat yang belum terlihat di sana.
        $inThread = array_filter(array_column($answers, 'instruction_request_id'));
        $requestItems = $this->requestItems(array_filter(
            $requests,
            fn (array $request) => ! in_array((int) ($request['id'] ?? 0), $inThread, true)
        ));
        $unanswered = $this->unanswered($entry, $viewer, $projection);
        [$answers, $unansweredItems] = $this->markUnanswered($answers, $unanswered);

        $shownQuestions = array_merge(
            array_column($requestItems, 'text'),
            array_column($answers, 'question'),
            array_column($unansweredItems, 'text'),
        );

        $feedback = trim((string) $entry->feedback_dosen);
        if (count($requestItems) === 1 && $requestItems[0]['text'] === $feedback) {
            $feedback = '';
        }

        $main = [
            'archive_reason' => $entry->status === LogbookEntry::STATUS_ARCHIVED ? trim((string) $entry->archive_reason) : '',
            'feedback' => $feedback,
            'feedback_title' => 'Pesan Dosen',
            'feedback_date' => $this->date($entry->reviewed_at),
            'feedback_comments' => $this->supportingComments($ownComments, $shownQuestions),
            'message' => trim((string) $entry->progres_kendala),
            'message_title' => 'Pesan untuk Dosen',
            'answers_title' => 'Jawaban',
            'notes_title' => 'Catatan',
            'requests' => $requestItems,
            'answers' => $answers,
            'unanswered' => $unansweredItems,
            'progress' => $unanswered === [] ? null : [
                'answered' => (int) ($projection['summary']['answered'] ?? 0),
                'required' => (int) ($projection['summary']['required'] ?? 0),
            ],
            'notes' => $entry->jenis === LogbookEntry::JENIS_LOGBOOK
                ? $this->studentNotes($ownComments, $rowNotes, $answerCommentIds)
                : [],
            'old_notes' => $this->oldNotes($chain, $comments, $shownQuestions),
        ];

        return [
            'is_kp' => (bool) $entry->mahasiswaTa?->isKp(),
            'back_url' => route('logbook.index', array_filter(['program' => $entry->mahasiswaTa?->jenis])),
            'title' => $entry->topik ?: 'Perbaikan laporan '.($entry->mahasiswaTa?->isKp() ? 'Kerja Praktik' : 'Tugas Akhir'),
            'meta' => $this->meta($entry, $chain),
            'actions' => $this->actions($entry, $viewer),
            'pending' => $otherPending->isEmpty() ? null : [
                'count' => $otherPending->count(),
                'url' => route('logbook.show', $otherPending->first()),
            ],
            'round_limit' => $entry->exceedsRevisionRoundLimit(),
            'main' => $main,
            'has_main' => collect($main)->except(['feedback_date', 'progress', 'feedback_title', 'message_title', 'answers_title', 'notes_title'])->contains(fn ($part) => ! empty($part)),
            'editable' => $viewer->can('update', $entry),
            'edit_url' => route('logbook.edit', $entry),
            'viewer_url' => route('logbook.pdf-viewer', $entry),
            // Tanda tindak lanjut hanya boleh dari pemilik program (sama dengan endpoint).
            'ack_url' => (int) $viewer->id === (int) $entry->mahasiswaTa?->user_id ? route('logbook.jawaban-ack', $entry) : null,
            'history' => $this->history($entry, $chain),
            'files' => $this->files($entry),
        ];
    }

    /**
     * Komentar terlihat milik entri ini dan leluhurnya dalam satu query.
     *
     * @param  array<int,LogbookEntry>  $chain
     * @return Collection<int,Collection<int,PdfComment>>
     */
    protected function comments(LogbookEntry $entry, array $chain, User $viewer): Collection
    {
        $ids = array_merge([(int) $entry->id], array_map(fn (LogbookEntry $e) => (int) $e->id, $chain));

        return PdfComment::whereIn('logbook_entry_id', $ids)
            ->visibleTo($viewer)
            ->with(['user', 'replies' => fn ($q) => $q->visibleTo($viewer)->with('user')])
            ->orderBy('id')
            ->get()
            ->groupBy(fn (PdfComment $c) => (int) $c->logbook_entry_id);
    }

    /** @param array<int,LogbookEntry> $chain */
    protected function meta(LogbookEntry $entry, array $chain): string
    {
        $dosen = $entry->reviewDosen()?->name ?? 'Dosen';
        if ($entry->jenis !== LogbookEntry::JENIS_REVISI) {
            return ($entry->sesi_ke ? 'Sesi '.$entry->sesi_ke : 'Logbook').', '.$dosen;
        }

        $label = $entry->revision_round ? 'Revisi ke-'.$entry->revision_round : 'Revisi';
        foreach ($chain as $ancestor) {
            if ($ancestor->jenis !== LogbookEntry::JENIS_REVISI && $ancestor->sesi_ke) {
                return $label.' dari Sesi '.$ancestor->sesi_ke.', '.$dosen;
            }
        }

        return $label.', '.$dosen;
    }

    protected function entryLabel(LogbookEntry $entry): string
    {
        if ($entry->jenis === LogbookEntry::JENIS_REVISI) {
            return $entry->revision_round ? 'Revisi ke-'.$entry->revision_round : 'revisi sebelumnya';
        }

        return $entry->sesi_ke ? 'Sesi '.$entry->sesi_ke : 'sesi sebelumnya';
    }

    /** @return array{primary:?array<string,string>,secondary:?array<string,string>,chat_url:?string,can_add_item:bool,can_delete:bool} */
    protected function actions(LogbookEntry $entry, User $viewer): array
    {
        $program = $entry->mahasiswaTa;
        $locked = $entry->isLockedByActiveRevision();
        $dosen = $entry->reviewDosen();

        $chat = $program && $dosen && $dosen->id !== $viewer->id && $program->user_id === $viewer->id
            ? ['key' => 'chat', 'label' => 'Diskusikan', 'url' => route('chat.start', [
                'user' => $dosen->id, 'ta' => $entry->mahasiswa_ta_id, 'entry' => $entry->id,
            ])]
            : null;
        $pdf = $entry->lampiran_path || $entry->catatan_perbaikan_path
            ? ['key' => 'pdf', 'label' => 'Buka PDF', 'url' => route('logbook.pdf-viewer', $entry)]
            : null;
        $draftChild = $locked
            ? $entry->revisionChildren->first(fn (LogbookEntry $child) => $viewer->can('update', $child))
            : null;

        if ($entry->isEditable() && $viewer->can('submit', $entry)) {
            $primary = ['key' => 'submit', 'label' => 'Kirim', 'url' => route('logbook.submit', $entry)];
            $secondary = ['key' => 'edit', 'label' => 'Edit', 'url' => route('logbook.edit', $entry)];
        } elseif (! $locked && ($entry->status === LogbookEntry::STATUS_REVISI || $entry->needsFollowUpAnswer())) {
            $primary = ['key' => 'repair', 'label' => 'Kirim Perbaikan', 'url' => route('logbook.create-revisi', [
                'parent_entry_id' => $entry->id, 'program' => $program?->jenis,
            ])];
            $secondary = $pdf;
        } elseif ($draftChild) {
            $primary = ['key' => 'continue', 'label' => 'Lanjutkan draf', 'url' => route('logbook.edit', $draftChild)];
            $secondary = $pdf;
        } elseif ($pdf) {
            $primary = $pdf;
            $secondary = $chat;
        } else {
            $primary = $chat;
            $secondary = null;
        }

        return [
            'primary' => $primary,
            'secondary' => $secondary,
            // Tidak diulang di menu bila sudah menjadi tombol utama.
            'chat_url' => $chat && ($primary['key'] ?? null) !== 'chat' ? $chat['url'] : null,
            'can_add_item' => $viewer->can('manageActionItems', $entry),
            'can_delete' => $entry->isEditable() && $viewer->can('delete', $entry),
        ];
    }

    /**
     * @param  array<int,array<string,mixed>>  $requests
     * @return array<int,array<string,mixed>>
     */
    protected function requestItems(array $requests): array
    {
        return array_map(function (array $request): array {
            $text = trim((string) ($request['text'] ?? ''));
            $instruction = trim((string) ($request['instruction'] ?? ''));

            return [
                'id' => $request['id'] ?? null,
                'who' => $this->speaker(true, null),
                'text' => $text,
                'instruction' => $instruction !== $text ? $instruction : '',
                'page' => ! empty($request['page_number']) ? 'Hal. '.$request['page_number'] : '',
            ];
        }, array_values($requests));
    }

    /**
     * Pisahkan baris menjadi tanya jawab dan catatan mahasiswa sendiri.
     *
     * @return array{0:array<int,array<string,mixed>>,1:array<int,array<string,mixed>>,2:array<int,int>}
     */
    protected function rows(LogbookEntry $entry, User $viewer): array
    {
        $rows = app(\App\Services\Logbook\PdfCommentPublicationService::class)
            ->rowsForViewer($entry->riwayat_perbaikan ?? [], $viewer, $entry);
        $questions = $this->notes->reviewComments($entry, $rows, $viewer);
        $instructions = $this->instructions($entry, $rows, $viewer);
        $canAck = (int) $viewer->id === (int) $entry->mahasiswaTa?->user_id;

        $answers = $ownNotes = $commentIds = [];
        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                continue;
            }
            $commentId = (int) ($row['anotasi_comment_id'] ?? 0);
            $answer = trim((string) ($row['perbaikan'] ?? ''));
            $page = $this->page($row['halaman'] ?? null);
            $isOwnNote = $entry->jenis !== LogbookEntry::JENIS_REVISI && $this->notes->isStudentAnswerRow($row, $viewer);

            $question = trim((string) ($questions[$index] ?? ''));
            $reply = trim((string) ($row['dosen_reply'] ?? ''));
            $claim = LogbookEntry::perbaikanStatus($row);
            $item = [
                'index' => $index,
                'request_id' => (int) ($row['review_request_id'] ?? 0),
                'question' => $isOwnNote || $question === '—' ? '' : $question,
                'question_who' => $this->questionSpeaker($entry, $row, $viewer),
                'answer_who' => $this->speaker(false, null),
                'reply_who' => $this->replySpeaker($entry, $viewer),
                'answer' => $answer,
                'page' => $page,
                'claim' => $claim === LogbookEntry::PERBAIKAN_SUDAH ? null : $claim,
                'reply' => $reply,
                'reply_time' => $this->ago($row['dosen_reply_at'] ?? null),
                'acked' => $reply !== '' && ! empty($row['dosen_reply_ack']),
                'ack_time' => $this->ago($row['dosen_reply_ack_at'] ?? null),
                'can_ack' => $canAck && $reply !== '' && empty($row['dosen_reply_ack']),
                'instruction' => (string) ($instructions[$index]['text'] ?? ''),
                'instruction_request_id' => (int) ($instructions[$index]['request_id'] ?? 0),
                'instruction_time' => $this->ago($instructions[$index]['published_at'] ?? null),
                'unanswered_id' => null,
            ];
            if ($isOwnNote) {
                if ($answer !== '') {
                    $ownNotes[] = ['comment_id' => $commentId, 'text' => $answer, 'page' => $page, 'item' => $item];
                }

                continue;
            }
            if ($commentId > 0) {
                $commentIds[] = $commentId;
            }
            if ($item['question'] !== '' || $answer !== '' || $reply !== '' || $item['instruction'] !== '') {
                $answers[] = $item;
            }
        }

        return [$answers, $ownNotes, $commentIds];
    }

    /**
     * Kewajiban yang menurut proyeksi server belum terjawab (hanya draf yang bisa diedit).
     *
     * @param  array<string,mixed>  $projection
     * @return array<int,array<string,mixed>>
     */
    protected function unanswered(LogbookEntry $entry, User $viewer, array $projection): array
    {
        $summary = $projection['summary'] ?? [];
        if ($entry->jenis !== LogbookEntry::JENIS_REVISI
            || (int) ($summary['required'] ?? 0) <= (int) ($summary['answered'] ?? 0)
            || ! $this->showsUnanswered($entry, $viewer)) {
            return [];
        }
        if (! empty($summary['legacy_request'])) {
            return [['id' => 0, 'who' => $this->speaker(true, $entry->parentEntry?->dosen_id), 'answer_who' => $this->speaker(false, null),
                'text' => trim((string) $entry->parentEntry?->feedback_dosen), 'page' => '']];
        }

        $items = [];
        foreach ($projection['points'] ?? [] as $point) {
            $answered = [];
            foreach ($point['responses'] ?? [] as $response) {
                if (! empty($response['is_current_entry']) && ! empty($response['valid'])) {
                    $answered[(int) ($response['review_request_id'] ?? 0)] = true;
                }
            }
            foreach ($point['requests'] ?? [] as $request) {
                if (! empty($request['required']) && ! isset($answered[(int) $request['id']])) {
                    $items[] = [
                        'id' => (int) $request['id'],
                        'who' => $this->questionSpeaker($entry, ['review_request_id' => $request['id']], $viewer),
                        'answer_who' => $this->speaker(false, null),
                        'text' => trim((string) $request['text']),
                        'page' => $this->page($request['page_number'] ?? null),
                    ];
                }
            }
        }

        return $items;
    }

    /**
     * Permintaan yang sudah punya baris (mis. belum ditandai di PDF) ditandai
     * pada baris itu supaya pertanyaannya tidak tampil dua kali.
     *
     * @param  array<int,array<string,mixed>>  $answers
     * @param  array<int,array<string,mixed>>  $unanswered
     * @return array{0:array<int,array<string,mixed>>,1:array<int,array<string,mixed>>}
     */
    protected function markUnanswered(array $answers, array $unanswered): array
    {
        $rest = [];
        foreach ($unanswered as $item) {
            $key = $item['id'] > 0 ? array_search($item['id'], array_column($answers, 'request_id'), true) : false;
            if ($key === false) {
                $rest[] = $item;
            } else {
                $answers[$key]['unanswered_id'] = $item['id'];
            }
        }

        return [$answers, $rest];
    }

    /**
     * Komentar manual dosen pada entri ini (bukan anotasi PDF) yang masih terbuka.
     *
     * @param  Collection<int,PdfComment>  $comments
     * @param  array<int,string>  $shown
     * @return array<int,array<string,mixed>>
     */
    protected function supportingComments(Collection $comments, array $shown): array
    {
        return $comments
            ->filter(fn (PdfComment $c) => $c->user?->isDosen()
                && $c->payload === null
                && in_array($c->resolution_status, [PdfComment::STATUS_OPEN, PdfComment::STATUS_ADDRESSED], true)
                && ! in_array(trim((string) $c->comment), $shown, true))
            ->map(fn (PdfComment $c) => $this->commentItem($c))
            ->values()->all();
    }

    /**
     * @param  Collection<int,PdfComment>  $comments
     * @param  array<int,array<string,mixed>>  $rowNotes
     * @param  array<int,int>  $answerCommentIds
     * @return array<int,array<string,mixed>>
     */
    protected function studentNotes(Collection $comments, array $rowNotes, array $answerCommentIds): array
    {
        $fromRows = array_column($rowNotes, 'comment_id');
        $annotations = $comments
            ->reject(fn (PdfComment $c) => ! $c->user || $c->user->isDosen()
                || trim((string) $c->comment) === ''
                || in_array((int) $c->id, $fromRows, true)
                || in_array((int) $c->id, $answerCommentIds, true))
            ->map(fn (PdfComment $c) => $this->commentItem($c))
            ->values()->all();

        return array_merge(array_map(fn (array $n) => ['text' => $n['text'], 'page' => $n['page'], 'who' => $this->speaker(false, null), 'reply' => null], $rowNotes), $annotations);
    }

    /**
     * @param  array<int,LogbookEntry>  $chain
     * @param  Collection<int,Collection<int,PdfComment>>  $comments
     * @param  array<int,string>  $shown
     * @return array<int,array<string,mixed>>
     */
    protected function oldNotes(array $chain, Collection $comments, array $shown): array
    {
        $groups = [];
        foreach ($chain as $ancestor) {
            $items = $comments->get((int) $ancestor->id, collect())
                ->reject(fn (PdfComment $c) => trim((string) $c->comment) === '' || in_array(trim((string) $c->comment), $shown, true))
                ->map(fn (PdfComment $c) => $this->commentItem($c))
                ->values()->all();
            $feedback = trim((string) $ancestor->feedback_dosen);
            if (in_array($feedback, $shown, true)) {
                $feedback = '';
            }
            if ($items === [] && $feedback === '') {
                continue;
            }
            $groups[] = [
                'label' => 'Catatan di '.$this->entryLabel($ancestor),
                'feedback' => $feedback,
                'feedback_who' => $this->speaker(true, $ancestor->dosen_id),
                'items' => $items,
            ];
        }

        return $groups;
    }

    /** @return array<string,mixed> */
    protected function commentItem(PdfComment $comment): array
    {
        $reply = $comment->replies->last();
        $fallback = trim((string) $comment->reply);

        return [
            'text' => trim((string) $comment->comment),
            'page' => $this->page($comment->page_number),
            'who' => $this->speaker((bool) $comment->user?->isDosen(), $comment->user_id),
            'reply' => match (true) {
                $reply !== null => ['who' => $this->speaker((bool) $reply->user?->isDosen(), $reply->user_id), 'text' => trim((string) $reply->body)],
                $fallback !== '' => ['who' => $this->speaker(false, null), 'text' => $fallback],
                default => null,
            },
        ];
    }

    /**
     * Terbaru di atas.
     *
     * @param  array<int,LogbookEntry>  $chain
     * @return array<int,array{title:string,text:string,url:?string}>
     */
    protected function history(LogbookEntry $entry, array $chain): array
    {
        $items = [];
        foreach ($entry->revisionChildren->sortByDesc('id') as $child) {
            $label = $this->entryLabel($child);
            $draft = $child->isUnsentDraft();
            $items[] = [
                'title' => $draft ? 'Draf '.lcfirst($label) : ucfirst($label),
                'text' => $draft ? 'Belum dikirim' : 'Dikirim '.($this->date($child->submitted_at ?? $child->tanggal_tampil) ?: 'tanpa tanggal'),
                'url' => route('logbook.show', $child),
            ];
        }

        $decision = match ($entry->status) {
            LogbookEntry::STATUS_APPROVED => ['Disetujui', $entry->reviewed_at],
            LogbookEntry::STATUS_REVISI => ['Revisi diminta', $entry->reviewed_at],
            LogbookEntry::STATUS_ARCHIVED => ['Diarsipkan', $entry->archived_at],
            default => null,
        };
        if ($decision && $decision[1]) {
            $items[] = ['title' => $decision[0], 'text' => $this->date($decision[1]), 'url' => null];
        }

        $unsent = $entry->submitted_at === null
            && in_array($entry->status, [LogbookEntry::STATUS_DRAFT, LogbookEntry::STATUS_REVISION_IN_PROGRESS], true);
        // Entri pembuka catatan seminar dibuat dosen: mahasiswa tidak "mengirim" apa pun.
        $sent = $unsent || $entry->isSeminarRoot() ? '' : $this->date($entry->submitted_at ?? $entry->tanggal_tampil);
        if ($sent !== '') {
            $seen = $entry->status !== LogbookEntry::STATUS_SUBMITTED ? ''
                : ($entry->review_opened_at ? ', sudah dilihat dosen' : ', belum dilihat dosen');
            $items[] = ['title' => 'Dikirim', 'text' => $sent.$seen, 'url' => null];
        }

        if ($parent = $chain[0] ?? null) {
            $asked = $parent->reviewed_at !== null && $parent->status !== LogbookEntry::STATUS_APPROVED;
            $date = $asked ? $this->date($parent->reviewed_at) : '';
            $items[] = [
                'title' => $asked ? 'Revisi diminta' : 'Sesi sebelumnya',
                'text' => ($date !== '' ? $date.', lihat ' : 'Lihat ').$this->entryLabel($parent),
                'url' => route('logbook.show', $parent),
            ];
        }

        return $items;
    }

    /** @return array<int,array{title:string,name:string,url:string}> */
    protected function files(LogbookEntry $entry): array
    {
        $files = [];
        if ($entry->lampiran_path) {
            $files[] = [
                'title' => $entry->jenis === LogbookEntry::JENIS_REVISI ? 'PDF revisi' : 'PDF sesi',
                'name' => (string) $entry->lampiran_original_name,
                'url' => route('logbook.pdf', $entry),
            ];
        }
        if ($entry->catatan_perbaikan_path) {
            $files[] = ['title' => 'Catatan perbaikan', 'name' => '', 'url' => route('logbook.catatan-pdf', $entry)];
        }

        return $files;
    }

    /**
     * Nama pembicara menurut pembaca halaman, plus perannya untuk warna.
     *
     * @return array{name:string,role:string}
     */
    protected function speaker(bool $isDosen, ?int $authorId): array
    {
        return $isDosen ? ['name' => 'Dosen', 'role' => 'lecturer'] : ['name' => 'Anda', 'role' => 'student'];
    }

    /**
     * @param  array<string,mixed>  $row
     * @return array{name:string,role:string}
     */
    protected function questionSpeaker(LogbookEntry $entry, array $row, User $viewer): array
    {
        return $this->speaker(true, null);
    }

    /** @return array{name:string,role:string} */
    protected function replySpeaker(LogbookEntry $entry, User $viewer): array
    {
        return $this->speaker(true, null);
    }

    /**
     * @param  array<int,mixed>  $rows
     * @return array<int,mixed>
     */
    protected function instructions(LogbookEntry $entry, array $rows, User $viewer): array
    {
        return $this->notes->latestInstructions($entry, $rows, $viewer);
    }

    protected function showsUnanswered(LogbookEntry $entry, User $viewer): bool
    {
        return $viewer->can('update', $entry);
    }

    protected function page(mixed $value): string
    {
        $value = trim((string) $value);

        return is_numeric($value) ? 'Hal. '.$value : ($value === '—' ? '' : $value);
    }

    protected function date(?\DateTimeInterface $date): string
    {
        return $date ? Carbon::instance($date)->translatedFormat('d M Y') : '';
    }

    protected function ago(mixed $value): string
    {
        if (empty($value)) {
            return '';
        }
        try {
            return Carbon::parse($value)->diffForHumans();
        } catch (\Throwable) {
            return '';
        }
    }
}
