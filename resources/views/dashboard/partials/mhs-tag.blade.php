@php
    $__tag = strtoupper($program ?? 'TA');
    $__kp = $__tag === 'KP';
    $__solid = $solid ?? false;
@endphp
<span class="inline-flex h-7 w-14 shrink-0 items-center justify-center gap-1.5 rounded-md text-[13px] font-semibold leading-[18px] text-brand {{ $__kp ? 'pgm-kp' : '' }} {{ $__solid ? 'bg-bg-surface' : 'bg-brand-light' }}">
    <x-icon :name="$__kp ? 'building' : 'graduation-cap'" class="icon-sm" />
    {{ $__tag }}
</span>
