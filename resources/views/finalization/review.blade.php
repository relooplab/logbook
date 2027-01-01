@extends('layouts.app')

@section('title', 'Review Finalisasi')

@section('content')
@php
    $completion = app(\App\Services\TaCompletionService::class);
    $stateChip = [
        'empty' => 'bg-bg-hover text-text-secondary',
        'draft' => 'bg-bg-hover text-text-secondary',
        'submitted' => 'bg-status-pending/10 text-status-pending',
        'approved' => 'bg-status-success/10 text-status-success',
        'rejected' => 'bg-status-danger/10 text-status-danger',
        'archived' => 'bg-bg-hover text-text-secondary',
    ];
    $stateIcon = [
        'empty' => 'minus',
        'draft' => 'minus',
        'submitted' => 'clock',
        'approved' => 'circle-check',
        'rejected' => 'circle-alert',
        'archived' => 'package',
    ];
    $stateIconColor = [
        'empty' => 'text-text-secondary',
        'draft' => 'text-text-secondary',
        'submitted' => 'text-status-pending',
        'approved' => 'text-status-success',
        'rejected' => 'text-status-danger',
        'archived' => 'text-text-secondary',
    ];
    $focusRing = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';
    $tzLabel = config('app.timezone') === 'Asia/Jakarta' ? 'WIB' : (string) config('app.timezone');
    $fmtTime = fn ($dt) => $dt
        ? $dt->copy()->timezone(config('app.timezone'))->locale('id')->translatedFormat('d M Y H:i').' '.$tzLabel
        : '-';
    $fmtDate = fn ($dt) => $dt
        ? $dt->copy()->timezone(config('app.timezone'))->locale('id')->translatedFormat('d M Y')
        : null;
    $actorName = function ($decision) {
        if (! $decision) {
            return 'Dosen';
        }

        return method_exists($decision, 'actorName')
            ? $decision->actorName()
            : ($decision->user?->name ?? 'Dosen');
    };
    $actionLabels = [
        \App\Models\FinalizationDecision::ACTION_APPROVED => 'Disetujui',
        \App\Models\FinalizationDecision::ACTION_REJECTED => 'Perlu diperbaiki',
        \App\Models\FinalizationDecision::ACTION_REVISION_REQUESTED => 'Perlu diperbaiki',
        \App\Models\FinalizationDecision::ACTION_APPROVAL_WITHDRAWN => 'Persetujuan ditarik',
    ];
    $statusLabelsForBar = [
        'approved' => 'disetujui',
        'submitted' => 'menunggu keputusan',
        'rejected' => 'perlu diperbaiki',
        'draft' => 'belum dikirim',
        'empty' => 'belum dikirim',
        'archived' => 'diarsipkan',
    ];

    $oldForm = (string) old('_form', '');
    $oldFormParts = $oldForm !== '' ? explode(':', $oldForm) : [];
    $oldFormAction = $oldFormParts[0] ?? null;
    $oldFormFinalizationId = isset($oldFormParts[1]) && ctype_digit((string) $oldFormParts[1])
        ? (int) $oldFormParts[1]
        : null;
    $oldFormItem = $oldFormParts[2] ?? null;
    $isOldFormKey = fn (string $key): bool => $oldForm !== '' && $oldForm === $key;

    $groupDefs = [
        'perlu' => [
            'label' => 'Perlu dicek',
            'empty_icon' => 'circle-check-big',
            'empty_title' => 'Tidak ada yang menunggu keputusan Anda',
            'empty_body' => 'Berkas baru akan muncul di sini setelah mahasiswa mengirimkannya.',
        ],
        'mhs' => [
            'label' => 'Di mahasiswa',
            'empty_icon' => 'hourglass',
            'empty_title' => 'Tidak ada berkas di tangan mahasiswa',
            'empty_body' => 'Berkas yang Anda minta perbaikannya akan tampil di sini.',
        ],
        'selesai' => [
            'label' => 'Selesai',
            'empty_icon' => 'graduation-cap',
            'empty_title' => 'Belum ada program yang selesai',
            'empty_body' => 'Program pindah ke sini setelah semua berkas disetujui.',
        ],
    ];

    $studentRows = collect();

    foreach ($finalizations as $f) {
        $ta = $f->mahasiswaTa;
        if (! $ta) {
            continue;
        }

        $items = $f->items();
        $isFinal = $ta->isFinalFase();
        $awaiting = $f->itemsAwaiting($user);
        $awaitingLookup = array_fill_keys($awaiting, true);
        $group = count($awaiting) > 0 ? 'perlu' : ($isFinal ? 'selesai' : 'mhs');
        $approvedCount = collect($items)->filter(fn ($item) => $f->{$item.'_status'} === \App\Models\ThesisFinalization::STATUS_APPROVED)->count();
        $totalItems = count($items);
        $canSet = $completion->canSetSelesai($user, $ta);
        $complete = $completion->finalizationComplete($ta);
        $isPembimbing = $ta->isPembimbing($user);
        $archivedCount = $isFinal
            ? collect($items)->filter(fn ($item) => in_array($f->itemState($item), ['submitted', 'rejected'], true))->count()
            : 0;
        $decisions = $f->decisions
            ->sortBy(fn ($d) => (($d->created_at?->getTimestamp() ?? 0) * 1000000) + ($d->id ?? 0))
            ->values();

        $roleLabel = (int) $ta->pembimbing_1_id === (int) $user->id
            ? 'Pembimbing 1'
            : ((int) $ta->pembimbing_2_id === (int) $user->id
                ? 'Pembimbing 2'
                : ((int) $ta->penguji_1_id === (int) $user->id
                    ? 'Penguji 1'
                    : ((int) $ta->penguji_2_id === (int) $user->id ? 'Penguji 2' : 'Dosen')));

        $submittedDates = [];
        foreach ($items as $item) {
            if ($f->isDraft($item)) {
                continue;
            }
            $dt = $f->submittedAt($item);
            if ($dt) {
                $submittedDates[] = $dt;
            }
        }
        $oldestSubmitted = null;
        foreach ($submittedDates as $dt) {
            if (! $oldestSubmitted || $dt->lt($oldestSubmitted)) {
                $oldestSubmitted = $dt;
            }
        }
        $sentDate = $fmtDate($f->siap_jilid_at ?? $oldestSubmitted);

        $waitingAt = null;
        foreach ($awaiting as $awaitItem) {
            $dt = $f->submittedAt($awaitItem);
            if ($dt && (! $waitingAt || $dt->lt($waitingAt))) {
                $waitingAt = $dt;
            }
        }
        $waitingDays = $waitingAt ? max(0, (int) $waitingAt->diffInDays(now())) : null;

        $rejectedCount = collect($items)->filter(
            fn ($item) => ! $f->isDraft($item) && $f->{$item.'_status'} === \App\Models\ThesisFinalization::STATUS_REJECTED
        )->count();
        $submittedCount = collect($items)->filter(
            fn ($item) => ! $f->isDraft($item) && $f->{$item.'_status'} === \App\Models\ThesisFinalization::STATUS_SUBMITTED
        )->count();
        $hasSentItem = collect($items)->contains(fn ($item) => ! $f->isDraft($item));

        if ($isFinal) {
            $summary = $f->nilai !== null && $f->nilai !== ''
                ? 'nilai '.number_format((float) $f->nilai, 2)
                : 'nilai belum diisi';
        } elseif (count($awaiting) > 0) {
            $summary = count($awaiting).' berkas menunggu';
        } elseif ($rejectedCount > 0) {
            $summary = $rejectedCount.' berkas diperbaiki';
        } elseif ($complete || $f->allItemsApproved()) {
            $summary = 'Semua berkas disetujui, belum Selesai';
        } elseif (! $hasSentItem) {
            $summary = 'Belum ada berkas dikirim';
        } elseif ($submittedCount > 0) {
            $summary = $submittedCount.' berkas menunggu';
        } elseif ($approvedCount > 0) {
            $summary = $approvedCount.' berkas disetujui';
        } else {
            $summary = 'Belum ada berkas dikirim';
        }

        $firstAwaiting = null;
        $itemRows = [];
        foreach ($items as $item) {
            $state = $f->itemState($item);
            $isDraft = $f->isDraft($item);
            $isFile = in_array($item, \App\Models\ThesisFinalization::FILE_ITEMS, true);
            $label = $f->itemLabel($item);
            $displayLabel = $label.($isFile ? ' (PDF)' : '');
            $archived = $isFinal && ! $isDraft && in_array($state, ['submitted', 'rejected'], true);
            $isAwaiting = ! $isFinal && ! $archived && isset($awaitingLookup[$item]);
            if ($isAwaiting && $firstAwaiting === null) {
                $firstAwaiting = $item;
            }
            $isLastApproval = $isAwaiting && collect($items)->every(
                fn ($other) => $other === $item || $f->{$other.'_status'} === \App\Models\ThesisFinalization::STATUS_APPROVED
            );
            $itemApprovals = $f->approvals->where('item', $item);
            $itemDecisions = $decisions->whereIn('item', \App\Models\ThesisFinalization::historyItems($item))->values();
            $lastDecision = $itemDecisions->last();
            $lastRejectedDecision = $itemDecisions
                ->whereIn('action', [
                    \App\Models\FinalizationDecision::ACTION_REJECTED,
                    \App\Models\FinalizationDecision::ACTION_REVISION_REQUESTED,
                ])
                ->last();
            $fallbackApproval = $itemApprovals
                ->whereIn('status', ['approved', 'rejected'])
                ->sortByDesc(fn ($a) => (($a->updated_at?->getTimestamp() ?? 0) * 1000000) + ($a->id ?? 0))
                ->first();
            $fallbackDeciderName = $fallbackApproval?->pembimbing?->name
                ?? (in_array($state, ['approved', 'rejected'], true) && $itemApprovals->isNotEmpty() ? 'Dosen' : null);
            $deciderName = $lastDecision ? $actorName($lastDecision) : $fallbackDeciderName;
            $deciderAt = $lastDecision?->created_at ?? $fallbackApproval?->updated_at;
            $approverId = null;
            if ($state === 'approved') {
                $approvedDecision = $itemDecisions
                    ->where('action', \App\Models\FinalizationDecision::ACTION_APPROVED)
                    ->last();
                $approverId = $approvedDecision?->user_id
                    ?? $f->{$item.'_approved_by_id'}
                    ?? $itemApprovals->where('status', 'approved')->sortByDesc(fn ($a) => (($a->updated_at?->getTimestamp() ?? 0) * 1000000) + ($a->id ?? 0))->first()?->pembimbing_id;
            }
            $until = $state === 'approved' ? $f->reopenUntil($item) : null;
            $canReopen = $state === 'approved' && $f->canReopen($user, $item);
            $isOwnApproval = $approverId !== null && (int) $approverId === (int) $user->id;

            $chipState = $archived ? 'archived' : ($isDraft ? 'draft' : $state);
            $chipLabel = $archived
                ? 'Diarsipkan'
                : ($isDraft
                    ? 'Belum dikirim'
                    : match ($state) {
                        'submitted' => 'Menunggu keputusan',
                        'approved' => 'Disetujui',
                        'rejected' => 'Perlu diperbaiki',
                        default => 'Belum dikirim',
                    });
            $tabState = $isDraft ? 'draft' : ($archived ? 'archived' : $state);
            $segmentState = $isDraft ? 'draft' : ($archived ? 'archived' : $state);
            $segmentClass = match ($segmentState) {
                'approved' => 'bg-status-success',
                'submitted' => 'bg-status-pending',
                'rejected' => 'bg-status-danger',
                default => 'bg-border',
            };
            $segmentLabel = $statusLabelsForBar[$segmentState] ?? 'belum dikirim';
            $formKeyApprove = "approve:{$f->id}:{$item}";
            $formKeyReject = "reject:{$f->id}:{$item}";
            $formKeyUnlock = "unlock:{$f->id}:{$item}";
            $formKeyWithdraw = "withdraw-approval:{$f->id}:{$item}";

            $itemRows[] = [
                'item' => $item,
                'state' => $state,
                'is_draft' => $isDraft,
                'is_file' => $isFile,
                'label' => $label,
                'display_label' => $displayLabel,
                'archived' => $archived,
                'is_awaiting' => $isAwaiting,
                'is_last_approval' => $isLastApproval,
                'chip_state' => $chipState,
                'chip_label' => $chipLabel,
                'tab_state' => $tabState,
                'tab_icon' => $stateIcon[$tabState] ?? 'minus',
                'tab_icon_color' => $stateIconColor[$tabState] ?? 'text-text-secondary',
                'segment_state' => $segmentState,
                'segment_class' => $segmentClass,
                'segment_label' => $segmentLabel,
                'decider_name' => $deciderName,
                'decider_at' => $deciderAt,
                'last_rejected_decision' => $lastRejectedDecision,
                'last_decision' => $lastDecision,
                'item_approvals' => $itemApprovals,
                'item_decisions' => $itemDecisions,
                'until' => $until,
                'can_reopen' => $canReopen,
                'can_withdraw' => $f->canWithdrawApproval($user, $item),
                'form_key_withdraw' => $formKeyWithdraw,
                'is_old_withdraw' => $isOldFormKey($formKeyWithdraw),
                'is_own_approval' => $isOwnApproval,
                'form_key_approve' => $formKeyApprove,
                'form_key_reject' => $formKeyReject,
                'form_key_unlock' => $formKeyUnlock,
                'is_old_approve' => $isOldFormKey($formKeyApprove),
                'is_old_reject' => $isOldFormKey($formKeyReject),
                'is_old_unlock' => $isOldFormKey($formKeyUnlock),
            ];
        }

        $barAria = 'Status berkas: '.collect($itemRows)->map(fn ($r) => $r['label'].' '.$r['segment_label'])->implode('; ').'.';
        $formKeyApproveAll = "approve-all:{$f->id}:all";
        $formKeyNilai = "nilai:{$f->id}:nilai";
        $formKeySelesai = "selesai:{$f->id}:selesai";
        $formKeyBatalSelesai = "batal-selesai:{$f->id}:selesai";

        $approvingAllAwaitingCompletes = count($awaiting) > 0 && collect($items)->every(
            fn ($item) => $f->{$item.'_status'} === \App\Models\ThesisFinalization::STATUS_APPROVED || isset($awaitingLookup[$item])
        );
        $showCompleteNotice = $approvingAllAwaitingCompletes && $completion->canAutoComplete($ta);
        $nilaiKosong = $f->nilai === null || $f->nilai === '';
        $dialogLabels = collect($itemRows)->where('is_awaiting', true)->pluck('label')->values()->all();

        $studentRows->push([
            'f' => $f,
            'ta' => $ta,
            'id' => (int) $f->id,
            'group' => $group,
            'is_final' => $isFinal,
            'items' => $itemRows,
            'awaiting' => $awaiting,
            'first_awaiting' => $firstAwaiting,
            'approved_count' => $approvedCount,
            'total_items' => $totalItems,
            'can_set' => $canSet,
            'complete' => $complete,
            'is_pembimbing' => $isPembimbing,
            'archived_count' => $archivedCount,
            'role_label' => $roleLabel,
            'sent_date' => $sentDate,
            'waiting_days' => $waitingDays,
            'summary' => $summary,
            'bar_aria' => $barAria,
            'show_complete_notice' => $showCompleteNotice,
            'nilai_kosong' => $nilaiKosong,
            'dialog_labels' => $dialogLabels,
            'form_key_approve_all' => $formKeyApproveAll,
            'form_key_nilai' => $formKeyNilai,
            'form_key_selesai' => $formKeySelesai,
            'form_key_batal_selesai' => $formKeyBatalSelesai,
            'is_old_approve_all' => $isOldFormKey($formKeyApproveAll),
            'is_old_nilai' => $isOldFormKey($formKeyNilai),
            'is_old_selesai' => $isOldFormKey($formKeySelesai),
            'is_old_batal_selesai' => $isOldFormKey($formKeyBatalSelesai),
            'next_waiting' => null,
        ]);
    }

    $rowsByGroup = [
        'perlu' => $studentRows->where('group', 'perlu')->values(),
        'mhs' => $studentRows->where('group', 'mhs')->values(),
        'selesai' => $studentRows->where('group', 'selesai')->values(),
    ];
    $groupCounts = array_map(fn ($rows) => $rows->count(), $rowsByGroup);
    $initialGroup = $groupCounts['perlu'] > 0
        ? 'perlu'
        : ($groupCounts['mhs'] > 0 ? 'mhs' : ($groupCounts['selesai'] > 0 ? 'selesai' : 'perlu'));

    $studentRows = $studentRows->map(function ($row) use ($rowsByGroup) {
        if (! $row['is_final'] && count($row['awaiting']) === 0) {
            $next = $rowsByGroup['perlu']->first(fn ($other) => $other['id'] !== $row['id']);
            $row['next_waiting'] = $next ? ['id' => $next['id'], 'name' => $next['ta']->mahasiswa?->name ?? 'Mahasiswa'] : null;
        }

        return $row;
    })->values();

    $oldStudentRow = $oldFormFinalizationId
        ? $studentRows->first(fn ($row) => $row['id'] === $oldFormFinalizationId)
        : null;
    $initialStudentId = $oldStudentRow['id'] ?? null;
    if ($oldStudentRow) {
        $initialGroup = $oldStudentRow['group'];
    }
    $initialPanel = null;
    $initialReason = null;
    if ($oldStudentRow) {
        $itemKeys = array_column($oldStudentRow['items'], 'item');
        if (in_array($oldFormAction, ['nilai', 'selesai', 'batal-selesai'], true) || $oldFormItem === 'nilai' || $oldFormItem === 'selesai') {
            $initialPanel = 'nilai';
        } elseif ($oldFormItem !== null && in_array($oldFormItem, $itemKeys, true)) {
            $initialPanel = $oldFormItem;
        } elseif ($oldFormItem === 'all') {
            $initialPanel = $oldStudentRow['first_awaiting'] ?? ($itemKeys[0] ?? null);
        } else {
            $initialPanel = $oldStudentRow['first_awaiting'] ?? ($itemKeys[0] ?? null);
        }
        if (in_array($oldFormAction, ['reject', 'unlock'], true) && $oldFormItem !== null && in_array($oldFormItem, $itemKeys, true)) {
            $initialReason = $oldFormItem;
        }
    }
