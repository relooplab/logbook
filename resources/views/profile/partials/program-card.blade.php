@php
    /** @var \App\Models\MahasiswaTa|null $program */
    $isKp = $jenis === 'kp';
    $kode = $isKp ? 'KP' : 'TA';
    $isAktif = $program && $program->status_ta === \App\Models\MahasiswaTa::STATUS_AKTIF;
    $isSelesai = $program && $program->status_ta === \App\Models\MahasiswaTa::STATUS_TAMAT;

    $judulLabel = $isKp ? 'Judul Laporan KP' : 'Judul Penelitian';
    $tempatLabel = 'Lokasi KP';
    $judulPunyaError = $isAktif && $errors->has('judul_ta');
    $tempatPunyaError = $isAktif && $isKp && $errors->has('tempat_kp');
    $formTerbuka = $judulPunyaError || $tempatPunyaError;

    $pembimbing = $program ? collect([$program->pembimbing1?->name, $program->pembimbing2?->name])->filter()->implode(' · ') : '';
    $penguji = $program ? collect([$program->penguji1?->name, $program->penguji2?->name])->filter()->implode(' · ') : '';
    $anggota = $program && $isKp
        ? $program->allMembers()->map(fn ($m) => $m->name.($m->id === $program->user_id ? ' (Anda)' : ''))->implode(' · ')
        : '';
    $selesaiTanggal = $program?->selesai_at?->locale('id')->translatedFormat('d M Y');

    $inputClass = 'w-full min-w-0 rounded-control border border-border bg-bg-surface px-3 py-2.5 text-sm text-text-primary placeholder:text-text-secondary focus:outline-none focus:ring-2 focus:ring-brand/40';
    $baris = 'grid grid-cols-[104px_minmax(0,1fr)] items-baseline gap-x-3';
@endphp

@if (! $program)
    <div class="min-w-0 rounded-card border border-dashed border-border p-5 sm:p-6">
        <div class="flex items-start gap-3">
            <span class="icon-chip h-11 w-11 opacity-60"><x-icon :name="$icon" class="icon-lg" /></span>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="font-heading font-semibold text-text-primary">{{ $title }}</h2>
                    <span class="badge badge-neutral">Belum ada</span>
                </div>
                <p class="mt-0.5 text-xs text-text-secondary">{{ $subtitle }}</p>
            </div>
        </div>
        <p class="mt-5 text-sm text-text-secondary">Belum ada program {{ $kode }}. Mulai dengan memilih dosen pembimbing untuk program {{ $kode }} Anda.</p>
        <a href="{{ route('profile.select-dosen') }}" class="btn-secondary mt-4 inline-flex items-center gap-2 px-4 py-2.5 text-sm font-medium focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">Pilih Dosen</a>
    </div>
