<?php

namespace App\Observers;

use App\Jobs\SyncGoogleDrive;
use App\Models\MahasiswaTa;
use App\Models\Scopes\InstitutionScope;
use App\Models\ThesisFinalization;

/**
 * Pemicu sinkronisasi Google Drive saat item finalisasi berubah menjadi
 * approved, atau berkas item approved diganti (path berubah).
 * Job diantrekan untuk semua dosen terkait program (pembimbing + penguji).
 */
class ThesisFinalizationDriveObserver
{
    public function updated(ThesisFinalization $finalization): void
    {
        if (! $this->affectsBackup($finalization)) {
            return;
        }

        $program = MahasiswaTa::withoutGlobalScope(InstitutionScope::class)
            ->find($finalization->mahasiswa_ta_id);

        if ($program === null) {
            return;
        }

        SyncGoogleDrive::dispatchForUsers($program->allDosenIds());
    }

    private function affectsBackup(ThesisFinalization $finalization): bool
    {
        foreach (ThesisFinalization::FILE_ITEMS as $item) {
            $statusKey = $item.'_status';
            $pathKey = $item.'_path';

            if ($finalization->wasChanged($statusKey)
                && $finalization->{$statusKey} === ThesisFinalization::STATUS_APPROVED) {
                return true;
            }

            if ($finalization->wasChanged($pathKey)
                && $finalization->{$statusKey} === ThesisFinalization::STATUS_APPROVED) {
                return true;
            }
        }

        return false;
    }
}
