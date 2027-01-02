<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ApprovalInviteSecurityTest extends TestCase
{
    use DatabaseTransactions;

    private User $dosen;

    private User $admin;

    private User $systemAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(PreventRequestForgery::class);
        Notification::fake();

        foreach (['admin', 'system_admin', 'dosen', 'mahasiswa'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->dosen = User::create([
            'name' => 'Dosen Invite Security',
            'email' => 'dosen-invite-sec@test.local',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
        ]);
        $this->dosen->assignRole('dosen');

        $this->admin = User::create([
            'name' => 'Admin Invite Security',
            'email' => 'admin-invite-sec@test.local',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
        ]);
        $this->admin->assignRole('admin');

        $this->systemAdmin = User::create([
            'name' => 'System Admin Invite Security',
            'email' => 'sysadmin-invite-sec@test.local',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
        ]);
        $this->systemAdmin->assignRole('system_admin');
    }

    public function test_admin_cannot_invite_mahasiswa(): void
    {
        $response = $this->actingAs($this->admin)->post(route('approval.invite'), [
            'email' => 'admin-invite-target@test.local',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('users', [
            'email' => 'admin-invite-target@test.local',
        ]);
    }

    public function test_system_admin_cannot_invite_mahasiswa(): void
    {
        $response = $this->actingAs($this->systemAdmin)->post(route('approval.invite'), [
            'email' => 'sysadmin-invite-target@test.local',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('users', [
            'email' => 'sysadmin-invite-target@test.local',
        ]);
    }

    public function test_dosen_can_invite_mahasiswa(): void
    {
        $response = $this->actingAs($this->dosen)->post(route('approval.invite'), [
            'email' => 'budi.santoso@mail.com',
        ]);

        $response->assertRedirect(route('approval.index'));
        $this->assertDatabaseHas('users', [
            'email' => 'budi.santoso@mail.com',
            'name' => 'Budi Santoso',
            'registration_status' => 'active',
        ]);

        $user = User::where('email', 'budi.santoso@mail.com')->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->hasRole('mahasiswa'));
    }

    public function test_invite_rejects_duplicate_email(): void
    {
        User::create([
            'name' => 'Existing Invite',
            'email' => 'existing-invite@mail.com',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
        ]);
        $countBefore = User::count();

        $response = $this->actingAs($this->dosen)->post(route('approval.invite'), [
            'email' => 'existing-invite@mail.com',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertSame($countBefore, User::count());
        $this->assertSame(1, User::where('email', 'existing-invite@mail.com')->count());
    }

    public function test_invite_is_throttled_after_thirty_requests_per_window(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            $response = $this->actingAs($this->dosen)->post(route('approval.invite'), [
                'email' => "invite-{$i}@test.local",
            ]);

            $this->assertNotSame(429, $response->getStatusCode(), "Request ke-{$i} tidak seharusnya kena throttle.");
        }

        $response = $this->actingAs($this->dosen)->post(route('approval.invite'), [
            'email' => 'invite-31@test.local',
        ]);

        $response->assertStatus(429);
        $this->assertDatabaseMissing('users', [
            'email' => 'invite-31@test.local',
        ]);
    }
}
