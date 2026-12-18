{{-- Kartu utama dashboard mahasiswa: SATU langkah berikutnya + satu tombol utama.
     Prioritas dipilih App\Support\MahasiswaNextStep; variabel lain mewarisi view induk. --}}
@php
    $S = \App\Support\MahasiswaNextStep::class;
    $tone = 'brand';
    $eyebrow = 'Langkah Berikutnya';
    $title = '';
    $desc = null;
    $note = null;
    $primary = null;
    $links = [];
    $threads = collect();
    $createUrl = $ta ? route('logbook.create', ['program' => $ta->jenis]) : null;

    switch ($nextStep) {
        case $S::PROFILE:
            $eyebrow = 'Langkah 1 dari 3';
            $title = 'Lengkapi Profil Anda';
            $desc = ($rejectedProgram ? 'Permintaan sebelumnya ditolak'.($ta?->alasan_ditolak ? ': '.$ta->alasan_ditolak : '').'. ' : '')
                .'Isi NIM, WhatsApp, dan afiliasi akademik sampai program studi. Data ini wajib sebelum memilih dosen pembimbing.';
            $primary = ['Isi Profil', route('profile.index')];
            $links = [['Petunjuk B1', route('petunjuk.show', 'b1')]];
            break;

        case $S::SELECT_DOSEN:
            $eyebrow = 'Langkah 2 dari 3';
            $title = 'Pilih Dosen Pembimbing';
            $desc = $rejectedProgram
                ? 'Permintaan sebelumnya ditolak'.($ta?->alasan_ditolak ? ': '.$ta->alasan_ditolak : '').'. Pilih dosen lagi untuk mengajukan ulang.'
                : 'Kirim permintaan bimbingan ke dosen di afiliasi Anda, lalu tunggu persetujuannya.';
            $tone = $rejectedProgram ? 'pending' : 'brand';
            $primary = ['Pilih Dosen', route('profile.select-dosen')];
            $links = [['Petunjuk B2', route('petunjuk.show', 'b2')]];
            break;

        case $S::NO_PROGRAM:
            $tone = 'neutral';
            $eyebrow = 'Status Program';
            $title = 'Program Belum Tersedia';
            $desc = 'Data program Anda (TA/KP) belum diinput oleh admin.';
            break;

        case $S::PENDING_APPROVAL:
            $eyebrow = 'Langkah 2 dari 3';
            $title = 'Menunggu Persetujuan Dosen';
            $desc = 'Permintaan bimbingan ke '.($ta->pembimbing1?->name ?? 'dosen pembimbing').' sedang diproses. Sambil menunggu, Anda sudah bisa menulis sesi logbook pertama.';
            // Penghapusan otomatis hanya berlaku bila belum ada program lain yang disetujui
            // (lihat students:delete-inactive).
            $hasApprovedProgram = $programs->where('user_id', auth()->id())->whereNotIn('status_ta', [\App\Models\MahasiswaTa::STATUS_PENDING_APPROVAL, \App\Models\MahasiswaTa::STATUS_DITOLAK])->isNotEmpty();
            $note = $ta->created_at && ! $hasApprovedProgram
                ? 'Bila belum disetujui sampai '.$ta->created_at->copy()->addMonth()->translatedFormat('d M Y').', akun dihapus otomatis. Hubungi dosen bila prosesnya lama.'
                : null;
            $primary = $canCreate ? ['Buat Sesi', $createUrl] : null;
            $links = [['Petunjuk B3', route('petunjuk.show', 'b3')]];
            break;

        case $S::REVISION:
            $tone = 'danger';
            $eyebrow = 'Perlu Dijawab';
            $threads = $pendingRevisionThreads ?? collect();
            $isDraft = ($pendingRevisionAction['kind'] ?? null) === 'draft';
            if ($threads->count() > 1) {
                $title = $threads->count().' revisi menunggu jawabanmu';
            } elseif ($isDraft) {
                $title = $pendingRevisionAction['entry']->shortTitle().' belum dikirim — lanjutkan sekarang';
            } else {
                $title = $pendingRevisionAction['entry']->shortTitle().' diminta revisi — jawab sekarang';
            }
            $desc = $isDraft
                ? 'Jawaban revisi Anda tersimpan sebagai draf dan belum terkirim ke dosen.'
                : 'Dosen meminta perbaikan. Jawab lewat tombol di bawah agar jawaban tercatat dalam satu utas dengan sesi aslinya.';
            $primary = [$pendingRevisionAction['label'] ?? 'Kirim Perbaikan', $pendingRevisionAction['url']];
            $links = $createUrl ? [['Mau bimbingan topik baru? Buat sesi baru', $createUrl]] : [];
            break;

        case $S::MISSING_DETAIL:
            $tone = 'danger';
            $eyebrow = 'Data Wajib';
            $title = 'Lengkapi '.($ta->isKp() ? 'Tempat Kerja Praktek' : 'Judul Tugas Akhir').' Anda';
            $desc = 'Data ini wajib diisi agar program dapat diproses.';
            $primary = ['Isi di Profil', route('profile.index')];
            $links = $canCreate ? [['Buat Sesi', $createUrl]] : [];
            break;

        case $S::FINISHED:
            $tone = 'success';
            $eyebrow = 'Selesai';
            $title = $ta->jenisLabel().' Anda Selesai';
            $desc = 'Selamat! Riwayat bimbingan tetap tersimpan dan rekapnya bisa diunduh kapan saja.';
            $primary = ($ta->pembimbing1 || $ta->pembimbing2) ? ['Unduh Rekap PDF', route('logbook.export.pdf', $ta)] : null;
            break;

        case $S::INACTIVE:
            $tone = 'neutral';
            $eyebrow = 'Status Program';
            $title = 'Program Tidak Aktif';
            $desc = 'Program '.$ta->jenisLabel().' Anda sedang nonaktif. Hubungi dosen pembimbing bila ini keliru.';
            break;

        case $S::SEMINAR:
            $eyebrow = 'Milestone Berikutnya'.(!empty($milestone['when']) ? ' · '.$milestone['when'] : '');
            $title = $milestone['title'];
            $desc = $milestone['desc'];
            $primary = $milestone['primary'];
            $links = array_merge($milestone['others'], $canCreate ? [['Buat Sesi', $createUrl]] : []);
            break;

        default: // SESSION
            $title = 'Catat Sesi Bimbingan Berikutnya';
            $desc = $approved.' dari '.$target.' sesi disetujui · '.$regularityTooltip.'.';
            $primary = $canCreate ? ['Buat Sesi', $createUrl] : null;
            $links = [['Semua Entri', route('logbook.index', ['program' => $ta->jenis])]];
    }

    $toneClass = match ($tone) {
        'danger' => 'border-status-danger/45 from-status-danger/[0.14]',
        'pending' => 'border-status-pending/45 from-status-pending/[0.14]',
        'success' => 'border-status-success/40 from-status-success/[0.14]',
        'neutral' => 'border-border from-bg-panel',
        default => 'border-brand/40 from-brand/[0.16]',
    };
    $eyebrowClass = match ($tone) {
        'danger' => 'text-status-danger',
        'pending' => 'text-status-pending',
        'success' => 'text-status-success',
        'neutral' => 'text-text-secondary',
        default => 'text-brand',
    };
