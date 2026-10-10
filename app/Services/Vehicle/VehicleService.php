<?php

/**
 * Path: app/Services/Vehicle/VehicleService.php
 *
 * Single source of truth for Segment → SubSegment → Model → Variant.
 *
 * Price List stub (new only):
 *   OEM Code    → variant.code (full)
 *                 last 2 chars → color, color_code, color_name
 *   OEM Model   → model.code, model.name, model.oem_name
 *                 variant.model_code
 *   OEM Variant → variant.oem_name, variant.custom_name
 *   All strings trim + UPPERCASE.
 *
 * Completeness (Vehicle Info only) — see isComplete().
 *
 * Every write goes through the entity services (Segment/SubSegment/VehicleModel/Variant/Keyvalue,
 * DEC-050/058), so a price-list stub or a Vehicle Info row follows the same field rules as the screens.
 */

namespace App\Services\Vehicle;

use App\Models\Utilities\KeyValue\Keyvalue;
use App\Models\Vehicle\Segment;
use App\Models\Vehicle\SubSegment;
use App\Models\Vehicle\Variant;
use App\Models\Vehicle\VehicleModel;
use App\Services\KeywordValueService;
use App\Services\Utils\KeyvalueService;
use App\Support\Entity\EntityService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Vehicle masters helper: normalised codes, find-or-create for imports, completeness, option lists and colour look-ups.
 */
class VehicleService
{
    public const STATUS_ACTIVE = 'ACTIVE';

    public const STATUS_INACTIVE = 'INACTIVE';

    public const STATUS_DISCONTINUED = 'DISCONTINUED';

    public const STATUS_INCOMPLETE = 'INCOMPLETE';

    public const STATUS_ALL = 'ALL';

    /** A value as a trimmed upper-case string. */
    public function norm(mixed $value): string
    {
        return strtoupper(trim((string) $value));
    }

    /** The colour code of an OEM code (its last two characters; NA for LMM TZU material codes, DEC-073). */
    public function colorFromOemCode(string $oemCode, ?string $sheetCode = null): string
    {
        // LMM TZU material codes (e.g. 0000AMJ00030N) carry no colour suffix (DEC-073)
        if ($sheetCode !== null && str_contains($this->norm($sheetCode), 'TZU')) {
            return 'NA';
        }
        $code = $this->norm($oemCode);

        return strlen($code) >= 2 ? substr($code, -2) : $code;
    }

    /**
     * First token after "PRICE LIST" in the sheet title.
     * "Price List PV" → PV, "Price List LMM TZU" → LMM
     */
    public function segmentFromSheetTitle(string $sheetTitle): string
    {
        $title = $this->norm($sheetTitle);
        $title = preg_replace('/^PRICE\s*LIST\s*/', '', $title) ?? $title;
        $parts = preg_split('/\s+/', trim($title)) ?: [];
        $token = $parts[0] ?? 'PV';

        $map = config('pricing.sheet_segment_map', []);

        return $this->norm($map[$token] ?? $token);
    }

    /** The segment with that code, created (through SegmentService) when missing. */
    public function findOrCreateSegment(string $code, ?string $name = null, ?int $userId = null): Segment
    {
        $segments = app(SegmentService::class);
        $code = (string) $segments->normalise(['code' => $code])['code'];

        return Segment::query()->where('code', $code)->first()
            ?? $segments->create(['code' => $code, 'name' => $name ?: $code, 'is_active' => true]);
    }

    /** The sub-segment of a segment (code defaults to the segment's), created when missing. */
    public function findOrCreateSubSegment(string $segmentCode, ?string $code = null, ?string $name = null, ?int $userId = null): SubSegment
    {
        $segment = $this->findOrCreateSegment($segmentCode, null, $userId);
        $code = $this->norm($code ?: $segment->code);

        $candidates = $this->codeCandidates(SubSegmentService::class, $code);
        $row = SubSegment::query()
            ->where('segment_code', $segment->code)
            ->where(function ($q) use ($candidates, $code) {
                $q->whereIn('code', $candidates)
                    ->orWhereRaw('UPPER(REPLACE(name, " ", "")) = ?', [preg_replace('/[^A-Z0-9]/', '', $code)]);
            })
            ->first();

        return $row ?? app(SubSegmentService::class)->create([
            'segment_code' => $segment->code,
            'code' => $candidates[0],
            'name' => $name ?: $code,
            'is_active' => true,
        ]);
    }

