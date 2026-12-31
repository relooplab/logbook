@php
    $main = $detail['main'];
    $actions = $detail['actions'];
    $primary = $actions['primary'];
    $secondary = $actions['secondary'];
    $chatInline = ($secondary['key'] ?? null) === 'chat';
    $hasMenu = $actions['chat_url'] || $actions['can_add_item'] || $actions['can_delete'];
@endphp
<div data-student-detail class="student-detail {{ $detail['is_kp'] ? 'pgm-kp' : '' }}">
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
                                <a role="menuitem" tabindex="-1" href="{{ $actions['chat_url'] }}" @class(['student-detail-menu-chat' => $chatInline])><x-icon name="message-circle" class="icon-sm" />Diskusikan</a>
                            @endif
                            @if ($actions['can_add_item'])
                                <button type="button" role="menuitem" tabindex="-1" data-action-add><x-icon name="plus" class="icon-sm" />Tambah yang dikerjakan</button>
                            @endif
                            @if ($actions['can_delete'])
                                <form role="none" method="POST" action="{{ route('logbook.destroy', $logbook) }}" onsubmit="return confirm('Hapus entri ini? Tindakan tidak dapat dibatalkan.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" role="menuitem" tabindex="-1" class="text-status-danger"><x-icon name="trash-2" class="icon-sm" />Hapus</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endif
                @if ($secondary)
                    <a href="{{ $secondary['url'] }}" @class(['student-detail-button', 'student-detail-button--desktop' => $chatInline])>{{ $secondary['label'] }}</a>
                @endif
                @if ($primary && $primary['key'] === 'submit')
                    <form method="POST" action="{{ $primary['url'] }}" data-submit-once>
                        @csrf
                        <button type="submit" data-detail-primary class="btn-primary student-detail-button">{{ $primary['label'] }}</button>
                    </form>
                @elseif ($primary)
                    <a href="{{ $primary['url'] }}" data-detail-primary class="btn-primary student-detail-button">{{ $primary['label'] }}</a>
                @endif
            </div>
        </div>
    </header>

    @if ($errors->any())
        <p role="alert" class="student-detail-alert student-detail-alert--danger"><x-icon name="triangle-alert" class="icon-sm shrink-0 text-status-danger" /><span class="min-w-0 flex-1 break-words">{{ $errors->first() }}</span></p>
    @endif
    @if ($detail['pending'])
        <a href="{{ $detail['pending']['url'] }}" class="student-detail-alert"><x-icon name="triangle-alert" class="icon-sm shrink-0 text-status-pending" /><span class="min-w-0 flex-1">Ada {{ $detail['pending']['count'] }} revisi lain yang belum selesai</span><x-icon name="chevron-right" class="icon-sm shrink-0 text-text-secondary" /></a>
    @endif
    @if ($detail['round_limit'])
        <p class="student-detail-alert"><x-icon name="triangle-alert" class="icon-sm shrink-0 text-status-pending" /><span class="min-w-0 flex-1">Batas 3 putaran revisi tercapai. Lanjut lewat bimbingan tatap muka.</span></p>
    @endif

    <div @class(['student-detail-grid', 'student-detail-grid--single' => ! $detail['has_main'] && ! $detail['editable']])>
        @if ($detail['has_main'] || $detail['editable'])
            @include('logbook.partials.student-detail.main')
        @endif
        @include('logbook.partials.student-detail.side')
    </div>
</div>
