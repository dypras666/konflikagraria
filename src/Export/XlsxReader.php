<?php

declare(strict_types=1);

namespace App\Export;

use RuntimeException;
use SimpleXMLElement;

/**
 * Minimal pure-PHP OOXML (.xlsx) reader using zlib inflate + SimpleXML (no ext-zip required).
 */
final class XlsxReader
{
    /**
     * Read the first worksheet into a list of rows (each row is a list of cell strings).
     *
     * @return list<list<string>>
     */
    public function readFile(string $path): array
    {
        $binary = file_get_contents($path);
        if ($binary === false || $binary === '') {
            throw new RuntimeException('Berkas Excel tidak dapat dibaca.');
        }

        $entries = $this->unpackZip($binary);
        $sheetXml = $entries['xl/worksheets/sheet1.xml'] ?? null;
        if ($sheetXml === null) {
            foreach ($entries as $name => $content) {
                if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name)) {
                    $sheetXml = $content;
                    break;
                }
            }
        }
        if ($sheetXml === null) {
            throw new RuntimeException('Worksheet tidak ditemukan di dalam berkas XLSX.');
        }

        $sharedStrings = [];
        if (isset($entries['xl/sharedStrings.xml'])) {
            $sharedStrings = $this->parseSharedStrings($entries['xl/sharedStrings.xml']);
        }

        return $this->parseWorksheet($sheetXml, $sharedStrings);
    }

    /**
     * @return list<string>
     */
    private function parseSharedStrings(string $xml): array
    {
        $sx = @simplexml_load_string($xml);
        if ($sx === false) {
            return [];
        }

        $strings = [];
        foreach ($sx->si as $si) {
            if (isset($si->t)) {
                $strings[] = (string) $si->t;
                continue;
            }
            $text = '';
            foreach ($si->r as $run) {
                $text .= (string) ($run->t ?? '');
            }
            $strings[] = $text;
        }
        return $strings;
    }

    /**
     * @param list<string> $sharedStrings
     * @return list<list<string>>
     */
    private function parseWorksheet(string $xml, array $sharedStrings): array
    {
        $sx = @simplexml_load_string($xml);
        if ($sx === false) {
            throw new RuntimeException('Format XML worksheet XLSX tidak valid.');
        }

        $rows = [];
        $sheetData = $sx->sheetData ?? null;
        if ($sheetData === null) {
            return [];
        }

        foreach ($sheetData->row as $rowNode) {
            $cells = [];
            $maxCol = -1;
            $fallbackCol = 0;

            foreach ($rowNode->c as $cell) {
                $ref = (string) ($cell['r'] ?? '');
                $colIdx = $ref !== '' ? $this->colIndexFromRef($ref) : $fallbackCol;
                $fallbackCol = $colIdx + 1;
                if ($colIdx > $maxCol) {
                    $maxCol = $colIdx;
                }

                $type = (string) ($cell['t'] ?? '');
                $value = $this->extractCellValue($cell, $type, $sharedStrings);
                $cells[$colIdx] = $value;
            }

            if ($maxCol < 0) {
                continue;
            }

            $denseRow = [];
            for ($i = 0; $i <= $maxCol; $i++) {
                $denseRow[] = $cells[$i] ?? '';
            }
            $rows[] = $denseRow;
        }

        return $rows;
    }

    /**
     * @param list<string> $sharedStrings
     */
    private function extractCellValue(SimpleXMLElement $cell, string $type, array $sharedStrings): string
    {
        if ($type === 's') {
            $idx = (int) ($cell->v ?? -1);
            return $sharedStrings[$idx] ?? '';
        }
        if ($type === 'inlineStr') {
            if (isset($cell->is->t)) {
                return (string) $cell->is->t;
            }
            $text = '';
            if (isset($cell->is->r)) {
                foreach ($cell->is->r as $run) {
                    $text .= (string) ($run->t ?? '');
                }
            }
            return $text;
        }
        return isset($cell->v) ? (string) $cell->v : '';
    }

    private function colIndexFromRef(string $ref): int
    {
        if (!preg_match('/^([A-Z]+)\d+$/i', $ref, $m)) {
            return 0;
        }
        $letters = strtoupper($m[1]);
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - 64);
        }
        return $index - 1;
    }

    /**
     * @return array<string, string>
     */
    private function unpackZip(string $binary): array
    {
        $eocdPos = strrpos($binary, "\x50\x4b\x05\x06");
        if ($eocdPos === false) {
            throw new RuntimeException('Berkas bukan arsip XLSX (ZIP) yang valid.');
        }

        $eocd = unpack('Vsig/vdisk/vcdDisk/ventriesDisk/ventriesTotal/VcdSize/VcdOffset/vcommentLen', substr($binary, $eocdPos, 22));
        if (!is_array($eocd)) {
            throw new RuntimeException('Header ZIP XLSX rusak.');
        }

        $pos = (int) $eocd['cdOffset'];
        $total = (int) $eocd['entriesTotal'];
        $entries = [];

        for ($i = 0; $i < $total; $i++) {
            if (substr($binary, $pos, 4) !== "\x50\x4b\x01\x02") {
                break;
            }
            $cd = unpack(
                'Vsig/vverMade/vverNeed/vflag/vmethod/vmtime/vmdate/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen/vcommentLen/vdisk/vintAttr/VextAttr/VlocalOffset',
                substr($binary, $pos, 46)
            );
            if (!is_array($cd)) {
                break;
            }

            $name = substr($binary, $pos + 46, (int) $cd['nameLen']);
            $pos += 46 + (int) $cd['nameLen'] + (int) $cd['extraLen'] + (int) $cd['commentLen'];

            $localOffset = (int) $cd['localOffset'];
            $lh = unpack('Vsig/vver/vflag/vmethod/vmtime/vmdate/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen', substr($binary, $localOffset, 30));
            if (!is_array($lh)) {
                continue;
            }

            $dataStart = $localOffset + 30 + (int) $lh['nameLen'] + (int) $lh['extraLen'];
            $rawData = substr($binary, $dataStart, (int) $cd['compSize']);
            $method = (int) $cd['method'];

            if ($method === 0) {
                $entries[$name] = $rawData;
            } elseif ($method === 8) {
                $inflated = @gzinflate($rawData);
                if ($inflated !== false) {
                    $entries[$name] = $inflated;
                }
            }
        }

        return $entries;
    }
}
