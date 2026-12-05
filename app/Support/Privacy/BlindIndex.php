<?php

declare(strict_types=1);

namespace App\Support\Privacy;

/**
 * Blind index of an encrypted identifier (DEC-216, finding D-10): a keyed HMAC-SHA256 of the normalised value, so an
 * Aadhaar / PAN stored encrypted can still be checked for uniqueness and found by an exact match without decrypting
 * every row. The key is derived from `APP_KEY` (separately per identifier type), so the index means nothing outside
 * this installation — and, like the encrypted values, it changes if `APP_KEY` ever changes (never change it, runbook).
 *
 *   BlindIndex::of('aadhaar', '1234 5678 9012');   // 64 hex chars; same value → same index
 */
final class BlindIndex
{
    /** The index of a value, or null for a blank value. */
    public static function of(string $type, ?string $value): ?string
    {
        $norm = self::normalise($value);
        if ($norm === '') {
            return null;
        }

        return hash_hmac('sha256', $norm, self::key($type));
    }

    /** Upper-case letters and digits only — "abcde 1234-f" and "ABCDE1234F" index the same. */
    public static function normalise(?string $value): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) $value)));
    }

    private static function key(string $type): string
    {
        $appKey = (string) config('app.key');
        if (str_starts_with($appKey, 'base64:')) {
            $appKey = (string) base64_decode(substr($appKey, 7), true);
        }

        return hash_hmac('sha256', 'blind-index:'.strtolower($type), $appKey, true);
    }
}
