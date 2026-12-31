@php
    // Kartu catatan perbaikan compact (dipakai show & quick-review).
    $studentDetailUi = $studentDetailUi ?? false;
    $notesUser = auth()->user();
    $notesOwner = $notesUser->isMahasiswa() && $logbook->mahasiswaTa?->isMember($notesUser);
    $notesIsRevision = $logbook->jenis === 'revisi';
    $notesReviewer = $notesUser->isDosen();
    $notesPublication = app(\App\Services\Logbook\PdfCommentPublicationService::class);
    $revisionRows = collect($logbook->riwayat_perbaikan ?? [])
        ->map(fn ($row) => is_array($row) ? $notesPublication->sanitizeRow($row, $notesUser) : $row);
    // Per baris: jawaban modern milik mahasiswa pada logbook progres tidak
    // ditampilkan sebagai tabel komentar dosen; detail revisi mahasiswa
    // menampilkannya secara eksplisit sebagai perbaikan sendiri. Kartu lama (termasuk yang
    // mendapat anotasi_comment_id lewat "Tandai untuk baris ini") + balasan
    // tetap tampil. Reviewer selalu melihat semua baris.
    $notesPresenter = app(\App\Support\Logbook\ReviewNotesPresenter::class);
    $notesComments = $notesPresenter->reviewComments($logbook, $revisionRows->all(), $notesUser);
    $notesInstructions = $notesReviewer ? [] : $notesPresenter->latestInstructions($logbook, $revisionRows->all(), $notesUser);
    $notesRowsForViewer = $revisionRows
        ->map(fn ($row, $index) => ['index' => $index, 'row' => $row])
        ->filter(function ($item) use ($notesIsRevision, $notesReviewer, $notesPresenter, $studentDetailUi) {
            if ($notesIsRevision || $notesReviewer || $studentDetailUi) {
                return true;
            }

            return ! (is_array($item['row']) && $notesPresenter->isStudentAnswerRow($item['row']));
        })
        ->values();
    $notesShowRows = $notesIsRevision || $notesReviewer || $revisionRows->isEmpty() || $notesRowsForViewer->isNotEmpty();
    // Satu ringkasan domain untuk semua peran (tidak menghitung persen atau
    // "diperbaiki" dari baris Sudah saja).
    $notesSummaryText = \App\Support\Logbook\ReviewSummaryPresenter::text(
        $reviewSummary ?? [],
        $reviewMatrix ?? null,
        (bool) ($reviewIsReviewer ?? false),
    );
    $notesSummaryPercent = \App\Support\Logbook\ReviewSummaryPresenter::progressPercent($reviewSummary ?? []);
    $notesRequiredTotal = (int) ($reviewSummary['required'] ?? 0);
    $notesAnsweredTotal = (int) ($reviewSummary['answered'] ?? 0);
    $notesUnansweredTotal = max(0, $notesRequiredTotal - $notesAnsweredTotal);
    // Label sadar-peran (berbasis role, bukan ability): dosen membaca
    // transkrip masukannya sendiri + perbaikan mahasiswa; mahasiswa membaca
    // komentar dosen + perbaikannya.
    $notesKomentarLabel = $notesReviewer ? 'Masukan Anda' : 'Komentar dosen';
    $notesPerbaikanLabel = $notesReviewer ? 'Perbaikan mahasiswa' : 'Perbaikan Anda';
    $compactNotes = $compactNotes ?? false;
    $notesTitle = $notesReviewer ? 'Jawaban Mahasiswa' : ($compactNotes ? 'Catatan' : 'Jawaban');
    $notesDesc = $notesReviewer
        ? 'Transkrip masukan Anda dan perbaikan yang dilakukan mahasiswa.'
        : ($compactNotes
            ? 'Perbaikan yang tersimpan dari pengajuan sebelumnya.'
            : 'Komentar dosen dan perbaikan yang sudah Anda lakukan.');
    // Balasan dosen per baris: hanya reviewer saat entri menunggu review
    // yang bisa menulis (AJAX); selain itu read-only.
    $canReplyRows = $notesReviewer && auth()->user()->can('review', $logbook);
    $isRowOwner = auth()->id() === $logbook->mahasiswaTa?->user_id;
    // Label sudut pandang: reviewer melihat balasannya sebagai miliknya.
    $replyLabel = $canReplyRows ? 'Balasan Anda' : 'Balasan Dosen';
    $replyTime = function ($r) {
        if (empty($r['dosen_reply_at'])) return '';
        try {
            return '· '.\Illuminate\Support\Carbon::parse($r['dosen_reply_at'])->diffForHumans();
        } catch (\Throwable $e) {
            return '';
        }
    };
    $instructionTime = function ($at) {
        if (empty($at)) return '';
        try {
            return '· '.\Illuminate\Support\Carbon::parse($at)->diffForHumans();
        } catch (\Throwable $e) {
            return '';
        }
    };
    // Sumber dosen hanya dari ID eksplisit (komentar_comment_id) yang sah
    // menurut aturan bukti server; anotasi mahasiswa adalah bukti, bukan sumber.
    $sourceStatusLabels = ['open' => 'Baru', 'addressed' => 'Dibalas', 'resolved' => 'Ditinjau'];
    $ackLabel = function ($r) {
        if (empty($r['dosen_reply_ack'])) return null;
        if (empty($r['dosen_reply_ack_at'])) return 'Sudah ditindaklanjuti';
        try {
            return 'Sudah ditindaklanjuti · '.\Illuminate\Support\Carbon::parse($r['dosen_reply_ack_at'])->diffForHumans();
        } catch (\Throwable $e) {
            return 'Sudah ditindaklanjuti';
        }
    };
