@if (! empty($googleDriveEnabled))
@php
    $driveConnection = $googleDriveConnection ?? null;
    $driveActive = $driveConnection !== null
        && $driveConnection->status === \App\Models\GoogleDriveConnection::STATUS_ACTIVE;
    $driveBroken = $driveConnection !== null && ! $driveActive;
@endphp
<div class="profile-workspace mt-6">
    <section class="card min-w-0 p-5 sm:p-6" aria-labelledby="google-drive-title">
        <h2 id="google-drive-title" class="flex items-center gap-2 font-heading font-semibold">
            <span class="material-symbols-outlined icon-md text-brand" aria-hidden="true">cloud_upload</span>
            Backup ke Google Drive
        </h2>

        @if ($driveConnection === null)
            <p class="mt-3 text-sm text-text-secondary">
                @if ($user->isDosen())
                    Salinan berkas Workspace Saya, Workspace mahasiswa bimbingan/uji, dan berkas Finalisasi yang sudah disetujui disimpan otomatis ke folder Logbook – Backup di Google Drive Anda — tersusun per mahasiswa.
                @else
                    Salinan berkas Workspace program Anda disimpan otomatis ke folder Logbook – Backup di Google Drive Anda.
                @endif
            </p>
            <p class="mt-3 text-sm text-text-secondary">
                Aplikasi hanya dapat mengakses berkas yang dibuatnya sendiri. Berkas yang dihapus di Logbook tetap ada di Drive.
                <a href="{{ route('privacy') }}" class="font-medium text-brand hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">Kebijakan Privasi</a>.
            </p>
            <div class="mt-5 flex flex-wrap gap-2">
                <a href="{{ route('google-drive.connect') }}"
                    class="btn-primary inline-flex items-center justify-center gap-2 px-4 py-2.5 text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
                    <span class="material-symbols-outlined icon-sm" aria-hidden="true">link</span>
                    Hubungkan Google Drive
                </a>
            </div>
        @else
            @if ($driveBroken)
                <p class="mt-3 inline-flex items-center gap-1.5 rounded-full bg-status-pending/10 px-3 py-1 text-xs font-semibold text-status-pending">
                    <span class="material-symbols-outlined icon-sm" aria-hidden="true">warning</span>
                    Koneksi terputus
                </p>
            @endif

            <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                <div class="min-w-0 rounded-control border border-border bg-bg-panel p-3">
                    <dt class="text-xs text-text-secondary">Akun Google</dt>
                    <dd class="mt-0.5 break-all font-medium text-text-primary">{{ $driveConnection->google_email }}</dd>
                </div>
                <div class="min-w-0 rounded-control border border-border bg-bg-panel p-3">
                    <dt class="text-xs text-text-secondary">Berkas tersinkron</dt>
                    <dd class="mt-0.5 font-medium text-text-primary">{{ $googleDriveFileCount }} berkas tersinkron</dd>
                </div>
                <div class="min-w-0 rounded-control border border-border bg-bg-panel p-3 sm:col-span-2">
                    <dt class="text-xs text-text-secondary">Terakhir</dt>
                    <dd class="mt-0.5 text-text-primary">
                        @if ($driveConnection->last_synced_at)
                            Backup terakhir: {{ $driveConnection->last_synced_at->diffForHumans() }}
                        @else
                            Menunggu backup pertama…
                        @endif
                    </dd>
                </div>
            </dl>

            @if ($driveConnection->last_error)
                <p class="mt-3 break-words rounded-control border border-status-danger/30 bg-status-danger/10 p-3 text-xs text-status-danger">
                    {{ $driveConnection->last_error }}
                </p>
            @endif

            <div class="mt-5 flex flex-wrap items-center gap-2">
                @if ($driveActive)
                    <form method="POST" action="{{ route('google-drive.sync') }}">
                        @csrf
                        <button type="submit"
                            class="btn-primary inline-flex items-center justify-center gap-2 px-4 py-2.5 text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
                            <span class="material-symbols-outlined icon-sm" aria-hidden="true">sync</span>
                            Backup sekarang
                        </button>
                    </form>
                @else
                    <a href="{{ route('google-drive.connect') }}"
                        class="btn-primary inline-flex items-center justify-center gap-2 px-4 py-2.5 text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
                        <span class="material-symbols-outlined icon-sm" aria-hidden="true">link</span>
                        Hubungkan ulang
                    </a>
                @endif

                <form method="POST" action="{{ route('google-drive.disconnect') }}"
                    onsubmit="return confirm('Putuskan Google Drive? Backup berhenti; berkas yang sudah ada di Drive tetap tersimpan.');">
                    @csrf
                    @method('DELETE')
                    <button type="submit"
                        class="btn-ghost inline-flex items-center justify-center gap-2 px-4 py-2.5 text-sm font-medium focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">
                        <span class="material-symbols-outlined icon-sm" aria-hidden="true">link_off</span>
                        Putuskan
                    </button>
                </form>
            </div>

            <p class="mt-4 text-xs text-text-secondary">
                Aplikasi hanya dapat mengakses berkas yang dibuatnya sendiri. Berkas yang dihapus di Logbook tetap ada di Drive.
                <a href="{{ route('privacy') }}" class="font-medium text-brand hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">Kebijakan Privasi</a>.
            </p>
        @endif
    </section>
</div>
@endif
