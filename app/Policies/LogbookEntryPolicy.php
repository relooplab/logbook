<?php

namespace App\Policies;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\User;

class LogbookEntryPolicy
{
    /**
     * Dosen yang berhak mereview entri ini:
     *   1. pembimbing 1 / pembimbing 2 program,
     *   2. dosen reviewer yang tersimpan di entri (`dosen_id`) — termasuk
     *      penerima revisi yang dipilih mahasiswa (bisa dosen penguji),
     *   3. penerima revisi dari entri anak (agar penguji penerima revisi tetap
     *      bisa menindaklanjuti komentar pada entri induk).
     * `dosen_id` entri revisi lama berisi pembimbing, sehingga perilakunya sama.
     */
    private function reviewerIds(?MahasiswaTa $ta, LogbookEntry $entry): array
    {
        $ids = [];
        if ($ta) {
            if ($ta->pembimbing_1_id) {
                $ids[] = $ta->pembimbing_1_id;
            }
            if ($ta->pembimbing_2_id) {
                $ids[] = $ta->pembimbing_2_id;
            }
        }
        if ($entry->dosen_id) {
            $ids[] = $entry->dosen_id;
        } elseif ($entry->parent_entry_id && $entry->parentEntry?->dosen_id) {
            $ids[] = $entry->parentEntry->dosen_id;
        }

        // Penerima revisi anak yang sudah dikirim (antrean perbaikan yang
        // ditujukan ke dosen ini); draf anak belum dikirim belum menjadi
        // kewenangan reviewer entri induk.
        if ($entry->exists) {
            foreach ($entry->revisionChildren()->excludeUnsentDrafts()->pluck('dosen_id') as $childDosenId) {
                if ($childDosenId) {
                    $ids[] = $childDosenId;
                }
            }
        }

        return array_values(array_unique(array_filter($ids)));
    }

