<?php

namespace App\Observers;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use Illuminate\Support\Facades\Cache;

class LogbookEntryObserver
{
    /**
     * Invalidate cache regularity saat entry dibuat/diubah/dihapus,
     * agar ritme bimbingan (dashboard mahasiswa & dosen) selalu segar.
     */
    private function forgetCache(LogbookEntry $entry): void
    {
        if ($taId = $entry->mahasiswa_ta_id) {
            Cache::forget(MahasiswaTa::regularityCacheKey($taId));
        }
    }

    public function created(LogbookEntry $entry): void
    {
        $this->forgetCache($entry);
    }

    public function updated(LogbookEntry $entry): void
    {
        $this->forgetCache($entry);
    }

    public function deleted(LogbookEntry $entry): void
    {
        $this->forgetCache($entry);
    }
}