@elseif ($isAktif)
    <div class="card min-w-0 p-5 sm:p-6">
        <div class="flex items-start gap-3">
            <span class="icon-chip h-11 w-11"><x-icon :name="$icon" class="icon-lg" /></span>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="font-heading font-semibold text-text-primary">{{ $title }}</h2>
                    @include('partials.status-badge', ['status' => $program->status_ta])
                </div>
                <p class="mt-0.5 text-xs text-text-secondary">{{ $subtitle }}</p>
            </div>
        </div>

        <div class="mt-5 border-t border-border pt-5">
            <p class="text-xs text-text-secondary">{{ $judulLabel }}</p>
            <p class="mt-1 break-words text-sm text-text-primary">{{ $program->judul_ta ?: 'Belum diisi' }}</p>
            @if ($isKp)
                <p class="mt-3 text-xs text-text-secondary">{{ $tempatLabel }}</p>
                <p class="mt-1 break-words text-sm text-text-primary">{{ $program->tempat_kp ?: 'Belum diisi' }}</p>
            @endif
            <details class="mt-3" @if ($formTerbuka) open @endif>
                <summary class="inline-flex cursor-pointer items-center gap-1 rounded-control text-xs font-semibold text-brand hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
                    <x-icon name="pencil" class="icon-sm" /> Ubah
                </summary>
                <form method="POST" action="{{ route('profile.program', $program) }}" class="mt-3 space-y-3">
                    @csrf @method('PUT')
                    <div class="min-w-0">
                        <label for="{{ $jenis }}-judul-{{ $program->id }}" class="mb-1 block text-sm font-medium">{{ $judulLabel }} @unless ($isKp)<span class="text-status-danger">*</span>@endunless</label>
                        <input id="{{ $jenis }}-judul-{{ $program->id }}" type="text" name="judul_ta" @unless ($isKp) required @endunless value="{{ old('judul_ta', $program->judul_ta) }}" placeholder="{{ $isKp ? 'Contoh: Analisis Kualitas Air ...' : 'Contoh: Rancang Bangun Sistem ...' }}" class="{{ $inputClass }}">
                        @error('judul_ta') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    @if ($isKp)
                        <div class="min-w-0">
                            <label for="kp-tempat-{{ $program->id }}" class="mb-1 block text-sm font-medium">{{ $tempatLabel }} <span class="text-status-danger">*</span></label>
                            <input id="kp-tempat-{{ $program->id }}" type="text" name="tempat_kp" required value="{{ old('tempat_kp', $program->tempat_kp) }}" placeholder="Contoh: PT Teknologi Indonesia" class="{{ $inputClass }}">
                            @error('tempat_kp') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                        </div>
                    @endif
                    <div class="flex justify-end"><button type="submit" class="btn-primary px-4 py-2.5 text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">Simpan</button></div>
                </form>
            </details>
        </div>

        <div class="mt-4 flex flex-col gap-3 border-t border-border pt-4 text-sm">
            <div class="{{ $baris }}">
                <span class="text-xs text-text-secondary">Fase</span>
                <span class="break-words text-text-primary">{{ $program->faseLabel() }}</span>
            </div>
            <div class="{{ $baris }}">
                <span class="text-xs text-text-secondary">Pembimbing</span>
                <span class="break-words text-text-primary">{{ $pembimbing ?: 'Belum ditetapkan' }}</span>
            </div>
            <div class="{{ $baris }}">
                <span class="text-xs text-text-secondary">Penguji</span>
                <span class="break-words {{ $penguji ? 'text-text-primary' : 'text-text-secondary' }}">{{ $penguji ?: 'Belum ditetapkan' }}</span>
            </div>
        </div>

        @include('profile.partials.usul-penguji', ['program' => $program])

        @if ($isKp)
            <section class="mt-5 border-t border-border pt-5" aria-labelledby="kp-members-title">
                <h3 id="kp-members-title" class="text-sm font-semibold text-text-primary">Anggota Kelompok</h3>
                <p class="mt-1 text-xs text-text-secondary">Satu kelompok mengerjakan satu laporan KP yang sama.</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach ($program->allMembers() as $member)
                        <span class="inline-flex max-w-full items-center gap-1.5 rounded-full border border-border bg-bg-panel px-3 py-1.5 text-xs">
                            <x-icon name="user" class="icon-sm shrink-0 text-brand" />
                            <span class="min-w-0 break-words">{{ $member->name }}@if ($member->id === $program->user_id) (Anda)@endif</span>
                            @if ($canManageKpMembers && $member->id !== $program->user_id)
                                <form method="POST" action="{{ route('profile.kp.remove-member', [$program, $member]) }}" onsubmit="return confirm('Hapus anggota ini dari kelompok?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="rounded-full p-1 text-status-danger hover:bg-status-danger/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-status-danger" title="Hapus anggota" aria-label="Hapus {{ $member->name }} dari kelompok">&times;</button>
                                </form>
                            @endif
                        </span>
                    @endforeach
                </div>
                @if ($canManageKpMembers)
                    <form method="POST" action="{{ route('profile.kp.add-member', $program) }}" class="mt-3">
                        @csrf
                        <label for="kp-add-member" class="sr-only">Tambah teman ke kelompok</label>
                        <div class="flex flex-col gap-2 sm:flex-row">
                            <select id="kp-add-member" name="user_id" required class="{{ $inputClass }}">
                                <option value="">Tambah teman ke kelompok…</option>
                                @foreach ($kpEligibleMembers as $cand)
                                    <option value="{{ $cand->id }}">{{ $cand->name }} ({{ $cand->nim }})</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn-secondary inline-flex items-center justify-center gap-1.5 px-4 py-2.5 text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"><x-icon name="plus" class="icon-sm" /> Tambah</button>
                        </div>
                    </form>
                    @if ($kpEligibleMembers->isEmpty())
                        <p class="mt-2 text-xs text-text-secondary">Belum ada mahasiswa yang dapat ditambahkan (semua sudah terlibat KP lain).</p>
                    @endif
                @endif
            </section>
        @endif

        @if ($isKp && $lanjutKeTa)
            <div class="mt-5 border-t border-border pt-4">
                <a href="{{ route('profile.select-dosen') }}" class="btn-ghost inline-flex items-center gap-2 px-3 py-2.5 text-sm font-medium focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand"><x-icon name="graduation-cap" class="icon-sm" /> Lanjut ke Tugas Akhir</a>
            </div>
        @endif
    </div>
