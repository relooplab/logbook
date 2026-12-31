@php
    // Detail logbook untuk dosen. Isi memakai partial yang sama dengan halaman
    // mahasiswa; tombol keputusan dipasang review-workspace.jsx ke [data-review-slot].
    $main = $detail['main'];
    $actions = $detail['actions'];
    $primary = $actions['primary'];
    $hasRoom = ! empty($reviewWorkspace);
    $hasMenu = $actions['chat_url'] || $actions['can_add_item'] || $detail['can_review'] || $detail['can_reopen'];
@endphp
<div data-student-detail data-lecturer-detail class="student-detail">
    <header class="student-detail-head">
        <a href="{{ $detail['back_url'] }}" class="student-detail-back"><x-icon name="arrow-left" class="icon-sm" />Logbook</a>
        <div class="student-detail-headline">
            <div class="min-w-0 flex-1 space-y-3">
                <h1 class="student-detail-title font-heading text-focus md:text-page text-text-primary">{{ $detail['title'] }}</h1>
                <div data-detail-meta class="student-detail-meta">
                    @include('partials.status-badge', ['status' => $logbook->status, 'entry' => $logbook])
                    <span class="min-w-0 break-words">{{ $detail['meta'] }}</span>
                </div>
            </div>
            <div class="student-detail-actions">
                @if ($hasMenu)
                    <div class="relative shrink-0" data-detail-menu-wrap>
                        <button type="button" id="detail-menu-button" class="student-detail-icon-button" aria-label="Tindakan lain" aria-haspopup="menu" aria-expanded="false" aria-controls="detail-menu"><x-icon name="ellipsis" class="icon-md" /></button>
                        <div id="detail-menu" data-detail-menu role="menu" aria-labelledby="detail-menu-button" class="student-detail-menu" hidden>
                            @if ($actions['chat_url'])
                                <a role="menuitem" tabindex="-1" href="{{ $actions['chat_url'] }}"><x-icon name="message-circle" class="icon-sm" />Diskusikan</a>
                            @endif
                            @if ($actions['can_add_item'])
                                <button type="button" role="menuitem" tabindex="-1" data-action-add><x-icon name="plus" class="icon-sm" />Tambah yang dikerjakan</button>
                            @endif
                            @if ($hasRoom)<div role="none" data-review-slot="menu"></div>@endif
                            @if ($detail['can_reopen'])
                                <button type="button" role="menuitem" tabindex="-1" data-reopen-revisi><x-icon name="history" class="icon-sm" />Minta revisi kembali</button>
                                <form role="none" method="POST" action="{{ route('logbook.reopen', $logbook) }}" onsubmit="return confirm('Batalkan persetujuan? Entri akan kembali menunggu review.');">
                                    @csrf
                                    <input type="hidden" name="review_token" value="{{ $reviewToken ?? '' }}">
                                    <button type="submit" role="menuitem" tabindex="-1"><x-icon name="x" class="icon-sm" />Batalkan persetujuan</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endif
                @if ($hasRoom)
                    {{-- Tombol sementara menjaga tempat sampai React memasang yang asli. --}}
                    <div class="student-detail-slot" data-review-slot="actions">
                        <button type="button" class="student-detail-button" disabled>Buka PDF</button>
                        <button type="button" class="student-detail-button max-md:hidden" disabled>Minta Revisi</button>
                        <button type="button" class="student-detail-button btn-primary max-md:hidden" disabled>Setujui</button>
                    </div>
                @elseif ($primary)
                    <a href="{{ $primary['url'] }}" data-detail-primary class="btn-primary student-detail-button">{{ $primary['label'] }}</a>
                @endif
            </div>
        </div>
    </header>

    @if ($errors->any())
        <p role="alert" class="student-detail-alert student-detail-alert--danger"><x-icon name="triangle-alert" class="icon-sm shrink-0 text-status-danger" /><span class="min-w-0 flex-1 break-words">{{ $errors->first() }}</span></p>
    @endif
    @if ($hasRoom)<div class="space-y-2 empty:hidden" data-review-slot="notices"></div>@endif
    @if ($detail['pending'])
        <a href="{{ $detail['pending']['url'] }}" class="student-detail-alert"><x-icon name="triangle-alert" class="icon-sm shrink-0 text-status-pending" /><span class="min-w-0 flex-1">Ada {{ $detail['pending']['count'] }} revisi lain yang belum selesai</span><x-icon name="chevron-right" class="icon-sm shrink-0 text-text-secondary" /></a>
    @endif
    @if ($detail['round_limit'])
        <p class="student-detail-alert"><x-icon name="triangle-alert" class="icon-sm shrink-0 text-status-pending" /><span class="min-w-0 flex-1">Batas 3 putaran revisi tercapai. Lanjut lewat bimbingan tatap muka.</span></p>
    @endif
    @if (! empty($reviewDraft) && ! $detail['can_review'])
        <div class="student-detail-alert" data-orphan-draft><x-icon name="triangle-alert" class="icon-sm shrink-0 text-status-pending" /><span class="min-w-0 flex-1">Draf keputusan Anda tidak terkirim karena entri sudah diputuskan.</span>
            <form method="POST" action="{{ route('review-drafts.destroy', $logbook) }}" data-orphan-draft-form>@csrf @method('DELETE')<button type="submit" class="student-detail-link">Buang draf</button></form>
        </div>
    @endif

    <div @class(['student-detail-grid', 'student-detail-grid--single' => ! $detail['has_main']])>
        @if ($detail['has_main'])
            @include('logbook.partials.student-detail.main')
        @endif
        @include('logbook.partials.student-detail.side')
    </div>
    @if ($hasRoom)<div class="student-detail-dock" data-review-slot="dock"></div>@endif

    @if ($detail['can_reopen'])
        <dialog data-reopen-dialog class="student-detail-dialog" aria-labelledby="reopen-title" @if ($errors->has('feedback_dosen')) data-open @endif>
            <form method="POST" action="{{ route('logbook.reopen-revisi', $logbook) }}" class="space-y-3">
                @csrf
                <input type="hidden" name="review_token" value="{{ $reviewToken ?? '' }}">
                <h2 id="reopen-title">Minta revisi kembali</h2>
                <label for="reopen-feedback" class="block text-sm font-medium text-text-primary">Yang perlu diperbaiki</label>
                <textarea id="reopen-feedback" name="feedback_dosen" rows="4" required minlength="20" aria-describedby="reopen-hint" class="w-full rounded-lg border border-border-control bg-bg-surface px-3 py-2 text-mobile text-text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand md:text-sm">{{ old('feedback_dosen') }}</textarea>
                <p id="reopen-hint" class="student-detail-hint">Minimal 20 karakter.</p>
                @error('feedback_dosen')<p class="text-sm text-status-danger" role="alert">{{ $message }}</p>@enderror
                <div class="flex justify-end gap-2">
                    <button type="button" class="student-detail-button" data-reopen-cancel>Batal</button>
                    <button type="submit" class="btn-primary student-detail-button">Minta revisi</button>
                </div>
            </form>
        </dialog>
    @endif
</div>
{{-- Di luar .student-detail: ruang PDF memakai position fixed, sedangkan container query mengurungnya. --}}
@include('logbook.partials.review.workspace', ['reviewWorkspace' => $reviewWorkspace ?? null, 'bare' => true])
@if ($detail['can_review'])
    @if ($hasRoom)<noscript><style>[data-review-slot] { display: none !important; }</style>@endif
    @include('logbook.partials.review.decision', ['logbook' => $logbook,
        'approveUrl' => route('logbook.approve', $logbook),
        'revisiUrl' => route('logbook.request-revisi', $logbook),
        'archiveUrl' => route('logbook.archive', $logbook),
        'templates' => $templates ?? null,
        'buildUrl' => route('quick-review.build-feedback', $logbook),
        'lastFeedback' => $lastFeedback ?? null,
        'reviewDraft' => $reviewDraft ?? null,
        'useButtons' => false,
        'submitLabel' => 'Simpan Keputusan',
        'detailUrl' => null,
        'pdfOpened' => $logbook->review_opened_at || (!$logbook->lampiran_path && !$logbook->catatan_perbaikan_path) ? '1' : '0',
        'reviewToken' => $reviewToken ?? null])
    @if ($hasRoom)</noscript>@endif
@endif
