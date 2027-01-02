<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CAN-007 — update profil mahasiswa tidak boleh melonggarkan uniqueness NIM.
 * Rule `nim` untuk mahasiswa tetap wajib (required) sekaligus terkena closure
 * uniqueness lintas `nim`/`nidn` yang sama dengan akun non-mahasiswa.
 */
class ProfileNimSecurityTest extends TestCase
{
    use DatabaseTransactions;

    private User $mahasiswa;

    private User $mahasiswaLain;

    private User $dosen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(PreventRequestForgery::class);
        Notification::fake();

        foreach (['admin', 'system_admin', 'dosen', 'mahasiswa'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $suffix = substr(md5(uniqid('', true)), 0, 10);

        $this->mahasiswa = $this->makeUser('Mahasiswa Utama', 'mahasiswa', [
            'nim' => 'NIM-A-'.$suffix,
            'whatsapp' => '628123450001',
        ]);

        $this->mahasiswaLain = $this->makeUser('Mahasiswa Lain', 'mahasiswa', [
            'nim' => 'NIM-B-'.$suffix,
            'whatsapp' => '628123450002',
        ]);

        $this->dosen = $this->makeUser('Dosen Pemilik NIDN', 'dosen', [
            'nidn' => $this->uniqueNidn(),
        ]);
    }

    private function makeUser(string $name, string $role, array $extra = []): User
    {
        $suffix = substr(md5(uniqid('', true)), 0, 10);

        $user = User::create(array_merge([
            'name' => $name,
            'email' => $role.'-'.$suffix.'@profile-nim.test',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'email_verified_at' => now(),
        ], $extra));

        $user->assignRole($role);

        return $user;
    }

    private function uniqueNidn(): string
    {
        return '9'.str_pad((string) random_int(0, 999999999), 9, '0', STR_PAD_LEFT);
    }

    private function payloadMahasiswa(array $overrides = []): array
    {
        return array_merge([
            'name' => $this->mahasiswa->name,
            'nim' => $this->mahasiswa->nim,
            'whatsapp' => $this->mahasiswa->whatsapp,
        ], $overrides);
    }

    public function test_mahasiswa_tidak_bisa_memakai_nim_mahasiswa_lain(): void
    {
        $nimAwal = $this->mahasiswa->nim;

        $this->actingAs($this->mahasiswa)->put(route('profile.update'), $this->payloadMahasiswa([
            'nim' => $this->mahasiswaLain->nim,
        ]))->assertSessionHasErrors('nim');

        $this->assertSame($nimAwal, $this->mahasiswa->fresh()->nim);
    }

    public function test_mahasiswa_tidak_bisa_memakai_nidn_dosen(): void
    {
        $nimAwal = $this->mahasiswa->nim;

        $this->actingAs($this->mahasiswa)->put(route('profile.update'), $this->payloadMahasiswa([
            'nim' => $this->dosen->nidn,
        ]))->assertSessionHasErrors('nim');

        $this->assertSame($nimAwal, $this->mahasiswa->fresh()->nim);
    }

    public function test_mahasiswa_boleh_mempertahankan_nim_sendiri(): void
    {
        $nimAwal = $this->mahasiswa->nim;

        $this->actingAs($this->mahasiswa)->put(route('profile.update'), $this->payloadMahasiswa([
            'name' => 'Nama Mahasiswa Diperbarui',
            'nim' => $nimAwal,
            'whatsapp' => '628123459999',
        ]))->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('success');

        $fresh = $this->mahasiswa->fresh();
        $this->assertSame($nimAwal, $fresh->nim);
        $this->assertSame('Nama Mahasiswa Diperbarui', $fresh->name);
    }

    public function test_mahasiswa_bisa_mengganti_ke_nim_baru_yang_unik(): void
    {
        $nimBaru = 'NIM-BARU-'.substr(md5(uniqid('', true)), 0, 10);

        $this->actingAs($this->mahasiswa)->put(route('profile.update'), $this->payloadMahasiswa([
            'nim' => $nimBaru,
        ]))->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('success');

        $this->assertSame($nimBaru, $this->mahasiswa->fresh()->nim);
    }

    public function test_mahasiswa_tanpa_nim_tetap_ditolak(): void
    {
        $nimAwal = $this->mahasiswa->nim;

        $this->actingAs($this->mahasiswa)->put(route('profile.update'), [
            'name' => $this->mahasiswa->name,
            'whatsapp' => $this->mahasiswa->whatsapp,
        ])->assertSessionHasErrors('nim');

        $this->assertSame($nimAwal, $this->mahasiswa->fresh()->nim);
    }

    public function test_dosen_tetap_bisa_mengisi_nidn_unik_sekali(): void
    {
        $dosenBaru = $this->makeUser('Dosen NIDN Baru', 'dosen');
        $this->assertNull($dosenBaru->nidn);

        $nidnUnik = $this->uniqueNidn();

        $this->actingAs($dosenBaru)->put(route('profile.update'), [
            'name' => $dosenBaru->name,
            'nidn' => $nidnUnik,
        ])->assertSessionHasNoErrors()
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame($nidnUnik, $dosenBaru->fresh()->nidn);
    }
}