@endphp

<div class="fr-root min-w-0 w-full"
     data-finalization-review
     data-review-old-form="{{ $oldForm }}"
     data-initial-finalization="{{ $initialStudentId ?? '' }}"
     data-initial-panel="{{ $initialPanel ?? '' }}"
     data-initial-reason="{{ $initialReason ?? '' }}">
    @if ($errors->any())
        <div class="mb-5 rounded-control border border-status-danger/30 bg-status-danger/10 px-4 py-3 text-sm text-status-danger" role="alert">
            <ul class="list-disc space-y-1 pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($studentRows->isEmpty())
        <div class="card px-6 py-10 text-center">
            <x-icon name="circle-check-big" class="icon-lg text-text-secondary" />
            <h2 class="mt-2 font-heading text-lg font-semibold text-text-primary">Belum ada finalisasi untuk direview</h2>
            <p class="mt-1 text-sm text-text-secondary">Berkas finalisasi mahasiswa yang Anda bimbing atau uji akan muncul di sini setelah mereka mengirimkannya.</p>
        </div>
    @else
        <div class="fr-shell min-w-0">
            <aside class="fr-list min-w-0" aria-label="Daftar mahasiswa">
                <div class="fr-list-head border-b border-border px-4 pt-4 pb-3">
                    <h1 class="font-heading text-page font-semibold text-text-primary">Review Finalisasi</h1>
                    <p class="mt-0.5 text-xs text-text-secondary">Cukup satu keputusan dosen untuk tiap berkas.</p>
                </div>
                <div class="fr-group-tabs flex gap-0.5 border-b border-border px-2" role="tablist" aria-label="Kelompok mahasiswa">
                    @foreach ($groupDefs as $key => $def)
                        <button type="button"
                                role="tab"
                                id="fr-group-tab-{{ $key }}"
                                aria-controls="fr-group-panel-{{ $key }}"
                                aria-selected="{{ $initialGroup === $key ? 'true' : 'false' }}"
                                tabindex="{{ $initialGroup === $key ? '0' : '-1' }}"
                                data-review-group-tab="{{ $key }}"
                                class="fr-group-tab inline-flex min-h-11 items-center whitespace-nowrap border-b-2 px-2 text-xs font-semibold transition-colors {{ $initialGroup === $key ? 'border-brand text-text-primary' : 'border-transparent text-text-secondary hover:text-text-primary' }} {{ $focusRing }}">
                            {{ $def['label'] }} <span class="ml-1">{{ $groupCounts[$key] }}</span>
                        </button>
                    @endforeach
                </div>
                <div class="fr-list-panels min-h-0">
                    @foreach ($groupDefs as $key => $def)
                        <div role="tabpanel"
                             id="fr-group-panel-{{ $key }}"
                             aria-labelledby="fr-group-tab-{{ $key }}"
                             data-review-group-panel="{{ $key }}"
                             class="fr-list-panel p-2">
                            @forelse ($rowsByGroup[$key] as $row)
                                @php
                                    $timeLabel = $row['group'] === 'selesai'
                                        ? ($row['ta']->selesai_at ? 'Selesai '.$fmtDate($row['ta']->selesai_at) : null)
                                        : ($row['waiting_days'] !== null
                                            ? ($row['waiting_days'] === 0 ? 'hari ini' : $row['waiting_days'].' hari')
                                            : null);
                                @endphp
                                <a href="#finalisasi-{{ $row['id'] }}"
                                   data-review-student-link="{{ $row['id'] }}"
                                   data-student-group="{{ $row['group'] }}"
                                   data-student-name="{{ $row['ta']->mahasiswa?->name ?? 'Mahasiswa' }}"
                                   aria-current="false"
                                   class="fr-student-row block w-full min-h-11 rounded-xl px-3 py-2.5 text-left transition-colors hover:bg-bg-hover {{ $focusRing }}">
                                    <span class="flex items-baseline gap-2">
                                        <span class="min-w-0 flex-1 break-words text-sm font-semibold text-text-primary">{{ $row['ta']->mahasiswa?->name ?? 'Mahasiswa' }}</span>
                                        @if ($timeLabel)
                                            <span class="shrink-0 text-xs text-text-secondary">{{ $timeLabel }}</span>
                                        @endif
                                    </span>
                                    <span class="mt-0.5 block text-xs text-text-secondary fr-wrap">{{ $row['ta']->jenisLabel() }}, {{ $row['summary'] }}</span>
                                    <span class="fr-status-bar mt-2 flex items-center gap-1" role="img" data-review-status-bar aria-label="{{ $row['bar_aria'] }}">
                                        @foreach ($row['items'] as $iv)
                                            <span class="inline-block h-1.5 flex-1 rounded-full {{ $iv['segment_class'] }}" data-review-status-segment data-segment-state="{{ $iv['segment_state'] }}" aria-hidden="true"></span>
                                        @endforeach
                                    </span>
                                </a>
                            @empty
                                <div class="fr-empty-group px-4 py-10 text-center" data-review-empty-group="{{ $key }}">
                                    <x-icon :name="$def['empty_icon']" class="icon-lg text-text-secondary" />
                                    <h3 class="mt-2 font-heading text-sm font-semibold text-text-primary">{{ $def['empty_title'] }}</h3>
                                    <p class="mt-1 text-xs text-text-secondary">{{ $def['empty_body'] }}</p>
                                </div>
                            @endforelse
                        </div>
                    @endforeach
                </div>
            </aside>

            <div class="fr-detail min-w-0" data-review-detail>
                <div class="fr-empty-detail p-8 text-center text-sm text-text-secondary" data-review-empty-detail>
                    <x-icon name="circle-check-big" class="icon-lg text-text-secondary" data-empty-icon="perlu" />
                    <x-icon name="hourglass" class="icon-lg text-text-secondary hidden" data-empty-icon="mhs" />
                    <x-icon name="graduation-cap" class="icon-lg text-text-secondary hidden" data-empty-icon="selesai" />
                    <h2 class="mt-2 font-heading text-base font-semibold text-text-primary" data-empty-title>Pilih mahasiswa di daftar untuk memeriksa berkas.</h2>
                    <p class="mt-1 text-xs text-text-secondary" data-empty-body></p>
                </div>
                @foreach ($studentRows as $row)
                    @include('finalization.review.student', [
                        'row' => $row,
                        'user' => $user,
                        'completion' => $completion,
                        'oldForm' => $oldForm,
                        'initialStudentId' => $initialStudentId,
                        'initialPanel' => $initialPanel,
                        'initialReason' => $initialReason,
                        'fmtTime' => $fmtTime,
                        'fmtDate' => $fmtDate,
                        'actorName' => $actorName,
                        'actionLabels' => $actionLabels,
                        'focusRing' => $focusRing,
                        'stateChip' => $stateChip,
                        'stateIcon' => $stateIcon,
                        'stateIconColor' => $stateIconColor,
                    ])
                @endforeach
            </div>
        </div>
    @endif
</div>
@endsection

@section('scripts')
    @vite('resources/js/finalization-review.js')
@endsection
