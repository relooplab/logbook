<?php

namespace App\Services\Logbook;

use App\Models\LogbookEntry;
use App\Models\PdfComment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya aturan bukti/kartu mahasiswa untuk pengiriman logbook dan revisi.
 *
 * Kontrak data baris (riwayat_perbaikan[*]) yang dipakai server dan UI:
 *  - row_id              : UUID stabil milik kartu lintas edit/reorder/simpan.
 *  - anotasi_comment_id  : ID PdfComment mahasiswa (bukti) pada versi berkas aktif.
 *  - komentar_comment_id : ID PdfComment dosen sumber (opsional, hanya jika sah).
 *  - perbaikan           : satu teks mahasiswa (alasan/tanggapan), sinkron ke
 *                          PdfComment.comment + payload.body[0].value.
 *  - status              : null untuk logbook baru; Sudah/Sebagian/Belum untuk
 *                          revisi saat kirim (Draf hanya draf).
 *  - kategori            : null atau Progres/Pertanyaan/Kendala.
 *  - halaman             : diturunkan server dari PdfComment.page_number.
 */
class LogbookEvidenceService
{
    public const KATEGORI = ['Progres', 'Pertanyaan', 'Kendala'];

    public const SUBMIT_STATUSES = [
        LogbookEntry::PERBAIKAN_SUDAH,
        LogbookEntry::PERBAIKAN_SEBAGIAN,
        LogbookEntry::PERBAIKAN_BELUM,
    ];

    /** @var array<int, callable> */
    protected array $requirementHooks = [];

    /**
     * Titik sambung G1b: validasi cakupan point_id/request_id ditambahkan
     * lewat hook ini tanpa menduplikasi validasi dasar. Hook menerima
     * (LogbookEntry $entry, array $rows, array $context).
     */
    public function registerRequirementHook(callable $hook): void
    {
        $this->requirementHooks[] = $hook;
    }

    public function memberIds(LogbookEntry $entry): array
    {
        $ta = $entry->mahasiswaTa;

        return $ta
            ? $ta->allMembers()->pluck('id')->map(fn ($id) => (int) $id)->values()->all()
            : [];
    }

    public function currentFileVersion(LogbookEntry $entry): int
    {
        return max(1, (int) ($entry->file_version ?? 1));
    }

    private function versionMatches(?int $commentVersion, LogbookEntry $entry): bool
    {
        $current = $this->currentFileVersion($entry);
        if ($commentVersion === null) {
            // Data lama tanpa penanda versi hanya sah untuk berkas awal.
            return $current <= 1;
        }

        return (int) $commentVersion === $current;
    }

    public function isStudentAnnotationValid(PdfComment $comment, LogbookEntry $entry, array $memberIds): bool
    {
        return (int) $comment->logbook_entry_id === (int) $entry->id
            && $comment->file_type === PdfComment::FILE_TYPE_DRAFT
            && in_array((int) $comment->user_id, $memberIds, true)
            && $this->versionMatches($comment->file_version, $entry);
    }

    private function isSourceCommentValid(PdfComment $comment, LogbookEntry $entry): bool
    {
        $author = $comment->user;
        if (! $author || ! $author->isDosen()) {
            return false;
        }

        if ($entry->jenis === LogbookEntry::JENIS_REVISI) {
            // Sumber masukan dosen revisi harus komentar pada entri induk.
            return $entry->parent_entry_id !== null
                && (int) $comment->logbook_entry_id === (int) $entry->parent_entry_id;
        }

        if ((int) $comment->logbook_entry_id !== (int) $entry->id) {
            return false;
        }

        return $this->versionMatches($comment->file_version, $entry);
    }

