<?php

declare(strict_types=1);

namespace App\Support\Workbook;

use RuntimeException;
use XMLReader;
use ZipArchive;

/**
 * A streaming .xlsx reader for very large workbooks (DEC-265: the OEM dealer-system exports run to 50 MB+ and tens of
 * thousands of rows × 160 columns, which PhpSpreadsheet cannot hold in memory). It reads the sheet XML inside the zip
 * with XMLReader, one row at a time — memory stays flat whatever the sheet size; only the workbook's shared-string
 * table is kept (once per file).
 *
 * Values come back as Excel stores them: text, the number as written (dates are Excel serial numbers — the readers
 * convert them), a formula's last saved value, booleans as 1 / 0, error values (#N/A …) as null. Same contract as
 * `PricingWorkbookReader::rows()`: `row number (1-based) => cells (0-based)`, empty rows skipped, columns capped.
 *
 *   foreach (app(XlsxStreamReader::class)->rows($path, 'Retail', 2, 'FF') as $rowNo => $cells) { … }
 */
class XlsxStreamReader
{
    /** @var array<string, list<string>> shared strings per file path */
    private array $strings = [];

    /** @var array<string, array<string, string>> per file path: sheet title => its XML path inside the zip */
    private array $sheets = [];

    /** @return list<string> the sheet titles, in workbook order */
    public function sheetNames(string $path): array
    {
        return array_keys($this->sheetPaths($path));
    }

    /** The last row of a sheet from its `<dimension>` (0 when the sheet does not say) — the progress total. */
    public function rowCount(string $path, string $sheet): int
    {
        $xml = $this->open($path, $sheet);
        try {
            while ($xml->read()) {
                if ($xml->nodeType === XMLReader::ELEMENT && $xml->localName === 'dimension') {
                    $ref = (string) $xml->getAttribute('ref');

                    return preg_match('/(\d+)$/', $ref, $m) ? (int) $m[1] : 0;
                }
                if ($xml->nodeType === XMLReader::ELEMENT && $xml->localName === 'sheetData') {
                    return 0;
                }
            }

            return 0;
        } finally {
            $xml->close();
        }
    }

    /**
     * The rows of one sheet from `$fromRow`, columns 1 … `$maxCol` (null = all).
     *
     * @return \Generator<int, list<mixed>>
     */
    public function rows(string $path, string $sheet, int $fromRow = 1, ?string $maxCol = null): \Generator
    {
        $strings = $this->sharedStrings($path);
        $max = $maxCol === null ? PHP_INT_MAX : self::columnIndex($maxCol);
        $xml = $this->open($path, $sheet);
        try {
            $rowNo = 0;
            $cells = [];
            $inRow = false;
            $col = 0;
            $type = '';
            $value = null;
            $inValue = false;
            $inInline = false;
            while ($xml->read()) {
                $node = $xml->nodeType;
                $name = $xml->localName;
                if ($node === XMLReader::ELEMENT && $name === 'row') {
                    $rowNo = (int) ($xml->getAttribute('r') ?? ($rowNo + 1));
                    $cells = [];
                    $inRow = ! $xml->isEmptyElement;
                    if (! $inRow && $rowNo >= $fromRow) {
                        continue;   // <row/> without cells
                    }
                } elseif ($node === XMLReader::END_ELEMENT && $name === 'row') {
                    $inRow = false;
                    if ($rowNo >= $fromRow && $cells !== []) {
                        $last = max(array_keys($cells));
                        $out = array_fill(0, $last + 1, null);
                        foreach ($cells as $i => $v) {
                            $out[$i] = $v;
                        }
                        if (array_filter($out, fn ($v) => $v !== null && trim((string) $v) !== '') !== []) {
                            yield $rowNo => $out;
                        }
                    }
                } elseif ($inRow && $node === XMLReader::ELEMENT && $name === 'c') {
                    $ref = (string) $xml->getAttribute('r');
                    $col = $ref !== '' ? self::columnIndex((string) preg_replace('/\d+/', '', $ref)) : ($col + 1);
                    $type = (string) ($xml->getAttribute('t') ?? '');
                    $value = null;
                    if ($xml->isEmptyElement) {
                        continue;
                    }
                } elseif ($inRow && $node === XMLReader::END_ELEMENT && $name === 'c') {
                    if ($rowNo >= $fromRow && $col <= $max && $value !== null) {
                        $cells[$col - 1] = match ($type) {
                            's' => $strings[(int) $value] ?? null,
                            'b' => $value === '1' ? '1' : '0',
                            'e' => null,
                            default => $value,
                        };
                    }
                } elseif ($inRow && $node === XMLReader::ELEMENT && $name === 'v') {
                    $inValue = true;
                } elseif ($inRow && $node === XMLReader::END_ELEMENT && $name === 'v') {
                    $inValue = false;
                } elseif ($inRow && $node === XMLReader::ELEMENT && $name === 'is') {
                    $inInline = true;
                    $value = '';
                } elseif ($inRow && $node === XMLReader::END_ELEMENT && $name === 'is') {
                    $inInline = false;
                } elseif ($inRow && ($node === XMLReader::TEXT || $node === XMLReader::CDATA || $node === XMLReader::SIGNIFICANT_WHITESPACE)) {
                    if ($inValue) {
                        $value = ($value ?? '').$xml->value;
                    } elseif ($inInline) {
                        $value .= $xml->value;
                    }
                }
            }
        } finally {
            $xml->close();
        }
    }

