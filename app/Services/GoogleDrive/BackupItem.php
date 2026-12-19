<?php

namespace App\Services\GoogleDrive;

/**
 * Satu item dalam rencana backup (folder atau berkas) hasil BackupPlan::for().
 *
 * - key       : identitas stabil berbasis ID (mis. `ta:12:ws:bab:<sha1>`),
 *               dipakai sebagai `source_key` di google_drive_items.
 * - kind      : `folder` atau `file`.
 * - parentKey : key folder induk; null = akar (folder `Logbook – Backup`).
 * - disk/path : lokasi berkas sumber (null untuk folder).
 * - version   : penanda isi untuk deteksi perubahan (folder: null).
 */
class BackupItem
{
    public const KIND_FOLDER = 'folder';

    public const KIND_FILE = 'file';

    public function __construct(
        public readonly string $key,
        public readonly string $kind,
        public readonly ?string $parentKey,
        public readonly string $name,
        public readonly ?string $disk = null,
        public readonly ?string $path = null,
        public readonly ?string $mime = null,
        public readonly ?string $version = null,
    ) {
    }

    public function isFolder(): bool
    {
        return $this->kind === self::KIND_FOLDER;
    }

    public function isFile(): bool
    {
        return $this->kind === self::KIND_FILE;
    }
}
