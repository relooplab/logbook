@php
    // Status program (mahasiswa_ta): Aktif / Menunggu / Selesai / Ditolak.
    $taMap = [
        "aktif" => ["badge-success", "Aktif", "circle-check"],
        "pending_approval" => ["badge-pending", "Menunggu Persetujuan", "clock"],
        "tamat" => ["badge-neutral", "Selesai", "flag"],
        "ditolak" => ["badge-danger", "Ditolak", "circle-x"],
    ];
    $map = [
        "draft" => ["badge-neutral", "Draf", "file-pen"],
        "submitted" => ["badge-info", "Menunggu Review", "clock"],
        "approved" => ["badge-success", "Disetujui", "circle-check"],
        "revisi" => ["badge-pending", "Revisi Diminta", "message-square-warning"],
        "archived" => ["badge-neutral", "Diarsipkan", "archive"],
        "revision_in_progress" => ["badge-progress", "Revisi Sedang Dikerjakan", "pencil-line"],
        "locked" => ["badge-neutral", "Terkunci", "lock"],
    ];

    $icon = null;
    if (isset($taMap[$status])) {
        [$cls, $label, $icon] = $taMap[$status];
    } else {
        // Label status operasional: statusLabel() model (utk LogbookEntry),
        // fallback ke mapping sederhana.
        $label = isset($entry) && $entry instanceof \App\Models\LogbookEntry
            ? $entry->statusLabel()
            : (\App\Models\LogbookEntry::STATUS_LABELS[$status] ?? ucfirst(str_replace('_', ' ', $status)));
        [$cls, $defaultLabel, $icon] = $map[$status] ?? ["badge-neutral", $label, null];
        $label = $label ?: $defaultLabel;
        // Entri yang dikunci karena sudah punya revisi anak tetap memakai statusLabel().
        if ($label === 'Terkunci') {
            $cls = 'badge-neutral';
            $icon = 'lock';
        }
    }
@endphp

<span class="badge {{ $cls }}">@if($icon)<x-icon :name="$icon" class="icon-sm" aria-hidden="true" />@endif{{ $label }}</span>
