<?php

namespace App\Events;

use App\Models\LogbookEntry;
use App\Models\PdfComment;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PdfCommentCreated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public PdfComment $comment,
    ) {
    }

    public function broadcastOn(): array
    {
        $channels = [];
        $isDraft = $this->comment->getAttribute('published_at') === null;
        $entry = $this->comment->entry;
        $ownerId = $entry?->mahasiswaTa?->user_id;
        if ($ownerId && (! $isDraft || $this->isDosenOrAdmin($ownerId))) {
            $channels[] = new PrivateChannel('user.'.$ownerId);
        }
        $dosen = $entry?->reviewDosen();
        if ($dosen && (! $isDraft || $dosen->isDosen() || $dosen->isAdmin())) {
            $channels[] = new PrivateChannel('user.'.$dosen->id);
        }

        return $channels;
    }

    private function isDosenOrAdmin(int $userId): bool
    {
        $user = \App\Models\User::find($userId);

        return $user !== null && ($user->isDosen() || $user->isAdmin());
    }

    /**
     * Hanya sinyal: layar cukup tahu ada komentar baru. Tanpa ini seluruh model
     * beserta relasinya ikut terkirim dan melewati batas ukuran Reverb.
     */
    public function broadcastWith(): array
    {
        return [
            'comment_id' => $this->comment->id,
            'logbook_entry_id' => $this->comment->logbook_entry_id,
            'pelaku_id' => $this->comment->user_id,
        ];
    }

    public function broadcastAs(): string
    {
        return 'pdf.comment.created';
    }
}
