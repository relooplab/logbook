<?php

namespace App\Services;

use App\Models\MahasiswaTa;
use App\Models\ThesisFinalization;
use App\Models\User;
use App\Notifications\FinalizationReviewRequested;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Pengingat finalisasi manual (mahasiswa) dan otomatis (scheduler per jam).
 *
 * Aturan:
 * - lock selalu urut F (thesis_finalizations) lalu TA (mahasiswa_ta), lalu baca
 *   ulang status/keanggotaan/penerima di dalam transaksi;
 * - cooldown bersama 24 jam per program (last_reminded_at) untuk manual/otomatis;
 * - otomatis sekali per item submitted versi berjalan setelah >=72 jam
 *   (submitted_at, bukan updated_at); manual pada item >=72 jam menandai
 *   auto_reminded_at item itu agar tidak diingatkan otomatis lagi;
 * - item yang dikirim ke tiap penerima = irisan itemsAwaiting(reviewer) dengan
 *   batch item (manual: semua submitted; otomatis: item due);
 * - hanya dispatch notify yang benar-benar sukses yang dihitung; bila semua
 *   gagal, cooldown dan auto_reminded_at tidak ditulis; bila sebagian sukses,
 *   hanya item yang punya penerima sukses yang ditandai dan cooldown dicatat
 *   agar penerima sukses tidak dikirimi duplikat;
 * - jangan pernah mengirim untuk program nonaktif/Selesai atau item yang sudah
 *   diputuskan.
 */
class FinalizationReminderService
{
    public const COOLDOWN_HOURS = 24;

    public const AUTO_AFTER_HOURS = 72;

    /**
     * Kirim pengingat manual oleh mahasiswa anggota program aktif (bukan Selesai).
     * Mengembalikan jumlah dispatch sukses yang nyata.
     */
    public function remindManual(ThesisFinalization $finalization, User $user): int
    {
        return $this->remindManualResult($finalization, $user)['sent'];
    }

    /**
     * Sama seperti remindManual(), tetapi mengembalikan hitungan aktual untuk
     * pesan mahasiswa (sent/attempted/failed).
     *
     * @return array{sent: int, attempted: int, failed: int}
     */
    public function remindManualResult(ThesisFinalization $finalization, User $user): array
    {
        $result = ['sent' => 0, 'attempted' => 0, 'failed' => 0];

        DB::transaction(function () use ($finalization, $user, &$result) {
            [$locked, $ta] = $this->lockFinalizationAndTa($finalization->id);

            abort_unless(
                $user->isMahasiswa() && $ta->isMember($user),
                403,
                'Hanya mahasiswa anggota program aktif yang dapat mengirim pengingat finalisasi.'
            );
            abort_unless($ta->status_ta === MahasiswaTa::STATUS_AKTIF, 403, 'Program belum aktif.');
            abort_unless(
                ! $ta->isFinalFase(),
                403,
                'Program sudah berstatus Selesai; pengingat finalisasi tidak dapat dikirim.'
            );

            $now = now();
            $items = $this->submittedItems($locked, $ta);
            if ($items === []) {
                throw ValidationException::withMessages([
                    'finalization' => 'Belum ada berkas finalisasi yang menunggu persetujuan.',
                ]);
            }

            $deliveries = $this->deliveriesFor($locked, $ta, $items);
            if ($deliveries === []) {
                throw ValidationException::withMessages([
                    'finalization' => 'Belum ada dosen pembimbing atau penguji yang dapat diingatkan.',
                ]);
            }

            if ($this->inCooldown($locked, $now)) {
                throw ValidationException::withMessages([
                    'finalization' => 'Pengingat sudah dikirim untuk program ini dalam 24 jam terakhir.',
                ]);
            }

            $outcome = $this->dispatchDeliveries($locked, $ta, $deliveries, true);
            $result = [
                'sent' => $outcome['sent'],
                'attempted' => $outcome['attempted'],
                'failed' => $outcome['failed'],
            ];

            if ($outcome['sent'] === 0) {
                throw ValidationException::withMessages([
                    'finalization' => 'Pengingat finalisasi gagal dikirim ke semua dosen tujuan. Silakan coba lagi beberapa saat lagi.',
                ]);
            }

            $data = ['last_reminded_at' => $now];
            foreach ($items as $item) {
                if (in_array($item, $outcome['successful_items'], true)
                    && ! $locked->{$item.'_auto_reminded_at'}
                    && $this->isDueForAuto($locked, $item, $now)) {
                    // Pengingat manual untuk item >=72 jam dianggap memenuhi
                    // pengingat otomatis versi kiriman itu, hanya bila ada
                    // penerima yang benar-benar menerima item tersebut.
                    $data[$item.'_auto_reminded_at'] = $now;
                }
            }
            $locked->update($data);
        });

        return $result;
    }

