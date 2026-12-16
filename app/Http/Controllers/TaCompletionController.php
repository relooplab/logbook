<?php

namespace App\Http\Controllers;

use App\Models\MahasiswaTa;
use App\Services\TaCompletionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Dosen pembimbing atau penguji menetapkan program selesai (atau membatalkannya).
 */
class TaCompletionController extends Controller
{
    public function __construct(private TaCompletionService $completion)
    {
    }

    public function store(Request $request, MahasiswaTa $mahasiswaTa): RedirectResponse
    {
        abort_unless($this->completion->canSetSelesai($request->user(), $mahasiswaTa), 403, 'Hanya pembimbing atau penguji program aktif yang dapat menetapkan selesai.');

        // Tanpa finalisasi lengkap, penetapan wajib disertai alasan (jejak keputusan).
        $complete = $this->completion->finalizationComplete($mahasiswaTa);
        $validated = $request->validate([
            'catatan' => [$complete ? 'nullable' : 'required', 'string', 'min:5', 'max:1000'],
        ], [
            'catatan.required' => 'Tuliskan alasan karena berkas finalisasi belum semuanya disetujui.',
        ]);

        $changed = $this->completion->markSelesai($mahasiswaTa, $request->user(), MahasiswaTa::SELESAI_DITETAPKAN, $validated['catatan'] ?? null);

        return back()->with('success', $changed
            ? $mahasiswaTa->jenisLabel().' '.$mahasiswaTa->mahasiswa?->name.' ditetapkan selesai.'
            : 'Program ini sudah berstatus Selesai.');
    }

    public function destroy(Request $request, MahasiswaTa $mahasiswaTa): RedirectResponse
    {
        abort_unless($this->completion->canSetSelesai($request->user(), $mahasiswaTa), 403, 'Hanya pembimbing atau penguji program aktif yang dapat membatalkan status selesai.');

        $validated = $request->validate(['catatan' => ['nullable', 'string', 'max:1000']]);
        $changed = $this->completion->revert($mahasiswaTa, $request->user(), $validated['catatan'] ?? null);

        return back()->with('success', $changed
            ? 'Status selesai dibatalkan. Program kembali ke fase '.$mahasiswaTa->faseLabel().'.'
            : 'Program belum berstatus selesai.');
    }
}
