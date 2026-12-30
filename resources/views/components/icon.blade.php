@props(['name'])

@php
    $body = \App\Support\LucideIcons::body((string) $name);
@endphp

<svg {{ $attributes->class(['icon']) }} data-icon="{{ $name }}" xmlns="http://www.w3.org/2000/svg" width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $body !!}</svg>