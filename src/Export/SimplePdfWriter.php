<?php

declare(strict_types=1);

namespace App\Export;

/**
 * Pure-PHP landscape A4 PDF 1.4 table report generator using built-in Type1 Helvetica fonts.
 */
final class SimplePdfWriter
{
    private const float PAGE_W = 841.89;
    private const float PAGE_H = 595.28;
    private const float MARGIN = 32.0;

    /**
     * @param list<array<string, mixed>> $cases
     * @param array<string, mixed> $stats
     */
    public function buildCasesReport(string $title, array $cases, array $stats): string
    {
        $pages = [];
        $rowsPerPage = 22;
        $chunks = array_chunk($cases, $rowsPerPage);
        if (empty($chunks)) {
            $chunks = [[]];
        }
        $totalPages = count($chunks);

        foreach ($chunks as $pIdx => $chunk) {
            $pageNo = $pIdx + 1;
            $offset = $pIdx * $rowsPerPage;
            $pages[] = $this->renderPageStream($title, $chunk, $stats, $offset, $pageNo, $totalPages);
        }

        return $this->assemblePdf($pages);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, mixed> $stats
     */
    private function renderPageStream(
        string $title,
        array $rows,
        array $stats,
        int $offset,
        int $pageNo,
        int $totalPages
    ): string {
        $s = "0.5 w\n";
        $y = self::PAGE_H - self::MARGIN;

        $s .= $this->text(self::MARGIN, $y, 14, true, $title);
        $y -= 16;
        $subtitle = sprintf(
            'Total Kasus: %d | Total Luas: %s ha | KK Terdampak: %s | Dicetak: %s',
            (int) ($stats['total'] ?? count($rows)),
            number_format((int) ($stats['total_luas'] ?? 0), 0, ',', '.'),
            number_format((int) ($stats['total_kk'] ?? 0), 0, ',', '.'),
            date('d/m/Y H:i')
        );
        $s .= $this->text(self::MARGIN, $y, 9, false, $subtitle);
        $y -= 18;

        // Column widths summing to 777.89 pt
        $cols = [
            ['label' => 'No', 'w' => 28.0],
            ['label' => 'ID', 'w' => 76.0],
            ['label' => 'Ringkasan Konflik', 'w' => 206.0],
            ['label' => 'Kampung / Kec.', 'w' => 144.0],
            ['label' => 'Jenis', 'w' => 86.0],
            ['label' => 'Status', 'w' => 82.0],
            ['label' => 'Luas (ha)', 'w' => 56.0],
            ['label' => 'KK', 'w' => 48.0],
            ['label' => 'Tahun', 'w' => 51.0],
        ];

        $rowH = 18.0;
        $x = self::MARGIN;
        $totalW = array_sum(array_column($cols, 'w'));

        // Header fill
        $s .= sprintf("0.92 0.94 0.93 rg %.2F %.2F %.2F %.2F re f\n", $x, $y - $rowH, $totalW, $rowH);
        $s .= "0 0 0 rg 0.7 0.73 0.71 RG\n";
        $s .= sprintf("%.2F %.2F %.2F %.2F re S\n", $x, $y - $rowH, $totalW, $rowH);

        $cx = $x;
        foreach ($cols as $col) {
            $s .= $this->text($cx + 4, $y - 12.5, 8.5, true, $col['label']);
            $cx += $col['w'];
        }
        $y -= $rowH;

        foreach ($rows as $idx => $c) {
            $no = $offset + $idx + 1;
            if ($idx % 2 === 1) {
                $s .= sprintf("0.97 0.98 0.97 rg %.2F %.2F %.2F %.2F re f\n", $x, $y - $rowH, $totalW, $rowH);
            }
            $s .= "0 0 0 rg 0.85 0.87 0.86 RG\n";
            $s .= sprintf("%.2F %.2F %.2F %.2F re S\n", $x, $y - $rowH, $totalW, $rowH);

            $vals = [
                (string) $no,
                (string) ($c['id'] ?? ''),
                $this->truncate((string) ($c['judul'] ?? ''), 40),
                $this->truncate(($c['kampung'] ?? '') . ', ' . ($c['kec'] ?? ''), 28),
                $this->truncate((string) ($c['jenis'] ?? ''), 16),
                $this->truncate((string) ($c['status'] ?? ''), 15),
                number_format((int) ($c['luas'] ?? 0), 0, ',', '.'),
                number_format((int) ($c['kk'] ?? 0), 0, ',', '.'),
                (string) ($c['tahun'] ?? ''),
            ];

            $cx = $x;
            foreach ($cols as $cIdx => $col) {
                $s .= $this->text($cx + 4, $y - 12.5, 8, false, $vals[$cIdx]);
                $cx += $col['w'];
            }
            $y -= $rowH;
        }

        $s .= $this->text(self::MARGIN, 20, 8, false, "SIG Konflik Agraria Tulang Bawang · SQLite Report · Halaman {$pageNo} dari {$totalPages}");
        return $s;
    }

    private function text(float $x, float $y, float $size, bool $bold, string $text): string
    {
        $font = $bold ? 'F2' : 'F1';
        $safe = $this->pdfEscape($this->toAscii($text));
        return sprintf("BT /%s %.1F Tf %.2F %.2F Td (%s) Tj ET\n", $font, $size, $x, $y, $safe);
    }

    private function toAscii(string $text): string
    {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        $clean = $converted !== false ? $converted : $text;
        return (string) preg_replace('/[^\x20-\x7E]/', ' ', $clean);
    }

    private function pdfEscape(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }

    private function truncate(string $text, int $max): string
    {
        if (strlen($text) <= $max) {
            return $text;
        }
        return substr($text, 0, max(1, $max - 3)) . '...';
    }

    /**
     * @param list<string> $pageStreams
     */
    private function assemblePdf(array $pageStreams): string
    {
        $objects = [];
        // 1: Catalog, 2: Pages, 3: F1 Helvetica, 4: F2 Helvetica-Bold
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>';

        $pageRefs = [];
        $nextId = 5;

        foreach ($pageStreams as $stream) {
            $pageId = $nextId++;
            $contentId = $nextId++;
            $pageRefs[] = "{$pageId} 0 R";

            $objects[$pageId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
                self::PAGE_W,
                self::PAGE_H,
                $contentId
            );
            $objects[$contentId] = sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($stream), $stream);
        }

        $objects[2] = sprintf('<< /Type /Pages /Kids [%s] /Count %d >>', implode(' ', $pageRefs), count($pageRefs));
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefPos = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF\n";
        return $pdf;
    }
}
