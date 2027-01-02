<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Salinan satu versi berkas materi yang dibuka untuk dianotasi. Catatan
 * menempel pada versi ini, jadi tetap tepat posisinya walau mahasiswa
 * mengganti materi.
 */
class SeminarAnnotationFile extends Model
{
    protected $fillable = [
        'seminar_submission_id',
        'sha256',
        'path',
        'original_name',
        'size',
    ];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(SeminarSubmission::class, 'seminar_submission_id');
    }

    public function annotations(): HasMany
    {
        return $this->hasMany(SeminarAnnotation::class);
    }
}
