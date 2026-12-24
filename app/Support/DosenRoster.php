<?php

namespace App\Support;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\User;
use App\Services\ProgramNamingService;
use Illuminate\Support\Collection;

/**
 * Tabel "Mahasiswa aktif" di dashboard dosen: semua program AKTIF tempat dosen menjadi
 * pembimbing atau penguji (tamat/nonaktif/menunggu tidak ikut — ada di Mahasiswa Saya).
 *
 * Ritme bimbingan memakai regularity yang sama dengan dashboard mahasiswa, tetapi
 * diberi label apa adanya (bukan "Sehat/Kritis"): mahasiswa yang baru disetujui dan
 * belum punya sesi bertanggal tampil "Belum ada bimbingan", bukan "Kritis".
 */
class DosenRoster
{
    public const FILTER_ALL = 'all';
    public const FILTER_WAITING = 'waiting';
    public const FILTER_ATTENTION = 'attention';
    public const FILTER_NEW = 'new';

    /**
     * @param  array<int, array<string, int>>  $waitingByProgram  dari DosenInbox::waitingByProgram()
     * @return Collection<int, array>
     */
    public static function rows(User $user, array $waitingByProgram = []): Collection
    {
        $tas = MahasiswaTa::where(fn ($q) => $q->where('pembimbing_1_id', $user->id)
            ->orWhere('pembimbing_2_id', $user->id)
            ->orWhere('penguji_1_id', $user->id)
            ->orWhere('penguji_2_id', $user->id))
            ->where('status_ta', MahasiswaTa::STATUS_AKTIF)
            ->with('mahasiswa.universities')
            ->get();

        if ($tas->isEmpty()) {
            return collect();
        }

        MahasiswaTa::primeRegularity($tas);

        $approved = LogbookEntry::whereIn('mahasiswa_ta_id', $tas->pluck('id'))
            ->where('jenis', LogbookEntry::JENIS_LOGBOOK)
            ->where('status', LogbookEntry::STATUS_APPROVED)
            ->excludeUnsentDrafts()
            ->selectRaw('mahasiswa_ta_id, count(*) as total')
            ->groupBy('mahasiswa_ta_id')
            ->pluck('total', 'mahasiswa_ta_id');

        $naming = app(ProgramNamingService::class);

        return $tas->map(function (MahasiswaTa $ta) use ($user, $approved, $naming, $waitingByProgram) {
            $labels = $naming->faseLabels($ta);
            $keys = array_keys($labels);
            $index = array_search($ta->fase, $keys, true);
            $ritme = self::ritme(self::regularityFor($ta));
            $waiting = $waitingByProgram[$ta->id] ?? [];

            $filters = [self::FILTER_ALL];
            if ($waiting) {
                $filters[] = self::FILTER_WAITING;
            }
            if (in_array($ritme['key'], ['slow', 'late'], true)) {
                $filters[] = self::FILTER_ATTENTION;
            }
            if ($ritme['key'] === 'new') {
                $filters[] = self::FILTER_NEW;
            }

            return [
                'ta' => $ta,
                'name' => $ta->mahasiswa?->name ?? 'Mahasiswa',
                'nim' => $ta->mahasiswa?->nim,
                'initials' => $ta->mahasiswa?->initials() ?: 'M',
                'program' => $naming->jenisLabel($ta),
                'fase' => $labels[$ta->fase] ?? $ta->faseLabel(),
                'fase_index' => $index === false ? null : $index,
                'fase_total' => count($keys),
                'approved' => (int) ($approved[$ta->id] ?? 0),
                'target' => (int) ($ta->target_sesi ?? 7),
                'ritme' => $ritme,
                'role' => self::roleLabel($user, $ta),
                'waiting' => $waiting,
                'filters' => $filters,
                'url' => route($ta->isKp() ? 'mahasiswa-kp.show' : 'mahasiswa-ta.show', $ta),
            ];
        })->sortBy([
            fn ($a, $b) => (int) empty($a['waiting']) <=> (int) empty($b['waiting']),
            fn ($a, $b) => $a['ritme']['rank'] <=> $b['ritme']['rank'],
            fn ($a, $b) => ($b['ritme']['days'] ?? -1) <=> ($a['ritme']['days'] ?? -1),
            fn ($a, $b) => strcmp($a['name'], $b['name']),
        ])->values();
    }

    /**
     * Regularity dari entri yang boleh dilihat dosen: draf belum dikirim
     * tidak ikut dihitung sebagai sesi bimbingan.
     */
    public static function regularityFor(MahasiswaTa $ta): array
    {
        $dates = $ta->entries()
            ->excludeUnsentDrafts()
            ->whereNotNull('tanggal_bimbingan')
            ->orderByDesc('tanggal_bimbingan')
            ->limit(5)
            ->pluck('tanggal_bimbingan');

        return MahasiswaTa::regularityFromDates($dates);
    }

    public static function regularityTooltip(array $regularity): string
    {
        if ($regularity['days_since'] === null) {
            return 'Belum pernah bimbingan';
        }

        return "Terakhir bimbingan {$regularity['days_since']} hari lalu (biasanya tiap {$regularity['avg_interval']} hari)";
    }

    /**
     * Label ritme dari regularityData(): teratur (<15 hari), mulai jarang (15–40), lama tidak
     * bimbingan (>40), belum ada bimbingan (tidak ada sesi bertanggal).
     *
     * @param  array{status: string, days_since: ?int, avg_interval: ?int}  $regularity
     * @return array{key: string, label: string, detail: string, rank: int, days: ?int}
     */
    public static function ritme(array $regularity): array
    {
        $days = $regularity['days_since'];
        if ($days === null) {
            return ['key' => 'new', 'label' => 'Belum ada bimbingan', 'detail' => 'Belum ada sesi bertanggal', 'rank' => 2, 'days' => null];
        }

        $detail = ($days === 0 ? 'Hari ini' : "{$days} hari lalu").' · biasanya tiap '.$regularity['avg_interval'].' hari';

        return match ($regularity['status']) {
            'green' => ['key' => 'ok', 'label' => 'Teratur', 'detail' => $detail, 'rank' => 3, 'days' => $days],
            'yellow' => ['key' => 'slow', 'label' => 'Mulai jarang', 'detail' => $detail, 'rank' => 1, 'days' => $days],
            default => ['key' => 'late', 'label' => 'Lama tidak bimbingan', 'detail' => $detail, 'rank' => 0, 'days' => $days],
        };
    }

    public static function roleLabel(User $user, MahasiswaTa $ta): string
    {
        return match ((int) $user->id) {
            (int) $ta->pembimbing_1_id => 'Pembimbing 1',
            (int) $ta->pembimbing_2_id => 'Pembimbing 2',
            (int) $ta->penguji_1_id => 'Penguji 1',
            (int) $ta->penguji_2_id => 'Penguji 2',
            default => 'Dosen',
        };
    }
}