@elseif ($isSelesai)
    <div class="card min-w-0 p-5 sm:p-6">
        <div class="flex items-start gap-3">
            <span class="icon-chip h-11 w-11 opacity-60"><x-icon :name="$icon" class="icon-lg" /></span>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="font-heading font-semibold text-text-primary">{{ $title }}</h2>
                    @include('partials.status-badge', ['status' => $program->status_ta])
                </div>
                <p class="mt-0.5 text-xs text-text-secondary">{{ $selesaiTanggal ? 'Program selesai '.$selesaiTanggal : 'Program '.$subtitle }}</p>
            </div>
        </div>

        <div class="mt-5 border-t border-border pt-5">
            <p class="text-xs text-text-secondary">{{ $judulLabel }}</p>
            <p class="mt-1 break-words text-sm text-text-primary">{{ $program->judul_ta ?: 'Belum diisi' }}</p>
        </div>

        <div class="mt-4 flex flex-col gap-3 border-t border-border pt-4 text-sm">
            @if ($isKp)
                <div class="{{ $baris }}">
                    <span class="text-xs text-text-secondary">{{ $tempatLabel }}</span>
                    <span class="break-words text-text-primary">{{ $program->tempat_kp ?: 'Belum diisi' }}</span>
                </div>
            @endif
            <div class="{{ $baris }}">
                <span class="text-xs text-text-secondary">Pembimbing</span>
                <span class="break-words text-text-primary">{{ $pembimbing ?: 'Belum ditetapkan' }}</span>
            </div>
            <div class="{{ $baris }}">
                <span class="text-xs text-text-secondary">Penguji</span>
                <span class="break-words text-text-primary">{{ $penguji ?: 'Belum ditetapkan' }}</span>
            </div>
            @if ($isKp && $anggota !== '')
                <div class="{{ $baris }}">
                    <span class="text-xs text-text-secondary">Anggota</span>
                    <span class="break-words text-text-primary">{{ $anggota }}</span>
                </div>
            @endif
        </div>

        <p class="mt-5 rounded-control border border-border px-3 py-2.5 text-xs leading-5 text-text-secondary">Data program terkunci karena sudah selesai.</p>

        @if ($isKp && $lanjutKeTa)
            <div class="mt-4">
                <a href="{{ route('profile.select-dosen') }}" class="btn-ghost inline-flex items-center gap-2 px-3 py-2.5 text-sm font-medium focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand"><x-icon name="graduation-cap" class="icon-sm" /> Lanjut ke Tugas Akhir</a>
            </div>
        @endif
    </div>
@else
    <div class="card min-w-0 p-5 sm:p-6">
        <div class="flex items-start gap-3">
            <span class="icon-chip h-11 w-11 opacity-60"><x-icon :name="$icon" class="icon-lg" /></span>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="font-heading font-semibold text-text-primary">{{ $title }}</h2>
                    @include('partials.status-badge', ['status' => $program->status_ta])
                </div>
                <p class="mt-0.5 text-xs text-text-secondary">{{ $subtitle }}</p>
            </div>
        </div>
        @if ($program->status_ta === \App\Models\MahasiswaTa::STATUS_PENDING_APPROVAL)
            <p class="mt-5 rounded-control border border-border bg-bg-panel px-4 py-3 text-sm text-text-secondary">
                Permintaan Anda sedang menunggu persetujuan dosen pembimbing.@unless ($isKp) Sementara itu, Anda tetap bisa mengirim bahan seminar/sidang.@endunless
            </p>
        @elseif ($program->status_ta === \App\Models\MahasiswaTa::STATUS_DITOLAK)
            <p class="mt-5 rounded-control border border-border bg-bg-panel px-4 py-3 text-sm text-text-secondary">
                Permintaan Anda ditolak dosen{{ $program->alasan_ditolak ? ': "'.$program->alasan_ditolak.'"' : '' }}. Silakan pilih dosen lain.
            </p>
            <a href="{{ route('profile.select-dosen') }}" class="btn-secondary mt-3 inline-flex items-center gap-2 px-4 py-2.5 text-sm font-medium focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">Pilih Dosen</a>
        @else
            <p class="mt-5 rounded-control border border-border bg-bg-panel px-4 py-3 text-sm text-text-secondary">
                Program {{ $kode }} Anda berstatus <span class="font-medium">{{ ucfirst($program->status_ta) }}</span>.
            </p>
        @endif
    </div>
@endif
