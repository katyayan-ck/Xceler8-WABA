<?php

declare(strict_types=1);

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * DEC-290 / BUG-340: list exports are labelled Excel / PDF buttons. The old pictures (`images/export-excel.png`,
 * `images/export-pdf.png`, class `xl-export-icon`) lost their size rule with DEC-290 and showed full-screen on a page
 * still using them, so no view may use them again.
 */
class NoExportPicturesTest extends TestCase
{
    public function test_no_view_uses_the_old_export_pictures(): void
    {
        $root = dirname(__DIR__, 3);
        $found = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/resources/views', \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (! str_ends_with($file->getPathname(), '.blade.php')) {
                continue;
            }
            $src = (string) file_get_contents($file->getPathname());
            if (preg_match('/images\/export-(excel|pdf)\.png|xl-export-icon/', $src)) {
                $found[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            }
        }

        $this->assertSame([], $found, 'Use the labelled buttons: <button class="btn btn-sm btn-outline-success"><i class="la la-file-excel"></i><span>Excel</span></button> (DEC-290)');
    }
}
