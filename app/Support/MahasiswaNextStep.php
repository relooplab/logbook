<?php

namespace App\Support;

use App\Models\MahasiswaTa;

/**
 * Menentukan SATU langkah berikutnya yang ditonjolkan di dashboard mahasiswa.
 *
 * Dashboard hanya punya satu tombol utama; kelas ini memilih kondisi paling
 * mendesak sesuai urutan prioritas di bawah. Hal lain yang juga tertunda
 * tetap tampil di kartu "Perlu Tindakan", tetapi tidak sebagai tombol utama.
 *
 * Tanpa program (atau program ditolak): lengkapi profil → pilih dosen → status akun.
 * Dengan program: revisi → menunggu persetujuan → selesai → nonaktif →
 * milestone seminar/sidang → data wajib (judul/tempat KP) → buat sesi.
 */
final class MahasiswaNextStep
{
    public const PROFILE = 'profile';

    public const SELECT_DOSEN = 'select_dosen';

    public const NO_PROGRAM = 'no_program';

    public const REVISION = 'revision';

    public const PENDING_APPROVAL = 'pending_approval';

    public const MISSING_DETAIL = 'missing_detail';

    public const FINISHED = 'finished';

    public const INACTIVE = 'inactive';

    public const SEMINAR = 'seminar';

    public const SESSION = 'session';

    /** Tahap penyelesaian: bahan sidang sudah dikirim, program belum di fase akhir. */
    public const COMPLETION = 'completion';

    /** Langkah yang termasuk tahap awal (belum ada program yang berjalan). */
    public const ONBOARDING = [self::PROFILE, self::SELECT_DOSEN, self::NO_PROGRAM, self::PENDING_APPROVAL];

    public static function resolve(
        ?MahasiswaTa $ta,
        bool $profileIncomplete,
        bool $selectDosen,
        bool $hasPendingRevision,
        bool $missingDetail,
        bool $seminarPhase,
        bool $completionStage = false,
    ): string {
        if (! $ta || $ta->status_ta === MahasiswaTa::STATUS_DITOLAK) {
            // Halaman Pilih Dosen menolak profil yang belum lengkap, jadi profil selalu lebih dulu.
            if ($profileIncomplete) {
                return self::PROFILE;
            }

            return $selectDosen ? self::SELECT_DOSEN : self::NO_PROGRAM;
        }

        // Tahap penyelesaian punya kartu sendiri (jalur + satu fokus) yang sudah
        // memprioritaskan revisi, jadi didahulukan dari revisi dan milestone sidang.
        if ($completionStage && ! self::isFinalPhase($ta)) {
            return self::COMPLETION;
        }

        if ($hasPendingRevision) {
            return self::REVISION;
        }

        if ($ta->status_ta === MahasiswaTa::STATUS_PENDING_APPROVAL) {
            return self::PENDING_APPROVAL;
        }

        if ($ta->status_ta === MahasiswaTa::STATUS_TAMAT || self::isFinalPhase($ta)) {
            return self::FINISHED;
        }

        if ($ta->status_ta === MahasiswaTa::STATUS_NONAKTIF) {
            return self::INACTIVE;
        }

        // Milestone berjadwal lebih mendesak daripada kelengkapan data; data wajib
        // yang kosong tetap tampil di kartu "Perlu Tindakan".
        if ($seminarPhase) {
            return self::SEMINAR;
        }

        return $missingDetail ? self::MISSING_DETAIL : self::SESSION;
    }

    public static function isOnboarding(string $step): bool
    {
        return in_array($step, self::ONBOARDING, true);
    }

    /** Fase terakhir perjalanan (TA: achievement, KP: selesai). */
    public static function isFinalPhase(MahasiswaTa $ta): bool
    {
        $keys = array_keys($ta->isKp() ? MahasiswaTa::FASES_KP : MahasiswaTa::FASES);

        return $ta->fase === end($keys);
    }
}
