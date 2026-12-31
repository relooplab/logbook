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
            <h2>Pesan Dosen</h2>
            @if ($main['feedback'] !== '')
                <p class="student-detail-text">{{ $main['feedback'] }}</p>
                @if ($main['feedback_date'] !== '')<p class="student-detail-hint">{{ $main['feedback_date'] }}</p>@endif
            @endif
            @foreach ($main['feedback_comments'] as $note)
                @include('logbook.partials.student-detail.note', ['note' => $note, 'showAuthor' => false])
            @endforeach
        </section>
    @endif
    @if ($main['message'] !== '')
        <section class="student-detail-section">
            <h2>Pesan untuk Dosen</h2>
            <p class="student-detail-text">{{ $main['message'] }}</p>
        </section>
    @endif
    @if ($main['requests'])
        <section class="student-detail-section student-detail-section--list" data-parent-requests>
            <h2>Permintaan perbaikan</h2>
            @foreach ($main['requests'] as $item)
                <article class="student-detail-item" data-parent-request="{{ $item['id'] ?? 'umum' }}">
                    <div class="student-detail-line">
                        <p class="student-detail-who">Dosen</p>
                        <div class="min-w-0">
                            <p class="student-detail-text">{{ $item['text'] }}</p>
                            @if ($item['instruction'] !== '')<p class="student-detail-text mt-1">{{ $item['instruction'] }}</p>@endif
                            @if ($item['page'] !== '')
                                <p class="student-detail-hint">{{ $item['page'] }}</p>
                                <a href="{{ $detail['viewer_url'] }}" target="_blank" rel="noopener noreferrer" class="student-detail-link">Lihat di PDF<x-icon name="arrow-up-right" class="icon-xs" /></a>
                            @endif
                        </div>
                    </div>
                </article>
            @endforeach
        </section>
    @endif
    @if ($main['answers'] || $main['unanswered'])
        <section class="student-detail-section student-detail-section--list" data-jawaban-table data-ack-url="{{ $detail['ack_url'] }}" data-entry-id="{{ $logbook->id }}">
            <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                <h2>Jawaban</h2>
                @if ($main['progress'])<p class="text-sm text-text-secondary">{{ $main['progress']['answered'] }} dari {{ $main['progress']['required'] }} dijawab</p>@endif
            </div>
            @foreach ($main['answers'] as $item)
                @include('logbook.partials.student-detail.answer', ['item' => $item])
            @endforeach
            @foreach ($main['unanswered'] as $item)
                <article class="student-detail-item" data-unanswered-request="{{ $item['id'] ?: 'umum' }}">
                    <div class="student-detail-line">
                        <p class="student-detail-who">Dosen</p>
                        <div class="min-w-0">
                            <p class="student-detail-text">{{ $item['text'] }}</p>
                            @if ($item['page'] !== '')<p class="student-detail-hint">{{ $item['page'] }}</p>@endif
                        </div>
                    </div>
                    <div class="student-detail-line">
                        <p class="student-detail-who">Anda</p>
                        <div class="min-w-0">
                            <p class="text-sm text-status-pending">Belum dijawab</p>
                            <a href="{{ $detail['edit_url'] }}" class="student-detail-link">Jawab</a>
                        </div>
                    </div>
                </article>
            @endforeach
        </section>
    @endif
    @if ($main['notes'])
        <section class="student-detail-section" data-student-note>
            <h2>Catatan</h2>
            @foreach ($main['notes'] as $note)
                @include('logbook.partials.student-detail.note', ['note' => $note, 'showAuthor' => false])
            @endforeach
        </section>
    @endif
    @foreach ($main['old_notes'] as $group)
        <details class="student-detail-old" data-old-notes>
            <summary><span class="min-w-0 flex-1">{{ $group['label'] }}</span><x-icon name="chevron-right" class="icon-sm shrink-0 text-text-secondary" /></summary>
            <div class="space-y-4 pb-5">
                @if ($group['feedback'] !== '')
                    <div>
                        <p class="student-detail-text">{{ $group['feedback'] }}</p>
                        <p class="student-detail-hint">Pesan Dosen</p>
                    </div>
                @endif
                @foreach ($group['items'] as $note)
                    @include('logbook.partials.student-detail.note', ['note' => $note, 'showAuthor' => true])
                @endforeach
            </div>
        </details>
    @endforeach
</div>
