<?php

namespace App\Services\Logbook;

use App\Models\LogbookEntry;
use App\Models\PdfComment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya aturan bukti/kartu mahasiswa untuk pengiriman logbook dan revisi.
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

        return (int) $commentVersion >= 1 && (int) $commentVersion === $current;
    }

    public function isStudentAnnotationValid(PdfComment $comment, LogbookEntry $entry, array $memberIds): bool
    {
        return (int) $comment->logbook_entry_id === (int) $entry->id
            && $comment->file_type === PdfComment::FILE_TYPE_DRAFT
            && in_array((int) $comment->user_id, $memberIds, true)
            && $this->versionMatches($comment->file_version, $entry);
    }

    public function isSourceCommentValid(PdfComment $comment, LogbookEntry $entry): bool
    {
        $author = $comment->user;
        if (! $author || ! $author->isDosen() || $comment->file_type !== PdfComment::FILE_TYPE_DRAFT) {
            return false;
        }

        if ($entry->jenis === LogbookEntry::JENIS_REVISI) {
            $parent = $entry->parentEntry;
            if (! $parent || (int) $parent->mahasiswa_ta_id !== (int) $entry->mahasiswa_ta_id
                || (int) $comment->logbook_entry_id !== (int) $parent->id
                || ! $this->versionMatches($comment->file_version !== null ? (int) $comment->file_version : null, $parent)) {
                return false;
            }

            return app(\App\Policies\LogbookEntryPolicy::class)->view($author, $parent);
        }

        if ((int) $comment->logbook_entry_id !== (int) $entry->id
            || ! $this->versionMatches($comment->file_version !== null ? (int) $comment->file_version : null, $entry)) {
            return false;
        }

        return app(\App\Policies\LogbookEntryPolicy::class)->view($author, $entry);
    }

    /**
     * Validasi & normalisasi input anotasi (W3C Web Annotation atau flat).
     *
     * @return array{page:int,x1:float,y1:float,x2:float,y2:float,text:string,payload:?array,shape:string}
     */
    public function normalizeAnnotationInput(array $validated): array
    {
        $payload = $validated['payload'] ?? null;
        if (is_array($payload)) {
            $looksW3c = array_key_exists('body', $payload)
                || array_key_exists('target', $payload)
                || (($payload['type'] ?? null) === 'Annotation');

            if ($looksW3c) {
                if (($payload['type'] ?? null) !== 'Annotation'
                    || ! is_array($payload['body'] ?? null)
                    || ! isset($payload['body'][0]) || ! is_array($payload['body'][0])
                    || ($payload['body'][0]['type'] ?? null) !== 'TextualBody'
                    || ! is_string($payload['body'][0]['value'] ?? null)) {
                    $this->failAnnotation(LogbookEntry::INVALID_PLACEMENT_MESSAGE);
                }

                $text = trim((string) $payload['body'][0]['value']);
                if ($text === '' || mb_strlen($text) > 2000) {
                    $this->failAnnotation(LogbookEntry::ANOTASI_EMPTY_MESSAGE);
                }

                $target = $payload['target'] ?? null;
                $selector = is_array($target) ? ($target['selector'] ?? null) : null;
                if (! is_array($target) || ($target['type'] ?? null) !== 'SpecificResource'
                    || ! is_array($selector) || ($selector['type'] ?? null) !== 'FragmentSelector'
                    || ! is_string($selector['value'] ?? null)) {
                    $this->failAnnotation(LogbookEntry::INVALID_PLACEMENT_MESSAGE);
                }

                $geo = $this->parseFragmentSelector($selector['value']);
                if ($geo === null) {
                    $this->failAnnotation(LogbookEntry::INVALID_PLACEMENT_MESSAGE);
                }

                // Sanitasi metadata: status/verifikasi tidak pernah dari klien.
                unset($payload['user_id'], $payload['role'], $payload['is_dosen']);
                $payload['body'][0]['value'] = $text;
                $payload['body'][0]['resolved'] = false;
                $payload['body'][0]['resolution_status'] = PdfComment::STATUS_OPEN;

                return [
                    'page' => $geo['page'],
                    'x1' => $geo['x1'],
                    'y1' => $geo['y1'],
                    'x2' => $geo['x2'],
                    'y2' => $geo['y2'],
                    'text' => $text,
                    'payload' => $payload,
                    'shape' => 'w3c',
                ];
            }

            // Payload flat legacy.
            $textRaw = $payload['comment'] ?? $payload['text'] ?? $validated['comment'] ?? null;
            $text = is_string($textRaw) ? trim($textRaw) : '';
            if ($text === '' || mb_strlen($text) > 2000) {
                $this->failAnnotation(LogbookEntry::ANOTASI_EMPTY_MESSAGE);
            }
            $pageRaw = $payload['page'] ?? $payload['page_number'] ?? $validated['page_number'] ?? null;
            $page = $this->positiveInt($pageRaw);
            $coords = [
                $payload['pos_x'] ?? $validated['pos_x'] ?? null,
                $payload['pos_y'] ?? $validated['pos_y'] ?? null,
                $payload['x2'] ?? $validated['x2'] ?? null,
                $payload['y2'] ?? $validated['y2'] ?? null,
            ];
            $geo = $this->normalizeGeometry($page, $coords);
            if ($geo === null) {
                $this->failAnnotation(LogbookEntry::INVALID_PLACEMENT_MESSAGE);
            }

            unset($payload['user_id'], $payload['role'], $payload['is_dosen'], $payload['resolved'], $payload['resolution_status']);
            if (array_key_exists('comment', $payload)) {
                $payload['comment'] = $text;
            }
            if (array_key_exists('text', $payload)) {
                $payload['text'] = $text;
            }

            return $geo + ['text' => $text, 'payload' => $payload, 'shape' => 'flat'];
        }

        // Kolom flat lama.
        $text = is_string($validated['comment'] ?? null) ? trim($validated['comment']) : '';
        if ($text === '' || mb_strlen($text) > 2000) {
            $this->failAnnotation(LogbookEntry::ANOTASI_EMPTY_MESSAGE);
        }
        $page = $this->positiveInt($validated['page_number'] ?? null);
        $geo = $this->normalizeGeometry($page, [
            $validated['pos_x'] ?? null,
            $validated['pos_y'] ?? null,
            $validated['x2'] ?? null,
            $validated['y2'] ?? null,
        ]);
        if ($geo === null) {
            $this->failAnnotation(LogbookEntry::INVALID_PLACEMENT_MESSAGE);
        }

        return $geo + ['text' => $text, 'payload' => null, 'shape' => 'columns'];
    }

    public function parseFragmentSelector(string $value): ?array
    {
        if (! preg_match('/^page=(\d+)&xywh=normalized:(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)$/', $value, $m)) {
            return null;
        }

        return $this->normalizeGeometry((int) $m[1], [(float) $m[2], (float) $m[3], (float) $m[4], (float) $m[5]]);
    }

    private function positiveInt($value): ?int
    {
        if (is_int($value) && $value >= 1) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value) && (int) $value >= 1) {
            return (int) $value;
        }
        if (is_float($value) && floor($value) === $value && $value >= 1) {
            return (int) $value;
        }

        return null;
    }

    private function normalizeGeometry(?int $page, array $coords): ?array
    {
        if ($page === null || $page < 1 || count($coords) !== 4) {
            return null;
        }
        foreach ($coords as $c) {
            if (! is_numeric($c)) {
                return null;
            }
        }
        [$x1, $y1, $x2, $y2] = array_map('floatval', $coords);
        foreach ([$x1, $y1, $x2, $y2] as $v) {
            if (! is_finite($v) || $v < 0 || $v > 1) {
                return null;
            }
        }
        if (! ($x1 < $x2 && $y1 < $y2)) {
            return null;
        }

        return ['page' => $page, 'x1' => $x1, 'y1' => $y1, 'x2' => $x2, 'y2' => $y2];
    }

    public function storedAnnotationHasValidPlacement(PdfComment $comment): bool
    {
        if ((int) ($comment->page_number ?? 0) < 1) {
            return false;
        }
        $payload = $comment->payload;
        if (is_array($payload) && (array_key_exists('target', $payload) || array_key_exists('body', $payload) || ($payload['type'] ?? null) === 'Annotation')) {
            $selector = $payload['target']['selector'] ?? null;
            if (! is_array($selector) || ! is_string($selector['value'] ?? null)) {
                return false;
            }
            $geo = $this->parseFragmentSelector($selector['value']);
            if ($geo === null || $geo['page'] !== (int) $comment->page_number) {
                return false;
            }
        }

        return true;
    }

    private function failAnnotation(string $message): never
    {
        throw ValidationException::withMessages(['comment' => $message]);
    }

    // ------------------------------------------------------------ rows

    public function prepareRows(LogbookEntry $entry, array $rows, array $options = []): array
    {
        $forSubmit = (bool) ($options['for_submit'] ?? false);
        $oldRows = array_values(array_filter($options['old'] ?? ($entry->riwayat_perbaikan ?? []), 'is_array'));
        $userId = isset($options['user_id']) ? (int) $options['user_id'] : (int) $entry->mahasiswaTa?->user_id;
        $memberIds = $this->memberIds($entry);

        $rows = array_values($rows);
        $commentIds = [];
        foreach (array_merge($rows, $oldRows) as $candidate) {
            if (! is_array($candidate)) {
                continue;
            }
            foreach (['anotasi_comment_id', 'komentar_comment_id'] as $key) {
                if (isset($candidate[$key]) && (int) $candidate[$key] > 0) {
                    $commentIds[] = (int) $candidate[$key];
                }
            }
        }
        $commentIds = array_values(array_unique($commentIds));
        $comments = $commentIds
            ? PdfComment::with('user')->whereIn('id', $commentIds)->get()->keyBy('id')
            : collect();

        $oldIndex = $this->indexOldRows($oldRows, $comments, $memberIds);
        $prepared = [];

        foreach ($rows as $rawRow) {
            if (! is_array($rawRow)) {
                if ($forSubmit) {
                    $this->fail(LogbookEntry::ANOTASI_REQUIRED_MESSAGE);
                }

                continue;
            }

            $row = $this->onlyKnownKeys($rawRow);
            $resolveConflict = $row['resolve_conflict'] ?? null;
            unset($row['resolve_conflict']);

            if (! $forSubmit && $this->isEmptyRow($row)) {
                continue;
            }

            $annotation = null;
            $annotationId = isset($row['anotasi_comment_id']) && (int) $row['anotasi_comment_id'] > 0
                ? (int) $row['anotasi_comment_id'] : null;
            $sourceId = isset($row['komentar_comment_id']) && (int) $row['komentar_comment_id'] > 0
                ? (int) $row['komentar_comment_id'] : null;

            if ($annotationId !== null) {
                $candidate = $comments->get($annotationId);
                if (! $candidate) {
                    $this->fail(LogbookEntry::ANOTASI_REQUIRED_MESSAGE);
                }
                if (! $this->isStudentAnnotationValid($candidate, $entry, $memberIds)) {
                    $belongsToEntry = (int) $candidate->logbook_entry_id === (int) $entry->id
                        && $candidate->file_type === PdfComment::FILE_TYPE_DRAFT
                        && in_array((int) $candidate->user_id, $memberIds, true);
                    if ($belongsToEntry) {
                        throw new LogbookConflictException(LogbookEntry::FILE_VERSION_CONFLICT_MESSAGE);
                    }
                    $this->fail(LogbookEntry::ANOTASI_REQUIRED_MESSAGE);
                }
                $annotation = $candidate;
            }

            if ($sourceId !== null) {
                $sourceCandidate = $comments->get($sourceId);
                if (! $sourceCandidate) {
                    $this->fail(LogbookEntry::INVALID_SOURCE_MESSAGE);
                }
                if (! $sourceCandidate->user?->isDosen()
                    && $this->isStudentAnnotationValid($sourceCandidate, $entry, $memberIds)) {
                    // Fallback data lama: komentar_comment_id yang menunjuk
                    // anotasi mahasiswa sah diperlakukan sebagai bukti.
                    if ($annotation === null) {
                        $annotation = $sourceCandidate;
                        $annotationId = (int) $sourceCandidate->id;
                        $row['anotasi_comment_id'] = $annotationId;
                    }
                    unset($row['komentar_comment_id']);
                    $sourceId = null;
                } elseif ($this->isSourceCommentValid($sourceCandidate, $entry)) {
                    $row['komentar_comment_id'] = (int) $sourceCandidate->id;
                } else {
                    $this->fail(LogbookEntry::INVALID_SOURCE_MESSAGE);
                }
            }

            $old = $this->matchOldRow($oldIndex, $row, $annotationId);

            $rowId = $row['row_id'] ?? ($old['row_id'] ?? null);
            if (! is_string($rowId) || trim($rowId) === '') {
                $rowId = (string) Str::uuid();
            }
            $row['row_id'] = $rowId;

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

            $hasPerbaikanKey = array_key_exists('perbaikan', $rawRow);
            $incomingText = null;
            if ($hasPerbaikanKey) {
                $rawText = $rawRow['perbaikan'];
                $incomingText = $rawText === null ? '' : (is_string($rawText) ? $rawText : (string) $rawText);
            }
            $oldText = $old !== null ? (string) ($old['perbaikan'] ?? '') : null;

            if ($annotation) {
                $annotationText = (string) $annotation->comment;
                $sync = false;
                if ($resolveConflict === 'card') {
                    $text = $oldText ?? ($incomingText ?? $annotationText);
                    $sync = true;
                } elseif ($resolveConflict === 'annotation') {
                    $text = $annotationText;
                } elseif ($incomingText !== null) {
                    $preservedConflict = $old !== null && $oldText === $incomingText && $oldText !== $annotationText;
                    $text = $incomingText;
                    $sync = ! $preservedConflict;
                } elseif ($old !== null) {
                    $text = $oldText;
                } else {
                    $text = $annotationText;
                }
                if ($sync && $text !== $annotationText) {
                    $this->syncAnnotationText($annotation, $text);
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

            if ($sourceId !== null && isset($row['komentar_comment_id'])) {
                $source = $comments->get((int) $row['komentar_comment_id']);
                $row['komentar_dosen'] = (string) $source->comment;
            } elseif ($old !== null && array_key_exists('komentar_dosen', $old)) {
                $row['komentar_dosen'] = $old['komentar_dosen'];
            } else {
                $row['komentar_dosen'] = '';
            }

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

            foreach (['dosen_reply', 'dosen_reply_at', 'dosen_reply_ack', 'dosen_reply_ack_at'] as $key) {
                if ($old && ! empty($old[$key])) {
                    $row[$key] = $old[$key];
                } else {
                    unset($row[$key]);
                }
            }

            unset($row['perlu_anotasi']);
            $prepared[] = $row;
        }

        $this->assertNoDuplicates($prepared);

        return $prepared;
    }

    private function onlyKnownKeys(array $row): array
    {
        $allowed = [
            'row_id', 'anotasi_comment_id', 'komentar_comment_id', 'halaman',
            'komentar_dosen', 'perbaikan', 'status', 'kategori', 'resolve_conflict',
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

    private function oldRowAnnotationId(array $row, Collection $comments, array $memberIds): ?int
    {
        if (! empty($row['anotasi_comment_id']) && (int) $row['anotasi_comment_id'] > 0) {
            return (int) $row['anotasi_comment_id'];
        }
        $fallback = (int) ($row['komentar_comment_id'] ?? 0);
        if ($fallback > 0) {
            $c = $comments->get($fallback);
            if ($c && in_array((int) $c->user_id, $memberIds, true) && ! ($c->user?->isDosen() ?? false)) {
                return $fallback;
            }
        }

        return null;
    }

    private function indexOldRows(array $oldRows, Collection $comments, array $memberIds): array
    {
        $byRowId = $byAnnotation = $byLegacy = $rowAnnotation = [];
        foreach ($oldRows as $old) {
            if (! is_array($old)) {
                continue;
            }
            if (! empty($old['row_id'])) {
                $byRowId[(string) $old['row_id']][] = $old;
            }
            $annId = $this->oldRowAnnotationId($old, $comments, $memberIds);
            if (! empty($old['row_id'])) {
                $rowAnnotation[(string) $old['row_id']] = $annId;
            }
            if ($annId !== null) {
                $byAnnotation[$annId][] = $old;
            }
            if ($annId === null) {
                $legacy = $this->legacyKey($old);
                if ($legacy !== null) {
                    $byLegacy[$legacy][] = $old;
                }
            }
        }

        return ['row_id' => $byRowId, 'annotation' => $byAnnotation, 'legacy' => $byLegacy, 'row_annotation' => $rowAnnotation];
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

    private function matchOldRow(array $index, array $row, ?int $annotationId): ?array
    {
        $rowId = isset($row['row_id']) && trim((string) $row['row_id']) !== '' ? (string) $row['row_id'] : null;
        if ($rowId !== null) {
            $matches = $index['row_id'][$rowId] ?? [];
            if (count($matches) > 1) {
                $this->fail('Identitas baris ganda pada data lama.');
            }
            if (count($matches) === 1) {
                $oldAnnId = $index['row_annotation'][$rowId] ?? null;
                if ($annotationId !== null) {
                    if ($oldAnnId !== null && $oldAnnId !== $annotationId) {
                        $this->fail(LogbookEntry::INVALID_ANNOTATION_MESSAGE);
                    }
                    if ($oldAnnId === null && ! empty($index['annotation'][$annotationId])) {
                        $this->fail(LogbookEntry::INVALID_ANNOTATION_MESSAGE);
                    }
                }

                return $matches[0];
            }
            if ($annotationId !== null && ! empty($index['annotation'][$annotationId])) {
                $this->fail(LogbookEntry::INVALID_ANNOTATION_MESSAGE);
            }

            return null;
        }

        if ($annotationId !== null) {
            $matches = $index['annotation'][$annotationId] ?? [];
            if (count($matches) > 1) {
                $this->fail('Anotasi dipakai lebih dari satu baris lama. Perbaiki data terlebih dahulu.');
            }
            if (count($matches) === 1) {
                return $matches[0];
            }

            return null;
        }

        $legacy = $this->legacyKey($row);
        if ($legacy !== null && ! empty($index['legacy'][$legacy])) {
            $matches = $index['legacy'][$legacy];
            if (count($matches) > 1) {
                $this->fail('Baris lama ambigu; lengkapi identitas baris sebelum menyimpan.');
            }

            return $matches[0];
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

    private function assertNoDuplicates(array $rows): void
    {
        $seenRowIds = [];
        $seenAnnotations = [];
        foreach ($rows as $row) {
            $rowId = (string) ($row['row_id'] ?? '');
            if ($rowId !== '' && isset($seenRowIds[$rowId])) {
                $this->fail('Identitas baris ganda pada kiriman.');
            }
            if ($rowId !== '') {
                $seenRowIds[$rowId] = true;
            }
            $annId = (int) ($row['anotasi_comment_id'] ?? 0);
            if ($annId > 0) {
                if (isset($seenAnnotations[$annId])) {
                    $this->fail(LogbookEntry::ANOTASI_REQUIRED_MESSAGE);
                }
                $seenAnnotations[$annId] = true;
            }
        }
    }

    // ------------------------------------------------------------ submit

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

        $annotationIds = array_values(array_unique(array_filter(array_map(
            fn ($row) => (int) ($row['anotasi_comment_id'] ?? 0),
            $rows
        ))));
        $comments = PdfComment::with('user')->whereIn('id', $annotationIds)->get()->keyBy('id');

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

            $comment = $comments->get($annotationId);
            if (! $comment || ! $this->isStudentAnnotationValid($comment, $entry, $memberIds)) {
                if ($comment && (int) $comment->logbook_entry_id === (int) $entry->id
                    && $comment->file_type === PdfComment::FILE_TYPE_DRAFT
                    && in_array((int) $comment->user_id, $memberIds, true)) {
                    throw new LogbookConflictException(LogbookEntry::FILE_VERSION_CONFLICT_MESSAGE);
                }
                $this->fail(LogbookEntry::ANOTASI_REQUIRED_MESSAGE);
            }
            if (! $this->storedAnnotationHasValidPlacement($comment)) {
                $this->fail(LogbookEntry::INVALID_PLACEMENT_MESSAGE);
            }

            $commentText = (string) $comment->comment;
            if (trim($commentText) !== '') {
                $hasValidNote = true;
            }

            if ((string) ($row['perbaikan'] ?? '') !== $commentText) {
                throw ValidationException::withMessages(['riwayat_perbaikan' => LogbookEntry::TEXT_CONFLICT_MESSAGE]);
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
                    && trim($commentText) === '') {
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
     * Guard bersama sebelum transisi status menjadi submitted. Pemanggil
     * wajib sudah mengunci baris program/induk/entri dan mengambil ulang data.
     *
     * @param  array{confirm_new?:bool,parent?:?LogbookEntry}  $context
     */
    public function assertSubmissionGuard(LogbookEntry $entry, array $context = []): void
    {
        $ta = $entry->mahasiswaTa;
        if (! $ta) {
            throw new \Symfony\Component\HttpKernel\Exception\HttpException(403, 'Program tidak ditemukan.');
        }
        if (! in_array($ta->status_ta, [\App\Models\MahasiswaTa::STATUS_AKTIF, \App\Models\MahasiswaTa::STATUS_PENDING_APPROVAL], true)) {
            throw new \Symfony\Component\HttpKernel\Exception\HttpException(403, 'Program belum aktif atau ditolak.');
        }

        $allowed = array_map('intval', $ta->allDosenIds());
        $recipient = $entry->dosen_id ?: $ta->pembimbing_1_id;
        if (! $recipient || ! in_array((int) $recipient, $allowed, true)) {
            throw ValidationException::withMessages(['addressed_dosen_id' => 'Penerima tidak sah untuk program ini.']);
        }

        if ($entry->jenis === LogbookEntry::JENIS_REVISI) {
            $parent = $context['parent'] ?? ($entry->parent_entry_id ? LogbookEntry::find($entry->parent_entry_id) : null);
            if (! $parent) {
                throw ValidationException::withMessages(['parent_entry_id' => 'Pilih sesi yang dijawab dulu.']);
            }
            if ((int) $parent->mahasiswa_ta_id !== (int) $entry->mahasiswa_ta_id) {
                throw ValidationException::withMessages(['parent_entry_id' => 'Entri induk bukan milik program ini.']);
            }
            if (! in_array($parent->status, [LogbookEntry::STATUS_REVISI, LogbookEntry::STATUS_REVISION_IN_PROGRESS], true)) {
                throw ValidationException::withMessages([
                    'parent_entry_id' => 'Entri induk sudah terkunci ('.$parent->statusLabel().') dan tidak bisa dibuka lagi.',
                ]);
            }
            $activeChild = $parent->revisionChildren()
                ->where('id', '!=', $entry->id)
                ->whereIn('status', [
                    LogbookEntry::STATUS_DRAFT,
                    LogbookEntry::STATUS_SUBMITTED,
                    LogbookEntry::STATUS_REVISI,
                    LogbookEntry::STATUS_REVISION_IN_PROGRESS,
                ])
                ->latest('id')
                ->first();
            if ($activeChild) {
                $label = LogbookEntry::STATUS_LABELS[$activeChild->status] ?? $activeChild->status;
                throw ValidationException::withMessages([
                    'parent_entry_id' => 'Entri induk sudah memiliki revisi aktif (draf #'.$activeChild->id.', '.$label.'). Lanjutkan draf tersebut, bukan membuat baru.',
                ]);
            }
            if (($entry->revision_round ?? 0) < 1 || ($entry->revision_round ?? 0) > LogbookEntry::MAX_REVISION_ROUND
                || ($parent->revision_round ?? 0) + 1 > LogbookEntry::MAX_REVISION_ROUND) {
                throw ValidationException::withMessages([
                    'parent_entry_id' => 'Entri ini sudah mencapai batas maksimal '.LogbookEntry::MAX_REVISION_ROUND.' sesi revisi.',
                ]);
            }
            if (blank($entry->tanggal_pengiriman)) {
                throw ValidationException::withMessages(['tanggal_pengiriman' => 'Isi tanggal kirim.']);
            }
        } else {
            if (trim((string) $entry->topik) === '') {
                throw ValidationException::withMessages(['topik' => 'Isi topik.']);
            }
            if (blank($entry->tanggal_bimbingan)) {
                throw ValidationException::withMessages(['tanggal_bimbingan' => 'Isi tanggal bimbingan.']);
            }
            if (empty($context['confirm_new'])
                && LogbookEntry::pendingRevisionsFor($ta)->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'confirm_new_despite_revision' => 'Centang "Ini topik baru" dulu, atau jawab revisinya.',
                ]);
            }
            if ($entry->sesi_ke !== null) {
                $dupe = LogbookEntry::where('mahasiswa_ta_id', $ta->id)
                    ->where('jenis', LogbookEntry::JENIS_LOGBOOK)
                    ->where('sesi_ke', $entry->sesi_ke)
                    ->where('id', '!=', $entry->id)
                    ->exists();
                if ($dupe) {
                    throw ValidationException::withMessages(['sesi_ke' => 'Nomor sesi sudah dipakai entri lain.']);
                }
            }
        }
    }

    // ------------------------------------------------------------ public projection

    public function publicRow(array $row, ?LogbookEntry $entry = null, ?PdfComment $annotation = null): array
    {
        $annotationId = isset($row['anotasi_comment_id']) && (int) $row['anotasi_comment_id'] > 0
            ? (int) $row['anotasi_comment_id'] : null;

        $annotationText = null;
        $tautanStatus = 'none';
        if ($annotationId !== null) {
            if ($annotation === null && $entry !== null) {
                $annotation = PdfComment::with('user')->find($annotationId);
            } elseif ($annotation === null && $entry === null) {
                $annotation = PdfComment::with('user')->find($annotationId);
            }
            if (! $annotation) {
                $tautanStatus = 'hilang';
            } elseif ($entry === null) {
                $tautanStatus = 'sah';
                $annotationText = (string) $annotation->comment;
            } elseif (! $this->isStudentAnnotationValid($annotation, $entry, $this->memberIds($entry))) {
                $belongs = (int) $annotation->logbook_entry_id === (int) $entry->id
                    && $annotation->file_type === PdfComment::FILE_TYPE_DRAFT;
                $tautanStatus = $belongs ? 'basi' : 'tidak_sah';
                $annotationText = $belongs ? (string) $annotation->comment : null;
            } else {
                $tautanStatus = 'sah';
                $annotationText = (string) $annotation->comment;
            }
        }

        $rowText = (string) ($row['perbaikan'] ?? '');
        $konflik = $annotationText !== null && $rowText !== $annotationText;

        return [
            'row_id' => $row['row_id'] ?? null,
            'anotasi_comment_id' => $annotationId,
            'komentar_comment_id' => isset($row['komentar_comment_id']) ? (int) $row['komentar_comment_id'] : null,
            'perbaikan' => $rowText,
            'anotasi_text' => $annotationText,
            'komentar_dosen' => (string) ($row['komentar_dosen'] ?? ''),
            'halaman' => $row['halaman'] ?? null,
            'status' => $row['status'] ?? null,
            'kategori' => $row['kategori'] ?? null,
            'perlu_anotasi' => $tautanStatus !== 'sah',
            'tautan_valid' => $tautanStatus === 'sah',
            'tautan_status' => $tautanStatus,
            'konflik_teks' => $konflik,
            'dosen_reply' => $row['dosen_reply'] ?? null,
            'dosen_reply_at' => $row['dosen_reply_at'] ?? null,
            'dosen_reply_ack' => $row['dosen_reply_ack'] ?? null,
            'dosen_reply_ack_at' => $row['dosen_reply_ack_at'] ?? null,
        ];
    }

    public function publicRows(LogbookEntry $entry, ?array $rows = null): array
    {
        $rows ??= $entry->riwayat_perbaikan ?? [];
        $rows = array_values(array_filter($rows, 'is_array'));
        $ids = [];
        foreach ($rows as $row) {
            if (! empty($row['anotasi_comment_id'])) {
                $ids[] = (int) $row['anotasi_comment_id'];
            }
        }
        $comments = $ids
            ? PdfComment::with('user')->whereIn('id', array_values(array_unique($ids)))->get()->keyBy('id')
            : collect();

        return array_values(array_map(function ($row) use ($entry, $comments) {
            $ann = isset($row['anotasi_comment_id']) ? $comments->get((int) $row['anotasi_comment_id']) : null;

            return $this->publicRow($row, $entry, $ann);
        }, $rows));
    }

    // ------------------------------------------------------------ file/card sync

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
                    unset($row['komentar_comment_id']);
                }
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * Buat/segarkan kartu otomatis dari anotasi mahasiswa pada draf.
     * Relink ke baris lama HANYA lewat row_id eksplisit yang valid.
     */
    public function autoCreateCardForAnnotation(
        LogbookEntry $entry,
        PdfComment $comment,
        ?string $kategori = null,
        ?string $explicitRowId = null
    ): array {
        $rows = array_values(array_filter($entry->riwayat_perbaikan ?? [], 'is_array'));
        $text = (string) $comment->comment;
        $targetIndex = null;

        foreach ($rows as $i => $row) {
            if ((int) ($row['anotasi_comment_id'] ?? 0) === (int) $comment->id) {
                $targetIndex = $i;
                break;
            }
        }

        if ($targetIndex === null && $explicitRowId !== null && trim($explicitRowId) !== '') {
            foreach ($rows as $i => $row) {
                if ((string) ($row['row_id'] ?? '') === $explicitRowId) {
                    $targetIndex = $i;
                    break;
                }
            }
            if ($targetIndex === null) {
                throw ValidationException::withMessages(['row_id' => 'Baris yang ditunjuk tidak ditemukan pada entri ini.']);
            }
            if (! empty($rows[$targetIndex]['anotasi_comment_id'])) {
                throw ValidationException::withMessages(['row_id' => 'Baris sudah tertaut ke anotasi lain.']);
            }
            $legacyLink = (int) ($rows[$targetIndex]['komentar_comment_id'] ?? 0);
            if ($legacyLink > 0) {
                $linked = PdfComment::with('user')->find($legacyLink);
                if ($linked && in_array((int) $linked->user_id, $this->memberIds($entry), true)
                    && ! ($linked->user?->isDosen() ?? false)) {
                    throw ValidationException::withMessages(['row_id' => 'Baris sudah tertaut ke anotasi lain.']);
                }
            }
        }

        if ($targetIndex !== null) {
            $row = $rows[$targetIndex];
        } else {
            $row = [
                'row_id' => (string) Str::uuid(),
                'komentar_dosen' => '',
                'perbaikan' => $text,
            ];
        }
        $row['row_id'] ??= (string) Str::uuid();
        $row['anotasi_comment_id'] = (int) $comment->id;
        if ($targetIndex === null || trim((string) ($row['perbaikan'] ?? '')) === '') {
            $row['perbaikan'] = $text;
        }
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

    public function filterCommentsForVersion($query, LogbookEntry $entry, ?int $version = null, string $fileType = PdfComment::FILE_TYPE_DRAFT)
    {
        if ($fileType !== PdfComment::FILE_TYPE_DRAFT) {
            return $query;
        }
        $target = $version !== null && $version >= 1 ? $version : $this->currentFileVersion($entry);
        if ($target === 1) {
            return $query->where(function ($q) {
                $q->where('file_version', 1)->orWhereNull('file_version');
            });
        }

        return $query->where('file_version', $target);
    }

    public function fail(string $message): never
    {
        throw ValidationException::withMessages(['riwayat_perbaikan' => $message]);
    }
}
