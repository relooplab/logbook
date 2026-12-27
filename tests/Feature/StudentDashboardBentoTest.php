<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\SeminarSubmission;
use App\Models\StudyProgram;
use App\Models\University;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Dashboard mahasiswa "06 · Bento Akademik".
 */
class StudentDashboardBentoTest extends TestCase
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
            'email' => 'bento-'.$id.'@example.test',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nim' => 'NIM'.$id,
            'whatsapp' => '6281234567890',
        ]);
        $this->student->assignRole('mahasiswa');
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
            'email' => 'dosen-bento-'.$id.'@example.test',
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

    private function dashboard(array $query = []): string
    {
        return $this->actingAs($this->student)->get(route('dashboard', $query))->assertOk()->getContent();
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

    public function test_ubin_tampil_dengan_nilai_benar(): void
    {
        $ta = $this->program();
        foreach ([1, 2] as $sesi) {
            $this->entry($ta, ['sesi_ke' => $sesi, 'topik' => 'Sesi disetujui '.$sesi, 'status' => LogbookEntry::STATUS_APPROVED]);
        }
        $this->entry($ta, ['sesi_ke' => 3, 'topik' => 'Draf', 'status' => LogbookEntry::STATUS_DRAFT]);
        $ann = Announcement::create(['sender_id' => $this->dosen->id, 'title' => 'Pengumuman', 'body' => 'Isi']);
        $this->student->announcements()->attach($ann->id);

        $tanggal = now()->addDays(5)->startOfDay();
        $submission = SeminarSubmission::create([
            'mahasiswa_ta_id' => $ta->id,
            'jenis' => SeminarSubmission::JENIS_PROPOSAL,
            'status' => SeminarSubmission::STATUS_SUBMITTED,
            'tanggal' => $tanggal->toDateString(),
            'waktu' => '09:00',
            'lokasi' => 'Ruang A',
            'undangan_path' => 'seminar-materials/undangan.pdf',
            'undangan_original_name' => 'undangan.pdf',
            'undangan_kepada' => ['pembimbing_1'],
        ]);

        $html = $this->dashboard();

        $this->assertStringContainsString('<dl', $html);
        $this->assertStringContainsString('Tindakan lain', $html);
        $this->assertStringContainsString('Di luar langkah berikutnya', $html);
        $this->assertMatchesRegularExpression('/Tindakan lain.*?>2<\/dd>/s', $html);
        $this->assertStringContainsString('Sesi disetujui', $html);
        $this->assertStringContainsString('2/7', $html);
        $this->assertStringContainsString('Target bimbingan', $html);
        $this->assertStringContainsString('Agenda terdekat', $html);
        $this->assertStringContainsString($tanggal->translatedFormat('j M'), $html);
        $this->assertStringContainsString($submission->jenisLabel(), $html);
    }

    public function test_tidak_ada_ubin_saat_onboarding(): void
    {
        $this->program(['status_ta' => MahasiswaTa::STATUS_PENDING_APPROVAL]);
        $html = $this->dashboard();

        $this->assertStringContainsString('Mulai di Logbook', $html);
        $this->assertStringNotContainsString('Tindakan lain', $html);
        $this->assertStringNotContainsString('Di luar langkah berikutnya', $html);
        $this->assertStringNotContainsString('Target bimbingan', $html);
        // Bento lain tetap tampil di bawah onboarding.
        $this->assertStringContainsString('Perlu Tindakan', $html);
        $this->assertStringContainsString('Aktivitas Terbaru', $html);
    }

    public function test_entri_submitted_muncul_sekali_di_menunggu_dosen_dan_tidak_menambah_hitungan(): void
    {
        $ta = $this->program();
        $entry = $this->entry($ta, ['sesi_ke' => 4, 'topik' => 'Topik menunggu']);

        $html = $this->dashboard();

        $this->assertStringContainsString('Perlu Tindakan <span class="font-normal text-text-secondary">(0)</span>', $html);
        $this->assertStringContainsString('Menunggu dosen', $html);
        $this->assertStringContainsString('data-waiting="entri"', $html);
        $this->assertSame(1, substr_count($html, 'data-waiting="entri"'));
        $this->assertStringContainsString($entry->shortTitle(), $html);
        $this->assertStringContainsString('Menunggu tinjauan · bukan tugas Anda.', $html);
        $this->assertStringContainsString(e(route('logbook.show', $entry)), $html);
        $this->assertStringContainsString('Lihat entri', $html);
        $this->assertStringNotContainsString('Tidak ada tindakan lain yang tertunda', $html);
    }

    public function test_lebih_dari_tiga_entri_memberi_tautan_status_submitted(): void
    {
        $ta = $this->program();
        for ($i = 1; $i <= 4; $i++) {
            $e = $this->entry($ta, ['sesi_ke' => $i, 'topik' => 'Topik '.$i]);
            $e->forceFill(['created_at' => now()->subMinutes(10 - $i)])->save();
        }

        $html = $this->dashboard();

        $this->assertSame(3, substr_count($html, 'data-waiting="entri"'));
        $this->assertStringContainsString(e(route('logbook.index', ['status' => 'submitted', 'program' => $ta->jenis])), $html);
        $this->assertStringContainsString('Lihat semua entri menunggu (4)', $html);
    }

    public function test_bahan_proposal_lama_tidak_menjadi_milestone_fase_baru(): void
    {
        $ta = $this->program(['fase' => 'seminar_hasil']);
        $lama = SeminarSubmission::create([
            'mahasiswa_ta_id' => $ta->id,
            'jenis' => SeminarSubmission::JENIS_PROPOSAL,
            'status' => SeminarSubmission::STATUS_SUBMITTED,
            'tanggal' => now()->addDays(10)->toDateString(),
            'waktu' => '09:00',
            'undangan_path' => 'seminar-materials/undangan.pdf',
            'undangan_original_name' => 'undangan.pdf',
            'undangan_kepada' => ['pembimbing_1'],
        ]);

        $html = $this->dashboard();

        $this->assertStringContainsString('data-next-step="seminar"', $html);
        $this->assertStringContainsString('Kirim Bahan '.$ta->faseLabel(), $html);
        $this->assertStringContainsString('Unggah dokumen yang diminta untuk '.$ta->faseLabel().'.', $html);
        $this->assertStringNotContainsString('Bahan '.$lama->jenisLabel().':', $html);
        $this->assertStringNotContainsString('Jadwal: '.$lama->tanggal->translatedFormat('d M Y'), $html);
        $this->assertStringNotContainsString(' hari lagi', $html);
        $this->assertStringContainsString('Lihat '.$lama->jenisLabel(), $html);
        $this->assertStringContainsString(e(route('seminar-submission.show', $lama)), $html);
    }

    public function test_lihat_semua_aktivitas_membawa_program(): void
    {
        $ta = $this->program();

        $html = $this->dashboard();
        $activity = Str::between($html, 'id="activity-heading"', '</section>');

        $this->assertStringContainsString('Lihat Semua', $activity);
        $this->assertStringContainsString('href="'.e(route('logbook.index', ['program' => $ta->jenis])).'"', $activity);
    }

    public function test_aria_current_program_selector_tepat_satu_untuk_kp_dan_ta(): void
    {
        $this->program(['jenis' => MahasiswaTa::JENIS_TA, 'fase' => 'penyusunan_proposal']);
        $this->program(['jenis' => MahasiswaTa::JENIS_KP, 'fase' => 'pelaksanaan', 'tempat_kp' => 'PDAM Tirtanadi']);

        $html = $this->dashboard();
        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertStringContainsString(e(route('dashboard', ['program' => 'ta'])), $html);
        $this->assertStringContainsString(e(route('dashboard', ['program' => 'kp'])), $html);

        $htmlKp = $this->dashboard(['program' => 'kp']);
        $this->assertSame(1, substr_count($htmlKp, 'aria-current="page"'));
    }

    public function test_kp_menampilkan_detail_program_dan_tautan_kp(): void
    {
        $ta = $this->program([
            'jenis' => MahasiswaTa::JENIS_KP,
            'fase' => 'pelaksanaan',
            'judul_ta' => null,
            'tempat_kp' => 'PDAM Tirtanadi',
            'periode_mulai' => now()->startOfMonth()->toDateString(),
            'periode_selesai' => now()->addMonths(2)->toDateString(),
        ]);
        $anggota = User::create([
            'name' => 'Budi Anggota Kelompok',
            'email' => 'anggota-kp-'.uniqid().'@example.test',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
        ]);
        $anggota->assignRole('mahasiswa');
        $ta->members()->attach($anggota->id);

        $html = $this->dashboard(['program' => 'kp']);

        $this->assertStringContainsString('PDAM Tirtanadi', $html);
        $this->assertStringContainsString($ta->periode_mulai->translatedFormat('d M Y'), $html);
        $this->assertStringContainsString($ta->periode_selesai->translatedFormat('d M Y'), $html);
        $this->assertStringContainsString('Tempat KP, periode, dan anggota kelompok', $html);
        $this->assertStringContainsString('Anggota Kelompok', $html);
        $this->assertStringContainsString('Budi Anggota Kelompok', $html);
        $this->assertStringContainsString('Logbook Harian', $html);
        $this->assertStringContainsString(e(route('logbook-harian.index', $ta)), $html);
        $this->assertStringContainsString('Profil Perusahaan', $html);
        $this->assertStringContainsString(e(route('profil-perusahaan.index', $ta)), $html);
    }

    public function test_tidak_ada_giliran_tidak_dipakai_saat_langkah_utama_meminta_aksi(): void
    {
        $ta = $this->program();
        $this->entry($ta, [
            'sesi_ke' => 1,
            'topik' => 'Diskusi revisi',
            'status' => LogbookEntry::STATUS_REVISI,
            'reviewed_at' => now(),
            'tanggal_bimbingan' => now()->toDateString(),
        ]);
        $this->entry($ta, ['sesi_ke' => 2, 'topik' => 'Sudah dikirim', 'status' => LogbookEntry::STATUS_SUBMITTED]);

        $html = $this->dashboard();

        $this->assertStringContainsString('data-next-step="revision"', $html);
        $this->assertStringContainsString('Perlu Tindakan <span class="font-normal text-text-secondary">(0)</span>', $html);
        $this->assertStringNotContainsString('Tidak ada giliran Anda', $html);
        $this->assertStringContainsString('Tidak ada tindakan lain untuk Anda', $html);
        $this->assertStringContainsString('Yang sudah dikirim sedang menunggu dosen.', $html);
    }

    public function test_ubin_stage_penyelesaian_memakai_label_perlu_tindakan(): void
    {
        $ta = $this->program(['fase' => 'sidang']);
        SeminarSubmission::create([
            'mahasiswa_ta_id' => $ta->id,
            'jenis' => SeminarSubmission::JENIS_SIDANG,
            'status' => SeminarSubmission::STATUS_SUBMITTED,
            'tanggal' => now()->addDays(5)->toDateString(),
            'waktu' => '09:00',
            'lokasi' => 'Ruang A',
            'undangan_path' => 'seminar-materials/undangan.pdf',
            'undangan_original_name' => 'undangan.pdf',
            'undangan_kepada' => ['pembimbing_1'],
        ]);

        $html = $this->dashboard();

        $this->assertStringContainsString('data-next-step="completion"', $html);
        $this->assertStringContainsString('Perlu tindakan', $html);
        $this->assertStringContainsString('Sebelum '.$ta->jenisLabel().' selesai', $html);
        $this->assertStringNotContainsString('Di luar langkah berikutnya', $html);

        $ta->update(['fase' => 'achievement']);
        $finished = $this->dashboard();

        $this->assertStringContainsString('data-next-step="finished"', $finished);
        $this->assertStringContainsString('Perlu tindakan', $finished);
        $this->assertStringContainsString('Semua tahap selesai', $finished);
        $this->assertStringNotContainsString('Di luar langkah berikutnya', $finished);
    }
}
