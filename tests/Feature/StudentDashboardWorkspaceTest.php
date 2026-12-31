<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StudentDashboardWorkspaceTest extends TestCase
{
    use DatabaseTransactions;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'mahasiswa', 'guard_name' => 'web']);
        $id = uniqid();
        $this->student = User::create([
            'name' => 'Mahasiswa Dashboard '.$id,
            'email' => 'dashboard-'.$id.'@example.test',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nim' => 'NIM'.$id,
            'whatsapp' => '6281234567890',
        ]);
        $this->student->assignRole('mahasiswa');
    }

    private function program(string $jenis = MahasiswaTa::JENIS_TA, string $fase = 'proposal'): MahasiswaTa
    {
        return MahasiswaTa::create([
            'user_id' => $this->student->id,
            'jenis' => $jenis,
            'fase' => $fase,
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'target_sesi' => 9,
        ]);
    }

    public function test_student_without_program_sees_profile_action_but_not_unavailable_creation_links(): void
    {
        // Tanpa program: kartu utama mengarahkan ke langkah 1 + checklist onboarding.
        $this->actingAs($this->student)->get(route('dashboard'))->assertOk()
            ->assertSee('data-next-step="profile"', false)
            ->assertSee('Lengkapi Profil Anda')
            ->assertSee(route('profile.index'))
            ->assertSee('Mulai di Logbook')
            ->assertSee(route('petunjuk.show', 'b1'))
            ->assertDontSee('href="'.route('logbook.create').'"', false)
            ->assertDontSee('Perjalanan TA');
    }

}
