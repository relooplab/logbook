@extends('layouts.app')

@section('title', 'Detail Entri')

@section('content')
@php
    $user = auth()->user();
    $program = $logbook->mahasiswaTa;
    $owner = $user->isMahasiswa() && $logbook->mahasiswaTa?->isMember($user);
    $studentRequests = $studentRequests ?? [];
    $hasStudentRequests = ! empty($studentRequests);
    $canSendRepair = $owner && ! $logbook->isLockedByActiveRevision()
        && ($logbook->status === 'revisi' || $logbook->needsFollowUpAnswer());
    $studentRevisionDetail = $owner && $logbook->jenis === 'logbook' && $logbook->status === 'revisi';
    $repairUrl = $canSendRepair ? route('logbook.create-revisi', ['parent_entry_id' => $logbook->id, 'program' => $program?->jenis]) : null;
    $canReview = $user->can('review', $logbook);
    $canReopen = $user->can('reopen', $logbook);
    $reviewToken = $reviewToken ?? null;
    $isDosenViewer = $user->isDosen() && ! $user->isAdmin();
    $visibleRevisionChildren = $isDosenViewer
        ? $logbook->revisionChildren->reject(fn ($child) => $child->isUnsentDraft())->values()
        : $logbook->revisionChildren;
    $visibleParentEntry = $logbook->parentEntry
        && (! $isDosenViewer || ! $logbook->parentEntry->isUnsentDraft());
    $chatRecipient = $user->isMahasiswa() ? $logbook->reviewDosen() : $logbook->mahasiswaTa?->mahasiswa;
    $canDiscuss = $logbook->mahasiswaTa && $chatRecipient && $chatRecipient->id !== $user->id
        && (($user->isMahasiswa() && $logbook->mahasiswaTa->user_id === $user->id)
            || ($user->isDosen() && ($logbook->mahasiswaTa->isPembimbing($user) || $logbook->mahasiswaTa->isPenguji($user))));

    // Navigasi "Kembali" konteks-sensitif pada halaman detail entri.
    if ($visibleParentEntry) {
        // Entri ini adalah revisi yang menjawab entri induk → kembali ke sesi sebelumnya.
        $backUrl = route('logbook.show', $logbook->parentEntry);
        $backLabel = '← Lihat entri induk (sesi sebelumnya)';
    } elseif ($visibleRevisionChildren->count() === 1) {
        // Entri ini adalah induk dari tepat satu revisi berikutnya (umumnya dosen
        // datang dari sini) → kembali ke revisi tersebut.
        $child = $visibleRevisionChildren->first();
        $backUrl = route('logbook.show', $child);
        $backLabel = '← Kembali ke ' . ($child->revision_round ? 'Revisi ke-' . $child->revision_round : 'Revisi');
    } else {
        // Entri berdiri sendiri → kembali ke daftar logbook.
        $backUrl = route('logbook.index', array_filter(['program' => $logbook->mahasiswaTa?->jenis]));
        $backLabel = '← Kembali ke Logbook';
    }
@endphp

