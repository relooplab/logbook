<?php

namespace Tests\Feature;

use App\Models\MahasiswaTa;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Aksen halaman logbook mengikuti tipe program: KP memakai aksen zaitun
 * (scope .pgm-kp pada <main>), TA tetap aksen mahasiswa (biru).
 */
class AksenProgramLogbookTest extends TestCase
{
    use DatabaseTransactions;

    private function account(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $suffix = uniqid();
        $user = User::create([
            'name' => 'Aksen '.$suffix,
            'email' => $suffix.'@aksen.test',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nim' => $role === 'mahasiswa' ? 'NIM'.$suffix : null,
            'whatsapp' => $role === 'mahasiswa' ? '6281234567890' : null,
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function program(User $student, string $jenis): MahasiswaTa
    {
        return MahasiswaTa::create([
            'user_id' => $student->id,
            'pembimbing_1_id' => $this->account('dosen')->id,
            'jenis' => $jenis,
            'fase' => $jenis === 'kp' ? 'pelaksanaan' : 'proposal',
            'status_ta' => 'aktif',
            'target_sesi' => 7,
        ]);
    }

    public function test_halaman_tambah_logbook_kp_memakai_scope_aksen_kp(): void
    {
        $student = $this->account('mahasiswa');
        $this->program($student, 'kp');

        $html = $this->actingAs($student)
            ->get(route('logbook.create', ['program' => 'kp']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('md:py-9 pgm-kp">', $html);
        // Chip program ikut memakai token brand yang di-scope ke aksen KP.
        $this->assertStringContainsString('bg-brand/10 text-brand">KP</span>', $html);
        // Avatar header ikut aksen program (sama dengan mockup).
        $this->assertStringContainsString('hover:ring-brand/40 transition shrink-0 pgm-kp">', $html);
    }

    public function test_halaman_tambah_logbook_ta_tidak_memakai_scope_kp(): void
    {
        $student = $this->account('mahasiswa');
        $this->program($student, 'ta');

        $html = $this->actingAs($student)
            ->get(route('logbook.create', ['program' => 'ta']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('md:py-9 "', $html);
        $this->assertStringNotContainsString('md:py-9 pgm-kp', $html);
    }

    public function test_halaman_kirim_perbaikan_kp_memakai_scope_aksen_kp(): void
    {
        $student = $this->account('mahasiswa');
        $this->program($student, 'kp');

        $html = $this->actingAs($student)
            ->get(route('logbook.create-revisi', ['program' => 'kp']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('md:py-9 pgm-kp">', $html);
    }
}
