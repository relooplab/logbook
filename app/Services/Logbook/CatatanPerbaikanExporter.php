<?php

namespace App\Services\Logbook;

use App\Models\LogbookEntry;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Ekspor catatan perbaikan (PDF) dari kartu/anotasi entri. Dipakai jalur
 * simpan draf, tarik anotasi, dan mutasi anotasi mahasiswa agar unduhan
 * catatan selalu memuat sumber teks terbaru.
 */
class CatatanPerbaikanExporter
{
    public function generate(LogbookEntry $logbook): void
    {
        if (empty($logbook->riwayat_perbaikan)) {
            return;
        }

        try {
            $pdf = Pdf::loadView('exports.catatan-perbaikan', [
                'logbook' => $logbook,
                'riwayat' => $logbook->riwayat_perbaikan,
                'pesan' => $logbook->progres_kendala,
                // PDF tersimpan dilihat mahasiswa: selalu versi tanpa draf.
                'viewer' => null,
            ]);

            $output = $pdf->output();
            $path = 'catatan/'.$logbook->id.'/'.(string) Str::uuid().'.pdf';
            Storage::disk('local')->put($path, $output);

            $logbook->update([
                'catatan_perbaikan_path' => $path,
                'catatan_original_name' => 'catatan-perbaikan-'.$logbook->id.'.pdf',
                'catatan_perbaikan_size' => strlen($output),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
