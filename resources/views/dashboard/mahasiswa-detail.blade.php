@extends('layouts.app')
@section('title', 'Detail '.($ta->isKp() ? 'Kerja Praktik' : 'Tugas Akhir'))

@section('content')
@php
    $isKp = $ta->isKp();
    $label = $ta->isKp() ? 'Kerja Praktik' : 'Tugas Akhir';
    $sub = $isKp ? ($ta->tempat_kp ?: 'Tempat KP belum diisi') : ($ta->judul_ta ?: 'Judul TA belum diisi');
    $program = $isKp ? 'KP' : 'TA';
    $statRows = [
        [$stats['streak'].' minggu', 'Konsisten berturut-turut'],
        [$stats['ratioRevisi'].'%', 'Rasio revisi'],
        [$stats['avgWait'] === null ? 'Belum ada data' : $stats['avgWait'].' hari', 'Rata-rata tunggu review'],
        [$stats['avgResponse'] === null ? 'Belum ada data' : $stats['avgResponse'].' hari', 'Rata-rata respons revisi'],
        [$stats['submitted']->count(), 'Dikirim'],
        [$stats['revisi'], 'Revisi'],
    ];
    $team = [
        ['Pembimbing 1', $ta->pembimbing1, true],
        ['Pembimbing 2', $ta->pembimbing2, true],
    ];
    if ($isKp) {
        $team[] = ['Pembimbing lapangan', $ta->pembimbing_lapangan ? (object) ['name' => $ta->pembimbing_lapangan, 'id' => null] : null, false];
    } else {
        $team[] = ['Penguji 1', $ta->penguji1, false];
        $team[] = ['Penguji 2', $ta->penguji2, false];
    }
