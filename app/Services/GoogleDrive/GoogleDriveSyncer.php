<?php

namespace App\Services\GoogleDrive;

use App\Models\GoogleDriveConnection;
use App\Models\GoogleDriveItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Mesin sinkronisasi satu arah aplikasi -> Google Drive untuk satu koneksi.
 *
 * Alur: BackupPlan::for(user) dibandingkan dengan peta google_drive_items
 * (unique connection_id + source_key). Per item:
 *  - folder baru -> adopsi bila ada item Drive ber-appProperties sama, atau createFolder;
 *  - nama berubah -> rename; parent berubah -> move;
 *  - berkas baru -> adopsi bila ada, atau upload (metadata membawa appProperties);
 *  - version berubah -> updateContent (ID Drive sama);
 *  - berkas diarsipkan (parent berubah) -> move ke folder Arsip;
 *  - item yang tidak lagi ada di rencana tidak disentuh (record boleh tetap).
 *
 * `full=true`: tiap item tercatat dicek exists() kecuali yang sudah diverifikasi
 * pada full scan yang sama (verified_at >= full_sync_started_at). `full=false`:
 * tanpa exists(); 404 saat operasi -> item (atau folder induknya) dibuat ulang
 * lalu operasi diulang.
 *
 * Anggaran waktu habis -> `remaining=true` (pemanggil menjadwalkan lanjutan).
 * Rate limit / 5xx -> `transient=true` + `retry_after`; pemanggil menjadwalkan
 * lanjutan dengan delay. Kegagalan satu berkas (selain revoked/transient/budget)
 * dicatat ke `last_error` dan tidak menghentikan berkas lain.
 */
class GoogleDriveSyncer
{
    public const DEFAULT_BUDGET_SECONDS = 55;

    public const MAX_ATTEMPTS = 3;

    private GoogleDriveConnection $connection;

    private GoogleDriveClient $client;

    /** @var Collection<string, GoogleDriveItem> source_key => record */
    private Collection $records;

    /** @var array<string, BackupItem> key => item folder dari rencana */
    private array $folders = [];

    /** @var array<string, string> key folder => drive_id */
    private array $folderIds = [];

    /** @var array<string, bool> key item yang harus dibuat ulang */
    private array $recreate = [];

    /** @var list<string> */
    private array $errors = [];

    /** @var list<BackupItem> */
    private array $plan = [];

    /** @var array<string, int> key => posisi di rencana */
    private array $planIndex = [];

    private int $position = 0;

    private ?int $rewindTo = null;

    /** Folder yang dibuat ulang di luar alur normal (dihitung ke `created`). */
    private int $recreatedFolders = 0;

    private bool $full = false;

    private ?Carbon $fullStartedAt = null;

    /**
     * @return array{created:int,renamed:int,moved:int,uploaded:int,updated:int,skipped:int,remaining:bool,transient:bool,retry_after:?int}
     */
    public function sync(GoogleDriveConnection $connection, bool $full = false, int $budgetSeconds = self::DEFAULT_BUDGET_SECONDS): array
    {
        return $this->run($connection, $full, max(0, $budgetSeconds));
    }