    /**
     * OEM Model → model.code / name / oem_name. Creates only if missing (through VehicleModelService).
     */
    public function findOrCreateModel(
        string $oemModel,
        string $segmentCode,
        ?string $subSegmentCode = null,
        ?int $userId = null
    ): VehicleModel {
        $oemModel = $this->norm($oemModel);
        $subSegment = $this->findOrCreateSubSegment($segmentCode, $subSegmentCode ?: $segmentCode, $subSegmentCode ?: $segmentCode, $userId);

        $candidates = $this->modelCodeCandidates($oemModel);
        $model = VehicleModel::query()
            ->where(function ($q) use ($candidates, $oemModel) {
                $q->whereIn('code', $candidates)
                    ->orWhereRaw('UPPER(TRIM(name)) = ?', [$oemModel])
                    ->orWhereRaw('UPPER(TRIM(oem_name)) = ?', [$oemModel]);
            })
            ->first();

        return $model ?? app(VehicleModelService::class)->create([
            'segment_code' => $subSegment->segment_code,
            'sub_segment_code' => $subSegment->code,
            'code' => $candidates[0],
            'name' => $oemModel,
            'oem_name' => $oemModel,
            'is_active' => true,
        ]);
    }

    /**
     * Codes a model may be stored under: the canonical code first (THAR-ROXX, DEC-049), then the
     * legacy spellings (THAR ROXX, THARROXX) still found in older rows.
     *
     * @return list<string>
     */
    /** @var array<string, VehicleModel|null> */
    private array $modelMemo = [];

    /**
     * An existing model by any of its names (canonical code, spaced / compact code, custom name, OEM name) — never
     * creates one. Used by the add-on / discount imports to turn "Bolero Neo +" into BOLERO-NEO-PLUS (DEC-077).
     */
    public function findModel(string $name): ?VehicleModel
    {
        $name = $this->norm($name);
        if ($name === '') {
            return null;
        }
        if (! array_key_exists($name, $this->modelMemo)) {
            $candidates = $this->modelCodeCandidates($name);
            $this->modelMemo[$name] = VehicleModel::query()
                ->where(function ($q) use ($candidates, $name) {
                    $q->whereIn('code', $candidates)
                        ->orWhereRaw('UPPER(TRIM(name)) = ?', [$name])
                        ->orWhereRaw('UPPER(TRIM(oem_name)) = ?', [$name]);
                })
                ->orderByRaw('CASE WHEN code IN ('.implode(',', array_fill(0, count($candidates), '?')).') THEN 0 ELSE 1 END', $candidates)
                ->first();
        }

        return $this->modelMemo[$name];
    }

    /** The codes an OEM model name may be stored under (canonical, upper-case, compact). */
    public function modelCodeCandidates(string $oemModel): array
    {
        return $this->codeCandidates(VehicleModelService::class, $oemModel);
    }

    /**
     * @param  class-string<EntityService>  $service
     * @return list<string>
     */
    private function codeCandidates(string $service, string $value): array
    {
        $upper = $this->norm($value);
        $canonical = (string) (app($service)->normalise(['code' => $upper])['code'] ?? $upper);
        $compact = preg_replace('/[^A-Z0-9]/', '', $upper) ?: $upper;

        return array_values(array_unique(array_filter([$canonical, $upper, $compact])));
    }

