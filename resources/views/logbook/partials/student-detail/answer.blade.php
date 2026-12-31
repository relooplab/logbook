<article id="jawaban-baris-{{ $item['index'] }}" class="student-detail-item scroll-mt-24" data-jawaban-row="{{ $item['index'] }}" @if ($item['unanswered_id']) data-unanswered-request="{{ $item['unanswered_id'] }}" @endif>
    @if ($item['question'] !== '')
        <div class="student-detail-line">
            <p class="student-detail-who">Dosen</p>
            <div class="min-w-0">
                <p class="student-detail-text">{{ $item['question'] }}</p>
                @if ($item['page'] !== '')<p class="student-detail-hint">{{ $item['page'] }}</p>@endif
            </div>
        </div>
    @endif
    @if ($item['answer'] !== '' || $item['unanswered_id'])
        <div class="student-detail-line">
            <p class="student-detail-who">Anda</p>
            <div class="min-w-0">
                @if ($item['answer'] !== '')<p class="student-detail-text">{{ $item['answer'] }}</p>@endif
                @if ($item['question'] === '' && $item['page'] !== '')<p class="student-detail-hint">{{ $item['page'] }}</p>@endif
                @if ($item['claim'])<p class="student-detail-hint">Ditandai: {{ $item['claim'] }}</p>@endif
                @if ($item['unanswered_id'])
                    <p class="text-sm text-status-pending">{{ $item['answer'] !== '' ? 'Belum ditandai di PDF' : 'Belum dijawab' }}</p>
                    <a href="{{ $detail['edit_url'] }}" class="student-detail-link">{{ $item['answer'] !== '' ? 'Lengkapi' : 'Jawab' }}</a>
                @endif
            </div>
        </div>
    @endif
    @if ($item['reply'] !== '')
        <div class="student-detail-line" data-jawaban-bubble>
            <p class="student-detail-who"><span class="sr-only">Balasan Dosen</span><span aria-hidden="true">Dosen</span></p>
            <div class="min-w-0">
                <p class="student-detail-text" data-jawaban-bubble-text>{{ $item['reply'] }}</p>
                <p class="student-detail-hint" data-jawaban-bubble-time>{{ $item['reply_time'] }}</p>
                @if ($item['acked'])
                    <p class="mt-1 text-xs text-status-success" data-jawaban-ack-state>Sudah ditindaklanjuti{{ $item['ack_time'] !== '' ? ', '.$item['ack_time'] : '' }}</p>
                @elseif ($item['can_ack'])
                    <button type="button" class="student-detail-button mt-2" data-jawaban-ack>Sudah ditindaklanjuti</button>
                    <p class="mt-1 text-xs" data-jawaban-ack-status role="status" aria-live="polite"></p>
                @endif
            </div>
        </div>
    @endif
    @if ($item['instruction'] !== '')
        <div class="student-detail-line" data-jawaban-bubble data-jawaban-instruction>
            <p class="student-detail-who"><span class="sr-only">Balasan Dosen</span><span aria-hidden="true">Dosen</span></p>
            <div class="min-w-0">
                <p class="student-detail-text" data-jawaban-bubble-text>{{ $item['instruction'] }}</p>
                <p class="student-detail-hint" data-jawaban-bubble-time>{{ $item['instruction_time'] }}</p>
            </div>
        </div>
    @endif
</article>
