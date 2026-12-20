@extends('layouts.app')

@section('title', 'Antrean Review Bahan')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="font-heading font-bold text-2xl text-text-primary">Antrean Review Bahan</h1>
            <p class="text-sm text-text-secondary mt-0.5">Bahan mahasiswa yang belum Anda tinjau. Anda tetap dapat mengakses dashboard kapan saja.</p>
        </div>
        <a href="{{ route('dashboard') }}" class="px-4 py-2 rounded-xl bg-brand text-[#0b1420] text-sm font-medium hover:opacity-90">← Ke Dashboard</a>
    </div>

    {{-- Logbook / Revisi --}}
    <div class="card p-6">
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-heading font-semibold text-text-primary">Logbook & Revisi menunggu ({{ $logbook->count() }})</h2>
            <a href="{{ route('quick-review.index') }}" class="text-sm text-brand hover:underline">Review Cepat →</a>
        </div>

        @if ($logbook->isEmpty())
            <div class="px-4 py-8 rounded-xl bg-bg-panel border border-border text-center text-text-secondary">
                <span class="material-symbols-outlined icon-lg mb-2 text-text-secondary/50">task_alt</span>
                <p>Tidak ada logbook/revisi yang menunggu.</p>
            </div>
        @else
            @php
                $__batch = $batchPreview ?? ['summary' => ['siap' => 0, 'perlu_konfirmasi' => 0, 'terblokir' => 0, 'dilewati' => 0], 'entries' => []];
                $__bs = $__batch['summary'] ?? [];
                $__batchText = (int) ($__bs['siap'] ?? 0).' siap · '.(int) ($__bs['perlu_konfirmasi'] ?? 0).' perlu konfirmasi · '
                    .(int) ($__bs['terblokir'] ?? 0).' terblokir · '.(int) ($__bs['dilewati'] ?? 0).' dilewati';
            @endphp
            <form method="POST" action="{{ route('materials-review.bulk') }}" id="bulk-logbook">
                @csrf

                {{-- Bar aksi massal --}}
                <div class="mb-3 flex flex-wrap items-center gap-2 rounded-xl border border-border bg-bg-panel px-3 py-2">
                    <label class="inline-flex items-center gap-2 text-xs text-text-secondary cursor-pointer">
                        <input type="checkbox" id="pilih-semua"
                               class="rounded border-border bg-bg-surface text-brand focus:ring-brand">
                        Pilih semua
                    </label>
                    <span class="text-xs text-text-secondary" id="jumlah-terpilih">0 dipilih</span>
                    <span class="text-xs font-semibold text-text-primary" id="batch-preview-summary" role="status" aria-live="polite">{{ $__batchText }}</span>
                    <div class="ml-auto flex flex-wrap items-center gap-2">
                        <input type="text" name="archive_reason" maxlength="500"
                               placeholder="Alasan arsip (opsional)"
                               class="rounded-lg border border-border bg-bg-surface px-2 py-1 text-xs text-text-primary placeholder:text-text-secondary/70">
                        <button type="submit" name="aksi" value="approve" data-batch-action="approve"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-status-success/15 px-3 py-1.5 text-xs font-semibold text-status-success hover:bg-status-success/25 disabled:opacity-40">
                            <span class="material-symbols-outlined icon-sm">task_alt</span> Setujui
                        </button>
                        <button type="submit" name="aksi" value="revisi" data-batch-action="revisi"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-status-pending/50 bg-status-pending/10 px-3 py-1.5 text-xs font-semibold text-status-pending hover:bg-status-pending/20 disabled:opacity-40">
                            <span class="material-symbols-outlined icon-sm">undo</span> Minta Revisi
                        </button>
                        <button type="submit" name="aksi" value="archive" data-batch-action="archive"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-border px-3 py-1.5 text-xs font-medium text-text-secondary hover:bg-bg-hover disabled:opacity-40">
                            <span class="material-symbols-outlined icon-sm">archive</span> Arsipkan
                        </button>
                    </div>
                </div>

                {{-- Dialog konfirmasi eksplisit (menyebut entri terdampak, bukan izin umum). --}}
                <div id="batch-confirm-dialog" class="hidden mb-3 rounded-xl border border-brand/40 bg-bg-panel p-3" role="dialog" aria-modal="true" aria-labelledby="batch-dialog-title" data-batch-dialog>
                    <h3 id="batch-dialog-title" class="font-heading text-sm font-semibold text-text-primary">Konfirmasi aksi massal</h3>
                    <p id="batch-dialog-text" class="mt-1 text-xs text-text-secondary"></p>
                    <ul id="batch-dialog-list" class="mt-1 list-disc pl-5 text-xs text-text-secondary"></ul>
                    <label for="bulk-feedback" class="mt-2 block text-xs text-status-secondary">Pesan revisi untuk mahasiswa (wajib, min. 20 huruf)</label>
                    <textarea id="bulk-feedback" name="feedback_dosen" rows="3" maxlength="5000"
                              placeholder="Tulis pesan revisi bila memilih Minta Revisi…"
                              class="mt-1 w-full rounded-lg border border-border bg-bg-surface px-2 py-1.5 text-xs text-text-primary"></textarea>
                    <p id="batch-dialog-error" class="hidden mt-1 text-xs text-status-danger" role="alert"></p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <button type="button" id="batch-confirm-ok" class="rounded-xl bg-brand px-3 py-1.5 text-xs font-semibold text-white">Ya, lanjutkan</button>
                        <button type="button" id="batch-confirm-cancel" class="rounded-xl bg-bg-surface px-3 py-1.5 text-xs font-semibold">Batal</button>
                    </div>
                </div>
                <div id="batch-confirm-hidden" hidden></div>
                <script type="application/json" id="review-batch-config">{!! json_encode($batchConfig ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>

                <div class="divide-y divide-border border border-border rounded-xl overflow-hidden">
                    @foreach ($logbook as $entry)
                        @php
                            $dikirim = $entry->submitted_at ?? $entry->created_at;
                        @endphp
                        <div class="px-4 py-3 flex flex-wrap items-center gap-3 bg-bg-surface">
                            <input type="checkbox" name="ids[]" value="{{ $entry->id }}"
                                   class="baris-pilih rounded border-border bg-bg-surface text-brand focus:ring-brand"
                                   aria-label="Pilih entri {{ $entry->id }}">
                            <span class="text-2xl">{{ $entry->jenis === 'revisi' ? '↩' : '📝' }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="font-medium text-text-primary">@include('logbook.partials.student-identity', ['entry' => $entry])</p>
                                <p class="text-xs text-text-secondary">{{ $entry->jenis === 'revisi' ? 'Revisi' : 'Logbook sesi '.$entry->sesi_ke }} · {{ $entry->topik ?: '' }}</p>
                                <p class="text-[11px] text-text-secondary mt-0.5">
                                    <span class="material-symbols-outlined" style="font-size:12px;vertical-align:-2px">schedule</span>
                                    Dikirim {{ $dikirim?->translatedFormat('d M Y H:i') ?? '—' }}
                                    @if ($dikirim)
                                        <span class="text-text-secondary/70">({{ $dikirim->locale('id')->diffForHumans() }})</span>
                                    @endif
                                </p>
                            </div>
                            @if (($draftEntryIds ?? collect())->contains($entry->id))
                                <span class="badge badge-draft" title="Draf keputusan tersimpan">Draf</span>
                            @endif
                            @if (($unreadEntryIds ?? collect())->contains($entry->id))
                                <span class="badge badge-info" title="Ada aktivitas belum dibaca pada entri ini">Baru</span>
                            @endif
                            @if ($entry->review_opened_by && (int) $entry->review_opened_by !== (int) auth()->id() && $entry->reviewOpener)
                                <span class="badge badge-neutral" title="Dibuka {{ $entry->reviewOpener->name }} {{ $entry->review_opened_at?->diffForHumans() ?? '' }} — koordinasi agar keputusan tidak ganda">Dibuka {{ \Illuminate\Support\Str::limit($entry->reviewOpener->name, 14) }}</span>
                            @endif
                            <a href="{{ route('logbook.show', $entry) }}" class="px-3 py-1.5 rounded-xl bg-brand text-[#0b1420] text-xs font-medium hover:opacity-90">Tinjau →</a>
                        </div>
                    @endforeach
                </div>
            </form>

            <script>
                (function () {
                    const form = document.getElementById('bulk-logbook');
                    if (! form) return;
                    const semua = document.getElementById('pilih-semua');
                    const baris = Array.from(form.querySelectorAll('.baris-pilih'));
                    const label = document.getElementById('jumlah-terpilih');

                    function sync() {
                        const n = baris.filter(c => c.checked).length;
                        label.textContent = n + ' dipilih';
                        semua.checked = n > 0 && n === baris.length;
                        semua.indeterminate = n > 0 && n < baris.length;
                        form.querySelectorAll('button[name="aksi"]').forEach(b => { b.disabled = n === 0; });
                    }

                    semua?.addEventListener('change', () => {
                        baris.forEach(c => { c.checked = semua.checked; });
                        sync();
                    });
                    baris.forEach(c => c.addEventListener('change', sync));
                    sync();
                })();

                function confirmBulk(pesan) {
                    const n = document.querySelectorAll('#bulk-logbook .baris-pilih:checked').length;
                    if (n === 0) return false;
                    return confirm(pesan + ' (' + n + ' entri)');
                }
            </script>
        @endif
    </div>

    {{-- Seminar / Sidang --}}
    <div class="card p-6">
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-heading font-semibold text-text-primary">Bahan Seminar / Sidang belum dibaca ({{ $seminar->count() }})</h2>
        </div>

        @if ($seminar->isEmpty())
            <div class="px-4 py-8 rounded-xl bg-bg-panel border border-border text-center text-text-secondary">
                <span class="material-symbols-outlined icon-lg mb-2 text-text-secondary/50">mark_email_read</span>
                <p>Semua bahan seminar/sidang sudah dibaca.</p>
            </div>
        @else
            <div class="divide-y divide-border border border-border rounded-xl overflow-hidden">
                @foreach ($seminar as $sub)
                    <div class="px-4 py-3 flex flex-wrap items-center gap-3 bg-bg-surface">
                        <span class="text-2xl">📄</span>
                        <div class="min-w-0 flex-1">
                            <p class="font-medium text-text-primary">@include('seminar-submission.partials.student-identity', ['submission' => $sub])</p>
                            <p class="text-xs text-text-secondary">{{ $sub->jenisLabel() }} · jadwal {{ optional($sub->tanggal)->translatedFormat('d M Y') ?: '—' }}</p>
                            <p class="text-[11px] text-text-secondary mt-0.5">
                                <span class="material-symbols-outlined" style="font-size:12px;vertical-align:-2px">schedule</span>
                                Dikirim {{ $sub->created_at?->translatedFormat('d M Y H:i') ?? '—' }}
                                @if ($sub->created_at)
                                    <span class="text-text-secondary/70">({{ $sub->created_at->locale('id')->diffForHumans() }})</span>
                                @endif
                            </p>
                        </div>
                        <a href="{{ route('seminar-submission.show', $sub) }}" class="px-3 py-1.5 rounded-xl bg-brand text-[#0b1420] text-xs font-medium hover:opacity-90">Baca & Tandai Dibaca →</a>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
@vite(['resources/js/review-batch.js'])
@endsection
