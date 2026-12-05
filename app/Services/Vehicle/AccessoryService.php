<?php

namespace App\Services\Vehicle;

use App\Models\Core\ImportLog;
use App\Models\Vehicle\Accessory;
use App\Models\Vehicle\AccessoryScope;
use App\Models\Vehicle\Segment;
use App\Models\Vehicle\Variant;
use App\Models\Vehicle\VehicleModel;
use App\Services\Utils\ImportLogService;
use App\Services\Utils\SynonymService;
use App\Services\Vehicle\Accessories\AccessoryItemService;
use App\Services\Vehicle\Accessories\AccessoryScopeService;
use App\Services\Vehicle\Pricing\PricingHistoryService;
use App\Support\Workbook\HeaderRow;
use App\Support\Workbook\SheetAliases;
use App\Support\Workbook\WorkbookLists;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

/**
 * Unified Vehicle Accessory catalog service.
 *
 * - importExcel(): purge + reload all sheets (type per sheet)
 * - list(): fetch by type + SEGMENT/MODEL/Variant/Permit
 * - exportRows() / exportToDisk(): flat export
 *
 * Types: Accessory, Ceramic, PPF, Maxicare, GPS_VLTD, RTO_Tape, Kazam
 * "all" list mode = everything except RTO_Tape + Kazam (fetched only explicitly).
 */
class AccessoryService
{
    protected array $errors = [];

    protected array $warnings = [];

    protected int $total = 0;

    protected int $imported = 0;

    protected int $skipped = 0;

    /** Labels every accessory sheet's header row carries (DEC-199: found below blank rows too). */
    private const HEADER_LABELS = ['PART NO.', 'ITEM NAME'];

    /** @var array<string, string> DEC-215: the catalogue sheets' columns (field code => title), registered as sheet ACCESSORIES */
    public const COLUMNS = [
        'part_no' => 'PART NO.', 'item_name' => 'ITEM NAME', 'mrp' => 'MRP (ROUNDED)', 'discount' => 'Discount',
        'segment' => 'SEGMENT', 'model' => 'MODEL', 'variant' => 'VARIANT', 'permit' => 'PERMIT',
    ];

    protected int $userId = 1;

    /** DEC-217 (BUG-301): the date from which this import's new / changed prices apply (default: today). */
    protected string $wef = '';

    protected ?ImportLog $log = null;

    /** Sheet name (case-insensitive) → catalog type */
    protected array $sheetTypeMap = [
        'accessories' => Accessory::TYPE_ACCESSORY,
        'accessory' => Accessory::TYPE_ACCESSORY,
        'ceramic' => Accessory::TYPE_CERAMIC,
        'ppf' => Accessory::TYPE_PPF,
        'maxicare' => Accessory::TYPE_MAXICARE,
        'gps vltd' => Accessory::TYPE_GPS_VLTD,
        'gps_vltd' => Accessory::TYPE_GPS_VLTD,
        'gpsvltd' => Accessory::TYPE_GPS_VLTD,
        'rto tape' => Accessory::TYPE_RTO_TAPE,
        'rto_tape' => Accessory::TYPE_RTO_TAPE,
        'rtotape' => Accessory::TYPE_RTO_TAPE,
        'kazam' => Accessory::TYPE_KAZAM,
    ];

    /** Excel SEGMENT name → master segment.code */
    protected array $segmentAliases = [
        'PERSONAL' => 'PV',
        'PV' => 'PV',
        'COMMERCIAL' => 'CV',
        'CV' => 'CV',
        'BEV' => 'BEV',
        'LMM' => 'LMM',
        'ANY' => null, // wildcard scope
        'ALL' => null,
    ];

    // ─────────────────────────────────────────────────────────────
    // IMPORT (purge + full reload)
    // ─────────────────────────────────────────────────────────────

