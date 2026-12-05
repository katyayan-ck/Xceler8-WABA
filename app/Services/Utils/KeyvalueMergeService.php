<?php

namespace App\Services\Utils;

use App\Models\Utilities\KeyValue\Keyvalue;
use App\Models\Utilities\Synonym;
use App\Services\KeywordValueService;
use App\Support\Facades\DataScope;
use App\Support\Result;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * DEC-280 (owner 20-11): find and merge identical key values of a keyword — the same value, case, spacing and punctuation
 * ignored (`MANUAL` "Manual" / `MANUAL_1` "MANUAL"). The main value is the code without a numeric suffix (else the
 * oldest row); every reference moves to it, then the duplicate is soft-deleted through
 * KeyvalueService. References come from `config/keyvalue_references.php`: the columns that store the CODE per keyword
 * (project rule — references are codes), the legacy columns that still hold the id, and the synonyms. A keyword whose
 * code columns are not registered is reported and skipped, never merged blind.
 *
 *   $plan = app(KeyvalueMergeService::class)->plan();              // read-only: groups, references, skipped keywords
 *   $done = app(KeyvalueMergeService::class)->merge(['SEGMENT']);  // Result: merged groups, moved references
 *   php artisan keyvalues:merge-duplicates [--keyword=SEGMENT] [--apply]
 */
class KeyvalueMergeService
{
    /** Inject the key-value entity service (the only writer of key values). */
    public function __construct(private readonly KeyvalueService $keyvalues) {}

    /**
     * The duplicate groups (all keywords, or only these), with the references each duplicate has.
     *
     * @param  list<string>|null  $keywords
     * @return array{groups: list<array{keyword: string, main: array{id: int, code: string, value: string}, duplicates: list<array{id: int, code: string, value: string, references: array<string, int>}>, registered: bool}>, skipped: list<string>}
     */
    public function plan(?array $keywords = null): array
    {
        $groups = [];
        $skipped = [];
        foreach ($this->groups($keywords) as $group) {
            $registered = $this->isRegistered($group['keyword']);
            foreach ($group['duplicates'] as &$dup) {
                $dup['references'] = $this->references($group['keyword'], $dup);
            }
            unset($dup);
            $groups[] = $group + ['registered' => $registered];
            if (! $registered) {
                $skipped[$group['keyword']] = true;
            }
        }

        return ['groups' => $groups, 'skipped' => array_keys($skipped)];
    }

    /**
     * Merge the duplicate groups of registered keywords (all, or only these): references move to the main value, then the
     * duplicate is soft-deleted. One transaction per group.
     *
     * @param  list<string>|null  $keywords
     */
    public function merge(?array $keywords = null): Result
    {
        $merged = [];
        $moved = 0;
        $plan = $this->plan($keywords);
        foreach ($plan['groups'] as $group) {
            if (! $group['registered']) {
                continue;
            }
            DB::transaction(function () use ($group, &$merged, &$moved) {
                DataScope::off(function () use ($group, &$merged, &$moved) {
                    foreach ($group['duplicates'] as $dup) {
                        $moved += $this->moveReferences($group['keyword'], $dup, $group['main']);
                        $row = Keyvalue::query()->find($dup['id']);
                        if ($row) {
                            $this->keyvalues->delete($row);
                        }
                        $merged[] = $group['keyword'].' '.$dup['code'].' → '.$group['main']['code'];
                    }
                }, 'DEC-280: merging duplicate key values moves references in every row');
            });
            KeywordValueService::clearCache($group['keyword']);
        }
        Log::info('[KeyvalueMerge] merged', ['merged' => $merged, 'references' => $moved, 'skipped' => $plan['skipped']]);

        return Result::ok(['merged' => $merged, 'references' => $moved, 'skipped' => $plan['skipped']],
            count($merged).' duplicate key value(s) merged, '.$moved.' reference(s) moved.');
    }

    /**
     * Identical values per keyword, grouped by the normalised value.
     *
     * @param  list<string>|null  $keywords
     * @return list<array{keyword: string, main: array{id: int, code: string, value: string}, duplicates: list<array{id: int, code: string, value: string}>}>
     */
    public function groups(?array $keywords = null): array
    {
        $rows = Keyvalue::query()
            ->when($keywords, fn (Builder $q) => $q->whereIn('keyword_code', array_map('strtoupper', $keywords)))
            ->orderBy('keyword_code')->orderBy('id')
            ->get(['id', 'keyword_code', 'code', 'value']);

        $out = [];
        foreach ($rows->groupBy(fn (Keyvalue $k) => strtoupper((string) $k->keyword_code)) as $keyword => $values) {
            foreach ($this->clusters($values) as $cluster) {
                if (count($cluster) < 2) {
                    continue;
                }
                usort($cluster, fn (Keyvalue $a, Keyvalue $b) => [self::suffixed((string) $a->code), $a->id] <=> [self::suffixed((string) $b->code), $b->id]);
                $main = array_shift($cluster);
                $out[] = ['keyword' => (string) $keyword, 'main' => $this->brief($main), 'duplicates' => array_map(fn (Keyvalue $k) => $this->brief($k), $cluster)];
            }
        }

        return $out;
    }

