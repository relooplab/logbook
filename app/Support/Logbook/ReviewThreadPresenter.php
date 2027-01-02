<?php

namespace App\Support\Logbook;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewAssessment;
use App\Models\LogbookReviewPoint;
use App\Models\LogbookReviewRequest;
use App\Models\PdfComment;
use App\Services\Logbook\LogbookEvidenceService;
use Illuminate\Support\Collection;

/**
 * Menyusun daftar kartu utas review dosen dari data yang sudah dimuat
 * ReviewRoundService::projection(). Tidak menjalankan query per kartu.
 */
class ReviewThreadPresenter
{
    private const KIND_ORDER = [
        'permintaan' => 0,
        'permintaan_lama' => 1,
        'catatan_mahasiswa' => 2,
    ];

    private const STATUS_MAP = [
        LogbookReviewAssessment::DECISION_TERIMA => 'selesai',
        LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN => 'masuk_revisi',
        LogbookReviewAssessment::DECISION_CATATAN => 'catatan',
    ];

    public function __construct(private LogbookEvidenceService $evidence)
    {
    }

    /**
     * @param  array<string,mixed>  $ctx
     * @return array{threads:array<int,array<string,mixed>>,thread_counts:array<string,int>}
     */
    public function build(array $ctx): array
    {
        $viewer = $ctx['viewer'] ?? null;
        if (! $viewer && isset($ctx['viewer_id'])) {
            $viewer = \App\Models\User::find((int) $ctx['viewer_id']);
        }
        $publication = app(\App\Services\Logbook\PdfCommentPublicationService::class);
        if ($viewer && ! $publication->canSeeUnpublished($viewer, $ctx['entry'] ?? null)) {
            if (($ctx['comments'] ?? null) instanceof Collection) {
                $ctx['comments'] = $ctx['comments']->filter(
                    fn ($comment) => $comment instanceof PdfComment && $publication->canSeeComment($comment, $viewer)
                );
            }
            if (is_array($ctx['rows_by_entry'] ?? null)) {
                foreach ($ctx['rows_by_entry'] as $entryKey => $entryRows) {
                    if (is_array($entryRows)) {
                        $ctx['rows_by_entry'][$entryKey] = $publication->rowsForViewer($entryRows, $viewer, $ctx['entry'] ?? null);
                    }
                }
            }
            if (($ctx['source_requests'] ?? null) instanceof Collection) {
                $ctx['source_requests'] = $ctx['source_requests']
                    ->filter(fn ($request) => $request instanceof LogbookReviewRequest && $request->published_at !== null)
                    ->values();
            }
            if (($ctx['requests_by_point'] ?? null) instanceof Collection) {
                $ctx['requests_by_point'] = $ctx['requests_by_point']->map(
                    fn ($group) => collect($group)
                        ->filter(fn ($request) => $request instanceof LogbookReviewRequest && $request->published_at !== null)
                        ->values()
                );
            }
        }

        /** @var LogbookEntry $entry */
        $entry = $ctx['entry'];
        $entryId = (int) $entry->id;
        $viewerId = (int) $ctx['viewer_id'];
        $rowsByEntry = $ctx['rows_by_entry'] ?? [];
        $currentRows = array_values(array_filter($rowsByEntry[$entryId] ?? [], 'is_array'));
        $pointsBySource = $ctx['points_by_source_comment'] ?? [];
        $assessmentsByPoint = $ctx['current_assessments_by_point'] ?? collect();

        $collected = [];
        $sequence = 0;

        // 1) Permintaan dari induk pada siklus yang ditanggapi.
        foreach (($ctx['source_requests'] ?? collect()) as $request) {
            if (! $request instanceof LogbookReviewRequest) {
                continue;
            }
            [$answers, $answerKeys] = $this->answersForRequest($request, $currentRows, $entry, $ctx);
            if ($request->kind !== LogbookReviewRequest::KIND_PERBAIKAN && $answers === []) {
                continue;
            }

            $payload = $ctx['request_payloads'][(int) $request->id] ?? null;
            $requestObject = $this->requestObject($request, $payload);
            $pointId = (int) $request->point_id;
            [$status, $own, $other] = $this->assessmentState($pointId, $viewerId, $assessmentsByPoint);
            $referenceKey = [(int) $request->logbook_entry_id, 1, (int) $request->id];
            $history = $this->buildHistory($pointId, $referenceKey, $answerKeys, (int) $request->id, $ctx);

            $card = [
                'key' => 'request-'.$request->id,
                'kind' => 'permintaan',
                'is_general' => (bool) ($payload['is_general'] ?? false),
                'status' => $status,
                'assessable' => true,
                'target' => ['review_request_id' => (int) $request->id],
                'point_id' => $pointId,
                'request' => $requestObject,
                'answers' => $answers,
                'history' => $history,
                'own_assessment' => $own,
                'other_decision' => $other,
            ];
            $collected[] = [
                'card' => $card,
                'type' => self::KIND_ORDER['permintaan'],
                'page' => $requestObject['page_number'] ?? ($answers[0]['page_number'] ?? null),
                'order' => $sequence++,
            ];
        }

        // 2) Permintaan lama: tepat satu kartu memuat semua baris entry ini.
        if (! empty($ctx['legacy_request']) && $ctx['source_entry'] instanceof LogbookEntry) {
            $source = $ctx['source_entry'];
            $answers = [];
            $answerKeys = [];
            foreach ($currentRows as $index => $row) {
                if (trim((string) ($row['perbaikan'] ?? '')) === '') {
                    continue;
                }
                $answers[] = $this->answerForRow($row, $index, $entry, $ctx);
                $answerKeys[$entryId.':'.$index] = true;
            }

            [$anchorId, $point] = $this->legacyAnchor($currentRows, $entry, $ctx, $pointsBySource);
            $assessable = $anchorId !== null;
            $pointId = $point?->id ? (int) $point->id : null;
            [$status, $own, $other] = $this->assessmentState($pointId, $viewerId, $assessmentsByPoint);
            $legacyInfo = $ctx['legacy_info'] ?? [];
            $requestObject = [
                'text' => (string) ($source->feedback_dosen ?? ''),
                'instruction' => null,
                'author_id' => isset($legacyInfo['author_id']) && $legacyInfo['author_id'] !== null
                    ? (int) $legacyInfo['author_id'] : null,
                'author_name' => $legacyInfo['author_name'] ?? null,
                'at' => $source->reviewed_at?->toIso8601String(),
                'entry_id' => (int) $source->id,
                'page_number' => null,
                'location' => null,
            ];
            $referenceKey = [(int) $source->id, 1, PHP_INT_MAX];
            $history = $pointId
                ? $this->buildHistory($pointId, $referenceKey, $answerKeys, null, $ctx)
                : [];

            $card = [
                'key' => 'legacy-'.(int) $source->id,
                'kind' => 'permintaan_lama',
                'is_general' => false,
                'status' => $status,
                'assessable' => $assessable,
                'target' => $assessable ? ['source_comment_id' => (int) $anchorId] : null,
                'point_id' => $pointId,
                'request' => $requestObject,
                'answers' => $answers,
                'history' => $history,
                'own_assessment' => $own,
                'other_decision' => $other,
            ];
            $collected[] = [
                'card' => $card,
                'type' => self::KIND_ORDER['permintaan_lama'],
                'page' => $answers[0]['page_number'] ?? null,
                'order' => $sequence++,
            ];
        }

        // 3) Catatan mahasiswa: baris bebas pada entry yang bukan permintaan lama.
        $isLegacyEntry = (bool) ($ctx['has_legacy_request'] ?? $ctx['legacy_request'] ?? false);
        if (! $isLegacyEntry) {
            foreach ($currentRows as $index => $row) {
                if (! empty($row['review_request_id']) || ! empty($row['point_id'])) {
                    continue;
                }
                if (trim((string) ($row['perbaikan'] ?? '')) === '') {
                    continue;
                }
                $answer = $this->answerForRow($row, $index, $entry, $ctx);
                $annId = $answer['annotation_id'];
                $anchorId = null;
                if ($annId !== null) {
                    $comment = $ctx['comments']->get($annId);
                    if ($comment && $this->evidence->isStudentAnnotationValid(
                        $comment,
                        $entry,
                        $ctx['member_ids_by_entry'][$entryId] ?? []
                    )) {
                        $anchorId = (int) $annId;
                    }
                }
                $point = $anchorId !== null ? ($pointsBySource[$anchorId] ?? null) : null;
                $pointId = $point ? (int) $point->id : null;
                $assessable = $anchorId !== null;
                [$status, $own, $other] = $this->assessmentState($pointId, $viewerId, $assessmentsByPoint);
                $rowId = isset($row['row_id']) && trim((string) $row['row_id']) !== ''
                    ? (string) $row['row_id'] : (string) ($index + 1);
                $answerKeys = [$entryId.':'.$index => true];
                $referenceKey = [$entryId, 0, $index];
                $history = $pointId
                    ? $this->buildHistory($pointId, $referenceKey, $answerKeys, null, $ctx)
                    : [];

                $card = [
                    'key' => 'note-'.$rowId,
                    'kind' => 'catatan_mahasiswa',
                    'is_general' => false,
                    'status' => $status,
                    'assessable' => $assessable,
                    'target' => $assessable ? ['source_comment_id' => (int) $anchorId] : null,
                    'point_id' => $pointId,
                    'request' => null,
                    'answers' => [$answer],
                    'history' => $history,
                    'own_assessment' => $own,
                    'other_decision' => $other,
                ];
                $collected[] = [
                    'card' => $card,
                    'type' => self::KIND_ORDER['catatan_mahasiswa'],
                    'page' => $answer['page_number'],
                    'order' => $sequence++,
                ];
            }
        }

        usort($collected, function (array $a, array $b): int {
            if ($a['type'] !== $b['type']) {
                return $a['type'] <=> $b['type'];
            }
            if ($a['page'] === null && $b['page'] !== null) {
                return 1;
            }
            if ($a['page'] !== null && $b['page'] === null) {
                return -1;
            }
            if ($a['page'] !== null && $b['page'] !== null && $a['page'] !== $b['page']) {
                return $a['page'] <=> $b['page'];
            }

            return $a['order'] <=> $b['order'];
        });

        $threads = array_map(fn (array $item) => $item['card'], $collected);
        $counts = [
            'total' => count($threads),
            'perlu_ditinjau' => 0,
            'masuk_revisi' => 0,
            'selesai' => 0,
            'catatan' => 0,
        ];
        foreach ($threads as $card) {
            if ($card['status'] === 'perlu_ditinjau') {
                if ($card['assessable']) {
                    $counts['perlu_ditinjau']++;
                }
                continue;
            }
            if (isset($counts[$card['status']])) {
                $counts[$card['status']]++;
            }
        }

        return ['threads' => $threads, 'thread_counts' => $counts];
    }

