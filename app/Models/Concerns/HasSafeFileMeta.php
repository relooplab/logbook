<?php

namespace App\Models\Concerns;

use App\Support\UploadedFileSafety;

/**
 * Metadata keamanan berkas unggahan (Workspace & Workspace institusi).
 * Model pemakai wajib memiliki kolom `original_name` dan `mime_type`.
 */
trait HasSafeFileMeta
{
    /** Ekstensi dari nama asli (huruf kecil, tanpa titik). */
    public function extension(): string
    {
        return UploadedFileSafety::extension($this->original_name);
    }

    /** True bila berkas dapat menjalankan program/skrip/makro/halaman web. */
    public function isRisky(): bool
    {
        return UploadedFileSafety::isRisky($this->original_name);
    }

    public function riskWarning(): string
    {
        return UploadedFileSafety::riskWarning($this->original_name);
    }

    /** 'pdf' | 'image' | 'text' | null — dari metadata; isi diverifikasi saat disajikan. */
    public function previewKind(): ?string
    {
        return UploadedFileSafety::previewKindFor($this->original_name, $this->mime_type);
    }

    public function canPreview(): bool
    {
        return $this->previewKind() !== null;
    }

    /** True bila berkas tercatat sebagai PDF (nama atau MIME). */
    public function isPdf(): bool
    {
        return $this->previewKind() === 'pdf';
    }
}