    /**
     * Proses pengingat otomatis untuk semua program yang memenuhi syarat.
     * Satu notifikasi per program per dosen, berisi subset item due yang
     * benar-benar ditunggu dosen tersebut (grouped).
     *
     * @return array{programs: int, notifications: int, attempted: int, failed: int}
     */
    public function remindDue(): array
    {
        $cutoff = now()->subHours(self::AUTO_AFTER_HOURS);

        $candidateIds = ThesisFinalization::query()
            ->whereHas('mahasiswaTa', function ($q) {
                $finalTa = array_key_last(MahasiswaTa::FASES);
                $finalKp = array_key_last(MahasiswaTa::FASES_KP);
                $q->where('status_ta', MahasiswaTa::STATUS_AKTIF)
                    ->where(function ($w) use ($finalTa, $finalKp) {
                        $w->where(fn ($t) => $t->where('jenis', MahasiswaTa::JENIS_TA)->where('fase', '!=', $finalTa))
                            ->orWhere(fn ($t) => $t->where('jenis', MahasiswaTa::JENIS_KP)->where('fase', '!=', $finalKp));
                    });
            })
            ->where(function ($q) use ($cutoff) {
                foreach (ThesisFinalization::ITEMS_TA as $item) {
                    $q->orWhere(function ($w) use ($item, $cutoff) {
                        $w->where($item.'_status', ThesisFinalization::STATUS_SUBMITTED)
                            ->whereNotNull($item.'_submitted_at')
                            ->where($item.'_submitted_at', '<=', $cutoff)
                            ->whereNull($item.'_auto_reminded_at');
                    });
                }
            })
            ->orderBy('id')
            ->pluck('id');

        $result = ['programs' => 0, 'notifications' => 0, 'attempted' => 0, 'failed' => 0];

        foreach ($candidateIds as $id) {
            $outcome = DB::transaction(function () use ($id) {
                [$locked, $ta] = $this->lockFinalizationAndTa((int) $id);
                $now = now();

                // Baca ulang di dalam lock: status bisa berubah sejak query kandidat.
                if ($ta->status_ta !== MahasiswaTa::STATUS_AKTIF || $ta->isFinalFase()) {
                    return null;
                }
                if ($this->inCooldown($locked, $now)) {
                    return null;
                }

                $dueItems = [];
                foreach (ThesisFinalization::itemsFor($ta) as $item) {
                    if (! $this->isDueForAuto($locked, $item, $now)) {
                        continue;
                    }
                    $dueItems[] = $item;
                }
                if ($dueItems === []) {
                    return null;
                }

                $deliveries = $this->deliveriesFor($locked, $ta, $dueItems);
                if ($deliveries === []) {
                    return null;
                }

                $outcome = $this->dispatchDeliveries($locked, $ta, $deliveries, true);
                if ($outcome['sent'] === 0) {
                    // Tidak ada dispatch sukses: jangan konsumsi cooldown/auto.
                    return $outcome;
                }

                $data = ['last_reminded_at' => $now];
                foreach ($dueItems as $item) {
                    if (in_array($item, $outcome['successful_items'], true)) {
                        $data[$item.'_auto_reminded_at'] = $now;
                    }
                }
                $locked->update($data);

                return $outcome;
            });

            if ($outcome !== null) {
                $result['attempted'] += $outcome['attempted'];
                $result['failed'] += $outcome['failed'];
                $result['notifications'] += $outcome['sent'];
                if ($outcome['sent'] > 0) {
                    $result['programs']++;
                }
            }
        }

        return $result;
    }

    /**
     * Kunci F lalu TA (urutan tetap) dalam transaksi pemanggil.
     *
     * @return array{0: ThesisFinalization, 1: MahasiswaTa}
     */
    private function lockFinalizationAndTa(int $finalizationId): array
    {
        $finalization = ThesisFinalization::whereKey($finalizationId)->lockForUpdate()->firstOrFail();
        $ta = MahasiswaTa::whereKey($finalization->mahasiswa_ta_id)->lockForUpdate()->firstOrFail();
        $finalization->setRelation('mahasiswaTa', $ta);

        return [$finalization, $ta];
    }

