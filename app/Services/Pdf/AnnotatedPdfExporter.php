<?php

namespace App\Services\Pdf;

use setasign\Fpdi\Fpdi;
use setasign\Fpdi\FpdiException;

/**
 * PDF beranotasi: daftar komentar di depan, lalu halaman asli dengan kotak
 * bernomor. Koordinat catatan dinormalkan 0-1 dengan titik nol di kiri atas,
 * sama dengan sistem koordinat FPDF.
 *
 * @phpstan-type Mark array{page:int,x1:float,y1:float,x2:float,y2:float,name:string,comment:string,status:string,color:array{int,int,int}}
 */
class AnnotatedPdfExporter
{
    /** Lebar kolom daftar (mm): No, Hal, Pemberi, Status, Komentar. */
    private const COLUMNS = [12, 14, 45, 22, 97];

    private const LINE_HEIGHT = 4.5;

    private const LIST_BOTTOM = 282;

    /**
     * @param  iterable<Mark>  $marks  sudah terurut sesuai nomor yang diinginkan
     */
    public function render(string $sourcePath, iterable $marks, string $heading): string
    {
        $marks = array_values(is_array($marks) ? $marks : iterator_to_array($marks));

        try {
            return $this->build($sourcePath, $marks, $heading);
        } catch (FpdiException $e) {
            // Mis. PDF terenkripsi atau xref terkompresi: daftar komentar tetap diberikan.
            report($e);

            return $this->build(null, $marks, $heading);
        }
    }

    private function build(?string $sourcePath, array $marks, string $heading): string
    {
        $pdf = new Fpdi;
        $pageCount = $sourcePath !== null ? $pdf->setSourceFile($sourcePath) : 0;

        $links = $this->appendList($pdf, $marks, $heading, $pageCount);
        $targets = [];

        for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
            $template = $pdf->importPage($pageNo);
            $size = $pdf->getTemplateSize($template);
            // Ukuran dan orientasi mengikuti halaman asli agar tidak terpotong.
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->useTemplate($template, 0, 0, $size['width'], $size['height']);

            foreach ($marks as $index => $mark) {
                if ($mark['page'] !== $pageNo) {
                    continue;
                }
                $targets[$index] = ['page' => $pdf->PageNo(), 'y' => $mark['y1'] * $size['height']];
                $this->drawMark($pdf, $mark, $index + 1, (float) $size['width'], (float) $size['height']);
            }
        }

        foreach ($links as $index => $link) {
            $pdf->SetLink($link, $targets[$index]['y'], $targets[$index]['page']);
        }

