<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\SeminarSubmission;
use App\Models\SeminarSubmissionDocument;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CAN-003 — Isolasi tenant admin institusi.
 *
 * Admin ber-institution_id hanya boleh mengakses submisi seminar dan daftar
 * logbook dari program institusinya sendiri (bukan institusi lain / program
 * tanpa institusi). system_admin tetap lintas institusi.
 */
class AdminTenantIsolationSecurityTest extends TestCase
{
    use DatabaseTransactions;

    private string $suffix;

    private Institution $institutionA;

    private Institution $institutionB;

    private User $adminA;

    private User $adminB;

    private User $sysAdmin;

    private User $dosenA;

    private User $dosenB;

    private User $mhsA;

    private User $mhsB;

    private User $mhsNull;

    private MahasiswaTa $taA;

    private MahasiswaTa $taB;

    private MahasiswaTa $taNull;

    private SeminarSubmission $subA;

    private SeminarSubmission $subB;

    private SeminarSubmission $subNull;

    private SeminarSubmissionDocument $docA;

    private SeminarSubmissionDocument $docB;

    private LogbookEntry $entryA;

    private LogbookEntry $entryB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(PreventRequestForgery::class);
        Storage::fake('local');
        Notification::fake();

        foreach (['admin', 'system_admin', 'dosen', 'mahasiswa'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->suffix = substr(md5(uniqid('', true)), 0, 8);

        $this->institutionA = Institution::create([
            'app_name' => 'Institusi A '.$this->suffix,
            'institution_name' => 'Universitas A '.$this->suffix,
            'email' => 'inst-a-'.$this->suffix.'@tenant.test',
        ]);
        $this->institutionB = Institution::create([
            'app_name' => 'Institusi B '.$this->suffix,
            'institution_name' => 'Universitas B '.$this->suffix,
            'email' => 'inst-b-'.$this->suffix.'@tenant.test',
        ]);

        $this->adminA = $this->makeUser('Admin Tenant A', 'admin', ['institution_id' => $this->institutionA->id]);
        $this->adminB = $this->makeUser('Admin Tenant B', 'admin', ['institution_id' => $this->institutionB->id]);
        $this->sysAdmin = $this->makeUser('System Admin Tenant', 'system_admin');
        $this->dosenA = $this->makeUser('Dosen Pembimbing A', 'dosen', ['institution_id' => $this->institutionA->id]);
        $this->dosenB = $this->makeUser('Dosen Pembimbing B', 'dosen', ['institution_id' => $this->institutionB->id]);
        $this->mhsA = $this->makeUser('Mahasiswa Alfa A', 'mahasiswa', ['institution_id' => $this->institutionA->id]);
        $this->mhsB = $this->makeUser('Mahasiswa Beta B', 'mahasiswa', ['institution_id' => $this->institutionB->id]);
        $this->mhsNull = $this->makeUser('Mahasiswa Null N', 'mahasiswa');

        $this->taA = MahasiswaTa::create([
            'institution_id' => $this->institutionA->id,
            'user_id' => $this->mhsA->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosenA->id,
            'judul_ta' => 'Judul Program A '.$this->suffix,
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
        $this->taB = MahasiswaTa::create([
            'institution_id' => $this->institutionB->id,
            'user_id' => $this->mhsB->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosenB->id,
            'judul_ta' => 'Judul Program B '.$this->suffix,
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
        $this->taNull = MahasiswaTa::create([
            'institution_id' => null,
            'user_id' => $this->mhsNull->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosenA->id,
            'judul_ta' => 'Judul Program Personal '.$this->suffix,
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);

        $this->subA = $this->makeSubmission($this->taA, 'a');
        $this->subB = $this->makeSubmission($this->taB, 'b');
        $this->subNull = $this->makeSubmission($this->taNull, 'null');

        $this->docA = $this->makeDocument($this->subA, 'a');
        $this->docB = $this->makeDocument($this->subB, 'b');

        $this->entryA = $this->makeEntry($this->taA, $this->dosenA, 'Topik Rahasia Program A '.$this->suffix, 1);
        $this->entryB = $this->makeEntry($this->taB, $this->dosenB, 'Topik Rahasia Program B '.$this->suffix, 1);
    }

    private function makeUser(string $name, string $role, array $extra = []): User
    {
        $suffix = substr(md5(uniqid('', true)), 0, 10);

        $user = User::create(array_merge([
            'name' => $name,
            'email' => $role.'-'.$suffix.'@tenant-isolation.test',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nim' => $role === 'mahasiswa' ? 'NIM'.$suffix : null,
            'nidn' => $role === 'dosen' ? 'NIDN'.$suffix : null,
        ], $extra));

        $user->assignRole($role);

        return $user;
    }

    private function makeSubmission(MahasiswaTa $ta, string $key): SeminarSubmission
    {
        $undanganPath = 'seminar-materials/undangan-'.$key.'.pdf';
        $materiPath = 'seminar-materials/materi-'.$key.'.pdf';

        Storage::disk('local')->put($undanganPath, '%PDF-1.4 test undangan '.$key);
        Storage::disk('local')->put($materiPath, '%PDF-1.4 test materi '.$key);

        return SeminarSubmission::create([
            'mahasiswa_ta_id' => $ta->id,
            'jenis' => SeminarSubmission::JENIS_PROPOSAL,
            'tanggal' => now()->addWeek()->toDateString(),
            'waktu' => '09:00',
            'undangan_path' => $undanganPath,
            'undangan_original_name' => 'undangan.pdf',
            'undangan_kepada' => ['pembimbing_1'],
            'materi_path' => $materiPath,
            'materi_original_name' => 'materi.pdf',
            'status' => SeminarSubmission::STATUS_SUBMITTED,
        ]);
    }

    private function makeDocument(SeminarSubmission $submission, string $key): SeminarSubmissionDocument
    {
        $path = 'seminar-materials/tambahan-'.$key.'.pdf';
        $content = '%PDF-1.4 test tambahan '.$key;
        Storage::disk('local')->put($path, $content);

        return SeminarSubmissionDocument::create([
            'seminar_submission_id' => $submission->id,
            'type' => SeminarSubmissionDocument::TYPE_FILE,
            'path' => $path,
            'original_name' => 'tambahan-'.$key.'.pdf',
            'size' => strlen($content),
        ]);
    }

    private function makeEntry(MahasiswaTa $ta, User $dosen, string $topik, int $sesi): LogbookEntry
    {
        return LogbookEntry::create([
            'mahasiswa_ta_id' => $ta->id,
            'dosen_id' => $dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => $sesi,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => $topik,
            'progres_kendala' => 'Progres program '.$ta->id.'.',
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);
    }

    public function test_admin_institusi_a_tidak_bisa_melihat_submisi_institusi_b(): void
    {
        $this->actingAs($this->adminA)->get(route('seminar-submission.show', $this->subB))->assertForbidden();
        $this->actingAs($this->adminA)->get(route('seminar-submission.show', $this->subA))->assertOk();
    }

    public function test_admin_institusi_b_tidak_bisa_melihat_submisi_institusi_a(): void
    {
        $this->actingAs($this->adminB)->get(route('seminar-submission.show', $this->subA))->assertForbidden();
        $this->actingAs($this->adminB)->get(route('seminar-submission.show', $this->subB))->assertOk();
    }

    public function test_admin_institusi_a_ditolak_mengunduh_dan_preview_berkas_submisi_institusi_b(): void
    {
        foreach ([
            route('seminar-submission.materi-download', $this->subB),
            route('seminar-submission.undangan-download', $this->subB),
            route('seminar-submission.materi-preview', $this->subB),
            route('seminar-submission.undangan-preview', $this->subB),
            route('seminar-submission.dokumen-download', [$this->subB, $this->docB]),
        ] as $url) {
            $this->actingAs($this->adminA)->get($url)->assertForbidden();
        }

        // Submisi institusi sendiri tetap bisa diunduh/di-preview.
        foreach ([
            route('seminar-submission.materi-download', $this->subA),
            route('seminar-submission.undangan-download', $this->subA),
            route('seminar-submission.materi-preview', $this->subA),
            route('seminar-submission.undangan-preview', $this->subA),
            route('seminar-submission.dokumen-download', [$this->subA, $this->docA]),
        ] as $url) {
            $this->actingAs($this->adminA)->get($url)->assertOk();
        }
    }

    public function test_admin_institusi_a_ditolak_mengubah_submisi_institusi_b(): void
    {
        $this->actingAs($this->adminA)
            ->put(route('seminar-submission.koreksi-jenis', $this->subB), ['jenis' => SeminarSubmission::JENIS_SEMINAR_HASIL])
            ->assertForbidden();
        $this->assertSame(SeminarSubmission::JENIS_PROPOSAL, $this->subB->fresh()->jenis);
        $this->assertSame('proposal', $this->taB->fresh()->fase);

        $this->actingAs($this->adminA)
            ->put(route('seminar-submission.hardcopy-note', $this->subB), ['catatan_hardcopy' => 'Catatan dari admin A'])
            ->assertForbidden();
        $this->assertNull($this->subB->fresh()->catatan_hardcopy);

        // Admin institusi tetap boleh mengubah submisi institusinya sendiri.
        $this->actingAs($this->adminA)
            ->put(route('seminar-submission.koreksi-jenis', $this->subA), ['jenis' => SeminarSubmission::JENIS_SEMINAR_HASIL])
            ->assertRedirect();
        $this->assertSame(SeminarSubmission::JENIS_SEMINAR_HASIL, $this->subA->fresh()->jenis);

        $this->actingAs($this->adminA)
            ->put(route('seminar-submission.hardcopy-note', $this->subA), ['catatan_hardcopy' => 'Catatan hardcopy A'])
            ->assertRedirect();
        $this->assertSame('Catatan hardcopy A', $this->subA->fresh()->catatan_hardcopy);
    }

    public function test_admin_institusi_hanya_melihat_entri_logbook_institusinya(): void
    {
        $this->actingAs($this->adminA)->get(route('logbook.index'))
            ->assertOk()
            ->assertSee($this->entryA->topik)
            ->assertSee($this->mhsA->name)
            ->assertDontSee($this->entryB->topik)
            ->assertDontSee($this->mhsB->name);

        $this->actingAs($this->adminB)->get(route('logbook.index'))
            ->assertOk()
            ->assertSee($this->entryB->topik)
            ->assertSee($this->mhsB->name)
            ->assertDontSee($this->entryA->topik)
            ->assertDontSee($this->mhsA->name);
    }

    public function test_system_admin_tetap_bisa_mengakses_lintas_institusi(): void
    {
        $this->actingAs($this->sysAdmin)->get(route('seminar-submission.show', $this->subA))->assertOk();
        $this->actingAs($this->sysAdmin)->get(route('seminar-submission.show', $this->subB))->assertOk();
        $this->actingAs($this->sysAdmin)->get(route('seminar-submission.show', $this->subNull))->assertOk();

        $this->actingAs($this->sysAdmin)->get(route('logbook.index'))
            ->assertOk()
            ->assertSee($this->entryA->topik)
            ->assertSee($this->entryB->topik);
    }

    public function test_admin_institusi_tidak_bisa_mengakses_program_tanpa_institusi(): void
    {
        $this->actingAs($this->adminA)->get(route('seminar-submission.show', $this->subNull))->assertForbidden();
        $this->actingAs($this->sysAdmin)->get(route('seminar-submission.show', $this->subNull))->assertOk();
    }

    public function test_dosen_tetap_melihat_submisi_bimbingannya_dan_ditolak_untuk_institusi_lain(): void
    {
        $this->actingAs($this->dosenA)->get(route('seminar-submission.show', $this->subA))->assertOk();
        $this->actingAs($this->dosenA)->get(route('seminar-submission.show', $this->subB))->assertForbidden();
    }

    public function test_akses_detail_logbook_admin_tetap_mengikuti_policy_yang_tidak_diubah(): void
    {
        // Policy LogbookEntry tidak disentuh: admin institusi yang bukan anggota
        // atau pembimbing entri tetap ditolak 403 seperti perilaku sebelumnya.
        $this->actingAs($this->adminA)->get(route('logbook.show', $this->entryA))->assertForbidden();
    }

    /** Desain: dosen boleh membimbing dan menguji lintas institusi, juga bila ia admin institusi. */
    public function test_dosen_membimbing_atau_menguji_lintas_institusi_tetap_bisa_membuka_submisi(): void
    {
        $this->actingAs($this->dosenB)->get(route('seminar-submission.show', $this->subA))->assertForbidden();

        $this->taA->update(['penguji_1_id' => $this->dosenB->id]);
        $this->actingAs($this->dosenB)->get(route('seminar-submission.show', $this->subA))->assertOk();

        $this->dosenB->assignRole('admin');
        $this->actingAs($this->dosenB->fresh())->get(route('seminar-submission.show', $this->subA))->assertOk();
    }
}
