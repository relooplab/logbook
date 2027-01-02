<?php

namespace Tests\Feature;

use App\Imports\MahasiswaImport;
use App\Models\MahasiswaTa;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CAN-001: guard + validasi + status TA untuk POST /admin/import-mahasiswa.
 */
class AdminImportMahasiswaSecurityTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    private function makeUser(string $role, array $attributes = []): User
    {
        $uid = str_replace('.', '', uniqid('', true));

        $user = User::create(array_merge([
            'name' => ucfirst($role).' '.$uid,
            'email' => "{$role}-{$uid}@import-security.test",
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nim' => strtoupper($role).'-'.$uid,
        ], $attributes));

        $user->assignRole($role);

        return $user;
    }

    private function makeDosen(string $name, string $nidn, string $status = 'active'): User
    {
        return $this->makeUser('dosen', [
            'name' => $name,
            'nidn' => $nidn,
            'registration_status' => $status,
        ]);
    }

    private function uniqueNim(): string
    {
        return '2099'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
    }

    private function uniqueNidn(): string
    {
        return '99'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
    }

    private function makeCsv(array $rows): UploadedFile
    {
        $lines = ['nama,nim,email,pembimbing1_nidn,pembimbing2_nidn'];
        foreach ($rows as $row) {
            $lines[] = implode(',', $row);
        }

        return UploadedFile::fake()->createWithContent('mahasiswa.csv', implode("\n", $lines)."\n");
    }

    public function test_mahasiswa_cannot_import(): void
    {
        $mahasiswa = $this->makeUser('mahasiswa');
        $usersBefore = User::count();
        $taBefore = MahasiswaTa::withoutGlobalScopes()->count();

        $response = $this->actingAs($mahasiswa)
            ->from(route('admin.users'))
            ->post(route('admin.import-mahasiswa'), [
                'file' => $this->makeCsv([
                    ['Budi Mahasiswa', $this->uniqueNim(), 'budi-mhs@import-security.test', '', ''],
                ]),
            ]);

        $response->assertForbidden();
        $this->assertSame($usersBefore, User::count());
        $this->assertSame($taBefore, MahasiswaTa::withoutGlobalScopes()->count());
    }

    public function test_dosen_cannot_import(): void
    {
        $dosen = $this->makeDosen('Dosen Biasa', $this->uniqueNidn());
        $usersBefore = User::count();
        $taBefore = MahasiswaTa::withoutGlobalScopes()->count();

        $response = $this->actingAs($dosen)
            ->from(route('admin.users'))
            ->post(route('admin.import-mahasiswa'), [
                'file' => $this->makeCsv([
                    ['Siti Dosen', $this->uniqueNim(), 'siti-dosen@import-security.test', '', ''],
                ]),
            ]);

        $response->assertForbidden();
        $this->assertSame($usersBefore, User::count());
        $this->assertSame($taBefore, MahasiswaTa::withoutGlobalScopes()->count());
    }

    public function test_admin_without_admin_users_permission_cannot_import(): void
    {
        $admin = $this->makeUser('admin');
        Role::where('name', 'admin')->first()->revokePermissionTo('admin.users');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $usersBefore = User::count();
        $taBefore = MahasiswaTa::withoutGlobalScopes()->count();

        $response = $this->actingAs($admin)
            ->from(route('admin.users'))
            ->post(route('admin.import-mahasiswa'), [
                'file' => $this->makeCsv([
                    ['Andi Tanpa Izin', $this->uniqueNim(), 'andi-izin@import-security.test', '', ''],
                ]),
            ]);

        $response->assertForbidden();
        $this->assertSame($usersBefore, User::count());
        $this->assertSame($taBefore, MahasiswaTa::withoutGlobalScopes()->count());
    }

    public function test_admin_can_import_csv_with_pending_approval_ta(): void
    {
        $admin = $this->makeUser('admin');
        $dosen = $this->makeDosen('Dosen Pembimbing Aktif', $this->uniqueNidn());
        $nim = $this->uniqueNim();
        $email = "budi-{$nim}@import-security.test";

        $response = $this->actingAs($admin)
            ->from(route('admin.users'))
            ->post(route('admin.import-mahasiswa'), [
                'file' => $this->makeCsv([
                    ['Budi Santoso', $nim, $email, $dosen->nidn, ''],
                ]),
            ]);

        $response->assertRedirect(route('admin.users'));
        $response->assertSessionHasNoErrors();

        $mhs = User::where('nim', $nim)->first();
        $this->assertNotNull($mhs);
        $this->assertTrue($mhs->hasRole('mahasiswa'));

        $ta = MahasiswaTa::withoutGlobalScopes()->where('user_id', $mhs->id)->first();
        $this->assertNotNull($ta);
        $this->assertSame(MahasiswaTa::STATUS_PENDING_APPROVAL, $ta->status_ta);
        $this->assertSame($dosen->id, (int) $ta->pembimbing_1_id);
    }

    public function test_pembimbing_default_mahasiswa_id_is_rejected(): void
    {
        $admin = $this->makeUser('admin');
        $mahasiswa = $this->makeUser('mahasiswa');
        $nim = $this->uniqueNim();
        $taBefore = MahasiswaTa::withoutGlobalScopes()->count();

        $response = $this->actingAs($admin)
            ->from(route('admin.users'))
            ->post(route('admin.import-mahasiswa'), [
                'file' => $this->makeCsv([
                    ['Siti Aminah', $nim, "siti-{$nim}@import-security.test", '', ''],
                ]),
                'pembimbing_default' => $mahasiswa->id,
            ]);

        $response->assertSessionHasErrors('pembimbing_default');
        $this->assertNull(User::where('nim', $nim)->first());
        $this->assertSame($taBefore, MahasiswaTa::withoutGlobalScopes()->count());
    }

    public function test_pembimbing_default_non_active_dosen_is_rejected(): void
    {
        $admin = $this->makeUser('admin');
        $nonAktif = $this->makeDosen('Dosen Nonaktif', $this->uniqueNidn(), 'nonaktif');
        $nim = $this->uniqueNim();
        $taBefore = MahasiswaTa::withoutGlobalScopes()->count();

        $response = $this->actingAs($admin)
            ->from(route('admin.users'))
            ->post(route('admin.import-mahasiswa'), [
                'file' => $this->makeCsv([
                    ['Rina Nonaktif', $nim, "rina-{$nim}@import-security.test", '', ''],
                ]),
                'pembimbing_default' => $nonAktif->id,
            ]);

        $response->assertSessionHasErrors('pembimbing_default');
        $this->assertNull(User::where('nim', $nim)->first());
        $this->assertSame($taBefore, MahasiswaTa::withoutGlobalScopes()->count());
    }

    public function test_pembimbing_default_zero_is_rejected(): void
    {
        $admin = $this->makeUser('admin');
        $nim = $this->uniqueNim();
        $taBefore = MahasiswaTa::withoutGlobalScopes()->count();

        $response = $this->actingAs($admin)
            ->from(route('admin.users'))
            ->post(route('admin.import-mahasiswa'), [
                'file' => $this->makeCsv([
                    ['Rudi Zero', $nim, "rudi-{$nim}@import-security.test", '', ''],
                ]),
                'pembimbing_default' => '0',
            ]);

        $this->assertNotSame(500, $response->getStatusCode());
        $response->assertSessionHasErrors('pembimbing_default');
        $this->assertNull(User::where('nim', $nim)->first());
        $this->assertSame($taBefore, MahasiswaTa::withoutGlobalScopes()->count());
    }

    public function test_system_admin_passes_guard(): void
    {
        $systemAdmin = $this->makeUser('system_admin');
        $dosen = $this->makeDosen('Dosen Untuk System Admin', $this->uniqueNidn());
        $nim = $this->uniqueNim();

        $response = $this->actingAs($systemAdmin)
            ->from(route('admin.users'))
            ->post(route('admin.import-mahasiswa'), [
                'file' => $this->makeCsv([
                    ['Andi System', $nim, "andi-{$nim}@import-security.test", '', ''],
                ]),
                'pembimbing_default' => $dosen->id,
            ]);

        $response->assertRedirect(route('admin.users'));
        $response->assertSessionHasNoErrors();
        $this->assertNotNull(User::where('nim', $nim)->first());
    }

    public function test_import_model_uses_active_nidn_or_fallback_with_pending_status(): void
    {
        $default = $this->makeDosen('Aaa Dosen Default', $this->uniqueNidn());
        $aktif = $this->makeDosen('Dosen Aktif Nidn', $this->uniqueNidn());
        $nonAktif = $this->makeDosen('Dosen Nonaktif Nidn', $this->uniqueNidn(), 'nonaktif');

        $import = new MahasiswaImport($default->id, 7);

        // Baris dengan NIDN dosen aktif → pembimbing_1_id = dosen aktif.
        $nimAktif = $this->uniqueNim();
        $import->model([
            'nama' => 'Mhs Aktif Nidn', 'nim' => $nimAktif, 'email' => "aktif-{$nimAktif}@import-security.test",
            'pembimbing1_nidn' => $aktif->nidn, 'pembimbing2_nidn' => '',
        ]);
        $taAktif = MahasiswaTa::withoutGlobalScopes()
            ->whereHas('mahasiswa', fn ($q) => $q->where('nim', $nimAktif))
            ->first();
        $this->assertNotNull($taAktif);
        $this->assertSame($aktif->id, (int) $taAktif->pembimbing_1_id);
        $this->assertSame(MahasiswaTa::STATUS_PENDING_APPROVAL, $taAktif->status_ta);

        // Baris dengan NIDN dosen nonaktif → fallback ke default.
        $nimNonAktif = $this->uniqueNim();
        $import->model([
            'nama' => 'Mhs Nonaktif Nidn', 'nim' => $nimNonAktif, 'email' => "nonaktif-{$nimNonAktif}@import-security.test",
            'pembimbing1_nidn' => $nonAktif->nidn, 'pembimbing2_nidn' => '',
        ]);
        $taNonAktif = MahasiswaTa::withoutGlobalScopes()
            ->whereHas('mahasiswa', fn ($q) => $q->where('nim', $nimNonAktif))
            ->first();
        $this->assertNotNull($taNonAktif);
        $this->assertSame($default->id, (int) $taNonAktif->pembimbing_1_id);
        $this->assertSame(MahasiswaTa::STATUS_PENDING_APPROVAL, $taNonAktif->status_ta);

        // Baris dengan NIDN tak dikenal → fallback ke default.
        $nimAsing = $this->uniqueNim();
        $import->model([
            'nama' => 'Mhs Nidn Asing', 'nim' => $nimAsing, 'email' => "asing-{$nimAsing}@import-security.test",
            'pembimbing1_nidn' => '0000000000', 'pembimbing2_nidn' => '',
        ]);
        $taAsing = MahasiswaTa::withoutGlobalScopes()
            ->whereHas('mahasiswa', fn ($q) => $q->where('nim', $nimAsing))
            ->first();
        $this->assertNotNull($taAsing);
        $this->assertSame($default->id, (int) $taAsing->pembimbing_1_id);
        $this->assertSame(MahasiswaTa::STATUS_PENDING_APPROVAL, $taAsing->status_ta);
    }

    public function test_admin_without_pembimbing_default_uses_first_active_dosen(): void
    {
        $admin = $this->makeUser('admin');
        $first = $this->makeDosen('Aaa Dosen Pertama', $this->uniqueNidn());
        $second = $this->makeDosen('Zzz Dosen Kedua', $this->uniqueNidn());

        $expected = User::role('dosen')
            ->where('registration_status', 'active')
            ->orderBy('name')
            ->value('id');
        $this->assertNotNull($expected);

        $nim = $this->uniqueNim();
        $response = $this->actingAs($admin)
            ->from(route('admin.users'))
            ->post(route('admin.import-mahasiswa'), [
                'file' => $this->makeCsv([
                    ['Mhs Tanpa Pembimbing', $nim, "tanpa-{$nim}@import-security.test", '', ''],
                ]),
            ]);

        $response->assertRedirect(route('admin.users'));
        $response->assertSessionHasNoErrors();
        $response->assertSessionMissing('error');

        $ta = MahasiswaTa::withoutGlobalScopes()
            ->whereHas('mahasiswa', fn ($q) => $q->where('nim', $nim))
            ->first();
        $this->assertNotNull($ta);
        $this->assertSame((int) $expected, (int) $ta->pembimbing_1_id);
        $this->assertSame(MahasiswaTa::STATUS_PENDING_APPROVAL, $ta->status_ta);
        $this->assertTrue(User::role('dosen')
            ->where('registration_status', 'active')
            ->whereKey($ta->pembimbing_1_id)
            ->exists());
    }
}
