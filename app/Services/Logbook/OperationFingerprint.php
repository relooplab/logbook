<?php

namespace App\Services\Logbook;

/**
 * Identitas operasi idempoten yang deterministik untuk `operation_id`.
 * Kunci tidak pernah menyimpan isi mentah: unggahan diwakili SHA-256 byte.
 */
class OperationFingerprint
{
    public const ACTION_LOGBOOK_CREATE = 'logbook.create';

    public const ACTION_LOGBOOK_DRAFT_CREATE = 'logbook.draft.create';

    public const ACTION_LOGBOOK_UPDATE = 'logbook.draft.update';

    public const ACTION_REVISI_CREATE = 'revisi.create';

    public const ACTION_REVISI_DRAFT_CREATE = 'revisi.draft.create';

    public const ACTION_REVISI_UPDATE = 'revisi.draft.update';

    public const ACTION_ANNOTATION_CREATE = 'annotation.create';

    public const ACTION_LOGBOOK_SUBMIT = 'logbook.submit';

    public const ACTION_FEEDBACK_DRAFT_APPEND = 'feedback.draft.append';

    public static function hash(array $parts): string
    {
        return hash('sha256', (string) json_encode(
            self::canonical($parts),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
        ));
    }

    public static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            if (is_float($value)) {
                return round($value, 9);
            }
            if (is_int($value) || is_bool($value) || $value === null) {
                return $value;
            }

            return (string) $value;
        }

        if (array_is_list($value)) {
            return array_map([self::class, 'canonical'], $value);
        }

        $out = [];
        ksort($value, SORT_STRING);
        foreach ($value as $key => $item) {
            $out[$key] = self::canonical($item);
        }

        return $out;
    }

    /** SHA-256 isi file upload (bukan nama/ukuran). */
    public static function fileHash($file): ?string
    {
        if (! $file || ! method_exists($file, 'getRealPath')) {
            return null;
        }
        $path = $file->getRealPath();

        return ($path && is_file($path)) ? hash_file('sha256', $path) : null;
    }

    /** Baris kartu yang dikirim klien, tanpa field turunan yang tidak semantik. */
    public static function rows(mixed $rows): array
    {
        if (! is_array($rows)) {
            return [];
        }

        return array_values(array_map(function ($row) {
            if (! is_array($row)) {
                return $row;
            }
            unset($row['resolve_conflict']);

            return $row;
        }, $rows));
    }
}
