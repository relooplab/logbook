<?php

namespace App\Events;

use App\Models\LogbookEntry;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

class EntryStatusChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** Pengguna yang memicu perubahan; layarnya sendiri tidak perlu diberi tahu. */
    public ?int $pelakuId;

    public function __construct(
        public LogbookEntry $entry,
        public string $message,
    ) {
        $this->pelakuId = auth()->id();
    }

    public function broadcastOn(): array
    {
        $channels = [];
        $ownerId = $this->entry->mahasiswaTa?->user_id;
        if ($ownerId) {
            $channels[] = new PrivateChannel('user.'.$ownerId);
        }
        $dosen = $this->entry->reviewDosen();
        if ($dosen) {
            $channels[] = new PrivateChannel('user.'.$dosen->id);
        }

        return $channels;
    }

    /** Cukup untuk toast; data entri tidak ikut dikirim (batas ukuran Reverb). */
    public function broadcastWith(): array
    {
        return [
            'logbook_entry_id' => $this->entry->id,
            'message' => Str::limit($this->message, 160),
            'pelaku_id' => $this->pelakuId,
        ];
    }

    public function broadcastAs(): string
    {
        return 'entry.status.changed';
    }
}