    /**
     * Siapkan baris dari request. Saat $options['for_submit'] true, semua
     * baris harus sah dan unik; baris invalid tidak pernah dibuang.
     */
    public function prepareRows(LogbookEntry $entry, array $rows, array $options = []): array
    {
        $forSubmit = (bool) ($options['for_submit'] ?? false);
        $oldRows = array_values(array_filter($options['old'] ?? ($entry->riwayat_perbaikan ?? []), 'is_array'));
        $userId = isset($options['user_id']) ? (int) $options['user_id'] : (int) $entry->mahasiswaTa?->user_id;
        $memberIds = $this->memberIds($entry);

        $oldIndex = $this->indexOldRows($oldRows);

        $rows = array_values($rows);
        $prepared = [];
        foreach ($rows as $rawRow) {
            if (! is_array($rawRow)) {
                if ($forSubmit) {
                    $this->fail(LogbookEntry::ANOTASI_REQUIRED_MESSAGE);
                }

                continue;
            }

            $row = $this->onlyKnownKeys($rawRow);

            if (! $forSubmit && $this->isEmptyRow($row)) {
                continue;
            }

            $commentIds = array_values(array_filter([
                isset($row['anotasi_comment_id']) ? (int) $row['anotasi_comment_id'] : null,
                isset($row['komentar_comment_id']) ? (int) $row['komentar_comment_id'] : null,
            ]));
            $comments = $commentIds
                ? PdfComment::with('user')->whereIn('id', $commentIds)->get()->keyBy('id')
                : collect();

            $annotation = null;
            $annotationId = isset($row['anotasi_comment_id']) && (int) $row['anotasi_comment_id'] > 0
                ? (int) $row['anotasi_comment_id'] : null;
            $sourceId = isset($row['komentar_comment_id']) && (int) $row['komentar_comment_id'] > 0
                ? (int) $row['komentar_comment_id'] : null;

            if ($annotationId !== null) {
                $candidate = $comments->get($annotationId);
                if ($candidate && $this->isStudentAnnotationValid($candidate, $entry, $memberIds)) {
                    $annotation = $candidate;
                } else {
                    if ($forSubmit) {
                        $this->fail(LogbookEntry::ANOTASI_REQUIRED_MESSAGE);
                    }
                    $annotationId = null;
                    unset($row['anotasi_comment_id']);
                }
            }

            // Fallback data lama: komentar_comment_id yang menunjuk anotasi
            // mahasiswa sah diperlakukan sebagai bukti, bukan sumber dosen.
            if ($sourceId !== null) {
                $sourceCandidate = $comments->get($sourceId);
                if ($sourceCandidate && ! $sourceCandidate->user?->isDosen()
                    && $this->isStudentAnnotationValid($sourceCandidate, $entry, $memberIds)) {
                    if ($annotation === null) {
                        $annotation = $sourceCandidate;
                        $annotationId = (int) $sourceCandidate->id;
                        $row['anotasi_comment_id'] = $annotationId;
                    }
                    unset($row['komentar_comment_id']);
                    $sourceId = null;
                } elseif ($sourceCandidate && $this->isSourceCommentValid($sourceCandidate, $entry)) {
                    // Sumber masukan dosen yang sah dipertahankan terpisah.
                    $row['komentar_comment_id'] = (int) $sourceCandidate->id;
                } else {
                    if ($forSubmit) {
                        $this->fail(LogbookEntry::ANOTASI_REQUIRED_MESSAGE);
                    }
                    unset($row['komentar_comment_id']);
                    $sourceId = null;
                }
            }

            $old = $this->matchOldRow($oldIndex, $row, $annotationId, $sourceId);

            // Identitas stabil baris.
            $rowId = $row['row_id'] ?? ($old['row_id'] ?? null);
            if (! is_string($rowId) || trim($rowId) === '') {
                $rowId = (string) Str::uuid();
            }
            $row['row_id'] = $rowId;

            // Kategori opsional, hanya tiga nilai.
            if (array_key_exists('kategori', $row)) {
                $kategori = is_string($row['kategori']) ? trim($row['kategori']) : $row['kategori'];
                if ($kategori === null || $kategori === '') {
                    $row['kategori'] = null;
                } elseif (in_array($kategori, self::KATEGORI, true)) {
                    $row['kategori'] = $kategori;
                } else {
                    throw ValidationException::withMessages(['riwayat_perbaikan' => LogbookEntry::KATEGORI_INVALID_MESSAGE]);
                }
            } elseif ($old && array_key_exists('kategori', $old)) {
                $row['kategori'] = $old['kategori'];
            }

            // Teks mahasiswa: satu isi dengan anotasi.
            $hasPerbaikanKey = array_key_exists('perbaikan', $rawRow);
            $incomingText = null;
            if ($hasPerbaikanKey) {
                $rawText = $rawRow['perbaikan'];
                // Key yang dikirim kosong/null adalah edit eksplisit menjadi
                // kosong, bukan izin mengambil ulang teks dari anotasi.
                $incomingText = $rawText === null ? '' : (is_string($rawText) ? $rawText : (string) $rawText);
            }
            $oldText = $old !== null ? (string) ($old['perbaikan'] ?? '') : null;

            if ($annotation) {
                if ($incomingText !== null) {
                    $text = $incomingText;
                    $unchanged = $old !== null && $oldText === $text;
                    if (! $unchanged) {
                        $this->syncAnnotationText($annotation, $text);
                    }
                } elseif ($old !== null) {
                    // Baris lama tidak disentuh: jangan sinkronkan diam-diam
                    // bila teks kartu lama berbeda dari anotasi.
                    $text = $oldText;
                } else {
                    $text = (string) $annotation->comment;
                }
                $row['perbaikan'] = $text;
                $row['anotasi_comment_id'] = (int) $annotation->id;
                $row['halaman'] = 'Hal. '.($annotation->page_number ?: '—');
            } else {
                $text = $incomingText ?? ($oldText ?? '');
                $row['perbaikan'] = $text;
                if (array_key_exists('halaman', $row) && $row['halaman'] !== null) {
                    $row['halaman'] = (string) $row['halaman'];
                } elseif ($old && array_key_exists('halaman', $old)) {
                    $row['halaman'] = $old['halaman'];
                }
            }

            // Pesan dosen asli hanya dari sumber sah; selain itu nilai lama dipertahankan.
            if ($sourceId !== null && isset($row['komentar_comment_id'])) {
                $source = $comments->get((int) $row['komentar_comment_id']);
                $row['komentar_dosen'] = (string) $source->comment;
            } elseif ($old !== null && array_key_exists('komentar_dosen', $old)) {
                $row['komentar_dosen'] = $old['komentar_dosen'];
            } else {
                $row['komentar_dosen'] = '';
            }

            // Status tidak pernah dikarang untuk logbook baru.
            if (array_key_exists('status', $rawRow) && in_array($rawRow['status'], LogbookEntry::PERBAIKAN_STATUSES, true)) {
                $row['status'] = $rawRow['status'];
            } elseif (array_key_exists('status', $rawRow) && $rawRow['status'] === null) {
                unset($row['status']);
            } elseif ($old && array_key_exists('status', $old)) {
                $row['status'] = $old['status'];
            } elseif ($entry->jenis === LogbookEntry::JENIS_REVISI) {
                $row['status'] = LogbookEntry::PERBAIKAN_DRAF;
            } else {
                unset($row['status']);
            }

            // Balasan/ack dosen hanya dari state server, bukan input mahasiswa.
            foreach (['dosen_reply', 'dosen_reply_at', 'dosen_reply_ack', 'dosen_reply_ack_at'] as $key) {
                if ($old && ! empty($old[$key])) {
                    $row[$key] = $old[$key];
                } else {
                    unset($row[$key]);
                }
            }

            // field perlu_anotasi diturunkan, bukan disimpan dari klien
            unset($row['perlu_anotasi']);

            $prepared[] = $row;
        }

        return $this->collapseDuplicates($prepared, $forSubmit);
    }

