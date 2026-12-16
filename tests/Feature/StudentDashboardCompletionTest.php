<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\FinalizationApproval;
use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\SeminarSubmission;
use App\Models\StudyProgram;
use App\Models\ThesisFinalization;
use App\Models\University;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Dashboard mahasiswa tahap penyelesaian (varian A): setelah bahan sidang dikirim,
 * kartu utama berganti menjadi jalur menuju Selesai dan "Perlu Tindakan" tidak lagi
 * terbaca "sudah beres" selama berkas finalisasi belum lengkap.
 */
class StudentDashboardCompletionTest extends TestCase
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
            'name' => 'Cronika Angelie '.$id,
            'email' => 'completion-'.$id.'@example.test',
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
            'name' => 'Dr. Sarah Patumona',
            'email' => 'dosen-completion-'.$id.'@example.test',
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
            'fase' => 'sidang',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Inventarisasi emisi CH4 TPA',
            'target_sesi' => 7,
        ], $attrs));
    }

    private function bahanSidang(MahasiswaTa $ta, int $daysFromNow): SeminarSubmission
    {
        return SeminarSubmission::create([
            'mahasiswa_ta_id' => $ta->id,
            'jenis' => SeminarSubmission::JENIS_SIDANG,
            'status' => SeminarSubmission::STATUS_SUBMITTED,
            'tanggal' => now()->addDays($daysFromNow)->toDateString(),
            'waktu' => '13:30',
            'lokasi' => 'Smartclass',
            'undangan_path' => 'seminar-materials/undangan.pdf',
            'undangan_original_name' => 'undangan.pdf',
            'undangan_kepada' => ['pembimbing_1'],
        ]);
    }

    private function finalization(MahasiswaTa $ta, array $states): ThesisFinalization
    {
        $attrs = [];
        foreach ($states as $item => $state) {
            $attrs[$item.'_status'] = $state;
            if (in_array($item, ThesisFinalization::FILE_ITEMS, true)) {
                $attrs[$item.'_path'] = 'finalization/'.$ta->id.'/'.$item.'.pdf';
            } else {
                $attrs[$item] = 'Isi '.$item;
            }
        }
        $f = $ta->finalization()->create($attrs);
        foreach ($states as $item => $state) {
            if ($state !== 'draft') {
                FinalizationApproval::create([
                    'finalization_id' => $f->id, 'item' => $item, 'pembimbing_id' => $this->dosen->id,
                    'status' => match ($state) { 'approved' => 'approved', 'rejected' => 'rejected', default => 'pending' },
                    'alasan' => $state === 'rejected' ? 'Tanda tangan Kaprodi belum ada.' : null,
                ]);
            }
        }

        return $f;
    }

    private function dashboard(): string
    {
        return $this->actingAs($this->student)->get(route('dashboard'))->assertOk()->getContent();
    }

    private function main(string $html): string
    {
        return Str::between($html, '<main', '</main>');
    }

    public function test_fase_sidang_tanpa_bahan_tetap_milestone_kirim_bahan(): void
    {
        $this->program();
        $html = $this->dashboard();

        $this->assertStringContainsString('data-next-step="seminar"', $html);
        $this->assertStringNotContainsString('data-completion=', $html);
    }

    public function test_bahan_sidang_terkirim_menampilkan_jalur_dengan_sidang_sebagai_langkah_sekarang(): void
    {
        $ta = $this->program();
        $this->bahanSidang($ta, 10);
        $html = $this->dashboard();

        $this->assertStringContainsString('data-next-step="completion"', $html);
        $this->assertStringContainsString('data-completion-step="sidang" data-state="now"', $html);
        $this->assertStringContainsString('data-completion-step="selesai" data-state="goal"', $html);
        $this->assertStringContainsString('Sidang, lalu penyelesaian TA', $html);
        $this->assertStringContainsString('Mulai siapkan berkas finalisasi', $html);
        $this->assertStringContainsString(route('finalization.index', $ta), $html);
        // Milestone "Kirim Bahan" lama tidak lagi muncul di mana pun.
        $this->assertStringNotContainsString('Kirim Bahan Seminar/Sidang', $html);
        $this->assertSame(1, substr_count($this->main($html), 'btn-primary'));
    }

    public function test_setelah_sidang_berkas_finalisasi_jadi_fokus_dan_perlu_tindakan(): void
    {
        $ta = $this->program();
        $this->bahanSidang($ta, -62);
        LogbookEntry::create([
            'mahasiswa_ta_id' => $ta->id, 'jenis' => LogbookEntry::JENIS_LOGBOOK, 'sesi_ke' => 1,
            'topik' => 'Perbaikan data sidang', 'status' => LogbookEntry::STATUS_SUBMITTED,
            'tanggal_bimbingan' => now()->subDays(55)->toDateString(), 'submitted_at' => now()->subDays(55),
        ]);
        $html = $this->dashboard();

        $this->assertStringContainsString('Satu tahap lagi: penyelesaian TA', $html);
        $this->assertStringContainsString('data-completion-step="sidang" data-state="done"', $html);
        $this->assertStringContainsString('hasil belum dicatat dosen', $html);
        $this->assertStringContainsString('data-completion-step="perbaikan" data-state="wait"', $html);
        $this->assertStringContainsString('data-completion-step="berkas" data-state="now"', $html);
        $this->assertStringContainsString('Lengkapi 5 berkas finalisasi', $html);
        $this->assertStringContainsString('Mulai finalisasi', $html);
        // Perlu Tindakan menghitung berkas finalisasi; perbaikan yang menunggu dosen tampil terpisah.
        $this->assertMatchesRegularExpression('/Perlu Tindakan <span[^>]*>\(1\)<\/span>/', $html);
        $this->assertStringContainsString('data-task="finalisasi"', $html);
        $this->assertStringContainsString('data-waiting="perbaikan"', $html);
        $this->assertStringNotContainsString('Tidak ada tindakan lain yang tertunda', $html);
        // Kartu Perjalanan: progres penyelesaian menggantikan progres sesi & ritme.
        $this->assertStringContainsString('Penyelesaian: 1 dari 4 langkah', $html);
        $this->assertStringContainsString('ditetapkan dosen pembimbing/penguji', $html);
        $this->assertStringNotContainsString('Fase ditetapkan oleh dosen pembimbing.', $html);
        $this->assertStringNotContainsString('Ritme:', $html);
        $this->assertSame(1, substr_count($this->main($html), 'btn-primary'));
    }

    public function test_berkas_ditolak_jadi_fokus_dengan_alasan_dosen(): void
    {
        $ta = $this->program();
        $this->bahanSidang($ta, -30);
        $this->finalization($ta, ['abstrak' => 'approved', 'keyword' => 'approved', 'cover' => 'approved', 'pengesahan' => 'rejected', 'full_file' => 'submitted']);
        $html = $this->dashboard();

        $this->assertStringContainsString('data-completion="danger"', $html);
        $this->assertStringContainsString('Perbaiki lembar pengesahan', $html);
        $this->assertStringContainsString('Tanda tangan Kaprodi belum ada.', $html);
        $this->assertStringContainsString('data-completion-step="berkas" data-state="action"', $html);
        $this->assertStringContainsString('data-completion-step="persetujuan" data-state="wait"', $html);
        $this->assertStringContainsString('data-waiting="finalisasi"', $html);
    }

    public function test_semua_berkas_terkirim_menunggu_dosen_tanpa_kesan_selesai(): void
    {
        $ta = $this->program();
        $this->bahanSidang($ta, -30);
        $this->finalization($ta, ['abstrak' => 'approved', 'keyword' => 'approved', 'cover' => 'approved', 'pengesahan' => 'submitted', 'full_file' => 'submitted']);
        $html = $this->dashboard();

        $this->assertStringContainsString('data-completion="pending"', $html);
        $this->assertStringContainsString('2 berkas menunggu persetujuan Dr. Sarah Patumona', $html);
        $this->assertStringContainsString('Lihat status berkas', $html);
        $this->assertMatchesRegularExpression('/Perlu Tindakan <span[^>]*>\(0\)<\/span>/', $html);
        $this->assertStringContainsString('data-waiting="finalisasi"', $html);
        $this->assertStringNotContainsString('Tidak ada tindakan lain yang tertunda', $html);
    }

    public function test_label_tahap_persetujuan_memakai_istilah_dosen_terkait(): void
    {
        $ta = $this->program();
        $this->bahanSidang($ta, -30);
        $this->finalization($ta, ['abstrak' => 'approved', 'keyword' => 'approved', 'cover' => 'approved', 'pengesahan' => 'approved', 'full_file' => 'submitted']);
        $html = $this->dashboard();

        $this->assertStringContainsString('Persetujuan dosen', $html);
        $this->assertStringNotContainsString('Persetujuan pembimbing', $html);
        $this->assertStringContainsString('data-completion-step="persetujuan" data-state="wait"', $html);
    }

    public function test_selesai_ditetapkan_dosen_menampilkan_kartu_selesai(): void
    {
        $ta = $this->program([
            'fase' => 'achievement', 'selesai_at' => now(), 'selesai_oleh_id' => $this->dosen->id,
            'selesai_cara' => MahasiswaTa::SELESAI_DITETAPKAN, 'selesai_catatan' => 'Berkas fisik sudah diterima prodi.',
        ]);
        $this->bahanSidang($ta, -30);
        $html = $this->dashboard();

        $this->assertStringContainsString('data-next-step="finished"', $html);
        $this->assertStringContainsString('data-completion="selesai"', $html);
        $this->assertStringContainsString('Selamat! TA Anda selesai', $html);
        $this->assertStringContainsString('Ditetapkan selesai oleh Dr. Sarah Patumona', $html);
        $this->assertStringContainsString('Catatan dosen: Berkas fisik sudah diterima prodi.', $html);
        $this->assertStringContainsString('Unduh rekap bimbingan (PDF)', $html);
        $this->assertStringContainsString('data-completion-step="selesai" data-state="done"', $html);
        $this->assertStringContainsString('Semua tahap selesai', $html);
    }
}