    /**
     * @return array{0:array<int,array>,1:array<string,bool>}
     */
    private function answersForRequest(LogbookReviewRequest $request, array $rows, LogbookEntry $entry, array $ctx): array
    {
        $answers = [];
        $keys = [];
        foreach ($rows as $index => $row) {
            if (! $this->rowMatchesRequest($row, $request)) {
                continue;
            }
            $answers[] = $this->answerForRow($row, $index, $entry, $ctx);
            $keys[(int) $entry->id.':'.$index] = true;
        }

        return [$answers, $keys];
    }

    private function rowMatchesRequest(array $row, LogbookReviewRequest $request): bool
    {
        $requestId = (int) ($row['review_request_id'] ?? 0);
        if ($requestId > 0) {
            return $requestId === (int) $request->id;
        }
        $pointId = (int) ($row['point_id'] ?? 0);

        return $pointId > 0 && $pointId === (int) $request->point_id;
    }

    private function answerForRow(array $row, int $index, LogbookEntry $entry, array $ctx): array
    {
        $entryId = (int) $entry->id;
        $annId = isset($row['anotasi_comment_id']) && (int) $row['anotasi_comment_id'] > 0
            ? (int) $row['anotasi_comment_id'] : null;
        $ann = $annId !== null ? ($ctx['comments']->get($annId) ?? null) : null;
        $memberIds = $ctx['member_ids_by_entry'][$entryId] ?? [];
        $tautanValid = $ann && $this->evidence->isStudentAnnotationValid($ann, $entry, $memberIds);
        $at = $entry->submitted_at?->toIso8601String() ?? $ann?->created_at?->toIso8601String();
        $location = null;
        if ($tautanValid && $ann && $ann->pos_x !== null && $ann->pos_y !== null
            && $ann->x2 !== null && $ann->y2 !== null) {
            $location = [
                'x1' => (float) $ann->pos_x,
                'y1' => (float) $ann->pos_y,
                'x2' => (float) $ann->x2,
                'y2' => (float) $ann->y2,
            ];
        }
        $dosenText = trim((string) ($row['komentar_dosen'] ?? '')) !== ''
            ? (string) $row['komentar_dosen'] : null;
        if ($dosenText !== null) {
            $viewer = $ctx['viewer'] ?? null;
            $sourceId = (int) ($row['komentar_comment_id'] ?? 0);
            if ($sourceId > 0 && $viewer && ! app(\App\Services\Logbook\PdfCommentPublicationService::class)->canSeeUnpublished($viewer, $ctx['entry'] ?? null)) {
                $source = $ctx['comments']->get($sourceId);
                if (! $source || ! $source->isVisibleTo($viewer)) {
                    $dosenText = null;
                }
            }
        }

        return [
            'row_id' => isset($row['row_id']) && trim((string) $row['row_id']) !== '' ? (string) $row['row_id'] : null,
            'text' => (string) ($row['perbaikan'] ?? ''),
            'author_name' => $ann?->user?->name ?: ($ctx['owner_name'] ?? ''),
            'at' => $at,
            'annotation_id' => $annId,
            'page_number' => $tautanValid && $ann && $ann->page_number !== null ? (int) $ann->page_number : null,
            'location' => $location,
            'claim' => LogbookEntry::perbaikanStatus($row),
            'dosen_text' => $dosenText,
        ];
    }

