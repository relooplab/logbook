<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinalizationDecision extends Model
{
    public const ACTION_APPROVED = 'approved';

    public const ACTION_REJECTED = 'rejected';

    public const ACTION_REVISION_REQUESTED = 'revision_requested';

    /** Pemberi persetujuan menarik persetujuannya; berkas kembali menunggu keputusan. */
    public const ACTION_APPROVAL_WITHDRAWN = 'approval_withdrawn';

    protected $fillable = ['finalization_id', 'item', 'user_id', 'pelaku_nama', 'action', 'alasan', 'berkas_sha256'];

    /** Nama pelaku saat keputusan dibuat; fallback relasi user untuk data legacy. */
    public function actorName(): string
    {
        if (filled($this->pelaku_nama)) {
            return (string) $this->pelaku_nama;
        }

        $name = $this->user?->name;

        return filled($name) ? (string) $name : 'Dosen';
    }

    public function finalization(): BelongsTo
    {
        return $this->belongsTo(ThesisFinalization::class, 'finalization_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
