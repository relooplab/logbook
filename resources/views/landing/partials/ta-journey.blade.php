@php
    // Ilustrasi (bukan progres akun): posisi "sedang berjalan" per program.
    $journeyTracks = [
        'ta' => [
            'label' => 'Tugas Akhir',
            'phases' => $taPhases,
            'current' => 3,
            'details' => [
                'penyusunan_proposal' => 'Susun latar belakang, rumusan masalah, dan metode bersama pembimbing; setiap sesi dicatat dan disetujui.',
                'proposal' => 'Kirim bahan seminar proposal; dosen membacanya sebelum jadwal dan penguji mengisi nilai.',
                'pengumpulan_data' => 'Dokumentasikan pengumpulan data, temuan lapangan, dan diskusi bimbingan beserta lampirannya.',
                'penyusunan_laporan' => 'Kirim draf; dosen menandai langsung di PDF dan revisi dijawab di tempat yang sama.',
                'seminar_hasil' => 'Siapkan bahan seminar hasil dan dokumentasikan masukan serta revisinya.',
                'draft_sidang' => 'Lengkapi draf akhir dan berkas pendukung sesuai arahan pembimbing.',
                'sidang' => 'Penguji mengisi nilai di aplikasi; revisi dari pembimbing dan penguji tercatat.',
                'achievement' => 'Selesaikan revisi akhir dan finalisasi. Rekap bimbingan siap diunduh.',
            ],
        ],
        'kp' => [
            'label' => 'Kerja Praktik',
            'phases' => $kpPhases,
            'current' => 1,
            'details' => [
                'pelaksanaan' => 'Catat kegiatan harian lengkap dengan foto dan profil perusahaan.',
                'laporan' => 'Susun laporan KP dan kirim draf untuk ditinjau pembimbing di PDF.',
                'seminar_kp' => 'Ajukan seminar, kirim materi, dan catat masukan dari dosen.',
                'selesai' => 'Selesaikan revisi akhir. Riwayat bimbingan tetap tersimpan.',
            ],
        ],
    ];
    $roman = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X'];
@endphp
<section id="alur" class="landing-sec landing-sec-band" aria-labelledby="alur-title" data-journey>
    <div class="landing-container">
        <div class="landing-head landing-head-split" data-reveal>
            <div>
                <span class="landing-eyebrow">DARI AWAL HINGGA SELESAI</span>
                <h2 id="alur-title" class="landing-h2">Satu perjalanan, <span class="landing-accent-blue">langkah yang jelas.</span></h2>
            </div>
            <div>
                <p class="landing-lead">{{ $appName }} mengikuti fase Tugas Akhir dan Kerja Praktik, jadi mahasiswa dan dosen selalu tahu langkah berikutnya.</p>
                <div class="landing-seg" role="group" aria-label="Pilih jenis bimbingan" data-seg="journey">
                    <span class="landing-seg-ind" aria-hidden="true"></span>
                    @foreach ($journeyTracks as $trackKey => $track)
                        <button type="button" data-journey-track="{{ $trackKey }}" aria-controls="journey-{{ $trackKey }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $track['label'] }} · {{ count($track['phases']) }} fase</button>
                    @endforeach
                </div>
            </div>
        </div>

        @foreach ($journeyTracks as $trackKey => $track)
            <div id="journey-{{ $trackKey }}" class="landing-journey" data-journey-panel="{{ $trackKey }}" @if (! $loop->first) hidden @endif>
                <ol class="landing-toc" aria-label="Fase perjalanan {{ $track['label'] }}">
                    @foreach ($track['phases'] as $key => $label)
                        @php
                            $state = $loop->index < $track['current'] ? 'is-complete' : ($loop->index === $track['current'] ? 'is-current' : '');
                            $tag = $loop->index < $track['current'] ? 'Disetujui' : ($loop->index === $track['current'] ? 'Sedang berjalan' : 'Fase '.$loop->iteration);
                        @endphp
                        <li class="{{ $state }}" style="--i:{{ $loop->index }}" data-journey-step="{{ $loop->index }}">
                            <span class="landing-toc-num" aria-hidden="true">{{ $roman[$loop->index] ?? $loop->iteration }}</span>
                            <div>
                                <div class="landing-toc-row">
                                    <h3 class="landing-toc-title" id="{{ $trackKey }}-phase-{{ $key }}">@if ($state === 'is-complete')<span class="landing-toc-check" aria-hidden="true">✓</span>@endif{{ $label }}</h3>
                                    <span class="landing-toc-dots" aria-hidden="true"></span>
                                    @if ($state !== '')
                                        <span class="landing-toc-tag"><span class="sr-only">Fase {{ $loop->iteration }} dari {{ count($track['phases']) }}: </span>{{ $tag }}</span>
                                    @else
                                        <span class="landing-toc-tag"><span class="sr-only">Fase {{ $loop->iteration }} dari {{ count($track['phases']) }}</span><span aria-hidden="true">{{ $tag }}</span></span>
                                    @endif
                                </div>
                                <p class="landing-toc-desc" id="{{ $trackKey }}-phase-detail-{{ $key }}">{{ $track['details'][$key] ?? '' }}</p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </div>
        @endforeach
        <p class="landing-note">Ini ilustrasi alur, bukan progres akun Anda.</p>
    </div>
</section>
