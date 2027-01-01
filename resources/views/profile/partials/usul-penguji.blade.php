@php
    // Permintaan untuk program ini.
    $reqPending = $pendingRequests->firstWhere('mahasiswa_ta_id', $program->id);
    $reqHistory = $historyRequests->where('mahasiswa_ta_id', $program->id)->first();
    $pengujiPenuh = $program->penguji_1_id && $program->penguji_2_id;
    $selectCls = 'w-full min-w-0 rounded-control border border-border bg-bg-surface px-3 py-2.5 text-sm text-text-primary focus:outline-none focus:ring-2 focus:ring-brand/40';
@endphp

<div class="mt-5 border-t border-border pt-5">
    @unless ($pengujiPenuh && ! $reqPending)
        <h3 class="text-sm font-semibold text-text-primary">Usulkan Dosen Penguji</h3>
        <p class="mt-1 text-xs text-text-secondary">Perlu persetujuan semua dosen terkait sebelum ditetapkan.</p>
    @endunless
    @if ($reqPending)
        <div class="mt-3 rounded-control border border-status-pending/30 bg-status-pending/10 px-4 py-3 text-sm">
            <p class="font-semibold text-text-primary">Permintaan penguji menunggu persetujuan</p>
            <p class="mt-0.5 text-text-secondary">
                Diusulkan: <span class="font-medium text-text-primary">{{ $reqPending->proposedDosen?->name }}</span>
                ({{ $reqPending->proposed_role === 'penguji_1' ? 'Penguji 1' : 'Penguji 2' }}).
                Menunggu persetujuan semua dosen terkait.
            </p>
        </div>
    @elseif ($reqHistory && $reqHistory->status === 'rejected')
        <div class="mt-3 rounded-control border border-status-danger/30 bg-status-danger/10 px-4 py-3 text-sm">
            <p class="font-semibold text-text-primary">Permintaan penguji ditolak</p>
            <p class="mt-0.5 text-text-secondary">Diusulkan: {{ $reqHistory->proposedDosen?->name }} — Alasan: {{ $reqHistory->alasan_tolak ?: '—' }}</p>
        </div>
    @endif

    @if (! $reqPending && ! $pengujiPenuh)
        <form method="POST" action="{{ route('profile.profil-akademik.penguji') }}" class="mt-3">
            @csrf
            <input type="hidden" name="mahasiswa_ta_id" value="{{ $program->id }}">
            <div class="flex flex-col gap-2 sm:flex-row">
                <div class="min-w-0 flex-1">
                    <label for="proposed-dosen-{{ $program->id }}" class="sr-only">Pilih dosen penguji untuk {{ $program->jenisLabel() }}</label>
                    <select id="proposed-dosen-{{ $program->id }}" name="proposed_dosen_id" required class="{{ $selectCls }}">
                        <option value="">— Pilih dosen —</option>
                        @foreach ($dosenList as $dosen)
                            <option value="{{ $dosen->id }}">{{ $dosen->name }} ({{ $dosen->nidn ?: '—' }})</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="btn-primary whitespace-nowrap px-4 py-2.5 text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">Usulkan Penguji</button>
            </div>
        </form>
    @elseif ($pengujiPenuh && ! $reqPending)
        <p class="text-xs leading-5 text-text-secondary">Penguji 1 &amp; 2 sudah terisi. Untuk mengganti, silakan hubungi pembimbing Anda.</p>
    @endif
</div>
