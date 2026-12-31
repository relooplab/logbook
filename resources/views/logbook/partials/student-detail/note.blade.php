<div class="student-detail-note">
    <div class="student-detail-ask">
        @include('logbook.partials.student-detail.message', ['who' => $note['who'], 'text' => $note['text']])
        @if ($note['page'] !== '')<span class="student-detail-page">{{ $note['page'] }}</span>@endif
    </div>
    @if ($note['reply'])
        <div class="student-detail-reply student-detail-reply--{{ $note['reply']['who']['role'] }}">
            @include('logbook.partials.student-detail.message', ['who' => $note['reply']['who'], 'text' => $note['reply']['text']])
        </div>
    @endif
</div>