@endphp
@if ($revisionRows->isNotEmpty() || ! $notesIsRevision)
    <section class="card p-4 sm:p-5" aria-labelledby="revision-list-title">
        <div class="mb-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="revision-list-title" class="font-heading font-semibold text-lg text-text-primary">{{ $notesTitle }}</h2>
                @if ($studentDetailUi)
                    <span class="rounded-full bg-brand/10 px-2.5 py-1 text-xs font-semibold text-brand brand-soft-text" data-review-domain-summary>{{ $notesSummaryText }}</span>
                @endif
            </div>
            <p class="text-sm text-text-secondary mt-1">{{ $notesDesc }}</p>
        </div>
        @if ($notesIsRevision && $notesRequiredTotal > $notesAnsweredTotal && $notesOwner && $logbook->isEditable())
            <div class="mb-4 flex flex-wrap items-center gap-2 rounded-xl border border-dashed border-status-pending/50 bg-status-pending/10 px-4 py-3 text-sm" role="status">
                <span class="font-medium">{{ $notesUnansweredTotal }} dari {{ $notesRequiredTotal }} permintaan belum dijawab</span>
                <a href="{{ route('logbook.edit', $logbook) }}" class="font-semibold text-brand hover:underline">Lengkapi →</a>
            </div>
        @elseif ($notesIsRevision && $notesRequiredTotal > $notesAnsweredTotal && $notesUser->can('review', $logbook))
            <div class="mb-4 flex flex-wrap items-center gap-2 rounded-xl border border-dashed border-status-pending/50 bg-status-pending/10 px-4 py-3 text-sm" role="status">
                <span class="font-medium">{{ $notesUnansweredTotal }} dari {{ $notesRequiredTotal }} permintaan belum dijawab</span>
            </div>
        @endif
        @unless($studentDetailUi)
        <div class="flex flex-wrap items-center gap-3 mb-3 text-sm" data-review-domain-summary><span>{{ $notesSummaryText }}</span>
            @if ($notesIsRevision && $notesRequiredTotal > 0)
                <div class="h-2 flex-1 rounded-full bg-bg-hover overflow-hidden" role="progressbar" aria-label="Kewajiban tanggapan terjawab" aria-valuenow="{{ $notesAnsweredTotal }}" aria-valuemin="0" aria-valuemax="{{ $notesRequiredTotal }}"><div class="h-full bg-status-success rounded-full" style="width: {{ $notesSummaryPercent }}%"></div></div>
            @endif
        </div>
        @endunless
        <div class="sr-only">{{ $notesReviewer ? 'Transkrip masukan Anda dan perbaikan mahasiswa' : 'Komentar dosen dan perbaikan Anda' }}</div>
        @if ($notesShowRows)
        <div class="space-y-3" data-jawaban-table data-save-url="{{ $canReplyRows ? route('logbook.jawaban-reply', $logbook) : '' }}" data-ack-url="{{ $isRowOwner ? route('logbook.jawaban-ack', $logbook) : '' }}" data-entry-id="{{ $logbook->id }}">
            @forelse ($notesRowsForViewer as $notesRowItem)
                @php
                    $r = is_array($notesRowItem['row']) ? $notesRowItem['row'] : [];
                    $rowIndex = $notesRowItem['index'];
                    $revisionStatus = \App\Models\LogbookEntry::perbaikanStatus($r);
                    $rowSrc = $notesPresenter->sourceComment($logbook, $r, $notesUser);
                    $rowInstruction = $notesReviewer ? null : ($notesInstructions[$rowIndex] ?? null);
                    $isOwnAnswer = $studentDetailUi && $notesPresenter->isStudentAnswerRow($r);
                @endphp
                <article id="jawaban-baris-{{ $rowIndex }}" class="rounded-xl border border-border p-4 scroll-mt-24 {{ $isOwnAnswer ? 'bg-bg-panel' : '' }}" data-jawaban-row="{{ $rowIndex }}" @if($isOwnAnswer) data-student-answer @endif aria-label="{{ $isOwnAnswer ? 'Perbaikan' : 'Jawaban' }} baris {{ $loop->iteration }} halaman {{ $r['halaman'] ?? '—' }}">
                    <div class="flex flex-wrap items-center gap-2 text-xs text-text-secondary">
                        <span class="font-mono">#{{ $loop->iteration }}</span>
                        <span aria-hidden="true">·</span>
                        <span class="font-medium text-text-primary">{{ $r['halaman'] ?? '—' }}</span>
                        @if($revisionStatus !== null || $rowSrc)<span aria-hidden="true">·</span>@endif
                        @if ($revisionStatus !== null)
                            <span class="inline-block px-2.5 py-1 rounded-full text-xs font-medium
                                {{ $revisionStatus === 'Sudah' ? 'bg-status-success/10 text-status-success' : '' }}
                                {{ $revisionStatus === 'Sebagian' ? 'bg-status-pending/10 text-status-pending' : '' }}
                                {{ $revisionStatus === 'Belum' ? 'bg-status-danger/10 text-status-danger' : '' }}
                            ">{{ $revisionStatus }}</span>
                        @endif
                        @if ($rowSrc)
                            <span class="inline-block px-2.5 py-1 rounded-full text-xs font-medium bg-bg-hover text-text-secondary border border-dashed border-border" data-jawaban-source>Anotasi: {{ $sourceStatusLabels[$rowSrc->resolution_status] ?? $rowSrc->resolution_status }}</span>
                        @endif
                        @if ($isOwnAnswer)
                            <span class="ml-auto inline-flex shrink-0 items-center rounded-full bg-brand/10 px-3 py-1 text-xs font-semibold text-brand brand-soft-text">{{ $notesPerbaikanLabel }}</span>
                        @endif
                    </div>
                    <div class="{{ $isOwnAnswer ? 'mt-2 space-y-1' : 'mt-3 space-y-2' }} text-sm">
                        @unless($isOwnAnswer)
                        <div class="max-w-[85%] rounded-xl rounded-tl-sm bg-bg-panel px-3 py-2">
                            <p class="text-xs font-semibold text-text-secondary">{{ $notesKomentarLabel }}</p>
                            <p class="mt-0.5 whitespace-pre-wrap break-words text-text-primary">{{ $notesComments[$rowIndex] ?? '—' }}</p>
                        </div>
                        @endunless
                        <div class="{{ $isOwnAnswer ? '' : 'ml-auto max-w-[85%] rounded-xl rounded-tr-sm bg-brand/10 px-3 py-2' }}">
                            @unless ($isOwnAnswer)
                            <p class="text-xs font-semibold text-brand">{{ $notesPerbaikanLabel }}</p>
                            @endunless
                            <p class="{{ $isOwnAnswer ? 'whitespace-pre-wrap break-words font-semibold text-text-primary' : 'mt-0.5 whitespace-pre-wrap break-words text-text-primary' }}">{{ $r['perbaikan'] ?? '—' }}</p>
                        </div>
                        <div data-jawaban-bubble-wrap data-reply-label="{{ $replyLabel }}" class="space-y-2">
                            @if (trim((string) ($r['dosen_reply'] ?? '')) !== '')
                                <div class="max-w-[85%] rounded-xl rounded-tl-sm bg-bg-panel px-3 py-2" data-jawaban-bubble>
                                    <p class="text-xs font-semibold text-text-secondary">{{ $replyLabel }} <span class="font-normal" data-jawaban-bubble-time>{{ $replyTime($r) }}</span></p>
                                    <p class="mt-0.5 whitespace-pre-wrap break-words text-text-primary" data-jawaban-bubble-text>{{ $r['dosen_reply'] }}</p>
                                    @if ($ackLabel($r))
                                        <p class="mt-1 text-xs text-status-success" data-jawaban-ack-state>{{ $ackLabel($r) }}</p>
                                    @endif
                                </div>
                            @endif
                            @if (! $notesReviewer && is_array($rowInstruction))
                                <div class="max-w-[85%] rounded-xl rounded-tl-sm bg-bg-panel px-3 py-2" data-jawaban-bubble data-jawaban-instruction>
                                    <p class="text-xs font-semibold text-text-secondary">Balasan Dosen <span class="font-normal" data-jawaban-bubble-time>{{ $instructionTime($rowInstruction['published_at'] ?? null) }}</span></p>
                                    <p class="mt-0.5 whitespace-pre-wrap break-words text-text-primary" data-jawaban-bubble-text>{{ $rowInstruction['text'] }}</p>
                                </div>
                            @endif
                        </div>
                        @if ($canReplyRows)
                            <div class="flex flex-col gap-1.5 pt-1">
                                <label class="sr-only" for="jawaban-reply-{{ $logbook->id }}-{{ $loop->index }}">Balasan untuk baris {{ $loop->iteration }}</label>
                                <textarea id="jawaban-reply-{{ $logbook->id }}-{{ $loop->index }}" rows="2" maxlength="2000" placeholder="Tulis balasan…" data-jawaban-reply
                                    class="w-full rounded-lg border border-border bg-bg-surface px-2.5 py-1.5 text-sm text-text-primary placeholder:text-text-secondary focus:outline-none focus:ring-2 focus:ring-brand/40">{{ $r['dosen_reply'] ?? '' }}</textarea>
                                <div class="flex flex-wrap items-center gap-2">
                                    <button type="button" data-jawaban-save
                                        class="inline-flex min-h-9 items-center px-3 py-1.5 rounded-lg bg-brand/10 text-brand text-xs font-semibold hover:bg-brand/20 focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">Simpan</button>
                                    @if ($rowSrc && $rowSrc->resolution_status !== \App\Models\PdfComment::STATUS_RESOLVED)
                                        <label class="inline-flex cursor-pointer items-center gap-1.5 text-xs text-text-secondary">
                                            <input type="checkbox" data-jawaban-resolve class="w-4 h-4 accent-brand"> Tandai sebagai ditinjau
                                        </label>
                                    @endif
                                    <span class="hidden text-xs text-text-secondary" data-jawaban-status role="status" aria-live="polite"></span>
                                </div>
                            </div>
                        @elseif (empty($r['dosen_reply']) && empty($rowInstruction))
                            <p class="text-xs text-text-secondary">Belum ada balasan dosen.</p>
                        @elseif ($isRowOwner && ! empty($r['dosen_reply']) && empty($r['dosen_reply_ack']))
                            <div class="flex items-center gap-2 pt-1">
                                <button type="button" data-jawaban-ack
                                    class="inline-flex min-h-9 items-center px-3 py-1.5 rounded-lg bg-status-success/10 text-status-success text-xs font-semibold hover:bg-status-success/20 focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand">Sudah ditindaklanjuti</button>
                                <span class="hidden text-xs text-text-secondary" data-jawaban-ack-status role="status" aria-live="polite"></span>
                            </div>
                        @endif
                    </div>
                </article>
            @empty
                <p class="py-2 text-sm text-text-secondary">Belum ada catatan perbaikan.</p>
            @endempty
        </div>
        @endif
        @if ($canReplyRows && $notesShowRows)
            <script>
                (function () {
                    var table = document.querySelector('[data-jawaban-table]');
                    if (!table || table.dataset.bound) return;
                    table.dataset.bound = '1';
                    var saveUrl = table.dataset.saveUrl;
                    var csrf = document.querySelector('meta[name="csrf-token"]')?.content
                        || document.querySelector('input[name="_token"]')?.value || '';
                    table.querySelectorAll('[data-jawaban-row]').forEach(function (row) {
                        var area = row.querySelector('[data-jawaban-reply]');
                        var btn = row.querySelector('[data-jawaban-save]');
                        var status = row.querySelector('[data-jawaban-status]');
                        var bubbleWrap = row.querySelector('[data-jawaban-bubble-wrap]');
                        if (!area || !btn) return;
                        function setStatus(text, isError) {
                            if (!status) return;
                            status.textContent = text;
                            status.classList.toggle('hidden', !text);
                            status.classList.toggle('text-status-danger', !!isError);
                        }
                        // Pindahkan teks ke bubble (sisip/perbarui), kosongkan
                        // field agar tak dobel tampil. Hapus bubble bila dikosongkan.
                        function renderBubble(text) {
                            if (!bubbleWrap) return;
                            var bubble = bubbleWrap.querySelector('[data-jawaban-bubble]');
                            if (!text) {
                                bubbleWrap.innerHTML = '';
                                return;
                            }
                            if (!bubble) {
                                var replyLabel = bubbleWrap.dataset.replyLabel || 'Balasan Dosen';
                                bubbleWrap.innerHTML = '<div class="max-w-[85%] rounded-xl rounded-tl-sm bg-bg-panel px-3 py-2" data-jawaban-bubble>'
                                    + '<p class="text-xs font-semibold text-text-secondary">' + replyLabel + ' <span class="font-normal" data-jawaban-bubble-time></span></p>'
                                    + '<p class="mt-0.5 whitespace-pre-wrap break-words text-text-primary" data-jawaban-bubble-text></p></div>';
                                bubble = bubbleWrap.querySelector('[data-jawaban-bubble]');
                            }
                            bubble.querySelector('[data-jawaban-bubble-text]').textContent = text;
                            var timeEl = bubble.querySelector('[data-jawaban-bubble-time]');
                            if (timeEl) timeEl.textContent = '· baru saja';
                            // Balasan baru menggugurkan tanda tindak lanjut lama.
                            var ackState = bubble.querySelector('[data-jawaban-ack-state]');
                            if (ackState) ackState.remove();
                        }
                        btn.addEventListener('click', async function () {
                            btn.disabled = true;
                            setStatus('Menyimpan…', false);
                            try {
                                var resolveBox = row.querySelector('[data-jawaban-resolve]');
                                const res = await fetch(saveUrl, {method: 'POST',
                                    headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json'},
                                    credentials: 'same-origin',
                                    body: JSON.stringify({index: parseInt(row.dataset.jawabanRow), reply: area.value, resolve_source: !!(resolveBox && resolveBox.checked)})});
                                if (res.status === 404) { setStatus('Baris tidak ditemukan.', true); return; }
                                if (!res.ok) throw new Error();
                                const out = await res.json().catch(function () { return {}; });
                                renderBubble(area.value.trim());
                                area.value = '';
                                if (out.source_resolved) {
                                    var srcChip = row.querySelector('[data-jawaban-source]');
                                    if (srcChip) srcChip.textContent = 'Anotasi: Selesai';
                                    if (resolveBox) { resolveBox.checked = false; resolveBox.closest('label')?.remove(); }
                                }
                                setStatus('Tersimpan', false);
                            } catch (e) {
                                setStatus('Gagal menyimpan. Coba lagi.', true);
                            } finally {
                                btn.disabled = false;
                            }
                        });
                    });
                })();
            </script>
        @endif
        @if ($isRowOwner && $notesShowRows)
            <script>
                (function () {
                    var table = document.querySelector('[data-jawaban-table]');
                    if (!table || table.dataset.ackBound || !table.dataset.ackUrl) return;
                    table.dataset.ackBound = '1';
                    var ackUrl = table.dataset.ackUrl;
                    var csrf = document.querySelector('meta[name="csrf-token"]')?.content
                        || document.querySelector('input[name="_token"]')?.value || '';
                    table.querySelectorAll('[data-jawaban-row]').forEach(function (row) {
                        var btn = row.querySelector('[data-jawaban-ack]');
                        var status = row.querySelector('[data-jawaban-ack-status]');
                        if (!btn) return;
                        btn.addEventListener('click', async function () {
                            btn.disabled = true;
                            try {
                                const res = await fetch(ackUrl, {method: 'POST',
                                    headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json'},
                                    credentials: 'same-origin',
                                    body: JSON.stringify({index: parseInt(row.dataset.jawabanRow)})});
                                if (!res.ok) throw new Error();
                                var wrap = document.createElement('p');
                                wrap.className = 'mt-1 text-xs text-status-success';
                                wrap.textContent = 'Sudah ditindaklanjuti · baru saja';
                                btn.replaceWith(wrap);
                                if (status) { status.textContent = ''; status.classList.add('hidden'); }
                            } catch (e) {
                                if (status) {
                                    status.textContent = 'Gagal menyimpan. Coba lagi.';
                                    status.classList.remove('hidden');
                                    status.classList.add('text-status-danger');
                                } else {
                                    window.alert('Gagal menyimpan. Coba lagi.');
                                }
                                btn.disabled = false;
                            }
                        });
                    });
                })();
            </script>
        @endif
    </section>
@endif
