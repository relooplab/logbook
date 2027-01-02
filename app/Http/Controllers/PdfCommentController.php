<?php

namespace App\Http\Controllers;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\User;
use App\Policies\LogbookEntryPolicy;
use App\Services\Logbook\LogbookConflictException;
use App\Services\Logbook\LogbookEvidenceService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PdfCommentController extends Controller
{
    private function evidence(): LogbookEvidenceService
    {
        return app(LogbookEvidenceService::class);
    }

    private function conflict(LogbookEntry $entry, string $message): never
    {
        $fresh = $entry->fresh() ?? $entry;
        throw new HttpResponseException(response()->json([
            'ok' => false,
            'conflict' => true,
            'message' => $message,
            'entry_id' => $fresh->id,
            'content_version' => (int) ($fresh->content_version ?? 1),
            'file_version' => (int) ($fresh->file_version ?? 1),
            'rows' => $this->evidence()->publicRows($fresh, null, auth()->user()),
        ], 409));
    }

    /**
     * Versi yang dikirim harus cocok. Untuk bukti mahasiswa (mutasi berisiko)
     * data yang sudah berubah wajib menyertakan content_version dan (bila file
     * pernah diganti/dilepas) file_version aktif. Diskusi dosen tidak dipaksa
     * mengirim versi; bila dikirim tetap harus cocok. Konflik dilempar sebagai
     * exception agar respons dibangun setelah rollback.
     */
    private function assertVersions(Request $request, LogbookEntry $entry, array $validated, bool $requirePresence = false): void
    {
        $hasContent = array_key_exists('content_version', $validated) && $validated['content_version'] !== null;
        $hasFile = array_key_exists('file_version', $validated) && $validated['file_version'] !== null;

        if ($requirePresence) {
            if ((int) ($entry->content_version ?? 1) > 1 && ! $hasContent) {
                throw new LogbookConflictException(LogbookEntry::STALE_VERSION_MESSAGE);
            }
            if ((int) ($entry->file_version ?? 1) > 1 && ! $hasFile) {
                throw new LogbookConflictException(LogbookEntry::FILE_VERSION_CONFLICT_MESSAGE);
            }
        }
        if ($hasContent && (int) $validated['content_version'] !== (int) ($entry->content_version ?? 1)) {
            throw new LogbookConflictException(LogbookEntry::STALE_VERSION_MESSAGE);
        }
        if ($hasFile && (int) $validated['file_version'] !== (int) ($entry->file_version ?? 1)) {
            throw new LogbookConflictException(LogbookEntry::FILE_VERSION_CONFLICT_MESSAGE);
        }
    }

    private function commentVersionValid(PdfComment $comment, LogbookEntry $entry): bool
    {
        $current = $this->evidence()->currentFileVersion($entry);
        if ($comment->file_version === null) {
            return $current <= 1;
        }

        return (int) $comment->file_version === $current;
    }

    /** Catatan dosen hanya boleh ditandai atau dihapus penulisnya. */
    private function isOtherDosenNote(PdfComment $comment, User $user): bool
    {
        return (int) $comment->user_id !== (int) $user->id && ($comment->user?->isDosen() ?? false);
    }

    public function resolve(Request $request, PdfComment $comment): JsonResponse
    {
        $this->authorize('view', $comment->entry);
        abort_unless($comment->isVisibleTo($request->user()), 404);
        // Entri terkirim hanya bisa dibaca mahasiswa, termasuk status komentarnya.
        abort_if(
            $request->user()->isMahasiswa()
            && ! ($request->user()->can('update', $comment->entry)
                && $comment->entry->isEditable()
                && $comment->entry->submitted_at === null),
            403,
            'Entri yang sudah dikirim hanya bisa dibaca.'
        );

        $status = $comment->resolution_status ?: ($comment->is_resolved ? PdfComment::STATUS_RESOLVED : PdfComment::STATUS_OPEN);
        $isReviewer = app(LogbookEntryPolicy::class)->isReviewer($request->user(), $comment->entry);

        if ($isReviewer) {
            abort_if($this->isOtherDosenNote($comment, $request->user()), 403, 'Hanya penulis catatan yang dapat menandainya.');
            $next = $status === PdfComment::STATUS_RESOLVED
                ? PdfComment::STATUS_OPEN
                : PdfComment::STATUS_RESOLVED;
        } elseif ($comment->entry->mahasiswaTa?->user_id === $request->user()->id && $status !== PdfComment::STATUS_RESOLVED) {
            $next = $status === PdfComment::STATUS_ADDRESSED
                ? PdfComment::STATUS_OPEN
                : PdfComment::STATUS_ADDRESSED;
        } else {
            abort(403);
        }

        $comment->setResolutionStatus($next);
        $comment->save();

        // Badge "Responsif" saat semua komentar PDF resolved.
        if ($owner = $comment->entry->mahasiswaTa?->mahasiswa) {
            app(\App\Services\AchievementService::class)->evaluateForUser($owner);
        }

        $freshEntry = $comment->entry->fresh() ?? $comment->entry;

        return response()->json([
            'ok' => true,
            'is_resolved' => $comment->is_resolved,
            'resolution_status' => $comment->resolution_status,
            'content_version' => (int) ($freshEntry->content_version ?? 1),
            'file_version' => (int) ($freshEntry->file_version ?? 1),
        ]);
    }

    public function reply(Request $request, PdfComment $comment): JsonResponse
    {
        $user = $request->user();
        $this->authorize('view', $comment->entry);
        // Komentar draf tidak ada bagi non-dosen: perlakukan seperti 404.
        abort_unless($comment->isVisibleTo($user), 404);

        if ($user->isMahasiswa()) {
            abort(403, 'Jawab lewat Kirim Perbaikan. Untuk bertanya, pakai Diskusikan entri ini.');
        }

        $isOwner = $comment->entry->mahasiswaTa?->user_id === $user->id;
        $isReviewer = app(LogbookEntryPolicy::class)->isReviewer($user, $comment->entry);
        abort_unless($isOwner || $isReviewer, 403, 'Hanya mahasiswa pemilik atau dosen reviewer yang dapat membalas komentar.');

        $validated = $request->validate([
            'reply' => ['required', 'string', 'max:2000'],
        ]);

        $reply = $comment->replies()->create([
            'user_id' => $user->id,
            'body' => $validated['reply'],
        ]);

        // Draf bila utas sedang direview; dosen tetap bisa membalas.
        $isDraftReply = $reply->getAttribute('published_at') === null;

        // Kolom legacy tetap menampung balasan mahasiswa pertama untuk konsumen lama.
        if ($isOwner && ! $comment->reply) {
            $comment->update(['reply' => $validated['reply']]);
        }

        // Membalas komentar dosen = menandai "sudah diperbaiki" (addressed)
        // secara otomatis, menunggu keputusan dosen untuk resolve.
        $dosenAuthor = $comment->user && $comment->user->isDosen() ? $comment->user : null;
        if ($isOwner && $dosenAuthor && $comment->resolution_status === PdfComment::STATUS_OPEN) {
            $comment->setResolutionStatus(PdfComment::STATUS_ADDRESSED);
            $comment->save();
        }

        // Notifikasi ke dosen penulis komentar bahwa mahasiswa sudah menanggapi.
        if ($isOwner && $dosenAuthor && $comment->entry && ! $comment->entry->isUnsentDraft()) {
            $mahasiswa = $comment->entry->mahasiswaTa?->mahasiswa;
            $this->bestEffort(fn () => $dosenAuthor->notify(new \App\Notifications\ActivityNotification(
                ($mahasiswa?->name ?? 'Mahasiswa').' menanggapi komentar Anda pada '.
                    ($comment->entry->jenis === 'revisi' ? 'revisi' : 'logbook sesi '.$comment->entry->sesi_ke).': "'.mb_strimwidth($validated['reply'], 0, 120, '…').'"',
                route('logbook.pdf-viewer', $comment->entry),
                'Komentar PDF Direspons',
            )));
        }

        // Balasan draf tidak mengirim notifikasi ke mahasiswa.
        if ($isReviewer && ! $isDraftReply && ($owner = $comment->entry->mahasiswaTa?->mahasiswa)) {
            $this->bestEffort(fn () => $owner->notify(new \App\Notifications\ActivityNotification(
                'Dosen menanggapi komentar PDF Anda: "'.mb_strimwidth($validated['reply'], 0, 120, '…').'"',
                route('logbook.pdf-viewer', $comment->entry).'#highlight-'.$comment->id,
                'Balasan Komentar PDF',
            )));
        }

        $comment->load('replies.user', 'entry.mahasiswaTa.mahasiswa');
        $freshEntry = $comment->entry->fresh() ?? $comment->entry;

        return response()->json([
            'ok' => true,
            'reply' => $comment->reply,
            'replies' => $comment->repliesForViewer($user),
            'resolution_status' => $comment->resolution_status,
            'content_version' => (int) ($freshEntry->content_version ?? 1),
            'file_version' => (int) ($freshEntry->file_version ?? 1),
        ]);
    }

    /**
     * Ubah isi komentar anotasi. Hanya penulisnya: pemilik selama entri masih
     * bisa diubah, dosen reviewer selama catatannya belum terbit. Divalidasi
     * ulang di dalam transaksi setelah kunci.
     */
    public function update(Request $request, PdfComment $comment): JsonResponse
    {
        $this->authorize('view', $comment->entry);
        abort_unless($comment->isVisibleTo($request->user()), 404);

        $validated = $request->validate([
            'comment' => ['required', 'string', 'max:2000'],
            'content_version' => ['sometimes', 'integer', 'min:1'],
            'file_version' => ['sometimes', 'integer', 'min:1'],
        ]);
        $text = trim($validated['comment']);
        if ($text === '') {
            throw ValidationException::withMessages(['comment' => 'Komentar tidak boleh kosong.']);
        }
        $service = $this->evidence();

        try {
            $result = DB::transaction(function () use ($request, $comment, $text, $service, $validated) {
                $entryPreview = LogbookEntry::findOrFail($comment->logbook_entry_id);
                MahasiswaTa::whereKey($entryPreview->mahasiswa_ta_id)->lockForUpdate()->first();
                $entry = LogbookEntry::whereKey($comment->logbook_entry_id)->lockForUpdate()->firstOrFail();
                $fresh = PdfComment::with('user')->whereKey($comment->id)->lockForUpdate()->firstOrFail();

                abort_unless($request->user()->can('view', $entry), 403);
                abort_unless($fresh->isVisibleTo($request->user()), 404);
                abort_unless($request->user()->id === $fresh->user_id, 403, 'Hanya penulis komentar yang dapat mengubahnya.');

                $memberIds = $service->memberIds($entry);
                $isStudentEvidence = $fresh->file_type === PdfComment::FILE_TYPE_DRAFT
                    && in_array((int) $fresh->user_id, $memberIds, true)
                    && ! ($fresh->user?->isDosen() ?? false);

                if ($isStudentEvidence) {
                    abort_unless(
                        $request->user()->can('update', $entry) && $entry->isEditable() && $entry->submitted_at === null,
                        403,
                        'Entri sudah tidak bisa diubah.'
                    );
                    $this->assertVersions($request, $entry, $validated, true);
                    if (! $this->commentVersionValid($fresh, $entry)) {
                        throw new LogbookConflictException(LogbookEntry::FILE_VERSION_CONFLICT_MESSAGE);
                    }
                } else {
                    abort_unless(
                        $fresh->editableByReviewer($request->user(), $request->user()->can('review', $entry)) || $request->user()->can('update', $entry),
                        403,
                        'Entri sudah tidak bisa diubah.'
                    );
                    $this->assertVersions($request, $entry, $validated);
                    if ($fresh->file_type === PdfComment::FILE_TYPE_DRAFT && ! $this->commentVersionValid($fresh, $entry)) {
                        throw new LogbookConflictException(LogbookEntry::FILE_VERSION_CONFLICT_MESSAGE);
                    }
                }

                $fresh->syncText($text);
                $fresh->save();

                $row = null;
                if ($isStudentEvidence) {
                    $rows = array_values(array_filter($entry->riwayat_perbaikan ?? [], 'is_array'));
                    $matches = [];
                    foreach ($rows as $i => $candidate) {
                        if ((int) ($candidate['anotasi_comment_id'] ?? 0) === (int) $fresh->id) {
                            $matches[] = $i;
                        }
                    }
                    if (count($matches) > 1) {
                        throw new LogbookConflictException('Anotasi tertaut ke lebih dari satu kartu.');
                    }
                    if (count($matches) === 1) {
                        $idx = $matches[0];
                        $rows[$idx]['perbaikan'] = $text;
                        $row = $rows[$idx];
                        $entry->update([
                            'riwayat_perbaikan' => $rows ?: null,
                            'content_version' => ((int) ($entry->content_version ?? 1)) + 1,
                        ]);
                    }
                }

                return ['comment' => $fresh->fresh(), 'entry' => $entry->fresh(), 'row' => $row, 'student_evidence' => $isStudentEvidence];
            });
        } catch (LogbookConflictException $e) {
            $this->conflict(LogbookEntry::findOrFail($comment->logbook_entry_id), $e->getMessage());
        }

        $freshComment = $result['comment'];
        if (($result['student_evidence'] ?? false) && $result['entry']->submitted_at === null) {
            app(\App\Services\Logbook\CatatanPerbaikanExporter::class)->generate($result['entry']->fresh());
        }

        return response()->json(array_merge([
            'ok' => true,
            'comment' => $freshComment->comment,
            'payload' => $service->viewerPayload($freshComment),
            'content_version' => (int) ($result['entry']->content_version ?? 1),
            'file_version' => (int) ($result['entry']->file_version ?? 1),
            'row' => $result['row'] ? $service->publicRow($result['row'], $result['entry'], $freshComment, false, $request->user()) : null,
        ], [
            'viewer_url' => route('logbook.pdf-viewer', $result['entry']),
            'edit_url' => route('logbook.edit', $result['entry']),
            'pull_url' => route('logbook.annotations.pull', $result['entry']),
        ]));
    }

    public function destroy(Request $request, PdfComment $comment): JsonResponse
    {
        $this->authorize('view', $comment->entry);
        abort_unless($comment->isVisibleTo($request->user()), 404);

        $validated = $request->validate([
            'content_version' => ['sometimes', 'integer', 'min:1'],
            'file_version' => ['sometimes', 'integer', 'min:1'],
        ]);
        $service = $this->evidence();

        try {
            $result = DB::transaction(function () use ($request, $comment, $service, $validated) {
                $entryPreview = LogbookEntry::findOrFail($comment->logbook_entry_id);
                MahasiswaTa::whereKey($entryPreview->mahasiswa_ta_id)->lockForUpdate()->first();
                $entry = LogbookEntry::whereKey($comment->logbook_entry_id)->lockForUpdate()->firstOrFail();
                $fresh = PdfComment::with('user')->whereKey($comment->id)->lockForUpdate()->first();

                abort_unless($request->user()->can('view', $entry), 403);
                if (! $fresh) {
                    return ['entry' => $entry, 'deleted' => false, 'changed' => false];
                }
                abort_unless($fresh->isVisibleTo($request->user()), 404);

                $memberIds = $service->memberIds($entry);
                $isStudentAnnotation = $fresh->file_type === PdfComment::FILE_TYPE_DRAFT
                    && in_array((int) $fresh->user_id, $memberIds, true)
                    && ! ($fresh->user?->isDosen() ?? false);

                if ($isStudentAnnotation) {
                    if ((int) $request->user()->id !== (int) $fresh->user_id) {
                        abort(403, 'Bukti mahasiswa hanya dapat dihapus oleh pemiliknya.');
                    }
                    abort_unless(
                        $request->user()->can('update', $entry) && $entry->isEditable() && $entry->submitted_at === null,
                        403,
                        'Bukti yang sudah terkirim tidak dapat dihapus.'
                    );
                    $this->assertVersions($request, $entry, $validated, true);
                    if (! $this->commentVersionValid($fresh, $entry)) {
                        throw new LogbookConflictException(LogbookEntry::FILE_VERSION_CONFLICT_MESSAGE);
                    }
                } else {
                    $isReviewer = app(LogbookEntryPolicy::class)->isReviewer($request->user(), $entry);
                    if ((int) $request->user()->id !== (int) $fresh->user_id && ! $isReviewer) {
                        abort(403);
                    }
                    abort_if($this->isOtherDosenNote($fresh, $request->user()), 403, 'Catatan dosen hanya dapat dihapus penulisnya.');
                    $this->assertVersions($request, $entry, $validated);
                    if ($fresh->file_type === PdfComment::FILE_TYPE_DRAFT && ! $this->commentVersionValid($fresh, $entry)) {
                        throw new LogbookConflictException(LogbookEntry::FILE_VERSION_CONFLICT_MESSAGE);
                    }
                }

                $commentId = (int) $fresh->id;
                $fresh->delete();

                $rows = array_values(array_filter($entry->riwayat_perbaikan ?? [], 'is_array'));
                $changed = false;
                if ($isStudentAnnotation) {
                    // Baris berikat permintaan/poin terstruktur: hapus bukti
                    // tidak menghapus kewajiban atau teks (tetap perlu anotasi).
                    $kept = [];
                    foreach ($rows as $row) {
                        $linked = (int) ($row['anotasi_comment_id'] ?? 0) === $commentId
                            || (! empty($row['komentar_comment_id']) && (int) $row['komentar_comment_id'] === $commentId);
                        if (! $linked) {
                            $kept[] = $row;
                            continue;
                        }
                        // Hapus catatan sekaligus tanggapannya: baris terikat
                        // permintaan ikut dilepas agar permintaan kembali
                        // "Belum lengkap" dan bisa ditandai ulang.
                        $changed = true;
                    }
                    $rows = $kept;
                } else {
                    foreach ($rows as $i => $row) {
                        if ((int) ($row['komentar_comment_id'] ?? 0) === $commentId) {
                            unset($rows[$i]['komentar_comment_id']);
                            $changed = true;
                        }
                    }
                }
                if ($changed) {
                    $entry->update([
                        'riwayat_perbaikan' => $rows ?: null,
                        'content_version' => ((int) ($entry->content_version ?? 1)) + 1,
                    ]);
                }

                return ['entry' => $entry->fresh(), 'deleted' => true, 'changed' => $changed, 'student_evidence' => $isStudentAnnotation];
            });
        } catch (LogbookConflictException $e) {
            $this->conflict(LogbookEntry::findOrFail($comment->logbook_entry_id), $e->getMessage());
        }

        if (($result['student_evidence'] ?? false) && $result['entry']->submitted_at === null) {
            app(\App\Services\Logbook\CatatanPerbaikanExporter::class)->generate($result['entry']->fresh());
        }

        return response()->json([
            'ok' => true,
            'content_version' => (int) ($result['entry']->content_version ?? 1),
            'file_version' => (int) ($result['entry']->file_version ?? 1),
        ]);
    }
}