    /**
     * Price List detect: create stub variant only if OEM Code does not exist.
     *
     * @return array{variant: Variant, created: bool, model: VehicleModel}
     */
    public function createStubFromPriceList(
        string $oemCode,
        string $oemModel,
        string $oemVariant,
        string $sheetTitle,
        ?int $userId = null
    ): array {
        $oemCode = $this->norm($oemCode);
        $oemModel = $this->norm($oemModel);
        $oemVariant = $this->norm($oemVariant);
        $color = $this->colorFromOemCode($oemCode, $sheetTitle);
        $segmentCode = $this->segmentFromSheetTitle($sheetTitle);

        $existing = Variant::query()->where('code', $oemCode)->first();
        if ($existing) {
            return [
                'variant' => $existing,
                'created' => false,
                'model' => $existing->vehicleModel ?? $this->findOrCreateModel(
                    $existing->model_code,
                    $existing->segment_code,
                    $existing->sub_segment_code,
                    $userId
                ),
            ];
        }

        $model = $this->findOrCreateModel($oemModel, $segmentCode, $segmentCode, $userId);

        // Written through VariantService (DEC-050): same field rules as the screen and the vehicle import.
        $variant = app(VariantService::class)->create([
            'segment_code' => $model->segment_code,
            'sub_segment_code' => $model->sub_segment_code,
            'model_code' => $model->code,
            'code' => $oemCode,
            'oem_name' => $oemVariant !== '' ? $oemVariant : $oemModel,
            // DEC-073: a FRESH stub carries only what the price list knows (code, OEM names, colour code); colour name,
            // custom variant, taxi flag, wheels … are left for the Vehicle Info round-trip so the stub is INCOMPLETE
            'color_code' => $color,
            'is_csd' => false,
            'is_active' => false,
            'status_id' => $this->kkvId('VEHICLE_STATUS', self::STATUS_INCOMPLETE),
        ]);

        Log::info('[VehicleService] stub created', [
            'oem_code' => $oemCode,
            'oem_model' => $oemModel,
            'segment' => $segmentCode,
        ]);

        return ['variant' => $variant, 'created' => true, 'model' => $model];
    }