    private function onlyKnownKeys(array $row): array
    {
        $allowed = [
            'row_id', 'anotasi_comment_id', 'komentar_comment_id', 'halaman',
            'komentar_dosen', 'perbaikan', 'status', 'kategori',
        ];

        return array_intersect_key($row, array_flip($allowed));
    }

    private function isEmptyRow(array $row): bool
    {
        foreach (['halaman', 'komentar_dosen', 'perbaikan', 'anotasi_comment_id', 'komentar_comment_id', 'kategori'] as $key) {
            if (filled($row[$key] ?? null)) {
                return false;
            }
        }

        return true;
    }

    private function indexOldRows(array $oldRows): array
    {
        $byRowId = $byAnnotation = $byLegacy = [];
        foreach ($oldRows as $old) {
            if (! is_array($old)) {
                continue;
            }
            if (! empty($old['row_id'])) {
                $byRowId[(string) $old['row_id']] = $old;
            }
            $annId = (int) ($old['anotasi_comment_id'] ?? 0);
            if (! $annId && (int) ($old['komentar_comment_id'] ?? 0) > 0) {
                $annId = (int) $old['komentar_comment_id'];
            }
            if ($annId > 0) {
                $byAnnotation[$annId] = $old;
            }
            $legacy = $this->legacyKey($old);
            if ($legacy !== null) {
                $byLegacy[$legacy] = $old;
            }
        }

        return ['row_id' => $byRowId, 'annotation' => $byAnnotation, 'legacy' => $byLegacy];
    }

