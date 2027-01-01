@php
    $f = $row['f'];
    $ta = $row['ta'];
    $items = $row['items'];
    $itemKeys = array_column($items, 'item');
    $isFinal = $row['is_final'];
    $canSet = $row['can_set'];
    $complete = $row['complete'];
    $isPembimbing = $row['is_pembimbing'];
    $archivedCount = $row['archived_count'];
    $awaiting = $row['awaiting'];
    $firstAwaiting = $row['first_awaiting'];
    $studentName = $ta->mahasiswa?->name ?? 'Mahasiswa';
    $card = 'rounded-control border border-border bg-bg-surface';
    $buttonBase = 'inline-flex min-h-11 items-center justify-center gap-1.5 rounded-control px-3.5 text-sm font-semibold transition-colors '.$focusRing;
    $buttonPrimary = $buttonBase.' bg-brand text-on-accent hover:opacity-90';
    $buttonGhost = $buttonBase.' border border-border bg-bg-surface text-text-primary hover:bg-bg-hover';
    $buttonDanger = $buttonBase.' border border-status-danger/40 bg-status-danger/10 text-status-danger hover:bg-status-danger/20';
    $inputClass = 'w-full rounded-control border border-border bg-bg-surface px-3 py-2 text-sm text-text-primary placeholder:text-text-secondary '.$focusRing;

    $serverSelectedPanel = null;
    if ($initialStudentId !== null && $initialStudentId === $row['id'] && $initialPanel) {
        $serverSelectedPanel = $initialPanel;
    } else {
        $serverSelectedPanel = $firstAwaiting ?? ($itemKeys[0] ?? null);
    }
    $isSelectedStudent = $initialStudentId !== null && $initialStudentId === $row['id'];
