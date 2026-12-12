@php
    $journeyTracks = [
        'ta' => [
            'label' => 'Tugas Akhir',
            'phases' => $taPhases,
            'details' => [
                'penyusunan_proposal' => ['Tentukan arah penelitian.', 'Susun latar belakang, rumusan masalah, dan metode bersama pembimbing.', 'description'],
                'proposal' => ['Presentasikan rencana Anda.', 'Siapkan bahan seminar proposal dan catat masukan untuk langkah berikutnya.', 'co_present'],
                'pengumpulan_data' => ['Bangun dasar penelitian.', 'Dokumentasikan pengumpulan data, temuan lapangan, dan diskusi bimbingan.', 'database'],
                'penyusunan_laporan' => ['Ubah temuan menjadi laporan.', 'Susun analisis dan pembahasan, kirim draft, lalu tindak lanjuti review dosen.', 'edit_document'],
                'seminar_hasil' => ['Bagikan hasil penelitian.', 'Siapkan bahan seminar hasil dan dokumentasikan masukan serta revisinya.', 'bar_chart'],
                'draft_sidang' => ['Rapikan sebelum sidang.', 'Lengkapi draft akhir dan berkas pendukung sesuai arahan pembimbing.', 'fact_check'],
                'sidang' => ['Pertanggungjawabkan karya Anda.', 'Siapkan presentasi sidang dan catat revisi dari pembimbing serta penguji.', 'school'],
                'achievement' => ['Tuntaskan perjalanan TA.', 'Selesaikan revisi akhir dan finalisasi. Riwayat bimbingan tetap tersimpan.', 'workspace_premium'],
            ],
        ],
        'kp' => [
            'label' => 'Kerja Praktik',
            'phases' => $kpPhases,
            'details' => [
                'pelaksanaan' => ['Jalani kerja praktik.', 'Catat kegiatan harian lengkap dengan foto dan profil perusahaan.', 'work'],
                'laporan' => ['Rangkum pengalaman lapangan.', 'Susun laporan KP dan kirim draft untuk ditinjau pembimbing.', 'edit_document'],
                'seminar_kp' => ['Presentasikan hasil KP.', 'Ajukan seminar, kirim materi, dan catat masukan dari dosen.', 'co_present'],
                'selesai' => ['Tuntaskan KP.', 'Selesaikan revisi akhir. Riwayat bimbingan tetap tersimpan.', 'workspace_premium'],
            ],
        ],
    ];
@endphp
<section id="alur" class="landing-section landing-band" aria-labelledby="alur-title" data-journey>
    <div class="landing-container">
        <div class="landing-sec-head">
            <div><span class="landing-section-label">DARI AWAL HINGGA SELESAI</span><h2 id="alur-title" class="landing-heading mt-3">Satu perjalanan, <span class="landing-accent-blue">langkah yang jelas.</span></h2></div>
            <div class="landing-tabs" role="group" aria-label="Pilih jenis bimbingan">
                @foreach ($journeyTracks as $trackKey => $track)
                    <button type="button" data-journey-track="{{ $trackKey }}" aria-controls="journey-{{ $trackKey }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $track['label'] }} · {{ count($track['phases']) }} fase</button>
                @endforeach
            </div>
        </div>

        @foreach ($journeyTracks as $trackKey => $track)
            <div id="journey-{{ $trackKey }}" class="landing-journey" data-journey-panel="{{ $trackKey }}" @if(!$loop->first) hidden @endif>
                <div class="landing-journey-toolbar">
                    <span class="landing-section-label">PERJALANAN {{ strtoupper($track['label']) }}</span>
                    <button type="button" class="landing-journey-play" data-journey-play aria-pressed="false" hidden>Putar animasi</button>
                </div>
                <ol class="landing-steps" style="--step-count: {{ count($track['phases']) }}; --progress: 0" aria-label="Fase perjalanan {{ $track['label'] }}">
                    @foreach ($track['phases'] as $key => $label)
                        <li data-journey-step="{{ $loop->index }}" class="{{ $loop->first ? 'is-current' : '' }}">
                            <button type="button" data-journey-select="{{ $loop->index }}" aria-controls="{{ $trackKey }}-phase-detail-{{ $key }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">
                                <span class="landing-step-node" aria-hidden="true">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</span><span>{{ $label }}</span>
                            </button>
                        </li>
                    @endforeach
                </ol>
                @foreach ($track['phases'] as $key => $label)
                    <article id="{{ $trackKey }}-phase-detail-{{ $key }}" data-journey-detail="{{ $loop->index }}" class="landing-step-detail" @if(!$loop->first) hidden @endif>
                        <span class="landing-step-detail-icon material-symbols-outlined" aria-hidden="true">{{ $track['details'][$key][2] ?? 'flag' }}</span>
                        <div><span class="landing-section-label">FASE {{ $loop->iteration }} / {{ count($track['phases']) }} · {{ $label }}</span><h3>{{ $track['details'][$key][0] ?? $label }}</h3><p>{{ $track['details'][$key][1] ?? '' }}</p></div>
                    </article>
                @endforeach
            </div>
        @endforeach
        <p class="landing-note">Ini ilustrasi alur, bukan progres akun Anda. Pilih fase untuk menjelajah.</p>
    </div>
</section>
