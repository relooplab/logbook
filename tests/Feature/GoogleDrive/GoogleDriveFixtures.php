<?php

namespace Tests\Feature\GoogleDrive;

use App\Models\GoogleDriveConnection;
use App\Models\MahasiswaTa;
use App\Models\ThesisFinalization;
use App\Models\User;
use App\Models\WorkspaceFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

/**
 * Fixture bersama untuk tes fitur Google Drive (G2).
 */
trait GoogleDriveFixtures
{
    protected function setUpGoogleDrive(): void
    {
        foreach (['mahasiswa', 'dosen', 'admin', 'system_admin', 'tamu'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        config([
            'services.google_drive.client_id' => 'test-client-id',
            'services.google_drive.client_secret' => 'test-client-secret',
            'services.google_drive.redirect' => null,
        ]);

        Storage::fake('local');
    }

    protected function makeUser(string $role, ?string $name = null): User
    {
        $suffix = uniqid();

        $user = User::create([
            'name' => $name ?? ucfirst($role).' '.$suffix,
            'email' => $role.'-'.$suffix.'@logbook.test',
            'password' => bcrypt('rahasia'),
            'registration_status' => 'active',
            'whatsapp' => '628123',
            'nim' => $role === 'mahasiswa' ? 'NIM-'.$suffix : null,
            'nidn' => $role === 'dosen' ? 'NIDN-'.$suffix : null,
        ]);

        $user->assignRole($role);

        return $user->fresh();
    }

    /**
     * @param  array<string, mixed>  $roles  mis. ['pembimbing_1_id' => $dosen->id]
     * @param  array<string, mixed>  $overrides
     */
    protected function makeProgram(User $student, array $roles = [], array $overrides = []): MahasiswaTa
    {
        return MahasiswaTa::create(array_merge([
            'user_id' => $student->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'fase' => 'sidang',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'judul_ta' => 'Judul '.uniqid(),
            'target_sesi' => 8,
        ], $roles, $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makeConnection(User $user, array $overrides = []): GoogleDriveConnection
    {
        return GoogleDriveConnection::create(array_merge([
            'user_id' => $user->id,
            'google_email' => $user->email,
            'refresh_token' => 'refresh-RAW-'.uniqid(),
            'access_token' => 'access-RAW-'.uniqid(),
            'access_token_expires_at' => now()->addHour(),
            'status' => GoogleDriveConnection::STATUS_ACTIVE,
        ], $overrides));
    }

    /**
     * Berkas workspace: untuk program (mahasiswa_ta_id terisi, user_id null)
     * atau Workspace Saya dosen (mahasiswa_ta_id null, owner diisi).
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function makeWorkspaceFile(?MahasiswaTa $program, array $overrides = [], ?User $owner = null, ?string $content = null): WorkspaceFile
    {
        $suffix = uniqid();

        $original = (string) ($overrides['original_name'] ?? 'berkas-'.$suffix.'.pdf');
        $path = (string) ($overrides['path'] ?? 'workspace/'.$suffix.'.bin');
        $content ??= 'ISI-'.$suffix;

        Storage::disk('local')->put($path, $content);

        return WorkspaceFile::create(array_merge([
            'user_id' => $program ? null : ($owner?->id),
            'mahasiswa_ta_id' => $program?->id,
            'uploaded_by' => $owner?->id ?? $program?->user_id ?? User::query()->value('id'),
            'bab' => 'Bab 1',
            'original_name' => $original,
            'path' => $path,
            'mime_type' => 'application/pdf',
            'size' => strlen($content),
            'is_archived' => false,
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makeFinalization(MahasiswaTa $program, array $overrides = []): ThesisFinalization
    {
        return ThesisFinalization::create(array_merge([
            'mahasiswa_ta_id' => $program->id,
        ], $overrides));
    }

    /**
     * @return array<string, \App\Services\GoogleDrive\BackupItem> key => item
     */
    protected function planKeyed(User $user): array
    {
        $keyed = [];

        foreach (\App\Services\GoogleDrive\BackupPlan::for($user) as $item) {
            $keyed[$item->key] = $item;
        }

        return $keyed;
    }
}