    /**
     * @return array{0:?int,1:?LogbookReviewPoint}
     */
    private function legacyAnchor(array $rows, LogbookEntry $entry, array $ctx, array $pointsBySource): array
    {
        $memberIds = $ctx['member_ids_by_entry'][(int) $entry->id] ?? [];
        $eligible = [];
        foreach ($rows as $index => $row) {
            $annId = (int) ($row['anotasi_comment_id'] ?? 0);
            if ($annId <= 0 || isset($eligible[$annId])) {
                continue;
            }
            if (trim((string) ($row['perbaikan'] ?? '')) === '') {
                continue;
            }
            if (! empty($row['review_request_id']) || ! empty($row['point_id'])) {
                continue;
            }
            $comment = $ctx['comments']->get($annId);
            if (! $comment || ! $this->evidence->isStudentAnnotationValid($comment, $entry, $memberIds)) {
                continue;
            }
            $eligible[$annId] = $index;
        }
        foreach ($eligible as $annId => $index) {
            if (isset($pointsBySource[$annId])) {
                return [(int) $annId, $pointsBySource[$annId]];
            }
        }
        if ($eligible !== []) {
            $first = (int) array_key_first($eligible);

            return [$first, null];
        }

        return [null, null];
    }

    /**
     * @return array{0:string,1:?array,2:?string}
     */
    private function assessmentState(?int $pointId, int $viewerId, Collection $assessmentsByPoint): array
    {
        if ($pointId === null) {
            return ['perlu_ditinjau', null, null];
        }
        $list = collect($assessmentsByPoint->get($pointId) ?? []);
        $own = $list->where('reviewer_id', $viewerId)->sortByDesc('id')->first();
        $others = $list->where('reviewer_id', '!=', $viewerId);
        $otherDecision = null;
        if ($others->contains(fn ($a) => $a->decision === LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN)) {
            $otherDecision = LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN;
        } elseif ($others->contains(fn ($a) => $a->decision === LogbookReviewAssessment::DECISION_TERIMA)) {
            $otherDecision = LogbookReviewAssessment::DECISION_TERIMA;
        }
        $status = $own ? (self::STATUS_MAP[$own->decision] ?? 'perlu_ditinjau') : 'perlu_ditinjau';

        return [$status, $own ? $this->ownAssessmentPayload($own) : null, $otherDecision];
    }