@endphp
<section id="finalisasi-{{ $row['id'] }}"
         data-finalization-id="{{ $row['id'] }}"
         data-final-state="{{ $isFinal ? 'selesai' : 'aktif' }}"
         data-student-group="{{ $row['group'] }}"
         data-review-student-section
         data-student-name="{{ $studentName }}"
         class="fr-worksheet flex min-w-0 flex-col"
         @if ($isSelectedStudent) data-review-initial-student @endif>
    <header class="fr-worksheet-head flex shrink-0 items-center gap-3 border-b border-border bg-bg-surface px-4 py-2">
        <button type="button"
                class="fr-back inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-control text-text-secondary hover:bg-bg-hover hover:text-text-primary {{ $focusRing }}"
                data-review-back
                aria-label="Kembali ke daftar">
            <x-icon name="arrow-left" class="icon-md" />
        </button>
        <div class="min-w-0 flex-1">
            <h2 class="truncate text-sm font-semibold leading-5 text-text-primary" data-student-name title="{{ $studentName }}">{{ $studentName }}</h2>
            <p class="truncate text-xs leading-[17px] text-text-secondary" title="{{ $ta->judul_ta ?: $ta->tempat_kp ?: 'Judul belum diisi' }}">{{ $ta->judul_ta ?: $ta->tempat_kp ?: 'Judul belum diisi' }}</p>
        </div>
        <div class="flex shrink-0 items-center gap-1">
            @if (count($awaiting) > 1)
                <button type="submit"
                        form="fr-approve-all-{{ $row['id'] }}"
                        data-review-approve-all
                        class="hidden h-11 items-center rounded-control px-3 text-[13px] font-semibold leading-[18px] text-brand hover:bg-bg-hover md:inline-flex {{ $focusRing }}">Setujui semua ({{ count($awaiting) }})</button>
            @endif
            <button type="button"
                    class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-control text-text-secondary hover:bg-bg-hover hover:text-text-primary {{ $focusRing }}"
                    data-review-info-toggle
                    aria-expanded="false"
                    aria-controls="fr-info-{{ $row['id'] }}"
                    aria-label="Info mahasiswa">
                <x-icon name="info" class="icon-md" />
            </button>
        </div>
    </header>

    <div id="fr-info-{{ $row['id'] }}" class="fr-info" data-review-info>
        <p class="text-sm leading-5 text-text-primary fr-wrap">{{ $ta->judul_ta ?: $ta->tempat_kp ?: 'Judul belum diisi' }}</p>
        <div class="fr-info-rows">
            <div><span>Program</span><span>{{ $ta->jenisLabel() }}</span></div>
            <div><span>Peran Anda</span><span>{{ $row['role_label'] }}</span></div>
            @if ($row['sent_date'])
                <div><span>Dikirim</span><span>{{ $row['sent_date'] }}</span></div>
            @endif
            <div><span>Berkas</span><span>{{ $row['approved_count'] }} dari {{ $row['total_items'] }} berkas disetujui</span></div>
        </div>
        <p class="fr-info-meta">
            {{ $ta->jenisLabel() }} · Anda {{ $row['role_label'] }}
            @if ($row['sent_date'])
                · dikirim {{ $row['sent_date'] }}
            @endif
            @if ($isFinal)
                · Program sudah Selesai
            @endif
            @if ($isFinal && $archivedCount > 0)
                · <span data-review-archived>{{ $archivedCount }} berkas diarsipkan; program sudah Selesai</span>
            @endif
            @if ($f->siap_jilid_at && ! $isFinal)
                · <span data-review-siap-jilid>Mahasiswa menyatakan siap dijilid · {{ $fmtTime($f->siap_jilid_at) }}</span>
            @endif
        </p>
        <div class="fr-info-links">
            @if ($canSet)
                <a href="{{ route($ta->isKp() ? 'mahasiswa-kp.show' : 'mahasiswa-ta.show', $ta) }}"
                   class="fr-info-link">Lihat program</a>
            @endif
            @php $firstFile = collect($items)->first(fn ($x) => $x['is_file'] && ! $x['is_draft'] && $f->itemFilled($x['item'])); @endphp
            @if ($firstFile)
                <a href="{{ route('finalization.file', [$f, $firstFile['item']]) }}"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="fr-info-link">Buka PDF di tab baru</a>
            @endif
        </div>
    </div>

    <div class="fr-file-tabs flex shrink-0 gap-1 overflow-x-auto border-b border-border bg-bg-surface px-4" role="tablist" aria-label="Berkas">
        @foreach ($items as $iv)
            @php $selectedTab = $serverSelectedPanel === $iv['item']; @endphp
            <button type="button"
                    role="tab"
                    id="fr-tab-{{ $row['id'] }}-{{ $iv['item'] }}"
                    aria-controls="fr-panel-{{ $row['id'] }}-{{ $iv['item'] }}"
                    aria-selected="{{ $selectedTab ? 'true' : 'false' }}"
                    tabindex="{{ $selectedTab ? '0' : '-1' }}"
                    data-review-tab="{{ $iv['item'] }}"
                    data-tab-state="{{ $iv['tab_state'] }}"
                    class="fr-file-tab inline-flex min-h-11 shrink-0 items-center gap-1.5 whitespace-nowrap border-b-2 px-2 text-xs font-semibold transition-colors {{ $selectedTab ? 'border-brand text-text-primary' : 'border-transparent text-text-secondary hover:text-text-primary' }} {{ $focusRing }}">
                <x-icon :name="$iv['tab_icon']" class="icon-sm {{ $iv['tab_icon_color'] }}" />
                <span>{{ $iv['label'] }}</span>
                <span class="sr-only">, {{ $iv['chip_label'] }}</span>
            </button>
        @endforeach
        @php $nilaiSelected = $serverSelectedPanel === 'nilai'; @endphp
        <button type="button"
                role="tab"
                id="fr-tab-{{ $row['id'] }}-nilai"
                aria-controls="fr-panel-{{ $row['id'] }}-nilai"
                aria-selected="{{ $nilaiSelected ? 'true' : 'false' }}"
                tabindex="{{ $nilaiSelected ? '0' : '-1' }}"
                data-review-tab="nilai"
                data-tab-state="nilai"
                class="fr-file-tab inline-flex min-h-11 shrink-0 items-center gap-1.5 whitespace-nowrap border-b-2 px-2 text-xs font-semibold transition-colors {{ $nilaiSelected ? 'border-brand text-text-primary' : 'border-transparent text-text-secondary hover:text-text-primary' }} {{ $focusRing }}">
            <x-icon name="flag" class="icon-sm" />
            <span>Nilai</span>
        </button>
    </div>

    <div class="fr-panels flex min-h-0 flex-1 flex-col">
        @foreach ($items as $iv)
            @php
                $item = $iv['item'];
                $state = $iv['state'];
                $isDraft = $iv['is_draft'];
                $archived = $iv['archived'];
                $isAwaiting = $iv['is_awaiting'];
                $label = $iv['label'];
                $displayLabel = $iv['display_label'];
                $formKeyReject = $iv['form_key_reject'];
                $formKeyUnlock = $iv['form_key_unlock'];
                $formKeyApprove = $iv['form_key_approve'];
                $chipClass = $stateChip[$iv['chip_state']] ?? 'bg-bg-hover text-text-secondary';
            @endphp
            <div role="tabpanel"
                 id="fr-panel-{{ $row['id'] }}-{{ $item }}"
                 aria-labelledby="fr-tab-{{ $row['id'] }}-{{ $item }}"
                 data-review-panel="{{ $item }}"
                 class="fr-panel flex min-h-0 flex-1 flex-col">
                <div class="fr-panel-body min-h-0 flex-1 overflow-y-auto bg-bg-panel" tabindex="0">
                    <div class="fr-split" data-review-split>
                        <div class="fr-split-main">
                    <div data-review-item="{{ $item }}"
                         data-state="{{ $state }}"
                         data-item-label="{{ $label }}"
                         data-awaiting="{{ $isAwaiting ? '1' : '0' }}"
                         data-draft="{{ $isDraft ? '1' : '0' }}"
                         @if ($archived) data-archived="1" @endif>
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h3 class="font-heading text-base font-semibold text-text-primary fr-wrap">{{ $displayLabel }}</h3>
                                @if (in_array($state, ['approved', 'rejected'], true) && $iv['decider_name'])
                                    <p class="mt-1 text-xs text-text-secondary fr-wrap" data-review-decider>
                                        @if ($state === 'approved')
                                            Disetujui oleh <span class="font-semibold text-text-primary">{{ $iv['decider_name'] }}</span>
                                        @elseif ($archived)
                                            Keputusan terakhir oleh <span class="font-semibold text-text-primary">{{ $iv['decider_name'] }}</span>
                                        @else
                                            Perlu perbaikan oleh <span class="font-semibold text-text-primary">{{ $iv['decider_name'] }}</span>
                                        @endif
                                        @if ($iv['decider_at'])
                                            · {{ $fmtTime($iv['decider_at']) }}
                                        @endif
                                    </p>
                                @endif
                            </div>
                            <span class="inline-flex shrink-0 items-center rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $chipClass }}" data-review-chip="{{ $iv['chip_state'] }}">
                                {{ $iv['chip_label'] }}
                            </span>
                        </div>

                        @if ($isDraft)
                            <div class="mt-4 rounded-control border border-border bg-bg-surface px-4 py-8 text-center" data-review-draft-panel>
                                <x-icon name="file-pen" class="icon-lg text-text-secondary" />
                                <h4 class="mt-2 font-heading text-sm font-semibold text-text-primary">Belum dikirim</h4>
                                <p class="mt-1 text-sm text-text-secondary">Mahasiswa masih menyiapkan berkas ini.</p>
                            </div>
                        @else
                            <div class="mt-3">
                                @if ($iv['is_file'])
                                    @if ($f->itemFilled($item))
                                        <div data-review-pdf-block class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-2 rounded-control border border-border bg-bg-surface px-3 py-2 text-sm">
                                                <x-icon name="file-text" class="icon-sm text-text-secondary" />
                                                <span class="min-w-0 flex-1 fr-wrap text-text-primary">{{ $f->{$item.'_original_name'} ?: basename($f->{$item.'_path'}) }}</span>
                                                <span class="text-xs text-text-secondary" data-review-pdf-count></span>
                                                <a href="{{ route('finalization.file', [$f, $item]) }}"
                                                   target="_blank"
                                                   rel="noopener noreferrer"
                                                   class="inline-flex min-h-11 shrink-0 items-center text-sm font-semibold text-brand hover:underline {{ $focusRing }}">Buka PDF di tab baru</a>
                                            </div>
                                            @if ($item === 'cover' && $f->hasLegacyPengesahan())
                                                <div class="mt-2 flex flex-wrap items-center gap-2 rounded-control border border-border bg-bg-surface px-3 py-2 text-sm" data-legacy-pengesahan>
                                                    <x-icon name="file-text" class="icon-sm text-text-secondary" />
                                                    <span class="min-w-0 flex-1 fr-wrap text-text-primary">Lembar pengesahan: {{ $f->pengesahan_original_name ?: basename($f->pengesahan_path) }}</span>
                                                    <a href="{{ route('finalization.file', [$f, 'pengesahan']) }}"
                                                       target="_blank"
                                                       rel="noopener noreferrer"
                                                       class="inline-flex min-h-11 shrink-0 items-center text-sm font-semibold text-brand hover:underline {{ $focusRing }}">Buka lembar pengesahan</a>
                                                </div>
                                            @endif
                                            <div data-review-pdf
                                                 data-pdf-url="{{ route('finalization.file', [$f, $item]) }}"
                                                 role="region"
                                                 aria-label="Isi PDF {{ $label }}"
                                                 class="fr-pdf-preview"></div>
                                        </div>
                                    @else
                                        <p class="text-sm text-text-secondary">Belum ada berkas.</p>
                                    @endif
                                @elseif (filled($f->{$item}))
                                    <div class="rounded-control border border-border bg-bg-surface p-4">
                                        <p class="whitespace-pre-line fr-wrap text-sm leading-7 text-text-primary">{{ $f->{$item} }}</p>
                                    </div>
                                @else
                                    <p class="text-sm text-text-secondary">Belum ada isi.</p>
                                @endif

                                @if ($state === 'submitted')
                                    @if ($archived)
                                        <p class="mt-2 text-xs text-text-secondary" data-review-archived-pending>Berkas diarsipkan. Program sudah Selesai; tidak ada keputusan yang ditagih.</p>
                                    @elseif ($isAwaiting)
                                        <p class="mt-2 text-xs text-text-secondary" data-review-pending>Menunggu keputusan Anda.</p>
                                    @else
                                        <p class="mt-2 text-xs text-text-secondary">Menunggu keputusan dosen terkait.</p>
                                    @endif
                                @endif
                            </div>
                        @endif

                        @if ($state === 'rejected')
                            @php
                                $lastRejected = $iv['last_rejected_decision'];
                            @endphp
                            @if ($archived)
                                <div class="mt-3 space-y-1">
                                    @if ($lastRejected)
                                        <div class="rounded-control border-l-4 border-border bg-bg-hover px-3 py-2 text-xs text-text-secondary">
                                            <p class="font-semibold">{{ $actorName($lastRejected) }}@if ($lastRejected->created_at) · {{ $fmtTime($lastRejected->created_at) }}@endif</p>
                                            <p class="mt-0.5">{{ $lastRejected->alasan }}</p>
                                        </div>
                                    @else
                                        @foreach ($iv['item_approvals']->where('status', 'rejected') as $rejected)
                                            <div class="rounded-control border-l-4 border-border bg-bg-hover px-3 py-2 text-xs text-text-secondary">
                                                <p class="font-semibold">{{ $rejected->pembimbing?->name ?? 'Dosen' }}@if ($rejected->updated_at) · {{ $fmtTime($rejected->updated_at) }}@endif</p>
                                                <p class="mt-0.5">{{ $rejected->alasan }}</p>
                                            </div>
                                        @endforeach
                                    @endif
                                </div>
                            @else
                                <div class="mt-3 space-y-1" data-review-rejection>
                                    @if ($lastRejected)
                                        <div class="rounded-control border-l-4 border-status-danger bg-status-danger/10 px-3 py-2 text-xs text-status-danger">
                                            <p class="font-semibold">{{ $actorName($lastRejected) }}@if ($lastRejected->created_at) · {{ $fmtTime($lastRejected->created_at) }}@endif · {{ $actionLabels[$lastRejected->action] ?? 'Perlu diperbaiki' }}:</p>
                                            <p class="mt-0.5">{{ $lastRejected->alasan }}</p>
                                        </div>
                                    @else
                                        @foreach ($iv['item_approvals']->where('status', 'rejected') as $rejected)
                                            <div class="rounded-control border-l-4 border-status-danger bg-status-danger/10 px-3 py-2 text-xs text-status-danger">
                                                <p class="font-semibold">{{ $rejected->pembimbing?->name ?? 'Dosen' }}@if ($rejected->updated_at) · {{ $fmtTime($rejected->updated_at) }}@endif</p>
                                                <p class="mt-0.5">{{ $rejected->alasan }}</p>
                                            </div>
                                        @endforeach
                                    @endif
                                </div>
                            @endif
                        @endif

                        @if ($iv['item_decisions']->isNotEmpty())
                            <details class="mt-4 rounded-control border border-border bg-bg-surface px-3 py-2" data-review-history>
                                <summary class="cursor-pointer text-xs font-semibold text-text-secondary {{ $focusRing }}">Riwayat keputusan ({{ $iv['item_decisions']->count() }})</summary>
                                <ul class="mt-2 space-y-1 text-xs text-text-secondary">
                                    @foreach ($iv['item_decisions'] as $decision)
                                        <li class="fr-wrap">
                                            <span class="font-medium text-text-primary">{{ $actorName($decision) }}</span>
                                            · {{ $decision->item !== $item ? 'Lembar pengesahan: ' : '' }}{{ $actionLabels[$decision->action] ?? 'Keputusan' }}
                                            @if ($decision->created_at)
                                                · {{ $fmtTime($decision->created_at) }}
                                            @endif
                                            @if (filled($decision->alasan))
                                                — {{ $decision->alasan }}
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                    </div>
                    </div>
                    <aside class="fr-split-side" data-review-side aria-label="Form permintaan perbaikan">
                            @if (! $archived && $state === 'submitted' && $isAwaiting)
                                <h3 class="fr-side-title">Apa yang perlu diperbaiki?</h3>
                                <form id="fr-reason-{{ $row['id'] }}-{{ $item }}"
                                      method="POST"
                                      action="{{ route('finalization.reject', [$f, $item]) }}"
                                      class="fr-reason-box basis-full space-y-2 rounded-control border border-border bg-bg-panel p-3"
                                      data-review-form="reject"
                                      data-review-form-key="{{ $formKeyReject }}"
                                      data-review-reason-box
                                      data-review-reason-key="{{ $formKeyReject }}"
                                      data-review-reason-form="{{ $item }}">
                                @csrf
                                <input type="hidden" name="versi[{{ $item }}]" value="{{ $f->versiKiriman($item) }}">
                                <input type="hidden" name="_form" value="{{ $formKeyReject }}">
                                <div>
                                        <label for="alasan-{{ $row['id'] }}-{{ $item }}" class="mb-1 block text-xs font-semibold text-text-secondary">Yang perlu diperbaiki pada {{ mb_strtolower($label) }}</label>
                                        <textarea id="alasan-{{ $row['id'] }}-{{ $item }}" name="alasan" rows="3" required minlength="5" maxlength="1000" placeholder="Contoh: tanda tangan penguji 2 belum ada" class="{{ $inputClass }}">{{ $iv['is_old_reject'] ? old('alasan') : '' }}</textarea>
                                        @if ($iv['is_old_reject'] && $errors->any())
                                            <p class="mt-1 text-xs text-status-danger" role="alert" data-review-field-error>{{ $errors->first('alasan') ?: $errors->first() }}</p>
                                        @endif
                                </div>
                                <p class="text-xs text-text-secondary">Mahasiswa menerima alasan ini. Berkas lain tidak berubah.</p>
                                <div class="flex flex-wrap justify-end gap-2">
                                        <button type="button" class="{{ $buttonGhost }}" data-review-reason-cancel>Batal</button>
                                        <button type="submit" class="{{ $buttonDanger }}">Kirim permintaan perbaikan</button>
                                </div>
                            </form>

                            @endif
                            @if ($state === 'approved' && $iv['can_reopen'])
                                <form id="fr-unlock-{{ $row['id'] }}-{{ $item }}"
                                      method="POST"
                                      action="{{ route('finalization.unlock', [$f, $item]) }}"
                                      class="fr-reason-box mt-2 space-y-2 rounded-control border border-border bg-bg-panel p-3"
                                      data-reopen-box
                                      data-reopen-form
                                      data-review-form="unlock"
                                      data-review-form-key="{{ $formKeyUnlock }}"
                                      data-review-reason-box
                                      data-review-reason-key="{{ $formKeyUnlock }}"
                                      data-review-reason-form="{{ $item }}">
                                @csrf
                                <input type="hidden" name="_form" value="{{ $formKeyUnlock }}">
                                <div>
                                        <label for="unlock-alasan-{{ $row['id'] }}-{{ $item }}" class="mb-1 block text-xs font-semibold text-text-secondary">Alasan permintaan revisi {{ $label }} (5–1000 karakter)</label>
                                        <textarea id="unlock-alasan-{{ $row['id'] }}-{{ $item }}" name="alasan" rows="3" required minlength="5" maxlength="1000" placeholder="Jelaskan alasan perbaikan yang diperlukan..." class="{{ $inputClass }}">{{ $iv['is_old_unlock'] ? old('alasan') : '' }}</textarea>
                                        @if ($iv['is_old_unlock'] && $errors->any())
                                            <p class="mt-1 text-xs text-status-danger" role="alert" data-review-field-error>{{ $errors->first('alasan') ?: $errors->first() }}</p>
                                        @endif
                                </div>
                                <p class="text-xs text-text-secondary">
                                        Tindakan ini mengubah {{ $displayLabel }} menjadi <strong class="font-semibold text-text-primary">Perlu diperbaiki</strong>.
                                        Mahasiswa perlu mengirim versi baru dan dosen terkait mengambil keputusan ulang; berkas lain tetap utuh.
                                        Bila program sudah Selesai, status Selesai dibatalkan dan program kembali ke tahap {{ $ta->isKp() ? 'Seminar KP' : 'Sidang' }}.
                                </p>
                                <div class="flex flex-wrap justify-end gap-2">
                                        <button type="button" class="{{ $buttonGhost }}" data-review-reason-cancel>Batal</button>
                                        <button type="submit" class="{{ $buttonDanger }}">Kirim permintaan perbaikan</button>
                                </div>
                            </form>
                            @endif
                        </aside>
                    </div>
                </div>

                <div class="fr-actionbar shrink-0 border-t border-border bg-bg-surface px-5 py-3" data-review-bar>
                    @php
                        $barErrorKey = null;
                        if ($errors->any()) {
                            if ($iv['is_old_approve'] && ! $isAwaiting) {
                                $barErrorKey = $formKeyApprove;
                            } elseif ($iv['is_old_reject'] && ! $isAwaiting) {
                                $barErrorKey = $formKeyReject;
                            } elseif ($iv['is_old_unlock'] && ! ($state === 'approved' && $iv['can_reopen'])) {
                                $barErrorKey = $formKeyUnlock;
                            } elseif ($iv['is_old_withdraw']) {
                                $barErrorKey = $iv['form_key_withdraw'];
                            } elseif ($row['is_old_approve_all'] && $loop->first && ! (count($awaiting) > 1 && $firstAwaiting === $item)) {
                                $barErrorKey = $row['form_key_approve_all'];
                            }
                        }
                    @endphp
                    @if ($barErrorKey)
                        <p class="mb-2 text-xs text-status-danger" role="alert" data-review-form-error data-review-form-key="{{ $barErrorKey }}">{{ $errors->first() }}</p>
                    @endif
                    @if ($archived)
                        <p class="text-sm text-text-primary">Berkas diarsipkan. Program sudah Selesai; tidak ada keputusan yang ditagih.</p>
                    @elseif ($isAwaiting)
                        <p class="text-sm text-text-primary">
                            <strong class="font-semibold">{{ $displayLabel }}</strong>
                            <span class="text-text-secondary">· {{ count($awaiting) }} berkas menunggu keputusan Anda</span>
                        </p>
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            @if (count($awaiting) > 1)
                                @if ($firstAwaiting === $item)
                                    <form id="fr-approve-all-{{ $row['id'] }}"
                                          method="POST"
                                          action="{{ route('finalization.approve-all', $f) }}"
                                          data-review-form="approve-all"
                                          data-confirm-always="1"
                                          data-review-form-key="{{ $row['form_key_approve_all'] }}">
                                        @csrf
                                        @foreach ($awaiting as $awaitingItem)
                                            <input type="hidden" name="versi[{{ $awaitingItem }}]" value="{{ $f->versiKiriman($awaitingItem) }}">
                                        @endforeach
                                        <input type="hidden" name="_form" value="{{ $row['form_key_approve_all'] }}">
                                        @if ($row['is_old_approve_all'] && $errors->any())
                                            <p class="mb-1 text-xs text-status-danger" role="alert" data-review-form-error>{{ $errors->first() }}</p>
                                        @endif
                                        <button type="submit" class="{{ $buttonGhost }}">Setujui semua yang menunggu ({{ count($awaiting) }})</button>
                                    </form>
                                @else
                                    <button type="submit"
                                            form="fr-approve-all-{{ $row['id'] }}"
                                            data-review-approve-all
                                            class="{{ $buttonGhost }}">Setujui semua yang menunggu ({{ count($awaiting) }})</button>
                                @endif
                            @endif

                            <button type="button"
                                    class="{{ $buttonDanger }}"
                                    data-review-reason-open="{{ $item }}"
                                    aria-expanded="false"
                                    aria-controls="fr-reason-{{ $row['id'] }}-{{ $item }}">Minta perbaikan</button>

                            <form method="POST"
                                  action="{{ route('finalization.approve', [$f, $item]) }}"
                                  data-review-form="approve"
                                  data-review-form-key="{{ $formKeyApprove }}"
                                  data-confirm-always="1"
                                  data-confirm-last="{{ $iv['is_last_approval'] ? '1' : '0' }}">
                                @csrf
                                <input type="hidden" name="versi[{{ $item }}]" value="{{ $f->versiKiriman($item) }}">
                                <input type="hidden" name="_form" value="{{ $formKeyApprove }}">
                                @if ($iv['is_old_approve'] && $errors->any())
                                    <p class="mb-1 text-xs text-status-danger" role="alert" data-review-form-error>{{ $errors->first() }}</p>
                                @endif
                                <button type="submit" class="{{ $buttonPrimary }}">Setujui</button>
                            </form>
                        </div>
                    @elseif ($state === 'approved')
                        @if ($iv['can_reopen'])
                            <p class="text-sm text-text-primary">
                                Disetujui {{ $iv['decider_name'] ?? 'Dosen' }}@if ($iv['decider_at']) · {{ $fmtTime($iv['decider_at']) }}@endif.
                                <span class="text-text-secondary">Batas permintaan {{ $fmtTime($iv['until']) }}.</span>
                            </p>
                            <p class="mt-2 text-xs font-semibold text-text-primary">Minta perbaikan · batas permintaan {{ $fmtTime($iv['until']) }}</p>
                            <button type="button"
                                    class="{{ $buttonDanger }} mt-2"
                                    data-review-reason-open="{{ $item }}"
                                    aria-expanded="false"
                                    aria-controls="fr-unlock-{{ $row['id'] }}-{{ $item }}">Minta perbaikan</button>
                        @else
                            @if ($iv['can_withdraw'] && ($iv['until'] === null || now()->startOfSecond()->greaterThan($iv['until']->copy()->startOfSecond())))
                                <p class="text-sm text-text-secondary" data-reopen-self>Anda pemberi persetujuan {{ mb_strtolower($label) }}.</p>
                            @elseif ($iv['until'] === null)
                                <p class="text-sm text-text-secondary" data-reopen-unavailable>Tanggal persetujuan pertama tidak tersedia; permintaan revisi tidak dibuka.</p>
                            @elseif (now()->startOfSecond()->greaterThan($iv['until']->copy()->startOfSecond()))
                                <p class="text-sm text-text-secondary" data-reopen-expired>Permintaan revisi kedaluwarsa: jendela ditutup pada {{ $fmtTime($iv['until']) }}.</p>
                            @elseif ($iv['is_own_approval'])
                                <p class="text-sm text-text-secondary" data-reopen-self>Anda pemberi persetujuan {{ mb_strtolower($label) }}; dosen lain yang terkait dapat meminta revisi sampai {{ $fmtTime($iv['until']) }}.</p>
                            @else
                                <p class="text-sm text-text-secondary" data-reopen-unavailable>Permintaan revisi tidak tersedia untuk berkas ini.</p>
                            @endif
                        @endif
                        @if ($iv['can_withdraw'])
                            <form method="POST"
                                  action="{{ route('finalization.withdraw-approval', [$f, $item]) }}"
                                  class="mt-2"
                                  data-review-form="withdraw-approval"
                                  data-review-form-key="{{ $iv['form_key_withdraw'] }}"
                                  data-confirm-always="1"
                                  data-confirm-title="Tarik persetujuan {{ mb_strtolower($label) }}?"
                                  data-confirm-body="Berkas kembali menunggu keputusan, lalu Anda dapat meminta perbaikan atau menyetujuinya lagi. Mahasiswa menerima pemberitahuan.{{ $isFinal ? ' Status Selesai ikut dibatalkan dan program kembali ke tahap '.($ta->isKp() ? 'Seminar KP' : 'Sidang').'.' : '' }}"
                                  data-confirm-ok="Tarik persetujuan">
                                @csrf
                                <input type="hidden" name="_form" value="{{ $iv['form_key_withdraw'] }}">
                                <button type="submit" class="{{ $buttonGhost }}"><x-icon name="undo-2" class="icon-sm" />Tarik persetujuan</button>
                            </form>
                        @endif
                    @elseif ($state === 'rejected')
                        <p class="text-sm text-text-primary">Menunggu perbaikan dari mahasiswa.</p>
                    @else
                        <p class="text-sm text-text-primary">Belum ada yang perlu diputuskan.</p>
                    @endif

                    @if (! $isFinal && count($awaiting) === 0 && $row['next_waiting'])
                        <div class="mt-2">
                            <a href="#finalisasi-{{ $row['next_waiting']['id'] }}"
                               data-review-next-student="{{ $row['next_waiting']['id'] }}"
                               class="{{ $buttonPrimary }}">Lanjut ke {{ $row['next_waiting']['name'] }}</a>
                        </div>
                    @endif
                </div>
            </div>
        @endforeach

        @php $nilaiTabSelected = $serverSelectedPanel === 'nilai'; @endphp
        <div role="tabpanel"
             id="fr-panel-{{ $row['id'] }}-nilai"
             aria-labelledby="fr-tab-{{ $row['id'] }}-nilai"
             data-review-panel="nilai"
             class="fr-panel flex min-h-0 flex-1 flex-col">
            <div class="fr-panel-body min-h-0 flex-1 overflow-y-auto bg-bg-panel px-5 py-4" tabindex="0">
                <div class="mx-auto max-w-2xl space-y-6">
                    <section>
                        <h3 class="font-heading text-sm font-semibold text-text-primary">Nilai akhir</h3>
                        @if ($isPembimbing)
                            <form method="POST"
                                  action="{{ route('finalization.nilai', $f) }}"
                                  class="mt-2 flex flex-wrap items-end gap-2"
                                  data-review-form="nilai"
                                  data-review-form-key="{{ $row['form_key_nilai'] }}">
                                @csrf
                                <input type="hidden" name="_form" value="{{ $row['form_key_nilai'] }}">
                                <div>
                                    <label for="nilai-{{ $row['id'] }}" class="mb-1 block text-xs font-semibold text-text-secondary">Nilai Akhir</label>
                                    <input type="number"
                                           id="nilai-{{ $row['id'] }}"
                                           name="nilai"
                                           min="0"
                                           max="100"
                                           step="0.01"
                                           value="{{ $row['is_old_nilai'] ? old('nilai', $f->nilai) : $f->nilai }}"
                                           class="w-32 rounded-control border border-border bg-bg-surface px-3.5 py-2 text-sm text-text-primary {{ $focusRing }}">
                                    @if ($row['is_old_nilai'] && $errors->any())
                                        <p class="mt-1 text-xs text-status-danger" role="alert" data-review-field-error>{{ $errors->first('nilai') ?: $errors->first() }}</p>
                                    @endif
                                </div>
                                <button type="submit" class="{{ $buttonGhost }}">Simpan Nilai</button>
                            </form>
                        @else
                            <p class="mt-2 text-sm text-text-primary">
                                @if ($f->nilai !== null && $f->nilai !== '')
                                    {{ number_format((float) $f->nilai, 2) }}.
                                @else
                                    Nilai belum diisi.
                                @endif
                                <span class="text-text-secondary">Nilai akhir hanya dapat diisi oleh pembimbing program.</span>
                            </p>
                        @endif
                    </section>

                    <section class="rounded-control border border-border bg-bg-surface p-4">
                        <h3 class="font-heading text-sm font-semibold text-text-primary">Status penyelesaian</h3>
                        @if ($ta->isFinalFase())
                            <p class="mt-1 text-sm text-text-primary">
                                @if ($ta->selesai_at)
                                    Selesai sejak {{ $ta->selesai_at->locale('id')->translatedFormat('d M Y') }}.
                                @else
                                    Program sudah berstatus Selesai.
                                @endif
                            </p>
                            <p class="mt-1 text-xs text-text-secondary">
                                @if ($ta->selesai_cara === \App\Models\MahasiswaTa::SELESAI_DITETAPKAN)
                                    Ditetapkan oleh {{ $ta->selesaiOleh?->name ?? 'dosen' }}{{ str_ends_with($ta->selesaiOleh?->name ?? 'dosen', '.') ? '' : '.' }}
                                @elseif ($ta->selesai_cara === \App\Models\MahasiswaTa::SELESAI_FINALISASI)
                                    Otomatis setelah semua berkas finalisasi disetujui.
                                @else
                                    Status Selesai sudah tercatat.
                                @endif
                                @if (filled($ta->selesai_catatan))
                                    Catatan: {{ $ta->selesai_catatan }}
                                @endif
                            </p>
                            @if ($archivedCount > 0)
                                <p class="mt-1 text-xs text-text-secondary">Sisa {{ $archivedCount }} berkas diarsipkan karena program sudah Selesai dan tidak ditagih.</p>
                            @endif
                            @if ($canSet)
                                <form method="POST"
                                      action="{{ route('mahasiswa-ta.selesai.batal', $ta) }}"
                                      class="mt-3"
                                      data-review-form="batal-selesai"
                                      data-review-form-key="{{ $row['form_key_batal_selesai'] }}"
                                      data-confirm-always="1"
                                      data-confirm-title="Batalkan status selesai?"
                                      data-confirm-body="Status Selesai dibatalkan. Program kembali ke tahap {{ $ta->isKp() ? 'Seminar KP' : 'Sidang' }} dan berkas yang belum selesai ditagih lagi."
                                      data-confirm-ok="Batalkan status selesai">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="_form" value="{{ $row['form_key_batal_selesai'] }}">
                                    @if ($row['is_old_batal_selesai'] && $errors->any())
                                        <p class="mb-1 text-xs text-status-danger" role="alert" data-review-form-error>{{ $errors->first() }}</p>
                                    @endif
                                    <button type="submit" class="{{ $buttonGhost }}">Batalkan status selesai</button>
                                </form>
                            @endif
                        @elseif ($canSet)
                            <p class="mt-1 text-xs text-text-secondary">
                                Pembimbing atau penguji dapat menetapkan program selesai. Catatan wajib diisi bila berkas finalisasi belum semuanya disetujui{{ $complete ? ' (saat ini opsional karena semua berkas sudah disetujui)' : '' }}.
                            </p>
                            <form method="POST"
                                  action="{{ route('mahasiswa-ta.selesai', $ta) }}"
                                  class="mt-3 space-y-2"
                                  data-review-form="selesai"
                                  data-review-form-key="{{ $row['form_key_selesai'] }}"
                                  data-confirm-always="1"
                                  data-confirm-title="Tetapkan program selesai?"
                                  data-confirm-body="{{ $complete ? 'Semua berkas finalisasi sudah disetujui. Catatan opsional.' : 'Berkas finalisasi belum semuanya disetujui; catatan wajib diisi.' }}"
                                  data-confirm-ok="Tetapkan selesai">
                                @csrf
                                <input type="hidden" name="_form" value="{{ $row['form_key_selesai'] }}">
                                <div>
                                    <label for="catatan-{{ $row['id'] }}" class="mb-1 block text-xs font-semibold text-text-secondary">
                                        Catatan {{ $complete ? '(opsional)' : '(wajib bila berkas belum lengkap)' }}
                                    </label>
                                    <textarea id="catatan-{{ $row['id'] }}" name="catatan" rows="2" maxlength="1000" class="{{ $inputClass }}" placeholder="Alasan penetapan status selesai...">{{ $row['is_old_selesai'] ? old('catatan') : '' }}</textarea>
                                    @if ($row['is_old_selesai'] && $errors->any())
                                        <p class="mt-1 text-xs text-status-danger" role="alert" data-review-field-error>{{ $errors->first('catatan') ?: $errors->first() }}</p>
                                    @endif
                                </div>
                                <button type="submit" class="{{ $buttonGhost }}">Tetapkan selesai</button>
                            </form>
                        @endif
                    </section>
                </div>
            </div>
        </div>
    </div>

    <dialog id="fr-confirm-{{ $row['id'] }}"
            class="fr-dialog"
            data-review-confirm-dialog
            aria-labelledby="fr-confirm-title-{{ $row['id'] }}"
            aria-describedby="fr-confirm-desc-{{ $row['id'] }}">
        <div class="space-y-3">
            <h2 id="fr-confirm-title-{{ $row['id'] }}" class="font-heading text-base font-semibold text-text-primary" data-confirm-title>Setujui berkas {{ $studentName }}?</h2>
            <p class="text-sm text-text-primary fr-wrap" data-confirm-files>{{ implode(', ', $row['dialog_labels']) }}</p>
            @if ($row['show_complete_notice'])
                <p class="rounded-control border-l-4 border-status-pending bg-status-pending/10 px-3 py-2 text-sm text-text-primary" data-confirm-complete>
                    <strong class="font-semibold">Program langsung berstatus Selesai</strong> karena semua berkas sudah disetujui.
                </p>
                @if ($isPembimbing && $row['nilai_kosong'])
                    <p class="text-sm text-text-secondary" data-confirm-nilai>Nilai akhir belum diisi. Anda masih dapat mengisinya setelah ini.</p>
                @endif
            @endif
            <p id="fr-confirm-desc-{{ $row['id'] }}" class="text-xs text-text-secondary">Persetujuan dapat Anda tarik kembali. Dosen lain dapat meminta perbaikan dalam satu bulan.</p>
            <div class="flex flex-wrap justify-end gap-2">
                <button type="button" class="{{ $buttonGhost }}" data-confirm-cancel>Batal</button>
                <button type="button" class="{{ $buttonPrimary }}" data-confirm-ok>Setujui</button>
            </div>
        </div>
    </dialog>
</section>