    /**
     * Import multi-sheet workbook. BUG-299: the catalogue is deactivated first (never deleted) and every part / scope the
     * workbook lists is switched back on — a part dropped from the workbook stays inactive, so old bookings and
     * quotations still find its name.
     *
     * @return array{success:bool,message:string,total_records:int,imported_count:int,skipped_count:int,errors_count:int,warnings:array}
     */
    public function importExcel(string $path, int $userId = 1, ?string $wef = null): array
    {
        $this->wef = $wef ?: now()->toDateString();
        $this->resetCounters();
        $this->userId = $userId;
        $this->startLog($userId, basename($path));

        try {
            if (! is_file($path)) {
                throw new \InvalidArgumentException("File not found: {$path}");
            }

            $sheets = Excel::toCollection($this->calculatedImport(), $path);   // BUG-266: formula cells as their values

            DB::transaction(function () use ($sheets) {
                // BUG-299: switch the catalogue off, never delete it; the rows below switch back on
                AccessoryScope::query()->where('status', '!=', 0)->update(['status' => 0, 'updated_by' => $this->userId]);
                Accessory::query()->where('status', '!=', 0)->update(['status' => 0, 'updated_by' => $this->userId]);

                foreach ($sheets as $sheetName => $collection) {
                    $type = $this->resolveSheetType((string) $sheetName);
                    if (! $type) {
                        $this->warnings[] = "Sheet '{$sheetName}' skipped (unknown type).";

                        continue;
                    }

                    if ($collection->isEmpty()) {
                        continue;
                    }

                    // DEC-199: the header may sit below blank rows; row numbers are the sheet's own (1-based)
                    // DEC-215: registered alias titles read as the catalogue's own (header search only; data rows untouched)
                    $top = $collection->map(fn ($r) => SheetAliases::apply(SheetAliases::ACCESSORIES, $r->toArray(), self::COLUMNS))->all();
                    $at = HeaderRow::find($top, self::HEADER_LABELS);
                    if ($at === null) {
                        $this->warnings[] = "Sheet '{$sheetName}': header row (".implode(', ', self::HEADER_LABELS).') not found — skipped.';

                        continue;
                    }
                    $headers = $top[$at];
                    $collection->slice($at + 1)->each(function ($row, $index) use ($headers, $type) {
                        $assoc = $this->mapRowWithHeaders($row->toArray(), $headers);
                        $this->processRow($index + 1, $assoc, $type);
                    });
                }
            });
        } catch (Throwable $e) {
            $this->errors[] = $e->getMessage();
            Log::error('AccessoryService::importExcel failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }

        $this->finishLog();

        $success = count($this->errors) === 0;

        return [
            'success' => $success,
            'message' => $success ? 'Import completed' : 'Import completed with errors',
            'total_records' => $this->total,
            'imported_count' => $this->imported,
            'skipped_count' => $this->skipped,
            'errors_count' => count($this->errors),
            'warnings' => $this->warnings,
            'errors' => $this->errors,
        ];
    }

    /**
     * DEC-239 (owner 06-11): Kazam and RTO tape are dealer charges (Dealer Charges - Segment Wise), never accessory items —
     * the part number or the item name tells (KAZAM …, "RTO Tape").
     */
    public static function isDealerCharge(string $partNo, string $item): bool
    {
        return preg_match('/KAZAM|RTO\s*TAPE/i', $partNo.' '.$item) === 1;
    }

    protected function processRow(int $rowNo, array $row, string $type): void
    {
        $this->total++;

        try {
            $partNo = strtoupper(trim((string) $this->cell($row, [
                'part no.', 'part no', 'part_no', 'partno', 'PART NO.',
            ])));
            $item = trim((string) $this->cell($row, [
                'item name', 'item_name', 'item', 'ITEM NAME',
            ]));

            if ($partNo === '' || $item === '') {
                $this->skipped++;
                $this->warnings[] = "Row {$rowNo} [{$type}]: skipped (part/item missing)";

                return;
            }
            if (self::isDealerCharge($partNo, $item)) {
                // DEC-239 (owner 06-11): Kazam and RTO tape are priced only from Dealer Charges, never as accessory items
                $this->skipped++;
                $this->warnings[] = "Row {$rowNo} [{$type}]: {$item} ({$partNo}) is a dealer charge — priced from Dealer Charges, not imported as an accessory";

                return;
            }

            // Captured columns ONLY — no fallback to NDP / Set Qty / Retn % / etc.
            // MRP (ROUNDED) only; missing → 0
            $mrp = $this->toDecimal($this->cell($row, [
                'mrp (rounded)', 'MRP (ROUNDED)',
            ]));
            if ($mrp === null) {
                $mrp = 0.0;
            }

            // Discount column only; missing/invalid → 0
            $discount = $this->parseDiscountOnly(
                $this->cell($row, ['discount', 'Discount'])
            );

            $segRaw = (string) ($this->cell($row, ['segment', 'SEGMENT']) ?? '');
            $modelRaw = (string) ($this->cell($row, ['model', 'MODEL']) ?? '');
            $variantRaw = (string) ($this->cell($row, ['variant', 'Variant', 'VARIANT']) ?? '');
            // Permit only on GPS VLTD / RTO Tape; blank elsewhere → ANY
            $permitRaw = (string) ($this->cell($row, ['permit', 'Permit', 'PERMIT']) ?? '');

            // BUG-310: scopes first — a row whose names are all unknown is rejected before anything is saved
            $scopes = $this->expandScopes($segRaw, $modelRaw, $variantRaw, $permitRaw, $rowNo);

            // DEC-217 (BUG-301): a new part or a new MRP / discount gets this import's WEF and a history row; an unchanged
            // price keeps its WEF (the catalogue is switched off first, so `status` is not compared)
            $part = Accessory::firstOrNew(['part_no' => $partNo]);
            $before = $part->exists ? ['type' => (string) $part->type, 'item' => (string) $part->item, 'mrp' => (float) $part->mrp, 'discount' => (float) $part->discount] : null;
            $after = ['type' => $type, 'item' => $item, 'mrp' => (float) $mrp, 'discount' => (float) $discount];
            $repriced = $before === null || abs($before['mrp'] - $after['mrp']) > 0.004 || abs($before['discount'] - $after['discount']) > 0.00004;
            app(AccessoryItemService::class)->save($part->fill([
                'type' => $type,
                'display_name' => null,
                'item' => $item,
                'ndp' => null,
                'mrp' => $mrp,
                'set_qty' => 1,
                'discount' => $discount,
                'status' => 1,
                'updated_by' => $this->userId,
                'created_by' => $this->userId,
            ] + ($repriced ? ['wef_date' => $this->wef] : [])));
            if ($repriced && class_exists(PricingHistoryService::class)) {   // DEC-355: no pricing history in the WABA edition
                app(PricingHistoryService::class)->accessory((int) $part->getKey(), $partNo, $this->wef, ['before' => $before, 'after' => $after],
                    $before === null ? 'insert' : 'update');
            }

            foreach ($scopes as $scope) {
                app(AccessoryScopeService::class)->save(AccessoryScope::firstOrNew([
                    'part_no' => $partNo,
                    'segment_code' => $scope['segment_code'],
                    'model_code' => $scope['model_code'],
                    'variant_code' => $scope['variant_code'],
                    'permit' => $scope['permit'],
                ])->fill([
                    'status' => 1,
                    'updated_by' => $this->userId,
                    'created_by' => $this->userId,
                ]));
            }

            $this->imported++;
        } catch (Throwable $e) {
            $this->errors[] = "Row {$rowNo} [{$type}]: ".$e->getMessage();
            Log::warning('AccessoryService processRow failed', [
                'row' => $rowNo,
                'type' => $type,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Discount column ONLY — no fallback to Retn % or any other column.
     * Empty / formula / invalid → 0.
     * Values 1–100 treated as percent points → fraction.
     */
    protected function parseDiscountOnly(mixed $raw): float
    {
        if ($raw === null || $raw === '') {
            return 0.0;
        }

        if (is_string($raw)) {
            $trim = trim($raw);
            if ($trim === '' || $trim[0] === '=' || preg_match('/#(DIV|VALUE|REF|N\/A|NAME|NUM|NULL)/i', $trim)) {
                return 0.0;
            }
            if (! preg_match('/^[+-]?\d+(\.\d+)?$/', $trim)) {
                return 0.0;
            }
            $val = (float) $trim;
        } elseif (is_numeric($raw)) {
            $val = (float) $raw;
        } else {
            return 0.0;
        }

        if ($val > 1 && $val <= 100) {
            $val = $val / 100;
        }

        if (abs($val) > 10) {
            return 0.0;
        }

        return round($val, 4);
    }

    /**
     * Cartesian product of resolved segment × model × variant × permit.
     * ANY / empty → null (wildcard match on list).
     */
    protected function expandScopes(
        string $segments,
        string $models,
        string $variants,
        string $permits,
        int $rowNo
    ): array {
        $segCodes = $this->resolveSegments($segments, $rowNo);
        $mdlCodes = $this->resolveModels($models, $rowNo);
        $varCodes = $this->resolveVariants($variants, $rowNo);
        $permits = $this->resolvePermits($permits);

        $rows = [];
        foreach ($segCodes as $seg) {
            foreach ($mdlCodes as $mdl) {
                // BUG-267: a named model decides the segment — "PERSONAL" (→ PV) on a BE 6 row must not hide it from BEV
                $rowSeg = $mdl !== null ? ($this->modelSegment($mdl) ?? $seg) : $seg;
                foreach ($varCodes as $var) {
                    foreach ($permits as $permit) {
                        $rows[] = [
                            'segment_code' => $rowSeg,
                            'model_code' => $mdl,
                            'variant_code' => $var,
                            'permit' => $permit,
                        ];
                    }
                }
            }
        }

        return array_values(array_unique($rows, SORT_REGULAR));
    }

    /**
     * BUG-266: the owner's MRP (ROUNDED) cells are formulas; read without calculation they arrive as "=ROUND(…)" text and
     * every MRP became 0. This import object asks Laravel Excel for the calculated values.
     */
    protected function calculatedImport(): WithCalculatedFormulas
    {
        return new class implements WithCalculatedFormulas {};
    }

    /** @var array<string, string|null> model code => its segment code (memo for one import) */
    protected array $modelSegments = [];

    /** The segment a model belongs to (BUG-267), null when the model is unknown. */
    protected function modelSegment(string $modelCode): ?string
    {
        if (! array_key_exists($modelCode, $this->modelSegments)) {
            $segment = VehicleModel::query()->where('code', $modelCode)->value('segment_code');
            $this->modelSegments[$modelCode] = $segment !== null ? strtoupper((string) $segment) : null;
        }

        return $this->modelSegments[$modelCode];
    }

    protected function resolveSegments(string $raw, int $rowNo): array
    {
        if ($raw === '' || strtoupper(trim($raw)) === 'ANY' || strtoupper(trim($raw)) === 'ALL') {
            return [null];
        }

        $out = [];
        foreach ($this->splitList($raw, true) as $piece) {
            $key = strtoupper($piece);
            if (array_key_exists($key, $this->segmentAliases)) {
                $out[] = $this->segmentAliases[$key];

                continue;
            }
            $code = Segment::query()
                ->whereRaw('UPPER(code) = ?', [$key])
                ->orWhereRaw('UPPER(name) = ?', [$key])
                ->value('code');
            if ($code) {
                $out[] = strtoupper($code);
            } else {
                // BUG-310: an unknown segment is skipped, never widened to ANY
                $this->warnings[] = "Row {$rowNo}: segment '{$piece}' is not in the vehicle master — skipped";
            }
        }

        if ($out === []) {
            throw new \InvalidArgumentException('none of its names is in the vehicle master — row not imported (BUG-310)');
        }

        return $out;
    }

    protected function resolveModels(string $raw, int $rowNo): array
    {
        if ($raw === '' || strtoupper(trim($raw)) === 'ANY' || strtoupper(trim($raw)) === 'ALL') {
            return [null];
        }

        $out = [];
        foreach ($this->splitList($raw, true) as $piece) {
            $code = $this->matchModelCode($piece);
            if ($code) {
                $out[] = $code;
            } else {
                // Segment names sometimes appear in MODEL column (BEV, PERSONAL…) — treat as ANY quietly
                $upper = strtoupper(trim($piece));
                if (isset($this->segmentAliases[$upper]) || in_array($upper, ['BEV', 'PV', 'CV', 'LMM'], true)) {
                    $out[] = null;   // a segment name in the MODEL column means the whole segment (deliberate)
                } else {
                    // BUG-310: an unknown model is skipped, never widened to ANY
                    $this->warnings[] = "Row {$rowNo}: model '{$piece}' is not in the vehicle master — skipped";
                }
            }
        }

        if ($out === []) {
            throw new \InvalidArgumentException('none of its names is in the vehicle master — row not imported (BUG-310)');
        }

        return $out;
    }

    protected function resolveVariants(string $raw, int $rowNo): array
    {
        if ($raw === '' || strtoupper(trim($raw)) === 'ANY' || strtoupper(trim($raw)) === 'ALL') {
            return [null];
        }

        $out = [];
        foreach ($this->splitList($raw) as $piece) {
            $key = strtoupper(preg_replace('/\s+/', '', $piece));
            $rec = Variant::query()
                ->where(function ($q) use ($key, $piece) {
                    $q->whereRaw("UPPER(REPLACE(code,' ','')) = ?", [$key])
                        ->orWhereRaw('UPPER(code) = ?', [strtoupper($piece)])
                        ->orWhereRaw("UPPER(REPLACE(COALESCE(display_name,''),' ','')) = ?", [$key])
                        ->orWhereRaw("UPPER(REPLACE(COALESCE(custom_name,''),' ','')) = ?", [$key])
                        ->orWhereRaw("UPPER(REPLACE(COALESCE(oem_name,''),' ','')) = ?", [$key]);
                })
                ->first();

            if ($rec) {
                $out[] = $rec->code;
            } else {
                // BUG-310: an unknown variant is skipped, never widened to ANY
                $this->warnings[] = "Row {$rowNo}: variant '{$piece}' is not in the vehicle master — skipped";
            }
        }

        if ($out === []) {
            throw new \InvalidArgumentException('none of its names is in the vehicle master — row not imported (BUG-310)');
        }

        return $out;
    }

    protected function resolvePermits(string $raw): array
    {
        // Blank / ANY / ALL → NULL (ANY) — same rule as segment/model/variant
        if ($raw === '' || in_array(strtoupper(trim($raw)), ['ANY', 'ALL'], true)) {
            return [null];
        }

        $out = [];
        foreach ($this->splitList($raw) as $piece) {
            if (in_array(strtoupper($piece), ['ANY', 'ALL', ''], true)) {
                $out[] = null;

                continue;
            }
            $out[] = Str::title(trim($piece)); // Passenger, Goods
        }

        return $out ?: [null];
    }

    /**
     * Match Excel model label to xlr8_vehicle_model.code.
     *
     * Live table columns: code, name, oem_name (NO custom_name).
     * Codes may contain spaces (e.g. "XUV 3XO", "THAR ROXX", "BOLERO NEO").
     */
    protected function matchModelCode(string $piece): ?string
    {
        $piece = trim($piece);
        if ($piece === '') {
            return null;
        }

        // DEC-153: known spellings ("3-X0", "3OO", "SCORPIO CLASSIC" …) come from the synonym service (entity type
        // Model, canonical = model code); the list that lived here moved into the synonym table
        $synonym = app(SynonymService::class)->getSynonym('Model', $piece);
        if ($synonym !== null && VehicleModel::query()->where('code', $synonym)->exists()) {
            return $synonym;
        }
        $normalized = strtoupper(preg_replace('/[\s\-_]+/', '', $piece));

        // 1) Exact / normalized match on code
        $row = VehicleModel::query()
            ->where(function ($q) use ($piece, $normalized) {
                $q->whereRaw('UPPER(code) = ?', [strtoupper($piece)])
                    ->orWhereRaw("UPPER(REPLACE(REPLACE(code,' ',''),'-','')) = ?", [$normalized]);
            })
            ->first();
        if ($row) {
            return $row->code;
        }

        // 2) name / oem_name only (schema has no custom_name)
        $row = VehicleModel::query()
            ->where(function ($q) use ($piece, $normalized) {
                $q->whereRaw('UPPER(name) = ?', [strtoupper($piece)])
                    ->orWhereRaw("UPPER(REPLACE(REPLACE(COALESCE(name,''),' ',''),'-','')) = ?", [$normalized])
                    ->orWhereRaw('UPPER(COALESCE(oem_name,\'\')) = ?', [strtoupper($piece)])
                    ->orWhereRaw("UPPER(REPLACE(REPLACE(COALESCE(oem_name,''),' ',''),'-','')) = ?", [$normalized]);
            })
            ->first();
        if ($row) {
            return $row->code;
        }

        // 3) Loose contains on code/name (min length 4 to avoid noise)
        if (strlen($normalized) >= 4) {
            $row = VehicleModel::query()
                ->where(function ($q) use ($normalized) {
                    $q->whereRaw("UPPER(REPLACE(REPLACE(code,' ',''),'-','')) LIKE ?", ['%'.$normalized.'%'])
                        ->orWhereRaw("UPPER(REPLACE(REPLACE(COALESCE(name,''),' ',''),'-','')) LIKE ?", ['%'.$normalized.'%']);
                })
                ->first();
            if ($row) {
                return $row->code;
            }
        }

        return null;
    }

    // ─────────────────────────────────────────────────────────────
    // LIST / FETCH
    // ─────────────────────────────────────────────────────────────

    /**
     * List accessories.
     *
     * MANDATORY filters: segment, model, variant, permit (keys must be present).
     * Allowed combinations ONLY:
     *   1) ALL four = ANY  → full catalog for the requested type(s)
     *   2) ALL four = concrete values → specific vehicle + permit combo
     * Mixed (some ANY, some concrete) is rejected.
     *
     * Stored scope NULL = ANY → matches any concrete fetch value at that level.
     * Hierarchy: segment → model → variant; ANY on a parent means all children.
     *
     * @param  array{
     *   type?: string|array,
     *   segment: string,   // code/name or ANY
     *   model: string,
     *   variant: string,
     *   permit: string,    // Passenger|Goods|ANY
     *   active_only?: bool
     * }  $filters
     * @return array<int, array<string, mixed>>
     *
     * @throws \InvalidArgumentException
     */
    public function list(array $filters = []): array
    {
        $this->assertScopeFilterContract($filters);

        $types = $this->normalizeTypeFilter($filters['type'] ?? 'all');
        $activeOnly = $filters['active_only'] ?? true;

        $segment = $this->normalizeSegmentFilter($filters['segment']);
        $model = $this->normalizeModelFilter($filters['model']);
        $variant = $this->normalizeVariantFilter($filters['variant']);
        $permit = $this->normalizePermitFilter($filters['permit']);

        $allAny = ($segment === null && $model === null && $variant === null && $permit === null);

        $query = Accessory::query()
            ->with(['scopes' => function ($q) use ($activeOnly) {
                if ($activeOnly) {
                    $q->where('status', 1)->whereNull('deleted_at');
                }
            }])
            ->whereIn('type', $types);

        if ($activeOnly) {
            $query->where('status', 1)->whereNull('deleted_at');
        }

        if (! $allAny) {
            // Specific vehicle+permit: match exact code OR NULL (ANY) on each scope column
            $query->whereHas('scopes', function ($q) use ($segment, $model, $variant, $permit, $activeOnly) {
                if ($activeOnly) {
                    $q->where('status', 1)->whereNull('deleted_at');
                }

                $q->where(function ($sq) use ($segment) {
                    $sq->where('segment_code', $segment)->orWhereNull('segment_code');
                });
                $q->where(function ($sq) use ($model) {
                    $sq->where('model_code', $model)->orWhereNull('model_code');
                });
                $q->where(function ($sq) use ($variant) {
                    $sq->where('variant_code', $variant)->orWhereNull('variant_code');
                });
                $q->where(function ($sq) use ($permit) {
                    $sq->where('permit', $permit)->orWhereNull('permit');
                });
            });
        } else {
            // ALL ANY: any accessory that has at least one active scope
            $query->whereHas('scopes', function ($q) use ($activeOnly) {
                if ($activeOnly) {
                    $q->where('status', 1)->whereNull('deleted_at');
                }
            });
        }

        $accessories = $query
            ->orderBy('type')
            ->orderBy('item')
            ->orderBy('part_no')
            ->get();

        $rows = [];
        foreach ($accessories as $acc) {
            $matchedScopes = $acc->scopes->filter(function ($s) use ($allAny, $segment, $model, $variant, $permit) {
                if ($allAny) {
                    return true;
                }
                if ($s->segment_code !== null && strtoupper((string) $s->segment_code) !== $segment) {
                    return false;
                }
                if ($s->model_code !== null && strtoupper((string) $s->model_code) !== $model) {
                    return false;
                }
                if ($s->variant_code !== null && strtoupper((string) $s->variant_code) !== strtoupper((string) $variant)) {
                    return false;
                }
                if ($s->permit !== null && $s->permit !== '' && $s->permit !== $permit) {
                    return false;
                }

                return true;
            });

            if ($matchedScopes->isEmpty()) {
                continue;
            }

            foreach ($matchedScopes as $scope) {
                $rows[] = $this->formatListRow($acc, $scope);
            }
        }

        return $rows;
    }

    /**
     * Enforce: segment, model, variant, permit keys required;
     * either ALL are ANY or ALL are concrete — no mixed mode.
     *
     * @throws \InvalidArgumentException
     */
    protected function assertScopeFilterContract(array $filters): void
    {
        foreach (['segment', 'model', 'variant', 'permit'] as $key) {
            if (! array_key_exists($key, $filters)) {
                throw new \InvalidArgumentException(
                    "Accessory fetch requires '{$key}'. Pass ANY for catalog-wide listing, or a concrete value for a vehicle+permit combo."
                );
            }
        }

        $flags = [
            'segment' => $this->isAnyToken($filters['segment']),
            'model' => $this->isAnyToken($filters['model']),
            'variant' => $this->isAnyToken($filters['variant']),
            'permit' => $this->isAnyToken($filters['permit']),
        ];

        $anyCount = count(array_filter($flags));
        if ($anyCount !== 0 && $anyCount !== 4) {
            $detail = collect($flags)
                ->map(fn ($isAny, $k) => $k.'='.($isAny ? 'ANY' : 'concrete'))
                ->implode(', ');
            throw new \InvalidArgumentException(
                "Invalid scope combination ({$detail}). "
                .'Either set ALL of segment/model/variant/permit to ANY, '
                .'or provide concrete values for ALL four. Mixed combinations are not allowed.'
            );
        }
    }

    protected function isAnyToken(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }
        $v = strtoupper(trim((string) $value));

        return $v === '' || in_array($v, ['ANY', 'ALL', '*'], true);
    }

    protected function normalizeVariantFilter(mixed $variant): ?string
    {
        if ($this->isAnyToken($variant)) {
            return null;
        }
        $v = trim((string) $variant);

        return $this->matchVariantCode($v) ?? strtoupper($v);
    }

    protected function normalizePermitFilter(mixed $permit): ?string
    {
        if ($this->isAnyToken($permit)) {
            return null;
        }

        return Str::title(trim((string) $permit));
    }

    /**
     * Item names of a comma-separated part-number list (a booking's `accessories`), in the list's order; unknown part
     * numbers are skipped. One query; deleted items still named (DEC-161 — replaces the empty booking accessory table).
     *
     * @return list<string>
     */
    public function itemNames(?string $partNos): array
    {
        $parts = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $partNos)))));
        if ($parts === []) {
            return [];
        }
        $items = Accessory::withTrashed()->whereIn('part_no', $parts)->pluck('item', 'part_no')
            ->mapWithKeys(fn ($item, $part) => [strtoupper((string) $part) => (string) $item]);

        return array_values(array_filter(array_map(fn ($p) => $items[strtoupper($p)] ?? null, $parts)));
    }

