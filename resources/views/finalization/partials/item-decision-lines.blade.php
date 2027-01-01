@php
    $withReason = $withReason ?? false;
@endphp
@foreach ($decisions as $decision)
    <p class="text-xs leading-5 text-text-secondary">
        {{ $actionLabels[$decision->action] ?? ucfirst($decision->action) }} oleh <span class="font-semibold text-text-primary">{{ $actorName($decision) }}</span>@if ($decision->created_at) · {{ $fmtTime($decision->created_at) }}@endif
        @if ($decision->item !== ($item ?? null)) · Lembar pengesahan @endif
    </p>
    @if ($withReason && filled($decision->alasan))
        <p class="mt-0.5 whitespace-pre-line break-words text-sm leading-5 text-text-primary">{{ $decision->alasan }}</p>
    @endif
@endforeach
