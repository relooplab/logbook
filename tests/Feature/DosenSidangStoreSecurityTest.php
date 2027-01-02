<?php

namespace Tests\Feature;

use App\Models\MahasiswaTa;
use App\Models\SeminarSubmission;
use App\Models\Sidang;
use App\Models\SidangGrade;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CAN-004 — DosenSidangController::store harus membatasi:
 *  - mahasiswa_ta_id ke TA yang terhubung ke user (pembimbing/penguji),
 *  - penguji_id ke dosen aktif,
 *  - submission_id ke submisi milik TA yang sama dan belum tertaut sidang,
 *  - preselect index() hanya untuk submisi milik TA yang terhubung ke user.
 */
class DosenSidangStoreSecurityTest extends TestCase
{
    use DatabaseTransactions;

    private User $dosenA;

    private User $dosenB;

    private User $dosenNonaktif;

    private User $mhsA;

    private User $mhsB;

    private MahasiswaTa $taA;

    private MahasiswaTa $taB;

    private SeminarSubmission $subA;

    private SeminarSubmission $subB;

    private SeminarSubmission $subASudah;

    private Sidang $sidangLama;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(PreventRequestForgery::class);
        Notification::fake();

        foreach (['admin', 'system_admin', 'dosen', 'mahasiswa'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->dosenA = $this->makeUser('Dosen Alfa Pembimbing', 'dosen');
        $this->dosenB = $this->makeUser('Dosen Beta Penguji', 'dosen');
        $this->dosenNonaktif = $this->makeUser('Dosen Nonaktif Gamma', 'dosen', ['registration_status' => 'pending']);
        $this->mhsA = $this->makeUser('Nadia Alfa Terkait', 'mahasiswa');
        $this->mhsB = $this->makeUser('Bambang Beta Rahasia', 'mahasiswa');

        $this->taA = $this->makeProgram($this->mhsA, [
            'pembimbing_1_id' => $this->dosenA->id,
            'penguji_1_id' => $this->dosenB->id,
        ]);
        $this->taB = $this->makeProgram($this->mhsB, [
            'pembimbing_1_id' => $this->dosenB->id,
        ]);

        $this->subA = $this->makeSubmission($this->taA);
        $this->subB = $this->makeSubmission($this->taB);

        $this->sidangLama = Sidang::create([
            'mahasiswa_ta_id' => $this->taA->id,
            'penguji_name' => 'Penguji Lama',
            'jenis' => Sidang::JENIS_PROPOSAL,
            'tanggal' => now()->toDateString(),
        ]);

        $this->subASudah = $this->makeSubmission($this->taA, ['sidang_id' => $this->sidangLama->id]);
    }

    private function makeUser(string $name, string $role, array $extra = []): User
    {
        $suffix = substr(md5(uniqid('', true)), 0, 10);

        $user = User::create(array_merge([
            'name' => $name,
            'email' => $role.'-'.$suffix.'@dosen-sidang.test',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nim' => $role === 'mahasiswa' ? 'NIM'.$suffix : null,
            'nidn' => $role === 'dosen' ? 'NIDN'.$suffix : null,
        ], $extra));

        $user->assignRole($role);

        return $user;
    }

    private function makeProgram(User $student, array $extra = []): MahasiswaTa
    {
        return MahasiswaTa::create(array_merge([
            'user_id' => $student->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'judul_ta' => 'Judul Uji '.$student->name,
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ], $extra));
    }

    private function makeSubmission(MahasiswaTa $ta, array $extra = []): SeminarSubmission
    {
        return SeminarSubmission::create(array_merge([
            'mahasiswa_ta_id' => $ta->id,
            'jenis' => SeminarSubmission::JENIS_PROPOSAL,
            'status' => SeminarSubmission::STATUS_SUBMITTED,
            'tanggal' => now()->toDateString(),
            'waktu' => '09:00',
            'undangan_path' => 'x.pdf',
            'undangan_original_name' => 'x.pdf',
            'undangan_kepada' => ['penguji_1'],
        ], $extra));
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'jenis' => Sidang::JENIS_PROPOSAL,
            'tanggal' => now()->toDateString(),
            'penguji_name' => 'Penguji Eksternal Uji',
        ], $overrides);
    }

    public function test_dosen_tidak_bisa_mencatat_sidang_untuk_ta_yang_tidak_terhubung(): void
    {
        $sidangCount = Sidang::count();
        $gradeCount = SidangGrade::count();

        $this->actingAs($this->dosenA)
            ->post(route('dosen-sidang.store'), $this->payload([
                'mahasiswa_ta_id' => $this->taB->id,
            ]))
            ->assertSessionHasErrors('mahasiswa_ta_id');

        $this->assertSame($sidangCount, Sidang::count());
        $this->assertSame($gradeCount, SidangGrade::count());
    }

    public function test_dosen_pembimbing_bisa_mencatat_sidang_untuk_ta_bimbingannya(): void
    {
        $this->actingAs($this->dosenA)
            ->post(route('dosen-sidang.store'), $this->payload([
                'mahasiswa_ta_id' => $this->taA->id,
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dosen-sidang.index'));

        $this->assertDatabaseHas('sidangs', [
            'mahasiswa_ta_id' => $this->taA->id,
            'jenis' => Sidang::JENIS_PROPOSAL,
        ]);
    }

    public function test_dosen_penguji_bisa_mencatat_sidang_untuk_ta_yang_diujinya(): void
    {
        $this->actingAs($this->dosenB)
            ->post(route('dosen-sidang.store'), $this->payload([
                'mahasiswa_ta_id' => $this->taA->id,
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dosen-sidang.index'));

        $this->assertDatabaseHas('sidangs', [
            'mahasiswa_ta_id' => $this->taA->id,
        ]);
    }

    public function test_penguji_id_harus_berrole_dosen(): void
    {
        $sidangCount = Sidang::count();
        $gradeCount = SidangGrade::count();

        $this->actingAs($this->dosenA)
            ->post(route('dosen-sidang.store'), $this->payload([
                'mahasiswa_ta_id' => $this->taA->id,
                'penguji_id' => $this->mhsA->id,
                'penguji_name' => $this->mhsA->name,
            ]))
            ->assertSessionHasErrors('penguji_id');

        $this->assertSame($sidangCount, Sidang::count());
        $this->assertSame($gradeCount, SidangGrade::count());
    }

    public function test_penguji_id_harus_dosen_aktif(): void
    {
        $sidangCount = Sidang::count();

        $this->actingAs($this->dosenA)
            ->post(route('dosen-sidang.store'), $this->payload([
                'mahasiswa_ta_id' => $this->taA->id,
                'penguji_id' => $this->dosenNonaktif->id,
                'penguji_name' => $this->dosenNonaktif->name,
            ]))
            ->assertSessionHasErrors('penguji_id');

        $this->assertSame($sidangCount, Sidang::count());
    }

    public function test_submission_milik_ta_lain_ditolak(): void
    {
        $sidangCount = Sidang::count();

        $this->actingAs($this->dosenA)
            ->post(route('dosen-sidang.store'), $this->payload([
                'mahasiswa_ta_id' => $this->taA->id,
                'submission_id' => $this->subB->id,
            ]))
            ->assertSessionHasErrors('submission_id');

        $this->assertNull($this->subB->fresh()->sidang_id);
        $this->assertSame($sidangCount, Sidang::count());
    }

    public function test_submission_yang_sudah_tertaut_ditolak(): void
    {
        $sidangCount = Sidang::count();

        $this->actingAs($this->dosenA)
            ->post(route('dosen-sidang.store'), $this->payload([
                'mahasiswa_ta_id' => $this->taA->id,
                'submission_id' => $this->subASudah->id,
            ]))
            ->assertSessionHasErrors('submission_id');

        $this->assertSame($this->sidangLama->id, $this->subASudah->fresh()->sidang_id);
        $this->assertSame($sidangCount, Sidang::count());
    }

    public function test_submission_milik_ta_sendiri_ditautkan_ke_sidang_baru(): void
    {
        $beforeIds = Sidang::pluck('id')->all();

        $this->actingAs($this->dosenA)
            ->post(route('dosen-sidang.store'), $this->payload([
                'mahasiswa_ta_id' => $this->taA->id,
                'submission_id' => $this->subA->id,
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dosen-sidang.index'));

        $baru = Sidang::whereNotIn('id', $beforeIds)->get();
        $this->assertCount(1, $baru);
        $this->assertSame($baru->first()->id, $this->subA->fresh()->sidang_id);
    }

    public function test_nama_mahasiswa_bebas_tanpa_ta_tetap_bisa_dicatat(): void
    {
        $this->actingAs($this->dosenA)
            ->post(route('dosen-sidang.store'), $this->payload([
                'mahasiswa_name' => 'Mahasiswa Luar Sistem',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dosen-sidang.index'));

        $sidang = Sidang::where('mahasiswa_name', 'Mahasiswa Luar Sistem')->first();
        $this->assertNotNull($sidang);
        $this->assertNull($sidang->mahasiswa_ta_id);
    }

    public function test_submission_tanpa_mahasiswa_ta_id_ditolak(): void
    {
        $sidangCount = Sidang::count();

        $this->actingAs($this->dosenA)
            ->post(route('dosen-sidang.store'), $this->payload([
                'mahasiswa_name' => 'Mahasiswa Luar Sistem',
                'submission_id' => $this->subA->id,
            ]))
            ->assertSessionHasErrors('submission_id');

        $this->assertNull($this->subA->fresh()->sidang_id);
        $this->assertSame($sidangCount, Sidang::count());
    }

    public function test_preselect_index_hanya_untuk_submisi_ta_yang_terhubung(): void
    {
        $this->actingAs($this->dosenA)
            ->get(route('dosen-sidang.index', ['submission' => $this->subB->id]))
            ->assertOk()
            ->assertDontSee($this->mhsB->name);

        $this->actingAs($this->dosenA)
            ->get(route('dosen-sidang.index', ['submission' => $this->subA->id]))
            ->assertOk()
            ->assertSee($this->mhsA->name);
    }

    public function test_kombinasi_penguji_valid_dan_submission_berhasil(): void
    {
        $this->actingAs($this->dosenA)
            ->post(route('dosen-sidang.store'), $this->payload([
                'mahasiswa_ta_id' => $this->taA->id,
                'penguji_id' => $this->dosenB->id,
                'penguji_name' => $this->dosenB->name,
                'submission_id' => $this->subA->id,
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dosen-sidang.index'));

        $this->assertNotNull($this->subA->fresh()->sidang_id);
        $this->assertDatabaseHas('sidangs', [
            'id' => $this->subA->fresh()->sidang_id,
            'mahasiswa_ta_id' => $this->taA->id,
            'penguji_id' => $this->dosenB->id,
        ]);
    }
}
