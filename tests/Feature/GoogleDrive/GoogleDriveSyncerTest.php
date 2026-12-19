<?php

namespace Tests\Feature\GoogleDrive;

use App\Models\GoogleDriveItem;
use App\Models\ThesisFinalization;
use App\Models\WorkspaceFile;
use App\Services\GoogleDrive\BackupPlan;
use App\Services\GoogleDrive\GoogleDriveRevokedException;
use App\Services\GoogleDrive\GoogleDriveSyncer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * GoogleDriveSyncer: beda rencana vs peta item -> aksi Drive (create/rename/
 * move/upload/updateContent), mode full, penanganan 404, anggaran waktu,
 * dan isolasi kegagalan per berkas.
 */
class GoogleDriveSyncerTest extends TestCase
{
    use DatabaseTransactions;
    use GoogleDriveFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGoogleDrive();
        Queue::fake();
    }

    private function sync($connection, bool $full = false, int $budget = 60): array
    {
        return (new GoogleDriveSyncer())->sync($connection, $full, $budget);
    }

    private function record(string $key): ?GoogleDriveItem
    {
        return GoogleDriveItem::where('source_key', $key)->first();
    }

    private function requestsOf(FakeGoogleDrive $fake, string $method): array
    {
        return array_values(array_filter($fake->requests, fn (array $r) => $r['method'] === $method));
    }

    // ------------------------------------------------------------------ dasar

    public function test_first_run_creates_folders_and_uploads_files(): void
    {
        $fake = (new FakeGoogleDrive())->install();

        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);
        $file = $this->makeWorkspaceFile($program, ['bab' => 'Bab 1', 'original_name' => 'laporan.pdf']);
        $connection = $this->makeConnection($mhs);

        $result = $this->sync($connection);

        $this->assertSame(4, $result['created']);
        $this->assertSame(1, $result['uploaded']);
        $this->assertSame(0, $result['renamed']);
        $this->assertSame(0, $result['moved']);
        $this->assertSame(0, $result['updated']);
        $this->assertSame(0, $result['skipped']);
        $this->assertFalse($result['remaining']);
        $this->assertSame(0, $fake->countOf('exists'));

        $connection->refresh();
        $this->assertNotNull($connection->last_synced_at);
        $this->assertNull($connection->last_error);

        $this->assertSame(5, GoogleDriveItem::where('connection_id', $connection->id)->count());

        $root = $this->record('root');
        $this->assertSame($root->drive_id, $connection->root_folder_id);

        $babKey = 'ta:'.$program->id.':ws:bab:'.sha1('bab 1');
        $bab = $this->record($babKey);
        $this->assertSame('Bab 1', $bab->name);
        $this->assertSame($this->record('ta:'.$program->id.':ws')->drive_id, $bab->parent_id);

        $uploads = $this->requestsOf($fake, 'upload');
        $this->assertCount(1, $uploads);
        $this->assertSame('laporan.pdf', $uploads[0]['name']);
        $this->assertSame($bab->drive_id, $uploads[0]['parents'][0]);

        $wf = $this->record('wf:'.$file->id);
        $this->assertSame($uploads[0]['id'], $wf->drive_id);
        $this->assertSame($bab->drive_id, $wf->parent_id);
        $this->assertSame($file->path.'|'.$file->size, $wf->version);
        $this->assertSame(5, count($fake->writes()));
    }

    public function test_second_run_makes_no_write_requests(): void
    {
        $fake = (new FakeGoogleDrive())->install();

        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);
        $this->makeWorkspaceFile($program, ['bab' => 'Bab 1']);
        $connection = $this->makeConnection($mhs);

        $this->sync($connection);
        $fake->resetLog();

        $result = $this->sync($connection);

        $this->assertSame(0, $result['created']);
        $this->assertSame(0, $result['uploaded']);
        $this->assertSame(0, $result['renamed']);
        $this->assertSame(0, $result['moved']);
        $this->assertSame(0, $result['updated']);
        $this->assertSame(5, $result['skipped']);
        $this->assertSame([], $fake->requests);
    }

    public function test_successful_sync_sets_last_synced_at_and_clears_last_error(): void
    {
        (new FakeGoogleDrive())->install();

        $mhs = $this->makeUser('mahasiswa');
        $this->makeProgram($mhs);
        $connection = $this->makeConnection($mhs, ['last_error' => 'error lama']);

        $this->assertNull($connection->last_synced_at);

        $this->sync($connection);

        $connection->refresh();
        $this->assertNotNull($connection->last_synced_at);
        $this->assertNull($connection->last_error);
    }

    // ------------------------------------------------------------------ rename / move / update

    public function test_bab_case_change_renames_the_same_drive_folder(): void
    {
        $fake = (new FakeGoogleDrive())->install();

        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);
        $file = $this->makeWorkspaceFile($program, ['bab' => 'Bab 1']);
        $connection = $this->makeConnection($mhs);

        $this->sync($connection);
        $babKey = 'ta:'.$program->id.':ws:bab:'.sha1('bab 1');
        $oldId = $this->record($babKey)->drive_id;

        WorkspaceFile::withoutEvents(fn () => $file->update(['bab' => 'BAB 1']));
        $fake->resetLog();

        $result = $this->sync($connection);

        $this->assertSame(1, $result['renamed']);
        $this->assertSame(0, $result['created']);
        $this->assertSame(4, $result['skipped']);

        $renames = $this->requestsOf($fake, 'rename');
        $this->assertCount(1, $renames);
        $this->assertSame($oldId, $renames[0]['id']);
        $this->assertSame('BAB 1', $renames[0]['name']);

        $this->assertSame($oldId, $this->record($babKey)->drive_id);
        $this->assertSame('BAB 1', $fake->items[$oldId]['name']);
    }

    public function test_different_bab_label_creates_new_folder_and_moves_file(): void
    {
        $fake = (new FakeGoogleDrive())->install();

        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);
        $file = $this->makeWorkspaceFile($program, ['bab' => 'Bab 1']);
        $connection = $this->makeConnection($mhs);

        $this->sync($connection);
        $oldBabKey = 'ta:'.$program->id.':ws:bab:'.sha1('bab 1');
        $oldBabId = $this->record($oldBabKey)->drive_id;
        $fileDriveId = $this->record('wf:'.$file->id)->drive_id;

        WorkspaceFile::withoutEvents(fn () => $file->update(['bab' => 'Bab 2']));
        $fake->resetLog();

        $result = $this->sync($connection);

        $newBabKey = 'ta:'.$program->id.':ws:bab:'.sha1('bab 2');
        $newBab = $this->record($newBabKey);

        $this->assertSame(1, $result['created']);
        $this->assertSame(1, $result['moved']);
        $this->assertNotNull($newBab);
        $this->assertNotSame($oldBabId, $newBab->drive_id);

        $moves = $this->requestsOf($fake, 'move');
        $this->assertCount(1, $moves);
        $this->assertSame($fileDriveId, $moves[0]['id']);
        $this->assertSame($oldBabId, $moves[0]['from']);
        $this->assertSame($newBab->drive_id, $moves[0]['to']);

        $this->assertSame($newBab->drive_id, $this->record('wf:'.$file->id)->parent_id);

        // Folder lama tidak dihapus, record-nya dibiarkan.
        $this->assertNotNull($this->record($oldBabKey));
        $this->assertArrayHasKey($oldBabId, $fake->items);
    }

    public function test_archiving_file_moves_it_to_arsip_folder(): void
    {
        $fake = (new FakeGoogleDrive())->install();

        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);
        $file = $this->makeWorkspaceFile($program, ['bab' => 'Bab 1']);
        $connection = $this->makeConnection($mhs);

        $this->sync($connection);
        $babId = $this->record('ta:'.$program->id.':ws:bab:'.sha1('bab 1'))->drive_id;
        $fileDriveId = $this->record('wf:'.$file->id)->drive_id;

        WorkspaceFile::withoutEvents(fn () => $file->update(['is_archived' => true]));
        $fake->resetLog();

        $result = $this->sync($connection);

        $arsip = $this->record('ta:'.$program->id.':ws:arsip');

        $this->assertSame(1, $result['created']);
        $this->assertSame(1, $result['moved']);
        $this->assertNotNull($arsip);
        $this->assertSame('Arsip', $arsip->name);

        $moves = $this->requestsOf($fake, 'move');
        $this->assertCount(1, $moves);
        $this->assertSame($fileDriveId, $moves[0]['id']);
        $this->assertSame($babId, $moves[0]['from']);
        $this->assertSame($arsip->drive_id, $moves[0]['to']);
        $this->assertSame($arsip->drive_id, $this->record('wf:'.$file->id)->parent_id);
    }

    public function test_renaming_file_sends_rename_with_same_drive_id(): void
    {
        $fake = (new FakeGoogleDrive())->install();

        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);
        $file = $this->makeWorkspaceFile($program, ['bab' => 'Bab 1', 'original_name' => 'lama.pdf']);
        $connection = $this->makeConnection($mhs);

        $this->sync($connection);
        $driveId = $this->record('wf:'.$file->id)->drive_id;

        WorkspaceFile::withoutEvents(fn () => $file->update(['original_name' => 'baru.pdf']));
        $fake->resetLog();

        $result = $this->sync($connection);

        $this->assertSame(1, $result['renamed']);
        $this->assertSame(0, $result['uploaded']);

        $renames = $this->requestsOf($fake, 'rename');
        $this->assertCount(1, $renames);
        $this->assertSame($driveId, $renames[0]['id']);
        $this->assertSame('baru.pdf', $renames[0]['name']);
        $this->assertSame($driveId, $this->record('wf:'.$file->id)->drive_id);
    }

    public function test_replaced_finalization_file_updates_content_on_same_drive_id(): void
    {
        $fake = (new FakeGoogleDrive())->install();

        $mhs = $this->makeUser('mahasiswa', 'Siti');
        $dosen = $this->makeUser('dosen');
        $program = $this->makeProgram($mhs, ['pembimbing_1_id' => $dosen->id]);

        Storage::disk('local')->put('final/cover-v1.pdf', 'V1');
        $fin = $this->makeFinalization($program, [
            'cover_path' => 'final/cover-v1.pdf',
            'cover_original_name' => 'cover.pdf',
            'cover_status' => ThesisFinalization::STATUS_APPROVED,
        ]);

        $connection = $this->makeConnection($dosen);

        $first = $this->sync($connection);

        $this->assertSame(6, $first['created']);
        $this->assertSame(1, $first['uploaded']);

        $coverKey = 'fin:'.$fin->id.':cover';
        $driveId = $this->record($coverKey)->drive_id;

        Storage::disk('local')->put('final/cover-v2.pdf', 'V2-baru');
        ThesisFinalization::withoutEvents(fn () => $fin->update(['cover_path' => 'final/cover-v2.pdf']));
        $fake->resetLog();

        $second = $this->sync($connection);

        $this->assertSame(0, $second['uploaded']);
        $this->assertSame(1, $second['updated']);

        $updates = $this->requestsOf($fake, 'updateContent');
        $this->assertCount(1, $updates);
        $this->assertSame($driveId, $updates[0]['id']);

        $this->assertSame([], $this->requestsOf($fake, 'upload'));
        $this->assertSame($driveId, $this->record($coverKey)->drive_id);
        $this->assertSame('final/cover-v2.pdf|7', $this->record($coverKey)->version);
    }

    public function test_deleted_workspace_file_is_not_deleted_from_drive(): void
    {
        $fake = (new FakeGoogleDrive())->install();

        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);
        $file = $this->makeWorkspaceFile($program, ['bab' => 'Bab 1']);
        $connection = $this->makeConnection($mhs);

        $this->sync($connection);
        $driveId = $this->record('wf:'.$file->id)->drive_id;

        WorkspaceFile::withoutEvents(fn () => $file->delete());
        $fake->resetLog();

        $result = $this->sync($connection);

        $this->assertFalse($fake->deleted);
        $this->assertSame(0, $fake->countOf('delete'));
        $this->assertSame([], $fake->requests);
        $this->assertSame(0, $result['uploaded']);

        // Berkas tetap ada di Drive; record boleh tetap.
        $this->assertArrayHasKey($driveId, $fake->items);
    }

    // ------------------------------------------------------------------ 404 / full

    public function test_upload_404_recreates_missing_folder_and_retries(): void
    {
        $fake = (new FakeGoogleDrive())->install();

        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);
        $first = $this->makeWorkspaceFile($program, ['bab' => 'Bab 1', 'original_name' => 'pertama.pdf']);
        $connection = $this->makeConnection($mhs);

        $this->sync($connection);

        $babKey = 'ta:'.$program->id.':ws:bab:'.sha1('bab 1');
        $oldBabId = $this->record($babKey)->drive_id;
        $firstDriveId = $this->record('wf:'.$first->id)->drive_id;

        // Folder bab (beserta isinya) hilang dari Drive.
        $fake->deleteItem($oldBabId);

        $second = $this->makeWorkspaceFile($program, ['bab' => 'Bab 1', 'original_name' => 'kedua.pdf']);
        $fake->resetLog();

        $result = $this->sync($connection);

        $newBab = $this->record($babKey);

        $this->assertSame(1, $result['created']);
        $this->assertSame(2, $result['uploaded']);
        $this->assertFalse($result['remaining']);
        $this->assertNotSame($oldBabId, $newBab->drive_id);
        $this->assertNotSame($firstDriveId, $this->record('wf:'.$first->id)->drive_id);
        $this->assertSame($newBab->drive_id, $this->record('wf:'.$first->id)->parent_id);
        $this->assertSame($newBab->drive_id, $this->record('wf:'.$second->id)->parent_id);
        $this->assertSame(2, count($this->requestsOf($fake, 'upload')));

        $connection->refresh();
        $this->assertNull($connection->last_error);
        $this->assertNotNull($connection->last_synced_at);
    }

    public function test_full_sync_reuploads_item_missing_on_drive(): void
    {
        $fake = (new FakeGoogleDrive())->install();

        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);
        $file = $this->makeWorkspaceFile($program, ['bab' => 'Bab 1', 'original_name' => 'hilang.pdf']);
        $connection = $this->makeConnection($mhs);

        $this->sync($connection);
        $oldDriveId = $this->record('wf:'.$file->id)->drive_id;
        $planCount = count(BackupPlan::for($mhs));

        $fake->deleteItem($oldDriveId, false);
        $fake->resetLog();

        $result = $this->sync($connection, true);

        $this->assertSame(1, $result['uploaded']);
        $this->assertSame($planCount - 1, $result['skipped']);
        $this->assertSame($planCount, $fake->countOf('exists'));
        $this->assertNotNull($this->record('wf:'.$file->id));
        $this->assertNotSame($oldDriveId, $this->record('wf:'.$file->id)->drive_id);
        $this->assertNotEmpty($this->requestsOf($fake, 'upload'));
    }

    public function test_full_sync_with_all_items_present_only_checks_exists(): void
    {
        $fake = (new FakeGoogleDrive())->install();

        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);
        $this->makeWorkspaceFile($program, ['bab' => 'Bab 1']);
        $connection = $this->makeConnection($mhs);

        $this->sync($connection);
        $planCount = count(BackupPlan::for($mhs));
        $fake->resetLog();

        $result = $this->sync($connection, true);

        $this->assertSame($planCount, $fake->countOf('exists'));
        $this->assertSame([], $fake->writes());
        $this->assertSame($planCount, $result['skipped']);
        $this->assertFalse($result['remaining']);
    }

    public function test_full_sync_recreates_missing_folder_and_its_children(): void
    {
        $fake = (new FakeGoogleDrive())->install();

        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);
        $file = $this->makeWorkspaceFile($program, ['bab' => 'Bab 1', 'original_name' => 'isi.pdf']);
        $connection = $this->makeConnection($mhs);

        $this->sync($connection);
        $babKey = 'ta:'.$program->id.':ws:bab:'.sha1('bab 1');
        $oldBabId = $this->record($babKey)->drive_id;

        $fake->deleteItem($oldBabId);
        $fake->resetLog();

        $result = $this->sync($connection, true);

        $newBab = $this->record($babKey);
        $this->assertSame(1, $result['created']);
        $this->assertSame(1, $result['uploaded']);
        $this->assertNotSame($oldBabId, $newBab->drive_id);
        $this->assertSame($newBab->drive_id, $this->record('wf:'.$file->id)->parent_id);
    }

    public function test_zero_budget_stops_early_with_remaining_flag(): void
    {
        $fake = (new FakeGoogleDrive())->install();

        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);
        $this->makeWorkspaceFile($program, ['bab' => 'Bab 1']);
        $connection = $this->makeConnection($mhs);

        $result = $this->sync($connection, false, 0);

        $this->assertTrue($result['remaining']);
        $this->assertSame(0, $result['created']);
        $this->assertSame(0, $result['uploaded']);
        $this->assertSame([], $fake->requests);
        $this->assertSame(0, GoogleDriveItem::where('connection_id', $connection->id)->count());

        $connection->refresh();
        $this->assertNull($connection->last_synced_at);
        $this->assertNull($connection->root_folder_id);
    }

    // ------------------------------------------------------------------ error / token

    public function test_one_file_failure_does_not_stop_other_files_and_records_short_error(): void
    {
        $fake = new FakeGoogleDrive();
        $fake->failUploadNames = ['gagal.pdf'];
        $fake->install();

        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);
        $gagal = $this->makeWorkspaceFile($program, ['bab' => 'Bab 1', 'original_name' => 'gagal.pdf']);
        $sukses = $this->makeWorkspaceFile($program, ['bab' => 'Bab 1', 'original_name' => 'sukses.pdf']);
        $connection = $this->makeConnection($mhs);
        $access = $connection->access_token;
        $refresh = $connection->refresh_token;

        $result = $this->sync($connection);

        $this->assertSame(4, $result['created']);
        $this->assertSame(1, $result['uploaded']);
        $this->assertFalse($result['remaining']);

        $this->assertNull($this->record('wf:'.$gagal->id));
        $this->assertNotNull($this->record('wf:'.$sukses->id));

        $connection->refresh();
        $this->assertNotNull($connection->last_error);
        $this->assertStringContainsString('500', $connection->last_error);
        $this->assertStringNotContainsString($access, $connection->last_error);
        $this->assertStringNotContainsString($refresh, $connection->last_error);
        $this->assertNull($connection->last_synced_at);
    }

    public function test_revoked_refresh_token_is_propagated_to_caller(): void
    {
        (new FakeGoogleDrive())->install();

        $mhs = $this->makeUser('mahasiswa');
        $this->makeProgram($mhs);
        $connection = $this->makeConnection($mhs, ['access_token_expires_at' => now()->subMinute()]);

        $this->expectException(GoogleDriveRevokedException::class);

        $this->sync($connection);
    }

    public function test_existing_root_folder_id_is_reused_when_record_missing(): void
    {
        $fake = (new FakeGoogleDrive())->install();
        $fake->items['root-lama'] = ['name' => 'Logbook – Backup', 'parents' => [], 'kind' => 'folder'];

        $mhs = $this->makeUser('mahasiswa');
        $program = $this->makeProgram($mhs);
        $this->makeWorkspaceFile($program, ['bab' => 'Bab 1']);
        $connection = $this->makeConnection($mhs, ['root_folder_id' => 'root-lama']);

        $result = $this->sync($connection);

        $root = $this->record('root');
        $this->assertSame('root-lama', $root->drive_id);
        $this->assertSame('root-lama', $connection->fresh()->root_folder_id);
        // root tidak dibuat ulang; 3 folder lain + 1 unggahan.
        $this->assertSame(3, $result['created']);
        $this->assertSame(1, $result['uploaded']);
        $this->assertSame('root-lama', $this->record('ta:'.$program->id)->parent_id);
    }
}
