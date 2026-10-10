<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * UI standards (DEC-066 / DEC-097 item 5; to-do Q7 / U2 / W19e): Blade views style with Tabler tokens
 * and use the UI-kit components — no hex colours in styles, no `bg-white`, no inline `<style>` blocks, no native date
 * inputs (`<x-ui.date>`), no bare file inputs (`<x-ui.upload>`) and no list boxes (`<x-ui.select multiple>`).
 *
 * The legacy views are listed per file and rule in `ui-standards-baseline.json`. Like the DB-facade guard this is a
 * ratchet: a view may never gain a violation, a new view may never add one, and a converted view must lower its counts.
 * After converting, refresh the list with:
 *
 *   UPDATE_UI_BASELINE=1 php artisan test --compact tests/Unit/Architecture/UiStandardsTest.php
 *
 * (the refresh refuses to raise any count). Exempt by design: error pages, e-mails, PDF / print layouts.
 */
class UiStandardsTest extends TestCase
{
    /** Views exempt by design (path fragments). */
    private const EXEMPT = ['errors/', 'emails/', 'mail/', 'pdf', 'print'];

    public function test_no_view_adds_a_ui_standard_violation_beyond_the_legacy_baseline(): void
    {
        $root = dirname(__DIR__, 3);
        $baselineFile = __DIR__.'/ui-standards-baseline.json';
        /** @var array<string, array<string, int>> $baseline */
        $baseline = json_decode((string) file_get_contents($baselineFile), true) ?: [];
        $found = $this->scan($root.'/resources/views');

        $mode = getenv('UPDATE_UI_BASELINE');
        if ($mode === '1' || $mode === 'init') {
            $raised = [];
            foreach ($found as $file => $counts) {
                foreach ($counts as $rule => $n) {
                    if ($n > ($baseline[$file][$rule] ?? 0)) {
                        $raised[] = "{$file} {$rule}";
                    }
                }
            }
            if ($mode === '1') {   // `init` writes the first baseline (Q7, 03-10)
                $this->assertSame([], $raised, 'The baseline never grows: use tokens / the UI-kit components instead.');
            }
            ksort($found);
            file_put_contents($baselineFile, json_encode($found, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
            $this->addToAssertionCount(1);

            return;
        }

        $problems = [];
        foreach ($found as $file => $counts) {
            foreach ($counts as $rule => $n) {
                $allowed = $baseline[$file][$rule] ?? 0;
                if ($n > $allowed) {
                    $problems[] = "{$file}: {$n} × {$rule} (allowed {$allowed}) — ".self::advice($rule);
                }
            }
        }
        foreach ($baseline as $file => $counts) {
            foreach ($counts as $rule => $allowed) {
                if (($found[$file][$rule] ?? 0) < $allowed) {
                    $problems[] = "{$file}: {$rule} now ".($found[$file][$rule] ?? 0)." (baseline {$allowed}) — lower the baseline (see the class doc)";
                }
            }
        }

        $this->assertSame([], $problems, implode("\n", $problems));
    }

    /**
     * @return array<string, array<string, int>> view path (relative to resources/views) → rule → count
     */
    private function scan(string $dir): array
    {
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
            if (! str_ends_with($path, '.blade.php') || array_filter(self::EXEMPT, fn ($e) => str_contains($path, $e))) {
                continue;
            }
            $counts = array_filter($this->violations((string) file_get_contents($file->getPathname())));
            if ($counts !== []) {
                $found[$path] = $counts;
            }
        }

        return $found;
    }

    /**
     * @return array<string, int>
     */
    private function violations(string $view): array
    {
        $view = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $view);   // Blade comments do not count
        $styles = '';
        preg_match_all('/<style\b[^>]*>(.*?)<\/style>/is', $view, $blocks);
        preg_match_all('/\sstyle\s*=\s*"([^"]*)"/i', $view, $attributes);
        $styles = implode("\n", array_merge($blocks[1], $attributes[1]));

        return [
            'hex-colour' => preg_match_all('/#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3}(?:[0-9a-fA-F]{2})?)?\b/', $styles),
            'bg-white' => preg_match_all('/\bbg-white\b/', $view),
            'style-block' => count($blocks[0]),
            'native-date' => preg_match_all('/<input\b[^>]*\btype\s*=\s*["\'](?:date|datetime-local)["\']/i', $view),
            'file-input' => preg_match_all('/<input\b[^>]*\btype\s*=\s*["\']file["\']/i', $view),
            'list-box' => preg_match_all('/<select\b[^>]*\bmultiple\b/i', $view),
        ];
    }

    private static function advice(string $rule): string
    {
        return match ($rule) {
            'hex-colour', 'bg-white' => 'use Tabler tokens (var(--tblr-*), bg-body, text-body-secondary)',
            'style-block' => 'move the CSS to public/css/xl-ui.css or xl-theme.css',
            'native-date' => 'use <x-ui.date>',
            'file-input' => 'use <x-ui.upload>',
            default => 'use <x-ui.select multiple>',
        };
    }
}
