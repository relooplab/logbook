<?php

namespace App\Http\Controllers;

use App\Exports\MahasiswaTaExport;
use App\Models\MahasiswaTa;
use App\Support\Feature;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Enumerable;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class ExportController extends Controller
{
    /**
     * Rekap bimbingan per mahasiswa (PDF resmi via DomPDF).
     */
    public function exportPdf(MahasiswaTa $mahasiswaTa)
    {
        $this->authorizeExport($mahasiswaTa);
        $this->authorizePlanFeature('export');

        $mahasiswaTa->load(['mahasiswa', 'pembimbing1', 'pembimbing2']);

        $user = auth()->user();
        $isDosen = $user?->isDosen() && ! $user->isAdmin();

        $entries = $mahasiswaTa->entries()
            ->with('reviewRequests')
            ->when($isDosen, fn ($q) => $q->excludeUnsentDrafts())
            ->orderBy('created_at')
            ->get();
        $approved = $entries->where('status', 'approved')->count();

        $pdf = Pdf::loadView('exports.rekap-bimbingan', [
            'mahasiswaTa' => $mahasiswaTa,
            'entries' => $entries,
            'approved' => $approved,
            'target' => $mahasiswaTa->target_sesi,
        ]);

        $filename = 'rekap-bimbingan-'.$mahasiswaTa->mahasiswa->nim.'-'.now()->format('Ymd').'.pdf';

        return $pdf->download($filename);
    }

    /**
     * Data bimbingan per dosen (Excel via Laravel Excel).
     */
    public function exportExcel(MahasiswaTa $mahasiswaTa)
    {
        $this->authorizeExport($mahasiswaTa);
        $this->authorizePlanFeature('export');

        $filename = 'bimbingan-'.$mahasiswaTa->mahasiswa->nim.'-'.now()->format('Ymd').'.xlsx';

        $user = auth()->user();
        $isDosen = $user?->isDosen() && ! $user->isAdmin();

        $export = new class($mahasiswaTa, $isDosen) extends MahasiswaTaExport
        {
            private bool $hideUnsentDrafts;

            public function __construct(MahasiswaTa $mahasiswaTa, bool $hideUnsentDrafts)
            {
                parent::__construct($mahasiswaTa);
                $this->hideUnsentDrafts = $hideUnsentDrafts;
            }

            public function collection(): Enumerable
            {
                return $this->mahasiswaTa->entries()
                    ->with('reviewRequests')
                    ->when($this->hideUnsentDrafts, fn ($q) => $q->excludeUnsentDrafts())
                    ->orderBy('created_at')
                    ->get();
            }
        };

        return Excel::download($export, $filename);
    }

    /**
     * Rekap bimbingan + menguji per dosen untuk lampiran BKD (DomPDF).
     */
    public function exportSidangPdf()
    {
        $user = auth()->user();
        if (!$user->isDosen() && !$user->isAdmin()) {
            abort(403);
        }
        $this->authorizePlanFeature('export');

        $dosen = $user->isDosen() ? $user : (\App\Models\User::role('dosen')->first() ?? $user);

        $bimbingan = \App\Models\MahasiswaTa::bimbinganOleh($dosen)->with('mahasiswa')->get();
        $sidangs = \App\Models\Sidang::where('penguji_id', $dosen->id)
            ->with('mahasiswaTa.mahasiswa')
            ->orderByDesc('tanggal')
            ->get();

        $pdf = Pdf::loadView('exports.rekap-dosen', [
            'dosen' => $dosen,
            'bimbingan' => $bimbingan,
            'sidangs' => $sidangs,
        ]);

        $filename = 'rekap-dosen-'.$dosen->nim.'-'.now()->format('Ymd').'.pdf';

        return $pdf->download($filename);
    }

    /**
     * Gate fitur berbasis paket (export/import). Admin selalu diizinkan.
     */
    private function authorizePlanFeature(string $feature): void
    {
        $user = auth()->user();
        if ($user->isAdmin()) {
            return;
        }

        if (!Feature::has($feature, $user)) {
            abort(403, "Fitur {$feature} tersedia pada paket Donasi. Silakan upgrade atau hubungi admin.");
        }
    }

    private function authorizeExport(MahasiswaTa $mahasiswaTa): void
    {
        $user = auth()->user();

        if ($user->isAdmin()) {
            return;
        }

        if ($user->isMahasiswa() && $mahasiswaTa->isMember($user)) {
            return;
        }

        if ($user->isDosen() && $mahasiswaTa->isPembimbing($user)) {
            return;
        }

        abort(403, 'Anda tidak berhak mengakses laporan ini.');
    }
}