    /**
     * Apply Vehicle Info row onto an existing variant (matched by OEM Code). The model and the
     * variant are updated through their entity services; a value that breaks a field rule rejects
     * the row (the importer reports it).
     *
     * With `$mastersMustExist` (the Vehicle Info workbook import, owner request 30-09) the row must relate to existing
     * masters: an unknown segment / sub-segment is rejected instead of created, and transmission / drivetrain must match
     * their keyword masters (`TRANSMISSION`, `DRIVETRAIN`; a code or a label is accepted, then stored in the variant
     * service's format — e.g. `Automatic`, `RWD`).
     *
     * @return array{complete:bool,missing:array,active:bool,variant:Variant}
     */
    public function applyVehicleInfo(Variant $variant, array $row, ?int $userId = null, bool $mastersMustExist = false): array
    {
        $segmentCode = $this->norm($row['segment'] ?? $variant->segment_code);
        $subCode = $this->norm($row['sub_segment'] ?? $variant->sub_segment_code ?: $segmentCode);
        $changes = [];

        if ($mastersMustExist) {
            $unknown = [];
            if ($segmentCode !== '' && ! Segment::query()->where('code', $segmentCode)->exists()) {
                $unknown['segment'] = "Unknown Segment \"{$segmentCode}\" (not in the segment master).";
            } elseif ($segmentCode !== '' && ! SubSegment::query()->where('segment_code', $segmentCode)->where('code', $subCode)->exists()) {
                $unknown['sub_segment'] = "Unknown Sub Segment \"{$subCode}\" for segment {$segmentCode}.";
            }
            foreach (['transmission' => ['TRANSMISSION', 'Transmission'], 'drivetrain' => ['DRIVETRAIN', 'Drivetrain']] as $field => [$keyword, $label]) {
                if (! isset($row[$field]) || $row[$field] === '') {
                    continue;
                }
                // the variant service's own transforms first (e.g. AT → Automatic), then the master
                $normalised = (string) (app(VariantService::class)->normalise([$field => (string) $row[$field]])[$field] ?? $row[$field]);
                $code = $this->keywordCode($keyword, $normalised);
                if ($code === null) {
                    $unknown[$field] = "Unknown {$label} \"{$row[$field]}\" (not in key values {$keyword}).";
                } else {
                    $row[$field] = $code;
                }
            }
            if ($unknown !== []) {
                throw ValidationException::withMessages($unknown);
            }
        }

        if ($segmentCode !== '') {
            $subSegment = $this->findOrCreateSubSegment($segmentCode, $subCode, $subCode, $userId);
            $changes['segment_code'] = $subSegment->segment_code;
            $changes['sub_segment_code'] = $subSegment->code;
        }

        if (! empty($row['custom_model'])) {
            $model = null;
            if ($variant->model_code) {
                $model = VehicleModel::query()->whereIn('code', $this->modelCodeCandidates($variant->model_code))->first();
            }
            if (! $model && ! empty($row['oem_model'])) {
                $model = $this->findOrCreateModel(
                    (string) $row['oem_model'],
                    $segmentCode ?: ($variant->segment_code ?? 'PV'),
                    $subCode ?: $variant->sub_segment_code,
                    $userId
                );
                $changes['model_code'] = $model->code;
            }
            if ($model) {
                $modelChanges = ['name' => $row['custom_model']];
                if (empty($model->oem_name) && ! empty($row['oem_model'])) {
                    $modelChanges['oem_name'] = $row['oem_model'];
                }
                if (isset($changes['segment_code'])) {
                    $modelChanges['segment_code'] = $changes['segment_code'];
                    $modelChanges['sub_segment_code'] = $changes['sub_segment_code'];
                }
                $model = app(VehicleModelService::class)->update($model, $modelChanges);
                $variant->setRelation('vehicleModel', $model);
            }
        }

        foreach ([
            'custom_variant' => 'custom_name',
            'display_name' => 'display_name',
            'colour_name' => 'color',
            'taxi_price' => 'taxi_price',
            'seating' => 'seating_capacity',
            'wheels' => 'wheels',
            'transmission' => 'transmission',
            'drivetrain' => 'drivetrain',
            'cc' => 'cc_capacity',
            'motor' => 'motor',
            'gvw' => 'gvw',
            'gst_percent' => 'gst_percent',
            'shield_pack' => 'shield_pack',
        ] as $sheetField => $column) {
            if (isset($row[$sheetField]) && $row[$sheetField] !== '') {
                $changes[$column] = $row[$sheetField];
            }
        }

        // unknown lookup values reject the row (DEC-073) — add them under Utilities → Key values, never auto-created
        $unknown = [];
        foreach (['fuel_type_id' => ['FUEL_TYPE', 'fuel', 'Fuel'], 'permit_id' => ['PERMIT', 'permit', 'Permit'], 'body_make_id' => ['BODY_MAKE', 'body_make', 'Body Make'], 'body_type_id' => ['BODY_TYPE', 'body_type', 'Body Type']] as $column => [$keyword, $sheetField, $label]) {
            $value = $row[$sheetField] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            $id = $this->kkvId($keyword, $value);
            if ($id === null) {
                $unknown[$sheetField] = "Unknown {$label} \"{$value}\" (not in key values {$keyword}).";
            } else {
                $changes[$column] = $id;
            }
        }
        if ($unknown !== []) {
            throw ValidationException::withMessages($unknown);
        }

        // Completeness is judged on the values as they will be stored (the service's formats).
        $variants = app(VariantService::class);
        $probe = clone $variant;
        $probe->forceFill(array_intersect_key($variants->normalise($changes), $changes));

        $status = $this->norm($row['status'] ?? '');
        $missing = $this->missingFields($probe);
        $complete = $missing === [];

        if (in_array($status, [self::STATUS_ACTIVE, '1', 'Y', 'YES'], true)) {
            // only a complete vehicle can be Active; asking for Active on an incomplete one leaves it INCOMPLETE
            $changes['is_active'] = $complete;
            $changes['status_id'] = $this->kkvId('VEHICLE_STATUS', $complete ? self::STATUS_ACTIVE : self::STATUS_INCOMPLETE) ?? $variant->status_id;
        } elseif (in_array($status, [self::STATUS_INACTIVE, '0', 'N', 'NO'], true)) {
            $changes['is_active'] = false;
            $changes['status_id'] = $this->kkvId('VEHICLE_STATUS', 'INACTIVE') ?? $variant->status_id;
        } elseif ($status === self::STATUS_DISCONTINUED) {
            $changes['is_active'] = false;
            $changes['status_id'] = $this->kkvId('VEHICLE_STATUS', 'DISCONTINUED') ?? $variant->status_id;
        } else {
            $changes['is_active'] = $complete ? (bool) $variant->is_active : false;
            $changes['status_id'] = $this->kkvId('VEHICLE_STATUS', $complete ? ($changes['is_active'] ? 'ACTIVE' : 'INACTIVE') : self::STATUS_INCOMPLETE) ?? $variant->status_id;
        }

        $variant = $variants->update($variant, $changes);

        return [
            'complete' => $complete,
            'missing' => $missing,
            'active' => (bool) $variant->is_active,
            'variant' => $variant,
        ];
    }

    /** Whether the variant has every field pricing needs. */
    public function isComplete(Variant $variant): bool
    {
        return $this->missingFields($variant) === [];
    }

    /**
     * Missing completeness fields — the single rule lives in VehicleCompleteness (DEC-073).
     *
     * @return list<string>
     */
    public function missingFields(Variant $variant): array
    {
        return app(VehicleCompleteness::class)->missing($variant);
    }

