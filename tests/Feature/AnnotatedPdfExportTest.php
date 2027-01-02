<?php

namespace Tests\Feature;

use App\Services\Pdf\AnnotatedPdfExporter;
use FPDF;
use Tests\TestCase;

class AnnotatedPdfExportTest extends TestCase
{
    private array $files = [];

    protected function tearDown(): void
    {
        array_map('unlink', $this->files);
        parent::tearDown();
    }

    private function file(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, $content);

        return $this->files[] = $path;
    }

    private function source(string $orientation = 'P'): string
    {
        $pdf = new FPDF($orientation);
        $pdf->AddPage();
        $pdf->SetFont('Helvetica', '', 12);
        $pdf->Text(20, 40, 'isi halaman');

        return $this->file($pdf->Output('S'));
    }

    private function mark(array $override = []): array
    {
        return $override + [
            'page' => 1, 'x1' => 0.1, 'y1' => 0.1, 'x2' => 0.5, 'y2' => 0.2,
            'name' => 'Dosen', 'comment' => 'Perbaiki.', 'status' => 'Terbuka', 'color' => [220, 38, 38],
        ];
    }

    /** Isi semua stream (sudah didekompresi). */
    private function content(string $pdf): string
    {
        preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $m);

        return implode("\n", array_map(fn ($s) => @gzuncompress($s) ?: $s, $m[1]));
    }

    /** Kotak garis tepi: [x, y, w, h] dalam point, titik nol PDF di kiri bawah. */
    private function outline(string $pdf): array
    {
        // Hanya stream halaman asli (yang memanggil template), bukan tabel daftar.
        preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $streams);
        $page = collect($streams[1])->map(fn ($s) => @gzuncompress($s) ?: $s)->first(fn ($s) => str_contains($s, '/TPL'));
        $this->assertNotNull($page, 'Halaman asli tidak disertakan.');
        $this->assertSame(1, preg_match('/([\d.]+) ([\d.]+) ([\d.]+) (-[\d.]+) re S/', (string) $page, $m));

        return array_map('floatval', array_slice($m, 1));
    }

    public function test_kotak_berada_di_posisi_catatan_dan_ukuran_halaman_dipertahankan(): void
    {
        foreach (['P' => [595.28, 841.89], 'L' => [841.89, 595.28]] as $orientation => [$width, $height]) {
            $out = app(AnnotatedPdfExporter::class)->render($this->source($orientation), [$this->mark()], 'Daftar');

            [$x, $y, $w, $h] = $this->outline($out);
            $this->assertEqualsWithDelta(0.1 * $width, $x, 0.5);
            // Catatan 10% dari atas = 90% dari bawah.
            $this->assertEqualsWithDelta(0.9 * $height, $y, 0.5);
            $this->assertEqualsWithDelta(0.4 * $width, $w, 0.5);
            $this->assertEqualsWithDelta(-0.1 * $height, $h, 0.5);
            if ($orientation === 'L') {
                $this->assertMatchesRegularExpression('/MediaBox \[0 0 841\.89 595\.28\]/', $out);
            }
        }
    }

    public function test_komentar_panjang_dibungkus_dan_simbol_teknik_tetap_terbaca(): void
    {
        $comment = str_repeat('Bandingkan hasil dengan baku mutu air sungai. ', 6).'BOD ≤ 3 µg/L pada 25 °C, CO₂.';
        $content = $this->content(app(AnnotatedPdfExporter::class)->render($this->source(), [$this->mark(['comment' => $comment])], 'Daftar'));

        $this->assertGreaterThan(2, substr_count($content, 'Bandingkan hasil') + substr_count($content, 'baku mutu'));
        $expected = mb_convert_encoding('µg/L pada 25 °C, CO2.', 'Windows-1252', 'UTF-8');
        $this->assertStringContainsString($expected, $content);
        $this->assertStringContainsString('<= 3', $content);
        // Tidak ada baris yang memuat komentar utuh.
        $this->assertDoesNotMatchRegularExpression('/\([^)\n]{200,}\) Tj/', $content);
    }

    public function test_pdf_yang_tidak_didukung_tetap_menghasilkan_daftar_komentar(): void
    {
        $body = "%PDF-1.5\n1 0 obj\n<</Type/Catalog/Pages 2 0 R>>\nendobj\n";
        $offset = strlen($body);
        $stream = gzcompress(str_repeat("\x01\x00\x09\x00", 3));
        $body .= "3 0 obj\n<</Type/XRef/Size 4/W[1 2 1]/Root 1 0 R/Filter/FlateDecode/Length ".strlen($stream).">>\nstream\n".$stream."\nendstream\nendobj\n";
        $body .= "startxref\n".$offset."\n%%EOF";

        $out = app(AnnotatedPdfExporter::class)->render($this->file($body), [$this->mark()], 'Daftar');

        $this->assertStringStartsWith('%PDF-', $out);
        $content = $this->content($out);
        $this->assertStringContainsString('Perbaiki.', $content);
        $this->assertStringContainsString('Halaman asli tidak dapat disertakan', $content);
    }
}