    /** @return array<int,int> */
    private function draftChildRecipientIds(LogbookEntry $entry): array
    {
        return $entry->revisionChildren()
            ->whereNull('submitted_at')
            ->where(function ($q) {
                $q->where('status', LogbookEntry::STATUS_DRAFT)
                    ->orWhere(function ($q) {
                        $q->where('status', LogbookEntry::STATUS_REVISION_IN_PROGRESS)
                            ->where('jenis', LogbookEntry::JENIS_REVISI);
                    });
            })
            ->pluck('dosen_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /** Rantai catatan seminar hanya diputuskan dosen pemberi catatannya. */
    private function allowsDecisionBy(User $user, LogbookEntry $entry): bool
    {
        $only = $entry->exclusiveReviewerId();

        return $only === null || $only === (int) $user->id;
    }

    /**
     * Mahasiswa pemilik/anggota program (termasuk anggota kelompok KP).
     */
    public function owner(User $user, LogbookEntry $entry): bool
    {
        return $entry->mahasiswaTa?->isMember($user) ?? false;
    }

    public function create(User $user, ?MahasiswaTa $ta = null): bool
    {
        if (!$user->isMahasiswa()) {
            return false;
        }

        // Mahasiswa boleh membuat logbook pada program aktif ATAU program yang
        // masih menunggu persetujuan dosen (fase pending) — akses semua menu
        // segera setelah memilih dosen.
        return $ta
            ? $ta->isMember($user) && in_array($ta->status_ta, [MahasiswaTa::STATUS_AKTIF, MahasiswaTa::STATUS_PENDING_APPROVAL], true)
            : $user->mahasiswaPrograms()
                ->whereIn('status_ta', [MahasiswaTa::STATUS_AKTIF, MahasiswaTa::STATUS_PENDING_APPROVAL])
                ->exists();
    }

    public function view(User $user, LogbookEntry $entry): bool
    {
        if ($this->owner($user, $entry)) {
            return true;
        }

        // Draf belum dikirim tidak terlihat oleh dosen lewat alamat mana pun.
        if ($user->isDosen() && $entry->isUnsentDraft()) {
            return false;
        }

        // Dosen pembimbing/penguji langsung (penguji pada program yang sama).
        if (in_array($user->id, $this->reviewerIds($entry->mahasiswaTa, $entry), true)) {
            return true;
        }

        // Dosen penguji resmi program (pembimbing_1/2 atau penguji_1/2).
        if ($user->isDosen() && $entry->mahasiswaTa?->isPenguji($user)) {
            return true;
        }

        // Dosen yang hanya dipilih sebagai penerima draf anak yang belum
        // dikirim tidak memperoleh akses ke entri induk.
        if ($user->isDosen() && $entry->exists
            && in_array((int) $user->id, $this->draftChildRecipientIds($entry), true)) {
            return false;
        }

        // Dosen lain yang punya hubungan langsung dengan pembimbing
        // (TA bersama atau grup yang sama) dapat melihat entri.
        if ($user->isDosen()) {
            foreach ($this->reviewerIds($entry->mahasiswaTa, $entry) as $pembimbingId) {
                if ($pembimbing = User::find($pembimbingId)) {
                    if ($user->hasDirectRelation($pembimbing)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    public function update(User $user, LogbookEntry $entry): bool
    {
        return $this->owner($user, $entry)
            && $entry->isEditable()
            && in_array($entry->mahasiswaTa?->status_ta, [MahasiswaTa::STATUS_AKTIF, MahasiswaTa::STATUS_PENDING_APPROVAL], true);
    }

    public function submit(User $user, LogbookEntry $entry): bool
    {
        return $this->owner($user, $entry)
            && $entry->isEditable()
            && in_array($entry->mahasiswaTa?->status_ta, [MahasiswaTa::STATUS_AKTIF, MahasiswaTa::STATUS_PENDING_APPROVAL], true);
    }

    /**
     * Dosen reviewer entri (pembimbing, atau penerima revisi yang dipilih
     * mahasiswa — termasuk penguji) berhak mereview.
     */
    public function review(User $user, LogbookEntry $entry): bool
    {
        return $user->isDosen()
            && $this->allowsDecisionBy($user, $entry)
            && ! $entry->isUnsentDraft()
            && $entry->status === LogbookEntry::STATUS_SUBMITTED
            && in_array($user->id, $this->reviewerIds($entry->mahasiswaTa, $entry), true);
    }

    /**
     * Dosen reviewer boleh membuka kembali entri yang sudah disetujui
     * (baik untuk dibatalkan ke menunggu-review maupun diminta revisi lagi).
     */
    public function reopen(User $user, LogbookEntry $entry): bool
    {
        return $user->isDosen()
            && $this->allowsDecisionBy($user, $entry)
            && ! $entry->isUnsentDraft()
            && $entry->status === LogbookEntry::STATUS_APPROVED
            && in_array($user->id, $this->reviewerIds($entry->mahasiswaTa, $entry), true);
    }

    /**
     * Dosen yang benar reviewer entri ini (tanpa syarat status), dipakai untuk
     * aksi seperti resolve/hapus komentar PDF. Lebih sempit dari 'view' (yang
     * juga mencakup dosen cross-link grup).
     */
    public function isReviewer(User $user, LogbookEntry $entry): bool
    {
        return $user->isDosen()
            && $this->allowsDecisionBy($user, $entry)
            && ! $entry->isUnsentDraft()
            && in_array($user->id, $this->reviewerIds($entry->mahasiswaTa, $entry), true);
    }

    /** Dosen pembimbing, penguji, atau penerima entri ini (termasuk yang belum dikirim). */
    public function assignedDosen(User $user, LogbookEntry $entry): bool
    {
        return in_array($user->id, $this->reviewerIds($entry->mahasiswaTa, $entry), true)
            || ($entry->mahasiswaTa?->isPenguji($user) ?? false);
    }

    /**
     * Boleh menambah catatan PDF dan melihat draf catatan. Lebih sempit dari
     * view: rekan segrup boleh membaca entri, tetapi bukan pesertanya.
     */
    public function participates(User $user, LogbookEntry $entry): bool
    {
        return $user->isDosen()
            && ! $entry->isUnsentDraft()
            && $this->assignedDosen($user, $entry);
    }

    /**
     * Boleh menambah/menghapus action item: mahasiswa pemilik (owner) ATAU
     * dosen reviewer. Pemilik tetap satu-satunya yang boleh toggle status
     * selesai (lihat policy update).
     */
    public function manageActionItems(User $user, LogbookEntry $entry): bool
    {
        return $this->owner($user, $entry) || $this->isReviewer($user, $entry);
    }

    public function delete(User $user, LogbookEntry $entry): bool
    {
        return $this->owner($user, $entry);
    }
}
