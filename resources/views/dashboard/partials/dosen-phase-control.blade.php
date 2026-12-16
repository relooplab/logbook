@if ($user->isDosen() && ($ta->isPembimbing($user) || $ta->isPenguji($user)))
    @php
        $faseInputId = 'fase-'.$ta->id.'-'.$controlId;
        $catatanInputId = 'catatan-'.$ta->id.'-'.$controlId;
    @endphp
    <form method="POST" action="{{ route($ta->isKp() ? 'mahasiswa-kp.fase' : 'mahasiswa-ta.fase', $ta) }}" class="flex min-w-0 flex-wrap items-center gap-1" data-fase-form onsubmit="return confirm('Ubah fase mahasiswa ini menjadi ' + this.elements.fase.options[this.elements.fase.selectedIndex].text + '?')">
        @csrf
        <label class="sr-only" for="{{ $faseInputId }}">Fase {{ $ta->mahasiswa?->name }} ({{ $ta->jenisLabel() }})</label>
        <select id="{{ $faseInputId }}" name="fase" data-final-fase="{{ $ta->finalFaseKey() }}" class="min-w-0 max-w-full flex-1 rounded-control border border-border bg-bg-surface px-2 py-1.5 text-xs text-text-primary focus:outline-none focus:ring-2 focus:ring-brand/40">
            @foreach ($naming->faseLabels($ta) as $phaseKey => $phaseLabel)
                <option value="{{ $phaseKey }}" @selected(old('fase', $ta->fase) === $phaseKey)>{{ $phaseLabel }}</option>
            @endforeach
        </select>
        <div class="w-full basis-full" data-fase-catatan>
            <label class="sr-only" for="{{ $catatanInputId }}">Alasan menetapkan selesai {{ $ta->mahasiswa?->name }}</label>
            <textarea id="{{ $catatanInputId }}" name="catatan" rows="2" placeholder="Alasan menetapkan selesai (wajib bila berkas finalisasi belum lengkap)" class="mt-1 w-full rounded-control border border-border bg-bg-surface px-2 py-1.5 text-xs text-text-primary placeholder:text-text-secondary focus:outline-none focus:ring-2 focus:ring-brand/40">{{ old('catatan') }}</textarea>
            <p class="mt-1 text-[11px] text-text-secondary">Wajib diisi bila berkas finalisasi belum semuanya disetujui. Opsional untuk fase lain.</p>
            @error('catatan')
                <p class="mt-1 text-[11px] text-status-danger">{{ $message }}</p>
            @enderror
        </div>
        <button type="submit" class="rounded-control bg-brand-light px-2 py-1.5 text-xs font-semibold text-brand hover:bg-bg-hover focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand" aria-label="Simpan fase {{ $ta->mahasiswa?->name }}">Simpan</button>
    </form>
@else
    <span class="text-xs text-text-secondary">{{ $ta->faseLabel() }}</span>
@endif