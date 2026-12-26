<?php

namespace Tests\Unit;

use App\Support\Logbook\ReviewSummaryPresenter;
use PHPUnit\Framework\TestCase;

class ReviewSummaryPresenterTest extends TestCase
{
    public function test_logbook_progres_menampilkan_jumlah_catatan_bukan_persen(): void
    {
        $text = ReviewSummaryPresenter::text(['mode' => 'logbook', 'notes_count' => 3], null, false);
        $this->assertSame('3 catatan', $text);
        $this->assertStringNotContainsString('%', $text);
        $this->assertStringNotContainsString('diperbaiki', $text);
        $this->assertSame(0, ReviewSummaryPresenter::progressPercent(['mode' => 'logbook', 'notes_count' => 3]));
    }

    public function test_revisi_terstruktur_memisahkan_klaim_dan_verifikasi(): void
    {
        $summary = [
            'mode' => 'revision',
            'required' => 2,
            'answered' => 2,
            'claims_sudah' => 1,
            'claims_sebagian' => 1,
            'claims_belum' => 0,
            'verified_accepted' => 1,
        ];
        $review = ['accepted' => 1];

        $student = ReviewSummaryPresenter::text($summary, null, false);
        $this->assertSame('2 dari 2 ditanggapi · 1 Sudah · 1 Sebagian · 0 Belum', $student);
        $this->assertStringNotContainsString('diterima dosen', $student);

        $dosen = ReviewSummaryPresenter::text($summary, $review, true);
        $this->assertSame('2 dari 2 ditanggapi · 1 Sudah · 1 Sebagian · 0 Belum · 1 diterima dosen', $dosen);
        $this->assertSame(100, ReviewSummaryPresenter::progressPercent($summary));
    }

    public function test_revisi_belum_ditanggapi_tidak_menyebut_lengkap(): void
    {
        $summary = [
            'mode' => 'revision',
            'required' => 2,
            'answered' => 1,
            'claims' => ['Sudah' => 1, 'Sebagian' => 0, 'Belum' => 0],
        ];
        $text = ReviewSummaryPresenter::text($summary, ['accepted' => 0], true);
        $this->assertSame('1 dari 2 ditanggapi · 1 Sudah · 0 Sebagian · 0 Belum · 0 diterima dosen', $text);
        $this->assertSame(50, ReviewSummaryPresenter::progressPercent($summary));
    }

    public function test_revisi_tanpa_klaim_status_menghilangkan_sufiks_klaim(): void
    {
        $summary = [
            'mode' => 'revision',
            'required' => 2,
            'answered' => 2,
            'claims' => ['Sudah' => 0, 'Sebagian' => 0, 'Belum' => 0],
            'claims_sudah' => 0,
            'claims_sebagian' => 0,
            'claims_belum' => 0,
            'verified_accepted' => 1,
        ];
        $this->assertSame('2 dari 2 ditanggapi', ReviewSummaryPresenter::text($summary, null, false));
        $this->assertSame('2 dari 2 ditanggapi · 1 diterima dosen', ReviewSummaryPresenter::text($summary, ['accepted' => 1], true));
    }

    public function test_revisi_tanpa_permintaan_wajib_menampilkan_jumlah_tanggapan(): void
    {
        $summary = [
            'mode' => 'revision',
            'required' => 0,
            'answered' => 0,
            'notes_count' => 3,
            'claims_sudah' => 0,
            'claims_sebagian' => 0,
            'claims_belum' => 0,
            'verified_accepted' => 0,
        ];
        $this->assertSame('3 tanggapan', ReviewSummaryPresenter::text($summary, null, false));
        $this->assertSame('3 tanggapan · 0 diterima dosen', ReviewSummaryPresenter::text($summary, ['accepted' => 0], true));
        $this->assertSame(0, ReviewSummaryPresenter::progressPercent($summary));
    }

    public function test_permintaan_lama_0_dan_1_tanpa_klaim(): void
    {
        $base = ['mode' => 'revision', 'required' => 1, 'legacy_request' => true, 'claims_sudah' => 0, 'claims_sebagian' => 0, 'claims_belum' => 0];
        $this->assertSame('0 dari 1 ditanggapi', ReviewSummaryPresenter::text($base + ['answered' => 0], null, false));
        $this->assertSame('1 dari 1 ditanggapi', ReviewSummaryPresenter::text($base + ['answered' => 1], null, false));
        $this->assertSame(100, ReviewSummaryPresenter::progressPercent($base + ['answered' => 1]));
    }
}
