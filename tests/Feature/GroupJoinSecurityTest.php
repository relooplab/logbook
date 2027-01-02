<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\MahasiswaTa;
use App\Models\University;
use App\Models\User;
use App\Policies\MahasiswaTaPolicy;
use App\Services\OrganizationalDirectoryService;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CAN-002: self-join grup dosen dihapus. Alur grup hanya undangan → approve,
 * dan pengecekan universitas memakai afiliasi berstatus active.
 */
class GroupJoinSecurityTest extends TestCase
{
    use DatabaseTransactions;

    private OrganizationalDirectoryService $service;

    private University $university;

    private User $dosenA;

    private User $dosenB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(PreventRequestForgery::class);
        Notification::fake();

        foreach (['admin', 'system_admin', 'dosen', 'mahasiswa'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->service = app(OrganizationalDirectoryService::class);
        $this->university = $this->service->findOrCreateUniversity('Universitas CAN-002');

        $this->dosenA = $this->makeUser('Dosen A CAN002', 'dosen');
        $this->dosenB = $this->makeUser('Dosen B CAN002', 'dosen');

        $this->service->attachUserToUniversity($this->dosenA, $this->university, isPrimary: true);
        $this->service->attachUserToUniversity($this->dosenB, $this->university, isPrimary: true);
    }

    private function makeUser(string $name, string $role, array $extra = []): User
    {
        $user = User::create(array_merge([
            'name' => $name,
            'email' => strtolower(str_replace(' ', '-', $name)).'-'.uniqid().'@test.com',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
        ], $extra));
        $user->assignRole($role);

        return $user;
    }

    private function createGroup(User $owner, string $name = 'Grup Uji CAN002'): Group
    {
        $this->actingAs($owner)->post(route('groups.store'), [
            'name' => $name,
            'level' => 'universitas',
            'university_id' => $this->university->id,
        ])->assertRedirect(route('groups.index'));

        return Group::where('name', $name)->firstOrFail();
    }

    private function invite(User $inviter, Group $group, User $invitee)
    {
        return $this->actingAs($inviter)->post(route('groups.invite', $group), ['user_id' => $invitee->id]);
    }

    public function test_route_groups_join_tidak_ada(): void
    {
        $this->assertFalse(Route::has('groups.join'));

        // Route grup lain tetap ada.
        $this->assertTrue(Route::has('groups.index'));
        $this->assertTrue(Route::has('groups.store'));
        $this->assertTrue(Route::has('groups.invite'));
        $this->assertTrue(Route::has('groups.approve'));
        $this->assertTrue(Route::has('groups.reject'));
    }

    public function test_post_langsung_ke_route_join_404_dan_tidak_menambah_anggota(): void
    {
        $group = $this->createGroup($this->dosenA);

        $this->actingAs($this->dosenB)
            ->post('/grup/'.$group->id.'/join')
            ->assertNotFound();

        $this->assertDatabaseMissing('group_members', [
            'group_id' => $group->id,
            'user_id' => $this->dosenB->id,
        ]);
    }

    public function test_dosen_ditolak_tidak_bisa_kembali_tanpa_undangan(): void
    {
        $group = $this->createGroup($this->dosenA);

        $this->invite($this->dosenA, $group, $this->dosenB)->assertRedirect();
        $this->actingAs($this->dosenB)->post(route('groups.reject', $group))->assertRedirect();

        $this->assertDatabaseHas('group_members', [
            'group_id' => $group->id,
            'user_id' => $this->dosenB->id,
            'status' => 'rejected',
        ]);

        $this->actingAs($this->dosenB)
            ->post('/grup/'.$group->id.'/join')
            ->assertNotFound();

        $this->assertDatabaseHas('group_members', [
            'group_id' => $group->id,
            'user_id' => $this->dosenB->id,
            'status' => 'rejected',
        ]);
        $this->assertDatabaseMissing('group_members', [
            'group_id' => $group->id,
            'user_id' => $this->dosenB->id,
            'status' => 'approved',
        ]);
    }

    public function test_dosen_non_anggota_tidak_dapat_akses_workspace_mahasiswa_bimbingan(): void
    {
        $mhs = $this->makeUser('Mhs CAN002', 'mahasiswa', ['nim' => 'CAN002'.substr(md5(uniqid()), 0, 8)]);
        $ta = MahasiswaTa::create([
            'user_id' => $mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosenA->id,
            'judul_ta' => 'Judul TA CAN-002',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);

        $policy = app(MahasiswaTaPolicy::class);

        // Dosen B belum punya hubungan langsung → tidak boleh melihat workspace.
        $this->assertFalse($this->dosenB->hasDirectRelation($this->dosenA));
        $this->assertFalse($policy->viewWorkspace($this->dosenB, $ta));

        // Kontrol positif: setelah undangan disetujui, hubungan langsung muncul.
        $group = $this->createGroup($this->dosenA);
        $this->invite($this->dosenA, $group, $this->dosenB)->assertRedirect();
        $this->actingAs($this->dosenB)->post(route('groups.approve', $group))->assertRedirect();

        $this->assertTrue($this->dosenB->hasDirectRelation($this->dosenA));
        $this->assertTrue($policy->viewWorkspace($this->dosenB, $ta));
    }

    public function test_undangan_ke_dosen_berafiliasi_pending_ditolak(): void
    {
        $pending = $this->makeUser('Dosen Pending CAN002', 'dosen');
        $this->service->attachUserToUniversity($pending, $this->university, isPrimary: true, status: 'pending');

        $group = $this->createGroup($this->dosenA);

        $this->invite($this->dosenA, $group, $pending)->assertStatus(422);

        $this->assertDatabaseMissing('group_members', [
            'group_id' => $group->id,
            'user_id' => $pending->id,
        ]);
    }

    public function test_dosen_berafiliasi_pending_tidak_bisa_membuat_grup(): void
    {
        $pending = $this->makeUser('Dosen Pending Store CAN002', 'dosen');
        $this->service->attachUserToUniversity($pending, $this->university, isPrimary: true, status: 'pending');

        $this->actingAs($pending)->post(route('groups.store'), [
            'name' => 'Grup Dari Afiliasi Pending',
            'level' => 'universitas',
            'university_id' => $this->university->id,
        ])->assertStatus(403);

        $this->assertDatabaseMissing('groups', ['name' => 'Grup Dari Afiliasi Pending']);
    }

    public function test_halaman_grup_tidak_menampilkan_self_join(): void
    {
        // Dosen A anggota 1 grup; dosen B punya undangan pending.
        $group = $this->createGroup($this->dosenA);
        $this->invite($this->dosenA, $group, $this->dosenB)->assertRedirect();

        $this->actingAs($this->dosenA)
            ->get(route('groups.index'))
            ->assertOk()
            ->assertDontSee('Grup Tersedia')
            ->assertDontSee('Gabung');

        $this->actingAs($this->dosenB)
            ->get(route('groups.index'))
            ->assertOk()
            ->assertDontSee('Grup Tersedia')
            ->assertDontSee('Gabung')
            ->assertSee('Undangan Menunggu');
    }

    public function test_alur_undangan_approve_tetap_jalan(): void
    {
        $group = $this->createGroup($this->dosenA);

        $this->invite($this->dosenA, $group, $this->dosenB)->assertRedirect();

        $this->assertDatabaseHas('group_members', [
            'group_id' => $group->id,
            'user_id' => $this->dosenB->id,
            'status' => 'pending',
        ]);

        // Undangan tampil di halaman /grup si diundang.
        $this->actingAs($this->dosenB)
            ->get(route('groups.index'))
            ->assertOk()
            ->assertSee('Undangan Menunggu')
            ->assertSee($group->name);

        $this->actingAs($this->dosenB)->post(route('groups.approve', $group))->assertRedirect();

        $this->assertDatabaseHas('group_members', [
            'group_id' => $group->id,
            'user_id' => $this->dosenB->id,
            'status' => 'approved',
        ]);
    }

    public function test_halaman_grup_mendaftar_rekan_berafiliasi_aktif_saja(): void
    {
        $belumAktif = $this->makeUser('Dosen C CAN002', 'dosen');
        $this->service->attachUserToUniversity($belumAktif, $this->university, isPrimary: true);
        $belumAktif->universities()->updateExistingPivot($this->university->id, ['status' => 'pending']);
        $this->dosenA->forceFill(['email_verified_at' => now()])->save();

        $rekan = $this->actingAs($this->dosenA)->get(route('groups.index'))->assertOk()->viewData('colleagues')->pluck('id');

        $this->assertTrue($rekan->contains($this->dosenB->id));
        $this->assertFalse($rekan->contains($belumAktif->id));
        $this->assertFalse($rekan->contains($this->dosenA->id));
    }
}
