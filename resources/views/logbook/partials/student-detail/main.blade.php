<div data-detail-main class="card student-detail-card student-detail-main">
    @if (! $detail['has_main'])
        <p class="student-detail-section text-sm text-text-secondary">Belum ada isi. Buka Edit untuk melengkapi.</p>
    @endif
    @if ($main['archive_reason'] !== '')
        <section class="student-detail-section">
            <h2>Alasan diarsipkan</h2>
            <p class="student-detail-text">{{ $main['archive_reason'] }}</p>
        </section>
    @endif
    @if ($main['feedback'] !== '' || $main['feedback_comments'])
        <section class="student-detail-section" data-dosen-message>
            <h2>{{ $main['feedback_title'] }}</h2>
            @if ($main['feedback'] !== '')
                <p class="student-detail-text">{{ $main['feedback'] }}</p>
                @if ($main['feedback_date'] !== '')<p class="student-detail-hint">{{ $main['feedback_date'] }}</p>@endif
            @endif
            @foreach ($main['feedback_comments'] as $note)
                @include('logbook.partials.student-detail.note', ['note' => $note])
            @endforeach
        </section>
    @endif
    @if ($main['message'] !== '')
        <section class="student-detail-section">
            <h2>{{ $main['message_title'] }}</h2>
            <p class="student-detail-text">{{ $main['message'] }}</p>
        </section>
    @endif
    @if ($main['requests'])
        <section class="student-detail-section student-detail-section--list" data-parent-requests>
            <h2>Permintaan perbaikan</h2>
            @foreach ($main['requests'] as $item)
                <article class="student-detail-item" data-parent-request="{{ $item['id'] ?? 'umum' }}">
                    <div class="student-detail-ask">
                        <div class="min-w-0">
                            @include('logbook.partials.student-detail.message', ['who' => $item['who'], 'text' => $item['text']])
                            @if ($item['instruction'] !== '')<p class="student-detail-text mt-1">{{ $item['instruction'] }}</p>@endif
                        </div>
                        @if ($item['page'] !== '')
                            <a href="{{ $detail['viewer_url'] }}" target="_blank" rel="noopener noreferrer" class="student-detail-link shrink-0">Lihat {{ lcfirst($item['page']) }}<x-icon name="arrow-up-right" class="icon-xs" /></a>
                        @endif
                    </div>
                </article>
            @endforeach
        </section>
    @endif
    @if ($main['answers'] || $main['unanswered'])
        <section class="student-detail-section student-detail-section--list" data-jawaban-table data-ack-url="{{ $detail['ack_url'] }}" data-save-url="{{ $detail['reply_url'] ?? '' }}" data-entry-id="{{ $logbook->id }}">
            <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                <h2>{{ $main['answers_title'] }}</h2>
                @if ($main['progress'])<p class="text-sm text-text-secondary">{{ $main['progress']['answered'] }} dari {{ $main['progress']['required'] }} dijawab</p>
                @elseif (($detail['pending_review'] ?? null) !== null)<p class="text-sm text-text-secondary" data-pending-review @if ($detail['pending_review'] === 0) hidden @endif><span data-pending-count>{{ $detail['pending_review'] }}</span> perlu ditinjau</p>@endif
            </div>
            @foreach ($main['answers'] as $item)
                @include('logbook.partials.student-detail.answer', ['item' => $item])
            @endforeach
            @foreach ($main['unanswered'] as $item)
                <article class="student-detail-item" data-unanswered-request="{{ $item['id'] ?: 'umum' }}">
                    <div class="student-detail-ask">
                        @include('logbook.partials.student-detail.message', ['who' => $item['who'], 'text' => $item['text']])
                        @if ($item['page'] !== '')<span class="student-detail-page">{{ $item['page'] }}</span>@endif
                    </div>
                    <div class="student-detail-reply student-detail-reply--{{ $item['answer_who']['role'] }}">
                        <p class="student-detail-text"><span class="student-detail-who student-detail-who--{{ $item['answer_who']['role'] }}">{{ $item['answer_who']['name'] }}<span class="sr-only">:</span></span> <span class="text-status-pending">Belum dijawab</span></p>
                        @if ($detail['editable'])<a href="{{ $detail['edit_url'] }}" class="student-detail-link">Jawab</a>@endif
                    </div>
                </article>
            @endforeach
        </section>
    @endif
    @if ($main['notes'] || ! empty($main['note_items']))
        <section class="student-detail-section" data-student-note @if (! empty($detail['reply_url'])) data-save-url="{{ $detail['reply_url'] }}" @endif>
            <h2>{{ $main['notes_title'] }}</h2>
            @foreach ($main['note_items'] ?? [] as $item)
                @include('logbook.partials.student-detail.answer', ['item' => $item])
            @endforeach
            @foreach ($main['notes'] as $note)
                @include('logbook.partials.student-detail.note', ['note' => $note])
            @endforeach
        </section>
    @endif
    @foreach ($main['old_notes'] as $group)
        <section class="student-detail-section" data-old-notes>
            <h2>{{ $group['label'] }}</h2>
            @if ($group['feedback'] !== '')
                @include('logbook.partials.student-detail.message', ['who' => $group['feedback_who'], 'text' => $group['feedback']])
            @endif
            @foreach ($group['items'] as $note)
                @include('logbook.partials.student-detail.note', ['note' => $note])
            @endforeach
        </section>
    @endforeach
</div>
