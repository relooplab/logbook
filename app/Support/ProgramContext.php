<?php

namespace App\Support;

use App\Models\MahasiswaTa;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Resolve program (TA/KP) yang sedang aktif untuk mahasiswa.
 *
 * Prioritas:
 * 1. Program yang dipilih via ?program=ta|kp (yang aktif didahulukan)
 * 2. Program aktif (status_ta = aktif)
 * 3. Program pertama
 */
class ProgramContext
{
    /**
     * Resolve program untuk user mahasiswa.
     */
    public static function resolve(?User $user, ?Request $request = null): ?MahasiswaTa
    {
        if (!$user || !$user->isMahasiswa()) {
            return null;
        }

        $programs = self::programs($user);
        if ($programs->isEmpty()) {
            return null;
        }

        $requested = $request?->input('program');
        if ($requested === 'kp' || $requested === 'ta') {
            $selected = self::pick($programs, $requested);
            if ($selected) {
                return $selected;
            }
        }

        // Prioritas: program aktif → program pertama (bisa termasuk ditolak,
        // agar dashboard bisa menampilkan alasan penolakan).
        return $user->programAktif() ?: $programs->first();
    }

    /**
     * Program sejenis yang dipakai bila mahasiswa punya lebih dari satu:
     * aktif, lalu menunggu persetujuan, lalu sisanya; yang terbaru lebih dulu.
     */
    public static function pick(\Illuminate\Support\Collection $programs, string $jenis): ?MahasiswaTa
    {
        $rank = [MahasiswaTa::STATUS_AKTIF => 0, MahasiswaTa::STATUS_PENDING_APPROVAL => 1];

        return $programs->where('jenis', $jenis)
            ->sortBy([
                fn ($a, $b) => ($rank[$a->status_ta] ?? 2) <=> ($rank[$b->status_ta] ?? 2),
                fn ($a, $b) => $b->id <=> $a->id,
            ])
            ->first();
    }

    /**
     * Semua program milik user mahasiswa, tanpa program nonaktif yang sudah
     * digantikan program aktif sejenis (mis. setelah digabung ke kelompok KP).
     */
    public static function programs(?User $user): \Illuminate\Support\Collection
    {
        if (!$user || !$user->isMahasiswa()) {
            return collect();
        }

        $programs = $user->allPrograms()->with(['pembimbing1', 'pembimbing2', 'penguji1', 'penguji2', 'members'])->get();
        $activeKinds = $programs->where('status_ta', MahasiswaTa::STATUS_AKTIF)->pluck('jenis');

        return $programs
            ->reject(fn (MahasiswaTa $p) => $p->status_ta === MahasiswaTa::STATUS_NONAKTIF && $activeKinds->contains($p->jenis))
            ->values();
    }
}