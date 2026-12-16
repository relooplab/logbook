<?php

namespace App\Console\Commands;

use App\Services\FinalizationReminderService;
use Illuminate\Console\Command;

class FinalizationRemind extends Command
{
    protected $signature = 'finalization:remind';

    protected $description = 'Kirim pengingat otomatis finalisasi untuk berkas submitted >=72 jam.';

    public function handle(FinalizationReminderService $reminders): int
    {
        $result = $reminders->remindDue();

        $this->info("Pengingat finalisasi dikirim: {$result['programs']} program, {$result['notifications']} notifikasi.");

        return self::SUCCESS;
    }
}