    /**
     * Full bundle for a vehicle (excludes RTO_Tape + Kazam).
     * All four scope args are required (use 'ANY' for catalog-wide).
     */
    public function listForVehicle(
        string $segment,
        string $model,
        string $variant,
        string $permit
    ): array {
        return $this->list([
            'type' => 'all',
            'segment' => $segment,
            'model' => $model,
            'variant' => $variant,
            'permit' => $permit,
        ]);
    }

    /**
     * Explicit single-type fetch (use for RTO_Tape / Kazam).
     */
    public function listByType(
        string $type,
        string $segment,
        string $model,
        string $variant,
        string $permit
    ): array {
        return $this->list([
            'type' => $type,
            'segment' => $segment,
            'model' => $model,
            'variant' => $variant,
            'permit' => $permit,
        ]);
    }

    protected function formatListRow(Accessory $acc, $scope = null): array
    {
        return [
            'type' => $acc->type,
            'part_no' => $acc->part_no,
            'item' => $acc->item,
            'display_name' => $acc->display_name,
            'ndp' => $acc->ndp !== null ? (float) $acc->ndp : null,
            'mrp' => $acc->mrp !== null ? (float) $acc->mrp : null,
            'set_qty' => (int) $acc->set_qty,
            'discount' => $acc->discount !== null ? (float) $acc->discount : null,
            'segment_code' => $scope->segment_code ?? null,
            'model_code' => $scope->model_code ?? null,
            'variant_code' => $scope->variant_code ?? null,
            'permit' => $scope->permit ?? null,
            'status' => (int) $acc->status,
        ];
    }