    private function legacyKey(array $row): ?string
    {
        $halaman = trim((string) ($row['halaman'] ?? ''));
        $komentar = trim((string) ($row['komentar_dosen'] ?? ''));
        $source = (string) ($row['komentar_comment_id'] ?? '');
        if ($halaman === '' && $komentar === '' && $source === '') {
            return null;
        }

        return $halaman.'|'.$komentar.'|'.$source;
    }

    private function matchOldRow(array $index, array $row, ?int $annotationId, ?int $sourceId): ?array
    {
        if (! empty($row['row_id']) && isset($index['row_id'][$row['row_id']])) {
            return $index['row_id'][$row['row_id']];
        }
        if ($annotationId !== null && isset($index['annotation'][$annotationId])) {
            return $index['annotation'][$annotationId];
        }
        if ($annotationId === null) {
            $legacy = $this->legacyKey($row);
            if ($legacy !== null && isset($index['legacy'][$legacy])) {
                return $index['legacy'][$legacy];
            }
        }

        return null;
    }

    private function syncAnnotationText(PdfComment $annotation, string $text): void
    {
        if ((string) $annotation->comment === $text
            && ! (is_array($annotation->payload) && isset($annotation->payload['body'][0]['value'])
                && (string) $annotation->payload['body'][0]['value'] !== $text)) {
            return;
        }
        $annotation->syncText($text);
        $annotation->save();
    }

    private function collapseDuplicates(array $rows, bool $forSubmit): array
    {
        $result = [];
        $seenAnnotation = [];
        $seenRowIds = [];
        foreach ($rows as $row) {
            $annotationId = (int) ($row['anotasi_comment_id'] ?? 0);
            $identity = $annotationId > 0
                ? 'ann:'.$annotationId
                : 'legacy:'.implode('|', [
                    trim((string) ($row['halaman'] ?? '')),
                    trim((string) ($row['komentar_dosen'] ?? '')),
                    trim((string) ($row['perbaikan'] ?? '')),
                    (string) ($row['komentar_comment_id'] ?? ''),
                ]);

            if (isset($result[$identity])) {
                if ($forSubmit) {
                    $this->fail(LogbookEntry::ANOTASI_REQUIRED_MESSAGE);
                }
                foreach ($row as $k => $v) {
                    if (in_array($k, ['halaman', 'komentar_dosen', 'perbaikan'], true)) {
                        continue;
                    }
                    if (($result[$identity][$k] ?? '') === '' && filled($v)) {
                        $result[$identity][$k] = $v;
                    }
                }

                continue;
            }

            if (isset($seenRowIds[$row['row_id'] ?? '']) && ($row['row_id'] ?? '') !== '') {
                if ($forSubmit) {
                    $this->fail(LogbookEntry::ANOTASI_REQUIRED_MESSAGE);
                }
                $row['row_id'] = (string) Str::uuid();
            }
            if (! empty($row['row_id'])) {
                $seenRowIds[$row['row_id']] = true;
            }
            if ($annotationId > 0) {
                $seenAnnotation[$annotationId] = true;
            }
            $result[$identity] = $row;
        }

        return array_values($result);
    }

