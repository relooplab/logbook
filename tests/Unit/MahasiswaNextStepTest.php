<?php

namespace Tests\Unit;

use App\Models\MahasiswaTa;
use App\Support\MahasiswaNextStep as Step;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Urutan prioritas kartu "Langkah Berikutnya" di dashboard mahasiswa.
 */
class MahasiswaNextStepTest extends TestCase
{
    private function ta(string $status = MahasiswaTa::STATUS_AKTIF, string $fase = 'penyusunan_proposal', string $jenis = MahasiswaTa::JENIS_TA): MahasiswaTa
    {
        return (new MahasiswaTa)->forceFill(['status_ta' => $status, 'fase' => $fase, 'jenis' => $jenis]);
    }

    public function test_tanpa_program_profil_belum_lengkap_diarahkan_ke_profil(): void
    {
        $this->assertSame(Step::PROFILE, Step::resolve(null, true, false, false, false, false));
    }

    public function test_tanpa_program_profil_lengkap_diarahkan_pilih_dosen(): void
    {
        $this->assertSame(Step::SELECT_DOSEN, Step::resolve(null, false, true, false, false, false));
    }

    public function test_program_ditolak_kembali_ke_pilih_dosen_walau_ada_revisi_lama(): void
    {
        $ta = $this->ta(MahasiswaTa::STATUS_DITOLAK);
        $this->assertSame(Step::SELECT_DOSEN, Step::resolve($ta, false, true, true, false, false));
    }

    public function test_program_ditolak_dengan_profil_belum_lengkap_lengkapi_profil_dulu(): void
    {
        // Halaman Pilih Dosen mengalihkan ke profil bila profil belum lengkap.
        $ta = $this->ta(MahasiswaTa::STATUS_DITOLAK);
        $this->assertSame(Step::PROFILE, Step::resolve($ta, true, true, false, false, false));
    }

    public function test_akun_belum_aktif_tanpa_program(): void
    {
        $this->assertSame(Step::NO_PROGRAM, Step::resolve(null, false, false, false, false, false));
    }

    public function test_revisi_mengalahkan_semua_kondisi_program(): void
    {
        $ta = $this->ta(MahasiswaTa::STATUS_AKTIF, 'proposal');
        $this->assertSame(Step::REVISION, Step::resolve($ta, true, false, true, true, true));
    }

    public function test_menunggu_persetujuan(): void
    {
        $this->assertSame(Step::PENDING_APPROVAL, Step::resolve($this->ta(MahasiswaTa::STATUS_PENDING_APPROVAL), false, false, false, false, false));
    }

    public function test_tahap_penyelesaian_mendahului_revisi_dan_milestone_sidang(): void
    {
        // Kartu penyelesaian sudah memprioritaskan revisi di kotak fokusnya sendiri.
        $ta = $this->ta(MahasiswaTa::STATUS_AKTIF, 'sidang');
        $this->assertSame(Step::COMPLETION, Step::resolve($ta, false, false, true, false, true, true));
        $this->assertSame(Step::SEMINAR, Step::resolve($ta, false, false, false, false, true, false));
    }

    public function test_tahap_penyelesaian_di_fase_akhir_tetap_selesai(): void
    {
        $this->assertSame(Step::FINISHED, Step::resolve($this->ta(MahasiswaTa::STATUS_AKTIF, 'achievement'), false, false, false, false, false, true));
    }

    public function test_milestone_seminar_mendahului_data_wajib(): void
    {
        $ta = $this->ta(MahasiswaTa::STATUS_AKTIF, 'proposal');
        $this->assertSame(Step::SEMINAR, Step::resolve($ta, false, false, false, true, true));
    }

    public function test_data_wajib_mendahului_buat_sesi(): void
    {
        $this->assertSame(Step::MISSING_DETAIL, Step::resolve($this->ta(), false, false, false, true, false));
    }

    public static function finished(): array
    {
        return [
            'TA fase akhir' => [MahasiswaTa::STATUS_AKTIF, 'achievement', MahasiswaTa::JENIS_TA],
            'KP fase akhir' => [MahasiswaTa::STATUS_AKTIF, 'selesai', MahasiswaTa::JENIS_KP],
            'status tamat' => [MahasiswaTa::STATUS_TAMAT, 'sidang', MahasiswaTa::JENIS_TA],
        ];
    }

    #[DataProvider('finished')]
    public function test_program_selesai(string $status, string $fase, string $jenis): void
    {
        $this->assertSame(Step::FINISHED, Step::resolve($this->ta($status, $fase, $jenis), false, false, false, false, true));
    }

    public function test_program_nonaktif(): void
    {
        $this->assertSame(Step::INACTIVE, Step::resolve($this->ta(MahasiswaTa::STATUS_NONAKTIF), false, false, false, false, false));
    }

    public function test_fase_seminar_dan_fase_biasa(): void
    {
        $this->assertSame(Step::SEMINAR, Step::resolve($this->ta(MahasiswaTa::STATUS_AKTIF, 'seminar_hasil'), false, false, false, false, true));
        $this->assertSame(Step::SESSION, Step::resolve($this->ta(), false, false, false, false, false));
    }

    public function test_onboarding_hanya_untuk_tahap_awal(): void
    {
        $this->assertTrue(Step::isOnboarding(Step::PENDING_APPROVAL));
        $this->assertTrue(Step::isOnboarding(Step::PROFILE));
        $this->assertFalse(Step::isOnboarding(Step::SESSION));
        $this->assertFalse(Step::isOnboarding(Step::REVISION));
    }
}
