<?php

namespace App\Support\Logbook;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewPoint;
use App\Models\PdfComment;
use App\Models\User;
use App\Services\Logbook\LogbookEvidenceService;
use App\Services\Logbook\ReviewRoundService;

/**
 * Data aman untuk viewer PDF mahasiswa: penanda baca saja dan daftar
 * permintaan dosen yang sudah terbit. Aturan permintaan diambil dari
 * ReviewRoundService::projection() tanpa aturan baru; penilaian draf dan
 * catatan internal reviewer tidak pernah dikirim ke sini.
 */
class StudentPdfViewerPresenter
{
    public function __construct(
        private ReviewRoundService $rounds,
        private LogbookEvidenceService $evidence,
    ) {
    }

    /**
     * @return array{readOnly:bool,requests:array<int,array<string,mixed>>}
     */
    public function configFor(LogbookEntry $entry, User $viewer): array
    {
        $entry = $entry->fresh() ?? $entry;

        $isStudent = $viewer->isMahasiswa() && ! $viewer->isDosen() && ! $viewer->isAdmin();
        $canAnnotate = $viewer->can('update', $entry)
            && $entry->isEditable()
            && $entry->submitted_at === null;
        $readOnly = $isStudent && ! $canAnnotate;

        return [
            'readOnly' => $readOnly,
            'requests' => $isStudent ? $this->publishedRequests($entry, $viewer) : [],
        ];
    }

    /**
     * Permintaan terbit untuk konteks entri ini, diambil dari proyeksi
     * mahasiswa (tanpa bagian review privat). Draf penilaian tidak punya
     * baris LogbookReviewRequest sehingga tidak pernah ikut.
     *
     * @return array<int,array<string,mixed>>
     */
    private function publishedRequests(LogbookEntry $entry, User $viewer): array
    {
        $projection = $this->rounds->projection($entry, $viewer);
        $points = is_array($projection['points'] ?? null) ? $projection['points'] : [];

        $all = [];
        foreach ($points as $point) {
            if (! is_array($point) || ! is_array($point['requests'] ?? null)) {
                continue;
            }
            foreach ($point['requests'] as $request) {
                if (! is_array($request)) {
                    continue;
                }
                $id = (int) ($request['id'] ?? 0);
                if ($id <= 0 || isset($all[$id])) {
                    continue;
                }
                $all[$id] = ['point' => $point, 'request' => $request];
            }
        }

        $cycle = $this->rounds->cycle($entry);
        $source = $this->rounds->obligationEntry($entry);
        $sourceCycle = $source ? $this->rounds->obligationCycle($entry, $source) : null;

        $own = array_filter($all, function (array $item) use ($entry, $cycle): bool {
            $request = $item['request'];

            return (int) ($request['entry_id'] ?? 0) === (int) $entry->id
                && (int) ($request['cycle'] ?? 0) === (int) $cycle;
        });
        $fromSource = $source === null ? [] : array_filter($all, function (array $item) use ($source, $sourceCycle): bool {
            $request = $item['request'];

            return (int) ($request['entry_id'] ?? 0) === (int) $source->id
                && (int) ($request['cycle'] ?? 0) === (int) $sourceCycle;
        });
        $selected = $own !== [] ? $own : $fromSource;

        $payloads = $this->mapRequests(array_values($selected), $entry);

        if ($payloads === [] && $this->rounds->hasLegacyRequest($entry)) {
            $legacySource = $this->rounds->obligationEntry($entry);
            $text = trim((string) ($legacySource?->feedback_dosen ?? ''));
            if ($legacySource && $text !== '') {
                $payloads[] = [
                    'id' => null,
                    'point_id' => null,
                    'text' => $text,
                    'instruction' => null,
                    'author_name' => $legacySource->reviewDosen()?->name,
                    'page_number' => null,
                    'location' => null,
                    'location_available' => false,
                    'is_general' => true,
                    'student_note' => null,
                    'source_entry_id' => (int) $legacySource->id,
                    'source_comment_id' => null,
                    'published_at' => $legacySource->reviewed_at?->toIso8601String(),
                    'legacy' => true,
                ];
            }
        }

        return array_values($payloads);
    }

