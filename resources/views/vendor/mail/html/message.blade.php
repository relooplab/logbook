@props([
    'preheader' => null,
    'category' => null,
    'tone' => 'info',
])
<x-mail::layout>
{{-- Preheader: teks pratinjau di kotak masuk (tersembunyi di badan email) --}}
<x-slot:preheader>
@if (filled($preheader))
<div class="preheader" style="display: none; font-size: 1px; line-height: 1px; max-height: 0; max-width: 0; opacity: 0; overflow: hidden; mso-hide: all;">{{ $preheader }}</div>
@endif
</x-slot:preheader>

{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')" :category="$category" :tone="$tone">
{{ config('app.name') }}
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
@php $footerBrand = trim((string) config('app.name', 'Logbook')); @endphp
@if ($footerBrand === 'Logbook')
© {{ date('Y') }} <span style="font-weight: 700;"><span style="color: #2458ac;">Log</span><span style="color: #874008;">book</span></span>. Hak cipta dilindungi.
@else
© {{ date('Y') }} {{ $footerBrand }}. Hak cipta dilindungi.
@endif
<br>Email otomatis — jangan membalas email ini.
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
