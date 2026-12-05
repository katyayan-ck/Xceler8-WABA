<?php

declare(strict_types=1);

namespace App\Services\Vehicle;

/**
 * Colour swatches for vehicle lists (DEC-205): a variant's stored hex (`color_hex`) wins; without one the colour is
 * worked out from its name against a fixed palette of colour words — the closest match, typo-tolerant ("TURQUOISH",
 * "ELECTIC") and reading run-together names ("MIDNIGHTBLACK", "KINGBLUE"). A later, clearly different colour word, "DT"
 * (dual tone) or "STHBLK" paints a second (roof) colour.
 *
 *   ColourHexService::normalise('1f3a93');          // '#1F3A93' (null when not a hex code)
 *   app(ColourHexService::class)->swatch('EVEREST WHITE STHBLK', null);
 *   → ['name' => 'EVEREST WHITE STHBLK', 'hex' => '#F4F5F0', 'roof' => '#232326', 'guessed' => true]
 */
final class ColourHexService
{
    /** Colour words that stand on their own (the base colours and named shades). */
    private const COLOURS = [
        'WHITE' => '#F4F5F0', 'BLACK' => '#1C1C1E', 'SILVER' => '#C3C6C8', 'GREY' => '#7D8085', 'GRAY' => '#7D8085',
        'BLUE' => '#1F4E9C', 'RED' => '#C62828', 'GREEN' => '#2E7D32', 'YELLOW' => '#F2C500', 'BEIGE' => '#D8C8A8',
        'BROWN' => '#6B4A33', 'PINK' => '#E58FAC', 'ORANGE' => '#F57C00', 'PURPLE' => '#6A3D9A', 'VIOLET' => '#7F5AB8',
        'COPPER' => '#B87333', 'BRONZE' => '#CD7F32', 'GOLD' => '#CFAE5B', 'MAROON' => '#6D1A24', 'NAVY' => '#1B2A4A',
        'TEAL' => '#1F7A7A', 'OLIVE' => '#6B6B2E', 'CREAM' => '#EFE6CF', 'FOREST' => '#2F4F3A', 'SIENNA' => '#A0522D',
        'SAFFRON' => '#F4A825', 'RUBY' => '#9B111E', 'DESERT' => '#C8B48A', 'JAVA' => '#4B3621', 'SAND' => '#CBB98F',
        'GRAPHITE' => '#41424C', 'CHARCOAL' => '#36454F', 'WINE' => '#722F37', 'AQUA' => '#3FB8C4',
    ];

    /** Shade words that refine the colour word after them ("OXFORD BLUE", "CITRINE YELLOW"), or stand alone. */
    private const SHADES = [
        'OXFORD' => '#1C2A48', 'ARCTIC' => '#9CC3DE', 'ELECTRIC' => '#1E6FD9', 'NEBULA' => '#2C3E70', 'JEANS' => '#3B5F8A',
        'OCEANIC' => '#1F6E8C', 'REGAL' => '#23397A', 'LILAC' => '#B6A3D6', 'ROYAL' => '#2A4BA0', 'CITRINE' => '#E4C324',
        'GOLDEN' => '#D4A62A', 'DUNE' => '#CDB891', 'TANGO' => '#D2382A', 'CRIMSON' => '#A51C30', 'TURQUOISE' => '#30B5B0',
        'ROSE' => '#E07A93', 'PEARL' => '#F0EEE6', 'MIDNIGHT' => '#1A1B26', 'STEALTH' => '#232326', 'GALAXY' => '#5F6368',
        'CONCRETE' => '#95999A', 'BATTLESHIP' => '#848482', 'LAKESIDE' => '#7A5C45',
    ];

    /** Short marks for a black second colour. */
    private const ROOF_MARKS = ['DT' => '#1C1C1E', 'STHBLK' => '#232326'];

    /** A neutral fill when nothing in the name is a colour. */
    public const FALLBACK = '#9AA0A6';

    /** RGB distance below which a second colour word is the same colour (no roof). */
    private const SAME = 70.0;

    /** @var array<string, array{hex: string, roof: string|null, matched: bool}> name → guess */
    private array $memo = [];

