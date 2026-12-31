{{-- $item null = cetakan untuk item yang ditambahkan lewat JavaScript. --}}
<li class="student-detail-todo" data-action-item="{{ $item?->id }}">
    @if ($canToggle)
        <label class="flex min-h-11 min-w-0 flex-1 cursor-pointer items-center gap-2.5">
            <input type="checkbox" class="h-5 w-5 shrink-0 accent-brand" @checked($item?->is_done)>
            <span data-action-text @class(['min-w-0 break-words text-sm', 'text-text-secondary line-through' => $item?->is_done])>{{ $item?->text }}</span>
        </label>
    @else
        <x-icon :name="$item?->is_done ? 'circle-check' : 'circle'" class="icon-md shrink-0 text-text-secondary" />
        <span data-action-text class="min-w-0 flex-1 break-words text-sm">{{ $item?->text }}</span>
        @if ($item?->is_done)<span class="sr-only">Selesai</span>@endif
    @endif
    <button type="button" class="student-detail-icon-button student-detail-icon-button--plain" data-action-delete aria-label="Hapus {{ $item?->text }}"><x-icon name="x" class="icon-sm" /></button>
</li>
