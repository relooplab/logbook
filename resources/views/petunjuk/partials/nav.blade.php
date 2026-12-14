{{-- Sidebar topik Petunjuk: hanya grup yang relevan dengan peran user. --}}
@php
    $roleLabel = auth()->user()->isAdmin() ? 'Admin (semua panduan)' : (auth()->user()->isDosen() ? 'Dosen' : 'Mahasiswa');
@endphp
<nav aria-label="Daftar topik petunjuk" class="petunjuk-nav card p-3 lg:sticky lg:top-20 lg:max-h-[calc(100vh-6rem)] lg:overflow-y-auto">
    <details class="group" open data-petunjuk-nav>
        <summary class="flex cursor-pointer list-none items-center justify-between gap-2 rounded-control px-2 py-2 lg:cursor-default">
            <span>
                <span class="block text-[10px] uppercase tracking-widest text-text-secondary">Panduan untuk</span>
                <span class="block text-sm font-semibold text-text-primary">{{ $roleLabel }}</span>
            </span>
            <span class="material-symbols-outlined icon-md text-text-secondary transition-transform group-open:rotate-180 lg:hidden" aria-hidden="true">expand_more</span>
        </summary>

        <a href="{{ route('petunjuk.index') }}"
           class="mt-1 flex items-center gap-2 rounded-control px-2 py-1.5 text-sm {{ $current === null ? 'bg-brand/10 font-semibold text-brand' : 'text-text-secondary hover:bg-bg-hover hover:text-text-primary' }}"
           @if ($current === null) aria-current="page" @endif>
            <span class="material-symbols-outlined icon-sm" aria-hidden="true">home</span>
            Mulai di sini
        </a>

        @foreach ($nav as $group)
            <div class="px-2 pb-1 pt-4 text-[10px] uppercase tracking-widest text-text-secondary">{{ $group['title'] }}</div>
            <ul class="space-y-0.5">
                @foreach ($group['topics'] as $t)
                    @php $isCurrent = $current === $t['code']; @endphp
                    <li>
                        <a href="{{ route('petunjuk.show', $t['code']) }}"
                           class="flex items-start gap-2 rounded-control px-2 py-1.5 text-sm leading-snug {{ $isCurrent ? 'bg-brand/10 font-semibold text-brand' : 'text-text-secondary hover:bg-bg-hover hover:text-text-primary' }}"
                           @if ($isCurrent) aria-current="page" @endif>
                            <span class="w-7 shrink-0 font-mono text-[11px] leading-5 opacity-70">{{ $t['label'] }}</span>
                            <span class="min-w-0 flex-1">{{ $t['title'] }}</span>
                            @if ($t['star'])
                                <span class="shrink-0 text-status-pending" title="Langkah pertama" aria-label="Langkah pertama">★</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        @endforeach
    </details>
</nav>
<script>
    // Layar kecil: daftar topik dilipat agar konten langsung terlihat.
    (function () {
        var d = document.querySelector('[data-petunjuk-nav]');
        if (d && window.matchMedia('(max-width: 1023px)').matches) d.removeAttribute('open');
        if (d) d.addEventListener('toggle', function () {
            if (window.matchMedia('(min-width: 1024px)').matches && !d.open) d.open = true;
        });
        // Desktop: gulir daftar topik agar topik aktif terlihat (tanpa menggulir halaman).
        var nav = document.querySelector('.petunjuk-nav');
        var cur = nav && nav.querySelector('ul [aria-current="page"]');
        if (cur && window.matchMedia('(min-width: 1024px)').matches) {
            nav.scrollTop = Math.max(0, cur.offsetTop - nav.clientHeight / 2);
        }
    })();
</script>