    /** A hex code as `#RRGGBB` ("abc", "#aabbcc", "AABBCC" are accepted), or null when the value is not one. */
    public static function normalise(?string $value): ?string
    {
        $hex = strtoupper(ltrim(trim((string) $value), '#'));
        if (preg_match('/^[0-9A-F]{3}$/', $hex)) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        return preg_match('/^[0-9A-F]{6}$/', $hex) ? '#'.$hex : null;
    }

    /**
     * One swatch: the stored hex when there is one, else the closest colour of the name.
     *
     * @return array{name: string, hex: string, roof: string|null, guessed: bool}
     */
    public function swatch(string $name, ?string $hex = null): array
    {
        $stored = self::normalise($hex);
        if ($stored !== null) {
            return ['name' => $name, 'hex' => $stored, 'roof' => null, 'guessed' => false];
        }
        $guess = $this->guess($name);

        return ['name' => $name, 'hex' => $guess['hex'], 'roof' => $guess['roof'], 'guessed' => true];
    }

    /**
     * The closest colour of a name: `matched` is false when no word of it is a colour (the neutral fill is used).
     *
     * @return array{hex: string, roof: string|null, matched: bool}
     */
    public function guess(string $name): array
    {
        $key = strtoupper(trim($name));

        return $this->memo[$key] ??= $this->resolve($key);
    }

    /** @return array{hex: string, roof: string|null, matched: bool} */
    private function resolve(string $name): array
    {
        $tokens = preg_split('/[^A-Z]+/', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $colours = [];
        for ($i = 0, $n = count($tokens); $i < $n; $i++) {
            if (isset(self::ROOF_MARKS[$tokens[$i]])) {
                $colours[] = self::ROOF_MARKS[$tokens[$i]];

                continue;
            }
            $shade = $this->match($tokens[$i], self::SHADES);
            if ($shade !== null) {
                $colours[] = $shade;
                if ($i + 1 < $n && $this->match($tokens[$i + 1], self::COLOURS) !== null) {
                    $i++;   // "OXFORD BLUE" is one colour: the shade
                }

                continue;
            }
            $colour = $this->match($tokens[$i], self::COLOURS) ?? $this->runTogether($tokens[$i]);
            if ($colour !== null) {
                $colours[] = $colour;
            }
        }
        if ($colours === []) {
            return ['hex' => self::FALLBACK, 'roof' => null, 'matched' => false];
        }
        $roof = null;
        foreach (array_slice($colours, 1) as $other) {
            if ($this->distance($colours[0], $other) > self::SAME) {
                $roof = $other;
                break;
            }
        }

        return ['hex' => $colours[0], 'roof' => $roof, 'matched' => true];
    }

    /**
     * A word's colour from a palette: exact, or one letter off for words of five letters or more.
     *
     * @param  array<string, string>  $palette
     */
    private function match(string $word, array $palette): ?string
    {
        if (isset($palette[$word])) {
            return $palette[$word];
        }
        if (strlen($word) >= 5) {
            foreach ($palette as $key => $hex) {
                if (strlen($key) >= 5 && levenshtein($word, $key) <= 1) {
                    return $hex;
                }
            }
        }

        return null;
    }

    /** A run-together name ("MIDNIGHTBLACK", "KINGBLUE"): the colour word it ends with. */
    private function runTogether(string $word): ?string
    {
        if (strlen($word) < 7) {
            return null;
        }
        foreach (self::COLOURS as $key => $hex) {
            if (strlen($key) >= 4 && str_ends_with($word, $key)) {
                return $hex;
            }
        }

        return null;
    }

    /** Euclidean RGB distance of two `#RRGGBB` codes. */
    private function distance(string $a, string $b): float
    {
        [$r1, $g1, $b1] = sscanf($a, '#%02x%02x%02x') ?? [0, 0, 0];
        [$r2, $g2, $b2] = sscanf($b, '#%02x%02x%02x') ?? [0, 0, 0];

        return sqrt(($r1 - $r2) ** 2 + ($g1 - $g2) ** 2 + ($b1 - $b2) ** 2);
    }
}
