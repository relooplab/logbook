{{-- Isian satu kartu perbaikan (dipakai loop statis di step 3 revisi/logbook). --}}
{{-- Variabel: $i (indeks baris), $row (nilai lama/prefill), $statusOptions. --}}
{{-- Opsional: $statusList (subset status), $commentOptions ([['id','text','label']])
    + $komentarSelect (revisi: komentar dosen dipilih dari daftar, tanpa teks
    bebas) untuk select komentar + prefill status otomatis. --}}
{{-- $rowAnotasiId / $rowAnotasiPage: anotasi mahasiswa sumber kartu (null = legacy). --}}
@php
    $komentarSelect = $komentarSelect ?? false;
    $komentarText = (string) ($row['komentar_dosen'] ?? '');
    $commentList = collect($commentOptions ?? []);
    $komentarMatched = $commentList->firstWhere('text', $komentarText);
    $komentarMatchedId = $komentarMatched['id'] ?? ($row['komentar_comment_id'] ?? null);
    $umumLabel = 'Umum / tidak merujuk komentar tertentu';
    $statusList = $statusList ?? $statusOptions;
    $rowAnotasiId = $rowAnotasiId ?? null;
    $rowAnotasiPage = $rowAnotasiPage ?? null;
@endphp
<input type="hidden" name="riwayat_perbaikan[{{ $i }}][anotasi_comment_id]" data-anotasi-id
    data-anotasi-page="{{ $rowAnotasiPage ?? '' }}" value="{{ $rowAnotasiId ?? '' }}">
@if ($komentarSelect)
    <div>
        <label class="mb-1 block text-xs text-text-secondary" for="riwayat-komentar-{{ $i }}">Komentar dosen <span class="text-status-pending">(wajib)</span></label>
        <input type="hidden" name="riwayat_perbaikan[{{ $i }}][komentar_comment_id]" data-komentar-id value="{{ $komentarMatchedId ?? '' }}">
        <select id="riwayat-komentar-{{ $i }}" data-komentar-select name="riwayat_perbaikan[{{ $i }}][komentar_dosen]" class="form-control">
            <option value="">— Pilih komentar —</option>
            @foreach ($commentList as $c)
                <option value="{{ $c['text'] }}" data-comment-id="{{ $c['id'] }}" @selected($komentarText === $c['text'])>{{ $c['label'] }}</option>
            @endforeach
            <option value="{{ $umumLabel }}" @selected($komentarText === $umumLabel)>{{ $umumLabel }}</option>
            @if ($komentarText !== '' && $komentarText !== $umumLabel && ! $komentarMatched)
                <option value="{{ $komentarText }}" selected>{{ $komentarText }} (lama)</option>
            @endif
        </select>
        @error("riwayat_perbaikan.{$i}.komentar_dosen")
            <p class="form-field-error">{{ $message }}</p>
        @enderror
    </div>
@else
<div>
    <label class="mb-1 block text-xs text-text-secondary" for="riwayat-komentar-{{ $i }}">Komentar dosen <span class="text-status-pending">(wajib)</span></label>
    <input type="text" id="riwayat-komentar-{{ $i }}" name="riwayat_perbaikan[{{ $i }}][komentar_dosen]"
        value="{{ $row['komentar_dosen'] ?? '' }}" placeholder="mis. Jelaskan dasar pemilihan metode" class="form-control">
    @error("riwayat_perbaikan.{$i}.komentar_dosen")
        <p class="form-field-error">{{ $message }}</p>
    @enderror
</div>
@endif
<div class="flex gap-3">
    <div class="w-[110px] shrink-0">
        <label class="mb-1 block text-xs text-text-secondary" for="riwayat-halaman-{{ $i }}">Halaman</label>
        <input type="text" id="riwayat-halaman-{{ $i }}" name="riwayat_perbaikan[{{ $i }}][halaman]"
            value="{{ $row['halaman'] ?? '' }}" placeholder="mis. Hal. 5" class="form-control">
        @error("riwayat_perbaikan.{$i}.halaman")
            <p class="form-field-error">{{ $message }}</p>
        @enderror
    </div>
    <div class="min-w-0 flex-1">
        <label class="mb-1 block text-xs text-text-secondary" for="riwayat-perbaikan-{{ $i }}">Perbaikan Anda</label>
        <textarea id="riwayat-perbaikan-{{ $i }}" name="riwayat_perbaikan[{{ $i }}][perbaikan]" rows="3"
            placeholder="mis. Menambah penjelasan metode di Hal. 5 paragraf 2" class="form-control">{{ $row['perbaikan'] ?? '' }}</textarea>
        @error("riwayat_perbaikan.{$i}.perbaikan")
            <p class="form-field-error">{{ $message }}</p>
        @enderror
    </div>
</div>
<div>
    <label class="mb-1 block text-xs text-text-secondary" for="riwayat-status-{{ $i }}">Status</label>
    <select id="riwayat-status-{{ $i }}" name="riwayat_perbaikan[{{ $i }}][status]" data-card-status class="form-control">
        <option value="">— Pilih —</option>
        @foreach ($statusList as $s)
            <option value="{{ $s }}" @selected(($row['status'] ?? '') === $s)>{{ $s }}</option>
        @endforeach
        @if (($row['status'] ?? '') !== '' && ! in_array($row['status'], $statusList, true))
            <option value="{{ $row['status'] }}" selected>{{ $row['status'] }} (pilih ulang)</option>
        @endif
    </select>
    @error("riwayat_perbaikan.{$i}.status")
        <p class="form-field-error">{{ $message }}</p>
    @enderror
</div>
