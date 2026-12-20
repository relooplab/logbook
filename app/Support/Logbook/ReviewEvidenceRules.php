<?php

namespace App\Support\Logbook;

use App\Models\LogbookEntry;

/**
 * Satu sumber aturan validasi input bukti/kartu mahasiswa untuk semua jalur
 * simpan draf, update, kirim, dan anotasi.
 */
class ReviewEvidenceRules
{
    public static function rowRules(string $prefix = 'riwayat_perbaikan'): array
    {
        return [
            $prefix => ['nullable', 'array'],
            $prefix.'.*.row_id' => ['nullable', 'string', 'max:64'],
            $prefix.'.*.halaman' => ['nullable', 'string', 'max:255'],
            $prefix.'.*.komentar_dosen' => ['nullable', 'string', 'max:1000'],
            $prefix.'.*.komentar_comment_id' => ['nullable', 'integer', 'min:1'],
            $prefix.'.*.anotasi_comment_id' => ['nullable', 'integer', 'min:1'],
            $prefix.'.*.perbaikan' => ['nullable', 'string', 'max:2000'],
            $prefix.'.*.status' => ['nullable', 'in:'.implode(',', LogbookEntry::PERBAIKAN_STATUSES)],
            $prefix.'.*.kategori' => ['nullable', 'in:'.implode(',', \App\Services\Logbook\LogbookEvidenceService::KATEGORI)],
            $prefix.'.*.resolve_conflict' => ['nullable', 'in:card,annotation'],
            $prefix.'.*.point_id' => ['nullable', 'integer', 'min:1'],
            $prefix.'.*.review_request_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public static function versionRules(): array
    {
        return [
            'content_version' => ['sometimes', 'integer', 'min:1'],
            'file_version' => ['sometimes', 'integer', 'min:1'],
            'operation_id' => ['nullable', 'string', 'max:100', 'not_in:0'],
            'review_token' => ['nullable', 'string', 'max:100'],
        ];
    }

    public static function annotationRules(): array
    {
        return array_merge([
            'file_type' => ['required', 'in:'.implode(',', \App\Models\PdfComment::FILE_TYPES)],
            'payload' => ['sometimes', 'array'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'page_number' => ['nullable', 'integer', 'min:1'],
            'pos_x' => ['nullable', 'numeric', 'between:0,1'],
            'pos_y' => ['nullable', 'numeric', 'between:0,1'],
            'x2' => ['nullable', 'numeric', 'between:0,1'],
            'y2' => ['nullable', 'numeric', 'between:0,1'],
            'kategori' => ['nullable', 'in:'.implode(',', \App\Services\Logbook\LogbookEvidenceService::KATEGORI)],
            'row_id' => ['nullable', 'string', 'max:64'],
        ], self::versionRules());
    }
}
