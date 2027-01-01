<?php

namespace Tests\Feature\GoogleDrive;

use App\Models\MahasiswaTa;
use App\Models\ThesisFinalization;
use App\Services\GoogleDrive\BackupItem;
use App\Services\GoogleDrive\BackupPlan;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * BackupPlan::for(User): himpunan yang di-backup (mahasiswa & dosen).
 */
class BackupPlanTest extends TestCase
{
    use DatabaseTransactions;
    use GoogleDriveFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGoogleDrive();
    }

    // ------------------------------------------------------------------ akar

    public function test_empty_and_missing_files_create_no_tree(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $dosen = $this->makeUser('dosen');
        $program = $this->makeProgram($mhs, ['pembimbing_1_id' => $dosen->id]);
        $this->assertSame([], BackupPlan::for($dosen));
        $file = $this->makeWorkspaceFile($program, ['is_archived' => true]);
        Storage::disk('local')->delete($file->path);
        $this->assertSame([], BackupPlan::for($mhs));
        $this->assertSame([], BackupPlan::for($dosen));
    }

    public function test_same_student_has_separate_ta_and_kp_under_program_roots(): void
    {
        $mhs = $this->makeUser('mahasiswa', 'Ahmad');
        $dosen = $this->makeUser('dosen');
        $roles = ['pembimbing_1_id' => $dosen->id];
        $ta = $this->makeProgram($mhs, $roles);
        $kp = $this->makeProgram($mhs, $roles, ['jenis' => MahasiswaTa::JENIS_KP, 'fase' => 'seminar_kp']);
        $this->makeWorkspaceFile($ta, ['original_name' => 'ta.pdf']);
        $this->makeWorkspaceFile($kp, ['original_name' => 'kp.pdf']);
        $plan = $this->planKeyed($dosen);
        $this->assertArrayNotHasKey('own', $plan);
        $this->assertArrayNotHasKey('mhs', $plan);
        foreach ([$ta->id => 'Tugas Akhir', $kp->id => 'Kerja Praktik'] as $id => $label) {
            $student = $plan['mhs:'.$id];
            $this->assertSame('Ahmad ('.$mhs->nim.')', $student->name);
            $this->assertSame($label, $plan[$student->parentKey]->name);
            $this->assertSame('root', $plan[$student->parentKey]->parentKey);
        }
    }

    public function test_root_folder_is_first_item_with_exact_name(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $this->makeWorkspaceFile($this->makeProgram($mhs));
        $plan = BackupPlan::for($mhs);

        $this->assertNotEmpty($plan);
        $this->assertSame('root', $plan[0]->key);
        $this->assertSame('Logbook – Backup', $plan[0]->name);
        $this->assertSame(BackupItem::KIND_FOLDER, $plan[0]->kind);
        $this->assertNull($plan[0]->parentKey);
        $this->assertNull($plan[0]->version);
    }

    // ------------------------------------------------------------------ mahasiswa

    public function test_mahasiswa_plan_contains_only_own_programs(): void
    {
        $mhsA = $this->makeUser('mahasiswa');
        $mhsB = $this->makeUser('mahasiswa');
        $programA = $this->makeProgram($mhsA);
        $programB = $this->makeProgram($mhsB);

        $this->makeWorkspaceFile($programA);
        $this->makeWorkspaceFile($programB);
        $plan = $this->planKeyed($mhsA);

        $this->assertArrayHasKey('ta:'.$programA->id, $plan);
        $this->assertArrayNotHasKey('ta:'.$programB->id, $plan);
        $this->assertArrayNotHasKey('kp:'.$programB->id, $plan);
        $this->assertArrayHasKey('ta:'.$programA->id.':ws', $plan);
    }

    public function test_program_member_also_gets_program_in_plan(): void
    {
        $owner = $this->makeUser('mahasiswa');
        $member = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($owner);
        $program->members()->attach($member->id);
        $this->makeWorkspaceFile($program);

        $plan = $this->planKeyed($member);

        $this->assertArrayHasKey('ta:'.$program->id, $plan);
        $this->assertSame('Tugas Akhir', $plan['ta:'.$program->id]->name);
        $this->assertSame('root', $plan['ta:'.$program->id]->parentKey);
    }

    public function test_kp_program_folder_is_named_kerja_praktik(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs, [], ['jenis' => MahasiswaTa::JENIS_KP, 'fase' => 'seminar_kp']);

        $this->makeWorkspaceFile($program);
        $plan = $this->planKeyed($mhs);

        $this->assertArrayHasKey('kp:'.$program->id, $plan);
        $this->assertSame('Kerja Praktik', $plan['kp:'.$program->id]->name);
    }

    public function test_workspace_files_go_to_bab_folder_and_archived_to_arsip(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);

        $bab1 = $this->makeWorkspaceFile($program, ['bab' => 'Bab 1', 'original_name' => 'bab1.pdf']);
        $arsip = $this->makeWorkspaceFile($program, ['bab' => 'Bab 1', 'original_name' => 'lama.pdf', 'is_archived' => true]);

        $plan = $this->planKeyed($mhs);
        $prefix = 'ta:'.$program->id;

        $babKey = $prefix.':ws:bab:'.sha1('bab 1');
        $arsipKey = $prefix.':ws:arsip';

        $this->assertSame('Bab 1', $plan[$babKey]->name);
        $this->assertSame($prefix.':ws', $plan[$babKey]->parentKey);
        $this->assertSame('Arsip', $plan[$arsipKey]->name);
        $this->assertSame($prefix.':ws', $plan[$arsipKey]->parentKey);

        $this->assertSame($babKey, $plan['wf:'.$bab1->id]->parentKey);
        $this->assertSame($arsipKey, $plan['wf:'.$arsip->id]->parentKey);
    }

    public function test_file_without_bab_goes_to_tanpa_bab_folder(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);
        $file = $this->makeWorkspaceFile($program, ['bab' => null]);

        $plan = $this->planKeyed($mhs);
        $key = 'ta:'.$program->id.':ws:tanpa-bab';

        $this->assertArrayHasKey($key, $plan);
        $this->assertSame('Tanpa bab', $plan[$key]->name);
        $this->assertSame($key, $plan['wf:'.$file->id]->parentKey);
    }

    public function test_workspace_file_version_is_path_and_size(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);
        $file = $this->makeWorkspaceFile($program, ['path' => 'workspace/a.pdf'], null, 'sembilan!');

        $plan = $this->planKeyed($mhs);

        $this->assertSame('workspace/a.pdf|9', $plan['wf:'.$file->id]->version);
        $this->assertSame('local', $plan['wf:'.$file->id]->disk);
        $this->assertSame('application/pdf', $plan['wf:'.$file->id]->mime);
    }

    public function test_bab_capitalization_differences_share_one_folder(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);

        $first = $this->makeWorkspaceFile($program, ['bab' => 'Bab 1']);
        $second = $this->makeWorkspaceFile($program, ['bab' => 'BAB 1']);
        $third = $this->makeWorkspaceFile($program, ['bab' => '  bab 1 ']);

        $plan = $this->planKeyed($mhs);
        $prefix = 'ta:'.$program->id;

        $babFolders = array_filter(
            array_keys($plan),
            fn (string $key) => str_starts_with($key, $prefix.':ws:bab:')
        );

        $this->assertCount(1, $babFolders);
        $key = $prefix.':ws:bab:'.sha1('bab 1');
        $this->assertSame($key, $plan['wf:'.$first->id]->parentKey);
        $this->assertSame($key, $plan['wf:'.$second->id]->parentKey);
        $this->assertSame($key, $plan['wf:'.$third->id]->parentKey);
        $this->assertSame('Bab 1', $plan[$key]->name);
    }

    public function test_two_ta_programs_for_same_user_get_distinct_names(): void
    {
        // Unique index (user_id, jenis) adalah constraint DB; data lama bisa
        // punya >1 program sejenis, jadi aturan penamaan harus tetap benar.
        DB::statement('DROP INDEX mahasiswa_ta_user_id_jenis_unique');

        $mhs = $this->makeUser('mahasiswa');
        $first = $this->makeProgram($mhs);
        $second = $this->makeProgram($mhs);
        $this->makeWorkspaceFile($first);
        $this->makeWorkspaceFile($second);

        $first->forceFill(['created_at' => '2025-05-01 00:00:00'])->save();
        $second->forceFill(['created_at' => '2026-05-01 00:00:00'])->save();

        $plan = $this->planKeyed($mhs);

        $this->assertSame('Tugas Akhir 2025', $plan['ta:'.$first->id]->name);
        $this->assertSame('Tugas Akhir 2026', $plan['ta:'.$second->id]->name);
        $this->assertNotSame($plan['ta:'.$first->id]->name, $plan['ta:'.$second->id]->name);
    }

    public function test_two_ta_programs_in_same_year_get_id_suffix(): void
    {
        DB::statement('DROP INDEX mahasiswa_ta_user_id_jenis_unique');

        $mhs = $this->makeUser('mahasiswa');
        $first = $this->makeProgram($mhs);
        $second = $this->makeProgram($mhs);
        $this->makeWorkspaceFile($first);
        $this->makeWorkspaceFile($second);

        $first->forceFill(['created_at' => '2026-01-10 00:00:00'])->save();
        $second->forceFill(['created_at' => '2026-08-10 00:00:00'])->save();

        $plan = $this->planKeyed($mhs);

        $this->assertSame('Tugas Akhir 2026 (#'.$first->id.')', $plan['ta:'.$first->id]->name);
        $this->assertSame('Tugas Akhir 2026 (#'.$second->id.')', $plan['ta:'.$second->id]->name);
    }

    public function test_dangerous_names_are_sanitized(): void
    {
        $mhs = $this->makeUser('mahasiswa', 'Nama/Aneh');
        $dosen = $this->makeUser('dosen');
        $program = $this->makeProgram($mhs, ['pembimbing_1_id' => $dosen->id]);

        $weird = $this->makeWorkspaceFile($program, ['original_name' => "lap/oran\\gan\tbaru.pdf", 'bab' => 'Bab 1/2']);
        $blank = $this->makeWorkspaceFile($program, ['original_name' => '   ']);
        $long = $this->makeWorkspaceFile($program, ['original_name' => str_repeat('a', 200).'.pdf']);

        $plan = $this->planKeyed($dosen);

        $this->assertSame('lap-oran-gan-baru.pdf', $plan['wf:'.$weird->id]->name);
        $this->assertSame('Tanpa nama', $plan['wf:'.$blank->id]->name);
        $this->assertLessThanOrEqual(120, mb_strlen($plan['wf:'.$long->id]->name));
        $this->assertSame('Bab 1-2', $plan['mhs:'.$program->id.':ws:bab:'.sha1('bab 1/2')]->name);
        $this->assertStringContainsString('Nama-Aneh', $plan['mhs:'.$program->id]->name);
        $this->assertStringNotContainsString('/', $plan['mhs:'.$program->id]->name);
    }

    public function test_mahasiswa_plan_has_no_finalization_folder(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);
        $this->makeWorkspaceFile($program);
        Storage::disk('local')->put('final/cover.pdf', 'COVER');
        $this->makeFinalization($program, [
            'cover_path' => 'final/cover.pdf',
            'cover_original_name' => 'cover.pdf',
            'cover_status' => ThesisFinalization::STATUS_APPROVED,
        ]);

        $plan = $this->planKeyed($mhs);

        foreach (array_keys($plan) as $key) {
            $this->assertStringNotContainsString(':fin', $key);
        }
    }

    // ------------------------------------------------------------------ dosen

    public function test_dosen_pembimbing_gets_mahasiswa_folder_with_expected_name(): void
    {
        $mhs = $this->makeUser('mahasiswa', 'Budi Santoso');
        $dosen = $this->makeUser('dosen');
        $program = $this->makeProgram($mhs, ['pembimbing_1_id' => $dosen->id]);
        $this->makeWorkspaceFile($program);

        $plan = $this->planKeyed($dosen);
        $folderKey = 'mhs:'.$program->id;

        $this->assertSame('Tugas Akhir', $plan['program:ta']->name);
        $this->assertSame('root', $plan['program:ta']->parentKey);
        $this->assertSame('Budi Santoso ('.$mhs->nim.')', $plan[$folderKey]->name);
        $this->assertSame('program:ta', $plan[$folderKey]->parentKey);
        $this->assertSame('Workspace', $plan[$folderKey.':ws']->name);
        $this->assertSame($folderKey, $plan[$folderKey.':ws']->parentKey);
    }

    public function test_dosen_penguji_also_gets_mahasiswa_folder(): void
    {
        $mhs = $this->makeUser('mahasiswa', 'Rina');
        $penguji = $this->makeUser('dosen');
        $program = $this->makeProgram($mhs, [], ['penguji_2_id' => $penguji->id]);
        $this->makeWorkspaceFile($program);

        $plan = $this->planKeyed($penguji);

        $this->assertArrayHasKey('mhs:'.$program->id, $plan);
        $this->assertSame('program:ta', $plan['mhs:'.$program->id]->parentKey);
    }

    public function test_dosen_not_related_to_program_gets_no_mahasiswa_folder(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $pembimbing = $this->makeUser('dosen');
        $lain = $this->makeUser('dosen');
        $this->makeWorkspaceFile($this->makeProgram($mhs, ['pembimbing_1_id' => $pembimbing->id]));

        $plan = $this->planKeyed($lain);

        $this->assertSame([], array_keys($plan));
        $this->assertArrayNotHasKey('mhs', $plan);
    }

    public function test_pending_and_rejected_programs_are_hidden_from_dosen(): void
    {
        $dosen = $this->makeUser('dosen');

        $pending = $this->makeProgram(
            $this->makeUser('mahasiswa'),
            ['pembimbing_1_id' => $dosen->id],
            ['status_ta' => MahasiswaTa::STATUS_PENDING_APPROVAL]
        );
        $rejected = $this->makeProgram(
            $this->makeUser('mahasiswa'),
            ['penguji_1_id' => $dosen->id],
            ['status_ta' => MahasiswaTa::STATUS_DITOLAK]
        );

        $this->makeWorkspaceFile($pending);
        $this->makeWorkspaceFile($rejected);
        $plan = $this->planKeyed($dosen);

        $this->assertArrayNotHasKey('mhs:'.$pending->id, $plan);
        $this->assertArrayNotHasKey('mhs:'.$rejected->id, $plan);
        $this->assertSame([], $plan);
    }

    public function test_dosen_own_workspace_files_go_to_workspace_saya(): void
    {
        $dosen = $this->makeUser('dosen');
        $other = $this->makeUser('dosen');

        $own = $this->makeWorkspaceFile(null, ['bab' => 'Bab 2'], $dosen);
        $ownArsip = $this->makeWorkspaceFile(null, ['bab' => 'Bab 2', 'is_archived' => true], $dosen);
        $ownNoBab = $this->makeWorkspaceFile(null, ['bab' => null], $dosen);
        $otherFile = $this->makeWorkspaceFile(null, ['bab' => 'Bab 1'], $other);

        $plan = $this->planKeyed($dosen);

        $this->assertSame('Workspace Saya', $plan['own']->name);
        $this->assertSame('root', $plan['own']->parentKey);

        $babKey = 'own:bab:'.sha1('bab 2');
        $this->assertSame('Bab 2', $plan[$babKey]->name);
        $this->assertSame('Arsip', $plan['own:arsip']->name);
        $this->assertSame('Tanpa bab', $plan['own:tanpa-bab']->name);

        $this->assertSame($babKey, $plan['wf:'.$own->id]->parentKey);
        $this->assertSame('own:arsip', $plan['wf:'.$ownArsip->id]->parentKey);
        $this->assertSame('own:tanpa-bab', $plan['wf:'.$ownNoBab->id]->parentKey);
        $this->assertArrayNotHasKey('wf:'.$otherFile->id, $plan);
    }

    public function test_dosen_sees_workspace_files_of_mahasiswa_program(): void
    {
        $mhs = $this->makeUser('mahasiswa', 'Dewi');
        $dosen = $this->makeUser('dosen');
        $program = $this->makeProgram($mhs, ['pembimbing_1_id' => $dosen->id]);
        $file = $this->makeWorkspaceFile($program, ['bab' => 'Bab 3', 'original_name' => 'bab3.pdf']);

        $plan = $this->planKeyed($dosen);
        $babKey = 'mhs:'.$program->id.':ws:bab:'.sha1('bab 3');

        $this->assertArrayHasKey($babKey, $plan);
        $this->assertSame($babKey, $plan['wf:'.$file->id]->parentKey);
    }

    public function test_finalization_only_includes_approved_file_items_present_on_disk(): void
    {
        $mhs = $this->makeUser('mahasiswa', 'Siti');
        $dosen = $this->makeUser('dosen');
        $program = $this->makeProgram($mhs, ['pembimbing_1_id' => $dosen->id]);

        Storage::disk('local')->put('final/cover.pdf', 'COVER');
        Storage::disk('local')->put('final/pengesahan.pdf', 'PENGESAHAN');

        $fin = $this->makeFinalization($program, [
            'abstrak' => 'Abstrak',
            'abstrak_status' => ThesisFinalization::STATUS_APPROVED,
            'cover_path' => 'final/cover.pdf',
            'cover_original_name' => 'cover-asli.pdf',
            'cover_status' => ThesisFinalization::STATUS_APPROVED,
            'pengesahan_path' => 'final/pengesahan.pdf',
            'pengesahan_original_name' => 'pengesahan.pdf',
            'full_file_path' => 'final/full.pdf',
            'full_file_original_name' => 'full.pdf',
            'full_file_status' => ThesisFinalization::STATUS_APPROVED,
        ]);

        $plan = $this->planKeyed($dosen);
        $finFolder = 'mhs:'.$program->id.':fin';
        $this->assertArrayNotHasKey('mhs:'.$program->id.':ws', $plan);
        $coverKey = 'fin:'.$fin->id.':cover';

        $this->assertSame('Finalisasi', $plan[$finFolder]->name);
        $this->assertSame('mhs:'.$program->id, $plan[$finFolder]->parentKey);

        $this->assertArrayHasKey($coverKey, $plan);
        $this->assertSame('Cover & lembar pengesahan.pdf', $plan[$coverKey]->name);
        $this->assertSame($finFolder, $plan[$coverKey]->parentKey);
        $this->assertSame('final/cover.pdf', $plan[$coverKey]->path);
        $this->assertSame('final/cover.pdf|5', $plan[$coverKey]->version);

        // Data lama: lembar pengesahan terpisah ikut selama cover disetujui.
        $this->assertSame('Lembar pengesahan.pdf', $plan['fin:'.$fin->id.':pengesahan']->name);
        // Path tanpa berkas di disk tidak ikut.
        $this->assertArrayNotHasKey('fin:'.$fin->id.':full_file', $plan);
        $this->assertArrayNotHasKey('fin:'.$fin->id.':abstrak', $plan);
    }

    public function test_kp_program_finalization_ignores_item_outside_kp_items(): void
    {
        $mhs = $this->makeUser('mahasiswa', 'Joko');
        $dosen = $this->makeUser('dosen');
        $program = $this->makeProgram(
            $mhs,
            ['pembimbing_1_id' => $dosen->id],
            ['jenis' => MahasiswaTa::JENIS_KP, 'fase' => 'seminar_kp']
        );

        Storage::disk('local')->put('final/kp-cover.pdf', 'COVER');
        Storage::disk('local')->put('final/kp-full.pdf', 'FULL');

        $fin = $this->makeFinalization($program, [
            'cover_path' => 'final/kp-cover.pdf',
            'cover_original_name' => 'cover.pdf',
            'cover_status' => ThesisFinalization::STATUS_APPROVED,
            'full_file_path' => 'final/kp-full.pdf',
            'full_file_original_name' => 'laporan-kp.pdf',
            'full_file_status' => ThesisFinalization::STATUS_APPROVED,
        ]);

        $plan = $this->planKeyed($dosen);

        // KP hanya punya item full_file.
        $this->assertArrayHasKey('fin:'.$fin->id.':full_file', $plan);
        $this->assertSame('File lengkap.pdf', $plan['fin:'.$fin->id.':full_file']->name);
        $this->assertArrayNotHasKey('fin:'.$fin->id.':cover', $plan);
    }

    // ------------------------------------------------------------------ lain-lain

    public function test_admin_and_other_roles_get_empty_plan(): void
    {
        $admin = $this->makeUser('admin');
        $sysAdmin = $this->makeUser('system_admin');
        $plain = $this->makeUser('tamu');

        $this->assertSame([], BackupPlan::for($admin));
        $this->assertSame([], BackupPlan::for($sysAdmin));
        $this->assertSame([], BackupPlan::for($plain));
    }

    public function test_plan_always_lists_parent_before_child(): void
    {
        $mhs = $this->makeUser('mahasiswa', 'Andi');
        $dosen = $this->makeUser('dosen');
        $program = $this->makeProgram($mhs, ['pembimbing_1_id' => $dosen->id]);

        $this->makeWorkspaceFile($program, ['bab' => 'Bab 1']);
        $this->makeWorkspaceFile($program, ['bab' => 'Bab 1', 'is_archived' => true]);
        $this->makeWorkspaceFile($program, ['bab' => null]);
        Storage::disk('local')->put('final/cover.pdf', 'COVER');
        $this->makeFinalization($program, [
            'cover_path' => 'final/cover.pdf',
            'cover_original_name' => 'cover.pdf',
            'cover_status' => ThesisFinalization::STATUS_APPROVED,
        ]);
        $this->makeWorkspaceFile(null, ['bab' => 'Bab 1'], $dosen);

        foreach ([$mhs, $dosen] as $user) {
            $plan = BackupPlan::for($user);
            $positions = [];
            foreach ($plan as $index => $item) {
                $positions[$item->key] = $index;
            }

            foreach ($plan as $item) {
                if ($item->parentKey === null) {
                    continue;
                }

                $this->assertArrayHasKey($item->parentKey, $positions, 'Induk hilang untuk '.$item->key);
                $this->assertLessThan(
                    $positions[$item->key],
                    $positions[$item->parentKey],
                    'Induk harus sebelum anak: '.$item->key
                );
            }
        }
    }

    public function test_workspace_file_missing_from_disk_is_skipped_from_plan(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);
        $ada = $this->makeWorkspaceFile($program, ['bab' => 'Bab 1', 'original_name' => 'ada.pdf']);
        $hilang = $this->makeWorkspaceFile($program, ['bab' => 'Bab 1', 'original_name' => 'hilang.pdf']);

        Storage::disk('local')->delete($hilang->path);

        $plan = $this->planKeyed($mhs);

        $this->assertArrayHasKey('wf:'.$ada->id, $plan);
        $this->assertArrayNotHasKey('wf:'.$hilang->id, $plan);
    }
}
