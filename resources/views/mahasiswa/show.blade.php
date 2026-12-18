@extends("layouts.app") @section("title", "Detail " . ($mahasiswaTa->mahasiswa?->name ?? "Mahasiswa")) @section("content")
@php
    $user = auth()->user();
    $isDosen = $user->isDosen();
@endphp

<div class="space-y-4">
    <x-page-header subtitle="Detail Mahasiswa" :title="$mahasiswaTa->mahasiswa?->name ?? 'Mahasiswa'">
        <x-slot:actions>
            <a href="{{ url()->previous() }}" class="px-3 py-2 rounded-xl bg-brand hover:bg-brand-hover text-[#0b1420] text-sm">← Kembali</a>
        </x-slot:actions>
    </x-page-header>
    {{-- Kartu profil mahasiswa --}} <div
        class="bg-bg-surface rounded-xl border border-border p-6 flex flex-wrap items-center gap-4">
        <div
            class="h-16 w-16 rounded-full overflow-hidden bg-brand text-[#0b1420] flex items-center justify-center text-xl font-bold flex-shrink-0">
            @if ($mahasiswaTa->mahasiswa?->photoUrl())
                <img src="{{ $mahasiswaTa->mahasiswa->photoUrl() }}" class="h-full w-full object-cover" alt="Foto">
            @else
                {{ $mahasiswaTa->mahasiswa?->initials() }}
            @endif
        </div>
        <div class="flex-1">
            <h2 class="font-semibold text-lg">{{ $mahasiswaTa->mahasiswa?->name }}</h2>
            <p class="text-sm text-text-secondary">{{ $mahasiswaTa->mahasiswa?->email }} ·
                <span class="font-mono">{{ $mahasiswaTa->mahasiswa?->nim }}</span></p>
            <p class="text-sm text-text-primary mt-1">{{ $mahasiswaTa->isKp() ? ($mahasiswaTa->tempat_kp ?: 'Tempat KP') : $mahasiswaTa->judul_ta }}</p>
            @if ($mahasiswaTa->isKp() && $mahasiswaTa->members->isNotEmpty())
                <div class="mt-2">
                    <span class="text-xs text-text-secondary">Anggota Kelompok:</span>
                    <div class="flex flex-wrap gap-1.5 mt-1">
                        @foreach ($mahasiswaTa->allMembers() as $member)
                            <span class="inline-block px-2 py-0.5 rounded-full text-xs bg-bg-panel border border-border">{{ $member->name }}</span>
                        @endforeach
                    </div>
                </div>
            @endif
            @if ($mahasiswaTa->isKp() && $isDosen && $mahasiswaTa->isPembimbing($user))
                <form method="POST" action="{{ route('mahasiswa-kp.gabung', $mahasiswaTa) }}" class="mt-2 flex flex-wrap items-center gap-2">
                    @csrf
                    <select name="user_id" required
                        class="rounded-xl border border-border bg-bg-surface px-2 py-1 text-xs">
                        <option value="">+ Gabung mahasiswa (dari KP terpisah)...</option>
                        @foreach ($eligibleMembers as $cand)
                            <option value="{{ $cand->id }}">{{ $cand->name }} ({{ $cand->nim }})</option>
                        @endforeach
                    </select>
                    <button class="px-2 py-1 rounded-xl bg-bg-hover text-xs font-medium hover:bg-border">Tambah</button>
                </form>
            @endif
        </div>
        <div class="text-center">
            <div class="text-2xl font-bold text-brand">{{ $approved }}/{{ $target }}</div>
            <div class="text-xs text-text-secondary">sesi disetujui</div>
        </div>
        <div class="flex flex-wrap gap-2"> <a
                href="{{ route("chat.start", ["user" => $mahasiswaTa->user_id, "ta" => $mahasiswaTa->id]) }}"
                class="px-3 py-2 rounded-xl bg-brand hover:bg-brand-hover text-[#0b1420] text-sm"><span class="material-symbols-outlined icon-sm align-text-bottom">chat</span> Chat</a> <a
                href="{{ route("workspace.index", $mahasiswaTa) }}"
                class="px-3 py-2 rounded-xl bg-bg-hover hover:bg-bg-hover text-sm"><span class="material-symbols-outlined icon-sm align-text-bottom text-accent-teal">folder</span>
                Workspace</a>
            @if ($mahasiswaTa->pembimbing1 || $mahasiswaTa->pembimbing2)
                <a href="{{ route("logbook.export.pdf", $mahasiswaTa) }}"
                    class="px-3 py-2 rounded-xl bg-bg-hover hover:bg-bg-hover text-sm">Rekap
                    PDF</a>
            @endif
            @if ($mahasiswaTa->isKp())
                <a href="{{ route("logbook-harian.index", $mahasiswaTa) }}"
                    class="px-3 py-2 rounded-xl bg-bg-hover hover:bg-bg-hover text-sm">Logbook Harian</a>
                <a href="{{ route("profil-perusahaan.index", $mahasiswaTa) }}"
                    class="px-3 py-2 rounded-xl bg-bg-hover hover:bg-bg-hover text-sm">Profil Perusahaan</a>
            @endif
        </div>
    </div> {{-- Kontak mahasiswa (hanya untuk dosen) --}} @php $mhs = $mahasiswaTa->mahasiswa; @endphp
    @if ($isDosen && $mhs && ($mhs->whatsapp || $mhs->telegram || $mhs->linkedin))
        <div class="bg-bg-surface rounded-xl border border-border p-5">
            <h2 class="font-semibold mb-3"><span class="material-symbols-outlined icon-sm align-text-bottom">contact_phone</span> Kontak Mahasiswa</h2>
            <div class="grid sm:grid-cols-3 gap-3 text-sm">
                @if ($mhs->whatsapp)
                    <a href="{{ $mhs->whatsappUrl() }}" target="_blank" rel="noopener"
                        class="px-3 py-2.5 rounded-xl bg-bg-panel hover:bg-bg-hover flex items-start gap-2 min-w-0">
                        <span class="material-symbols-outlined icon-sm flex-shrink-0 mt-0.5 text-accent-teal">chat</span>
                        <span class="min-w-0">
                            <span class="block text-xs text-text-secondary">WhatsApp</span>
                            <span class="block font-medium text-text-primary break-words">{{ $mhs->whatsapp }}</span>
                        </span>
                    </a>
                @endif
                @if ($mhs->telegram)
                    <div class="px-3 py-2.5 rounded-xl bg-bg-panel flex items-start gap-2 min-w-0">
                        <span class="material-symbols-outlined icon-sm flex-shrink-0 mt-0.5 text-accent-teal">send</span>
                        <span class="min-w-0">
                            <span class="block text-xs text-text-secondary">Telegram</span>
                            <span class="block font-medium text-text-primary break-words">{{ $mhs->telegram }}</span>
                        </span>
                    </div>
                @endif
                @if ($mhs->linkedin)
                    <a href="{{ $mhs->linkedin }}" target="_blank" rel="noopener"
                        class="px-3 py-2.5 rounded-xl bg-bg-panel hover:bg-bg-hover flex items-start gap-2 min-w-0">
                        <span class="material-symbols-outlined icon-sm flex-shrink-0 mt-0.5 text-accent-teal">link</span>
                        <span class="min-w-0">
                            <span class="block text-xs text-text-secondary">LinkedIn</span>
                            <span class="block font-medium text-text-primary break-words">{{ \Illuminate\Support\Str::limit($mhs->linkedin, 40) }}</span>
                        </span>
                    </a>
                @endif
            </div>
        </div>
    @endif
    {{-- Info pembimbing + penguji + fase --}} <div
        class="bg-bg-surface rounded-xl border border-border p-5 grid sm:grid-cols-2 gap-4 text-sm">
        <div class="px-3 py-2 rounded-xl bg-bg-panel"> <span class="text-text-secondary">Pembimbing 1:</span> <span
                class="font-medium block">@include("partials.user-link", ["user" => $mahasiswaTa->pembimbing1])</span> </div>
        <div class="px-3 py-2 rounded-xl bg-bg-panel"> <span class="text-text-secondary">Pembimbing 2:</span> <span
                class="font-medium block">@include("partials.user-link", ["user" => $mahasiswaTa->pembimbing2])</span> </div>
        @if ($mahasiswaTa->isKp())
            <div class="px-3 py-2 rounded-xl bg-bg-panel"> <span class="text-text-secondary">Pembimbing Lapangan:</span>
                <span class="font-medium block">{{ $mahasiswaTa->pembimbing_lapangan ?: 'Belum ditentukan' }}</span> </div>
        @else
            <div class="px-3 py-2 rounded-xl bg-bg-panel"> <span class="text-text-secondary">Penguji 1:</span> <span
                    class="font-medium block">@include("partials.user-link", ["user" => $mahasiswaTa->penguji1])</span> </div>
            <div class="px-3 py-2 rounded-xl bg-bg-panel"> <span class="text-text-secondary">Penguji 2:</span> <span
                    class="font-medium block">@include("partials.user-link", ["user" => $mahasiswaTa->penguji2])</span> </div>
            @php $canManagePenguji = auth()->user()->isAdmin() || (auth()->user()->isDosen() && $mahasiswaTa->isPembimbing(auth()->user())); @endphp
            @if ($canManagePenguji)
                <div class="px-3 py-2 rounded-xl bg-bg-panel sm:col-span-2 border border-border/60">
                    <span class="text-text-secondary text-xs font-medium">Ganti Dosen Penguji (oleh pembimbing)</span>
                    <form method="POST" action="{{ route('mahasiswa-ta.penguji', $mahasiswaTa) }}" class="mt-2 grid sm:grid-cols-2 gap-2 items-center" onsubmit="return confirm('Ubah dosen penguji program ini? Perubahan langsung diterapkan.')">
                        @csrf
                        <label class="flex flex-col gap-1 text-xs text-text-secondary">
                            Penguji 1
                            <select name="penguji_1_id" class="rounded-xl border border-border bg-bg-surface px-2 py-1 text-xs text-text-primary">
                                <option value="">— Tidak ada —</option>
                                @foreach ($dosenList as $d)
                                    <option value="{{ $d->id }}" @selected($mahasiswaTa->penguji_1_id === $d->id)>{{ $d->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="flex flex-col gap-1 text-xs text-text-secondary">
                            Penguji 2
                            <select name="penguji_2_id" class="rounded-xl border border-border bg-bg-surface px-2 py-1 text-xs text-text-primary">
                                <option value="">— Tidak ada —</option>
                                @foreach ($dosenList as $d)
                                    <option value="{{ $d->id }}" @selected($mahasiswaTa->penguji_2_id === $d->id)>{{ $d->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <div class="sm:col-span-2">
                            <button class="px-3 py-1.5 rounded-xl bg-brand text-[#0b1420] text-xs font-medium hover:opacity-90">Simpan Penguji</button>
                        </div>
                    </form>
                </div>
            @endif
        @endif
        <div class="px-3 py-2 rounded-xl bg-bg-panel sm:col-span-2"> <span class="text-text-secondary">Fase:</span>
            <span class="font-medium block">{{ $mahasiswaTa->faseLabel() }}</span>
            @if ($isDosen && ($mahasiswaTa->isPembimbing($user) || $mahasiswaTa->isPenguji($user)))
                <form method="POST" action="{{ route($mahasiswaTa->isKp() ? "mahasiswa-kp.fase" : "mahasiswa-ta.fase", $mahasiswaTa) }}" class="mt-2 space-y-2" data-fase-form onsubmit="return confirm('Ubah fase {{ $mahasiswaTa->jenisLabel() }} mahasiswa ini? Pastikan perubahan sudah benar.')">
                    @csrf
                    <div class="flex flex-wrap items-center gap-1">
                        <label class="sr-only" for="fase-select">Fase {{ $mahasiswaTa->jenisLabel() }} {{ $mahasiswaTa->mahasiswa?->name }}</label>
                        <select id="fase-select" name="fase" data-final-fase="{{ $mahasiswaTa->finalFaseKey() }}"
                            class="rounded-xl border border-border bg-bg-surface px-2 py-1 text-xs">
                            @foreach ($faseKeys as $key)
                                <option value="{{ $key }}" @selected(old('fase', $mahasiswaTa->fase) === $key)>{{ $faseLabels[$key] ?? $key }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="px-2 py-1 rounded-xl bg-brand text-[#0b1420] text-xs">Update</button>
                    </div>
                    @error('fase')
                        <p class="text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                    <div data-fase-catatan class="rounded-xl border border-border bg-bg-surface p-2">
                        <label for="fase-catatan" class="block text-xs font-medium text-text-primary">Alasan menetapkan selesai</label>
                        <textarea id="fase-catatan" name="catatan" rows="2"
                            class="mt-1 w-full rounded-xl border border-border bg-bg-surface px-2 py-1 text-xs text-text-primary"
                            placeholder="Wajib bila berkas finalisasi belum semuanya disetujui">{{ old('catatan') }}</textarea>
                        <p class="mt-1 text-xs text-text-secondary">Wajib diisi bila berkas finalisasi belum semuanya disetujui. Opsional untuk fase lain.</p>
                        @error('catatan')
                            <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                        @enderror
                    </div>
                </form>
            @endif
        </div>
    </div>

    {{-- Panel status penyelesaian: penetapan/pembatalan Selesai oleh pembimbing atau penguji. --}}
    @if ($canSetSelesai || $mahasiswaTa->isFinalFase())
        @php
            $stateCounts = $mahasiswaTa->finalization?->stateCounts() ?? [];
            $approvedItems = (int) ($stateCounts['approved'] ?? 0);
            $totalItems = $mahasiswaTa->finalization ? count($mahasiswaTa->finalization->items()) : 0;
            $sisaBerkasFinalisasi = $mahasiswaTa->isFinalFase()
                ? ((int) ($stateCounts['submitted'] ?? 0) + (int) ($stateCounts['rejected'] ?? 0))
                : 0;
            $isPembimbingProgram = $isDosen && $mahasiswaTa->isPembimbing($user);
            $isPengujiProgram = $isDosen && $mahasiswaTa->isPenguji($user);
        @endphp
        <section class="rounded-card border border-border bg-bg-surface p-5" data-completion-panel aria-labelledby="completion-heading">
            <h2 id="completion-heading" class="font-heading text-base font-semibold text-text-primary">Status penyelesaian</h2>
            @if (! $mahasiswaTa->isFinalFase())
                <p class="mt-1 text-sm text-text-secondary">Tahap penyelesaian dimulai setelah mahasiswa mengirim bahan sidang. Pembimbing atau penguji boleh menetapkan status Selesai, meski berkas finalisasi belum semuanya disetujui.</p>
                <div class="mt-3 rounded-control bg-bg-panel px-3 py-2.5 text-sm text-text-primary">
                    @if ($mahasiswaTa->finalization)
                        <p><strong class="font-semibold">{{ $approvedItems }} dari {{ $totalItems }} berkas disetujui</strong></p>
                        @if ($isPembimbingProgram || $isPengujiProgram)
                            <a href="{{ route('finalization.review') }}{{ $isPembimbingProgram ? '#finalisasi-'.$mahasiswaTa->finalization->id : '' }}"
                                class="mt-1 inline-flex text-sm font-semibold text-brand hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">Lihat berkas finalisasi →</a>
                        @endif
                    @else
                        <p class="text-text-secondary">Belum ada berkas</p>
                    @endif
                </div>
                @if ($canSetSelesai)
                    <form method="POST" action="{{ route('mahasiswa-ta.selesai', $mahasiswaTa) }}" class="mt-3 space-y-2">
                        @csrf
                        <label for="selesai-catatan" class="block text-sm font-medium text-text-primary">Alasan menetapkan selesai <span class="font-normal text-text-secondary">(wajib bila berkas belum semuanya disetujui)</span></label>
                        <textarea id="selesai-catatan" name="catatan" rows="2"
                            class="w-full rounded-control border border-border bg-bg-surface px-3 py-2 text-sm text-text-primary focus:outline-none focus:ring-2 focus:ring-brand/40"
                            aria-describedby="selesai-catatan-hint">{{ old('catatan') }}</textarea>
                        <p id="selesai-catatan-hint" class="text-xs text-text-secondary">Wajib diisi bila berkas finalisasi belum semuanya disetujui.</p>
                        @error('catatan')
                            <p class="text-xs text-status-danger">{{ $message }}</p>
                        @enderror
                        <button type="submit" class="btn-primary inline-flex items-center justify-center rounded-control px-3 py-2 text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">Tetapkan selesai</button>
                    </form>
                @endif
            @else
                <div class="mt-2 space-y-1 text-sm text-text-primary">
                    <p class="font-semibold">@if ($mahasiswaTa->selesai_at)Selesai sejak {{ $mahasiswaTa->selesai_at->locale('id')->translatedFormat('d M Y') }}@else Program berstatus Selesai @endif</p>
                    @if ($mahasiswaTa->selesai_cara === \App\Models\MahasiswaTa::SELESAI_FINALISASI)
                        <p class="text-text-secondary">Selesai otomatis setelah semua berkas finalisasi disetujui.</p>
                    @elseif ($mahasiswaTa->selesai_cara === \App\Models\MahasiswaTa::SELESAI_DITETAPKAN)
                        <p class="text-text-secondary">Selesai ditetapkan oleh {{ $mahasiswaTa->selesaiOleh?->name ?? 'dosen' }}{{ str_ends_with($mahasiswaTa->selesaiOleh?->name ?? 'dosen', '.') ? '' : '.' }}</p>
                    @endif
                    @if ($mahasiswaTa->selesai_catatan)
                        <p class="rounded-control bg-bg-panel px-3 py-2 text-text-secondary">Catatan: {{ $mahasiswaTa->selesai_catatan }}</p>
                    @endif
                    @if ($mahasiswaTa->finalization && $sisaBerkasFinalisasi > 0)
                        <p class="text-xs text-text-secondary">Sisa {{ $sisaBerkasFinalisasi }} berkas finalisasi diarsipkan dan tidak ditagih; riwayat keputusan tetap tersimpan.</p>
                    @endif
                </div>
                @if ($mahasiswaTa->finalization && ($isPembimbingProgram || $isPengujiProgram))
                    <a href="{{ route('finalization.review') }}{{ $isPembimbingProgram ? '#finalisasi-'.$mahasiswaTa->finalization->id : '' }}"
                        class="mt-2 inline-flex text-sm font-semibold text-brand hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">Lihat berkas finalisasi →</a>
                @endif
                @if ($canSetSelesai)
                    <form method="POST" action="{{ route('mahasiswa-ta.selesai.batal', $mahasiswaTa) }}" class="mt-3 space-y-2" onsubmit="return confirm('Batalkan status selesai mahasiswa ini?')">
                        @csrf
                        @method('DELETE')
                        <label for="batal-catatan" class="block text-sm font-medium text-text-primary">Catatan pembatalan <span class="font-normal text-text-secondary">(opsional)</span></label>
                        <textarea id="batal-catatan" name="catatan" rows="2"
                            class="w-full rounded-control border border-border bg-bg-surface px-3 py-2 text-sm text-text-primary focus:outline-none focus:ring-2 focus:ring-brand/40"></textarea>
                        @error('catatan')
                            <p class="text-xs text-status-danger">{{ $message }}</p>
                        @enderror
                        <button type="submit" class="inline-flex items-center justify-center rounded-control border border-border bg-bg-surface px-3 py-2 text-sm font-semibold text-status-danger hover:bg-bg-hover focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">Batalkan status selesai</button>
                    </form>
                @endif
            @endif
        </section>
    @endif

    {{-- ===== Ringkasan dashboard mahasiswa (view dosen) ===== --}}
    <div class="space-y-6">
        @if (! $mahasiswaTa->isFinalFase())
        {{-- Health indicator (self-awareness) --}}
        <div class="px-4 py-3 rounded-card border flex items-center gap-3
            {{ $regularity === 'green' ? 'bg-status-success/10 border-status-success/20 text-status-success' : '' }}
            {{ $regularity === 'yellow' ? 'bg-status-pending/10 border-status-pending/20 text-status-pending' : '' }}
            {{ $regularity === 'red' ? 'bg-status-danger/10 border-status-danger/20 text-status-danger' : '' }}">
            <span class="inline-block w-4 h-4 rounded-full flex-shrink-0
                {{ $regularity === 'green' ? 'bg-status-success' : '' }}
                {{ $regularity === 'yellow' ? 'bg-status-pending' : '' }}
                {{ $regularity === 'red' ? 'bg-status-danger' : '' }}"></span>
            <div class="text-sm">
                <strong>Status bimbingan mahasiswa: {{ ucfirst($regularity) }}</strong>
                <span class="block text-xs opacity-80">{{ $regularityTooltip }}</span>
            </div>
        </div>

        @endif

        {{-- Milestone Journey (fase) --}}
        <div class="card p-6 bg-bg-surface rounded-xl border border-border">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-heading font-semibold text-text-primary">Perjalanan Fase</h2>
                <span class="text-sm text-text-secondary">{{ $mahasiswaTa->faseLabel() }}@if (! $mahasiswaTa->isFinalFase()) · {{ $percent }}%@endif</span>
            </div>
            @include('partials.milestone', ['faseKeys' => $faseKeys, 'faseIndex' => $faseIndex, 'faseLabels' => $faseLabels ?? []])
            @if ($mahasiswaTa->inCompletionStage() && ! $mahasiswaTa->isFinalFase())
                <p class="mt-3 text-xs text-text-secondary">Fase terakhir terbuka otomatis setelah semua berkas finalisasi disetujui dosen terkait, atau ditetapkan dosen pembimbing/penguji.</p>
            @else
                <p class="mt-3 text-xs text-text-secondary">Fase ditetapkan oleh dosen pembimbing.</p>
            @endif
        </div>

        {{-- Progres Bimbingan --}}
        <div class="card p-6 bg-bg-surface rounded-xl border border-border">
            <h2 class="font-heading font-semibold text-text-primary mb-3">Progres Bimbingan</h2>
            <div class="flex items-end justify-between mb-1 text-sm">
                <span class="text-text-secondary">{{ $approved }} / {{ $target }} sesi disetujui</span>
                <span class="font-bold text-text-primary">{{ $percent }}%</span>
            </div>
            <div class="h-3 rounded-full bg-bg-panel overflow-hidden">
                <div class="progress-bar h-full rounded-full bg-brand" style="width:{{ $percent }}%"></div>
            </div>
            <p class="mt-3 text-xs text-text-secondary">Minimal {{ $target }} sesi bimbingan perlu disetujui.</p>
        </div>

        {{-- Logbook Harian (khusus KP) --}}
        @if ($mahasiswaTa->isKp())
            <div class="card p-6 bg-bg-surface rounded-xl border border-border">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                    <h2 class="font-heading font-semibold text-text-primary">Logbook Harian KP</h2>
                    <a href="{{ route('logbook-harian.index', $mahasiswaTa) }}" class="text-sm text-brand hover:underline">Lihat Semua →</a>
                </div>
                @if ($logbookHarian->isEmpty())
                    <p class="text-sm text-text-secondary">Belum ada catatan harian.</p>
                @else
                    <div class="space-y-2">
                        @foreach ($logbookHarian->take(5) as $lh)
                            <div class="px-3 py-2.5 rounded-xl bg-bg-panel">
                                <div class="text-xs font-semibold text-text-secondary">{{ $lh->tanggal->translatedFormat('d M Y') }}</div>
                                <p class="text-sm mt-0.5">{{ \Illuminate\Support\Str::limit($lh->kegiatan, 120) }}</p>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        {{-- Achievement + Statistik & Streak --}}
        <div class="grid lg:grid-cols-2 gap-5">
            @if ($mahasiswaTa->isTa())
                <div class="card p-6 bg-bg-surface rounded-xl border border-border">
                    <h2 class="font-heading font-semibold text-text-primary mb-3">Achievement ({{ $unlockedAchievements->count() }}/{{ $totalAchievements }})</h2>
                    @include('partials.badge-shelf', ['unlockedAchievements' => $unlockedAchievements, 'unlockedCodes' => $unlockedCodes, 'totalAchievements' => $totalAchievements])
                </div>
            @endif

            <div class="card p-6 bg-bg-surface rounded-xl border border-border">
                <h2 class="font-heading font-semibold text-text-primary mb-3">Statistik & Streak</h2>
                @include('partials.stat-cards', ['stats' => $stats])
            </div>
        </div>

        {{-- Heatmap --}}
        <div class="card p-6 bg-bg-surface rounded-xl border border-border">
            <h2 class="font-heading font-semibold text-text-primary mb-3">Aktivitas 12 Bulan</h2>
            @include('partials.heatmap', ['heatmap' => $heatmap])
        </div>

        {{-- Timeline --}}
        <div class="card p-6 bg-bg-surface rounded-xl border border-border">
            <h2 class="font-heading font-semibold text-text-primary mb-4">Timeline Bimbingan</h2>
            @include('partials.timeline', ['timeline' => $timeline, 'regularity' => $regularity, 'regularityTooltip' => $regularityTooltip])
        </div>
    </div>

    {{-- Riwayat logbook --}} <div class="bg-bg-surface rounded-xl border border-border p-5">
        <h2 class="font-semibold mb-4">Riwayat Logbook ({{ $entries->count() }})</h2>
        @if ($entries->isEmpty())
            <p class="text-sm text-text-secondary">Belum ada bimbingan. Mulai catat sesi pertamamu.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-text-secondary border-b border-border">
                            <th class="py-2 pr-4">Sesi</th>
                            <th class="py-2 pr-4 table-col-jenis">Jenis</th>
                            <th class="py-2 pr-4">Topik</th>
                            <th class="py-2 pr-4 table-col-tanggal">Tanggal</th>
                            <th class="py-2 pr-4">Status</th>
                            <th class="py-2">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($entries as $entry)
                            <tr class="border-b border-border">
                                <td class="py-2 pr-4 font-mono">{{ $entry->jenis === "revisi" ? "—" : $entry->sesi_ke }}</td>
                                <td class="py-2 pr-4 table-col-jenis">{{ ucfirst($entry->jenis) }}</td>
                                <td class="py-2 pr-4">{{ $entry->topik ?? "Revisi" }}</td>
                                <td class="py-2 pr-4 table-col-tanggal font-mono">{{ $entry->tanggal_bimbingan?->translatedFormat("d M Y") ?? "—" }}</td>
                                <td class="py-2 pr-4">@include("partials.status-badge", ["status" => $entry->status])</td>
                                <td class="py-2"><a href="{{ route("logbook.show", $entry) }}"
                                        class="text-brand hover:underline">Detail</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection

@section('scripts')
<script>
    // Progressive enhancement: tampilkan alasan menetapkan selesai hanya saat fase akhir dipilih.
    // Tanpa JS, textarea tetap terlihat dan opsional untuk fase lain.
    document.querySelectorAll('[data-fase-form]').forEach(function (form) {
        var select = form.querySelector('select[name="fase"]');
        var box = form.querySelector('[data-fase-catatan]');
        if (!select || !box) return;
        function sync() {
            var show = select.value === select.dataset.finalFase;
            box.hidden = !show;
            box.classList.toggle('hidden', !show);
        }
        select.addEventListener('change', sync);
        sync();
    });
</script>
@endsection