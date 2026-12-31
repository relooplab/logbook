<div data-detail-side class="student-detail-side">
    @if ($actions['can_add_item'])
        <section class="card student-detail-card py-5" data-action-panel aria-labelledby="action-panel-title" data-url="{{ route('action-items.store', $logbook) }}" @if ($logbook->actionItems->isEmpty()) hidden @endif>
            <h2 id="action-panel-title">Yang Dikerjakan</h2>
            <ul data-action-list>
                @foreach ($logbook->actionItems as $actionItem)
                    @include('logbook.partials.student-detail.action-item', ['item' => $actionItem, 'canToggle' => $detail['editable']])
                @endforeach
            </ul>
            <template data-action-template>@include('logbook.partials.student-detail.action-item', ['item' => null, 'canToggle' => $detail['editable']])</template>
            <form data-action-form class="mt-3 space-y-3" hidden>
                <label for="detail-action-text" class="block text-sm font-medium text-text-primary">Yang sudah dikerjakan</label>
                <input id="detail-action-text" type="text" name="text" maxlength="500" required autocomplete="off" class="min-h-11 w-full min-w-0 rounded-lg border border-border-control bg-bg-surface px-3 text-mobile text-text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand md:text-sm">
                <div class="flex gap-2">
                    <button type="submit" class="student-detail-button">Simpan</button>
                    <button type="button" class="student-detail-button student-detail-button--plain" data-action-cancel>Batal</button>
                </div>
            </form>
            <p data-action-error role="alert" class="mt-2 text-sm text-status-danger" hidden></p>
        </section>
    @endif
    @if ($detail['history'])
        <section class="card student-detail-card pb-3 pt-5" data-detail-history aria-labelledby="history-title">
            <h2 id="history-title">Riwayat</h2>
            <ul class="mt-2">
                @foreach ($detail['history'] as $event)
                    <li>
                        @if ($event['url'])
                            <a href="{{ $event['url'] }}" class="student-detail-row"><span class="min-w-0 flex-1"><span class="block text-sm font-medium text-text-primary">{{ $event['title'] }}</span><span class="block text-xs text-text-secondary">{{ $event['text'] }}</span></span><x-icon name="chevron-right" class="icon-sm shrink-0 text-text-secondary" /></a>
                        @else
                            <div class="student-detail-row"><span class="min-w-0 flex-1"><span class="block text-sm font-medium text-text-primary">{{ $event['title'] }}</span><span class="block text-xs text-text-secondary">{{ $event['text'] }}</span></span></div>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    @if ($detail['files'])
        <section class="card student-detail-card pb-3 pt-5" data-detail-files aria-labelledby="files-title">
            <h2 id="files-title">Berkas</h2>
            <ul class="mt-2">
                @foreach ($detail['files'] as $file)
                    <li><a href="{{ $file['url'] }}" target="_blank" rel="noopener noreferrer" class="student-detail-row"><span class="min-w-0 flex-1"><span class="block text-sm font-medium text-text-primary">{{ $file['title'] }}</span>@if ($file['name'] !== '')<span class="block break-words text-xs text-text-secondary">{{ $file['name'] }}</span>@endif</span><x-icon name="external-link" class="icon-sm shrink-0 text-text-secondary" /></a></li>
                @endforeach
            </ul>
        </section>
    @endif
    @if (! empty($detail['program']))
        <section class="card student-detail-card pb-3 pt-5" data-detail-program aria-labelledby="program-title">
            <h2 id="program-title">{{ $detail['program']['label'] }}</h2>
            @php $programTag = $detail['program']['url'] ? 'a' : 'div'; @endphp
            <{{ $programTag }} @if ($detail['program']['url']) href="{{ $detail['program']['url'] }}" @endif class="student-detail-row mt-2"><span class="min-w-0 flex-1"><span class="block text-sm font-medium text-text-primary">{{ $detail['program']['title'] }}</span>@if ($detail['program']['text'] !== '')<span class="block text-xs text-text-secondary">{{ $detail['program']['text'] }}</span>@endif</span>@if ($detail['program']['url'])<x-icon name="chevron-right" class="icon-sm shrink-0 text-text-secondary" />@endif</{{ $programTag }}>
        </section>
    @endif
</div>
