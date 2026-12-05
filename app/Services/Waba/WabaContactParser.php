<?php

declare(strict_types=1);

namespace App\Services\Waba;

use App\Imports\Waba\WabaContactsImport;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Turns a campaign contact list into recipients: an Excel / CSV upload, or text pasted from Excel / a list
 * (tab, comma or semicolon separated, one contact per line).
 *
 * - With a header row: the phone column is found by name (phone, mobile, number, whatsapp, contact …), the name
 *   column by name (name, customer name …); every other column becomes a variable source for the template.
 * - Without one (pasted numbers): column 1 = phone, column 2 = name, the rest var1, var2 …
 * - Numbers: digits only; a 10-digit number gets the default country code (91); 10–15 digits are kept.
 * - The same number twice: the first row wins.
 */
class WabaContactParser
{
    private const PHONE_HEADERS = '/^(phone|mobile|number|whatsapp|wa|contact|msisdn|cell)[\s_\-.]*(no|number|num|#)?\.?$|^(phone|mobile|whatsapp|contact)[\s_\-]*(number|no)\.?$|^(customer|cust)[\s_\-]*(mobile|phone|contact)[\s_\-]*(no|number)?\.?$/i';

    private const NAME_HEADERS = '/^((customer|cust|contact|full|first)[\s_\-]*)?name$/i';

    /**
     * @return array{columns: list<string>, rows: list<array{phone: string, name: ?string, data: array<string, string>}>, invalid: list<array{line: int, value: string, reason: string}>, duplicates: int}
     */
    public function fromUpload(UploadedFile $file): array
    {
        $sheets = Excel::toArray(new WabaContactsImport, $file);

        return $this->parse($sheets[0] ?? []);
    }