    protected function normalizeTypeFilter(string|array $type): array
    {
        if (is_array($type)) {
            return array_values(array_intersect($type, Accessory::ALL_TYPES)) ?: Accessory::BUNDLE_TYPES;
        }

        $t = strtolower(trim($type));

        return match ($t) {
            'all', 'bundle', '' => Accessory::BUNDLE_TYPES,
            'onlyacc', 'only_acc', 'accessory' => [Accessory::TYPE_ACCESSORY],
            'ceramic' => [Accessory::TYPE_CERAMIC],
            'ppf' => [Accessory::TYPE_PPF],
            'maxicare' => [Accessory::TYPE_MAXICARE],
            'gps_vltd', 'gps vltd', 'gpsvltd' => [Accessory::TYPE_GPS_VLTD],
            'rto_tape', 'rto tape', 'rtotape' => [Accessory::TYPE_RTO_TAPE],
            'kazam' => [Accessory::TYPE_KAZAM],
            default => in_array($type, Accessory::ALL_TYPES, true)
                ? [$type]
                : Accessory::BUNDLE_TYPES,
        };
    }

    protected function normalizeSegmentFilter(mixed $segment): ?string
    {
        if ($this->isAnyToken($segment)) {
            return null;
        }
        $key = strtoupper(trim((string) $segment));
        if (array_key_exists($key, $this->segmentAliases)) {
            return $this->segmentAliases[$key]; // may be null for ANY alias — treated as ANY
        }
        $code = Segment::query()
            ->whereRaw('UPPER(code) = ?', [$key])
            ->orWhereRaw('UPPER(name) = ?', [$key])
            ->value('code');

        return $code ? strtoupper($code) : $key;
    }

