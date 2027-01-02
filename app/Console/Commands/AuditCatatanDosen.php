<?php

namespace App\Console\Commands;

use App\Models\PdfComment;
use App\Policies\LogbookEntryPolicy;
use Illuminate\Console\Command;

/**
 * Daftar catatan PDF yang ditulis dosen di luar peserta entri. Hanya membaca;
 * tidak mengubah apa pun.
 */
class AuditCatatanDosen extends Command
{
    protected $signature = 'logbook:audit-catatan-dosen';

    protected $description = 'Daftar catatan PDF dari dosen yang bukan pembimbing, penguji, atau penerima entri (hanya membaca)';

    public function handle(LogbookEntryPolicy $policy): int
    {
        $rows = [];
        PdfComment::query()
            ->with(['user', 'entry.mahasiswaTa.mahasiswa'])
            ->chunkById(200, function ($comments) use (&$rows, $policy) {
                foreach ($comments as $comment) {
                    if (! $comment->entry || ! $comment->user?->isDosen() || $policy->assignedDosen($comment->user, $comment->entry)) {
                        continue;
                    }
                    $rows[] = [
                        $comment->id,
                        $comment->logbook_entry_id,
                        $comment->user->name,
                        $comment->entry->mahasiswaTa?->mahasiswa?->name,
                        $comment->created_at?->format('Y-m-d H:i'),
                        $comment->published_at ? 'ya' : 'tidak',
                    ];
                }
            });

        if ($rows === []) {
            $this->info('Tidak ada catatan dari dosen di luar peserta entri.');

            return self::SUCCESS;
        }

        $this->table(['Catatan', 'Entri', 'Dosen', 'Mahasiswa', 'Dibuat', 'Terlihat mahasiswa'], $rows);
        $this->warn(count($rows).' catatan. Periksa satu per satu: dosen yang penugasannya sudah diganti juga muncul di sini.');

        return self::SUCCESS;
    }
}
