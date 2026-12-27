@php
    $reviewMode = $reviewMode ?? 'panel';
    $isSheet = $reviewMode === 'sheet';
    $summaryTitleId = 'seminar-review-title-'.$reviewMode;

    $selectedJenis = old('jenis', $jenis ?? array_key_first($jenisOptions));
    $jenisSummary = $jenisOptions[$selectedJenis] ?? $selectedJenis;

    $monthNames = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $oldTanggal = old('tanggal');
    $tanggalSummary = '';
    if (filled($oldTanggal)) {
        $ts = strtotime((string) $oldTanggal);
        $tanggalSummary = $ts
            ? date('j', $ts).' '.($monthNames[(int) date('n', $ts)] ?? date('M', $ts)).' '.date('Y', $ts)
            : (string) $oldTanggal;
    }
    $oldWaktu = old('waktu');
    $waktuSummary = '';
    if (filled($oldWaktu)) {
        $waktuSummary = substr((string) $oldWaktu, 0, 5);
        $waktuSummary = str_replace(':', '.', $waktuSummary).' WIB';
    }
    $jadwalLines = [];
    $tanggalWaktu = implode(' · ', array_filter([$tanggalSummary, $waktuSummary], fn ($v) => $v !== ''));
    if ($tanggalWaktu !== '') {
        $jadwalLines[] = $tanggalWaktu;
    }
    if (filled(old('lokasi'))) {
        $jadwalLines[] = trim((string) old('lokasi'));
    }
    $jadwalSummary = $jadwalLines ? implode("\n", $jadwalLines) : 'Belum dijadwalkan';

    $oldRecipients = array_values(array_filter((array) old('undangan_kepada', []), fn ($v) => $v !== null && $v !== ''));
    $recipientShortNames = array_map(function ($key) use ($undanganOptions) {
        $label = $undanganOptions[$key] ?? (string) $key;

        return trim(explode(' — ', $label)[0]);
    }, $oldRecipients);
    $undanganSummary = 'Belum diunggah · '.count($oldRecipients).' penerima';
    if ($recipientShortNames) {
        $undanganSummary .= ' ('.implode(', ', $recipientShortNames).')';
    }

    $oldMateriSource = old('materi_source', 'upload');
    $materiJumpTarget = $oldMateriSource === 'workspace' ? 'materi_workspace_id' : 'materi_upload';
    $materiSummary = 'Belum dipilih';
    if ($oldMateriSource === 'workspace' && filled(old('materi_workspace_id'))) {
        $selectedWorkspace = $workspaceFiles->firstWhere('id', (int) old('materi_workspace_id'));
        if ($selectedWorkspace) {
            $materiSummary = $selectedWorkspace->original_name;
        }
    }

    $oldTautan = old('tautan', []);
    $oldTautanCount = is_array($oldTautan)
        ? count(array_filter($oldTautan, fn ($v) => trim((string) $v) !== ''))
        : 0;
    $tambahanSummary = $oldTautanCount > 0 ? '0 file · '.$oldTautanCount.' tautan' : 'Belum ditambahkan';

    $oldCatatan = preg_replace('/\s+/', ' ', trim((string) old('catatan_keterangan')));
    $catatanSummary = $oldCatatan === ''
        ? 'Belum diisi'
        : (mb_strlen($oldCatatan) > 80 ? rtrim(mb_substr($oldCatatan, 0, 80)).'…' : $oldCatatan);

    $missingRequired = 0;
    if (! filled($selectedJenis)) {
        $missingRequired++;
    }
    if (! filled($oldTanggal)) {
        $missingRequired++;
    }
    if (! filled($oldWaktu)) {
        $missingRequired++;
    }
    // File undangan tidak dapat dipulihkan dari old input;anggap belum diunggah saat render awal.
    $missingRequired++;
    if (count($oldRecipients) === 0) {
        $missingRequired++;
    }
    $materiComplete = $oldMateriSource === 'workspace' && filled(old('materi_workspace_id'));
    if (! $materiComplete) {
        $missingRequired++;
    }
    $completenessText = $missingRequired === 0
        ? 'Semua wajib lengkap'
        : 'Ada '.$missingRequired.' isian wajib belum lengkap';
@endphp