    protected function normalizeModelFilter(mixed $model): ?string
    {
        if ($this->isAnyToken($model)) {
            return null;
        }
        $m = trim((string) $model);

        return $this->matchModelCode($m) ?? strtoupper(preg_replace('/[\s\-_]+/', '', $m));
    }

    protected function matchVariantCode(string $piece): ?string
    {
        $key = strtoupper(preg_replace('/\s+/', '', $piece));

        return Variant::query()
            ->where(function ($q) use ($key, $piece) {
                $q->whereRaw("UPPER(REPLACE(code,' ','')) = ?", [$key])
                    ->orWhereRaw('UPPER(code) = ?', [strtoupper(trim($piece))]);
            })
            ->value('code');
    }

    // ─────────────────────────────────────────────────────────────
    // EXPORT
    // ─────────────────────────────────────────────────────────────

    /**
     * Flat rows suitable for Excel export (one row per accessory×scope).
     */
    public function exportRows(array $filters = [], bool $activeFirst = true): array
    {
        $types = $this->normalizeTypeFilter($filters['type'] ?? 'all');
        // For export, allow including RTO/Kazam when type=all_including or explicit
        if (($filters['type'] ?? '') === 'all_with_special') {
            $types = Accessory::ALL_TYPES;
        }

        $activeOnly = ! empty($filters['active_only']);

        $query = Accessory::query()
            ->with(['scopes' => function ($q) use ($activeOnly, $activeFirst) {
                if ($activeOnly) {
                    $q->where('status', 1);
                }
                if ($activeFirst) {
                    $q->orderByDesc('status');
                }
                $q->orderBy('segment_code')->orderBy('model_code')->orderBy('variant_code');
            }])
            ->whereIn('type', $types);

        if ($activeOnly) {
            $query->where('status', 1);
        }

        if (! empty($filters['part_no'])) {
            $query->where('part_no', 'like', '%'.trim($filters['part_no']).'%');
        }

        $accessories = $query->orderBy('type')->orderBy('item')->orderBy('part_no')->get();

        $rows = [];
        foreach ($accessories as $acc) {
            $scopes = $acc->scopes;
            if ($scopes->isEmpty()) {
                $rows[] = $this->mapExportRow($acc, null);

                continue;
            }
            foreach ($scopes as $scope) {
                $rows[] = $this->mapExportRow($acc, $scope);
            }
        }

        return $rows;
    }

