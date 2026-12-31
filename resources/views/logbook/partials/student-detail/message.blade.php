{{-- Satu ucapan utas: $who {name, role}, $text; $attr, $time opsional. --}}
<p class="student-detail-text"><span class="student-detail-who student-detail-who--{{ $who['role'] }}">{{ $who['name'] }}<span class="sr-only">:</span></span> <span {{ $attr ?? '' }}>{{ $text }}</span>@if (($time ?? '') !== '') <span class="student-detail-time" data-jawaban-bubble-time>{{ $time }}</span>@endif</p>
