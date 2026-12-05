<?php

namespace App\Services;

use App\Models\Utilities\KeyValue\Keyvalue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** Cached read access to look-up values (keyword → code / value); the only read path for KeyValue lists. */
class KeywordValueService
{
    private const CACHE_TTL = 3600;

    private const CACHE_PREFIX = 'kwv_';

    // ==================== RECOMMENDED NATURAL KEY METHODS ====================
    /** The value's code when the keyword has that code (active only by default), else null. */
    public static function getCode(string $keywordCode, string $valueCode, bool $activeOnly = true): ?string
    {
        $value = self::findByCode($keywordCode, $valueCode, $activeOnly);

        return $value?->code;
    }

    /** The look-up value row of a keyword and code (active only by default), or null. */
    public static function getByCode(string $keywordCode, string $valueCode, bool $activeOnly = true): ?Keyvalue
    {
        return self::findByCode($keywordCode, $valueCode, $activeOnly);
    }

    /** [code => value] of a keyword (active only by default), cached. */
    public static function getEnum(string $keywordCode, bool $activeOnly = true): array
    {
        $keywordCode = strtoupper(trim($keywordCode));
        $cacheKey = self::key("enum_{$keywordCode}", $keywordCode, $activeOnly);

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($keywordCode, $activeOnly) {
            $query = Keyvalue::where('keyword_code', $keywordCode);
            if ($activeOnly) {
                $query->where('is_active', true);
            }

            return $query->pluck('value', 'code')->toArray();
        });
    }

    // ==================== BACKWARD COMPATIBILITY ====================
    /** Id of the look-up value of a keyword and code, or null. */
    public static function getValueId(string $keyword, string $key, bool $activeOnly = true): ?int
    {
        return self::findByCode($keyword, $key, $activeOnly)?->id;
    }

    /** The look-up value row of a keyword and code (alias of getByCode), or null. */
    public static function getValue(string $keyword, string $key, bool $activeOnly = true): ?Keyvalue
    {
        return self::findByCode($keyword, $key, $activeOnly);
    }

    // ==================== INTERNAL ====================
    private static function findByCode(string $keywordCode, string $valueCode, bool $activeOnly = true): ?Keyvalue
    {
        $keywordCode = strtoupper(trim($keywordCode));
        $valueCode = strtoupper(trim($valueCode));

        $cacheKey = self::key("code_{$keywordCode}_{$valueCode}", $keywordCode, $activeOnly);

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($keywordCode, $valueCode, $activeOnly) {
            $query = Keyvalue::where('keyword_code', $keywordCode)
                ->where('code', $valueCode);

            if ($activeOnly) {
                $query->where('is_active', true);
            }

            return $query->first();
        });
    }

    /**
     * The cache key of a look-up: the active-only and the all-values answers are kept apart, and the key carries the
     * keyword's version (and a global one), so clearCache() makes every cached answer of that keyword stale at once —
     * the list and each single value (DEC-207 F-02).
     */
    private static function key(string $what, string $keywordCode, bool $activeOnly): string
    {
        return self::CACHE_PREFIX.$what.($activeOnly ? '_active' : '_all').'_v'.self::version($keywordCode);
    }

    /**
     * The keyword's look-up cache version ("global.keyword"); bumped by clearCache(). Other caches of look-up values
     * (OrgService) put it in their keys so one clear reaches them too (DEC-207 F-03).
     */
    public static function version(string $keywordCode): string
    {
        $keywordCode = strtoupper(trim($keywordCode));

        return (int) Cache::get(self::CACHE_PREFIX.'v_all', 0).'.'.(int) Cache::get(self::CACHE_PREFIX."v_{$keywordCode}", 0);
    }

    /**
     * Make one keyword's cached look-ups stale (its list and every single value); with no keyword, every look-up. Only
     * look-up keys are affected — the rest of the cache stays (DEC-207 F-02: this used to flush the whole cache store).
     */
    public static function clearCache(?string $keywordCode = null): void
    {
        $counter = self::CACHE_PREFIX.($keywordCode === null ? 'v_all' : 'v_'.strtoupper(trim($keywordCode)));
        Cache::forever($counter, (int) Cache::get($counter, 0) + 1);
        Log::info('KeywordValueService cache cleared', ['keyword' => $keywordCode]);
    }
}