    protected function mapExportRow(Accessory $acc, $scope = null): array
    {
        $status = ((int) $acc->status === 1 && (! $scope || (int) $scope->status === 1))
            ? 'ACTIVE'
            : 'INACTIVE';

        return [
            'TYPE' => $acc->type,
            'SEGMENT' => $scope->segment_code ?? '',
            'MODEL' => $scope->model_code ?? '',
            'Variant' => $scope->variant_code ?? '',
            'Permit' => $scope->permit ?? '',
            'DISPLAY NAME' => (string) ($acc->display_name ?? ''),
            'ITEM NAME' => (string) $acc->item,
            'PART NO.' => (string) $acc->part_no,
            'Set Qty' => (int) $acc->set_qty,
            'NDP' => $acc->ndp,
            'MRP (ROUNDED)' => $acc->mrp,
            'Discount' => $acc->discount,
            'STATUS' => $status,
        ];
    }

    // ─────────────────────────────────────────────────────────────
    // HELPERS
    // ─────────────────────────────────────────────────────────────

    protected function resolveSheetType(string $sheetName): ?string
    {
        $key = strtolower(trim($sheetName));

        return $this->sheetTypeMap[$key] ?? null;   // unknown title → the caller falls back to the sheet's position
    }

    /**
     * The workbook's sheet titles in order (BUG-265: `Excel::toCollection()` keys sheets by position only).
     *
     * @return list<string> empty when the file cannot be read this way
     */
    protected function sheetNames(string $path): array
    {
        try {
            $reader = IOFactory::createReaderForFile($path);

            return method_exists($reader, 'listWorksheetNames') ? array_values($reader->listWorksheetNames($path)) : [];   // CSV has no sheet names
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * When Maatwebsite returns numeric sheet keys, map by position.
     * Order matches the Accessories.xlsx workbook.
     */
    public function importExcelWithSheetOrder(string $path, int $userId = 1, ?string $wef = null): array
    {
        $this->wef = $wef ?: now()->toDateString();
        $this->resetCounters();
        $this->userId = $userId;
        $this->startLog($userId, basename($path));

        $orderMap = [
            0 => Accessory::TYPE_ACCESSORY,
            1 => Accessory::TYPE_MAXICARE,
            2 => Accessory::TYPE_CERAMIC,
            3 => Accessory::TYPE_PPF,
            4 => Accessory::TYPE_GPS_VLTD,
            5 => Accessory::TYPE_RTO_TAPE,
            6 => Accessory::TYPE_KAZAM,
        ];

        $fatal = false;
        try {
            if (! is_file($path)) {
                throw new \InvalidArgumentException("File not found: {$path}");
            }

            $sheets = Excel::toCollection($this->calculatedImport(), $path);   // BUG-266: formula cells as their values
            $names = $this->sheetNames($path);

            DB::transaction(function () use ($sheets, $orderMap, $names) {
                // BUG-299: switch the catalogue off, never delete it; the rows below switch back on
                AccessoryScope::query()->where('status', '!=', 0)->update(['status' => 0, 'updated_by' => $this->userId]);
                Accessory::query()->where('status', '!=', 0)->update(['status' => 0, 'updated_by' => $this->userId]);

                $index = 0;
                foreach ($sheets as $sheetName => $collection) {
                    // BUG-265: toCollection keys sheets by position, so the real title comes from the workbook
                    $sheetName = $names[$index] ?? (string) $sheetName;
                    $type = $this->resolveSheetType($sheetName)
                        ?? ($orderMap[$index] ?? null);
                    $index++;

                    if (! $type || $collection->isEmpty()) {
                        if (! $type) {
                            $this->warnings[] = "Sheet index/name '{$sheetName}' skipped.";
                        }

                        continue;
                    }

                    // DEC-199: the header may sit below blank rows; row numbers are the sheet's own (1-based)
                    // DEC-215: registered alias titles read as the catalogue's own (header search only; data rows untouched)
                    $top = $collection->map(fn ($r) => SheetAliases::apply(SheetAliases::ACCESSORIES, $r->toArray(), self::COLUMNS))->all();
                    $at = HeaderRow::find($top, self::HEADER_LABELS);
                    if ($at === null) {
                        $this->warnings[] = "Sheet '{$sheetName}': header row (".implode(', ', self::HEADER_LABELS).') not found — skipped.';

                        continue;
                    }
                    $headers = $top[$at];
                    $collection->slice($at + 1)->each(function ($row, $rowIndex) use ($headers, $type) {
                        $assoc = $this->mapRowWithHeaders($row->toArray(), $headers);
                        $this->processRow($rowIndex + 1, $assoc, $type);
                    });
                }
            });
        } catch (Throwable $e) {
            $fatal = true;
            $this->errors[] = $e->getMessage();
            Log::error('AccessoryService::importExcelWithSheetOrder failed', [
                'error' => $e->getMessage(),
            ]);
        }

        $this->finishLog();

        // DEC-237 (X60): a row that cannot be imported is reported and skipped — only a failure of the whole import fails it
        $success = ! $fatal;

        return [
            'success' => $success,
            'message' => ! $success ? 'Import failed' : ($this->errors === [] ? 'Import completed' : 'Import completed — '.count($this->errors).' row(s) not imported'),
            'total_records' => $this->total,
            'imported_count' => $this->imported,
            'skipped_count' => $this->skipped,
            'errors_count' => count($this->errors),
            'warnings' => $this->warnings,
            'errors' => $this->errors,
        ];
    }

    protected function mapRowWithHeaders(array $rowData, array $headers): array
    {
        $mapped = [];
        foreach ($rowData as $i => $value) {
            $header = trim((string) ($headers[$i] ?? "col_{$i}"));
            $mapped[strtolower($header)] = $value;
            $mapped[strtoupper($header)] = $value;
            $mapped[$header] = $value;
        }

        return $mapped;
    }

    protected function cell(array $row, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $row) && $row[$key] !== null && $row[$key] !== '') {
                return $row[$key];
            }
            $lower = strtolower($key);
            if (array_key_exists($lower, $row) && $row[$lower] !== null && $row[$lower] !== '') {
                return $row[$lower];
            }
        }