        return $pdf->Output('S');
    }

    private function drawMark(Fpdi $pdf, array $mark, int $number, float $pageW, float $pageH): void
    {
        $x = $mark['x1'] * $pageW;
        $top = $mark['y1'] * $pageH;
        $w = ($mark['x2'] - $mark['x1']) * $pageW;
        $h = ($mark['y2'] - $mark['y1']) * $pageH;
        [$r, $g, $b] = $mark['color'];

        // Garis tepi saja agar tulisan di dalam area tetap terbaca.
        $pdf->SetDrawColor($r, $g, $b);
        $pdf->SetLineWidth(0.6);
        $pdf->Rect($x, $top, $w, $h, 'D');

        // Nomor di margin kiri kotak agar tidak menutupi tulisan; di atasnya bila margin sempit.
        $inMargin = $x >= 9;
        $labelX = $inMargin ? $x - 8 : $x;
        $labelTop = $inMargin ? $top : max(0, $top - 5);
        $pdf->SetFillColor($r, $g, $b);
        $pdf->Rect($labelX, $labelTop, 8, 5, 'F');
        $pdf->SetFont('Helvetica', 'B', 8);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Text($labelX + 1, $labelTop + 3.7, (string) $number);

        // Teks komentar di luar kotak: di atas label, atau di bawah kotak bila tidak muat.
        $pdf->SetFont('Helvetica', 'B', 7);
        $pdf->SetTextColor($r, $g, $b);
        $width = min($pageW - 4, min(120, max(60, $w)));
        $lines = $this->wrap($pdf, $this->latin($mark['name'].': '.$mark['comment']), $width);
        if (count($lines) > 3) {
            $lines = array_slice($lines, 0, 3);
            $lines[2] .= '...';
        }
        $lineH = 3.2;
        $first = ($inMargin ? $top : $labelTop) - (count($lines) - 1) * $lineH - 1;
        if ($first < 3) {
            $first = min($pageH - count($lines) * $lineH, $top + $h + $lineH);
        }
        $textX = max(2, min($x, $pageW - $width - 2));
        foreach ($lines as $i => $line) {
            $pdf->Text($textX, $first + $i * $lineH, $line);
        }
    }

    /** @return array<int,int> [indeks catatan => link FPDF] untuk catatan yang halamannya ada */
    private function appendList(Fpdi $pdf, array $marks, string $heading, int $pageCount): array
    {
        $pdf->SetAutoPageBreak(false);
        $pdf->AddPage();
        $pdf->SetY(18);
        $pdf->SetFont('Helvetica', 'B', 14);
        $pdf->SetTextColor(30, 41, 59);
        $pdf->MultiCell(0, 7, $this->latin($heading), 0, 'C');
        if ($pageCount === 0) {
            $pdf->SetFont('Helvetica', '', 9);
            $pdf->SetTextColor(185, 28, 28);
            $pdf->MultiCell(0, 5, $this->latin('Halaman asli tidak dapat disertakan karena format PDF ini tidak didukung. Buka PDF di penampil aplikasi untuk melihat posisi catatan.'), 0, 'C');
        }
        $pdf->Ln(4);
        $this->listHeader($pdf);

        $links = [];
        foreach ($marks as $index => $mark) {
            $pdf->SetFont('Helvetica', '', 9);
            $comment = $this->wrap($pdf, $this->latin($mark['comment']), self::COLUMNS[4] - 3);
            $name = $this->wrap($pdf, $this->latin($mark['name']), self::COLUMNS[2] - 3);
            $height = max(count($comment), count($name), 1) * self::LINE_HEIGHT + 3;

            if ($pdf->GetY() + min($height, 200) > self::LIST_BOTTOM) {
                $pdf->AddPage();
                $pdf->SetY(15);
                $this->listHeader($pdf);
                $pdf->SetFont('Helvetica', '', 9);
            }

            $top = $pdf->GetY();
            $this->listRow($pdf, [
                [(string) ($index + 1)],
                [(string) $mark['page']],
                $name,
                [$this->latin($mark['status'])],
                $comment,
            ], $top, $height, $mark['color']);

            if ($mark['page'] >= 1 && $mark['page'] <= $pageCount) {
                $links[$index] = $pdf->AddLink();
                $pdf->Link(10, $top, array_sum(self::COLUMNS), $height, $links[$index]);
            }
            $pdf->SetXY(10, $top + $height);
        }

        return $links;
    }

    private function listHeader(Fpdi $pdf): void
    {
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->SetFillColor(226, 232, 240);
        $pdf->SetDrawColor(148, 163, 184);
        $pdf->SetLineWidth(0.2);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetX(10);
        foreach (['No', 'Hal', 'Pemberi', 'Status', 'Komentar'] as $i => $title) {
            $pdf->Cell(self::COLUMNS[$i], 8, $title, 1, 0, 'C', true);
        }
        $pdf->Ln(8);
    }

    /** @param array<int,array<int,string>> $cells baris teks per kolom */
    private function listRow(Fpdi $pdf, array $cells, float $top, float $height, array $statusColor): void
    {
        $x = 10.0;
        $pdf->SetDrawColor(148, 163, 184);
        $pdf->SetLineWidth(0.2);
        foreach ($cells as $col => $lines) {
            $pdf->Rect($x, $top, self::COLUMNS[$col], $height, 'D');
            $pdf->SetTextColor(...($col === 3 ? $statusColor : [0, 0, 0]));
            foreach ($lines as $i => $line) {
                $pdf->SetXY($x + 0.5, $top + 1.5 + $i * self::LINE_HEIGHT);
                $pdf->Cell(self::COLUMNS[$col] - 1, self::LINE_HEIGHT, $line, 0, 0, $col < 2 ? 'C' : 'L');
            }
            $x += self::COLUMNS[$col];
        }
    }

    /**
     * Bungkus teks (sudah cp1252) ke lebar dalam mm memakai font aktif.
     * Kata yang lebih lebar dari kolom dipotong per huruf.
     *
     * @return array<int,string>
     */
    private function wrap(Fpdi $pdf, string $text, float $maxWidth): array
    {
        $lines = [];
        $current = '';
        foreach (preg_split('/\s+/', trim($text)) as $word) {
            $candidate = $current === '' ? $word : $current.' '.$word;
            if ($pdf->GetStringWidth($candidate) <= $maxWidth) {
                $current = $candidate;

                continue;
            }
            if ($current !== '') {
                $lines[] = $current;
            }
            while (strlen($word) > 1 && $pdf->GetStringWidth($word) > $maxWidth) {
                $cut = strlen($word) - 1;
                while ($cut > 1 && $pdf->GetStringWidth(substr($word, 0, $cut)) > $maxWidth) {
                    $cut--;
                }
                $lines[] = substr($word, 0, $cut);
                $word = substr($word, $cut);
            }
            $current = $word;
        }
        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines;
    }

    /** Font bawaan FPDF hanya cp1252; simbol di luar itu diberi padanan. */
    private function latin(string $text): string
    {
        $text = strtr($text, [
            '≤' => '<=', '≥' => '>=', '≠' => '!=', '≈' => '~', '→' => '->', '←' => '<-', '−' => '-',
            '₀' => '0', '₁' => '1', '₂' => '2', '₃' => '3', '₄' => '4',
            '₅' => '5', '₆' => '6', '₇' => '7', '₈' => '8', '₉' => '9',
            '⁰' => '^0', '⁴' => '^4', '⁻' => '^-', 'μ' => 'µ',
        ]);

        return mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
    }
}
