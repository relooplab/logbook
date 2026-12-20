<?php

namespace App\Services\Logbook;

use App\Models\LogbookEntry;
use Illuminate\Validation\ValidationException;

/**
 * Satu sumber aturan integritas rantai revisi: induk harus kiriman yang
 * pernah diminta revisi, bukan draf belum terkirim, bukan diri sendiri,
 * dan tidak membentuk siklus.
 */
class RevisionChain
{
    public const MAX_DEPTH = 25;

    public const PARENT_INVALID_MESSAGE = 'Entri yang dipilih tidak bisa dijawab (bukan milik program atau statusnya tidak meminta revisi).';

    /**
     * Induk sah = status revisi/revision_in_progress DAN sudah pernah dikirim.
     * Legacy sah: status `revisi` dengan submitted_at kosong tetap diterima.
     * Anak revisi draf (`revision_in_progress` + submitted_at null) ditolak.
     */
    public static function isValidParent(LogbookEntry $parent): bool
    {
        if (! in_array($parent->status, [LogbookEntry::STATUS_REVISI, LogbookEntry::STATUS_REVISION_IN_PROGRESS], true)) {
            return false;
        }

        // Anak revisi yang belum terkirim selalu berstatus revision_in_progress
        // dengan submitted_at kosong. Legacy sah: induk `jenis=logbook` yang
        // berstatus revisi dengan timestamp historis kosong tetap diterima.
        if ($parent->status === LogbookEntry::STATUS_REVISION_IN_PROGRESS
            && $parent->submitted_at === null
            && $parent->jenis === LogbookEntry::JENIS_REVISI) {
            return false;
        }

        return true;
    }

    public static function expectedRound(?LogbookEntry $parent): ?int
    {
        if (! $parent) {
            return null;
        }

        return ((int) ($parent->revision_round ?? 0)) + 1;
    }

    public static function fail(string $message): never
    {
        throw ValidationException::withMessages(['parent_entry_id' => $message]);
    }

    /** Penelusuran naik terbatas; berhenti pada siklus / rantai terlalu panjang. */
    public static function assertNoCycle(LogbookEntry $child, LogbookEntry $parent, int $programId): void
    {
        $seen = [];
        $cursor = $parent;
        $depth = 0;

        while ($cursor) {
            $id = (int) $cursor->id;
            if ($id === (int) $child->id) {
                self::fail('Hubungan revisi membentuk siklus dan tidak bisa disimpan.');
            }
            if (isset($seen[$id])) {
                self::fail('Rantai revisi membentuk siklus dan tidak bisa disimpan.');
            }
            $seen[$id] = true;

            if (++$depth > self::MAX_DEPTH) {
                self::fail('Rantai revisi terlalu panjang untuk diverifikasi.');
            }

            if (! $cursor->parent_entry_id) {
                break;
            }

            $next = LogbookEntry::whereKey($cursor->parent_entry_id)->first();
            if (! $next) {
                self::fail('Rantai revisi tidak lengkap dan tidak bisa diverifikasi.');
            }
            if ((int) $next->mahasiswa_ta_id !== $programId) {
                self::fail(self::PARENT_INVALID_MESSAGE);
            }
            $cursor = $next;
        }
    }

    /**
     * Validasi penuh induk terhadap calon anak (draf atau kiriman).
     * $child->revision_round yang sudah terisi (bukan 0/null) wajib = induk + 1.
     */
    public static function assertParentEligible(LogbookEntry $child, LogbookEntry $parent, int $programId): void
    {
        if ((int) $child->id === (int) $parent->id) {
            self::fail('Entri tidak bisa menjadi induk dirinya sendiri.');
        }
        if ((int) $parent->mahasiswa_ta_id !== $programId) {
            self::fail(self::PARENT_INVALID_MESSAGE);
        }
        if (! self::isValidParent($parent)) {
            self::fail(self::PARENT_INVALID_MESSAGE);
        }

        self::assertNoCycle($child, $parent, $programId);

        $expected = self::expectedRound($parent);
        if ($expected > LogbookEntry::MAX_REVISION_ROUND) {
            self::fail('Entri ini sudah mencapai batas maksimal '.LogbookEntry::MAX_REVISION_ROUND.' sesi revisi.');
        }
        $current = $child->revision_round;
        if ($current !== null && (int) $current !== 0 && (int) $current !== (int) $expected) {
            self::fail('Putaran revisi tidak sesuai dengan entri induk.');
        }
    }
}
