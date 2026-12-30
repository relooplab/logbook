@php
    if (!function_exists('tlColor')) {
        function tlColor($status) {
            return match ($status) {
                "approved" => "bg-brand",
                "revisi" => "bg-status-pending",
                "submitted" => "bg-brand",
                "comment" => "bg-brand",
                "future" => "bg-bg-hover",
                default => "bg-bg-hover",
            };
        }
    }
    if (!function_exists('tlIcon')) {
        function tlIcon($status) {
            return match ($status) {
                "approved" => "circle-check",
                "revisi" => "refresh-cw",
                "submitted" => "send-horizontal",
                "comment" => "message-square",
                "future" => "circle",
                default => "dot",
            };
        }
    }
    if (!function_exists('tlIconColor')) {
        function tlIconColor($status) {
            return match ($status) {
                "approved" => "text-status-success",
                "revisi" => "text-status-danger",
                "submitted" => "text-status-info",
                "comment" => "text-accent-teal",
                "future" => "text-text-secondary",
                default => "text-text-secondary",
            };
        }
    }
    // Dot health: green/yellow/red (sama dengan health indicator).
    if (!function_exists('healthDot')) {
        function healthDot($r) {
            return match ($r) {
                'green' => 'bg-status-success',
                'yellow' => 'bg-status-pending',
                default => 'bg-status-danger',
            };
        }
    }
    $reg = $regularity ?? 'red';
    $regTip = $regularityTooltip ?? '';
@endphp

@if (empty($timeline))
    <p class="text-sm text-text-secondary">Belum ada aktivitas.</p>
@else
    <ol class="relative border-l-2 border-border ml-2 space-y-4">
        @foreach ($timeline as $item)
            <li class="ml-4"> <span
                    class="absolute -left-[9px] mt-1.5 h-3.5 w-3.5 rounded-full {{ tlColor($item["status"]) }}"></span>
                <div class="flex items-center gap-2"> <span
                        class="text-xs text-text-secondary font-medium w-16 shrink-0 font-mono">{{ $item["date"] }}</span>
                    @if (!empty($item["url"]))
                        <a href="{{ $item["url"] }}" class="text-sm hover:text-brand hover:underline min-w-0 break-words">{{ $item["label"] }}</a>
                    @else
                        <span class="text-sm min-w-0 break-words">{{ $item["label"] }}</span>
                    @endif
                    <x-icon
                        :name="tlIcon($item['status'])" class="icon-sm shrink-0 {{ tlIconColor($item['status']) }}" />
                    @if ($item["type"] !== "future")
                        <span class="inline-block w-2.5 h-2.5 rounded-full ml-auto shrink-0 {{ healthDot($reg) }}"
                            title="Health bimbingan: {{ ucfirst($reg) }} — {{ $regTip }}"></span>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>
@endif
