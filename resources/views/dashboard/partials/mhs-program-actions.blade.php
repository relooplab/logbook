<div class="flex flex-wrap items-center gap-4">
    <a href="{{ $card['add_url'] }}" class="inline-flex h-11 items-center gap-2 rounded-control bg-brand px-4 text-sm font-semibold text-on-accent transition-opacity hover:opacity-90">
        <x-icon name="plus" class="icon-sm" />
        Tambah Logbook {{ $card['key'] }}
    </a>
    <a href="{{ $card['detail_url'] }}" class="inline-flex h-11 items-center text-[13px] font-semibold leading-[18px] text-brand hover:underline">
        Detail {{ $card['key'] }}
    </a>
</div>
