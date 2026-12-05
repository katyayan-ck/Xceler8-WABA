<?php

declare(strict_types=1);

namespace App\Services\Sales\Concern;

use App\Models\Utilities\KeyValue\Keyvalue;
use App\Services\KeywordValueService;
use App\Services\Utils\KeyvalueService;
use App\Services\Utils\SynonymService;

/**
 * The keyword code of a value the Concern Data import carries (DEC-298, owner 20-11: "save the code inside the import
 * as well … it gets automatically added"). A value is matched, in order, through
 *
 *  1. its synonyms (Utilities → Synonyms, type = the keyword code, canonical = the value code — the OEM file's spellings
 *     of the Rules tree, e.g. "M And M Related" → M_M_RELATED);
 *  2. the keyword's values compared on letters and digits only (case, spaces and punctuation ignored);
 *  3. otherwise it is added to the keyword (`KeyvalueService`; code = the value upper-cased, other characters "_").
 *
 * With a parent (the same row's higher level), the parent's id is appended to the value's `parent_id` list (comma-
 * separated, as enquiry source / sub-source), so the drill-down finds it under that parent.
 *
 *   $code = app(ConcernKeywordService::class)->resolve('CONCERN_SECONDARY', 'Dealer Staff', 'DEALER_HANDLING', 'CONCERN_PRIMARY');
 */
class ConcernKeywordService
{
    /** @var array<string, array<string, string>> keyword => normalised value => code (this run) */
    private array $known = [];

    /** Inject `KeyvalueService` and `SynonymService`. */
    public function __construct(
        private readonly KeyvalueService $values,
        private readonly SynonymService $synonyms,
    ) {}

    /** The code of $text in $keyword (added when new), or null for a blank value. */
    public function resolve(string $keyword, mixed $text, ?string $parentCode = null, ?string $parentKeyword = null): ?string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', (string) $text));
        if ($text === '') {
            return null;
        }
        $code = $this->match($keyword, $text) ?? $this->add($keyword, $text);
        if ($parentCode !== null && $parentCode !== '' && $parentKeyword !== null) {
            $this->link($keyword, $code, $parentKeyword, $parentCode);
        }

        return $code;
    }

    /**
     * DEC-304: the code of $text in $keyword only when it is already a value (synonyms, then the value) — never added —
     * linked under the parent when given; null otherwise (DEC-304 / DEC-305: a typed service Concern Description is matched, never added).
     *
     *   $code = app(ConcernKeywordService::class)->find('SVC_CONCERN_DESCRIPTION', 'Workshop overloaded', 'DELAY', 'SVC_CONCERN_SECONDARY');
     */
    public function find(string $keyword, mixed $text, ?string $parentCode = null, ?string $parentKeyword = null): ?string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', (string) $text));
        $code = $text === '' ? null : $this->match($keyword, $text);
        if ($code !== null && $parentCode !== null && $parentCode !== '' && $parentKeyword !== null) {
            $this->link($keyword, $code, $parentKeyword, $parentCode);
        }

        return $code;
    }

    /** Forget the values read in this run (a new import run). */
    public function reset(): void
    {
        $this->known = [];
    }

    /** The code of the value $text names, or null when the keyword has none. */
    private function match(string $keyword, string $text): ?string
    {
        $map = $this->map($keyword);
        $canonical = $this->synonyms->getSynonym($keyword, $text);
        if ($canonical !== null && in_array(strtoupper($canonical), $map, true)) {
            return strtoupper($canonical);
        }

        return $map[self::norm($text)] ?? null;
    }

    /** Add a new value (an existing code of the same spelling — even switched off — is reused). */
    private function add(string $keyword, string $text): string
    {
        $code = self::code($text);
        $exists = Keyvalue::query()->withTrashed()->where('keyword_code', $keyword)->where('code', $code)->exists();
        if (! $exists) {
            $this->values->create(['keyword_code' => $keyword, 'code' => $code, 'key' => $code, 'value' => $text, 'status' => 1, 'is_active' => true]);
            KeywordValueService::clearCache($keyword);
        }
        $this->known[$keyword][self::norm($text)] = $code;

        return $code;
    }

    /** Put the parent's id in the value's parent list (no-op when it is there already). */
    private function link(string $keyword, string $code, string $parentKeyword, string $parentCode): void
    {
        $parentId = Keyvalue::query()->where('keyword_code', $parentKeyword)->where('code', $parentCode)->value('id');
        $value = Keyvalue::query()->where('keyword_code', $keyword)->where('code', $code)->first();
        if ($parentId === null || $value === null) {
            return;
        }
        $ids = array_filter(array_map('trim', explode(',', (string) $value->parent_id)), fn ($id) => $id !== '');
        if (! in_array((string) $parentId, $ids, true)) {
            $this->values->addParent($value, (int) $parentId);
            KeywordValueService::clearCache($keyword);
        }
    }

    /** @return array<string, string> normalised value => code */
    private function map(string $keyword): array
    {
        if (! isset($this->known[$keyword])) {
            $this->known[$keyword] = [];
            foreach (Keyvalue::query()->where('keyword_code', $keyword)->get(['code', 'value']) as $row) {
                $this->known[$keyword][self::norm((string) $row->value)] = (string) $row->code;
            }
        }

        return $this->known[$keyword];
    }

    /** Letters and digits only, lower case — "Accessory Fitment quality" = "Accessory Fitment Quality". */
    public static function norm(string $value): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', mb_strtolower($value));
    }

    /** The code of a new value: upper case, every other character run as "_" (as the CRM Data import). */
    public static function code(string $value): string
    {
        $code = trim((string) preg_replace('/[^A-Z0-9]+/', '_', mb_strtoupper($value)), '_');

        return substr($code !== '' ? $code : 'UNKNOWN', 0, 150);
    }
}