@endphp
<section class="min-w-0 rounded-card border bg-bg-surface bg-gradient-to-br via-transparent to-transparent p-5 sm:p-6 {{ $toneClass }}" aria-labelledby="next-step-heading" data-next-step="{{ $nextStep }}">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <p class="text-xs font-bold uppercase tracking-wider {{ $eyebrowClass }}">{{ $eyebrow }}</p>
        @if ($ta && ! $rejectedProgram)
            <span class="rounded-full border border-border bg-bg-panel px-2.5 py-0.5 text-xs font-semibold text-text-primary">{{ $ta->jenisLabel() }} · {{ $ta->faseLabel() }}</span>
        @endif
    </div>
    <h2 id="next-step-heading" class="mt-2 break-words font-heading text-xl font-bold leading-tight text-text-primary sm:text-2xl">{{ $title }}</h2>
    @if ($desc)
        <p class="mt-2 max-w-3xl break-words text-sm text-text-secondary">{{ $desc }}</p>
    @endif
    @if ($threads->count() > 1)
        <ul class="mt-3 space-y-1 text-sm">
            @foreach ($threads as $thread)
                <li><a href="{{ route('logbook.show', $thread['root']) }}" class="font-medium text-brand hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">{{ $thread['root']->shortTitle() }}</a></li>
            @endforeach
        </ul>
    @endif
    @if ($nextStep === $S::SEMINAR && $milestone['hint'])
        <p class="mt-2 max-w-3xl text-xs text-text-secondary">Bisa juga mengajukan jenis lain (mis. <strong>Sidang</strong>) bila sudah siap lebih awal — pilih di bagian “Jenis Bahan” pada formulir.</p>
    @endif
    @if ($note)
        <p class="mt-3 flex max-w-3xl items-start gap-2 rounded-control border border-status-pending/35 bg-status-pending/10 px-3 py-2 text-xs text-text-primary"><span class="material-symbols-outlined icon-sm text-status-pending" aria-hidden="true">schedule</span><span>{{ $note }}</span></p>
    @endif
    @if ($primary || $links)
        <div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-3">
            @if ($primary)
                <a href="{{ $primary[1] }}" class="btn-primary inline-flex min-h-[44px] w-full items-center justify-center gap-2 px-5 py-2.5 text-sm font-semibold sm:w-auto focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">{{ $primary[0] }}<span class="material-symbols-outlined icon-sm" aria-hidden="true">arrow_forward</span></a>
            @endif
            @foreach ($links as [$label, $href])
                <a href="{{ $href }}" class="text-sm font-semibold text-brand hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">{{ $label }}</a>
            @endforeach
        </div>
    @endif
</section>