    /** The variant's permit code from its look-up id, or null. */
    public function permitCode(Variant $variant): ?string
    {
        if (! $variant->permit_id) {
            return null;
        }
        $row = Keyvalue::query()->find($variant->permit_id);

        return $row ? $this->norm($row->code ?? $row->value) : null;
    }

    /** The variant's fuel code from its look-up id, or null. */
    public function fuelCode(Variant $variant): ?string
    {
        if (! $variant->fuel_type_id) {
            return null;
        }
        $row = Keyvalue::query()->find($variant->fuel_type_id);

        return $row ? $this->norm($row->code ?? $row->value) : null;
    }

    /** @var array<string, int|null> keyword|value => key-value id, for this service instance (one import run) */
    private array $kkvMemo = [];

    /**
     * One entry per distinct value of a keyword master, keyed by its canonical code (duplicates such as `AUTOMATIC` /
     * `AUTOMATIC_1` collapse to the code without the numeric suffix — the keyword clean-up is to-do F6). Used for the
     * Vehicle Info dropdowns and to accept a code or a label on import.
     *
     * @return array<string, string> code => label
     */
    public function keywordOptions(string $keyword): array
    {
        $out = [];
        $seen = [];
        $enum = KeywordValueService::getEnum($keyword, false);
        uksort($enum, fn ($a, $b) => [preg_match('/_\d+$/', (string) $a), (string) $a] <=> [preg_match('/_\d+$/', (string) $b), (string) $b]);
        foreach ($enum as $code => $label) {
            $key = $this->norm((string) $label);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[$this->norm((string) $code)] = (string) $label;
        }
        ksort($out);

        return $out;
    }

    /** The canonical keyword code for a code or label (case-insensitive), or null when the master has neither. */
    public function keywordCode(string $keyword, string $value): ?string
    {
        $value = $this->norm($value);
        foreach ($this->keywordOptions($keyword) as $code => $label) {
            if ($code === $value || $this->norm($label) === $value) {
                return $code;
            }
        }
        foreach (KeywordValueService::getEnum($keyword, false) as $code => $label) {
            if ($this->norm((string) $code) === $value || $this->norm((string) $label) === $value) {
                return $this->keywordCode($keyword, (string) $label) ?? $this->norm((string) $code);
            }
        }

        return null;
    }

    /** The look-up value id of a keyword and value (created when $create), memoised; null when empty or unknown. */
    public function kkvId(string $keyword, mixed $value, bool $create = false): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $memoKey = $keyword.'|'.$this->norm((string) $value);
        if (! $create && array_key_exists($memoKey, $this->kkvMemo)) {
            return $this->kkvMemo[$memoKey];
        }

