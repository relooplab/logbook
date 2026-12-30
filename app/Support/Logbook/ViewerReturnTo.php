<?php

namespace App\Support\Logbook;

use Illuminate\Http\Request;

/**
 * Konteks "kembali ke halaman asal" untuk viewer PDF.
 *
 * Halaman non-detail (wizard create-revisi/create, edit entri) mengirim
 * return_to berisi path+query relatif halaman asal. Nilai hanya diterima bila
 * path ada di allowlist internal dan query-nya lolos filter; URL eksternal
 * diabaikan agar tidak menjadi open redirect.
 */
class ViewerReturnTo
{
    /** @var array<string, list<string>> */
    private const ALLOWED = [
        '/logbook/create-revisi' => ['draft_id', 'parent_entry_id', 'program', 'step', 'autopull'],
        '/logbook/create' => ['draft_id', 'parent_entry_id', 'program', 'step', 'autopull'],
    ];

    /** @var array<string, string> */
    private const LABELS = [
        '/logbook/create-revisi' => 'Kembali ke Kirim Perbaikan',
        '/logbook/create' => 'Kembali ke Tambah Logbook',
        'edit' => 'Kembali ke Edit Entri',
    ];

    /**
     * @return array{url: string, label: string}|null
     */
    public static function resolve(Request $request): ?array
    {
        $raw = $request->query('return_to');
        if (! is_string($raw) || $raw === '' || strlen($raw) > 2048) {
            return null;
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $raw) === 1) {
            return null;
        }

        $parts = parse_url($raw);
        if ($parts === false || isset($parts['scheme']) || isset($parts['host'])) {
            return null;
        }

        $path = rtrim((string) ($parts['path'] ?? ''), '/') ?: '/';
        if ($path === '' || ! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return null;
        }

        $isEdit = preg_match('#^/logbook/\d+/edit$#', $path) === 1;
        if (! $isEdit && ! array_key_exists($path, self::ALLOWED)) {
            return null;
        }

        $allowedKeys = $isEdit ? [] : self::ALLOWED[$path];
        $query = [];
        if (isset($parts['query'])) {
            parse_str($parts['query'], $query);
        }

        $filtered = [];
        foreach ($allowedKeys as $key) {
            if (! array_key_exists($key, $query)) {
                continue;
            }
            $value = $query[$key];
            if (! is_scalar($value)) {
                return null;
            }
            $value = (string) $value;
            if ($value === '' || strlen($value) > 200 || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
                return null;
            }
            if (in_array($key, ['draft_id', 'parent_entry_id'], true) && ! ctype_digit($value)) {
                return null;
            }
            if ($key === 'step' && ! in_array($value, ['1', '2', '3', '4'], true)) {
                return null;
            }
            if ($key === 'autopull' && ! in_array($value, ['0', '1'], true)) {
                return null;
            }
            $filtered[$key] = $value;
        }

        $url = url($path).($filtered ? '?'.http_build_query($filtered) : '');

        return [
            'url' => $url,
            'label' => $isEdit ? self::LABELS['edit'] : self::LABELS[$path],
        ];
    }

    /**
     * URL path+query halaman saat ini untuk dipakai di link viewer.
     */
    public static function originPath(Request $request): string
    {
        $path = '/'.ltrim($request->path(), '/');
        $query = $request->getQueryString();

        return $query ? $path.'?'.$query : $path;
    }
}
