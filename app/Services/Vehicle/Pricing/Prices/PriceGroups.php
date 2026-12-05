<?php

declare(strict_types=1);

namespace App\Services\Vehicle\Pricing\Prices;

use App\Models\Vehicle\Pricing\Pricing;

/**
 * Price groups (DEC-227 F, DEC-228): the colours of one OEM code (without its 2-character colour) that share every price
 * amount have ONE live price row and ONE snapshot set, stored under the group's lowest full code; the row's `colours`
 * holds `CC:NAME,CC:NAME`. Every reader that is given a colour's full code asks `representative()` for the code its
 * price lives under. Scoped binding: the map is built once per request / queued job from the live normal-channel rows.
 *
 *   PriceGroups::stem('XUV7AX7MT01GR')        → 'XUV7AX7MT01'
 *   PriceGroups::format(['GR' => 'GREEN', 'KT' => null]) → 'GR:GREEN,KT:KT'
 *   app(PriceGroups::class)->representative('XUV7AX7MT01KT') → 'XUV7AX7MT01BG' (the group's row)
 */
final class PriceGroups
{
    /** @var array<string, string>|null member full code => representative full code */
    private ?array $map = null;

    /** The OEM code without its 2-character colour (FR-VEH-01). */
    public static function stem(string $code): string
    {
        $code = strtoupper(trim($code));

        return strlen($code) > 2 ? substr($code, 0, -2) : $code;
    }

    /** The 2-character colour code at the end of a full OEM code. */
    public static function colourCode(string $code): string
    {
        return strtoupper(substr(trim($code), -2));
    }

    /**
     * `CC:NAME,CC:NAME` from colour code => name (the code when a colour has no name), sorted by code.
     *
     * @param  array<string, string|null>  $colours
     */
    public static function format(array $colours): string
    {
        ksort($colours);
        $parts = [];
        foreach ($colours as $code => $name) {
            $name = trim(str_replace([',', ':'], ' ', (string) $name));
            $parts[] = strtoupper((string) $code).':'.($name === '' ? strtoupper((string) $code) : strtoupper($name));
        }

        return implode(',', $parts);
    }

    /**
     * DEC-248 (owner 07-11): the colours as a screen shows them — the names only, comma-separated ("XM, STEALTH BLACK" for
     * "XM:XM,XJ:STEALTH BLACK"); a plain colour code when there are no pairs. The `CODE:Name` form is for the bulk edit
     * screen and the Vehicle Info workbook only.
     */
    public static function names(?string $colours, string $fallback = ''): string
    {
        $parsed = self::parse($colours);

        return $parsed === [] ? $fallback : implode(', ', array_values($parsed));
    }

    /**
     * colour code => name of a `colours` value ([] for null / blank).
     *
     * @return array<string, string>
     */
    public static function parse(?string $colours): array
    {
        $out = [];
        foreach (array_filter(array_map('trim', explode(',', (string) $colours))) as $pair) {
            [$code, $name] = array_pad(explode(':', $pair, 2), 2, '');
            $out[strtoupper(trim($code))] = trim($name) !== '' ? trim($name) : strtoupper(trim($code));
        }

        return $out;
    }

    /**
     * The full codes of a group's colours (stem + each colour code).
     *
     * @return list<string>
     */
    public static function memberCodes(string $representative, ?string $colours): array
    {
        $parsed = self::parse($colours);
        if ($parsed === []) {
            return [strtoupper($representative)];
        }
        $stem = self::stem($representative);

        return array_map(fn (string $cc) => $stem.$cc, array_keys($parsed));
    }

    /** The full code a colour's price lives under (itself when it is not in a group). */
    public function representative(string $code): string
    {
        $code = strtoupper(trim($code));

        return $this->map()[$code] ?? $code;
    }

    /**
     * Every member's full code => its group's representative code (live normal-channel rows with colours).
     *
     * @return array<string, string>
     */
    public function map(): array
    {
        if ($this->map !== null) {
            return $this->map;
        }
        $this->map = [];
        Pricing::query()->where('channel', 'normal')->where('is_active', true)->whereNotNull('colours')
            ->get(['model_code', 'colours'])->each(function (Pricing $row) {
                foreach (self::memberCodes((string) $row->model_code, $row->colours) as $member) {
                    $this->map[$member] = strtoupper((string) $row->model_code);
                }
            });

        return $this->map;
    }

    /** Drop the cached map (after a price import or fold in the same process). */
    public function forget(): void
    {
        $this->map = null;
    }
}
