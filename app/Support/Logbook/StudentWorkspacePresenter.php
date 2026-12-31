<?php

namespace App\Support\Logbook;

use App\Models\LogbookEntry;
use App\Models\PdfComment;
use App\Models\User;
use App\Services\Logbook\LogbookEvidenceService;
use App\Services\Logbook\ReviewRoundService;

/**
 * Menyusun konfigurasi aman untuk ruang kerja mahasiswa (React) dari
 * proyeksi server yang sudah ada. Tidak menghitung ulang aturan kelengkapan:
 * summary/points/documents berasal dari ReviewRoundService::projection().
 */
class StudentWorkspacePresenter
{
    public function __construct(
        private ReviewRoundService $rounds,
        private LogbookEvidenceService $evidence,
    ) {
    }

    public function configFor(LogbookEntry $entry, User $user): array
    {
        $entry = $entry->fresh() ?? $entry;
        $entry->loadMissing('mahasiswaTa', 'parentEntry');
        $parentEntry = $entry->parentEntry;

        $projection = $this->rounds->projection($entry, $user);
        $mode = $entry->jenis === LogbookEntry::JENIS_REVISI || $entry->parent_entry_id
            ? 'revision'
            : 'logbook';
        $canEdit = $user->can('update', $entry) && $entry->isEditable() && $entry->submitted_at === null;
        $isProgramOwner = $entry->mahasiswaTa !== null
            && (int) $entry->mahasiswaTa->user_id === (int) $user->id;
        $rows = $this->evidence->publicRows($entry, null, $user);
        $currentVersion = $this->evidence->currentFileVersion($entry);

        $memberIds = $this->evidence->memberIds($entry);
        $commentQuery = $entry->comments()
            ->visibleTo($user)
            ->fileType(PdfComment::FILE_TYPE_DRAFT)
            ->with([
                'user',
                'replies' => fn ($q) => $q->visibleTo($user)->with('user'),
            ]);
        $commentQuery = $this->evidence->filterCommentsForVersion($commentQuery, $entry, $currentVersion, PdfComment::FILE_TYPE_DRAFT);
        $comments = $commentQuery->orderBy('id')->get()
            ->filter(fn (PdfComment $c) => in_array((int) $c->user_id, $memberIds, true)
                || ($c->user?->isDosen() ?? false))
            ->values();

        $rowsByAnnotation = [];
        foreach ($rows as $row) {
            if (! empty($row['anotasi_comment_id'])) {
                $rowsByAnnotation[(int) $row['anotasi_comment_id']] = $row;
            }
        }

        $annotations = $comments->map(function (PdfComment $c) use ($rowsByAnnotation, $user) {
            $status = $c->resolution_status ?: ($c->is_resolved ? PdfComment::STATUS_RESOLVED : PdfComment::STATUS_OPEN);
            $payload = $this->evidence->viewerPayload($c);
            if (is_array($payload) && isset($payload['body'][0]) && is_array($payload['body'][0])) {
                $payload['body'][0]['value'] = $c->comment;
                $payload['body'][0]['resolved'] = $status === PdfComment::STATUS_RESOLVED;
                $payload['body'][0]['resolution_status'] = $status;
            } else {
                $payload = $c->buildPayloadFromColumns();
            }

            return [
                'id' => (int) $c->id,
                'user' => $c->user ? ['id' => (int) $c->user->id, 'name' => $c->user->name] : null,
                'file_type' => $c->file_type,
                'comment' => (string) $c->comment,
                'file_version' => $c->file_version !== null ? (int) $c->file_version : null,
                'payload' => $payload,
                'resolution_status' => $status,
                'reply' => (string) ($c->reply ?? ''),
                'replies' => method_exists($c, 'repliesForViewer') ? $c->repliesForViewer($user) : [],
                'is_dosen' => (bool) ($c->user?->isDosen() ?? false),
                'created_at' => $c->created_at?->toIso8601String(),
                'row' => $rowsByAnnotation[(int) $c->id] ?? null,
            ];
        })->values()->all();

        $legacyRequest = null;
        $source = $this->rounds->obligationEntry($entry);
        if ($source
            && $user->can('view', $source)
            && $this->rounds->hasLegacyRequest($entry)) {
            $legacyRequest = [
                'source_entry_id' => (int) $source->id,
                'text' => (string) $source->feedback_dosen,
                'author_name' => $source->reviewDosen()?->name,
                'reviewed_at' => $source->reviewed_at?->toIso8601String(),
                'viewer_url' => filled($source->lampiran_path)
                    ? route('logbook.pdf-viewer', [
                        'logbook' => $source,
                        'v' => (int) ($source->file_version ?? 1),
                    ])
                    : null,
            ];
        }

        return [
            'mode' => $mode,
            'canEdit' => $canEdit,
            'isProgramOwner' => $isProgramOwner,
            'hasFile' => filled($entry->lampiran_path),
            'parentPdf' => ($mode === 'revision' && $parentEntry && filled($parentEntry->lampiran_path))
                ? route('logbook.pdf', ['logbook' => $parentEntry, 'v' => (int) ($parentEntry->file_version ?? 1)])
                : null,
            'parentFileName' => ($mode === 'revision' && $parentEntry)
                ? ($parentEntry->lampiran_original_name ?: 'Berkas sebelumnya.pdf')
                : null,
            'legacyRequest' => $legacyRequest,
            'display' => [
                'fileName' => $entry->lampiran_original_name
                    ?: ($mode === 'revision' ? 'Revisi.pdf' : 'Logbook.pdf'),
                'title' => $mode === 'revision' ? 'Revisi' : 'Logbook',
            ],
            'entryId' => (int) $entry->id,
            'entry' => $projection['entry'],
            'summary' => $projection['summary'],
            'points' => $projection['points'],
            'documents' => $projection['documents'],
            'rows' => $rows,
            'annotations' => $annotations,
            'form' => [
                'tanggal_bimbingan' => $entry->tanggal_bimbingan?->format('Y-m-d'),
                'topik' => $entry->topik,
                'tanggal_pengiriman' => $entry->tanggal_pengiriman?->format('Y-m-d'),
                'progres_kendala' => $entry->progres_kendala,
            ],
            'viewer' => [
                'csrf' => csrf_token(),
                'userId' => (int) $user->id,
                'locale' => 'id',
                'urls' => [
                    'reviewData' => route('logbook.review-data', $entry),
                    'workspaceData' => route('logbook.workspace-data', $entry),
                    'comments' => route('logbook.pdf.comments', $entry),
                    'storeComment' => route('logbook.pdf.store-comment', $entry),
                    'updateComment' => url('/pdf-comments/{id}'),
                    'deleteComment' => url('/pdf-comments/{id}'),
                    'resolveComment' => url('/pdf-comments/{id}/resolve'),
                    'replyComment' => url('/pdf-comments/{id}/reply'),
                    'draft' => $entry->jenis === LogbookEntry::JENIS_REVISI
                        ? route('logbook.store-revisi-draft')
                        : route('logbook.store-draft'),
                    'submit' => route('logbook.submit', $entry),
                    'pull' => route('logbook.annotations.pull', $entry),
                    'viewer' => route('logbook.pdf-viewer', $entry),
                    'show' => route('logbook.show', $entry),
                    'edit' => route('logbook.edit', $entry),
                    'update' => route('logbook.update', $entry),
                    'pdf' => filled($entry->lampiran_path)
                        ? route('logbook.pdf', ['logbook' => $entry, 'v' => (int) ($entry->file_version ?? 1)])
                        : null,
                    'burn' => route('logbook.pdf.burn', ['logbook' => $entry, 'type' => '__TYPE__']),
                ],
            ],
        ];
    }
}
