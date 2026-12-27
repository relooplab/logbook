<section class="card min-w-0 p-4 sm:p-5" aria-labelledby="actions-heading">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 id="actions-heading" class="font-semibold text-text-primary">Perlu Tindakan <span class="font-normal text-text-secondary">({{ $taskCount }})</span></h2>
        <a href="{{ route('logbook.index', ['program' => $ta->jenis]) }}" class="inline-flex min-h-[44px] items-center text-xs font-semibold text-brand hover:underline lg:min-h-0 {{ $focusRing }}">Semua Entri →</a>
    </div>
    @if ($taskCount === 0)
        @if ($completion?->finished)
            <div class="mt-3 flex items-center gap-3 rounded-control bg-bg-panel p-3">
                <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-control {{ $chipTone('success') }}" aria-hidden="true"><span class="material-symbols-outlined icon-sm">task_alt</span></span>
                <p class="text-sm text-text-secondary"><strong class="block text-text-primary">Semua tahap selesai</strong>Tidak ada lagi yang perlu dikerjakan di Logbook.</p>
            </div>
        @elseif ($hasWaiting)
            <div class="mt-3 flex items-center gap-3 rounded-control bg-bg-panel p-3">
                <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-control {{ $chipTone('pending') }}" aria-hidden="true"><span class="material-symbols-outlined icon-sm">hourglass_top</span></span>
                <p class="text-sm text-text-secondary"><strong class="block text-text-primary">Tidak ada tindakan lain untuk Anda</strong>Yang sudah dikirim sedang menunggu dosen.</p>
            </div>
        @else
            <div class="mt-3 flex items-center gap-3 rounded-control bg-bg-panel p-3">
                <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-control {{ $chipTone('success') }}" aria-hidden="true"><span class="material-symbols-outlined icon-sm">task_alt</span></span>
                <p class="text-sm text-text-secondary"><strong class="block text-text-primary">Tidak ada tindakan lain yang tertunda</strong>Draf, action item, dan pengumuman sudah beres.</p>
            </div>
        @endif
    @else
        <ul class="mt-1 divide-y divide-border">
            @if ($milestoneInList)
                <li class="flex items-start gap-3 py-3">
                    <span class="mt-0.5 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-control {{ $chipTone('brand') }}" aria-hidden="true"><span class="material-symbols-outlined icon-sm">event</span></span>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-semibold text-brand">Milestone Berikutnya{{ $milestone['when'] ? ' · '.$milestone['when'] : '' }}</p>
                        <p class="break-words text-sm font-semibold text-text-primary">{{ $milestone['title'] }}</p>
                        <p class="break-words text-xs text-text-secondary">{{ $milestone['desc'] }}</p>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <a href="{{ $milestone['primary'][1] }}" class="btn-secondary inline-flex min-h-[44px] items-center px-3 py-1.5 text-xs font-semibold lg:min-h-[36px] {{ $focusRing }}">{{ $milestone['primary'][0] }}</a>
                            @foreach ($milestone['others'] as [$label, $href])
                                <a href="{{ $href }}" class="btn-ghost inline-flex min-h-[44px] items-center px-3 py-1.5 text-xs font-semibold lg:min-h-[36px] {{ $focusRing }}">{{ $label }}</a>
                            @endforeach
                        </div>
                        @if ($milestone['hint'])
                            <p class="mt-2 text-xs text-text-secondary">Bisa juga mengajukan jenis lain (mis. <strong>Sidang</strong>) bila sudah siap lebih awal — pilih di bagian “Jenis Bahan” pada formulir.</p>
                        @endif
                    </div>
                </li>
            @endif
            @foreach ($tasks as $task)
                <li class="flex flex-wrap items-start gap-3 py-3 sm:flex-nowrap" @isset($task['kind']) data-task="{{ $task['kind'] }}" @endisset>
                    <span class="mt-0.5 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-control {{ $chipTone($task['tone']) }}" aria-hidden="true"><span class="material-symbols-outlined icon-sm">{{ $task['icon'] }}</span></span>
                    <div class="min-w-0 flex-1 basis-[calc(100%-3rem)] sm:basis-0">
                        <p class="break-words text-sm font-semibold text-text-primary">{{ $task['title'] }}</p>
                        <p class="break-words text-xs text-text-secondary">{{ $task['desc'] }}</p>
                    </div>
                    <a href="{{ $task['cta'][1] }}" class="ml-12 inline-flex min-h-[44px] shrink-0 items-center text-sm font-semibold text-brand hover:underline sm:ml-0 lg:min-h-0 {{ $focusRing }}">{{ $task['cta'][0] }} →</a>
                </li>
            @endforeach
            @foreach ($unreadAnnouncements as $a)
                <li class="flex flex-wrap items-start gap-3 py-3 sm:flex-nowrap">
                    <span class="mt-0.5 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-control {{ $chipTone('pending') }}" aria-hidden="true"><span class="material-symbols-outlined icon-sm">campaign</span></span>
                    <div class="min-w-0 flex-1 basis-[calc(100%-3rem)] sm:basis-0">
                        <p class="break-words text-sm font-semibold text-text-primary">{{ $a->title }}</p>
                        <p class="line-clamp-3 break-words text-xs text-text-secondary">{{ $a->body }}</p>
                        <p class="mt-0.5 text-xs text-text-secondary">Pengumuman dari {{ $a->sender?->name }} · {{ $a->created_at?->diffForHumans() }}</p>
                    </div>
                    <form method="POST" action="{{ route('announcements.read', $a) }}" class="ml-12 shrink-0 sm:ml-0">@csrf<button class="btn-ghost min-h-[44px] px-3 py-1.5 text-xs font-semibold lg:min-h-[36px] {{ $focusRing }}">Tandai Dibaca</button></form>
                </li>
            @endforeach
            @if ($continueTa)
                <li class="flex items-start gap-3 py-3">
                    <span class="mt-0.5 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-control {{ $chipTone('brand') }}" aria-hidden="true"><span class="material-symbols-outlined icon-sm">school</span></span>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-text-primary">Selesai KP? Lanjut ke Tugas Akhir</p>
                        <a href="{{ route('profile.select-dosen') }}" class="inline-flex min-h-[44px] items-center text-xs font-semibold text-brand hover:underline lg:min-h-0 {{ $focusRing }}">Buat program TA →</a>
                    </div>
                    <form method="POST" action="{{ route('dashboard.lanjut-ta.dismiss') }}">@csrf<button type="submit" aria-label="Tutup pengingat lanjut ke TA" class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-control p-2 text-text-secondary hover:bg-bg-hover lg:min-h-0 lg:min-w-0 {{ $focusRing }}"><span class="material-symbols-outlined icon-sm" aria-hidden="true">close</span></button></form>
                </li>
            @endif
        </ul>
    @endif
</section>