    /** Whether a code ends in a numeric suffix (`MANUAL_1`). */
    public static function suffixed(string $code): bool
    {
        return (bool) preg_match('/_\d+$/', $code);
    }

    /** A value compared without case, spacing or punctuation ("Non-XUV" = "NON XUV"). */
    public static function normalise(?string $value): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $value));
    }

    /**
     * Rows with the same normalised value (case, spacing and punctuation ignored). Codes are not compared: `USER_1` /
     * `USER_2` with different values ("BKN AD User 1" / "… User 2") are different values.
     *
     * @param  Collection<int, Keyvalue>  $values
     * @return list<list<Keyvalue>>
     */
    private function clusters(Collection $values): array
    {
        return $values->filter(fn (Keyvalue $kv) => self::normalise($kv->value) !== '')
            ->groupBy(fn (Keyvalue $kv) => self::normalise($kv->value))
            ->map(fn (Collection $g) => $g->values()->all())->values()->all();
    }

    /** @return array{id: int, code: string, value: string} */
    private function brief(Keyvalue $kv): array
    {
        return ['id' => (int) $kv->id, 'code' => (string) $kv->code, 'value' => (string) $kv->value];
    }

    /** Whether the keyword's code columns are registered (an empty list counts: its codes are stored nowhere). */
    private function isRegistered(string $keyword): bool
    {
        return array_key_exists(strtoupper($keyword), (array) config('keyvalue_references.codes', []));
    }

    /**
     * Rows referencing a duplicate, per "Model.column".
     *
     * @param  array{id: int, code: string}  $dup
     * @return array<string, int>
     */
    private function references(string $keyword, array $dup): array
    {
        $out = [];
        DataScope::off(function () use ($keyword, $dup, &$out) {
            foreach ($this->targets($keyword) as [$model, $column, $kind]) {
                $n = $this->query($model)->where($column, $kind === 'id' ? $dup['id'] : $dup['code'])->count();
                if ($n > 0) {
                    $out[class_basename($model).'.'.$column] = $n;
                }
            }
            $type = config('keyvalue_references.synonyms.'.strtoupper($keyword));
            if ($type) {
                $n = Synonym::query()->where('entity_type', $type)->where('canonical', $dup['code'])->count();
                if ($n > 0) {
                    $out['Synonym.canonical'] = $n;
                }
            }
        }, 'DEC-280: counting key-value references in every row');

        return $out;
    }

    /**
     * Move a duplicate's references to the main value; returns the rows changed.
     *
     * @param  array{id: int, code: string}  $dup
     * @param  array{id: int, code: string}  $main
     */
    private function moveReferences(string $keyword, array $dup, array $main): int
    {
        $moved = 0;
        foreach ($this->targets($keyword) as [$model, $column, $kind]) {
            $moved += $this->query($model)->where($column, $kind === 'id' ? $dup['id'] : $dup['code'])
                ->update([$column => $kind === 'id' ? $main['id'] : $main['code']]);
        }
        $type = config('keyvalue_references.synonyms.'.strtoupper($keyword));
        if ($type) {
            $moved += Synonym::query()->where('entity_type', $type)->where('canonical', $dup['code'])->update(['canonical' => $main['code']]);
        }

        return $moved;
    }

    /**
     * The columns to move: the keyword's code columns and every legacy id column.
     *
     * @return list<array{0: class-string<Model>, 1: string, 2: 'code'|'id'}>
     */
    private function targets(string $keyword): array
    {
        $out = [];
        foreach ((array) config('keyvalue_references.codes.'.strtoupper($keyword), []) as [$model, $column]) {
            $out[] = [$model, $column, 'code'];
        }
        foreach ((array) config('keyvalue_references.legacy_ids', []) as [$model, $column]) {
            $out[] = [$model, $column, 'id'];
        }

        return $out;
    }

    /**
     * Every row of the model, soft-deleted ones included (a restored row must not point at a removed value).
     *
     * @param  class-string<Model>  $model
     * @return Builder<Model>
     */
    private function query(string $model): Builder
    {
        return $model::query()->withoutGlobalScope(SoftDeletingScope::class);   // no-op for a model without soft deletes
    }
}
