@extends('layouts.app')

@section('title', 'Dashboard Dosen')

@section('content')
@php
    // Sapaan tanpa gelar di belakang koma ("Dr. Andi Pratama, S.T., M.T." -> "Dr. Andi Pratama").
    $greetName = trim(\Illuminate\Support\Str::before(auth()->user()->name, ','));
    $kinds = [
        'approval' => ['label' => 'Persetujuan', 'icon' => 'how_to_reg', 'tone' => 'bg-status-danger/10 text-status-danger'],
        'penguji' => ['label' => 'Usulan penguji', 'icon' => 'group_add', 'tone' => 'bg-status-pending/10 text-status-pending'],
        'grade' => ['label' => 'Nilai sidang', 'icon' => 'grading', 'tone' => 'bg-status-pending/10 text-status-pending'],
        'hasil_sidang' => ['label' => 'Hasil sidang', 'icon' => 'history_edu', 'tone' => 'bg-status-danger/10 text-status-danger'],
        'review' => ['label' => 'Review', 'icon' => 'rate_review', 'tone' => 'bg-status-info/10 text-status-info'],
        'seminar' => ['label' => 'Bahan seminar', 'icon' => 'co_present', 'tone' => 'bg-brand/10 text-brand'],
        'finalisasi' => ['label' => 'Finalisasi', 'icon' => 'task_alt', 'tone' => 'bg-status-pending/10 text-status-pending'],
    ];
    $hiddenLabel = ['review' => 'logbook/revisi', 'seminar' => 'bahan seminar/sidang'];
    $ritmeBadge = ['ok' => 'badge-success', 'slow' => 'badge-pending', 'late' => 'badge-danger', 'new' => 'badge-neutral'];
    $rosterFilters = ['all' => 'Semua', 'waiting' => 'Menunggu Anda', 'attention' => 'Perlu perhatian', 'new' => 'Belum ada bimbingan'];
    $rosterCounts = collect($rosterFilters)->map(fn ($label, $key) => $roster->filter(fn ($row) => in_array($key, $row['filters'], true))->count());
    $pill = 'inline-flex items-center gap-1.5 rounded-full border border-border px-3 py-1 text-xs font-semibold text-text-secondary transition-colors hover:bg-bg-hover aria-pressed:border-brand/50 aria-pressed:bg-brand/10 aria-pressed:text-text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand';
    $link = 'text-sm font-semibold text-brand hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand';
    $subtitle = $onboarding
        ? 'Belum ada mahasiswa bimbingan.'
        : $roster->count().' mahasiswa aktif · '.$agendaCount.' agenda dalam 30 hari';
