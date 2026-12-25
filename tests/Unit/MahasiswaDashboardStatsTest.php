<?php

namespace Tests\Unit;

use App\Models\LogbookEntry;
use App\Services\MahasiswaDashboardService;
use Tests\TestCase;

/** Rata-rata tunggu review & respons revisi: selisih harus positif (Carbon 3 bertanda). */
class MahasiswaDashboardStatsTest extends TestCase
{
    private function entry(string $submitted, ?string $reviewed, ?string $feedback = null): LogbookEntry
    {
        return (new LogbookEntry)->forceFill([
            'status' => LogbookEntry::STATUS_SUBMITTED, 'submitted_at' => $submitted,
            'reviewed_at' => $reviewed, 'feedback_dosen' => $feedback,
        ]);
    }

    private function stats(LogbookEntry ...$entries): array
    {
        return app(MahasiswaDashboardService::class)->buildStats(null, collect($entries));
    }

    public function test_rata_rata_tunggu_review_positif(): void
    {
        $stats = $this->stats(
            $this->entry('2026-12-01 09:00:00', '2026-12-03 09:00:00'),
            $this->entry('2026-12-01 09:00:00', '2026-12-05 09:00:00'),
            $this->entry('2026-12-06 09:00:00', null),
        );
        $this->assertSame(3, $stats['avgWait']);
        $this->assertNull($stats['avgResponse']);
    }

    public function test_kirim_ulang_dihitung_sebagai_respons_bukan_tunggu_review(): void
    {
        $ulang = $this->entry('2026-12-10 09:00:00', '2026-12-05 09:00:00', 'Perbaiki metode.');

        $this->assertSame(5, $this->stats($ulang)['avgResponse']);
        $this->assertNull($this->stats($ulang)['avgWait']);
        $this->assertSame(2, $this->stats($ulang, $this->entry('2026-12-01 09:00:00', '2026-12-03 09:00:00'))['avgWait']);
    }
}
