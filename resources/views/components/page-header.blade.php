@props(['title' => '', 'subtitle' => '', 'description' => ''])
{{-- Header halaman konsisten: judul + subtitle + area aksi (kanan). --}}
<div class="flex flex-wrap items-center justify-between gap-3">
    <div class="min-w-0">
        @isset($subtitle)
            @if ($subtitle !== '')
                <p class="text-xs font-medium uppercase tracking-[0.08em] text-text-secondary mb-1">{{ $subtitle }}</p>
            @endif
        @endisset
        <h1 class="font-heading font-semibold text-page text-text-primary">{{ $title }}</h1>
        @if ($description !== '')
            <p class="mt-1 text-sm text-text-secondary">{{ $description }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="flex flex-wrap gap-2 w-full sm:w-auto">{{ $actions }}</div>
    @endisset
</div>