@endphp
<div class="min-w-0 space-y-4">
    <a href="{{ route('dashboard') }}" class="inline-flex h-11 items-center gap-2 text-[13px] font-semibold leading-[18px] text-brand hover:underline">
        <x-icon name="arrow-left" class="icon-sm" />
        Kembali ke dashboard
    </a>

    <div class="{{ $isKp ? 'pgm-kp' : '' }} min-w-0 rounded-card border border-border bg-bg-surface">
        <div class="flex min-w-0 items-start gap-3 p-5 pb-4">
            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-control bg-brand-light" aria-hidden="true">
                <x-icon :name="$isKp ? 'building' : 'graduation-cap'" class="icon-md text-brand" />
            </span>
            <div class="min-w-0 flex-1">
                <h1 class="text-[28px] font-semibold leading-[38px] text-text-primary">{{ $label }}</h1>
                <p class="mt-1 break-words text-sm leading-5 text-text-secondary">{{ $sub }}</p>
            </div>
        </div>

        <div class="grid min-w-0 gap-8 border-t border-border p-5 lg:grid-cols-2 lg:gap-10">
            {{-- Kolom kiri --}}
            <div class="min-w-0 space-y-6">
                <section aria-labelledby="d-ritme">
                    <h2 id="d-ritme" class="text-sm font-medium text-text-primary">Ritme bimbingan</h2>
                    <p class="mt-2 text-sm font-medium text-text-primary">{{ $ritmeLabel }}</p>
                    <p class="text-xs leading-[17px] text-text-secondary">{{ $regularityTooltip }}</p>
                </section>

                <section aria-labelledby="d-tim">
                    <h2 id="d-tim" class="text-sm font-medium text-text-primary">Tim pembimbing</h2>
                    <ul class="mt-2 divide-y divide-border">
                        @foreach ($team as [$role, $person, $canChatRow])
                            <li class="flex min-h-[52px] items-center gap-3 py-1.5">
                                <div class="min-w-0 flex-1">
                                    @if ($person)
                                        @if ($person->id)
                                            <a href="{{ route('profile.show', $person->id) }}" class="block break-words text-sm font-medium leading-5 text-text-primary hover:underline">{{ $person->name }}</a>
                                        @else
                                            <span class="block break-words text-sm font-medium leading-5 text-text-primary">{{ $person->name }}</span>
                                        @endif
                                    @else
                                        <span class="block text-sm font-medium leading-5 text-text-secondary">Belum ditentukan</span>
                                    @endif
                                    <span class="block text-xs leading-[17px] text-text-secondary">{{ $role }}</span>
                                </div>
                                @if ($canChatRow && $person?->id && $canChat)
                                    <a href="{{ route('chat.start', ['user' => $person->id, 'ta' => $ta->id]) }}" class="inline-flex h-11 items-center rounded-control px-2 text-[13px] font-semibold leading-[18px] text-brand hover:bg-bg-hover">Chat</a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>

                @if ($isKp)
                    <section aria-labelledby="d-harian">
                        <h2 id="d-harian" class="text-sm font-medium text-text-primary">Catatan harian</h2>
                        @forelse ($logbookHarian as $lh)
                            <div class="mt-2">
                                <p class="break-words text-sm font-medium leading-5 text-text-primary">{{ \Illuminate\Support\Str::limit($lh->kegiatan, 90) }}</p>
                                <p class="text-xs leading-[17px] text-text-secondary">{{ $lh->tanggal->translatedFormat('d M Y') }}</p>
                            </div>
                        @empty
                            <p class="mt-2 text-sm text-text-secondary">Belum ada catatan harian.</p>
                        @endforelse
                    </section>
                @else
                    <section aria-labelledby="d-hasil">
                        <h2 id="d-hasil" class="text-sm font-medium text-text-primary">Hasil sidang</h2>
                        @forelse ($sidangs as $sidang)
                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                <span class="text-sm text-text-primary">{{ $sidang->jenisLabel() }} · {{ $sidang->tanggal?->translatedFormat('d M Y') }}</span>
                                <span class="badge {{ $sidang->hasil === 'lulus' ? 'badge-success' : ($sidang->hasil === 'lulus_revisi' ? 'badge-pending' : ($sidang->hasil === 'mengulang' ? 'badge-danger' : 'badge-neutral')) }}">{{ $sidang->hasil ? $sidang->hasilLabel() : 'Belum ada hasil' }}</span>
                            </div>
                        @empty
                            <p class="mt-2 text-sm text-text-secondary">Belum ada hasil sidang.</p>
                        @endforelse
                    </section>

                    <section aria-labelledby="d-periode">
                        <h2 id="d-periode" class="text-sm font-medium text-text-primary">Periode</h2>
                        <dl class="mt-2 flex flex-wrap gap-x-3 text-sm">
                            <dt class="text-text-secondary">Periode</dt>
                            <dd class="text-text-primary">{{ $ta->periode_mulai ? 'Mulai '.$ta->periode_mulai->translatedFormat('d M Y') : 'Belum ditentukan' }}</dd>
                        </dl>
                    </section>
                @endif
            </div>

            {{-- Kolom kanan --}}
            <div class="min-w-0 space-y-6">
                @if ($isKp)
                    <section aria-labelledby="d-seminar">
                        <h2 id="d-seminar" class="text-sm font-medium text-text-primary">Hasil seminar KP</h2>
                        <p class="mt-2 text-sm text-text-secondary">{{ $sidangs->isNotEmpty() ? $sidangs->first()->hasilLabel() : 'Belum ada hasil seminar.' }}</p>
                    </section>

                    <section aria-labelledby="d-periode2">
                        <h2 id="d-periode2" class="text-sm font-medium text-text-primary">Periode dan anggota</h2>
                        <dl class="mt-2 space-y-2 text-sm">
                            <div class="flex flex-wrap gap-x-3">
                                <dt class="text-text-secondary">Periode</dt>
                                <dd class="text-text-primary">{{ $ta->periode_mulai ? $ta->periode_mulai->translatedFormat('d M Y').' sampai '.($ta->periode_selesai?->translatedFormat('d M Y') ?? 'sekarang') : 'Belum ditentukan' }}</dd>
                            </div>
                            <div class="flex flex-wrap gap-x-3">
                                <dt class="text-text-secondary">Anggota</dt>
                                <dd class="break-words text-text-primary">{{ $ta->allMembers()->pluck('name')->join(', ') ?: 'Belum ada anggota' }}</dd>
                            </div>
                        </dl>
                    </section>
                @else
                    <section aria-labelledby="d-capaian">
                        <h2 id="d-capaian" class="text-sm font-medium text-text-primary">Pencapaian: {{ $unlockedCodes->count() }} dari {{ $achievementDefs->count() }}</h2>
                        <ul class="mt-2 space-y-3">
                            @foreach ($achievementDefs as $code => [$emoji, $name, $desc])
                                @php $got = $unlockedCodes->contains((string) $code); @endphp
                                <li class="flex items-start gap-2.5">
                                    <x-icon name="award" class="icon-lg mt-0.5 shrink-0 {{ $got ? 'text-brand' : 'text-text-secondary' }}" />
                                    <span class="min-w-0">
                                        <span class="block text-sm font-medium leading-5 text-text-primary">{{ $name }}</span>
                                        <span class="block text-xs leading-[17px] text-text-secondary">{{ $got ? 'Terbuka' : 'Terkunci' }}. {{ $desc }}</span>
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                <section aria-labelledby="d-stat">
                    <h2 id="d-stat" class="text-sm font-medium text-text-primary">Statistik ringkas</h2>
                    <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-3">
                        @foreach ($statRows as [$value, $caption])
                            <div class="min-w-0">
                                <dd class="text-sm font-medium leading-5 text-text-primary">{{ $value }}</dd>
                                <dt class="text-xs leading-[17px] text-text-secondary">{{ $caption }}</dt>
                            </div>
                        @endforeach
                    </dl>
                </section>

                <section aria-labelledby="d-tautan">
                    <h2 id="d-tautan" class="text-sm font-medium text-text-primary">Rekap dan tautan</h2>
                    <div class="mt-2 flex flex-wrap items-center gap-x-5">
                        @if ($ta->pembimbing1 || $ta->pembimbing2)
                            <a href="{{ route('logbook.export.pdf', $ta) }}" class="inline-flex h-11 items-center text-[13px] font-semibold leading-[18px] text-brand hover:underline">Rekap PDF</a>
                            <a href="{{ route('logbook.export.excel', $ta) }}" class="inline-flex h-11 items-center text-[13px] font-semibold leading-[18px] text-brand hover:underline">Excel</a>
                        @endif
                        @if ($isKp)
                            <a href="{{ route('logbook-harian.index', $ta) }}" class="inline-flex h-11 items-center text-[13px] font-semibold leading-[18px] text-brand hover:underline">Logbook Harian</a>
                            <a href="{{ route('profil-perusahaan.index', $ta) }}" class="inline-flex h-11 items-center text-[13px] font-semibold leading-[18px] text-brand hover:underline">Profil Perusahaan</a>
                        @endif
                    </div>
                </section>
            </div>
        </div>
    </div>
</div>
@endsection