    /**
     * @return array{columns: list<string>, rows: list<array{phone: string, name: ?string, data: array<string, string>}>, invalid: list<array{line: int, value: string, reason: string}>, duplicates: int}
     */
    public function fromText(string $text): array
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($text)) ?: [];
        $separator = str_contains($text, "\t") ? "\t" : (str_contains($text, ';') && ! str_contains($text, ',') ? ';' : ',');
        $rows = array_map(fn (string $line) => str_getcsv($line, $separator, '"', ''), array_filter($lines, fn ($l) => trim($l) !== ''));

        return $this->parse(array_values($rows));
    }

    /**
     * @param  list<array<int, mixed>>  $rows
     * @return array{columns: list<string>, rows: list<array{phone: string, name: ?string, data: array<string, string>}>, invalid: list<array{line: int, value: string, reason: string}>, duplicates: int}
     */
    public function parse(array $rows): array
    {
        $rows = array_values(array_filter($rows, fn ($r) => collect((array) $r)->contains(fn ($v) => trim($this->cell($v)) !== '')));
        if ($rows === []) {
            throw ValidationException::withMessages(['contacts' => 'No contacts found: the list is empty.']);
        }

        $first = array_map(fn ($v) => trim($this->cell($v)), (array) $rows[0]);
        $hasHeader = $this->looksLikeHeader($first);
        $headers = $hasHeader ? $this->uniqueHeaders($first) : $this->defaultHeaders(max(array_map(fn ($r) => count((array) $r), $rows)));
        $phoneIndex = $this->findIndex($headers, self::PHONE_HEADERS) ?? 0;
        $nameIndex = $this->findIndex($headers, self::NAME_HEADERS) ?? ($hasHeader ? null : ($phoneIndex === 1 ? null : 1));
        if (! $hasHeader && $nameIndex !== null && $nameIndex >= count($headers)) {
            $nameIndex = null;
        }
        $columns = array_values(array_filter($headers, fn ($h, $i) => $i !== $phoneIndex && $i !== $nameIndex && $h !== '', ARRAY_FILTER_USE_BOTH));

        $max = (int) config('waba.max_recipients', 50000);
        $out = [];
        $seen = [];
        $invalid = [];
        $duplicates = 0;
        foreach (array_slice($rows, $hasHeader ? 1 : 0) as $i => $row) {
            $line = $i + ($hasHeader ? 2 : 1);
            $row = array_map(fn ($v) => trim($this->cell($v)), (array) $row);
            $raw = $row[$phoneIndex] ?? '';
            $phone = $this->normalisePhone($raw);
            if ($phone === null) {
                $invalid[] = ['line' => $line, 'value' => $raw, 'reason' => $raw === '' ? 'no number' : 'not a valid mobile number'];

                continue;
            }
            if (isset($seen[$phone])) {
                $duplicates++;

                continue;
            }
            $seen[$phone] = true;
            $data = [];
            foreach ($headers as $index => $header) {
                if ($index !== $phoneIndex && $index !== $nameIndex && $header !== '') {
                    $data[$header] = mb_substr($row[$index] ?? '', 0, 1000);
                }
            }
            $out[] = ['phone' => $phone, 'name' => $nameIndex !== null && ($row[$nameIndex] ?? '') !== '' ? mb_substr($row[$nameIndex], 0, 150) : null, 'data' => $data];
            if (count($out) > $max) {
                throw ValidationException::withMessages(['contacts' => 'A campaign can hold at most '.number_format($max).' contacts; split the list.']);
            }
        }
        if ($out === []) {
            throw ValidationException::withMessages(['contacts' => 'No valid mobile number found ('.count($invalid).' rows rejected). Put the numbers in the first column, or name the column "Phone" / "Mobile".']);
        }

        return ['columns' => $columns, 'rows' => $out, 'invalid' => $invalid, 'duplicates' => $duplicates];
    }

    /** Digits with country code (no +), or null when it cannot be a mobile number. */
    public function normalisePhone(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        $hadPlus = str_starts_with($raw, '+');
        $digits = (string) preg_replace('/\D/', '', $raw);
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
            $hadPlus = true;
        }
        $cc = (string) config('waba.default_country_code', '91');
        if (! $hadPlus) {
            if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
                $digits = substr($digits, 1);
            }
            if (strlen($digits) === 10) {
                $digits = $cc.$digits;
            }
        }
        if (strlen($digits) < 11 || strlen($digits) > 15) {
            return null;
        }
        // Indian mobiles start with 6–9
        if ($cc === '91' && str_starts_with($digits, '91') && strlen($digits) === 12 && ! preg_match('/^91[6-9]/', $digits)) {
            return null;
        }

        return $digits;
    }

    /** A spreadsheet cell as text: whole numbers without ".0" or exponent (9876543210, not 9.87654321E+9). */
    private function cell(mixed $value): string
    {
        if (is_float($value) && floor($value) === $value && abs($value) < 1e16) {
            return number_format($value, 0, '', '');
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return is_scalar($value) ? (string) $value : '';
    }

    /** @param list<string> $first */
    private function looksLikeHeader(array $first): bool
    {
        foreach ($first as $value) {
            if ($value !== '' && $this->normalisePhone($value) !== null) {
                return false;   // a number in the first row: it is data
            }
        }

        return collect($first)->contains(fn ($v) => $v !== '' && preg_match('/[A-Za-z]/', $v));
    }

    /**
     * @param  list<string>  $headers
     * @return list<string>
     */
    private function uniqueHeaders(array $headers): array
    {
        $seen = [];

        return array_map(function (string $h, int $i) use (&$seen) {
            $h = mb_substr($h, 0, 60);
            if ($h === '') {
                $h = 'Column '.($i + 1);
            }
            $key = mb_strtolower($h);
            $seen[$key] = ($seen[$key] ?? 0) + 1;

            return $seen[$key] > 1 ? $h.' ('.$seen[$key].')' : $h;
        }, $headers, array_keys($headers));
    }

    /** @return list<string> phone, name, var1, var2 … */
    private function defaultHeaders(int $count): array
    {
        $headers = ['phone', 'name'];
        for ($i = 3; $i <= $count; $i++) {
            $headers[] = 'var'.($i - 2);
        }

        return array_slice($headers, 0, max(1, $count));
    }

    /** @param list<string> $headers */
    private function findIndex(array $headers, string $pattern): ?int
    {
        foreach ($headers as $i => $h) {
            if (preg_match($pattern, trim($h))) {
                return $i;
            }
        }

        return null;
    }
}
