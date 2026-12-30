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

    public function test_revisi_tertunda_jadi_satu_tombol_utama_tanpa_duplikat(): void
    {
        $ta = $this->program();
        LogbookEntry::create([
            'mahasiswa_ta_id' => $ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'status' => LogbookEntry::STATUS_REVISI,
            'sesi_ke' => 1,
            'reviewed_at' => now(),
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Diskusi awal topik',
        ]);
        $action = LogbookEntry::pendingRevisionActionFor($ta->fresh());
        $html = $this->dashboard();

        $this->assertStringContainsString('data-next-step="revision"', $html);
        $this->assertStringContainsString('Sesi 1 diminta revisi — jawab sekarang', $html);
        // Tombol jawab revisi hanya sekali di konten (dulu muncul di header DAN banner).
        $main = Str::between($html, '<main', '</main>');
        $this->assertSame(1, substr_count($main, 'href="'.e($action['url']).'"'));
        // Revisi tidak diulang sebagai kartu angka di "Perlu Tindakan".
        $this->assertStringNotContainsString('Revisi perlu ditanggapi', $html);
        $this->assertStringContainsString('Mau bimbingan topik baru? Buat sesi baru', $html);
    }

    public function test_tanpa_tunggakan_kartu_perlu_tindakan_kosong_dan_cta_buat_sesi(): void
    {
        $this->program();
        $html = $this->dashboard();

        $this->assertStringContainsString('data-next-step="session"', $html);
        $this->assertStringContainsString('Catat Sesi Bimbingan Berikutnya', $html);
        $this->assertStringContainsString('Perlu Tindakan <span class="font-normal text-text-secondary">(0)</span>', $html);
        $this->assertStringContainsString('Tidak ada tindakan lain yang tertunda', $html);
        // Kartu angka 0 dan label kesehatan lama tidak lagi tampil.
        $this->assertStringNotContainsString('Draf belum dikirim', $html);
        $this->assertStringNotContainsString('>Sehat<', $html);
        $this->assertStringContainsString('Ritme: Belum mulai', $html);
    }

    public function test_pengumuman_dan_draf_masuk_perlu_tindakan_dengan_hitungan_benar(): void
    {
        $ta = $this->program();
        LogbookEntry::create([
            'mahasiswa_ta_id' => $ta->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'status' => LogbookEntry::STATUS_DRAFT,
            'sesi_ke' => 1,
            'topik' => 'Draf pertama',
        ]);
        $a = Announcement::create(['sender_id' => $this->dosen->id, 'title' => 'Batas draf proposal', 'body' => 'Unggah ke Workspace.']);
        $this->student->announcements()->attach($a->id);
        $html = $this->dashboard();

        $this->assertStringContainsString('Perlu Tindakan <span class="font-normal text-text-secondary">(2)</span>', $html);
        $this->assertStringContainsString('1 draf belum dikirim', $html);
        $this->assertStringContainsString('Batas draf proposal', $html);
        $this->assertStringContainsString('Tandai Dibaca', $html);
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

    public function test_fase_akhir_berlabel_selesai_bukan_achievement_unlocked(): void
    {
        $this->program(['fase' => 'achievement']);
        $html = $this->dashboard();

        $this->assertStringContainsString('data-next-step="finished"', $html);
        $n = count(MahasiswaTa::FASES);
        $this->assertStringContainsString("Fase {$n} dari {$n}: Selesai", $html);
        $this->assertStringNotContainsString('Achievement Unlocked', $html);
    }

    public function test_program_tamat_di_fase_seminar_tidak_menawarkan_kirim_bahan(): void
    {
        $this->program(['status_ta' => MahasiswaTa::STATUS_TAMAT, 'fase' => 'seminar_hasil']);
        $html = $this->dashboard();

        $this->assertStringContainsString('data-next-step="finished"', $html);
        $this->assertStringNotContainsString('Milestone Berikutnya', $html);
        $this->assertStringNotContainsString('Kirim Bahan', $html);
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

    public function test_anggota_kelompok_kp_tidak_melihat_tautan_chat_yang_akan_ditolak(): void
    {
        $owner = User::create([
            'name' => 'Pemilik KP', 'email' => 'owner-kp-'.uniqid().'@example.test',
            'password' => bcrypt('password'), 'registration_status' => 'verified',
        ]);
        $owner->assignRole('mahasiswa');
        $kp = MahasiswaTa::create([
            'user_id' => $owner->id, 'jenis' => MahasiswaTa::JENIS_KP, 'fase' => 'pelaksanaan',
            'status_ta' => MahasiswaTa::STATUS_AKTIF, 'pembimbing_1_id' => $this->dosen->id, 'tempat_kp' => 'PDAM Tirtanadi',
        ]);
        $kp->members()->attach($this->student->id);

        $html = $this->actingAs($this->student)->get(route('dashboard', ['program' => 'kp']))->assertOk()->getContent();

        $this->assertStringContainsString('Tim Pembimbing', $html);
        $this->assertStringNotContainsString(e(route('chat.start', ['user' => $this->dosen->id, 'ta' => $kp->id])), $html);
    }

    public function test_tim_pembimbing_punya_tautan_chat_dan_statistik_dilipat(): void
    {
        $ta = $this->program();
        $html = $this->dashboard();

        $this->assertStringContainsString('Tim Pembimbing', $html);
        $this->assertStringContainsString(e(route('chat.start', ['user' => $this->dosen->id, 'ta' => $ta->id])), $html);
        $this->assertStringContainsString('aria-label="Chat dengan Dr. Andi Pratama, S.T., M.T."', $html);
        // Inisial mengabaikan gelar.
        $this->assertMatchesRegularExpression('/aria-hidden="true">AP<\/span>/', $html);
        $this->assertStringContainsString('data-persist-open="dashboard-mahasiswa-statistik"', $html);
    }

    public function test_fase_sidang_menampilkan_tautan_finalisasi_di_kartu_langkah(): void
    {
        $ta = $this->program(['fase' => 'sidang']);
        $html = $this->dashboard();

        $this->assertStringContainsString('data-next-step="seminar"', $html);
        $this->assertStringContainsString('Finalisasi Tugas Akhir', $html);
        $this->assertStringContainsString('href="'.e(route('finalization.index', $ta)).'"', $html);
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
