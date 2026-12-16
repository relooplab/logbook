<?php

namespace App\Console\Commands;

use App\Services\FinalizationReminderService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class FinalizationRemind extends Command
{
    protected $signature = 'finalization:remind';

    protected $description = 'Kirim pengingat otomatis finalisasi untuk berkas submitted >=72 jam.';

    public function handle(FinalizationReminderService $reminders): int
    {
        $result = $reminders->remindDue();

        $this->info("Pengingat finalisasi dikirim: {$result['programs']} program, {$result['notifications']} notifikasi.");

        if (($result['failed'] ?? 0) > 0) {
            $this->warn("Pengingat finalisasi gagal: {$result['failed']} dari {$result['attempted']} pengiriman.");
            Log::warning('Command finalization:remind selesai dengan kegagalan pengiriman.', [
                'programs' => $result['programs'],
                'notifications' => $result['notifications'],
                'attempted' => $result['attempted'] ?? 0,
                'failed' => $result['failed'] ?? 0,
            ]);
        }

        return self::SUCCESS;
    }
}