    /**
     * @return array{created:int,renamed:int,moved:int,uploaded:int,updated:int,skipped:int,remaining:bool,transient:bool,retry_after:?int}
     */
    private function run(GoogleDriveConnection $connection, bool $full, int $budgetSeconds): array
    {
        $result = [
            'created' => 0,
            'renamed' => 0,
            'moved' => 0,
            'uploaded' => 0,
            'updated' => 0,
            'skipped' => 0,
            'remaining' => false,
            'transient' => false,
            'retry_after' => null,
        ];

        $started = microtime(true);

        $this->connection = $connection;
        $this->client = new GoogleDriveClient(
            $connection,
            app(GoogleDriveOAuth::class),
            $started + $budgetSeconds
        );
        $this->errors = [];
        $this->recreate = [];
        $this->recreatedFolders = 0;
        $this->full = $full;
        $this->fullStartedAt = null;

        if ($full) {
            $existingStart = $connection->getAttribute('full_sync_started_at');

            if ($existingStart === null || $existingStart === '') {
                $this->fullStartedAt = now();
                $connection->full_sync_started_at = $this->fullStartedAt;
                $connection->save();
            } else {
                $this->fullStartedAt = Carbon::parse($existingStart);
            }
        }

        $plan = BackupPlan::for($connection->user);

        $this->plan = array_values($plan);
        $this->planIndex = [];
        foreach ($this->plan as $index => $item) {
            $this->planIndex[$item->key] = $index;
        }

        $this->folders = [];
        foreach ($this->plan as $item) {
            if ($item->isFolder()) {
                $this->folders[$item->key] = $item;
            }
        }

        $this->records = GoogleDriveItem::where('connection_id', $connection->id)
            ->get()
            ->keyBy('source_key');

        $this->folderIds = [];
        foreach ($this->records as $key => $record) {
            if ($record->kind === GoogleDriveItem::KIND_FOLDER) {
                $this->folderIds[$key] = $record->drive_id;
            }
        }

        // Akar yang sudah tercatat di koneksi (mis. record hilang) dipakai ulang
        // agar tidak membuat folder akar ganda.
        if (! $this->records->has(BackupPlan::ROOT_KEY) && filled($connection->root_folder_id)) {
            $root = new GoogleDriveItem();
            $root->forceFill([
                'connection_id' => $connection->id,
                'source_key' => BackupPlan::ROOT_KEY,
                'kind' => GoogleDriveItem::KIND_FOLDER,
                'drive_id' => $connection->root_folder_id,
                'name' => BackupPlan::ROOT_NAME,
                'parent_id' => null,
                'synced_at' => now(),
            ]);
            if ($this->fullStartedAt !== null) {
                $root->verified_at = now();
            }
            $root->save();
            $this->records->put(BackupPlan::ROOT_KEY, $root);
            $this->folderIds[BackupPlan::ROOT_KEY] = $root->drive_id;
        }

        $total = count($this->plan);
        $index = 0;
        $rewinds = 0;
        $this->rewindTo = null;

        while ($index < $total) {
            if ((microtime(true) - $started) >= $budgetSeconds) {
                $result['remaining'] = true;
                break;
            }

            $this->position = $index;
            $this->rewindTo = null;

            try {
                $this->syncItem($this->plan[$index], $full, $result);
            } catch (GoogleDriveRevokedException $e) {
                throw $e;
            } catch (GoogleDriveBudgetExceededException $e) {
                $result['remaining'] = true;
                break;
            } catch (GoogleDriveException $e) {
                if ($e->isTransient()) {
                    $this->errors[] = $e->getMessage();
                    $result['transient'] = true;
                    $result['retry_after'] = $e->retryAfter();
                    $result['remaining'] = true;
                    break;
                }

                throw $e;
            }

            if ($this->rewindTo !== null && $rewinds < 20) {
                // Folder induk dibuat ulang -> ulang dari anak pertamanya agar
                // semua turunan (termasuk yang sudah diproses) ikut dibuat ulang.
                $rewinds++;
                $index = min($this->rewindTo + 1, $index);
                $this->rewindTo = null;

                continue;
            }

            $this->rewindTo = null;
            $index++;
        }

        $result['created'] += $this->recreatedFolders;

        $rootId = $this->folderIds[BackupPlan::ROOT_KEY] ?? null;
        if (is_string($rootId) && $rootId !== '' && $connection->root_folder_id !== $rootId) {
            $connection->root_folder_id = $rootId;
        }

        if ($result['remaining'] === false && $this->errors === []) {
            $connection->last_synced_at = now();
            $connection->last_error = null;

            if ($full) {
                $connection->full_sync_started_at = null;
            }
        } elseif ($this->errors !== []) {
            $connection->last_error = Str::limit($this->errors[0], 250);
        }

        $connection->save();

        return $result;
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function syncItem(BackupItem $item, bool $full, array &$result): void
    {
        $key = $item->key;

        // Anak dari folder yang baru dibuat ulang harus dibuat ulang juga.
        if ($item->parentKey !== null && isset($this->recreate[$item->parentKey])) {
            $this->recreate[$key] = true;
        }

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $record = $this->records->get($key);

            try {
                if ($full && $record !== null && ! isset($this->recreate[$key])) {
                    if (! $this->alreadyVerified($record)) {
                        if (! $this->client->exists($record->drive_id)) {
                            $this->dropRecord($key);
                            $this->recreate[$key] = true;
                            $record = null;
                        } else {
                            $record->verified_at = now();
                            $record->save();
                        }
                    }
                }

                if ($record !== null && isset($this->recreate[$key])) {
                    $this->dropRecord($key);
                    $record = null;
                }

                if ($record === null) {
                    if ($item->isFolder()) {
                        $this->createFolder($item, $result);
                    } else {
                        $this->uploadFile($item, $result);
                    }

                    return;
                }

                if ($item->isFolder()) {
                    $this->syncFolderMetadata($item, $record, $result);
                } else {
                    $this->syncFile($item, $record, $result);
                }

                return;
            } catch (GoogleDriveRevokedException $e) {
                throw $e;
            } catch (GoogleDriveBudgetExceededException $e) {
                throw $e;
            } catch (GoogleDriveException $e) {
                if ($e->isTransient()) {
                    throw $e;
                }

                if (! $e->isNotFound() || $attempt >= self::MAX_ATTEMPTS) {
                    $this->errors[] = Str::limit($e->getMessage(), 250);

                    return;
                }

                if ($this->records->get($key) !== null) {
                    // Item yang sudah tercatat hilang dari Drive -> buat ulang
                    // item ini lalu coba lagi operasinya.
                    $this->dropRecord($key);
                    $this->recreate[$key] = true;

                    continue;
                }

                // Item belum tercatat -> folder induknya yang hilang. Buat ulang
                // folder induk; loop utama mengulang dari anak pertamanya.
                if ($this->recreateParentOf($item)) {
                    return;
                }

                $this->errors[] = Str::limit($e->getMessage(), 250);

                return;
            } catch (\Throwable $e) {
                $message = $e->getMessage();
                if (! is_string($message) || $message === '') {
                    $message = get_class($e);
                }

                $this->errors[] = Str::limit('Gagal memproses "'.$item->name.'": '.$message, 250);

                return;
            }
        }
    }

