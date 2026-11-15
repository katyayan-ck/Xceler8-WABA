<?php

declare(strict_types=1);

namespace App\Services\Sales\Enquiry;

use App\Models\Admin\PinCodes;
use App\Models\CRM\CreFollowup;
use App\Models\CRM\Enquiry;
use App\Models\CRM\EnquiryFilter;
use App\Models\Module\Booking\XlFinancier;
use App\Models\User;
use App\Services\EnquiryReferenceService;
use App\Services\OrgService;
use App\Support\Facades\DataScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Enquiry audience (DEC-123): the filters of the Enquiry Filter page, the matching enquiries as plain rows, and the
 * saved filter combinations. The WhatsApp campaign / marketing module reads its audience through forSaved() /
 * jsonForSaved() / eachForSaved(); those return **every** matching enquiry (the filter defines the audience, not the
 * caller's data scope). The page uses query() / rows() inside the signed-in user's scope (DEC-071).
 *
 * Filter values (as stored in a saved filter):
 *   ['segment' => ['PV'], 'state' => ['RAJASTHAN'], 'lpid' => ['30'], 'enquiry_date' => ['from' => '2026-04-01', 'to' => '2026-10-09']]
 *
 * One row:
 *   ['enquiry_id' => 7, 'enquiry_no' => 'XENQ-7', 'segment' => 'Passenger', 'model' => …, 'variant' => …, 'territory' => …,
 *    'state' => 'RAJASTHAN', 'district' => …, 'tehsil' => …, 'enquiry_origin' => …, 'enquiry_type' => …, 'enquiry_source' => …,
 *    'enquiry_stage' => 'Enquiry', 'enquiry_date' => '2026-10-01', 'assigned_fsc' => …, 'assigned_cre' => …, 'assigned_crm' => …,
 *    'customer_name' => …, 'customer_email' => …, 'customer_mobile' => '98…']
 *
 *   app(EnquiryAudienceService::class)->forSaved('Diwali PV Jaipur');            // a job / console: no user check
 *   app(EnquiryAudienceService::class)->forSaved(12, as: $user);                 // a person: needs sls.wcmp.broadcast or .mg
 *
 * Permissions (owner 09-10): `sls.wcmp.mg` manages campaigns (create / edit / delete saved filters);
 * `sls.wcmp.broadcast` blasts messages (sees the saved filters and fetches their data). Either may read an audience.
 */
class EnquiryAudienceService
{
    /** Multi-value filters: key => [label, enquiry column, keyword whose labels name the values (or null)]. */
    public const LIST_FILTERS = [
        'segment' => ['Segment', 'segment_code', null],
        'model' => ['Model', 'model_code', null],
        'variant' => ['Variant', 'variant_code', null],
        'territory' => ['Territory', 'territory', null],
        'state' => ['State', null, null],   // derived from the pincode (zipcode)
        'district' => ['District', 'district', null],
        'tehsil' => ['Tehsil', 'tehsil', null],
        'origin' => ['Enquiry Origin', 'origin', null],
        'enquiry_type' => ['Enquiry Type', 'enquiry_type', 'ENQ_TYPE'],
        'source' => ['Enquiry Source', 'source_code', 'ENQ_SOURCE'],
        'purchase_type' => ['Purchase Type', 'purchase_type', 'PURCHASE_TYPE'],
        'fin_mode' => ['Finance Mode', 'fin_mode', 'FIN_MODE'],
        'financier' => ['Financier Name', 'financier', null],
        'lpid' => ['LPID', 'cre_likely_purchase_days', 'LIKELY_PURCHASE_DAY'],   // owner 09-10: likely purchase days
        'stage' => ['Enquiry Stage', 'stage', null],
    ];

    /** Manage campaigns: create / edit / delete saved filters (owner 09-10). */
    public const MANAGE = 'sls.wcmp.mg';

    /** Blast messages: see saved filters and fetch their data (owner 09-10). */
    public const BROADCAST = 'sls.wcmp.broadcast';

    /**
     * Vehicle filters read the code, else the legacy text name: most enquiries (imports) carry only `model` / `variant`
     * names, no codes (09-10). Plain columns for every other filter.
     */
    private const EXPRESSIONS = [
        'segment' => "COALESCE(NULLIF(segment_code, ''), segment)",
        'model' => "COALESCE(NULLIF(model_code, ''), model)",
        'variant' => "COALESCE(NULLIF(variant_code, ''), variant)",
    ];

    private const CACHE_SECONDS = 600;

    /** @var array<string, string>|null pincode => state name, per request */
    private ?array $pincodeStates = null;

    /** @var array<string, string> person / employee code => user name, per request */
    private array $userNames = [];

    public function __construct(private readonly EnquiryReferenceService $references) {}

    /**
     * Every filter with its label and kind (`list`, `text`, `date_range`), in page order.
     *
     * @return array<string, array{label: string, kind: string}>
     */
    public function filters(): array
    {
        $out = [];
        foreach (self::LIST_FILTERS as $key => [$label]) {
            $out[$key] = ['label' => $label, 'kind' => 'list'];
        }
        $out['enquiry_date'] = ['label' => 'Enquiry Date Range', 'kind' => 'date_range'];

        return $out;
    }

    /**
     * The choices of each list filter: value => label (values found in the enquiries, labelled from the masters).
     *
     * @return array<string, array<string, string>>
     */
    public function options(): array
    {
        return Cache::remember('enquiry_audience.options', self::CACHE_SECONDS, function (): array {
            $out = [];
            foreach (self::LIST_FILTERS as $key => [, $column, $keyword]) {
                if ($key === 'state') {
                    $states = array_values(array_unique($this->pincodeStates()));
                    sort($states);
                    $out[$key] = array_combine($states, $states);

                    continue;
                }
                $expr = $this->expression($key, (string) $column);
                $values = Enquiry::withoutDataScope()->toBase()->whereRaw("{$expr} IS NOT NULL AND {$expr} != ''")
                    ->selectRaw("DISTINCT {$expr} AS v")->pluck('v')->map(fn ($v) => (string) $v)->all();
                $out[$key] = [];
                foreach ($values as $value) {
                    $out[$key][$value] = $this->label($key, $value, $keyword);
                }
                asort($out[$key], SORT_NATURAL | SORT_FLAG_CASE);
            }

            return $out;
        });
    }

    /**
     * Clean filter input: known keys only, trimmed unique non-empty values, valid ISO dates.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function normalise(array $input): array
    {
        $out = [];
        foreach (array_keys(self::LIST_FILTERS) as $key) {
            $values = array_values(array_unique(array_filter(array_map(fn ($v) => trim((string) $v), (array) ($input[$key] ?? [])), fn ($v) => $v !== '')));
            if ($values !== []) {
                $out[$key] = $values;
            }
        }
        // the range picker sends "Y-m-d to Y-m-d" (or one date); saved filters hold ['from' => …, 'to' => …]
        $dates = $input['enquiry_date'] ?? [];
        if (is_string($dates)) {
            $parts = array_map('trim', explode(' to ', $dates));
            $dates = ['from' => $parts[0], 'to' => $parts[1] ?? $parts[0]];
        }
        $range = [];
        foreach (['from', 'to'] as $end) {
            $date = trim((string) ($dates[$end] ?? ''));
            if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
                $range[$end] = $date;
            }
        }
        if ($range !== []) {
            $out['enquiry_date'] = $range;
        }

        return $out;
    }

    /**
     * Active enquiries matching the filters (data scope as the model applies it — the caller's, if any).
     *
     * @param  array<string, mixed>  $filters  normalised filter values
     * @return Builder<Enquiry>
     */
    public function query(array $filters): Builder
    {
        $query = Enquiry::query()->where('is_active', 1);
        foreach (self::LIST_FILTERS as $key => [, $column]) {
            $values = $filters[$key] ?? [];
            if ($values === []) {
                continue;
            }
            if ($key === 'state') {
                $query->whereIn('zipcode', $this->pincodesFor($values));

                continue;
            }
            $expr = $this->expression($key, (string) $column);
            $query->whereRaw("{$expr} IN (".implode(', ', array_fill(0, count($values), '?')).')', array_values($values));
        }
        if (! empty($filters['enquiry_date']['from'])) {
            $query->where('enquiry_date', '>=', $filters['enquiry_date']['from'].' 00:00:00');
        }
        if (! empty($filters['enquiry_date']['to'])) {
            $query->where('enquiry_date', '<=', $filters['enquiry_date']['to'].' 23:59:59');
        }

        return $query;
    }

    /**
     * Cascading choices for the page (owner 09-10): for every list filter, the values still possible under all the OTHER
     * filters (with how many enquiries each has), plus the count under all filters. A value the user has selected stays
     * in its list even when nothing matches it any more. Runs in the caller's data scope.
     *
     *   $audience->facets(['segment' => ['PV']]);
     *   // ['count' => 1240, 'options' => ['model' => [['value' => 'THAR', 'label' => 'Thar', 'count' => 310], …], 'segment' => […], …]]
     *
     * @param  array<string, mixed>  $filters  normalised filter values
     * @return array{count: int, options: array<string, list<array{value: string, label: string, count: int}>>}
     */
    public function facets(array $filters): array
    {
        $selected = array_values(array_filter(array_keys(self::LIST_FILTERS), fn (string $key) => ! empty($filters[$key])));
        $open = array_values(array_diff(array_keys(self::LIST_FILTERS), $selected));

        // every filter without a selection shares the same base (all filters): one grouped scan; the sum is the count
        [$counts, $total] = $this->facetCounts($filters, $open);
        // a filter with a selection is counted under all the OTHER filters (so its other values stay offered)
        foreach ($selected as $key) {
            $others = $filters;
            unset($others[$key]);
            $counts[$key] = $this->facetCounts($others, [$key])[0][$key];
        }

        $options = [];
        foreach (self::LIST_FILTERS as $key => [, , $keyword]) {
            $values = $counts[$key] ?? [];
            foreach ($filters[$key] ?? [] as $chosen) {
                $values[(string) $chosen] ??= 0;   // a chosen value stays listed even when nothing matches it now
            }
            $list = [];
            foreach ($values as $value => $n) {
                $list[] = ['value' => (string) $value, 'label' => $this->label($key, (string) $value, $keyword), 'count' => $n];
            }
            usort($list, fn ($a, $b) => strnatcasecmp($a['label'], $b['label']));
            $options[$key] = $list;
        }

        return ['count' => $total, 'options' => $options];
    }

    /**
     * Value counts of several filters over the enquiries matching `$filters`, in one grouped scan.
     *
     * @param  array<string, mixed>  $filters
     * @param  list<string>  $keys
     * @return array{0: array<string, array<string, int>>, 1: int} [key => [value => count]], total rows
     */
    private function facetCounts(array $filters, array $keys): array
    {
        $exprs = [];
        foreach ($keys as $key) {
            $exprs[$key] = $key === 'state' ? 'zipcode' : $this->expression($key, (string) self::LIST_FILTERS[$key][1]);
        }
        $counts = array_fill_keys($keys, []);
        $select = [];
        $aliases = [];
        foreach (array_values($exprs) as $i => $expr) {
            $select[] = "{$expr} AS f{$i}";
            $aliases[] = "f{$i}";
        }
        $query = $this->query($filters)->toBase();
        // Group by the select aliases, not the raw expressions: under ONLY_FULL_GROUP_BY, MySQL
        // does not always match COALESCE(NULLIF(col, ''), ...) in SELECT against the same text
        // in GROUP BY and rejects the query (error 1055).
        $rows = $exprs === []
            ? collect([(object) ['n' => $query->count()]])
            : $query->selectRaw(implode(', ', $select).', COUNT(*) AS n')->groupByRaw(implode(', ', $aliases))->get();

        $states = in_array('state', $keys, true) ? $this->pincodeStates() : [];
        $total = 0;
        foreach ($rows as $row) {
            $n = (int) $row->n;
            $total += $n;
            foreach (array_keys($exprs) as $i => $key) {
                $value = trim((string) ($row->{"f{$i}"} ?? ''));
                if ($key === 'state') {
                    $value = $states[$value] ?? '';
                }
                if ($value !== '') {
                    $counts[$key][$value] = ($counts[$key][$value] ?? 0) + $n;
                }
            }
        }

        return [$counts, $total];
    }

    /** @param  array<string, mixed>  $filters  normalised filter values */
    public function count(array $filters): int
    {
        return $this->query($filters)->count();
    }

    /**
     * The matching enquiries as output rows, newest first.
     *
     * @param  array<string, mixed>  $filters  normalised filter values
     * @return list<array<string, mixed>>
     */
    public function rows(array $filters, ?int $limit = null, int $offset = 0): array
    {
        $query = $this->query($filters)->orderByDesc('enquiry_date')->orderByDesc('id');
        if ($limit !== null) {
            $query->skip($offset)->take($limit);
        }

        return $this->map($query->get(self::COLUMNS)->all());
    }

    /**
     * A saved filter's audience: every matching enquiry, regardless of the caller's data scope.
     *
     * @return array{filter: array{id: int, name: string, filters: array<string, mixed>}, count: int, rows: list<array<string, mixed>>}
     *
     * @throws ModelNotFoundException when no active filter has that id or name
     * @throws AuthorizationException when `$as` holds neither sls.wcmp.broadcast nor sls.wcmp.mg
     */
    public function forSaved(int|string $idOrName, ?User $as = null): array
    {
        $this->authorizeRead($as);
        $filter = $this->savedFilter($idOrName);
        $rows = [];
        $this->eachForSaved($filter, function (array $chunk) use (&$rows): void {
            array_push($rows, ...$chunk);
        });

        return ['filter' => ['id' => $filter->id, 'name' => $filter->name, 'filters' => $filter->filters], 'count' => count($rows), 'rows' => $rows];
    }

    /** forSaved() as JSON text. */
    public function jsonForSaved(int|string $idOrName, ?User $as = null): string
    {
        return (string) json_encode($this->forSaved($idOrName, $as), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * Stream a saved filter's audience in chunks (large campaigns): `$callback(list<row>)` once per chunk.
     *
     * @param  callable(list<array<string, mixed>>): void  $callback
     */
    public function eachForSaved(int|string|EnquiryFilter $filter, callable $callback, int $chunk = 500, ?User $as = null): void
    {
        $this->authorizeRead($as);
        $filter = $filter instanceof EnquiryFilter ? $filter : $this->savedFilter($filter);
        $filters = $this->normalise((array) $filter->filters);

        DataScope::off(function () use ($filters, $callback, $chunk): void {
            $this->query($filters)->select(self::COLUMNS)->chunkById($chunk, function ($enquiries) use ($callback): void {
                $callback($this->map($enquiries->all()));
            });
        }, 'enquiry audience for campaigns (DEC-123)');
    }

    /** Whether the user may see saved filters and fetch their data (manage or blast). */
    public function canSee(?User $user): bool
    {
        return $user !== null && ($user->can(self::BROADCAST) || $user->can(self::MANAGE));
    }

    /**
     * Whether the user may open the Enquiry Filter page, the one enquiry list (owner 09-10): enquiry viewers, campaign
     * managers and blasters. Reading a saved audience in code still needs canSee().
     */
    public function canOpenPage(?User $user): bool
    {
        return $user !== null && ($user->can('sls.enqr.vw') || $this->canSee($user));
    }

    /** Whether the user may create, edit and delete saved filters. */
    public function canManage(?User $user): bool
    {
        return $user !== null && $user->can(self::MANAGE);
    }

    /**
     * The saved filters, newest first.
     *
     * @return list<array{id: int, name: string, filters: array<string, mixed>, created_by: string, created_by_id: int, created_at: ?string}>
     */
    public function saved(): array
    {
        return EnquiryFilter::query()->where('is_active', true)->with('creator')->orderByDesc('id')->get()
            ->map(fn (EnquiryFilter $f) => [
                'id' => $f->id,
                'name' => $f->name,
                'filters' => (array) $f->filters,
                'created_by' => (string) ($f->creator->display_name ?? ''),
                'created_by_id' => (int) $f->created_by,
                'created_at' => $f->created_at?->toIso8601String(),
            ])->values()->all();
    }

    /** An active saved filter by id or name. */
    public function savedFilter(int|string $idOrName): EnquiryFilter
    {
        $query = EnquiryFilter::query()->where('is_active', true);

        return (is_int($idOrName) || ctype_digit($idOrName))
            ? $query->whereKey((int) $idOrName)->firstOrFail()
            : $query->where('name', $idOrName)->firstOrFail();
    }

    /** A person reading an audience needs blast or manage; trusted code (jobs, console) passes no user. */
    private function authorizeRead(?User $as): void
    {
        if ($as !== null && ! $this->canSee($as)) {
            throw new AuthorizationException('You do not have permission to fetch campaign audiences.');
        }
    }

    /** Columns read for an output row. */
    private const COLUMNS = ['id', 'enquiry_date', 'segment', 'segment_code', 'model', 'model_code', 'variant', 'variant_code', 'territory',
        'zipcode', 'district', 'tehsil', 'origin', 'enquiry_type', 'source_code', 'stage', 'x8_sc_code', 'x8_sc_mile_id', 'sc_name', 'assigned_cre_code', 'assigned_crm_code', 'name',
        'email', 'mobile'];

    /**
     * @param  list<Enquiry>  $enquiries
     * @return list<array<string, mixed>>
     */
    private function map(array $enquiries): array
    {
        $cre = $this->latestCre(array_map(fn (Enquiry $e) => (int) $e->id, $enquiries));
        $states = $this->pincodeStates();
        $out = [];
        foreach ($enquiries as $e) {
            $get = fn (string $column): string => trim((string) $e->getAttribute($column));
            $code = fn (string $codeColumn, string $textColumn, callable $name): string => $get($codeColumn) !== '' ? $name($get($codeColumn)) : $get($textColumn);
            $date = $e->getAttribute('enquiry_date');
            $out[] = [
                'enquiry_id' => (int) $e->id,
                'enquiry_no' => $this->references->toReference((int) $e->id),
                'segment' => $code('segment_code', 'segment', OrgService::segmentName(...)),
                'model' => $code('model_code', 'model', OrgService::modelName(...)),
                'variant' => $code('variant_code', 'variant', OrgService::variantName(...)),
                'territory' => $get('territory'),
                'state' => $states[$get('zipcode')] ?? '',
                'district' => $get('district'),
                'tehsil' => $get('tehsil'),
                'enquiry_origin' => $get('origin'),
                'enquiry_type' => $this->label('enquiry_type', $get('enquiry_type'), 'ENQ_TYPE'),
                'enquiry_source' => $this->label('source', $get('source_code'), 'ENQ_SOURCE'),
                'enquiry_stage' => $get('stage'),
                'enquiry_date' => $date ? Carbon::parse($date)->toDateString() : null,
                'assigned_fsc' => $this->userName($get('x8_sc_code')) ?: $this->userName($get('x8_sc_mile_id')) ?: $get('sc_name'),
                'assigned_cre' => $this->userName($get('assigned_cre_code')) ?: ($cre[(int) $e->id] ?? ''),   // DEC-125: the assigned CRE, else the latest CRE follow-up
                'assigned_crm' => $this->userName($get('assigned_crm_code')),
                'customer_name' => $get('name'),
                'customer_email' => $get('email'),
                'customer_mobile' => $get('mobile'),
            ];
        }

        return $out;
    }

    /** The SQL a list filter reads: the vehicle code-or-name expression, else its column. */
    private function expression(string $key, string $column): string
    {
        return self::EXPRESSIONS[$key] ?? $column;
    }

    /** A value's display label: keyword label, financier name, or the value itself. */
    private function label(string $key, string $value, ?string $keyword): string
    {
        if ($value === '') {
            return '';
        }
        if ($key === 'financier') {
            return $this->financiers()[$value] ?? $value;
        }
        if ($keyword !== null) {
            $labels = array_change_key_case(collect(OrgService::keywordValueByCode($keyword))->pluck('value', 'code')->all(), CASE_UPPER);

            return (string) ($labels[strtoupper($value)] ?? $value);
        }

        return match ($key) {
            'segment' => OrgService::segmentName($value),
            'model' => OrgService::modelName($value),
            'variant' => OrgService::variantName($value),
            default => $value,
        };
    }

    /** @return array<string, string> financier id => name */
    private function financiers(): array
    {
        return Cache::remember('enquiry_audience.financiers', self::CACHE_SECONDS,
            fn () => XlFinancier::query()->toBase()->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => (string) $n])->all());
    }

    /** A user's name by person / employee code or Mile ID (blank when unknown). */
    private function userName(string $code): string
    {
        if ($code === '') {
            return '';
        }

        return $this->userNames[$code] ??= (string) OrgService::getUserNameByCode($code, null, '');
    }

    /**
     * Who made the latest CRE follow-up of each enquiry (owner 09-10).
     *
     * @param  list<int>  $ids
     * @return array<int, string> enquiry id => user name
     */
    private function latestCre(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $keys = [];
        foreach ($ids as $id) {
            $keys[(string) $id] = $id;
            $keys['XENQ-'.$id] = $id;
        }
        $latest = [];
        CreFollowup::query()->toBase()->whereIn('x8_enq_no', array_keys($keys))->whereNull('deleted_at')
            ->orderByDesc('id')->get(['x8_enq_no', 'created_by'])
            ->each(function ($row) use ($keys, &$latest): void {
                $id = $keys[(string) $row->x8_enq_no] ?? null;
                if ($id !== null && ! isset($latest[$id])) {
                    $latest[$id] = (int) $row->created_by;
                }
            });
        $names = User::query()->whereIn('id', array_unique(array_values($latest)))->get()
            ->mapWithKeys(fn (User $u) => [$u->id => (string) $u->display_name])->all();

        return array_map(fn (int $userId) => $names[$userId] ?? '', $latest);
    }

    /**
     * Pincode => state name, from the pincode master (STATE → DISTRICT → TEHSIL → POSTOFFICE), cached for a day.
     *
     * @return array<string, string>
     */
    private function pincodeStates(): array
    {
        return $this->pincodeStates ??= Cache::remember('enquiry_audience.pincode_states', 86400,
            fn () => PinCodes::withoutGlobalScopes()->toBase()->from('bmpl_pincodes as po')
                ->join('bmpl_pincodes as t', 't.id', '=', 'po.parent')
                ->join('bmpl_pincodes as d', 'd.id', '=', 't.parent')
                ->join('bmpl_pincodes as s', 's.id', '=', 'd.parent')
                ->where('po.level', 'POSTOFFICE')->where('s.level', 'STATE')->whereNull('po.deleted_at')
                ->distinct()->pluck('s.name', 'po.pincode')
                ->mapWithKeys(fn ($state, $pin) => [(string) $pin => (string) $state])->all());
    }

    /**
     * The pincodes of the given states.
     *
     * @param  list<string>  $states
     * @return list<string>
     */
    private function pincodesFor(array $states): array
    {
        $wanted = array_flip(array_map('strtoupper', $states));
        $pins = array_keys(array_filter($this->pincodeStates(), fn (string $state) => isset($wanted[strtoupper($state)])));

        return $pins === [] ? ['-'] : array_map('strval', $pins);
    }
}