    /**
     * @param  array<int,array{point:array<string,mixed>,request:array<string,mixed>}>  $selected
     * @return array<int,array<string,mixed>>
     */
    private function mapRequests(array $selected, LogbookEntry $entry): array
    {
        if ($selected === []) {
            return [];
        }

        $pointIds = [];
        foreach ($selected as $item) {
            $pointId = (int) ($item['request']['point_id'] ?? $item['point']['point_id'] ?? 0);
            if ($pointId > 0) {
                $pointIds[$pointId] = true;
            }
        }
        $pointModels = $pointIds === []
            ? collect()
            : LogbookReviewPoint::with('sourceComment.user')
                ->whereIn('id', array_keys($pointIds))
                ->get()
                ->keyBy('id');

        $out = [];
        foreach ($selected as $item) {
            $request = $item['request'];
            $point = $item['point'];
            $pointId = (int) ($request['point_id'] ?? $point['point_id'] ?? 0);
            $pointModel = $pointId > 0 ? $pointModels->get($pointId) : null;
            $studentNote = $this->studentNoteText($pointModel?->sourceComment);

            $pageRaw = $request['page_number'] ?? null;
            $page = $pageRaw !== null && $pageRaw !== '' ? (int) $pageRaw : null;
            if ($page !== null && $page < 1) {
                $page = null;
            }

            $location = $this->normalizeLocation($request['location'] ?? null);
            $author = trim((string) ($request['author_name'] ?? ''));
            if ($author === '') {
                $author = trim((string) ($request['source_author_name'] ?? ''));
            }
            $text = (string) ($request['text'] ?? '');
            $instruction = $this->visibleInstruction($request['instruction'] ?? null, $text);

            $out[] = [
                'id' => (int) ($request['id'] ?? 0),
                'point_id' => $pointId > 0 ? $pointId : null,
                'text' => $text,
                'instruction' => $instruction,
                'author_name' => $author !== '' ? $author : null,
                'page_number' => $page,
                'location' => $location,
                'location_available' => $page !== null || $location !== null,
                'is_general' => (bool) ($request['is_general'] ?? false)
                    || ($page === null && $location === null),
                'student_note' => $studentNote,
                'source_entry_id' => isset($request['source_entry_id'])
                    ? (int) $request['source_entry_id']
                    : (int) $entry->id,
                'source_comment_id' => isset($request['source_comment_id']) && $request['source_comment_id'] !== null
                    ? (int) $request['source_comment_id']
                    : null,
                'published_at' => $request['published_at'] ?? null,
                'kind' => $request['kind'] ?? null,
                'status' => $request['status'] ?? null,
            ];
        }

        return $out;
    }

    /**
     * Instruksi tampil untuk panel permintaan: buang awalan "Instruksi:"
     * berulang dan jangan ulangi teks permintaan yang sama persis.
     */
    private function visibleInstruction(mixed $instruction, string $text): ?string
    {
        $value = trim((string) $instruction);
        while (preg_match('/^Instruksi\s*:\s*/i', $value)) {
            $value = trim(preg_replace('/^Instruksi\s*:\s*/i', '', $value) ?? '');
        }
        if ($value === '' || $value === trim($text)) {
            return null;
        }

        return $value;
    }

    private function normalizeLocation(mixed $location): ?array
    {
        if (! is_array($location)) {
            return null;
        }
        foreach (['x1', 'y1', 'x2', 'y2'] as $key) {
            if (! array_key_exists($key, $location) || ! is_numeric($location[$key])) {
                return null;
            }
        }

        return [
            'x1' => (float) $location['x1'],
            'y1' => (float) $location['y1'],
            'x2' => (float) $location['x2'],
            'y2' => (float) $location['y2'],
        ];
    }

    /**
     * Catatan mahasiswa yang dirujuk poin (bila jangkar poin adalah
     * anotasi mahasiswa yang sah). Aturan sah memakai LogbookEvidenceService.
     */
    private function studentNoteText(?PdfComment $comment): ?string
    {
        if (! $comment || ! $comment->user || $comment->user->isDosen()) {
            return null;
        }
        $sourceEntry = LogbookEntry::find((int) $comment->logbook_entry_id);
        if (! $sourceEntry) {
            return null;
        }
        if (! $this->evidence->isStudentAnnotationValid(
            $comment,
            $sourceEntry,
            $this->evidence->memberIds($sourceEntry)
        )) {
            return null;
        }
        $text = trim((string) $comment->comment);

        return $text !== '' ? $text : null;
    }
}