<div class="seminar-review-summary{{ $isSheet ? ' seminar-review-summary--sheet' : '' }}" data-review-summary="{{ $reviewMode }}">
    @if ($isSheet)
        <div class="seminar-review-sheet-handle" aria-hidden="true"></div>
    @endif

    <div class="seminar-review-summary-head">
        <div class="min-w-0">
            <h2 id="{{ $summaryTitleId }}" class="seminar-review-title">Ringkasan pengajuan</h2>
            <p class="seminar-review-subtitle">Periksa semua isian sebelum mengirim.</p>
        </div>
        @if ($isSheet)
            <button type="button" class="seminar-review-close" data-review-close aria-label="Tutup ringkasan">
                <span class="material-symbols-outlined icon-md" aria-hidden="true">close</span>
            </button>
        @endif
    </div>

    <div class="seminar-review-status-row">
        <div class="seminar-review-status-copy">
            <span class="seminar-review-eyebrow">Status Pengajuan</span>
            <span class="seminar-review-status-badge">Belum Dikirim</span>
        </div>
        <p class="seminar-review-completeness" data-review-status data-state="{{ $missingRequired === 0 ? 'complete' : 'incomplete' }}">{{ $completenessText }}</p>
    </div>

    <dl class="seminar-review-rows">
        <div class="seminar-review-row">
            <dt>Jenis Bahan</dt>
            <dd data-review-value="jenis">{{ $jenisSummary }}</dd>
            <a href="#jenis" class="seminar-review-jump" data-review-jump="jenis">Ubah<span class="sr-only"> Jenis Bahan</span></a>
        </div>
        <div class="seminar-review-row">
            <dt>Jadwal</dt>
            <dd data-review-value="jadwal">{!! nl2br(e($jadwalSummary)) !!}</dd>
            <a href="#tanggal" class="seminar-review-jump" data-review-jump="jadwal">Ubah<span class="sr-only"> Jadwal</span></a>
        </div>
        <div class="seminar-review-row">
            <dt>Surat Undangan</dt>
            <dd data-review-value="undangan">{{ $undanganSummary }}</dd>
            <a href="#undangan" class="seminar-review-jump" data-review-jump="undangan">Ubah<span class="sr-only"> Surat Undangan</span></a>
        </div>
        <div class="seminar-review-row">
            <dt>Dokumen Materi</dt>
            <dd data-review-value="materi">{{ $materiSummary }}</dd>
            <a href="#{{ $materiJumpTarget }}" class="seminar-review-jump" data-review-jump="materi">Ubah<span class="sr-only"> Dokumen Materi</span></a>
        </div>
        <div class="seminar-review-row">
            <dt>Dokumen Tambahan</dt>
            <dd data-review-value="tambahan">{{ $tambahanSummary }}</dd>
            <a href="#dokumen_tambahan" class="seminar-review-jump" data-review-jump="tambahan">Ubah<span class="sr-only"> Dokumen Tambahan</span></a>
        </div>
        <div class="seminar-review-row">
            <dt>Catatan Keterangan</dt>
            <dd data-review-value="catatan">{{ $catatanSummary }}</dd>
            <a href="#catatan_keterangan" class="seminar-review-jump" data-review-jump="catatan">Ubah<span class="sr-only"> Catatan Keterangan</span></a>
        </div>
    </dl>

    @if ($mahasiswaTa)
        <details class="seminar-review-student">
            <summary>Info Mahasiswa</summary>
            <dl class="seminar-review-student-list">
                <div>
                    <dt>Nama</dt>
                    <dd>{{ $mahasiswaTa->mahasiswa?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt>NIM</dt>
                    <dd>{{ $mahasiswaTa->mahasiswa?->nim ?? '—' }}</dd>
                </div>
                <div>
                    <dt>Program</dt>
                    <dd>{{ $mahasiswaTa->jenisLabel() }}</dd>
                </div>
                @if (filled($mahasiswaTa->judul_ta))
                    <div>
                        <dt>Judul</dt>
                        <dd>{{ $mahasiswaTa->judul_ta }}</dd>
                    </div>
                @endif
            </dl>
        </details>
    @endif

    <div class="seminar-review-cta">
        <button type="submit" form="seminar-form" class="btn-primary seminar-review-submit" data-review-submit>
            <span data-review-submit-label>Kirim Pengajuan</span>
            <span class="material-symbols-outlined icon-sm" aria-hidden="true">arrow_forward</span>
        </button>
        <a href="{{ route('dashboard') }}" class="seminar-review-cancel" data-review-leave>Batal</a>
    </div>
</div>
