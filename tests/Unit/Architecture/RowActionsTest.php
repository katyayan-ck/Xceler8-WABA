<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * DEC-118 (project rule the project UI rules): row actions in grids and tables are icon buttons from the one registry
 * (`App\Support\Ui\RowAction`, `<x-ui.row-action>`, `XL.rowAction()`), never text-labelled buttons. A ratchet on
 * `row-actions-baseline.json`: no file may add a text-labelled row button; converted files lower their count.
 * Regenerate after converting: UPDATE_ROW_ACTIONS_BASELINE=1 vendor/bin/phpunit tests/Unit/Architecture/RowActionsTest.php
 */
class RowActionsTest extends TestCase
{
    private const BASELINE = __DIR__.'/row-actions-baseline.json';

    /** A <a> / <button> styled as a button whose content has visible text. */
    private const TEXT_BUTTON = '/<(a|button)\b[^>]*class="[^"]*\bbtn\b[^"]*"[^>]*>(?<body>(?:(?!<\/\1>).)*?)<\/\1>/s';

    public function test_no_new_text_labelled_row_buttons(): void
    {
        $counts = $this->counts();
        if (getenv('UPDATE_ROW_ACTIONS_BASELINE')) {
            ksort($counts);
            file_put_contents(self::BASELINE, json_encode($counts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
            $this->markTestSkipped('Baseline written.');
        }
        $baseline = is_file(self::BASELINE) ? (array) json_decode((string) file_get_contents(self::BASELINE), true) : [];

        $problems = [];
        foreach ($counts as $file => $count) {
            if ($count > ($baseline[$file] ?? 0)) {
                $problems[] = "{$file}: {$count} text-labelled row buttons (allowed ".($baseline[$file] ?? 0).') — use RowAction / <x-ui.row-action> / XL.rowAction() (DEC-118)';
            }
        }

        $this->assertSame([], $problems);
    }

    /**
     * Text-labelled row buttons per file: anywhere in a controller (they build button HTML only for grid cells) and in Blade table cells
     * and row cards (`xl-row-card-actions`).
     *
     * @return array<string, int>
     */
    private function counts(): array
    {
        $root = dirname(__DIR__, 3);
        $out = [];
        $files = array_merge(
            $this->files($root.'/app/Http/Controllers', '.php'),
            $this->files($root.'/resources/views', '.blade.php'),
        );
        foreach ($files as $path) {
            $rel = str_replace('\\', '/', substr($path, strlen($root) + 1));
            if (str_starts_with($rel, 'resources/views/vendor/') || str_contains($rel, 'resources/views/admin/dev/')) {
                continue;
            }
            $src = (string) file_get_contents($path);
            $regions = str_ends_with($rel, '.blade.php')
                ? $this->regions($src, '/<td\b[^>]*>(.*?)<\/td>|<div class="xl-row-card-actions">(.*?)<\/div>/s')
                : [$src];   // controllers build button HTML only for grid cells, so any text-labelled button counts
            $n = 0;
            foreach ($regions as $region) {
                preg_match_all(self::TEXT_BUTTON, str_replace(['->', '=>'], ['-~', '=~'], $region), $m);   // PHP `$x->id` / `['id' => …]` inside a tag is not its end
                foreach ($m['body'] as $body) {
                    if (trim(html_entity_decode(strip_tags($body))) !== '') {
                        $n++;
                    }
                }
            }
            if ($n > 0) {
                $out[$rel] = $n;
            }
        }

        return $out;
    }

    /** @return list<string> */
    private function regions(string $src, string $pattern): array
    {
        preg_match_all($pattern, $src, $m, PREG_SET_ORDER);

        return array_map(fn (array $g) => (string) ($g[1] ?? '').(string) ($g[2] ?? ''), $m);
    }

    /** @return list<string> */
    private function files(string $dir, string $suffix): array
    {
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (str_ends_with($file->getPathname(), $suffix)) {
                $out[] = $file->getPathname();
            }
        }

        return $out;
    }
}
