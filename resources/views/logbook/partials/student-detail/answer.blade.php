@php
    // Satu butir = satu utas. Tanpa pertanyaan, jawaban menjadi baris pertama.
    $asked = $item['question'] !== '';
    $canReply = $item['can_reply'] ?? false;
    $verdict = $item['verdict'] ?? null;
    $pointId = $item['point_id'] ?? 0;
@endphp
<article id="jawaban-baris-{{ $item['index'] }}" @class(['student-detail-item scroll-mt-24', 'student-detail-item--act' => $canReply]) data-jawaban-row="{{ $item['index'] }}" @if ($item['unanswered_id']) data-unanswered-request="{{ $item['unanswered_id'] }}" @endif>
    <div class="student-detail-ask">
        @include('logbook.partials.student-detail.message', $asked
            ? ['who' => $item['question_who'], 'text' => $item['question']]
            : ['who' => $item['answer_who'], 'text' => $item['answer']])
        <div class="student-detail-info">
            @if ($item['page'] !== '')<span class="student-detail-page">{{ $item['page'] }}</span>@endif
            @if ($pointId > 0)
                <span class="student-detail-verdict text-status-success" data-verdict="accepted" data-point-id="{{ $pointId }}" @if ($verdict !== 'accepted') hidden @endif><x-icon name="circle-check" class="icon-xs" />Diterima</span>
                <span class="student-detail-verdict text-status-pending" data-verdict="blocked" data-point-id="{{ $pointId }}" @if ($verdict !== 'blocked') hidden @endif><x-icon name="triangle-alert" class="icon-xs" />Perlu perbaikan</span>
            @endif
            @if ($canReply)<button type="button" class="student-detail-link" data-reply-open aria-expanded="false" aria-controls="balasan-{{ $item['index'] }}">{{ $item['reply'] !== '' ? 'Ubah balasan' : 'Balas' }}</button>@endif
        </div>
    </div>
    @if (($asked && $item['answer'] !== '') || $item['claim'] || $item['unanswered_id'])
        <div class="student-detail-reply student-detail-reply--{{ $item['answer_who']['role'] }}">
            @if ($asked && $item['answer'] !== '')
                @include('logbook.partials.student-detail.message', ['who' => $item['answer_who'], 'text' => $item['answer']])
            @endif
            @if ($item['claim'])<p class="student-detail-hint">Ditandai: {{ $item['claim'] }}</p>@endif
            @if ($item['unanswered_id'])
                <p class="text-sm text-status-pending">{{ $item['answer'] !== '' ? 'Belum ditandai di PDF' : 'Belum dijawab' }}</p>
                @if ($detail['editable'])<a href="{{ $detail['edit_url'] }}" class="student-detail-link">{{ $item['answer'] !== '' ? 'Lengkapi' : 'Jawab' }}</a>@endif
            @endif
        </div>
    @endif
    @if ($item['reply'] !== '')
        <div class="student-detail-reply student-detail-reply--lecturer" data-jawaban-bubble>
            <span class="sr-only">Balasan Dosen</span>
            @include('logbook.partials.student-detail.message', ['who' => $item['reply_who'], 'text' => $item['reply'], 'time' => $item['reply_time'], 'attr' => 'data-jawaban-bubble-text'])
            @if ($item['acked'])
                <p class="mt-1 text-xs text-status-success" data-jawaban-ack-state>Sudah ditindaklanjuti{{ $item['ack_time'] !== '' ? ', '.$item['ack_time'] : '' }}</p>
            @elseif ($item['can_ack'])
                <button type="button" class="student-detail-button mt-2" data-jawaban-ack>Sudah ditindaklanjuti</button>
                <p class="mt-1 text-xs" data-jawaban-ack-status role="status" aria-live="polite"></p>
            @endif
        </div>
    @endif
    @if ($item['instruction'] !== '')
        <div class="student-detail-reply student-detail-reply--lecturer" data-jawaban-bubble data-jawaban-instruction>
            <span class="sr-only">Balasan Dosen</span>
            @include('logbook.partials.student-detail.message', ['who' => $item['question_who'], 'text' => $item['instruction'], 'time' => $item['instruction_time'], 'attr' => 'data-jawaban-bubble-text'])
        </div>
    @endif
    @if ($canReply)
        <form id="balasan-{{ $item['index'] }}" class="student-detail-reply student-detail-reply--lecturer space-y-2" data-reply-form hidden>
            <label class="sr-only" for="balasan-teks-{{ $item['index'] }}">Balasan Anda</label>
            <textarea id="balasan-teks-{{ $item['index'] }}" data-jawaban-reply rows="2" maxlength="2000" class="w-full rounded-lg border border-border-control bg-bg-surface px-3 py-2 text-mobile text-text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand md:text-sm">{{ $item['reply'] }}</textarea>
            @if ($item['can_resolve'])
                <label class="flex min-h-11 w-fit cursor-pointer items-center gap-2.5 text-sm"><input type="checkbox" data-jawaban-resolve class="h-5 w-5 accent-brand">Tandai sebagai ditinjau</label>
            @endif
            <div class="flex flex-wrap gap-2">
                <button type="submit" class="student-detail-button" data-jawaban-save>Simpan</button>
                <button type="button" class="student-detail-button student-detail-button--plain" data-reply-cancel>Batal</button>
            </div>
            <p role="alert" class="text-sm text-status-danger" data-reply-error hidden></p>
        </form>
    @endif
</article>
