@php $hint = implode(', ', array_filter([$showAuthor && $note['from_dosen'] ? 'Dosen' : '', $note['page']])); @endphp
<div>
    <p class="student-detail-text">{{ $note['text'] }}</p>
    @if ($hint !== '')<p class="student-detail-hint">{{ $hint }}</p>@endif
    @if ($note['reply'])<p class="student-detail-text mt-1"><span class="text-text-secondary">Balasan {{ $note['reply']['who'] }}:</span> {{ $note['reply']['text'] }}</p>@endif
</div>
