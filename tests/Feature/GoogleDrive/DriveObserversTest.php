<?php

namespace Tests\Feature\GoogleDrive;

use App\Jobs\SyncGoogleDrive;
use App\Models\MahasiswaTa;
use App\Models\ThesisFinalization;
use App\Models\WorkspaceFile;
use Illuminate\Bus\UniqueLock;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Pemicu otomatis: observer WorkspaceFile & ThesisFinalization mengantrekan
 * SyncGoogleDrive untuk user yang berkepentingan (hanya yang punya koneksi).
 */
class DriveObserversTest extends TestCase
{
    use DatabaseTransactions;
    use GoogleDriveFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGoogleDrive();
    }

    /**
     * Bus::fake tidak pernah memproses job sehingga lock unik (ShouldBeUnique)
     * tetap dipegang cache; lepas lock agar dispatch berikutnya untuk user yang
     * sama tetap tercatat.
     */
    private function resetBusAndLocks(int ...$userIds): void
    {
        foreach ($userIds as $userId) {
            Cache::lock(UniqueLock::getKey(new SyncGoogleDrive($userId)))->forceRelease();
        }

        Bus::fake();
    }

    // ------------------------------------------------------------------ workspace

    public function test_workspace_upload_dispatches_job_for_mahasiswa_and_connected_dosen(): void
    {
        Bus::fake();

        $mhs = $this->makeUser('mahasiswa');
        $pembimbing = $this->makeUser('dosen');
        $pengujiTanpaKoneksi = $this->makeUser('dosen');

        $this->makeConnection($mhs);
        $this->makeConnection($pembimbing);

        $program = $this->makeProgram($mhs, [
            'pembimbing_1_id' => $pembimbing->id,
            'penguji_1_id' => $pengujiTanpaKoneksi->id,
        ]);

        $this->makeWorkspaceFile($program, ['bab' => 'Bab 1', 'original_name' => 'bab1.pdf']);

        Bus::assertDispatchedTimes(SyncGoogleDrive::class, 2);
        Bus::assertDispatched(SyncGoogleDrive::class, fn (SyncGoogleDrive $job) => $job->userId === $mhs->id && $job->full === false);
        Bus::assertDispatched(SyncGoogleDrive::class, fn (SyncGoogleDrive $job) => $job->userId === $pembimbing->id);
        Bus::assertNotDispatched(SyncGoogleDrive::class, fn (SyncGoogleDrive $job) => $job->userId === $pengujiTanpaKoneksi->id);
    }

    public function test_workspace_member_also_receives_job(): void
    {
        Bus::fake();

        $owner = $this->makeUser('mahasiswa');
        $member = $this->makeUser('mahasiswa');
        $this->makeConnection($member);

        $program = $this->makeProgram($owner);
        $program->members()->attach($member->id);

        $this->makeWorkspaceFile($program, ['bab' => 'Bab 1']);

        Bus::assertDispatchedTimes(SyncGoogleDrive::class, 1);
        Bus::assertDispatched(SyncGoogleDrive::class, fn (SyncGoogleDrive $job) => $job->userId === $member->id);
    }

    public function test_program_with_pending_approval_does_not_notify_dosen(): void
    {
        Bus::fake();

        $mhs = $this->makeUser('mahasiswa');
        $dosen = $this->makeUser('dosen');
        $this->makeConnection($mhs);
        $this->makeConnection($dosen);

        $program = $this->makeProgram($mhs, ['pembimbing_1_id' => $dosen->id], [
            'status_ta' => MahasiswaTa::STATUS_PENDING_APPROVAL,
        ]);

        $this->makeWorkspaceFile($program, ['bab' => 'Bab 1']);

        Bus::assertDispatchedTimes(SyncGoogleDrive::class, 1);
        Bus::assertDispatched(SyncGoogleDrive::class, fn (SyncGoogleDrive $job) => $job->userId === $mhs->id);
        Bus::assertNotDispatched(SyncGoogleDrive::class, fn (SyncGoogleDrive $job) => $job->userId === $dosen->id);
    }

    public function test_dosen_own_workspace_upload_dispatches_for_dosen(): void
    {
        Bus::fake();

        $dosen = $this->makeUser('dosen');
        $this->makeConnection($dosen);

        $this->makeWorkspaceFile(null, ['bab' => 'Bab 1'], $dosen);

        Bus::assertDispatchedTimes(SyncGoogleDrive::class, 1);
        Bus::assertDispatched(SyncGoogleDrive::class, fn (SyncGoogleDrive $job) => $job->userId === $dosen->id);
    }

    public function test_updating_bab_archived_or_path_dispatches_job(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);
        $file = $this->makeWorkspaceFile($program, ['bab' => 'Bab 1']);
        $this->makeConnection($mhs);

        Bus::fake();

        $file->update(['bab' => 'Bab 2']);
        Bus::assertDispatchedTimes(SyncGoogleDrive::class, 1);
        Bus::assertDispatched(SyncGoogleDrive::class, fn (SyncGoogleDrive $job) => $job->userId === $mhs->id);

        $this->resetBusAndLocks($mhs->id);

        Storage::disk('local')->put('workspace/baru.bin', 'BARU');
        $file->update(['path' => 'workspace/baru.bin', 'size' => 4]);
        Bus::assertDispatchedTimes(SyncGoogleDrive::class, 1);

        $this->resetBusAndLocks($mhs->id);

        $file->update(['is_archived' => true]);
        Bus::assertDispatchedTimes(SyncGoogleDrive::class, 1);
    }

    public function test_updating_description_only_does_not_dispatch(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);
        $file = $this->makeWorkspaceFile($program, ['bab' => 'Bab 1']);
        $this->makeConnection($mhs);

        Bus::fake();

        $file->update(['description' => 'catatan baru']);

        Bus::assertNotDispatched(SyncGoogleDrive::class);
    }

    public function test_deleting_workspace_file_does_not_dispatch(): void
    {
        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);
        $file = $this->makeWorkspaceFile($program, ['bab' => 'Bab 1']);
        $this->makeConnection($mhs);

        Bus::fake();

        $file->delete();

        Bus::assertNotDispatched(SyncGoogleDrive::class);
    }

    // ------------------------------------------------------------------ finalisasi

    private function finalizationWithDosen(): array
    {
        $mhs = $this->makeUser('mahasiswa', 'Siti');
        $pembimbing = $this->makeUser('dosen');
        $penguji = $this->makeUser('dosen');

        $program = $this->makeProgram($mhs, [
            'pembimbing_1_id' => $pembimbing->id,
            'penguji_1_id' => $penguji->id,
        ]);

        Storage::disk('local')->put('final/cover.pdf', 'COVER');

        $fin = $this->makeFinalization($program, [
            'cover_path' => 'final/cover.pdf',
            'cover_original_name' => 'cover.pdf',
            'cover_status' => ThesisFinalization::STATUS_SUBMITTED,
        ]);

        return [$mhs, $pembimbing, $penguji, $fin];
    }

    public function test_finalization_approval_dispatches_job_for_connected_dosen_only(): void
    {
        [$mhs, $pembimbing, $penguji, $fin] = $this->finalizationWithDosen();
        $this->makeConnection($mhs);
        $this->makeConnection($pembimbing);

        Bus::fake();

        $fin->update(['cover_status' => ThesisFinalization::STATUS_APPROVED]);

        Bus::assertDispatchedTimes(SyncGoogleDrive::class, 1);
        Bus::assertDispatched(SyncGoogleDrive::class, fn (SyncGoogleDrive $job) => $job->userId === $pembimbing->id);
        Bus::assertNotDispatched(SyncGoogleDrive::class, fn (SyncGoogleDrive $job) => $job->userId === $mhs->id);
        Bus::assertNotDispatched(SyncGoogleDrive::class, fn (SyncGoogleDrive $job) => $job->userId === $penguji->id);
    }

    public function test_finalization_submitted_status_does_not_dispatch(): void
    {
        [, , , $fin] = $this->finalizationWithDosen();
        $this->makeConnection($this->makeUser('dosen'));

        Bus::fake();

        $fin->update(['cover_status' => ThesisFinalization::STATUS_SUBMITTED]);

        Bus::assertNotDispatched(SyncGoogleDrive::class);
    }

    public function test_finalization_rejected_status_does_not_dispatch(): void
    {
        [$mhs, $pembimbing, , $fin] = $this->finalizationWithDosen();
        $this->makeConnection($pembimbing);

        $fin->update(['cover_status' => ThesisFinalization::STATUS_APPROVED]);
        $this->makeConnection($this->makeUser('dosen'));

        Bus::fake();

        $fin->update(['cover_status' => ThesisFinalization::STATUS_REJECTED]);

        Bus::assertNotDispatched(SyncGoogleDrive::class);
    }

    public function test_finalization_path_change_while_approved_dispatches_job(): void
    {
        [$mhs, $pembimbing, , $fin] = $this->finalizationWithDosen();
        $this->makeConnection($pembimbing);

        $fin->update(['cover_status' => ThesisFinalization::STATUS_APPROVED]);

        $this->resetBusAndLocks($pembimbing->id);

        Storage::disk('local')->put('final/cover-v2.pdf', 'COVER V2');
        $fin->update(['cover_path' => 'final/cover-v2.pdf']);

        Bus::assertDispatchedTimes(SyncGoogleDrive::class, 1);
        Bus::assertDispatched(SyncGoogleDrive::class, fn (SyncGoogleDrive $job) => $job->userId === $pembimbing->id);
    }

    public function test_finalization_kp_full_file_approval_dispatches_job(): void
    {
        $mhs = $this->makeUser('mahasiswa', 'Joko');
        $pembimbing = $this->makeUser('dosen');
        $program = $this->makeProgram($mhs, ['pembimbing_1_id' => $pembimbing->id], [
            'jenis' => MahasiswaTa::JENIS_KP,
            'fase' => 'seminar_kp',
        ]);
        $this->makeConnection($pembimbing);

        Storage::disk('local')->put('final/kp.pdf', 'KP');
        $fin = $this->makeFinalization($program, [
            'full_file_path' => 'final/kp.pdf',
            'full_file_original_name' => 'laporan.pdf',
            'full_file_status' => ThesisFinalization::STATUS_SUBMITTED,
        ]);

        Bus::fake();

        $fin->update(['full_file_status' => ThesisFinalization::STATUS_APPROVED]);

        Bus::assertDispatchedTimes(SyncGoogleDrive::class, 1);
        Bus::assertDispatched(SyncGoogleDrive::class, fn (SyncGoogleDrive $job) => $job->userId === $pembimbing->id);
    }
}
