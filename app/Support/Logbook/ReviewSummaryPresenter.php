<?php

namespace App\Support\Logbook;

/**
 * Satu sumber teks ringkasan untuk semua tampilan (detail, Quick Review,
 * ringkasan mini, panel keputusan, fallback dan ekspor). Angka berasal dari
 * proyeksi domain ReviewRoundService; tampilan tidak menghitung ulang.
 */
class ReviewSummaryPresenter
{
    public static function isRevision(array $summary): bool
    {
        return ($summary['mode'] ?? 'logbook') === 'revision';
    }

    public static function text(array $summary, ?array $review = null, bool $isReviewer = false): string
    {
        if (! self::isRevision($summary)) {
            return (int) ($summary['notes_count'] ?? 0).' catatan';
        }

        $required = (int) ($summary['required'] ?? 0);
        $answered = (int) ($summary['answered'] ?? 0);
        $notesCount = (int) ($summary['notes_count'] ?? 0);

        if ($required <= 0) {
            $text = "{$notesCount} tanggapan";
        } else {
            $claims = is_array($summary['claims'] ?? null) ? $summary['claims'] : [];
            $sudah = (int) ($summary['claims_sudah'] ?? ($claims['Sudah'] ?? 0));
            $sebagian = (int) ($summary['claims_sebagian'] ?? ($claims['Sebagian'] ?? 0));
            $belum = (int) ($summary['claims_belum'] ?? ($claims['Belum'] ?? 0));

            $text = "{$answered} dari {$required} ditanggapi";
            if ($sudah + $sebagian + $belum > 0) {
                $text .= " · {$sudah} Sudah · {$sebagian} Sebagian · {$belum} Belum";
            }
        }

        if ($isReviewer) {
            $accepted = (int) ($review['accepted'] ?? ($summary['verified_accepted'] ?? 0));
            $text .= " · {$accepted} diterima dosen";
        }

        return $text;
    }

    public static function progressPercent(array $summary): int
    {
        if (! self::isRevision($summary)) {
            return 0;
        }
        $required = max(0, (int) ($summary['required'] ?? 0));
        if ($required === 0) {
            return 0;
        }

        return (int) round(max(0, (int) ($summary['answered'] ?? 0)) / $required * 100);
    }
}