    /**
     * Validasi akhir saat kirim. $rows harus sudah melewati prepareRows(for_submit).
     */
    public function validateSubmission(LogbookEntry $entry, array $rows, int $userId, array $context = []): void
    {
        if (blank($entry->lampiran_path)) {
            throw ValidationException::withMessages(['lampiran' => 'Unggah PDF versi aktif sebelum mengirim.']);
        }

        $rows = array_values(array_filter($rows, 'is_array'));
        if (count($rows) === 0) {
            $this->fail(LogbookEntry::ANOTASI_MIN_MESSAGE);
        }

        $memberIds = $this->memberIds($entry);
        if (! in_array($userId, $memberIds, true)) {
            $this->fail(LogbookEntry::ANOTASI_REQUIRED_MESSAGE);
        }

        $seen = [];
        $hasValidNote = false;
        foreach ($rows as $row) {
            $annotationId = (int) ($row['anotasi_comment_id'] ?? 0);
            if ($annotationId <= 0) {
                $this->fail(LogbookEntry::ANOTASI_REQUIRED_MESSAGE);
            }
            if (isset($seen[$annotationId])) {
                $this->fail(LogbookEntry::ANOTASI_REQUIRED_MESSAGE);
            }
            $seen[$annotationId] = true;

            $comment = PdfComment::with('user')->find($annotationId);
            if (! $comment || ! $this->isStudentAnnotationValid($comment, $entry, $memberIds)) {
                $this->fail(LogbookEntry::ANOTASI_REQUIRED_MESSAGE);
            }

            if (trim((string) $comment->comment) !== '') {
                $hasValidNote = true;
            }

            if (array_key_exists('kategori', $row) && $row['kategori'] !== null
                && ! in_array($row['kategori'], self::KATEGORI, true)) {
                $this->fail(LogbookEntry::KATEGORI_INVALID_MESSAGE);
            }

            if ($entry->jenis === LogbookEntry::JENIS_REVISI) {
                $status = $row['status'] ?? null;
                if (! in_array($status, self::SUBMIT_STATUSES, true)) {
                    throw ValidationException::withMessages([
                        'riwayat_perbaikan' => LogbookEntry::REVISI_STATUS_REQUIRED_MESSAGE,
                    ]);
                }
                if (trim((string) ($row['perbaikan'] ?? '')) === '') {
                    throw ValidationException::withMessages([
                        'riwayat_perbaikan' => LogbookEntry::REVISI_REASON_REQUIRED_MESSAGE,
                    ]);
                }
            } else {
                if (trim((string) ($row['perbaikan'] ?? '')) === ''
                    && trim((string) $comment->comment) === '') {
                    $this->fail(LogbookEntry::ANOTASI_EMPTY_MESSAGE);
                }
            }
        }

        if (! $hasValidNote) {
            $this->fail(LogbookEntry::ANOTASI_EMPTY_MESSAGE);
        }

        foreach ($this->requirementHooks as $hook) {
            $hook($entry, $rows, $context);
        }
    }

    /**
     * Proyeksi publik baris untuk UI/API. Identitas kartu, versi, dan state
     * yang cukup; tidak pernah memuat field privat lain.
     */
    public function publicRow(array $row): array
    {
        return [
            'row_id' => $row['row_id'] ?? null,
            'anotasi_comment_id' => isset($row['anotasi_comment_id']) ? (int) $row['anotasi_comment_id'] : null,
            'komentar_comment_id' => isset($row['komentar_comment_id']) ? (int) $row['komentar_comment_id'] : null,
            'perbaikan' => (string) ($row['perbaikan'] ?? ''),
            'komentar_dosen' => (string) ($row['komentar_dosen'] ?? ''),
            'halaman' => $row['halaman'] ?? null,
            'status' => $row['status'] ?? null,
            'kategori' => $row['kategori'] ?? null,
            'perlu_anotasi' => empty($row['anotasi_comment_id']),
            'dosen_reply' => $row['dosen_reply'] ?? null,
            'dosen_reply_at' => $row['dosen_reply_at'] ?? null,
            'dosen_reply_ack' => $row['dosen_reply_ack'] ?? null,
            'dosen_reply_ack_at' => $row['dosen_reply_ack_at'] ?? null,
        ];
    }

