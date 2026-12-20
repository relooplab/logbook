<?php

namespace App\Http\Controllers;

use App\Models\LogbookEntry;
use App\Models\PdfComment;
use App\Policies\LogbookEntryPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PdfCommentController extends Controller
{
    public function resolve(Request $request, PdfComment $comment): JsonResponse
    {
        $this->authorize('view', $comment->entry);

        $status = $comment->resolution_status ?: ($comment->is_resolved ? PdfComment::STATUS_RESOLVED : PdfComment::STATUS_OPEN);
        $isReviewer = app(LogbookEntryPolicy::class)->isReviewer($request->user(), $comment->entry);

        if ($isReviewer) {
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

        return response()->json([
            'ok' => true,
            'is_resolved' => $comment->is_resolved,
            'resolution_status' => $comment->resolution_status,
        ]);
    }

    public function reply(Request $request, PdfComment $comment): JsonResponse
    {
        $this->authorize('view', $comment->entry);

        $isOwner = $comment->entry->mahasiswaTa?->user_id === $request->user()->id;
        $isReviewer = app(LogbookEntryPolicy::class)->isReviewer($request->user(), $comment->entry);
        abort_unless($isOwner || $isReviewer, 403, 'Hanya mahasiswa pemilik atau dosen reviewer yang dapat membalas komentar.');

        $validated = $request->validate([
            'reply' => ['required', 'string', 'max:2000'],
        ]);

        $comment->replies()->create([
            'user_id' => $request->user()->id,
            'body' => $validated['reply'],
        ]);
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
        if ($isOwner && $dosenAuthor && $comment->entry) {
            $mahasiswa = $comment->entry->mahasiswaTa?->mahasiswa;
            $this->bestEffort(fn () => $dosenAuthor->notify(new \App\Notifications\ActivityNotification(
                ($mahasiswa?->name ?? 'Mahasiswa').' menanggapi komentar Anda pada '.
                    ($comment->entry->jenis === 'revisi' ? 'revisi' : 'logbook sesi '.$comment->entry->sesi_ke).': "'.mb_strimwidth($validated['reply'], 0, 120, '…').'"',
                route('logbook.pdf-viewer', $comment->entry),
                'Komentar PDF Direspons',
            )));
        }

        if ($isReviewer && ($owner = $comment->entry->mahasiswaTa?->mahasiswa)) {
            $this->bestEffort(fn () => $owner->notify(new \App\Notifications\ActivityNotification(
                'Dosen menanggapi komentar PDF Anda: "'.mb_strimwidth($validated['reply'], 0, 120, '…').'"',
                route('logbook.pdf-viewer', $comment->entry).'#highlight-'.$comment->id,
                'Balasan Komentar PDF',
            )));
        }

        $comment->load('replies.user', 'entry.mahasiswaTa.mahasiswa');

        return response()->json([
            'ok' => true,
            'reply' => $comment->reply,
            'replies' => $comment->repliesForViewer(),
            'resolution_status' => $comment->resolution_status,
        ]);
    }

    /**
     * Ubah isi komentar anotasi. Hanya penulisnya dan hanya selama entri
     * masih bisa diubah (draft / revisi berjalan) — sejajar aturan hapus
     * milik non-reviewer. Balasan dan status tidak ikut berubah.
     */
    public function update(Request $request, PdfComment $comment): JsonResponse
    {
        $this->authorize('view', $comment->entry);
        abort_unless($request->user()->id === $comment->user_id, 403, 'Hanya penulis komentar yang dapat mengubahnya.');
        abort_unless($request->user()->can('update', $comment->entry), 403, 'Entri sudah tidak bisa diubah.');

        $validated = $request->validate([
            'comment' => ['required', 'string', 'max:2000'],
        ]);
        $text = trim($validated['comment']);
        $service = app(\App\Services\Logbook\LogbookEvidenceService::class);

        $result = \Illuminate\Support\Facades\DB::transaction(function () use ($comment, $text, $service) {
            $entry = \App\Models\LogbookEntry::whereKey($comment->logbook_entry_id)->lockForUpdate()->firstOrFail();
            $fresh = PdfComment::whereKey($comment->id)->lockForUpdate()->firstOrFail();

            $fresh->syncText($text);
            $fresh->save();

            $row = null;
            if ($fresh->file_type === PdfComment::FILE_TYPE_DRAFT) {
                $memberIds = $service->memberIds($entry);
                $isStudentEvidence = in_array((int) $fresh->user_id, $memberIds, true)
                    && ! ($fresh->user?->isDosen() ?? false);
                if ($isStudentEvidence) {
                    $rows = array_values(array_filter($entry->riwayat_perbaikan ?? [], 'is_array'));
                    $changed = false;
                    foreach ($rows as $i => $row) {
                        if ((int) ($row['anotasi_comment_id'] ?? 0) === (int) $fresh->id) {
                            $rows[$i]['perbaikan'] = $text;
                            $row = $rows[$i];
                            $changed = true;
                        }
                    }
                    if ($changed) {
                        $entry->update([
                            'riwayat_perbaikan' => $rows,
                            'content_version' => ((int) ($entry->content_version ?? 1)) + 1,
                        ]);
                    }
                }
            }

            return ['comment' => $fresh, 'entry' => $entry->fresh(), 'row' => $row];
        });

        return response()->json([
            'ok' => true,
            'comment' => $result['comment']->comment,
            'payload' => $result['comment']->payload,
            'content_version' => (int) ($result['entry']->content_version ?? 1),
            'row' => $result['row'] ? $service->publicRow($result['row']) : null,
        ]);
    }

    public function destroy(Request $request, PdfComment $comment): JsonResponse
    {
        $this->authorize('view', $comment->entry);

        $service = app(\App\Services\Logbook\LogbookEvidenceService::class);
        $entry = $comment->entry;
        $memberIds = $entry ? $service->memberIds($entry) : [];
        $isStudentAnnotation = $comment->file_type === PdfComment::FILE_TYPE_DRAFT
            && in_array((int) $comment->user_id, $memberIds, true);
        if ($isStudentAnnotation && $entry && ! $entry->isEditable()) {
            abort(403, 'Bukti yang sudah terkirim tidak dapat dihapus.');
        }

        // Hanya pembuat komentar atau dosen pembimbing/reviewer entri ini yang boleh menghapus.
        $isReviewer = app(LogbookEntryPolicy::class)->isReviewer($request->user(), $entry);
        if ($request->user()->id !== $comment->user_id && ! $isReviewer) {
            abort(403);
        }

        $commentId = $comment->id;
        \Illuminate\Support\Facades\DB::transaction(function () use ($comment, $entry, $commentId, $isStudentAnnotation) {
            $comment->delete();
            if (! $entry) {
                return;
            }
            $fresh = \App\Models\LogbookEntry::whereKey($entry->id)->lockForUpdate()->first();
            if (! $fresh) {
                return;
            }
            $rows = array_values(array_filter($fresh->riwayat_perbaikan ?? [], 'is_array'));
            $changed = false;
            if ($isStudentAnnotation) {
                // Hapus kartu yang terhubung ke bukti mahasiswa yang dihapus;
                // sumber masukan dosen tidak disentuh.
                $filtered = array_values(array_filter($rows, function ($row) use ($commentId) {
                    return ! ((int) ($row['anotasi_comment_id'] ?? 0) === $commentId
                        || (int) ($row['komentar_comment_id'] ?? 0) === $commentId);
                }));
                $changed = count($filtered) !== count($rows);
                $rows = $filtered;
            } else {
                // Komentar dosen (sumber masukan) dihapus: teks kartu tetap,
                // hanya tautan sumber yang dilepas.
                foreach ($rows as $i => $row) {
                    if ((int) ($row['komentar_comment_id'] ?? 0) === $commentId) {
                        unset($rows[$i]['komentar_comment_id']);
                        $changed = true;
                    }
                }
            }
            if ($changed) {
                $fresh->update([
                    'riwayat_perbaikan' => $rows ?: null,
                    'content_version' => ((int) ($fresh->content_version ?? 1)) + 1,
                ]);
            }
        });

        return response()->json(['ok' => true]);
    }
}
