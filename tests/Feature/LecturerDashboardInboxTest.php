<?php

namespace Tests\Feature;

use App\Models\DosenChangeApproval;
use App\Models\DosenChangeRequest;
use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\SeminarSubmission;
use App\Models\SeminarSubmissionRead;
use App\Models\Sidang;
use App\Models\SidangGrade;
use App\Models\User;
use App\Support\DosenRoster;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Dashboard dosen gabungan A+B: Kotak masuk (semua yang menunggu keputusan) + tabel Mahasiswa aktif.
 */
class LecturerDashboardInboxTest extends TestCase
{
    use DatabaseTransactions;

    private User $dosen;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['mahasiswa', 'dosen'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->dosen = $this->user('dosen', 'Dr. Andi Pratama, S.T., M.T.');
    }

    private function user(string $role, ?string $name = null): User
    {
        $id = uniqid();
        $user = User::create([
            'name' => $name ?? 'Mhs '.$id,
            'email' => $id.'@t.test',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nim' => $role === 'mahasiswa' ? 'NIM'.$id : null,
            'nidn' => $role === 'dosen' ? 'NIDN'.$id : null,
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function program(array $attrs = [], ?User $student = null): MahasiswaTa
    {
        return MahasiswaTa::create($attrs + [
            'user_id' => ($student ?? $this->user('mahasiswa'))->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'target_sesi' => 7,
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
        ]);
    }

    private function dashboard(): string
    {
        return $this->actingAs($this->dosen)->get(route('dashboard'))->assertOk()->getContent();
    }

    private function main(string $html): string
    {
        return Str::between($html, '<main', '</main>');
    }

    public function test_sapaan_tanpa_gelar_belakang_dan_tanpa_tombol_header(): void
    {
        $this->program();
        $html = $this->dashboard();
        $main = $this->main($html);

        $this->assertStringContainsString('Halo, Dr. Andi Pratama', $html);
        $this->assertStringNotContainsString('M.T..', $html);
        // Tanpa logbook menunggu, dashboard tidak punya tombol utama sama sekali (header lama punya 1).
        $this->assertSame(0, preg_match_all('/class="[^"]*\bbtn-primary\b/', $main));
        // Tidak ada kode Blade yang bocor ke HTML.
        $this->assertStringNotContainsString('@__raw_block', $html);
        $this->assertStringNotContainsString('{{', $main);
    }

    public function test_persetujuan_tampil_di_kotak_masuk_dengan_batas_dan_banner_layout_tidak_dobel(): void
    {
        config(['app.enforce_dosen_pending_approval' => true, 'app.dosen_pending_approval_deadline_days' => 4]);
        $this->program();
        $student = $this->user('mahasiswa', 'Nadia Kusuma');
        $this->program(['status_ta' => MahasiswaTa::STATUS_PENDING_APPROVAL], $student)
            ->forceFill(['created_at' => now()->subDays(2)])->save();

        $html = $this->dashboard();

        $this->assertStringContainsString('data-inbox-kind="approval"', $html);
        $this->assertStringContainsString('Permintaan bimbingan: Nadia Kusuma', $html);
        $this->assertStringContainsString('meminta Anda sebagai Pembimbing 1', $html);
        $this->assertStringContainsString('Batas ', $html);
        $this->assertStringContainsString(route('approval.index'), $html);
        // Banner layout tidak diulang di dashboard, tetapi tetap ada di halaman lain.
        $this->assertStringNotContainsString('Keputusan Persetujuan', $html);
        $this->actingAs($this->dosen)->get(route('dosen.mahasiswa-saya'))->assertOk()->assertSee('Keputusan Persetujuan');
    }

    public function test_review_fifo_dengan_satu_tombol_utama_quick_review_dan_waktu_berbahasa_indonesia(): void
    {
        $ta = $this->program();
        foreach ([3 => 'Lama', 1 => 'Baru'] as $hours => $topik) {
            LogbookEntry::create([
                'mahasiswa_ta_id' => $ta->id, 'dosen_id' => $this->dosen->id, 'jenis' => LogbookEntry::JENIS_LOGBOOK,
                'sesi_ke' => $hours, 'topik' => $topik, 'status' => LogbookEntry::STATUS_SUBMITTED, 'submitted_at' => now()->subHours($hours),
            ]);
        }

        $html = $this->dashboard();
        $main = $this->main($html);

        $this->assertTrue(strpos($main, 'Logbook sesi 3: Lama') < strpos($main, 'Logbook sesi 1: Baru'), 'Kotak masuk harus FIFO.');
        $this->assertSame(1, preg_match_all('/class="[^"]*\bbtn-primary\b/', $main));
        $this->assertStringContainsString(route('quick-review.index'), $main);
        $this->assertStringContainsString('yang lalu', $main);
        $this->assertStringNotContainsString(' ago', $main);
    }

    public function test_bahan_seminar_belum_dibaca_dan_nilai_sidang_belum_diisi_masuk_kotak_masuk(): void
    {
        $ta = $this->program(['fase' => 'sidang']);
        $unread = SeminarSubmission::create([
            'mahasiswa_ta_id' => $ta->id, 'jenis' => SeminarSubmission::JENIS_SIDANG,
            'tanggal' => now()->addDays(10)->toDateString(), 'waktu' => '09:00',
            'undangan_path' => 'x.pdf', 'undangan_original_name' => 'x.pdf', 'undangan_kepada' => ['pembimbing_1'],
            'status' => SeminarSubmission::STATUS_SUBMITTED,
        ]);
        $read = SeminarSubmission::create([
            'mahasiswa_ta_id' => $ta->id, 'jenis' => SeminarSubmission::JENIS_PROPOSAL,
            'tanggal' => now()->addDays(12)->toDateString(), 'waktu' => '10:00',
            'undangan_path' => 'y.pdf', 'undangan_original_name' => 'y.pdf', 'undangan_kepada' => ['pembimbing_1'],
            'status' => SeminarSubmission::STATUS_SUBMITTED,
        ]);
        SeminarSubmissionRead::create(['seminar_submission_id' => $read->id, 'user_id' => $this->dosen->id, 'read_at' => now()]);

        $sidang = Sidang::create(['mahasiswa_ta_id' => $ta->id, 'jenis' => Sidang::JENIS_SIDANG, 'tanggal' => now()->subDays(5)->toDateString()]);
        SidangGrade::create(['sidang_id' => $sidang->id, 'user_id' => $this->dosen->id, 'role' => 'pembimbing_1']);
        $filled = Sidang::create(['mahasiswa_ta_id' => $ta->id, 'jenis' => Sidang::JENIS_PROPOSAL, 'tanggal' => now()->subDays(40)->toDateString()]);
        SidangGrade::create(['sidang_id' => $filled->id, 'user_id' => $this->dosen->id, 'role' => 'pembimbing_1', 'nilai' => 80, 'filled_at' => now()]);

        $response = $this->actingAs($this->dosen)->get(route('dashboard'))->assertOk();
        $html = $response->getContent();

        $this->assertSame(1, $response->viewData('inboxCounts')['seminar']);
        $this->assertSame(1, $response->viewData('inboxCounts')['grade']);
        $this->assertStringContainsString(route('seminar-submission.show', $unread), $html);
        $this->assertStringNotContainsString(route('seminar-submission.show', $read).'"', Str::between($html, 'inbox-heading', 'agenda-heading'));
        $this->assertStringContainsString(route('dosen-sidang.index').'#nilai-saya', $html);
        // Kolom "Menunggu Anda" memakai data yang sama dengan kotak masuk.
        $this->assertEquals(['seminar' => 1, 'grade' => 1], $response->viewData('roster')->first()['waiting']);
        // Agenda 30 hari memuat seminar yang akan datang (dibaca atau belum).
        $this->assertSame(2, $response->viewData('agendaCount'));
    }

    public function test_usulan_penguji_masuk_kotak_masuk(): void
    {
        $ta = $this->program();
        $other = $this->user('dosen', 'Dr. Budi');
        $request = DosenChangeRequest::create([
            'mahasiswa_ta_id' => $ta->id, 'requester_id' => $ta->user_id, 'proposed_role' => DosenChangeRequest::ROLE_PENGUJI_1,
            'proposed_dosen_id' => $other->id, 'status' => DosenChangeRequest::STATUS_PENDING,
        ]);
        DosenChangeApproval::create(['request_id' => $request->id, 'dosen_id' => $this->dosen->id, 'status' => DosenChangeApproval::STATUS_PENDING]);

        $html = $this->dashboard();

        $this->assertStringContainsString('data-inbox-kind="penguji"', $html);
        $this->assertStringContainsString('Dr. Budi sebagai Penguji 1', $html);
    }

    public function test_tabel_hanya_program_aktif_dengan_peran_dan_ritme_apa_adanya(): void
    {
        $baru = $this->program([], $this->user('mahasiswa', 'Raka Baru'));
        $this->program(['pembimbing_1_id' => $this->user('dosen')->id, 'penguji_1_id' => $this->dosen->id], $this->user('mahasiswa', 'Fajar Diuji'));
        $this->program(['status_ta' => MahasiswaTa::STATUS_TAMAT], $this->user('mahasiswa', 'Sudah Lulus'));
        $this->program(['status_ta' => MahasiswaTa::STATUS_NONAKTIF], $this->user('mahasiswa', 'Sedang Cuti'));
        $jarang = $this->program([], $this->user('mahasiswa', 'Lama Hilang'));
        LogbookEntry::create([
            'mahasiswa_ta_id' => $jarang->id, 'dosen_id' => $this->dosen->id, 'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 1, 'topik' => 'Awal', 'status' => LogbookEntry::STATUS_APPROVED, 'tanggal_bimbingan' => now()->subDays(50)->toDateString(),
        ]);

        $response = $this->actingAs($this->dosen)->get(route('dashboard'))->assertOk();
        $html = $response->getContent();
        $rows = $response->viewData('roster')->keyBy('name');

        // Urutan: perlu perhatian dulu, lalu belum ada bimbingan (abjad).
        $this->assertSame(['Lama Hilang', 'Fajar Diuji', 'Raka Baru'], $rows->keys()->all());
        $this->assertStringNotContainsString('Sudah Lulus', $html);
        $this->assertStringNotContainsString('Sedang Cuti', $html);
        $this->assertSame('Penguji 1', $rows['Fajar Diuji']['role']);
        $this->assertSame('Belum ada bimbingan', $rows['Raka Baru']['ritme']['label']);
        $this->assertSame('Lama tidak bimbingan', $rows['Lama Hilang']['ritme']['label']);
        $this->assertSame(1, $rows['Lama Hilang']['approved']);
        $this->assertContains('attention', $rows['Lama Hilang']['filters']);
        $this->assertContains('new', $rows['Raka Baru']['filters']);
        $this->assertStringNotContainsString('Kritis', $html);
        $this->assertStringContainsString(route('mahasiswa-ta.show', $baru), $html);
    }

    public function test_dosen_baru_melihat_checklist_c1_c3(): void
    {
        // Afiliasi parsial (tanpa prodi) = C1 belum selesai, sama dengan gate EnsureDosenAffiliation.
        $univ = \App\Models\University::create(['name' => 'Univ Uji '.uniqid()]);
        $this->dosen->universities()->attach($univ->id, ['is_primary' => true, 'status' => 'active']);
        $this->assertFalse($this->dosen->hasCompleteAffiliation());
        $this->assertStringContainsString('data-onboarding-step="c1" data-state="now"', $this->dashboard());

        $fac = \App\Models\Faculty::create(['university_id' => $univ->id, 'name' => 'Fakultas Teknik']);
        $dept = \App\Models\Department::create(['faculty_id' => $fac->id, 'name' => 'Teknik Lingkungan']);
        $prodi = \App\Models\StudyProgram::create(['department_id' => $dept->id, 'name' => 'S1 Teknik Lingkungan', 'code' => 'TL'.substr(uniqid(), -4)]);
        $this->dosen->universities()->updateExistingPivot($univ->id, ['faculty_id' => $fac->id, 'department_id' => $dept->id, 'study_program_id' => $prodi->id]);
        $this->assertTrue($this->dosen->fresh()->hasCompleteAffiliation());
        $html = $this->dashboard();

        $this->assertStringContainsString('Siap menerima mahasiswa bimbingan', $html);
        foreach (['c1', 'c2', 'c3'] as $topic) {
            $this->assertStringContainsString('data-onboarding-step="'.$topic.'"', $html);
            $this->assertStringContainsString(route('petunjuk.show', $topic), $html);
        }
        $this->assertStringContainsString('data-onboarding-step="c2" data-state="now"', $html);
        $this->assertStringNotContainsString('inbox-heading', $html);

        $this->dosen->update(['jadwal_bimbingan_url' => 'https://cal.example/andi']);
        $this->assertStringContainsString('data-onboarding-step="c3" data-state="now"', $this->dashboard());
    }

    public function test_dosen_dengan_mahasiswa_lulus_saja_tidak_melihat_checklist(): void
    {
        $this->program(['status_ta' => MahasiswaTa::STATUS_TAMAT]);
        $html = $this->dashboard();

        $this->assertStringNotContainsString('Siap menerima mahasiswa bimbingan', $html);
        $this->assertStringContainsString('Belum ada mahasiswa aktif', $html);
    }

    public function test_prime_regularity_sama_dengan_perhitungan_per_program(): void
    {
        $ta = $this->program();
        foreach ([40, 25, 12, 3] as $i => $days) {
            LogbookEntry::create([
                'mahasiswa_ta_id' => $ta->id, 'dosen_id' => $this->dosen->id, 'jenis' => LogbookEntry::JENIS_LOGBOOK,
                'sesi_ke' => $i + 1, 'topik' => 'S'.$i, 'status' => LogbookEntry::STATUS_APPROVED, 'tanggal_bimbingan' => now()->subDays($days)->toDateString(),
            ]);
        }
        $kosong = $this->program();

        Cache::flush();
        MahasiswaTa::primeRegularity(collect([$ta, $kosong]));

        $this->assertSame($ta->computeRegularity(), Cache::get(MahasiswaTa::regularityCacheKey($ta->id)));
        $this->assertSame($kosong->computeRegularity(), Cache::get(MahasiswaTa::regularityCacheKey($kosong->id)));
        $this->assertSame(['status' => 'green', 'days_since' => 3, 'avg_interval' => 12], $ta->computeRegularity());
    }

    public function test_label_ritme_mengikuti_ambang_regularity(): void
    {
        $ritme = fn (array $daysAgo) => DosenRoster::ritme(MahasiswaTa::regularityFromDates(
            collect($daysAgo)->map(fn ($d) => now()->subDays($d)->startOfDay())
        ));

        $this->assertSame('Teratur', $ritme([14])['label']);
        $this->assertSame('Mulai jarang', $ritme([15])['label']);
        $this->assertSame('Mulai jarang', $ritme([40])['label']);
        $this->assertSame('Lama tidak bimbingan', $ritme([41])['label']);
        $this->assertSame('Belum ada bimbingan', $ritme([])['label']);
        // Tanggal masa depan (data impor) dianggap bimbingan hari ini; satu sesi = asumsi tiap 14 hari.
        $this->assertSame('Hari ini · biasanya tiap 14 hari', $ritme([-3])['detail']);
        $this->assertSame('7 hari lalu · biasanya tiap 7 hari', $ritme([7, 14, 21])['detail']);
    }
}
