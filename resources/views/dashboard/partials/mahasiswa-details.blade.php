@php
    $detailSubtitle = $ta->isKp()
        ? 'Tempat KP, periode, dan anggota kelompok'
        : 'Judul TA'.($ta->periode_mulai ? ', periode' : '');
@endphp
<details class="card group min-w-0">
    <summary class="flex cursor-pointer list-none items-center justify-between gap-3 rounded-card p-4 sm:p-5 [&::-webkit-details-marker]:hidden {{ $focusRing }}">
        <span class="min-w-0">
            <h2 class="font-semibold text-text-primary"><span class="material-symbols-outlined icon-sm align-text-bottom text-text-secondary" aria-hidden="true">folder</span> Detail Program</h2>
            <span class="mt-0.5 block text-xs text-text-secondary">{{ $detailSubtitle }}</span>
        </span>
        <span class="material-symbols-outlined shrink-0 text-text-secondary transition-transform group-open:rotate-180 motion-reduce:transition-none" aria-hidden="true">expand_more</span>
    </summary>
    <div class="border-t border-border p-4 sm:p-5">
        <dl class="grid gap-3 text-sm">
            <div class="min-w-0">
                <dt class="text-xs text-text-secondary">{{ $ta->isKp() ? 'Tempat Kerja Praktek' : 'Judul TA' }}</dt>
                <dd class="mt-0.5 break-words font-semibold text-text-primary">{{ ($ta->isKp() ? $ta->tempat_kp : $ta->judul_ta) ?: 'Belum diisi' }}</dd>
            </div>
            @if ($ta->isKp() || $ta->periode_mulai)
                <div class="min-w-0">
                    <dt class="text-xs text-text-secondary">Periode</dt>
                    <dd class="mt-0.5 break-words text-text-primary">
                        @if ($ta->periode_mulai)
                            {{ $ta->periode_mulai->translatedFormat('d M Y') }} – {{ $ta->periode_selesai?->translatedFormat('d M Y') ?? 'sekarang' }}
                        @else
                            Belum ditentukan
                        @endif
                    </dd>
                </div>
            @endif
            @if ($ta->isKp() && $ta->members->isNotEmpty())
                <div class="min-w-0">
                    <dt class="text-xs text-text-secondary">Anggota Kelompok</dt>
                    <dd class="mt-0.5 break-words text-text-primary">{{ $ta->allMembers()->pluck('name')->join(', ') }}</dd>
                </div>
            @endif
        </dl>
    </div>
</details>
