@extends("layouts.app") @section("title", "Review Massal Entri") @section("content")
@php $reviewTokens = $reviewTokens ?? []; @endphp
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-page font-semibold">Review Massal Entri</h1> <a href="{{ route("logbook.index") }}"
            class="px-3 py-2 rounded-xl bg-bg-hover hover:bg-bg-hover text-sm">Lihat sebagai
            Dosen</a>
    </div> {{-- Filter --}} <form method="GET" action="{{ route("admin.entries") }}"
        class="bg-bg-surface rounded-xl border border-border p-4 flex flex-wrap gap-3 items-end">
        <div class="w-full sm:w-auto"> <label class="block text-xs text-text-secondary mb-1">Status</label> <select name="status"
                class="w-full sm:w-auto rounded-xl border border-border bg-bg-surface px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach (["draft" => "Draf", "submitted" => "Dikirim", "approved" => "Disetujui", "revisi" => "Revisi"] as $v => $l)
                    <option value="{{ $v }}" @selected(request("status") === $v)>{{ $l }}</option>
                @endforeach
            </select> </div>
        <div class="w-full sm:w-auto"> <label class="block text-xs text-text-secondary mb-1">Jenis</label> <select name="jenis"
                class="w-full sm:w-auto rounded-xl border border-border bg-bg-surface px-3 py-2 text-sm">
                <option value="">Semua</option>
                <option value="logbook" @selected(request("jenis") === "logbook")>Logbook</option>
                <option value="revisi" @selected(request("jenis") === "revisi")>Revisi</option>
            </select> </div>
        <div class="w-full sm:w-auto"> <label class="block text-xs text-text-secondary mb-1">Kata kunci</label> <input type="text"
                name="keyword" value="{{ request("keyword") }}" placeholder="Topik / nama / isi"
                class="w-full sm:w-auto rounded-xl border border-border bg-bg-surface px-3 py-2 text-sm"> </div>
        <div class="flex gap-2 w-full sm:w-auto"> <button
                class="flex-1 sm:flex-none px-4 py-2 rounded-xl bg-brand hover:bg-brand-hover text-on-accent text-sm">Cari</button> <a
                href="{{ route("admin.entries") }}"
                class="flex-1 sm:flex-none px-4 py-2 rounded-xl bg-bg-hover hover:bg-bg-hover text-sm text-center">Reset</a>
        </div>
    </form> {{-- Daftar entri dengan checkbox + bulk action --}} <form method="POST" action="{{ route("admin.bulk") }}" id="bulk-form"> @csrf <input
            type="hidden" name="action" value="" id="bulk-action"> <input
            type="hidden" name="feedback_dosen" value="" id="bulk-feedback">
        <div class="bg-bg-surface rounded-xl border border-border overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-text-secondary border-b border-border">
                        <th class="py-3 px-4"><input type="checkbox" id="select-all" class="bg-bg-surface"></th>
                        <th class="py-3 px-4">Mahasiswa</th>
                        <th class="py-3 px-4">Sesi</th>
                        <th class="py-3 px-4 table-col-jenis">Jenis</th>
                        <th class="py-3 px-4">Topik</th>
                        <th class="py-3 px-4 table-col-tanggal">Tanggal</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($entries as $entry)
                        <tr class="border-b border-border hover:bg-bg-panel hover:bg-bg-hover/50">
                            <td class="py-3 px-4"><input type="checkbox" name="ids[]" value="{{ $entry->id }}"
                                    class="row-check bg-bg-surface">
                                @if (isset($reviewTokens[$entry->id]))
                                    <input type="hidden" name="versions[{{ $entry->id }}]" value="{{ $reviewTokens[$entry->id] }}">
                                @endif
                            </td>
                            <td class="py-3 px-4">{{ $entry->mahasiswaTa?->mahasiswa?->name }}</td>
                            <td class="py-3 px-4">{{ $entry->jenis === "revisi" ? "—" : $entry->sesi_ke }}</td>
                            <td class="py-3 px-4 table-col-jenis">{{ ucfirst($entry->jenis) }}</td>
                            <td class="py-3 px-4">{{ $entry->topik ?? "Revisi" }}</td>
                            <td class="py-3 px-4 table-col-tanggal">{{ $entry->tanggal_bimbingan?->translatedFormat("d M Y") ?? "—" }}</td>
                            <td class="py-3 px-4">@include("partials.status-badge", ["status" => $entry->status])</td>
                            <td class="py-3 px-4"><a href="{{ route("logbook.show", $entry) }}"
                                    class="text-brand hover:underline">Detail</a></td>
                    </tr> @empty <tr>
                            <td colspan="8" class="py-4 px-4 text-text-secondary">Tidak ada entri yang cocok.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-2">{{ $entries->links() }}</div>
        <div class="mt-4 bg-bg-surface rounded-xl border border-border p-4 flex flex-wrap items-center gap-3"> <span
                class="text-sm text-text-secondary">Aksi massal untuk entri terpilih:</span> <button type="button"
                data-action="approve"
                class="bulk-btn px-3 py-2 rounded-xl bg-brand hover:bg-brand-hover text-on-accent text-sm">Setujui</button>
            <button type="button" data-action="revisi"
                class="bulk-btn px-3 py-2 rounded-xl bg-status-pending hover:bg-status-pending/90 text-on-accent text-sm">Tandai
                Revisi</button> <button type="button" data-action="delete"
                class="bulk-btn px-3 py-2 rounded-xl bg-status-danger hover:bg-status-danger/90 text-on-accent text-sm">Hapus</button>
        </div>
    </form>
    @php
        $bulkResults = session('bulk_review_results');
        $bulkStatusLabels = [
            'diproses' => 'Diproses',
            'diblokir' => 'Diblokir',
            'perlu_konfirmasi' => 'Perlu konfirmasi',
            'dilewati' => 'Dilewati',
        ];
    @endphp
    @if (is_array($bulkResults) && count($bulkResults) > 0)
        <section class="mt-4 bg-bg-surface rounded-xl border border-border p-4 space-y-3" aria-label="Hasil aksi massal" data-bulk-results>
            <h2 class="font-semibold text-text-primary">Hasil Aksi Massal</h2>
            <ul class="space-y-2">
                @foreach ($bulkResults as $bulkEntryId => $bulkResult)
                    @php
                        $bulkStatus = $bulkResult['status'] ?? 'dilewati';
                        $bulkLabel = $bulkStatusLabels[$bulkStatus] ?? $bulkStatus;
                    @endphp
                    <li class="rounded-xl border border-border p-3 text-sm" data-bulk-result="{{ (int) $bulkEntryId }}" data-bulk-status="{{ $bulkStatus }}">
                        <p class="font-semibold text-text-primary">
                            Entri #{{ (int) $bulkEntryId }}
                            @if (!empty($bulkResult['mahasiswa'])) · {{ $bulkResult['mahasiswa'] }} @endif
                            — {{ $bulkLabel }}
                        </p>
                        @if (!empty($bulkResult['alasan']))
                            <p class="mt-1 text-text-secondary">{{ $bulkResult['alasan'] }}</p>
                        @endif
                        @if (!empty($bulkResult['blocking_point_ids']))
                            <p class="mt-1 text-xs text-text-secondary">Poin penghalang: {{ implode(', ', array_map('intval', (array) $bulkResult['blocking_point_ids'])) }}</p>
                        @endif
                        @if (!empty($bulkResult['pending_point_ids']))
                            <p class="mt-1 text-xs text-text-secondary">Poin belum ditinjau/ditunda: {{ implode(', ', array_map('intval', (array) $bulkResult['pending_point_ids'])) }}</p>
                        @endif
                        @if ($bulkStatus === 'perlu_konfirmasi' && !empty($bulkResult['review_token']))
                            <form method="POST" action="{{ route('admin.bulk') }}" class="mt-2">
                                @csrf
                                <input type="hidden" name="action" value="approve">
                                <input type="hidden" name="ids[]" value="{{ (int) $bulkEntryId }}">
                                <input type="hidden" name="versions[{{ (int) $bulkEntryId }}]" value="{{ $bulkResult['review_token'] }}">
                                <input type="hidden" name="confirmations[{{ (int) $bulkEntryId }}]" value="1">
                                <button type="submit" class="px-3 py-2 rounded-xl bg-brand hover:bg-brand-hover text-on-accent text-sm">Konfirmasi Setujui Entri #{{ (int) $bulkEntryId }}</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
@endsection @section("scripts")
<script>
    document.getElementById('select-all').addEventListener('change', function(e) {
        document.querySelectorAll('.row-check').forEach(c => c.checked = e.target.checked);
    });
    document.querySelectorAll('.bulk-btn').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            var checked = document.querySelectorAll('.row-check:checked').length;
            if (!checked) {
                alert('Pilih minimal satu entri.');
                return;
            }
            var action = btn.dataset.action;
            if (action === 'delete' && !confirm('Hapus ' + checked + ' entri?')) return;
            if (action === 'revisi') {
                var feedback = prompt('Masukkan catatan revisi untuk entri terpilih (minimal 20 karakter):');
                if (!feedback || feedback.trim().length < 20) {
                    alert('Catatan revisi wajib diisi (minimal 20 karakter).');
                    return;
                }
                document.getElementById('bulk-feedback').value = feedback.trim();
            }
            document.getElementById('bulk-action').value = action;
            document.getElementById('bulk-form').submit();
        });
    });
</script>
@endsection
