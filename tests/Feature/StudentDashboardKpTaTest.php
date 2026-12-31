<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\SeminarSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Dashboard KP + TA gaya "Academic Minimal": area bersama (tugas, jadwal, posisi,
 * menunggu dosen, aktivitas) di atas, lalu satu kartu per program berjalan.
 */
class StudentDashboardKpTaTest extends TestCase
{
    use DatabaseTransactions;

    private User $student;

    private User $dosen;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'mahasiswa', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'dosen', 'guard_name' => 'web']);
        $id = uniqid();
        $this->student = User::create([
            'name' => 'Arif Maulana',
            'email' => 'kpta-'.$id.'@example.test',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nim' => 'NIM'.$id,
            'whatsapp' => '6281234567890',
        ]);
        $this->student->assignRole('mahasiswa');
        $this->dosen = User::create([
            'name' => 'Budi Pembimbing',
            'email' => 'kpta-dosen-'.$id.'@example.test',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
        ]);
        $this->dosen->assignRole('dosen');
    }

    private function program(string $jenis = MahasiswaTa::JENIS_TA, string $fase = 'penyusunan_proposal', array $attrs = []): MahasiswaTa
    {
        return MahasiswaTa::create(array_merge([
            'user_id' => $this->student->id,
            'jenis' => $jenis,
            'fase' => $fase,
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => $jenis === MahasiswaTa::JENIS_TA ? 'Analisis timbulan sampah kampus' : null,
            'tempat_kp' => $jenis === MahasiswaTa::JENIS_KP ? 'PDAM Tirtanadi' : null,
            'target_sesi' => 7,
        ], $attrs));
    }

    private function entry(MahasiswaTa $ta, array $attrs = []): LogbookEntry
    {
        return LogbookEntry::create(array_merge([
            'mahasiswa_ta_id' => $ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'sesi_ke' => 1,
            'topik' => 'Topik bimbingan',
            'tanggal_bimbingan' => now()->toDateString(),
        ], $attrs));
    }

    private function dashboard(array $query = []): string
    {
        return $this->actingAs($this->student)->get(route('dashboard', $query))->assertOk()->getContent();
    }

    public function test_dua_program_menampilkan_area_bersama_dan_kartu_kp_ta(): void
    {
        $ta = $this->program();
        $kp = $this->program(MahasiswaTa::JENIS_KP, 'pelaksanaan');
        foreach ([1, 2] as $sesi) {
            $this->entry($ta, ['sesi_ke' => $sesi, 'status' => LogbookEntry::STATUS_APPROVED]);
        }
        foreach ([1, 2, 3] as $sesi) {
            $this->entry($kp, ['sesi_ke' => $sesi, 'status' => LogbookEntry::STATUS_APPROVED]);
        }

        $html = $this->dashboard();

        $this->assertStringContainsString('Halo, Arif Maulana', $html);
        $this->assertStringContainsString('Posisi Anda sekarang', $html);
        $this->assertStringContainsString('Jadwal terdekat', $html);
        $this->assertStringContainsString('Menunggu dosen', $html);
        $this->assertStringContainsString('Aktivitas terbaru', $html);

        // Kartu program: angka sesi, persentase, identitas, tautan aksi.
        $this->assertStringContainsString('Kerja Praktik', $html);
        $this->assertStringContainsString('Tugas Akhir', $html);
        $this->assertStringContainsString('Sesi disetujui', $html);
        $this->assertStringContainsString('2 dari 7 sesi', $html);
        $this->assertStringContainsString('29%', $html);
        $this->assertStringContainsString('3 dari 7 sesi', $html);
        $this->assertStringContainsString('43%', $html);
        $this->assertStringContainsString('PDAM Tirtanadi', $html);
        $this->assertStringContainsString('Analisis timbulan sampah kampus', $html);
        $this->assertStringContainsString('Aktivitas 12 bulan', $html);
        $this->assertStringContainsString('2 aktivitas dalam 12 bulan terakhir', $html);
        $this->assertStringContainsString('3 aktivitas dalam 12 bulan terakhir', $html);
        $this->assertStringContainsString('Tambah Logbook KP', $html);
        $this->assertStringContainsString('Tambah Logbook TA', $html);
        $this->assertStringContainsString(e(route('logbook.create', ['program' => 'kp'])), $html);
        $this->assertStringContainsString(e(route('dashboard.detail', $kp)), $html);
        $this->assertStringContainsString(e(route('dashboard.detail', $ta)), $html);

        // Sidebar mode A: dua grup program dengan warna program berbeda.
        $this->assertStringContainsString('data-program-group="kp"', $html);
        $this->assertStringContainsString('data-program-group="ta"', $html);
        $this->assertStringContainsString('pgm-kp', $html);

        // Logbook harian KP belum diisi → satu tugas, hitungan sesuai.
        $this->assertStringContainsString('1 hal perlu dikerjakan di Kerja Praktik', $html);
        $this->assertStringContainsString('Isi logbook harian', $html);
    }

    public function test_satu_program_ta_mode_c_sidebar_dan_kartu_lebar(): void
    {
        $this->program();

        $html = $this->dashboard();

        $this->assertStringContainsString('data-program-group="ta"', $html);
        $this->assertStringNotContainsString('data-program-group="kp"', $html);
        $this->assertStringNotContainsString('Kerja Praktik', $html);
        $this->assertStringContainsString('Detail TA', $html);
        $this->assertStringNotContainsString('Detail KP', $html);
        $this->assertStringNotContainsString('Tambah Logbook KP', $html);
        $this->assertStringContainsString('Tugas Akhir', $html);
        $this->assertStringContainsString('Aktivitas 12 bulan', $html);
    }

    public function test_kp_saja_memakai_fase_kp_dan_tautan_kp(): void
    {
        $kp = $this->program(MahasiswaTa::JENIS_KP, 'laporan');

        $html = $this->dashboard();

        $this->assertStringContainsString('Posisi Anda sekarang', $html);
        $this->assertStringContainsString('Penyusunan Laporan', $html);
        $this->assertStringContainsString('Berikutnya: Seminar KP', $html);
        $this->assertStringNotContainsString('Tugas Akhir', $html);

        $detail = $this->actingAs($this->student)->get(route('dashboard.detail', $kp))->assertOk()->getContent();
        $this->assertStringContainsString('Logbook Harian', $detail);
        $this->assertStringContainsString(e(route('logbook-harian.index', $kp)), $detail);
        $this->assertStringContainsString('Profil Perusahaan', $detail);
        $this->assertStringContainsString(e(route('profil-perusahaan.index', $kp)), $detail);
        $this->assertStringContainsString('Catatan harian', $detail);
        $this->assertStringNotContainsString('Pencapaian', $detail);
    }

    public function test_detail_program_hanya_untuk_pemilik(): void
    {
        $ta = $this->program();
        $kp = $this->program(MahasiswaTa::JENIS_KP, 'pelaksanaan');

        $taHtml = $this->actingAs($this->student)->get(route('dashboard.detail', $ta))->assertOk()->getContent();
        $this->assertStringContainsString('Detail Tugas Akhir', $taHtml);
        $this->assertStringContainsString('Pencapaian', $taHtml);
        $this->assertStringContainsString('Ritme bimbingan', $taHtml);
        $this->assertStringContainsString('Hasil sidang', $taHtml);
        $this->assertStringContainsString('Kembali ke dashboard', $taHtml);

        $this->actingAs($this->student)->get(route('dashboard.detail', $kp))->assertOk()
            ->assertSee('Detail Kerja Praktik');

        $other = User::create([
            'name' => 'Mahasiswa Lain',
            'email' => 'kpta-lain-'.uniqid().'@example.test',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nim' => 'NIM-LAIN',
            'whatsapp' => '6281111111111',
        ]);
        $other->assignRole('mahasiswa');
        $this->actingAs($other)->get(route('dashboard.detail', $ta))->assertForbidden();
    }

    public function test_revisi_jadi_tugas_utama_dan_entri_dikirim_ke_menunggu_dosen(): void
    {
        $ta = $this->program();
        $rev = $this->entry($ta, [
            'sesi_ke' => 2,
            'topik' => 'Bab 2 laporan',
            'status' => LogbookEntry::STATUS_REVISI,
            'reviewed_at' => now(),
        ]);
        $sent = $this->entry($ta, ['sesi_ke' => 3, 'topik' => 'Metode penelitian']);

        $html = $this->dashboard();

        $this->assertStringContainsString('Revisi diminta', $html);
        $this->assertStringContainsString('Perbaiki Sesi 2 — Bab 2 laporan', $html);
        $this->assertStringContainsString(e(route('logbook.show', $rev)), $html);
        $this->assertStringContainsString('Budi Pembimbing meminta perbaikan', $html);
        $waiting = Str::between($html, 'Menunggu dosen', 'Aktivitas terbaru');
        $this->assertStringContainsString(e(route('logbook.show', $sent)), $waiting);
        $this->assertStringContainsString(e(route('logbook.show', $rev)), $html);
    }

    public function test_draf_dan_bahan_seminar_menjadi_tugas_dengan_tautan(): void
    {
        $ta = $this->program('ta', 'proposal');
        $this->entry($ta, ['status' => LogbookEntry::STATUS_DRAFT]);

        $html = $this->dashboard();

        $this->assertStringContainsString('1 draf belum dikirim', $html);
        $this->assertStringContainsString(e(route('logbook.index', ['status' => 'draft', 'program' => 'ta'])), $html);
        $this->assertStringContainsString('Kirim bahan seminar proposal', $html);
        $this->assertStringContainsString(e(route('seminar-submission.create', $ta)), $html);
        $this->assertStringContainsString('2 hal perlu dikerjakan di Tugas Akhir', $html);
    }

    public function test_bahan_terkirim_pindah_ke_jadwal_dan_tidak_jadi_tugas(): void
    {
        $ta = $this->program('ta', 'proposal');
        $tanggal = now()->addDays(5)->startOfDay();
        SeminarSubmission::create([
            'mahasiswa_ta_id' => $ta->id,
            'jenis' => SeminarSubmission::JENIS_PROPOSAL,
            'status' => SeminarSubmission::STATUS_SUBMITTED,
            'tanggal' => $tanggal->toDateString(),
            'waktu' => '09:00',
            'lokasi' => 'Ruang Seminar 1',
            'undangan_path' => 'seminar-materials/undangan.pdf',
            'undangan_original_name' => 'undangan.pdf',
            'undangan_kepada' => ['pembimbing_1'],
        ]);

        $html = $this->dashboard();

        $this->assertStringContainsString('Jadwal terdekat', $html);
        $this->assertStringContainsString($tanggal->translatedFormat('j'), $html);
        $this->assertStringContainsString('Seminar Proposal', $html);
        $this->assertStringContainsString('09:00, Ruang Seminar 1', $html);
        $this->assertStringNotContainsString('Kirim bahan seminar proposal', $html);
    }

    public function test_tahap_akhir_menampilkan_menuju_selesai(): void
    {
        $ta = $this->program('ta', 'sidang');
        SeminarSubmission::create([
            'mahasiswa_ta_id' => $ta->id,
            'jenis' => SeminarSubmission::JENIS_SIDANG,
            'status' => SeminarSubmission::STATUS_SUBMITTED,
            'tanggal' => now()->subDay()->toDateString(),
            'waktu' => '09:00',
            'lokasi' => 'Ruang Sidang',
            'undangan_path' => 'seminar-materials/undangan.pdf',
            'undangan_original_name' => 'undangan.pdf',
            'undangan_kepada' => ['pembimbing_1'],
        ]);

        $html = $this->dashboard();

        $this->assertStringContainsString('Menuju selesai:', $html);
        $this->assertStringContainsString('dari 4 langkah', $html);
        $this->assertStringContainsString('Aktivitas terbaru', $html);
        $this->assertStringContainsString('Menunggu dosen', $html);
    }

    public function test_tanpa_tugas_menampilkan_kartu_selesai(): void
    {
        $this->program('ta', 'penyusunan_proposal');
        $kp = $this->program('kp', 'pelaksanaan');
        \App\Models\LogbookHarianKp::create([
            'mahasiswa_ta_id' => $kp->id,
            'created_by' => $this->student->id,
            'tanggal' => today()->toDateString(),
            'kegiatan' => 'Monitoring debit',
        ]);

        $html = $this->dashboard();

        $this->assertStringContainsString('Tidak ada yang perlu dikerjakan saat ini.', $html);
        $this->assertStringContainsString('Bagian Anda sudah selesai', $html);
    }

    public function test_ta_menunggu_persetujuan_tampil_di_posisi(): void
    {
        $this->program('kp', 'pelaksanaan');
        $this->program('ta', 'penyusunan_proposal', ['status_ta' => MahasiswaTa::STATUS_PENDING_APPROVAL]);

        $html = $this->dashboard();

        $this->assertStringContainsString('Menunggu persetujuan dosen', $html);
        $this->assertStringContainsString('Anda sudah bisa mencatat sesi pertama.', $html);
    }

    public function test_kp_tamat_menampilkan_medali_dan_menghapus_kartu_kp(): void
    {
        $kp = $this->program('kp', 'selesai', ['status_ta' => MahasiswaTa::STATUS_TAMAT]);
        foreach ([1, 2, 3, 4] as $sesi) {
            $this->entry($kp, ['sesi_ke' => $sesi, 'status' => LogbookEntry::STATUS_APPROVED]);
        }
        $this->program();

        $html = $this->dashboard();

        $this->assertStringContainsString('Kerja Praktik selesai', $html);
        $this->assertStringContainsString('4 sesi bimbingan, lihat riwayat', $html);
        $this->assertStringNotContainsString('Detail KP', $html);
        $this->assertStringContainsString('Detail TA', $html);
        $this->assertStringContainsString('data-program-group="ta"', $html);
    }

    public function test_heatmap_label_bulan_indonesia_dan_teks_pembaca_layar(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15 12:00:00', 'Asia/Jakarta'));
        try {
            $this->program();
            $html = $this->dashboard();

            foreach (['>Mei<', '>Agt<', '>Okt<', '>Des<'] as $label) {
                $this->assertStringContainsString($label, $html);
            }
            foreach (['>May<', '>Aug<', '>Oct<', '>Dec<'] as $label) {
                $this->assertStringNotContainsString($label, $html);
            }
            $this->assertStringContainsString('Grafik aktivitas 12 bulan', $html);
            $this->assertStringContainsString('aria-hidden="true"', $html);
        } finally {
            $this->travelBack();
        }
    }
}
