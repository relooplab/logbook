@php
    /** @var array $d */
    $attr = $attr ?? 'data-final-item-state';
    $class = $class ?? '';
@endphp
<span class="inline-flex shrink-0 items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium {{ $d['stateChip'] }} {{ $class }}" {{ $attr }}="{{ $d['archived'] ? 'archived' : $d['state'] }}">
    <x-icon :name="$d['stateIcon']" class="shrink-0 text-[14px]" />
    {{ $d['stateName'] }}
</span>
