{{-- Label risiko untuk berkas yang dapat menjalankan program/skrip/makro/halaman web. Param: $file (HasSafeFileMeta). --}}
@if ($file->isRisky())
    <span class="inline-flex items-center gap-0.5 rounded-full bg-status-danger/10 px-2 py-0.5 text-xs font-semibold text-status-danger"
        title="{{ $file->riskWarning() }}" data-file-risk="{{ $file->extension() }}">
        <x-icon name="triangle-alert" style="font-size:13px" />
        Berisiko · .{{ $file->extension() }}
    </span>
@endif