        return $this->kkvMemo[$memoKey] = $this->resolveKkvId($keyword, $value, $create);
    }

    private function resolveKkvId(string $keyword, mixed $value, bool $create): ?int
    {
        $code = $this->norm((string) $value);
        $compact = preg_replace('/[^A-Z0-9]/', '', $code) ?: $code;
        $keywords = array_unique([$keyword, str_replace('_', '', $keyword)]);

        foreach ($keywords as $kw) {
            foreach ([$code, $compact] as $try) {
                try {
                    $id = KeywordValueService::getValueId($kw, $try, false);
                    if ($id) {
                        return (int) $id;
                    }
                } catch (\Throwable) {
                    // fall through to table lookup
                }
            }
        }

        $row = Keyvalue::query()
            ->whereIn('keyword_code', array_map(fn ($k) => $this->norm($k), $keywords))
            ->where(function ($q) use ($code, $compact) {
                $q->whereRaw('UPPER(code) = ?', [$code])
                    ->orWhereRaw('UPPER(code) = ?', [$compact])
                    ->orWhereRaw('UPPER(value) = ?', [$code])
                    ->orWhereRaw('UPPER(REPLACE(value," ","")) = ?', [$compact]);
            })
            ->first();

        if ($row) {
            return (int) $row->id;
        }

        if (! $create) {
            return null;
        }

        try {
            $row = app(KeyvalueService::class)->create([
                'keyword_code' => $this->norm($keyword),
                'code' => $compact,
                'value' => $code,
                'is_active' => true,
            ]);

            return (int) $row->id;
        } catch (\Throwable) {
            $row = Keyvalue::query()
                ->where('keyword_code', $this->norm($keyword))
                ->where(function ($q) use ($code, $compact) {
                    $q->whereRaw('UPPER(code) = ?', [$compact])
                        ->orWhereRaw('UPPER(value) = ?', [$code]);
                })
                ->first();

            return $row ? (int) $row->id : null;
        }
    }

    /** Every segment, by name. */
    public function segments(): Collection
    {
        return Segment::query()->orderBy('name')->get();
    }

    /** The sub-segments, of one segment when given, by name. */
    public function subSegments(?string $segmentCode = null): Collection
    {
        return SubSegment::query()
            ->when($segmentCode, fn ($q) => $q->where('segment_code', $this->norm($segmentCode)))
            ->orderBy('name')
            ->get();
    }

    /** The models, filtered by segment / sub-segment when given, by name. */
    public function models(?string $segmentCode = null, ?string $subSegmentCode = null): Collection
    {
        return VehicleModel::query()
            ->when($segmentCode, fn ($q) => $q->where('segment_code', $this->norm($segmentCode)))
            ->when($subSegmentCode, fn ($q) => $q->where('sub_segment_code', $this->norm($subSegmentCode)))
            ->orderBy('name')
            ->get();
    }

    /** The variants under a segment, sub-segment or model, with a status filter, by model and code. */
    public function variantsOf(
        ?string $segmentCode = null,
        ?string $subSegmentCode = null,
        ?string $modelCode = null,
        string $status = self::STATUS_ACTIVE
    ): Collection {
        $q = Variant::query()
            ->when($segmentCode, fn ($q) => $q->where('segment_code', $this->norm($segmentCode)))
            ->when($subSegmentCode, fn ($q) => $q->where('sub_segment_code', $this->norm($subSegmentCode)))
            ->when($modelCode, fn ($q) => $q->where('model_code', $this->norm($modelCode)));

        $status = $this->norm($status);
        if ($status === self::STATUS_ACTIVE) {
            $q->where('is_active', true);
        } elseif ($status === self::STATUS_INACTIVE) {
            $q->where('is_active', false);
        }

        return $q->orderBy('model_code')->orderBy('code')->get();
    }

    /** The variants under a level (SEGMENT, SUBSEGMENT or MODEL) and code; empty for other levels. */
    public function descendantsOf(string $level, string $code, string $status = self::STATUS_ACTIVE): Collection
    {
        $code = $this->norm($code);

        return match ($this->norm($level)) {
            'SEGMENT' => $this->variantsOf($code, null, null, $status),
            'SUBSEGMENT', 'SUB_SEGMENT' => $this->variantsOf(null, $code, null, $status),
            'MODEL' => $this->variantsOf(null, null, $code, $status),
            default => collect(),
        };
    }

    /**
     * Dropdown options (DEC-060, replaced CommonHelper/XpricingHelper). Eloquent rows, so callers
     * may read `$row->code` or `$row['code']` as before.
     */
    public function segmentOptions(): Collection
    {
        return Segment::query()->select('code', 'name')->where('is_active', true)->orderBy('name')->get();
    }

    /** Models of a segment (all segments when null); `$activeOnly = false` includes inactive ones. */
    public function modelOptions(?string $segmentCode = null, bool $activeOnly = true): Collection
    {
        return VehicleModel::query()
            ->select('id', 'code', 'name')
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->when($segmentCode !== null, fn ($q) => $q->where('segment_code', $this->norm($segmentCode)))
            ->orderBy('name')
            ->get();
    }

    /** Active models of exactly this segment; none when no segment is chosen yet (dependent dropdowns). */
    public function modelOptionsFor(?string $segmentCode): Collection
    {
        return trim((string) $segmentCode) === '' ? collect() : $this->modelOptions($segmentCode);
    }

    /** Variant rows of a model: `id, code, name` (custom name), `seating_capacity`. */
    public function variantOptions(?string $modelCode): Collection
    {
        return Variant::query()
            ->select('id', 'code', 'custom_name as name', 'seating_capacity')
            ->where('is_active', true)
            ->where('model_code', $this->norm($modelCode))
            ->orderBy('custom_name')
            ->get();
    }

    /**
     * One row per OEM variant of a model (variant rows are per colour): `code` = a representative colour row's code
     * (pass it to colorOptions()), `name` = display name, else custom / OEM name. Active rows only.
     *
     * @return Collection<int, array{code: string, name: string}>
     */
    public function variantGroupOptions(?string $modelCode): Collection
    {
        return Variant::query()
            ->select('code', 'display_name', 'custom_name', 'oem_name')
            ->where('is_active', true)
            ->where('model_code', $this->norm($modelCode))
            ->orderBy('code')
            ->get()
            ->unique(fn ($v) => (string) ($v->oem_name ?: $v->code))
            ->map(fn ($v) => ['code' => (string) $v->code, 'name' => (string) ($v->display_name ?: ($v->custom_name ?: $v->oem_name))])
            ->sortBy('name')
            ->values();
    }

    /**
     * Colours available for a variant: its sibling colour rows (one variant row per colour,
     * DEC-048) as `code` (= colour code), `name` (= colour), `variant_code`. Replaces the retired
     * colour table, which new imports no longer fill.
     */
    public function colorOptions(?string $variantCode): Collection
    {
        $variant = Variant::query()->where('code', $this->norm($variantCode))->first(['model_code', 'oem_name']);
        if (! $variant) {
            return collect();
        }

        return Variant::query()
            ->select('color_code as code', 'color as name', 'code as variant_code')
            ->where('is_active', true)
            ->where('model_code', $variant->model_code)
            ->where('oem_name', $variant->oem_name)
            ->whereNotNull('color_code')
            ->orderBy('color')
            ->get()
            ->unique('code')
            ->values();
    }

    /** The colours of a variant (the variants sharing its OEM name). */
    public function colorsOfVariant(string $variantOemCode): Collection
    {
        $v = Variant::query()->where('code', $this->norm($variantOemCode))->first();
        if (! $v) {
            return collect();
        }

        return Variant::query()
            ->where('model_code', $v->model_code)
            ->where('oem_name', $v->oem_name)
            ->get(['code', 'color', 'color_code']);
    }

    /** The colours offered on a model. */
    public function colorsOfModel(string $oemModel): Collection
    {
        return Variant::query()
            ->where('model_code', $this->norm($oemModel))
            ->get(['code', 'color', 'color_code', 'oem_name']);
    }

    /** The colours offered in a segment (and sub-segment when given). */
    public function colorsOfSegment(string $segmentCode, ?string $subSegmentCode = null): Collection
    {
        return Variant::query()
            ->where('segment_code', $this->norm($segmentCode))
            ->when($subSegmentCode, fn ($q) => $q->where('sub_segment_code', $this->norm($subSegmentCode)))
            ->get(['code', 'model_code', 'color', 'color_code']);
    }

    /**
     * Vehicles (variant rows) per status across the whole master; rows without a status are counted under INCOMPLETE.
     *
     * @return array{ACTIVE: int, INACTIVE: int, INCOMPLETE: int, DISCONTINUED: int}
     */
    public function statusCounts(): array
    {
        $ids = [];
        foreach ([self::STATUS_ACTIVE, self::STATUS_INACTIVE, self::STATUS_INCOMPLETE, self::STATUS_DISCONTINUED] as $status) {
            $ids[$status] = $this->kkvId('VEHICLE_STATUS', $status);
        }
        $byId = Variant::query()->selectRaw('status_id, count(*) as c')->groupBy('status_id')->pluck('c', 'status_id');
        $counts = array_map(fn (?int $id) => $id ? (int) ($byId[$id] ?? 0) : 0, $ids);
        $counts[self::STATUS_INCOMPLETE] += (int) $byId->except(array_filter($ids))->sum();

        return $counts;
    }

    /** The variant with that OEM code (case-insensitive), or null. */
    public function findByOemCode(string $oemCode): ?Variant
    {
        return Variant::query()->where('code', $this->norm($oemCode))->first();
    }

    /**
     * Copy the specification fields (permit, fuel, seating, GST…) of one variant onto another; null when either is missing.
     */
    public function copySpecifications(string $fromOemCode, string $toOemCode, ?int $userId = null): ?Variant
    {
        $from = $this->findByOemCode($fromOemCode);
        $to = $this->findByOemCode($toOemCode);
        if (! $from || ! $to) {
            return null;
        }

        $specs = $from->only([
            'permit_id', 'taxi_price', 'fuel_type_id', 'seating_capacity', 'wheels',
            'gvw', 'cc_capacity', 'motor', 'transmission', 'drivetrain',
            'body_type_id', 'body_make_id', 'gst_percent', 'shield_pack',
        ]);

        return app(VariantService::class)->update($to, $specs);
    }
}