<div class="detail-workspace space-y-6">
    @if ($studentRevisionDetail)
        <header class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                <a href="{{ $backUrl }}" class="inline-flex min-h-11 items-center rounded-lg text-sm font-semibold text-brand hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">{{ $backLabel }}</a>
                @if ($canDiscuss)
                    <a href="{{ route('chat.start', ['user' => $chatRecipient->id, 'ta' => $logbook->mahasiswa_ta_id, 'entry' => $logbook->id]) }}" class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-border px-3 text-sm font-medium text-brand hover:bg-bg-hover focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand"><span class="material-symbols-outlined icon-sm" aria-hidden="true">chat</span> Diskusikan entri ini</a>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <p class="w-full text-[11px] font-semibold uppercase tracking-[0.18em] text-text-secondary sm:w-auto">Logbook / {{ $program?->isKp() ? 'Kerja Praktik' : 'Tugas Akhir' }} / Sesi {{ $logbook->sesi_ke }}</p>
                @include('partials.status-badge', ['status' => $logbook->status])
            </div>
            <div class="space-y-1">
                <h1 class="font-heading text-2xl font-bold tracking-tight text-text-primary sm:text-3xl">{{ $logbook->topik ?: 'Perbaikan laporan '.($program?->isKp() ? 'Kerja Praktik' : 'Tugas Akhir') }}</h1>
                <p class="text-sm text-text-secondary break-words">{{ $logbook->reviewDosen()?->name ?? $logbook->dosen?->name ?? 'Dosen' }}@if ($logbook->tanggal_tampil) · {{ $logbook->tanggal_tampil->translatedFormat('d M Y') }}@endif</p>
            </div>
        </header>
        @if ($canSendRepair && ! $hasStudentRequests)
            <section data-student-revision-banner aria-label="Tindak lanjut revisi" class="flex flex-col gap-4 rounded-2xl border border-status-pending/40 bg-status-pending/10 p-4 sm:p-5 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex min-w-0 items-start gap-3">
                    <span class="material-symbols-outlined icon-md mt-0.5 shrink-0 text-text-primary" aria-hidden="true">assignment_late</span>
                    <div class="min-w-0">
                        <h2 class="font-heading text-base font-semibold text-text-primary">Tindak Lanjut Revisi</h2>
                        <p class="mt-1 text-sm text-text-secondary">Periksa Pesan Dosen dan dokumen yang tersedia, lalu buka formulir perbaikan.</p>
                    </div>
                </div>
                <a href="{{ $repairUrl }}" class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-brand px-4 text-center text-sm font-semibold text-[#0b1420] hover:opacity-90 focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">
                    Kirim Perbaikan <span class="material-symbols-outlined icon-sm" aria-hidden="true">arrow_forward</span>
                </a>
            </section>
        @endif
    @else
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="font-heading font-bold text-2xl text-text-primary">{{ $logbook->jenis === 'revisi' ? 'Revisi' : 'Sesi '.$logbook->sesi_ke }}</h1>
            <p class="text-sm text-text-secondary mt-1">{{ $logbook->jenis === 'revisi' ? 'Review revisi mahasiswa dan berikan keputusan.' : 'Detail logbook bimbingan dan tindak lanjutnya.' }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($canDiscuss)
                <a href="{{ route('chat.start', ['user' => $chatRecipient->id, 'ta' => $logbook->mahasiswa_ta_id, 'entry' => $logbook->id]) }}" class="inline-flex items-center gap-2 rounded-xl border border-brand/40 bg-brand/10 px-4 py-2 text-sm font-medium text-brand hover:bg-brand/20">Diskusikan entri ini</a>
            @endif
            <a href="{{ $logbook->jenis === 'revisi' ? route('logbook.index', array_filter(['program' => $logbook->mahasiswaTa?->jenis])) : $backUrl }}" class="px-4 py-2 rounded-xl bg-bg-hover text-text-primary text-sm font-medium hover:bg-border">{{ $logbook->jenis === 'revisi' ? '← Kembali ke Logbook' : $backLabel }}</a>
        </div>
    </div>

    @endif

    @include('logbook.partials.review.workspace', ['reviewWorkspace' => $reviewWorkspace ?? null])

    <div class="detail-workspace-grid detail-workspace-grid--balanced{{ $studentRevisionDetail ? ' detail-workspace-grid--student-revision' : '' }}">
    <div class="space-y-4 min-w-0">
    <div class="space-y-5">

        @if ($studentRevisionDetail && $hasStudentRequests)
            @include('logbook.partials.review.revision-request-card', [
                'requests' => $studentRequests,
                'pdfViewerUrl' => route('logbook.pdf-viewer', $logbook),
                'bannerAttr' => true,
                'showCta' => $canSendRepair,
                'repairUrl' => $repairUrl,
            ])
        @else
            @include('logbook.partials.review.summary', ['logbook' => $logbook, 'studentDetailUi' => $studentRevisionDetail])
        @endif
        @if (($otherPendingRevisions ?? collect())->isNotEmpty())
            @php $canReviewOther = auth()->user()->can('review', $logbook); @endphp
            <div class="rounded-xl border border-status-pending/40 bg-status-pending/10 p-4 text-sm" role="alert">
                <p class="font-semibold text-text-primary">Ada {{ ($otherPendingRevisions ?? collect())->count() }} revisi lain yang belum selesai</p>
                <ul class="mt-2 space-y-1 text-text-secondary">
                    @foreach ($otherPendingRevisions->take(3) as $pending)
                        <li>
                            <a href="{{ route('logbook.show', $pending) }}" class="text-brand hover:underline">{{ $pending->shortTitle() }}</a>
                        </li>
                    @endforeach
                </ul>
                @if ($canReviewOther)
                    <p class="mt-2 text-text-secondary">Lihat dulu sebelum menilai entri ini.</p>
                @else
                    <p class="mt-2 text-text-secondary">Selesaikan lewat halaman Kirim Perbaikan.</p>
                @endif
            </div>
        @endif
        @include('logbook.partials.review.thread', ['logbook' => $logbook])
        @include('logbook.partials.review.feedback', ['logbook' => $logbook])
        @include('logbook.partials.review.notes', ['logbook' => $logbook, 'studentDetailUi' => $studentRevisionDetail, 'compactNotes' => $studentRevisionDetail && $hasStudentRequests])
        @include('logbook.partials.review.context', ['logbook' => $logbook, 'useFeedbackButtons' => $canReview && $logbook->status === 'submitted' && empty($reviewWorkspace), 'lastFeedback' => $lastFeedback ?? null])
        @if ($studentRevisionDetail && $hasStudentRequests)
            @include('logbook.partials.review.summary', ['logbook' => $logbook, 'studentDetailUi' => $studentRevisionDetail])
        @endif

    </div>
    </div>

    {{-- ===== Kolom kanan: aksi (sticky) ===== --}}
    <aside class="detail-workspace-panel space-y-4" aria-label="Dokumen dan tindakan">
        @include('logbook.partials.review.mini', ['logbook' => $logbook])
        @if ($studentRevisionDetail)
            @include('logbook.partials.review.actions', ['logbook' => $logbook, 'studentDetailUi' => true])
            @include('logbook.partials.review.documents', ['logbook' => $logbook, 'studentDetailUi' => true])
        @else
            @include('logbook.partials.review.documents', ['logbook' => $logbook])
            @include('logbook.partials.review.actions', ['logbook' => $logbook])
        @endif
        @if ($owner && $logbook->isEditable())
            <div class="card p-5 space-y-2">
                <h2 class="font-heading font-semibold text-text-primary mb-1">Tindakan</h2>
                <a href="{{ route('logbook.edit', $logbook) }}" class="block text-center px-4 py-2 rounded-xl bg-bg-hover text-text-primary text-sm font-medium hover:bg-border">Edit</a>
                <form method="POST" action="{{ route('logbook.submit', $logbook) }}">
                    @csrf
                    <button type="submit" class="w-full px-4 py-2 rounded-xl bg-brand text-[#0b1420] text-sm font-medium hover:opacity-90">Kirim</button>
                </form>
                <form method="POST" action="{{ route('logbook.destroy', $logbook) }}"
                    onsubmit="return confirm('Hapus entri ini? Tindakan tidak dapat dibatalkan.');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="w-full px-4 py-2 rounded-xl bg-status-danger/10 text-status-danger text-sm font-medium hover:bg-status-danger/20">Hapus</button>
                </form>
            </div>
        @endif

        @if ($canSendRepair && ! $studentRevisionDetail)
            <a href="{{ $repairUrl }}" class="block text-center px-4 py-2 rounded-xl bg-brand text-[#0b1420] text-sm font-medium hover:opacity-90">Kirim Perbaikan</a>
        @endif

        @if ($logbook->status === \App\Models\LogbookEntry::STATUS_ARCHIVED)
            <section class="card p-5 space-y-2" aria-label="Informasi arsip">
                <h2 class="font-heading font-semibold text-text-primary">Entri Diarsipkan</h2>
                @if ($logbook->archive_reason)<p class="text-sm text-text-secondary">Catatan: {{ $logbook->archive_reason }}</p>@endif
                @if ($logbook->archived_at)<p class="text-xs text-text-secondary">Diarsipkan {{ $logbook->archived_at->translatedFormat('d M Y H:i') }}</p>@endif
            </section>
        @endif

        @if ($canReview && $logbook->status === 'submitted')
            @if (!empty($reviewWorkspace))<noscript>@endif
            @include('logbook.partials.review.decision', ['logbook' => $logbook,
                'approveUrl' => route('logbook.approve', $logbook),
                'revisiUrl' => route('logbook.request-revisi', $logbook),
                'archiveUrl' => route('logbook.archive', $logbook),
                'templates' => $templates ?? null,
                'buildUrl' => route('quick-review.build-feedback', $logbook),
                'lastFeedback' => $lastFeedback ?? null,
                'reviewDraft' => $reviewDraft ?? null,
                'useButtons' => false,
                'submitLabel' => 'Simpan Keputusan',
                'detailUrl' => null,
                'pdfOpened' => $logbook->review_opened_at || (!$logbook->lampiran_path && !$logbook->catatan_perbaikan_path) ? '1' : '0',
                'reviewToken' => $reviewToken ?? null])
            @if (!empty($reviewWorkspace))</noscript>@endif
        @elseif (!empty($reviewDraft))
            <section class="card p-5 space-y-3" aria-label="Draf keputusan tersimpan">
                <h2 class="font-heading font-semibold text-text-primary">Draf Keputusan</h2>
                <p class="text-sm text-text-secondary">Entri sudah diputuskan — draf Anda tidak terkirim.</p>
                <form method="POST" action="{{ route('review-drafts.destroy', $logbook) }}" data-orphan-draft-form
                    onsubmit="return confirm('Buang draf keputusan ini?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="w-full px-4 py-2 rounded-xl bg-status-danger/10 text-status-danger text-sm font-medium hover:bg-status-danger/20">Buang Draf</button>
                </form>
            </section>
            <script>
                (function () {
                    var f = document.querySelector('[data-orphan-draft-form]');
                    if (!f) return;
                    f.addEventListener('submit', function (e) {
                        e.preventDefault();
                        fetch(f.action, {method: 'DELETE', headers: {'X-CSRF-TOKEN': f.querySelector('input[name="_token"]').value, 'Accept': 'application/json'}, credentials: 'same-origin'})
                            .then(function () { window.location.reload(); })
                            .catch(function () { window.alert('Gagal membuang draf. Coba lagi.'); });
                    });
                })();
            </script>
        @endif

        @if ($canReopen && $logbook->status === 'approved')
            <div class="card p-5 space-y-4">
                <h2 class="font-heading font-semibold text-text-primary">Buka Kembali Persetujuan</h2>
                <div class="px-4 py-3 rounded-xl bg-status-pending/10 border border-status-pending/20 text-sm text-text-secondary">
                    Entri ini sudah disetujui. Jika ternyata masih perlu perbaikan, batalkan persetujuan atau minta revisi kembali ke mahasiswa.
                </div>
                <form method="POST" action="{{ route('logbook.reopen', $logbook) }}"
                    onsubmit="return confirm('Batalkan persetujuan? Entri akan kembali menunggu review.');">
                    @csrf
                    @if (!empty($reviewToken))
                        <input type="hidden" name="review_token" value="{{ $reviewToken }}">
                    @endif
                    <button type="submit" class="w-full px-4 py-2 rounded-xl bg-bg-hover text-text-primary text-sm font-medium hover:bg-border">Batalkan Persetujuan → Menunggu Review</button>
                </form>
                <form method="POST" action="{{ route('logbook.reopen-revisi', $logbook) }}" class="space-y-2"
                    onsubmit="return confirm('Minta revisi kembali ke mahasiswa dengan feedback ini?');">
                    @csrf
                    @if (!empty($reviewToken))
                        <input type="hidden" name="review_token" value="{{ $reviewToken }}">
                    @endif
                    <textarea name="feedback_dosen" rows="3" required minlength="20" placeholder="Feedback revisi lanjutan wajib diisi (minimal 20 karakter)..."
                        class="w-full rounded-xl border border-border bg-bg-surface px-3.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-brand/40">{{ old('feedback_dosen') }}</textarea>
                    @error('feedback_dosen')
                        <p class="text-status-danger text-xs">{{ $message }}</p>
                    @enderror
                    <button type="submit" class="w-full px-4 py-2 rounded-xl bg-status-danger/10 text-status-danger text-sm font-medium hover:bg-status-danger/20">Minta Revisi Kembali</button>
                </form>
            </div>
        @endif
    </aside>
    </div>
</div>
@endsection

@section('scripts')
@if (!empty($reviewWorkspace))
    @vite(['resources/js/review-workspace.jsx'])
@endif
@include('logbook.partials.review.actions-script', ['logbook' => $logbook])
@if (!empty($reviewWorkspace))<noscript>@endif
@include('logbook.partials.review.decision-script')
@if (!empty($reviewWorkspace))</noscript>@endif
@endsection
