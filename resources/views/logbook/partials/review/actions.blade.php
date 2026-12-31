@php
    $canManageActionItems = auth()->user()->can('manageActionItems', $logbook);
    $studentDetailUi = $studentDetailUi ?? false;
@endphp
@if ($canManageActionItems)
    <section class="card p-5 space-y-3 detail-workspace-card" @if($studentDetailUi) data-student-revision-actions @endif aria-label="Yang Dikerjakan">
        <div class="flex items-center justify-between gap-2"><h2 class="font-heading font-semibold text-text-primary">Yang Dikerjakan</h2><button type="button" id="action-item-add-toggle" class="{{ $studentDetailUi ? 'min-h-11 shrink-0 disabled:opacity-50' : '' }} px-3 py-2 rounded-xl border border-border-control text-sm hover:bg-bg-hover focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand" aria-expanded="false" aria-controls="action-item-add-form">+ Tambah</button></div>
        <div id="action-items-list" class="space-y-3">
            @foreach ($logbook->actionItems as $item)
                <div class="flex items-start gap-2 action-item-row" data-item-id="{{ $item->id }}">
                    @if (auth()->user()->can('update', $logbook))
                        <input type="checkbox" class="action-item-toggle rounded bg-bg-surface mt-1" aria-label="Tandai selesai: {{ $item->text }}" @checked($item->is_done)>
                    @else
                        <x-icon :name="$item->is_done ? 'circle-check' : 'circle'" class="icon-sm {{ $item->is_done ? '' : 'text-text-secondary' }}" />
                    @endif
                    <span class="flex-1 min-w-0 text-sm {{ $item->is_done ? 'line-through text-text-secondary' : '' }}">{{ $item->text }}</span>
                    <button type="button" class="action-item-delete inline-flex min-h-11 shrink-0 items-center px-1 text-status-danger hover:underline text-xs">Hapus</button>
                </div>
            @endforeach
        </div>
        <p id="action-items-empty" class="text-sm text-text-secondary {{ $logbook->actionItems->isEmpty() ? '' : 'hidden' }}">
            @if($studentDetailUi)
                <span class="block font-medium text-text-primary">Belum ada catatan pekerjaan</span>
                <span class="mt-1 block">Tambahkan catatan pekerjaan yang sudah Anda lakukan bila perlu.</span>
            @else
                Belum ada.
            @endif
        </p>
        <form id="action-item-add-form" class="hidden space-y-2">
            @csrf
            <label for="action-item-text" class="{{ $studentDetailUi ? 'block text-sm font-medium' : 'sr-only' }}">{{ $studentDetailUi ? 'Catatan pekerjaan' : 'Tambah action item' }}</label>
            <input id="action-item-text" type="text" name="text" placeholder="Tulis yang dikerjakan..." maxlength="500" required
                class="w-full min-w-0 rounded-xl border border-border-control bg-bg-surface px-3.5 py-2 text-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
            <p id="action-item-error" class="hidden text-status-danger text-xs" role="alert"></p>
            <div class="flex gap-2"><button type="submit" class="{{ $studentDetailUi ? 'min-h-11 border border-border-control text-brand hover:bg-bg-hover' : 'btn-primary hover:opacity-90' }} px-4 py-2 rounded-xl text-sm font-medium disabled:opacity-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">{{ $studentDetailUi ? 'Simpan Catatan' : 'Tambah' }}</button><button type="button" id="action-item-add-cancel" class="{{ $studentDetailUi ? 'min-h-11' : '' }} px-4 py-2 rounded-xl bg-bg-hover text-sm font-medium hover:bg-border">Batal</button></div>
        </form>
        <template id="tpl-action-done"><x-icon name="circle-check" class="icon-sm" /></template>
        <template id="tpl-action-todo"><x-icon name="circle" class="icon-sm text-text-secondary" /></template>
    </section>
@endif
