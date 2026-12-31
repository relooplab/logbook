<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\StudyProgram;
use App\Models\University;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Dashboard mahasiswa (varian "Fokus"): satu kartu langkah berikutnya dengan satu
 * tombol utama, kartu "Perlu Tindakan" hanya berisi hal yang benar-benar tertunda.
 */
class StudentDashboardNextStepTest extends TestCase
{
    use DatabaseTransactions;

    private User $student;

    private User $dosen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        foreach (['mahasiswa', 'dosen'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $id = uniqid();
        $this->student = User::create([
            'name' => 'Rina Lestari Putri '.$id,
            'email' => 'next-step-'.$id.'@example.test',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nim' => 'NIM'.$id,
            'whatsapp' => '6281234567890',
        ]);
        $this->student->assignRole('mahasiswa');
        // Profil lengkap (NIM, WhatsApp, afiliasi sampai prodi) agar kartu
        // "Perlu Tindakan" hanya berisi hal yang diuji.
        $univ = University::create(['name' => 'Universitas Uji '.$id]);
        $fac = Faculty::create(['university_id' => $univ->id, 'name' => 'Fakultas Teknik']);
        $dept = Department::create(['faculty_id' => $fac->id, 'name' => 'Teknik Lingkungan']);
        $prodi = StudyProgram::create(['department_id' => $dept->id, 'name' => 'S1 Teknik Lingkungan', 'code' => 'TL'.substr($id, -4)]);
        $this->student->universities()->attach($univ->id, [
            'faculty_id' => $fac->id, 'department_id' => $dept->id, 'study_program_id' => $prodi->id,
            'is_primary' => true, 'status' => 'active',
        ]);
        $this->dosen = User::create([
            'name' => 'Dr. Andi Pratama, S.T., M.T.',
            'email' => 'dosen-next-'.$id.'@example.test',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
        ]);
        $this->dosen->assignRole('dosen');
    }

    private function program(array $attrs = []): MahasiswaTa
    {
        return MahasiswaTa::create(array_merge([
            'user_id' => $this->student->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'fase' => 'penyusunan_proposal',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Analisis timbulan sampah kampus',
            'target_sesi' => 7,
        ], $attrs));
    }

    private function dashboard(): string
    {
        return $this->actingAs($this->student)->get(route('dashboard'))->assertOk()->getContent();
    }

    public function test_menunggu_persetujuan_menampilkan_checklist_dan_batas_hapus_otomatis(): void
    {
        $ta = $this->program(['status_ta' => MahasiswaTa::STATUS_PENDING_APPROVAL]);
        $html = $this->dashboard();

        $this->assertStringContainsString('data-next-step="pending_approval"', $html);
        $this->assertStringContainsString('Menunggu Persetujuan Dosen', $html);
        $this->assertStringContainsString('Bila belum disetujui sampai '.$ta->created_at->copy()->addMonth()->format('d M Y'), $html);
        $this->assertStringContainsString('Mulai di Logbook', $html);
        $this->assertStringContainsString('Menunggu dosen', $html);
        $this->assertStringContainsString(route('petunjuk.show', 'b3'), $html);
    }

    public function test_program_ditolak_pada_akun_verified_kembali_ke_pilih_dosen(): void
    {
        $this->student->update(['registration_status' => 'verified']);
        $this->program(['status_ta' => MahasiswaTa::STATUS_DITOLAK, 'alasan_ditolak' => 'Kuota penuh']);
        $html = $this->dashboard();

        $this->assertStringContainsString('data-next-step="select_dosen"', $html);
        $this->assertStringContainsString('Permintaan sebelumnya ditolak: Kuota penuh.', $html);
        $this->assertStringContainsString(route('profile.select-dosen'), $html);
    }

    public function test_program_ditolak_dengan_profil_belum_lengkap_diarahkan_ke_profil_dulu(): void
    {
        $this->student->update(['whatsapp' => null]);
        $this->program(['status_ta' => MahasiswaTa::STATUS_DITOLAK, 'alasan_ditolak' => 'Kuota penuh']);
        $html = $this->dashboard();

        $this->assertStringContainsString('data-next-step="profile"', $html);
        $this->assertStringContainsString('Permintaan sebelumnya ditolak: Kuota penuh.', $html);
    }

    public function test_tautan_finalisasi_tidak_muncul_sebelum_fase_sidang_atau_untuk_kp(): void
    {
        $ta = $this->program(['fase' => 'seminar_hasil']);
        $html = $this->dashboard();

        $this->assertStringNotContainsString('Finalisasi Tugas Akhir', $html);
        $this->assertStringNotContainsString(e(route('finalization.index', $ta)), $html);

        $ta->update(['jenis' => MahasiswaTa::JENIS_KP, 'fase' => 'seminar_kp']);
        $html = $this->dashboard();

        $this->assertStringNotContainsString('Finalisasi Tugas Akhir', $html);
        $this->assertStringNotContainsString(e(route('finalization.index', $ta)), $html);
    }
}
