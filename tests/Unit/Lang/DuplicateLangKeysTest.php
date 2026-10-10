<?php

namespace Tests\Unit\Lang;

use PHPUnit\Framework\TestCase;

/**
 * BUG-241: a key written twice in the same array of a lang file silently overwrites the first, so one text is never
 * shown (the support pane's checkbox lost its "never what you typed" explanation). Every lang file must declare each
 * key once per array.
 */
class DuplicateLangKeysTest extends TestCase
{
    public function test_no_lang_file_declares_a_key_twice_in_the_same_array(): void
    {
        $problems = [];
        foreach (glob(dirname(__DIR__, 3).'/resources/lang/*/*.php') ?: [] as $file) {
            foreach ($this->duplicates((string) file_get_contents($file)) as [$key, $line]) {
                $problems[] = basename(dirname($file)).'/'.basename($file).":{$line} '{$key}'";
            }
        }

        $this->assertSame([], $problems, "Duplicate lang keys (the later one overwrites the earlier):\n".implode("\n", $problems));
    }

    /**
     * Keys declared twice in one array literal, found with the PHP tokenizer.
     *
     * @return list<array{0: string, 1: int}>
     */
    private function duplicates(string $php): array
    {
        $tokens = array_values(array_filter(token_get_all($php), fn ($t) => ! is_array($t) || ! in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
        $stack = [[]];
        $found = [];
        foreach ($tokens as $i => $t) {
            if ($t === '[' || $t === '(') {
                $stack[] = [];
            } elseif ($t === ']' || $t === ')') {
                array_pop($stack);
            } elseif (is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING && is_array($tokens[$i + 1] ?? null) && $tokens[$i + 1][0] === T_DOUBLE_ARROW) {
                $key = substr($t[1], 1, -1);
                $depth = count($stack) - 1;
                if (isset($stack[$depth][$key])) {
                    $found[] = [$key, $t[2]];
                }
                $stack[$depth][$key] = true;
            }
        }

        return $found;
    }
}