    private function ownAssessmentPayload(LogbookReviewAssessment $assessment): array
    {
        return [
            'id' => (int) $assessment->id,
            'entry_id' => (int) $assessment->logbook_entry_id,
            'point_id' => (int) $assessment->point_id,
            'review_request_id' => $assessment->review_request_id !== null ? (int) $assessment->review_request_id : null,
            'cycle' => (int) $assessment->cycle,
            'decision' => $assessment->decision,
            'source_comment_id' => $assessment->source_comment_id !== null ? (int) $assessment->source_comment_id : null,
            'saved_at' => $assessment->updated_at?->toIso8601String(),
            'note' => $assessment->note,
            'reviewer_id' => (int) $assessment->reviewer_id,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function requestObject(LogbookReviewRequest $request, ?array $payload): array
    {
        if (is_array($payload)) {
            return [
                'text' => $payload['text'] ?? (string) $request->text_snapshot,
                'instruction' => $payload['instruction'] ?? $request->instruction,
                'author_id' => $payload['author_id'] ?? ($request->author_id ? (int) $request->author_id : null),
                'author_name' => $payload['author_name'] ?? ($request->author_name ?: null),
                'at' => $payload['published_at'] ?? $request->published_at?->toIso8601String(),
                'entry_id' => $payload['source_entry_id'] ?? (int) ($request->source_entry_id ?: $request->logbook_entry_id),
                'page_number' => $payload['page_number'] ?? ($request->page_number !== null ? (int) $request->page_number : null),
                'location' => $payload['location'] ?? null,
            ];
        }

        return [
            'text' => (string) $request->text_snapshot,
            'instruction' => $request->instruction,
            'author_id' => $request->author_id ? (int) $request->author_id : null,
            'author_name' => $request->author_name ?: null,
            'at' => $request->published_at?->toIso8601String(),
            'entry_id' => (int) ($request->source_entry_id ?: $request->logbook_entry_id),
            'page_number' => $request->page_number !== null ? (int) $request->page_number : null,
            'location' => $request->location,
        ];
    }

    /**
     * Riwayat permintaan dan jawaban terdahulu dari poin yang sama.
     *
     * @param  array<int,int>  $referenceKey  [entry_id, tipe(0=baris,1=permintaan), urutan]
     * @return array<int,array{role:string,text:string,at:?string,entry_id:int}>
     */
    private function buildHistory(int $pointId, array $referenceKey, array $currentAnswerKeys, ?int $currentRequestId, array $ctx): array
    {
        $point = $ctx['points_by_id']->get($pointId) ?? null;
        if (! $point) {
            return [];
        }
        $events = [];
        $seenRowKeys = [];
        $entries = $ctx['entries'];
        $rowsByEntry = $ctx['rows_by_entry'] ?? [];
        $requestsByPoint = $ctx['requests_by_point'] ?? collect();
        $pointRequests = collect($requestsByPoint->get($pointId) ?? []);
        $requestIds = $pointRequests->pluck('id')->map(fn ($id) => (int) $id)->all();
        $anchorId = $point->source_comment_id ? (int) $point->source_comment_id : null;
        $isStudentAnchor = $anchorId !== null
            && (($ctx['point_anchors'][$pointId]['is_student'] ?? false) === true);

        $rowEvent = function (int $entryId, int $index, array $row) use ($ctx, &$events, &$seenRowKeys): void {
            $entry = $ctx['entries']->get($entryId);
            if (! $entry instanceof LogbookEntry) {
                return;
            }
            $rowKey = $entryId.':'.$index;
            if (isset($seenRowKeys[$rowKey])) {
                return;
            }
            $seenRowKeys[$rowKey] = true;
            $text = (string) ($row['perbaikan'] ?? '');
            if (trim($text) === '') {
                return;
            }
            $annId = isset($row['anotasi_comment_id']) && (int) $row['anotasi_comment_id'] > 0
                ? (int) $row['anotasi_comment_id'] : null;
            $ann = $annId !== null ? ($ctx['comments']->get($annId) ?? null) : null;
            $at = $entry->submitted_at?->toIso8601String() ?? $ann?->created_at?->toIso8601String();
            $events[] = [
                'sort' => [$entryId, 0, $index],
                'role' => 'mahasiswa',
                'text' => $text,
                'at' => $at,
                'entry_id' => $entryId,
                '_row_key' => $rowKey,
            ];
        };

        $isLegacyPoint = $isStudentAnchor
            && (($ctx['point_anchors'][$pointId]['is_legacy'] ?? false) === true);

        // Catatan asli mahasiswa adalah butir pertama untuk poin berjangkar mahasiswa.
        if ($isLegacyPoint) {
            // Permintaan lama memakai satu poin untuk semua jawaban di entri asal.
            $originEntryId = $point->origin_entry_id ? (int) $point->origin_entry_id : 0;
            if ($originEntryId > 0) {
                foreach (($rowsByEntry[$originEntryId] ?? []) as $index => $row) {
                    if (! is_array($row)) {
                        continue;
                    }
                    $rowPoint = (int) ($row['point_id'] ?? 0);
                    if ($rowPoint > 0 && $rowPoint !== $pointId) {
                        continue;
                    }
                    $rowRequest = (int) ($row['review_request_id'] ?? 0);
                    if ($rowRequest > 0 && ! in_array($rowRequest, $requestIds, true)) {
                        continue;
                    }
                    $rowEvent($originEntryId, (int) $index, $row);
                }
            }
        } elseif ($isStudentAnchor && $point->origin_entry_id) {
            $originEntryId = (int) $point->origin_entry_id;
            foreach (($rowsByEntry[$originEntryId] ?? []) as $index => $row) {
                if ((int) ($row['anotasi_comment_id'] ?? 0) === $anchorId) {
                    $rowEvent($originEntryId, (int) $index, $row);
                    break;
                }
            }
        }
        if ($isStudentAnchor && ! $isLegacyPoint) {
            // Bila origin tidak sama dengan entry komentar jangkar, cari di entry lain yang terlihat.
            $anchorEntryId = $ctx['comments']->get($anchorId)?->logbook_entry_id;
            if ($anchorEntryId) {
                $anchorEntryId = (int) $anchorEntryId;
                foreach (($rowsByEntry[$anchorEntryId] ?? []) as $index => $row) {
                    if ((int) ($row['anotasi_comment_id'] ?? 0) === $anchorId) {
                        $rowEvent($anchorEntryId, (int) $index, $row);
                        break;
                    }
                }
            }
        }

        // Permintaan terdahulu pada poin yang sama.
        foreach ($pointRequests as $request) {
            if ((int) $request->id === $currentRequestId) {
                continue;
            }
            $events[] = [
                'sort' => [(int) $request->logbook_entry_id, 1, (int) $request->id],
                'role' => 'dosen',
                'text' => (string) $request->text_snapshot,
                'at' => $request->published_at?->toIso8601String(),
                'entry_id' => (int) $request->logbook_entry_id,
                '_request_id' => (int) $request->id,
            ];
        }

        // Jawaban terdahulu yang terikat poin/permintaan poin ini.
        foreach ($entries as $entryId => $entry) {
            if (! $entry instanceof LogbookEntry) {
                continue;
            }
            foreach (($rowsByEntry[(int) $entryId] ?? []) as $index => $row) {
                if (! is_array($row)) {
                    continue;
                }
                $rowPoint = (int) ($row['point_id'] ?? 0);
                $rowRequest = (int) ($row['review_request_id'] ?? 0);
                if ($rowPoint > 0 && $rowPoint !== $pointId) {
                    continue;
                }
                if ($rowRequest > 0 && ! in_array($rowRequest, $requestIds, true)) {
                    continue;
                }
                $belongs = $rowPoint === $pointId
                    || ($rowRequest > 0 && in_array($rowRequest, $requestIds, true));
                if (! $belongs) {
                    continue;
                }
                $rowEvent((int) $entryId, (int) $index, $row);
            }
        }

        $history = [];
        foreach ($events as $event) {
            $rowKey = $event['_row_key'] ?? null;
            if ($rowKey !== null && isset($currentAnswerKeys[$rowKey])) {
                continue;
            }
            $cmp = $this->compareSortKeys($event['sort'], $referenceKey);
            if ($cmp >= 0) {
                continue;
            }
            $history[] = $event;
        }

        usort($history, function (array $a, array $b): int {
            return $this->compareSortKeys($a['sort'], $b['sort']);
        });

        $deduped = [];
        $seen = [];
        foreach ($history as $event) {
            $key = isset($event['_row_key'])
                ? 'row|'.$event['_row_key']
                : 'request|'.(int) ($event['_request_id'] ?? 0);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $deduped[] = [
                'role' => $event['role'],
                'text' => $event['text'],
                'at' => $event['at'],
                'entry_id' => (int) $event['entry_id'],
            ];
        }

        return $deduped;
    }

    private function compareSortKeys(array $a, array $b): int
    {
        for ($i = 0; $i < 3; $i++) {
            $left = $a[$i] ?? 0;
            $right = $b[$i] ?? 0;
            if ($left !== $right) {
                return $left <=> $right;
            }
        }

        return 0;
    }
}
