<span class="inline-flex items-center gap-1.5 text-sm">
    <x-icon :name="$entry->jenis === \App\Models\LogbookEntry::JENIS_REVISI ? 'notebook-pen' : 'book-open'" class="icon-sm text-text-secondary" />
    {{ ucfirst($entry->jenis) }}
    @if ($entry->jenis === \App\Models\LogbookEntry::JENIS_LOGBOOK && $entry->sesi_ke)
        · Sesi {{ $entry->sesi_ke }}
    @endif
    @if ($entry->jenis === \App\Models\LogbookEntry::JENIS_REVISI && !$entry->parent_entry_id)
        · {{ $entry->seminar_submission_id ? 'dari materi seminar' : 'tanpa entri asal' }}
    @endif
</span>
