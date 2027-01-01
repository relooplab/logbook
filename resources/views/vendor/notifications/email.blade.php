@php
    $emailTitle = $title ?? null;
    $emailCategory = $category ?? null;
    $emailTone = $tone ?? 'info';
    $emailGreeting = $greeting ?? null;
    $preheaderText = $preheader ?? null;

    if ($preheaderText === null) {
        // Pratinjau inbox: baris pertama isi email, tanpa sintaks markdown.
        $firstLine = (string) ($introLines[0] ?? '');
        $preheaderText = trim(preg_replace('/\s+/', ' ', strip_tags(
            preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $firstLine)
        )));
    }
@endphp
<x-mail::message :category="$emailCategory" :tone="$emailTone" :preheader="$preheaderText">
{{-- Template notifikasi email (override bawaan Laravel) dengan teks Bahasa
     Indonesia. Teks ditulis langsung (bukan @lang) karena APP_LOCALE produksi
     masih 'en'; mengubah locale global berisiko memengaruhi format lain. --}}
{{-- Judul: fungsi email (bukan sapaan) --}}
@if (filled($emailTitle))
<h1>{{ $emailTitle }}</h1>
@endif

@if (filled($emailGreeting))
<p class="greeting">{{ $emailGreeting }}</p>
@endif

{{-- Intro Lines --}}
@foreach ($introLines as $line)
{{ $line }}

@endforeach

{{-- Action Button --}}
@isset($actionText)
<?php
    $color = match ($level) {
        'success', 'error' => $level,
        default => 'primary',
    };
?>
<x-mail::button :url="$actionUrl" :color="$color">
{{ $actionText }}
</x-mail::button>
@endisset

{{-- Outro Lines --}}
@foreach ($outroLines as $line)
{{ $line }}

@endforeach

{{-- Salutation --}}
@if (! empty($salutation))
{{ $salutation }}
@else
<p class="signature">Salam,<br>{{ config('app.name') }}</p>
@endif

{{-- Subcopy --}}
@isset($actionText)
<x-slot:subcopy>
Jika tombol "{{ $actionText }}" tidak bisa diklik, salin dan tempel URL berikut ke browser Anda:

<span class="break-all"><a href="{{ $actionUrl }}" style="color: #2458ac;">{{ $displayableActionUrl }}</a></span>
</x-slot:subcopy>
@endisset
</x-mail::message>