    /** 'A' → 1, 'FF' → 162. */
    public static function columnIndex(string $letters): int
    {
        $n = 0;
        foreach (str_split(strtoupper($letters)) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n;
    }

    /** An XMLReader positioned at the start of a sheet's XML. */
    private function open(string $path, string $sheet): XMLReader
    {
        $inner = $this->sheetPaths($path)[$sheet] ?? null;
        if ($inner === null) {
            throw new RuntimeException("Sheet \"{$sheet}\" is not in the workbook.");
        }
        $xml = new XMLReader;
        if (! $xml->open('zip://'.$path.'#'.$inner, null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE)) {
            throw new RuntimeException("Sheet \"{$sheet}\" could not be opened.");
        }

        return $xml;
    }

    /** @return array<string, string> sheet title => XML path inside the zip */
    private function sheetPaths(string $path): array
    {
        if (isset($this->sheets[$path])) {
            return $this->sheets[$path];
        }
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('The file is not a readable .xlsx workbook.');
        }
        try {
            $targets = [];
            $rels = (string) $zip->getFromName('xl/_rels/workbook.xml.rels');
            if (preg_match_all('/<Relationship\b[^>]*>/', $rels, $tags)) {
                foreach ($tags[0] as $tag) {
                    if (preg_match('/\bId="([^"]+)"/', $tag, $id) && preg_match('/\bTarget="([^"]+)"/', $tag, $target)) {
                        $t = ltrim(html_entity_decode($target[1], ENT_QUOTES | ENT_XML1), '/');
                        $targets[$id[1]] = str_starts_with($t, 'xl/') ? $t : 'xl/'.$t;
                    }
                }
            }
            $sheets = [];
            $book = (string) $zip->getFromName('xl/workbook.xml');
            if (preg_match_all('/<sheet\b[^>]*>/', $book, $tags)) {
                foreach ($tags[0] as $tag) {
                    if (preg_match('/\bname="([^"]*)"/', $tag, $name) && preg_match('/\br:id="([^"]+)"/', $tag, $rid) && isset($targets[$rid[1]])) {
                        $sheets[html_entity_decode($name[1], ENT_QUOTES | ENT_XML1)] = $targets[$rid[1]];
                    }
                }
            }
        } finally {
            $zip->close();
        }

        return $this->sheets[$path] = $sheets;
    }

    /** @return list<string> the shared-string table (rich text joined) */
    private function sharedStrings(string $path): array
    {
        if (isset($this->strings[$path])) {
            return $this->strings[$path];
        }
        $strings = [];
        $zip = new ZipArchive;
        $has = false;
        if ($zip->open($path) === true) {
            $has = $zip->locateName('xl/sharedStrings.xml') !== false;
            $zip->close();
        }
        if ($has) {
            $xml = new XMLReader;
            $xml->open('zip://'.$path.'#xl/sharedStrings.xml', null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
            $current = null;
            $inText = false;
            $inPhonetic = false;
            while ($xml->read()) {
                $node = $xml->nodeType;
                $name = $xml->localName;
                if ($node === XMLReader::ELEMENT && $name === 'si') {
                    $current = '';
                    if ($xml->isEmptyElement) {
                        $strings[] = '';
                        $current = null;
                    }
                } elseif ($node === XMLReader::END_ELEMENT && $name === 'si') {
                    $strings[] = (string) $current;
                    $current = null;
                } elseif ($node === XMLReader::ELEMENT && $name === 'rPh') {
                    $inPhonetic = ! $xml->isEmptyElement;   // phonetic hints are not part of the text
                } elseif ($node === XMLReader::END_ELEMENT && $name === 'rPh') {
                    $inPhonetic = false;
                } elseif ($node === XMLReader::ELEMENT && $name === 't') {
                    $inText = ! $xml->isEmptyElement;
                } elseif ($node === XMLReader::END_ELEMENT && $name === 't') {
                    $inText = false;
                } elseif ($inText && ! $inPhonetic && $current !== null
                    && ($node === XMLReader::TEXT || $node === XMLReader::CDATA || $node === XMLReader::SIGNIFICANT_WHITESPACE)) {
                    $current .= $xml->value;
                }
            }
            $xml->close();
        }

        return $this->strings[$path] = $strings;
    }
}
