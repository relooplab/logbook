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
use App\Services\MahasiswaDashboardService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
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

    public function test_label_hari_heatmap_mengikuti_tanggal_sel_untuk_awal_minggu_senin(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15 12:00:00', 'Asia/Jakarta'));
        try {
            $ta = $this->program();
            $heatmap = app(MahasiswaDashboardService::class)->buildHeatmap($ta, collect());
            $this->assertSame(1, Carbon::parse($heatmap[0][0]['date'])->dayOfWeekIso);

            $rows = $this->heatmapRows(view('partials.heatmap', ['heatmap' => $heatmap])->render());
            $this->assertCount(8, $rows);

            $senDays = [];
            for ($day = 0; $day < 7; $day++) {
                $date = Carbon::parse($heatmap[0][$day]['date']);
                $label = $rows[$day + 1]['label'];
                $this->assertStringContainsString($date->translatedFormat('d M Y').':', $rows[$day + 1]['html']);
                if ($date->dayOfWeekIso === 1) {
                    $this->assertSame('Sen', $label);
                    $senDays[] = $day;
                } elseif ($date->dayOfWeekIso === 3) {
                    $this->assertSame('Rab', $label);
                } elseif ($date->dayOfWeekIso === 5) {
                    $this->assertSame('Jum', $label);
                } else {
                    $this->assertSame('', $label);
                }
            }
            $this->assertCount(1, $senDays);
            $this->assertSame(0, $senDays[0]);
        } finally {
            $this->travelBack();
        }
    }

    public function test_label_hari_heatmap_tetap_benar_untuk_data_yang_dimulai_hari_minggu(): void
    {
        $start = Carbon::parse('2026-11-01'); // Minggu
        $heatmap = [];
        for ($w = 0; $w < 4; $w++) {
            $week = [];
            for ($d = 0; $d < 7; $d++) {
                $week[] = [
                    'date' => $start->copy()->addDays($w * 7 + $d)->toDateString(),
                    'count' => 0,
                ];
            }
            $heatmap[] = $week;
        }

        $rows = $this->heatmapRows(view('partials.heatmap', ['heatmap' => $heatmap])->render());
        $this->assertCount(8, $rows);
        $this->assertSame('', $rows[1]['label']); // Minggu
        $this->assertSame('Sen', $rows[2]['label']);
        $this->assertStringContainsString('02 Nov 2026:', $rows[2]['html']);
        $this->assertSame('Rab', $rows[4]['label']);
        $this->assertSame('Jum', $rows[6]['label']);
    }

    public function test_timeline_revisi_memakai_label_berbeda_tanpa_revisi_polos(): void
    {
        $ta = $this->program();
        $parent = $this->entry($ta, ['sesi_ke' => 1, 'topik' => 'Topik induk']);
        $r1 = $this->entry($ta, [
            'jenis' => LogbookEntry::JENIS_REVISI,
            'sesi_ke' => null,
            'parent_entry_id' => $parent->id,
            'revision_round' => 1,
            'topik' => 'Putaran satu',
        ]);
        $r2 = $this->entry($ta, [
            'jenis' => LogbookEntry::JENIS_REVISI,
            'sesi_ke' => null,
            'parent_entry_id' => $parent->id,
            'revision_round' => 2,
            'topik' => 'Putaran dua',
        ]);
        $orphan = $this->entry($ta, [
            'jenis' => LogbookEntry::JENIS_REVISI,
            'sesi_ke' => null,
            'revision_round' => 0,
            'topik' => 'Topik yatim',
        ]);
        $r1->forceFill(['created_at' => now()->subMinutes(2)])->save();
        $r2->forceFill(['created_at' => now()->subMinute()])->save();
        $orphan->forceFill(['created_at' => now()->subMinutes(3)])->save();

        $service = app(MahasiswaDashboardService::class);
        $entries = $ta->entries()->latest()->get();
        $labels = collect($service->buildTimeline($ta, $entries))->pluck('label')->all();

        $this->assertContains('Jawaban Sesi 1 · putaran 1', $labels);
        $this->assertContains('Jawaban Sesi 1 · putaran 2', $labels);
        $this->assertContains('Jawaban baru "Topik yatim"', $labels);
        $this->assertNotContains('Revisi', $labels);

        // Koleksi biasa (bukan Eloquent Collection) tetap aman.
        $plainLabels = collect($service->buildTimeline($ta, collect($entries)))->pluck('label')->all();
        $this->assertContains('Jawaban Sesi 1 · putaran 1', $plainLabels);
        $this->assertContains('Jawaban Sesi 1 · putaran 2', $plainLabels);
    }

    /**
     * @return array<int, array{label: string, html: string}>
     */
    private function heatmapRows(string $html): array
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8" ?><div>'.$html.'</div>');
        $xpath = new \DOMXPath($dom);
        $rows = [];
        foreach ($xpath->query('//table/tr') as $tr) {
            $cells = $xpath->query('./td', $tr);
            $rows[] = [
                'label' => trim($cells->item(0)?->textContent ?? ''),
                'html' => $dom->saveHTML($tr),
            ];
        }

        return $rows;
    }
}