    /** @return array<int, string> */
    private function submittedItems(ThesisFinalization $finalization, MahasiswaTa $ta): array
    {
        return array_values(array_filter(
            ThesisFinalization::itemsFor($ta),
            fn (string $item) => $finalization->{$item.'_status'} === ThesisFinalization::STATUS_SUBMITTED
        ));
    }

    /**
     * Susun daftar pengiriman per penerima: hanya reviewer aktual yang masih
     * menunggu item dalam batch, dengan subset item = irisan itemsAwaiting
     * reviewer dan batch item (bukan seluruh batch).
     *
     * @param  array<int, string>  $batchItems
     * @return array<int, array{reviewer: User, items: array<int, string>}>
     */
    private function deliveriesFor(ThesisFinalization $finalization, MahasiswaTa $ta, array $batchItems): array
    {
        $ta->load(['mahasiswa', 'pembimbing1', 'pembimbing2', 'penguji1', 'penguji2']);
        $finalization->setRelation('mahasiswaTa', $ta);
        $finalization->load('approvals');

        $deliveries = [];
        $seen = [];
        foreach ($finalization->reviewers() as $reviewer) {
            if (! $reviewer->isDosen() || ! filled($reviewer->email)) {
                continue;
            }
            $reviewerId = (int) $reviewer->id;
            if (isset($seen[$reviewerId])) {
                continue;
            }
            $seen[$reviewerId] = true;

            $awaiting = $finalization->itemsAwaiting($reviewer);
            if ($awaiting === []) {
                continue;
            }
            $items = array_values(array_intersect($batchItems, $awaiting));
            if ($items === []) {
                continue;
            }

            $deliveries[] = ['reviewer' => $reviewer, 'items' => $items];
        }

        return $deliveries;
    }

    private function inCooldown(ThesisFinalization $finalization, CarbonInterface $now): bool
    {
        $last = $finalization->last_reminded_at;

        return $last !== null && $last->gt($now->copy()->subHours(self::COOLDOWN_HOURS));
    }

    private function isDueForAuto(ThesisFinalization $finalization, string $item, CarbonInterface $now): bool
    {
        if ($finalization->{$item.'_status'} !== ThesisFinalization::STATUS_SUBMITTED) {
            return false;
        }
        if ($finalization->{$item.'_auto_reminded_at'}) {
            return false;
        }
        $submittedAt = $finalization->submittedAt($item);
        if ($submittedAt === null) {
            // Data legacy tanpa jejak waktu kirim: konservatif, tidak diingatkan otomatis.
            return false;
        }

        return $submittedAt->lessThanOrEqualTo($now->copy()->subHours(self::AUTO_AFTER_HOURS));
    }

    /**
     * Dispatch notifikasi per penerima dan hitung keberhasilan nyata. Kegagalan
     * satu penerima dicatat dan tidak menghentikan penerima/program lain.
     *
     * @param  array<int, array{reviewer: User, items: array<int, string>}>  $deliveries
     * @return array{sent: int, attempted: int, failed: int, successful_items: array<int, string>}
     */
    private function dispatchDeliveries(
        ThesisFinalization $finalization,
        MahasiswaTa $ta,
        array $deliveries,
        bool $reminder
    ): array {
        $ta->loadMissing('mahasiswa');
        $finalization->setRelation('mahasiswaTa', $ta);

        $result = ['sent' => 0, 'attempted' => 0, 'failed' => 0, 'successful_items' => []];
        $successfulItems = [];

        foreach ($deliveries as $delivery) {
            $reviewer = $delivery['reviewer'];
            $items = $delivery['items'];
            $result['attempted']++;

            try {
                // Pengingat finalisasi harus benar-benar mengeksekusi kanal saat
                // itu juga (bukan hanya enqueue) agar kegagalan SMTP/kanal nyata
                // tidak dihitung sukses dan tidak mengonsumsi cooldown/auto.
                // Kirim awal (FinalizationController) tetap memakai notify() queue.
                $reviewer->notifyNow(new FinalizationReviewRequested($finalization, $items, $reminder));
                $result['sent']++;
                foreach ($items as $item) {
                    $successfulItems[$item] = true;
                }
            } catch (\Throwable $e) {
                $result['failed']++;
                Log::warning('Pengingat finalisasi gagal dikirim.', [
                    'finalization_id' => $finalization->id,
                    'mahasiswa_ta_id' => $ta->id,
                    'reviewer_id' => $reviewer->id,
                    'items' => $items,
                    'reminder' => $reminder,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $result['successful_items'] = array_values(array_keys($successfulItems));

        return $result;
    }
}