        return null;
    }

    protected function splitList(string $raw, bool $slash = false): array
    {
        // DEC-160: a piece picked from the export's dropdown reads `CODE : Name`; keep its code.
        // DEC-237: model / segment lists also split on "/" ("XUV7XO/ SCORPIO") — names there never hold a slash.
        return array_values(array_filter(array_map(fn (string $piece) => trim((string) WorkbookLists::code(trim($piece))), preg_split($slash ? '#[,;|/]+#' : '/[,;|]+/', $raw) ?: [])));
    }

    protected function toDecimal(mixed $v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_numeric($v)) {
            return round((float) $v, 4);
        }
        if (! is_string($v)) {
            return null;
        }
        $trim = trim($v);
        // Never strip digits out of formulas (=A1*B1) or Excel errors
        if ($trim === '' || $trim[0] === '=' || preg_match('/#(DIV|VALUE|REF|N\/A|NAME|NUM|NULL)/i', $trim)) {
            return null;
        }
        if (! preg_match('/^[+-]?\d+(\.\d+)?$/', $trim)) {
            return null;
        }

        return round((float) $trim, 4);
    }

    protected function resetCounters(): void
    {
        $this->errors = [];
        $this->warnings = [];
        $this->total = 0;
        $this->imported = 0;
        $this->skipped = 0;
        $this->log = null;
    }

    protected function startLog(int $userId, string $filename): void
    {
        if (! class_exists(ImportLog::class)) {
            return;
        }
        try {
            $this->log = app(ImportLogService::class)->start([   // DEC-177
                'user_id' => $userId,
                'filename' => $filename,
                'import_type' => 'vehicle_accessories',
                'warnings' => ['module' => 'vehicle_accessories'],
            ]);
        } catch (Throwable) {
            $this->log = null;
        }
    }

    protected function finishLog(): void
    {
        if (! $this->log) {
            return;
        }
        try {
            app(ImportLogService::class)->finish($this->log, [   // DEC-177
                'total_records' => $this->total,
                'imported_count' => $this->imported,
                'skipped_count' => $this->skipped,
                'errors_count' => count($this->errors),
                'errors' => $this->errors,
                'warnings' => $this->warnings,
                'status' => count($this->errors) ? 'partial' : 'success',
                'completed_at' => now(),
                'duration_seconds' => optional($this->log->started_at)->diffInSeconds(now()),
            ]);
        } catch (Throwable) {
            // ignore log failures
        }
    }
}
