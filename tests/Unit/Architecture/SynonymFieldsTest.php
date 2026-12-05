<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * DEC-197 (owner 19-10): every entity field that references a master with synonyms (branches, locations, divisions,
 * segments, sub-segments, models) resolves typed text through the synonym service — `->synonyms('<Type>')` on the field.
 * A new reference to one of these tables without it fails here.
 */
class SynonymFieldsTest extends TestCase
{
    /** table => synonym entity type */
    private const TABLES = [
        'xlr8_admin_branch' => 'Branch', 'xlr8_admin_location' => 'Location', 'xlr8_admin_division' => 'Division',
        'xlr8_vehicle_segment' => 'Segment', 'xlr8_vehicle_subsegment' => 'SubSegment', 'xlr8_vehicle_model' => 'Model',
    ];

    public function test_reference_fields_to_synonym_masters_resolve_synonyms(): void
    {
        $root = dirname(__DIR__, 3);
        $missing = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/app/Services', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (! str_ends_with($file->getFilename(), '.php')) {
                continue;
            }
            foreach (file($file->getPathname()) ?: [] as $no => $line) {
                if (! preg_match("/Field::reference\\('([a-z_]+)', '([a-z0-9_]+)'/", $line, $m) || ! isset(self::TABLES[$m[2]])) {
                    continue;
                }
                if (! str_contains($line, "->synonyms('".self::TABLES[$m[2]]."')")) {
                    $missing[] = str_replace($root.DIRECTORY_SEPARATOR, '', $file->getPathname()).':'.($no + 1)." {$m[1]} → add ->synonyms('".self::TABLES[$m[2]]."')";
                }
            }
        }

        $this->assertSame([], $missing, "Reference fields without the synonym lookup (DEC-197):\n".implode("\n", $missing));
    }
}
