<?php

namespace Tests\Unit\Vehicle;

use App\Services\Vehicle\ColourHexService;
use PHPUnit\Framework\TestCase;

/**
 * DEC-205: a stored hex wins; without one the colour is the closest match of its name — shade words, typos,
 * run-together names and a dual-tone second colour.
 */
class ColourHexServiceTest extends TestCase
{
    public function test_hex_codes_are_normalised_or_refused(): void
    {
        $this->assertSame('#1F3A93', ColourHexService::normalise('1f3a93'));
        $this->assertSame('#AABBCC', ColourHexService::normalise(' #abc '));
        $this->assertNull(ColourHexService::normalise('#12345'));
        $this->assertNull(ColourHexService::normalise('RED'));
        $this->assertNull(ColourHexService::normalise(null));
    }

    public function test_a_stored_hex_wins_over_the_name(): void
    {
        $swatch = (new ColourHexService)->swatch('TANGO RED', '#00ff00');

        $this->assertSame(['name' => 'TANGO RED', 'hex' => '#00FF00', 'roof' => null, 'guessed' => false], $swatch);
    }

    public function test_the_closest_colour_is_read_from_the_name(): void
    {
        $hexes = new ColourHexService;

        $this->assertSame($hexes->guess('WHITE')['hex'], $hexes->guess('EVEREST WHITE-SATIN')['hex'], 'adjectives are skipped');
        $this->assertNotSame($hexes->guess('BLUE')['hex'], $hexes->guess('OXFORD BLUE')['hex'], 'a shade word refines its colour');
        $this->assertSame($hexes->guess('TURQUOISE GREEN')['hex'], $hexes->guess('TURQUOISH GREEN')['hex'], 'one letter off still matches');
        $this->assertSame($hexes->guess('BLACK')['hex'], $hexes->guess('MIDNIGHTBLACK')['hex'], 'run-together names');
        $this->assertSame(['hex' => ColourHexService::FALLBACK, 'roof' => null, 'matched' => false], $hexes->guess('ZQ MYSTERY'));
    }

    public function test_a_dual_tone_name_gets_a_roof_colour(): void
    {
        $hexes = new ColourHexService;

        $this->assertSame($hexes->guess('BLACK')['hex'], $hexes->guess('EVEREST WHITE DT')['roof'], 'DT = black roof');
        $this->assertSame($hexes->guess('COPPER')['hex'], $hexes->guess('GALAXY GREY COPPER')['roof']);
        $this->assertNull($hexes->guess('JAVA BROWN')['roof'], 'a second word of nearly the same colour is no roof');
    }
}