@endphp
<div class="mx-auto max-w-[1600px] space-y-4 lg:space-y-5">
    <x-page-header :title="'Halo, '.$greetName" :description="$subtitle" />

    @if ($onboarding)
        <section class="card min-w-0 p-4 sm:p-6" aria-labelledby="onboarding-heading">
            <p class="text-xs font-semibold uppercase tracking-wider text-brand">Langkah awal dosen</p>
            <h2 id="onboarding-heading" class="mt-1 font-heading text-xl font-bold text-text-primary">Siap menerima mahasiswa bimbingan</h2>
            <p class="mt-1 text-sm text-text-secondary">Tiga langkah dari Petunjuk C1–C3. Setelah ada permintaan bimbingan, dashboard menampilkan kotak masuk dan daftar mahasiswa.</p>
            @php
                $nowIndex = collect($onboarding)->search(fn ($step) => ! $step['done']);
            @endphp
            <ol class="mt-4 divide-y divide-border">
                @foreach ($onboarding as $i => $step)
                    @php
                        $state = $step['done'] ? 'done' : ($i === $nowIndex ? 'now' : 'todo');
                    @endphp
                    <li class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-2 py-3 sm:flex-nowrap" data-onboarding-step="{{ $step['topic'] }}" data-state="{{ $state }}">
                        <span @class([
                            'flex h-8 w-8 shrink-0 items-center justify-center rounded-full border-2 text-xs font-bold',
                            'border-status-success bg-status-success/10 text-status-success' => $state === 'done',
                            'border-brand bg-brand/10 text-brand' => $state === 'now',
                            'border-border text-text-secondary' => $state === 'todo',
                        ])>
                            @if ($state === 'done')
                                <span class="material-symbols-outlined icon-sm" aria-hidden="true">check</span><span class="sr-only">Selesai:</span>
                            @else
                                {{ $i + 1 }}
                            @endif
                        </span>
                        <div class="min-w-0 flex-1 basis-[calc(100%-3rem)] sm:basis-0">
                            <p class="text-sm font-semibold text-text-primary">{{ $step['label'] }}</p>
                            <p class="text-xs text-text-secondary">{{ $step['detail'] }} · <a href="{{ route('petunjuk.show', $step['topic']) }}" class="font-semibold text-brand hover:underline">Petunjuk {{ strtoupper($step['topic']) }}</a></p>
                        </div>
                        <a href="{{ $step['url'] }}" @class([
                            'ml-11 shrink-0 sm:ml-0 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand',
                            'btn-primary inline-flex items-center px-4 py-2 text-sm font-semibold' => $state === 'now',
                            'text-sm font-semibold text-brand hover:underline' => $state !== 'now',
                        ])>{{ $step['action'] }}</a>
                    </li>
                @endforeach
            </ol>
        </section>
    @else
        <div class="grid min-w-0 items-start gap-4 xl:grid-cols-[minmax(0,1.65fr)_minmax(0,1fr)]">
            {{-- Kotak masuk: semua yang menunggu keputusan dosen. --}}
            <section class="card min-w-0 p-4 sm:p-5" aria-labelledby="inbox-heading" data-inbox-total="{{ $inboxTotal }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-semibold uppercase tracking-wider text-brand">Kotak masuk</p>
                        <h2 id="inbox-heading" class="font-heading text-lg font-bold text-text-primary">{{ $inboxTotal > 0 ? $inboxTotal.' hal menunggu keputusan Anda' : 'Tidak ada yang menunggu keputusan Anda' }}</h2>
                    </div>
                    @if ($inboxCounts['review'] > 0)
                        <a href="{{ route('quick-review.index') }}" class="btn-primary inline-flex w-full items-center justify-center gap-2 px-4 py-2 text-sm font-semibold sm:w-auto focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
                            <span class="material-symbols-outlined icon-sm" aria-hidden="true">bolt</span> Mulai Quick Review
                        </a>
                    @endif
                </div>

                @if ($inboxTotal > 0)
                    <div class="mt-3 flex flex-wrap gap-1.5" role="group" aria-label="Saring kotak masuk" data-filter-group="inbox">
                        <button type="button" class="{{ $pill }}" aria-controls="inbox-list" aria-pressed="true" data-filter="all">Semua <span class="tabular-nums">{{ $inboxTotal }}</span></button>
                        @foreach ($kinds as $kind => $meta)
                            @if ($inboxCounts[$kind] > 0)
                                <button type="button" class="{{ $pill }}" aria-controls="inbox-list" aria-pressed="false" data-filter="{{ $kind }}">{{ $meta['label'] }} <span class="tabular-nums">{{ $inboxCounts[$kind] }}</span></button>
                            @endif
                        @endforeach
                    </div>
                    <ul id="inbox-list" class="mt-2 divide-y divide-border" data-filter-list="inbox">
                        @foreach ($inbox as $item)
                            <li class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-2 py-3 sm:flex-nowrap" data-filters="all {{ $item['kind'] }}" data-inbox-kind="{{ $item['kind'] }}">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-control {{ $kinds[$item['kind']]['tone'] }}">
                                    <span class="material-symbols-outlined icon-sm" aria-hidden="true">{{ $kinds[$item['kind']]['icon'] }}</span>
                                </span>
                                <div class="min-w-0 flex-1 basis-[calc(100%-3rem)] sm:basis-0">
                                    <p class="text-sm font-semibold text-text-primary sm:truncate">{{ $item['title'] }}</p>
                                    <p class="text-xs text-text-secondary">{{ $item['detail'] }}</p>
                                </div>
                                <div class="ml-12 flex shrink-0 items-center gap-3 sm:ml-0">
                                    @if ($item['when'] !== '')
                                        <span @class(['text-xs', 'font-semibold text-status-danger' => $item['urgent'], 'text-text-secondary' => ! $item['urgent']])>{{ $item['when'] }}</span>
                                    @endif
                                    <a href="{{ $item['url'] }}" class="btn-ghost inline-flex items-center px-3 py-1.5 text-xs font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand" aria-label="{{ $item['action'] }}: {{ $item['title'] }}">{{ $item['action'] }}</a>
                                </div>
                            </li>
                            @php
                                $next = $inbox[$loop->index + 1] ?? null;
                            @endphp
                            @if (($next['kind'] ?? null) !== $item['kind'] && isset($inboxHidden[$item['kind']]))
                                <li class="py-3 pl-12" data-filters="all {{ $item['kind'] }}">
                                    <a href="{{ route('materials-review.index') }}" class="{{ $link }}">+{{ $inboxHidden[$item['kind']] }} {{ $hiddenLabel[$item['kind']] }} lainnya di Antrean Review →</a>
                                </li>
                            @endif
                        @endforeach
                    </ul>
                @else
                    <p class="mt-3 flex items-center gap-2 rounded-control bg-bg-panel p-3 text-sm text-text-secondary">
                        <span class="material-symbols-outlined icon-sm text-status-success" aria-hidden="true">task_alt</span>
                        Review, persetujuan, bahan seminar, nilai sidang, finalisasi, dan hasil sidang sudah beres.
                    </p>
                @endif
            </section>

            <section class="card min-w-0 p-4 sm:p-5" aria-labelledby="agenda-heading">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 id="agenda-heading" class="font-heading font-semibold text-text-primary">Agenda 30 hari</h2>
                    <a href="{{ route('dosen.seminar-jadwal') }}" class="{{ $link }}">Semua agenda →</a>
                </div>
                @forelse ($agenda as $event)
                    @php
                        $date = $event->tanggal->copy()->locale('id');
                        $daysLeft = (int) now()->startOfDay()->diffInDays($event->tanggal->copy()->startOfDay(), false);
                    @endphp
                    <a href="{{ route('seminar-submission.show', $event) }}" class="flex min-w-0 items-center gap-3 border-t border-border py-2.5 first-of-type:border-0 first-of-type:pt-0 hover:text-brand focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">
                        <span class="flex h-11 w-11 shrink-0 flex-col items-center justify-center rounded-control bg-brand/10 text-brand" aria-hidden="true"><span class="text-base font-bold leading-5">{{ $date->format('d') }}</span><span class="text-[10px]">{{ $date->translatedFormat('M') }}</span></span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-semibold text-text-primary">{{ $event->jenisLabel() }}</span>
                            <span class="block truncate text-xs text-text-secondary">{{ $event->mahasiswaTa?->mahasiswa?->name ?? 'Mahasiswa' }}</span>
                            <span class="block truncate text-xs text-text-secondary">{{ $date->translatedFormat('D, j M') }}{{ $event->waktu ? ' · '.$event->waktu->format('H.i') : '' }}@if ($event->lokasi) · {{ $event->lokasi }}@endif</span>
                        </span>
                        <span @class(['badge shrink-0', 'badge-info' => $daysLeft <= 7, 'badge-neutral' => $daysLeft > 7])>{{ $daysLeft <= 0 ? 'Hari ini' : ($daysLeft === 1 ? 'Besok' : $daysLeft.' hari lagi') }}</span>
                    </a>
                @empty
                    <p class="text-sm text-text-secondary">Tidak ada seminar atau sidang dalam 30 hari ke depan.</p>
                @endforelse
                <a href="{{ route('dosen-sidang.index') }}" class="mt-3 inline-flex items-center gap-1 {{ $link }}">
                    <span class="material-symbols-outlined icon-sm" aria-hidden="true">verified</span> Catat hasil sidang
                </a>
            </section>
        </div>

        {{-- Mahasiswa aktif: kondisi tiap mahasiswa + apa yang menunggu Anda. --}}
        <section class="card min-w-0 p-4 sm:p-5" aria-labelledby="roster-heading">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="roster-heading" class="font-heading font-semibold text-text-primary">Mahasiswa aktif <span class="text-sm font-normal text-text-secondary">· {{ $roster->count() }}</span></h2>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                    <a href="{{ route('approval.index') }}" class="{{ $link }}">Tambah mahasiswa</a>
                    <a href="{{ route('dosen.mahasiswa-saya') }}" class="{{ $link }}">Kelola di Mahasiswa Saya →</a>
                </div>
            </div>

            @if ($roster->isEmpty())
                <p class="mt-3 rounded-control bg-bg-panel p-3 text-sm text-text-secondary">Belum ada mahasiswa aktif. Permintaan bimbingan baru akan muncul di kotak masuk.</p>
            @else
                <div class="mt-3 flex flex-wrap gap-1.5" role="group" aria-label="Saring mahasiswa" data-filter-group="roster">
                    @foreach ($rosterFilters as $key => $label)
                        @if ($key === 'all' || $rosterCounts[$key] > 0)
                            <button type="button" class="{{ $pill }}" aria-controls="roster-list" aria-pressed="{{ $key === 'all' ? 'true' : 'false' }}" data-filter="{{ $key }}">{{ $label }} <span class="tabular-nums">{{ $rosterCounts[$key] }}</span></button>
                        @endif
                    @endforeach
                </div>

                <div id="roster-list" class="mt-2" data-filter-list="roster">
                    <table class="hidden w-full text-sm md:table">
                        <caption class="sr-only">Mahasiswa aktif yang Anda bimbing atau uji</caption>
                        <thead>
                            <tr class="border-b border-border text-left text-xs uppercase tracking-wide text-text-secondary">
                                <th scope="col" class="py-2 pr-3 font-semibold">Mahasiswa</th>
                                <th scope="col" class="px-3 py-2 font-semibold">Program · fase</th>
                                <th scope="col" class="px-3 py-2 font-semibold">Sesi</th>
                                <th scope="col" class="px-3 py-2 font-semibold">Bimbingan terakhir</th>
                                <th scope="col" class="px-3 py-2 font-semibold">Menunggu Anda</th>
                                <th scope="col" class="py-2 pl-3 font-semibold">Peran Anda</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @foreach ($roster as $row)
                                <tr class="hover:bg-bg-hover/50" data-filters="{{ implode(' ', $row['filters']) }}" data-roster-row="{{ $row['ta']->id }}">
                                    <th scope="row" class="py-3 pr-3 text-left font-normal">
                                        <div class="flex min-w-0 items-center gap-2.5">
                                            <span class="avatar h-9 w-9 text-xs" aria-hidden="true">{{ $row['initials'] }}</span>
                                            <div class="min-w-0">
                                                <a href="{{ $row['url'] }}" class="block truncate font-semibold text-text-primary hover:text-brand focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">{{ $row['name'] }}</a>
                                                <span class="block truncate font-mono text-xs text-text-secondary">{{ $row['nim'] }}</span>
                                            </div>
                                        </div>
                                    </th>
                                    <td class="px-3 py-3">
                                        <span class="block text-text-primary">{{ $row['program'] }} · {{ $row['fase'] }}</span>
                                        @if ($row['fase_index'] !== null)
                                            <span class="mt-1.5 flex w-28 gap-0.5" role="img" aria-label="Fase {{ $row['fase_index'] + 1 }} dari {{ $row['fase_total'] }}">
                                                @for ($i = 0; $i < $row['fase_total']; $i++)
                                                    <span @class(['h-1.5 flex-1 rounded-full', 'bg-status-success' => $i < $row['fase_index'], 'bg-brand' => $i === $row['fase_index'], 'bg-bg-hover' => $i > $row['fase_index']])></span>
                                                @endfor
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 font-mono tabular-nums text-text-primary">{{ $row['approved'] }}/{{ $row['target'] }}</td>
                                    <td class="px-3 py-3">
                                        <span class="block text-xs text-text-secondary">{{ $row['ritme']['detail'] }}</span>
                                        <span class="badge {{ $ritmeBadge[$row['ritme']['key']] }} mt-1">{{ $row['ritme']['label'] }}</span>
                                    </td>
                                    <td class="px-3 py-3">
                                        @forelse ($row['waiting'] as $kind => $n)
                                            <span class="mb-1 mr-1 inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $kinds[$kind]['tone'] }}">{{ $kinds[$kind]['label'] }}{{ $n > 1 ? ' '.$n : '' }}</span>
                                        @empty
                                            <span class="text-text-secondary"><span aria-hidden="true">—</span><span class="sr-only">Tidak ada</span></span>
                                        @endforelse
                                    </td>
                                    <td class="py-3 pl-3 text-text-secondary">{{ $row['role'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                    <ul class="divide-y divide-border md:hidden">
                        @foreach ($roster as $row)
                            <li class="flex min-w-0 items-start gap-3 py-3" data-filters="{{ implode(' ', $row['filters']) }}">
                                <span class="avatar h-9 w-9 text-xs" aria-hidden="true">{{ $row['initials'] }}</span>
                                <div class="min-w-0 flex-1">
                                    <a href="{{ $row['url'] }}" class="block truncate text-sm font-semibold text-text-primary hover:text-brand focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">{{ $row['name'] }}</a>
                                    <p class="text-xs text-text-secondary">{{ $row['program'] }} · {{ $row['fase'] }} · {{ $row['approved'] }}/{{ $row['target'] }} sesi · {{ $row['role'] }}</p>
                                    <p class="text-xs text-text-secondary">{{ $row['ritme']['detail'] }}</p>
                                    <div class="mt-1.5 flex flex-wrap gap-1">
                                        <span class="badge {{ $ritmeBadge[$row['ritme']['key']] }}">{{ $row['ritme']['label'] }}</span>
                                        @foreach ($row['waiting'] as $kind => $n)
                                            <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $kinds[$kind]['tone'] }}">{{ $kinds[$kind]['label'] }}{{ $n > 1 ? ' '.$n : '' }}</span>
                                        @endforeach
                                    </div>
                                </div>
                                <span class="material-symbols-outlined icon-sm shrink-0 text-text-secondary" aria-hidden="true">chevron_right</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>
    @endif
</div>
@endsection

@section('scripts')
<script>
    // Filter kotak masuk & tabel mahasiswa (tanpa JS semua baris tetap tampil).
    document.querySelectorAll('[data-filter-group]').forEach(function (group) {
        var items = document.querySelectorAll('[data-filter-list="' + group.dataset.filterGroup + '"] [data-filters]');
        group.addEventListener('click', function (event) {
            var button = event.target.closest('button[data-filter]');
            if (!button) return;
            group.querySelectorAll('button[data-filter]').forEach(function (b) {
                b.setAttribute('aria-pressed', b === button ? 'true' : 'false');
            });
            items.forEach(function (el) {
                el.classList.toggle('hidden', el.dataset.filters.split(' ').indexOf(button.dataset.filter) === -1);
            });
        });
    });
</script>
@endsection