    private function alreadyVerified(GoogleDriveItem $record): bool
    {
        if ($this->fullStartedAt === null) {
            return false;
        }

        $verifiedAt = $record->getAttribute('verified_at');
        if ($verifiedAt === null || $verifiedAt === '') {
            return false;
        }

        return Carbon::parse($verifiedAt)->greaterThanOrEqualTo($this->fullStartedAt);
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function createFolder(BackupItem $item, array &$result): void
    {
        $parentId = $this->parentIdFor($item);

        if ($item->parentKey !== null && $parentId === null) {
            throw new GoogleDriveException('Folder induk untuk "'.$item->name.'" belum tersedia di Google Drive.');
        }

        $logbookKey = self::logbookKey($this->connection->id, $item->key);
        $adopted = $this->client->findByLogbookKey($logbookKey);

        if ($adopted !== null) {
            $this->saveRecord($item, $adopted, GoogleDriveItem::KIND_FOLDER, $parentId);
            $this->folderIds[$item->key] = $adopted;
            $result['skipped']++;

            return;
        }

        $driveId = $this->client->createFolder($item->name, $parentId, ['logbook_key' => $logbookKey]);

        $this->saveRecord($item, $driveId, GoogleDriveItem::KIND_FOLDER, $parentId);
        $this->folderIds[$item->key] = $driveId;

        $result['created']++;
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function uploadFile(BackupItem $item, array &$result): void
    {
        $parentId = $this->parentIdFor($item);

        if ($parentId === null) {
            throw new GoogleDriveException('Folder induk untuk "'.$item->name.'" belum tersedia di Google Drive.');
        }

        $logbookKey = self::logbookKey($this->connection->id, $item->key);
        $adopted = $this->client->findByLogbookKey($logbookKey);

        if ($adopted !== null) {
            // Sudah pernah dibuat di Drive (mis. proses mati sebelum record
            // tersimpan): adopsi ID dan tandai version dari rencana.
            $this->saveRecord($item, $adopted, GoogleDriveItem::KIND_FILE, $parentId);
            $result['skipped']++;

            return;
        }

        $driveId = $this->client->upload(
            $item->name,
            $parentId,
            (string) $item->disk,
            (string) $item->path,
            (string) ($item->mime ?: 'application/octet-stream'),
            ['logbook_key' => $logbookKey],
        );

        $this->saveRecord($item, $driveId, GoogleDriveItem::KIND_FILE, $parentId);

        $result['uploaded']++;
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function syncFolderMetadata(BackupItem $item, GoogleDriveItem $record, array &$result): void
    {
        $changed = false;

        if ($record->name !== null && $record->name !== $item->name) {
            $this->client->rename($record->drive_id, $item->name);
            $result['renamed']++;
            $changed = true;
        }
        $record->name = $item->name;

        $parentId = $this->parentIdFor($item);

        if ($record->parent_id === null) {
            $record->parent_id = $parentId;
        } elseif ($item->parentKey !== null && $parentId !== null && $record->parent_id !== $parentId) {
            $this->client->move($record->drive_id, $parentId, $record->parent_id);
            $record->parent_id = $parentId;
            $result['moved']++;
            $changed = true;
        }

        if (! $changed) {
            $result['skipped']++;
        }

        $record->synced_at = now();
        $record->save();
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function syncFile(BackupItem $item, GoogleDriveItem $record, array &$result): void
    {
        $changed = false;

        if ($record->name !== null && $record->name !== $item->name) {
            $this->client->rename($record->drive_id, $item->name);
            $result['renamed']++;
            $changed = true;
        }
        $record->name = $item->name;

        $parentId = $this->parentIdFor($item);

        if ($record->parent_id === null) {
            $record->parent_id = $parentId;
        } elseif ($parentId !== null && $record->parent_id !== $parentId) {
            $this->client->move($record->drive_id, $parentId, $record->parent_id);
            $record->parent_id = $parentId;
            $result['moved']++;
            $changed = true;
        }

        if ($record->version === null) {
            $record->version = $item->version;
        } elseif ($record->version !== $item->version) {
            $this->client->updateContent(
                $record->drive_id,
                (string) $item->disk,
                (string) $item->path,
                (string) ($item->mime ?: 'application/octet-stream'),
            );
            $record->version = $item->version;
            $result['updated']++;
            $changed = true;
        }

        if (! $changed) {
            $result['skipped']++;
        }

        $record->synced_at = now();
        $record->save();
    }

    private function parentIdFor(BackupItem $item): ?string
    {
        if ($item->parentKey === null) {
            return null;
        }

        return $this->folderIds[$item->parentKey] ?? null;
    }

    private function saveRecord(BackupItem $item, string $driveId, string $kind, ?string $parentId): void
    {
        $record = $this->records->get($item->key);

        if ($record === null) {
            $record = new GoogleDriveItem();
            $record->forceFill([
                'connection_id' => $this->connection->id,
                'source_key' => $item->key,
            ]);
        }

        // Kolom `name`/`parent_id` ditambahkan lewat migrasi G2; forceFill agar
        // model GoogleDriveItem (di luar scope G2) tidak perlu diubah.
        $attributes = [
            'kind' => $kind,
            'drive_id' => $driveId,
            'version' => $item->version,
            'name' => $item->name,
            'parent_id' => $parentId,
            'synced_at' => now(),
        ];

        if ($this->fullStartedAt !== null) {
            $attributes['verified_at'] = now();
        }

        $record->forceFill($attributes);
        $record->save();

        $this->records->put($item->key, $record);
    }

    private function dropRecord(string $key): void
    {
        $record = $this->records->get($key);

        if ($record !== null) {
            $record->delete();
            $this->records->forget($key);
        }

        unset($this->folderIds[$key]);
    }

    /**
     * Kunci idempoten unggah: sha1(connection_id|source_key).
     */
    public static function logbookKey(int $connectionId, string $sourceKey): string
    {
        return sha1($connectionId.'|'.$sourceKey);
    }

    /**
     * Tangani 404 ketika item belum tercatat: folder induknya yang hilang.
     */
    private function recreateParentOf(BackupItem $item): bool
    {
        if ($item->parentKey === null || ! isset($this->folders[$item->parentKey])) {
            return false;
        }

        return $this->recreateFolder($item->parentKey);
    }

    /**
     * Buat ulang folder (beserta leluhurnya bila perlu) dan tandai turunannya
     * agar ikut dibuat ulang. Bila folder berada sebelum item yang sedang
     * diproses, loop utama diminta mengulang dari anak pertama folder ini.
     */
    private function recreateFolder(string $key, int $depth = 0): bool
    {
        $folder = $this->folders[$key] ?? null;

        if ($folder === null || $depth > 5) {
            return false;
        }

        $parentId = null;

        if ($folder->parentKey !== null) {
            $parentId = $this->folderIds[$folder->parentKey] ?? null;

            if ($parentId === null) {
                if (! $this->recreateFolder($folder->parentKey, $depth + 1)) {
                    return false;
                }
                $parentId = $this->folderIds[$folder->parentKey] ?? null;
            }

            if ($parentId === null) {
                return false;
            }
        }

        $this->dropRecord($key);
        $this->recreate[$key] = true;

        try {
            $driveId = $this->client->createFolder($folder->name, $parentId, [
                'logbook_key' => self::logbookKey($this->connection->id, $key),
            ]);
        } catch (GoogleDriveRevokedException $e) {
            throw $e;
        } catch (GoogleDriveException $e) {
            return false;
        }

        $this->saveRecord($folder, $driveId, GoogleDriveItem::KIND_FOLDER, $parentId);
        $this->folderIds[$key] = $driveId;
        $this->recreatedFolders++;

        if (isset($this->planIndex[$key]) && $this->position > $this->planIndex[$key]) {
            $this->rewindTo = $this->rewindTo === null
                ? $this->planIndex[$key]
                : min($this->rewindTo, $this->planIndex[$key]);
        }

        return true;
    }
}
