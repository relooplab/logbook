<?php

namespace App\Services;

use App\Models\MahasiswaTa;
use App\Models\User;
use App\Notifications\ActivityNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Satu pintu untuk menandai program selesai (fase akhir) dan membatalkannya.
 *
 * Dua jalan menuju selesai:
 * - otomatis, saat pembimbing menyetujui item finalisasi terakhir
 *   (`SELESAI_FINALISASI`, dipanggil FinalizationController);
 * - ditetapkan dosen pembimbing ATAU penguji program, walau finalisasi belum
 *   lengkap (`SELESAI_DITETAPKAN`, wajib alasan bila finalisasi belum lengkap).
 *
 * Pembimbing dan penguji yang sama juga boleh membatalkan status selesai.
 */
class TaCompletionService
{
    /** Dosen pembimbing (P1/P2) atau penguji (1/2) program aktif. */
    public function canSetSelesai(User $user, MahasiswaTa $ta): bool
    {
        return $user->isDosen()
            && $ta->status_ta === MahasiswaTa::STATUS_AKTIF
            && ($ta->isPembimbing($user) || $ta->isPenguji($user));
    }

    /** Finalisasi lengkap (semua item disetujui) — penetapan tanpa alasan diperbolehkan. */
    public function finalizationComplete(MahasiswaTa $ta): bool
    {
        return (bool) $ta->finalization?->allItemsApproved();
    }

    public function markSelesai(MahasiswaTa $ta, ?User $by, string $cara, ?string $catatan = null): void
    {
        if ($ta->isFinalFase()) {
            return;
        }

        $old = $ta->faseLabel();

        DB::transaction(function () use ($ta, $by, $cara, $catatan) {
            $ta->update([
                'fase' => $ta->finalFaseKey(),
                'selesai_at' => now(),
                'selesai_oleh_id' => $by?->id,
                'selesai_cara' => $cara,
                'selesai_catatan' => filled($catatan) ? trim($catatan) : null,
            ]);
        });

        $this->audit('Program ditandai selesai', $ta, $by, [
            'dari' => $old,
            'cara' => $cara,
            'catatan' => $catatan,
        ]);

        $jenis = $ta->jenisLabel();
        $message = $cara === MahasiswaTa::SELESAI_DITETAPKAN
            ? "{$jenis} Anda ditetapkan selesai oleh {$by?->name}."
            : "Semua berkas finalisasi disetujui. {$jenis} Anda kini berstatus Selesai.";
        $this->notifyStudents($ta, $message, "{$jenis} selesai");
    }

    /** Kembalikan program ke fase sebelum akhir (TA: sidang, KP: seminar_kp). */
    public function revert(MahasiswaTa $ta, User $by, ?string $catatan = null): void
    {
        if (! $ta->isFinalFase()) {
            return;
        }

        DB::transaction(function () use ($ta) {
            $ta->update([
                'fase' => $ta->preFinalFaseKey(),
                'selesai_at' => null,
                'selesai_oleh_id' => null,
                'selesai_cara' => null,
                'selesai_catatan' => null,
            ]);
        });

        $this->audit('Status selesai dibatalkan', $ta, $by, ['catatan' => $catatan]);

        $jenis = $ta->jenisLabel();
        $this->notifyStudents(
            $ta,
            "Status selesai {$jenis} Anda dibatalkan oleh {$by->name}".(filled($catatan) ? ': '.trim($catatan) : '.'),
            "Status {$jenis} diperbarui"
        );
    }

    private function notifyStudents(MahasiswaTa $ta, string $message, string $subject): void
    {
        $students = collect([$ta->mahasiswa])->merge($ta->members)->filter()->unique('id');
        foreach ($students as $student) {
            try {
                $student->notify(new ActivityNotification($message, route('dashboard'), $subject));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    private function audit(string $event, MahasiswaTa $ta, ?User $by, array $extra): void
    {
        Log::channel('audit')->info($event, [
            'mahasiswa_ta_id' => $ta->id,
            'jenis' => $ta->jenis,
            'mahasiswa' => $ta->mahasiswa?->name,
            'oleh' => $by ? $by->name.' ('.$by->id.')' : 'sistem',
        ] + $extra);
    }
}