    public function publicRows(LogbookEntry $entry, ?array $rows = null): array
    {
        $rows ??= $entry->riwayat_perbaikan ?? [];

        return array_values(array_map(fn ($row) => $this->publicRow(is_array($row) ? $row : []), $rows));
    }

    /**
     * Invalidasi lokasi/tautan lama saat PDF diganti/dihapus pada draf.
     * Teks dan identitas baris dipertahankan untuk ditautkan ulang.
     */
    public function invalidateRowsForFileChange(array $rows, ?LogbookEntry $entry = null): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $row['row_id'] ??= (string) Str::uuid();
            unset($row['anotasi_comment_id']);
            $row['halaman'] = null;
            $row['perlu_anotasi'] = true;
            if ($entry && ! empty($row['komentar_comment_id'])) {
                $source = PdfComment::find($row['komentar_comment_id']);
                if ($source && (int) $source->logbook_entry_id === (int) $entry->id) {
                    // Sumber pada berkas versi lama tidak lagi sah sebagai bukti;
                    // teksnya tetap disimpan untuk dibaca.
                    unset($row['komentar_comment_id']);
                }
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * Buat/segarkan kartu otomatis dari anotasi mahasiswa pada draf.
     * Satu anotasi tidak pernah menjadi dua kartu. Baris invalid yang
     * teksnya sama (hasil ganti PDF) ditautkan ulang, bukan disalin.
     */
    public function autoCreateCardForAnnotation(LogbookEntry $entry, PdfComment $comment, ?string $kategori = null): array
    {
        $rows = array_values(array_filter($entry->riwayat_perbaikan ?? [], 'is_array'));
        $text = (string) $comment->comment;
        $targetIndex = null;

        foreach ($rows as $i => $row) {
            if ((int) ($row['anotasi_comment_id'] ?? 0) === (int) $comment->id) {
                $targetIndex = $i;
                break;
            }
        }

        if ($targetIndex === null) {
            foreach ($rows as $i => $row) {
                $unlinked = empty($row['anotasi_comment_id']);
                $sameText = trim((string) ($row['perbaikan'] ?? '')) === trim($text) && trim($text) !== '';
                if ($unlinked && $sameText) {
                    $targetIndex = $i;
                    break;
                }
            }
        }

        $row = $targetIndex !== null ? $rows[$targetIndex] : [
            'row_id' => (string) Str::uuid(),
            'komentar_dosen' => '',
        ];
        $row['row_id'] ??= (string) Str::uuid();
        $row['anotasi_comment_id'] = (int) $comment->id;
        $row['perbaikan'] = $text;
        $row['halaman'] = 'Hal. '.($comment->page_number ?: '—');
        unset($row['perlu_anotasi']);

        if ($kategori !== null && $kategori !== '' && in_array($kategori, self::KATEGORI, true)) {
            $row['kategori'] = $kategori;
        }
        if ($entry->jenis === LogbookEntry::JENIS_REVISI && empty($row['status'])) {
            $row['status'] = LogbookEntry::PERBAIKAN_DRAF;
        }

        if ($targetIndex === null) {
            $rows[] = $row;
        } else {
            $rows[$targetIndex] = $row;
        }

        return ['row' => $row, 'rows' => array_values($rows)];
    }

    public function fail(string $message): never
    {
        throw ValidationException::withMessages(['riwayat_perbaikan' => $message]);
    }
}
