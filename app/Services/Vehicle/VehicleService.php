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
use App\Models\Vehicle\Color;
use App\Models\Vehicle\Pricing\Pricing;
use App\Models\Vehicle\Segment;
use App\Models\Vehicle\SubSegment;
use App\Models\Vehicle\Variant;
use App\Models\Vehicle\VehicleModel;
use App\Services\KeywordValueService;
use App\Services\Utils\KeyvalueService;
use App\Services\Utils\SynonymService;
use App\Services\Vehicle\Pricing\Import\PriceListDetectService;
use App\Services\Vehicle\Pricing\Prices\PriceGroups;
use App\Support\Entity\EntityService;
use App\Support\Vehicle\ColourOption;
use App\Support\Vehicle\VariantOption;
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

    /** DEC-278: created from a price list and never completed (not on sale). */
    public const STATUS_FRESH = 'FRESH';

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
        // DEC-153: a known spelling ("3-X0", "JEETO CNG", "CAMPER" …) resolves to its model code first
        $name = $this->norm((string) app(SynonymService::class)->resolve('Model', $name));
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
        ?int $userId = null,
        ?string $variantName = null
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

        // DEC-355: the WABA edition has no price-list import (its stubs come from test fixtures) — no TZU sheet there
        $tzu = class_exists(PriceListDetectService::class) && PriceListDetectService::sheetCode($sheetTitle) === 'PRICE_LIST_LMM_TZU';
        // Written through VariantService (DEC-050): same field rules as the screen and the vehicle import.
        $variant = app(VariantService::class)->create([
            'segment_code' => $model->segment_code,
            'sub_segment_code' => $model->sub_segment_code,
            'model_code' => $model->code,
            'code' => $oemCode,
            // DEC-235 #2 / DEC-236: an LMM TZU code carries no colour suffix — its stem is the full code
            'stem_code' => $tzu ? $oemCode : PriceGroups::stem($oemCode),
            'oem_name' => $oemVariant !== '' ? $oemVariant : $oemModel,
            // DEC-073: a FRESH stub carries only what the price list knows (code, OEM names, colour code); taxi flag,
            // wheels … are left for the Vehicle Info round-trip so the stub is INCOMPLETE. DEC-242 (owner 06-11): the
            // custom variant and display name start as the OEM variant name (the display name made unique with the
            // colour code), the colour name as the colour code
            'color_code' => $color,
            'color' => $color,
            // DEC-236 / owner 06-11: the colours as CODE:Name pairs (the name = the code until Vehicle Info names it);
            // LMM TZU codes carry no colour
            'colours' => $tzu ? null : PriceGroups::format([$color => $color]),
            // DEC-243: a price point's colours may carry the colour in the OEM text — `$variantName` is their common name
            'custom_name' => $this->norm((string) $variantName) !== '' ? (string) $variantName : ($oemVariant !== '' ? $oemVariant : $oemModel),
            'display_name' => $this->uniqueDisplayName($this->norm((string) $variantName) !== '' ? (string) $variantName : ($oemVariant !== '' ? $oemVariant : $oemModel), $color, $oemCode),
            'is_csd' => false,
            // DEC-278: a new vehicle is FRESH (never completed), not on sale; INCOMPLETE when the key value is missing
            'status_id' => $this->kkvId('VEHICLE_STATUS', self::STATUS_FRESH) ?? $this->kkvId('VEHICLE_STATUS', self::STATUS_INCOMPLETE),
        ]);

        Log::info('[VehicleService] stub created', [
            'oem_code' => $oemCode,
            'oem_model' => $oemModel,
            'segment' => $segmentCode,
        ]);

        return ['variant' => $variant, 'created' => true, 'model' => $model];
    }

    /**
     * DEC-243 (owner 06-11): the variant name of several colours whose OEM texts carry the colour ("E-ALFA+ HT OB BLK" /
     * "E-ALFA+ HT WARM RED" → "E-ALFA+ HT"; "1.5XXL SD V2 - LNT - MT GREY" / "1.5XXL SD V2 - LNT" → "1.5XXL SD V2 - LNT"):
     * the words they all start with, trailing dashes dropped. When that keeps less than half of the shortest text the
     * texts name different things ("EL FC - …" / "EL FC DT - …") and the first one (the lowest code's) is used.
     *
     * @param  list<string>  $names  the OEM variant texts, the lowest code's first
     */
    public static function commonVariantName(array $names): string
    {
        $names = array_values(array_filter(array_map(fn ($n) => trim(preg_replace('/\s+/', ' ', (string) $n) ?? ''), $names), fn (string $n) => $n !== ''));
        if ($names === []) {
            return '';
        }
        if (count(array_unique(array_map('strtoupper', $names))) === 1) {
            return $names[0];
        }
        $tokens = array_map(fn (string $n) => explode(' ', $n), $names);
        $common = [];
        foreach ($tokens[0] as $i => $word) {
            foreach ($tokens as $t) {
                if (strtoupper($t[$i] ?? '') !== strtoupper($word)) {
                    break 2;
                }
            }
            $common[] = $word;
        }
        while ($common !== [] && in_array(end($common), ['-', '–', '/', ','], true)) {
            array_pop($common);
        }
        $shortest = min(array_map('count', $tokens));

        return count($common) * 2 >= $shortest ? implode(' ', $common) : $names[0];
    }

    /**
     * DEC-242 (owner 06-11): a Display Name no other vehicle uses — the OEM variant name, else the name with the colour
     * code appended ("… - GY"), then a counter ("… - GY 2"), at last the full code. Compared as the variant service stores it (title case).
     *
     * @param  array<string, true>  $alsoTaken  stored names (lower case) given out earlier in the same run, not yet written
     */
    public function uniqueDisplayName(string $name, ?string $colourCode, string $code, ?int $exceptId = null, array $alsoTaken = []): string
    {
        $variants = app(VariantService::class);
        $stored = fn (string $n) => (string) ($variants->normalise(['display_name' => $n])['display_name'] ?? $n);
        $taken = fn (string $n) => isset($alsoTaken[strtolower($stored($n))])
            || Variant::query()->where('display_name', $stored($n))->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))->exists();
        $cc = strtoupper(trim((string) $colourCode));
        // the name, then "name - CC", then a counter ("name - CC 2" …: the same name and colour under another OEM code)
        $base = $cc !== '' && $cc !== 'NA' ? $name.' - '.$cc : $name;
        $candidates = array_values(array_unique([$name, $base, ...array_map(fn (int $n) => $base.' '.$n, range(2, 30)), $name.' - '.strtoupper($code)]));
        foreach ($candidates as $candidate) {
            if (! $taken($candidate)) {
                return $candidate;
            }
        }

        return $name.' - '.strtoupper($code).' '.substr(md5((string) microtime(true)), 0, 4);
    }

    /**
     * DEC-242: fill the missing Custom Variant (= OEM variant), Display Name (= OEM variant, unique with the colour code),
     * Colour Name (= colour code) and the CODE:Name pairs of every vehicle — Active, Inactive, Incomplete alike (owner
     * 06-11) — only blank fields, through VariantService; then the Display Names several vehicles share are made unique
     * (the lowest code keeps the name, the others get the colour code). Without `$apply` nothing is written (the plan).
     *
     * @return array{vehicles: int, custom_variant: int, display_name: int, colour_name: int, colours: int, renamed: int, rows: list<array{code: string, custom_variant: ?string, display_name: ?string, colour_name: ?string}>}
     */
    public function fillDefaultNames(bool $apply = false): array
    {
        $out = ['vehicles' => 0, 'custom_variant' => 0, 'display_name' => 0, 'colour_name' => 0, 'colours' => 0, 'renamed' => 0, 'rows' => []];
        $blank = fn ($v) => trim((string) $v) === '';
        $planned = [];   // display names given in this run (the plan writes nothing, so they must count as taken)
        Variant::query()
            ->where(fn ($q) => $q->whereNull('custom_name')->orWhere('custom_name', '')->orWhereNull('display_name')->orWhere('display_name', '')->orWhereNull('color')->orWhere('color', '')->orWhereNull('colours')->orWhere('colours', ''))
            ->orderBy('id')->chunkById(200, function ($variants) use ($apply, $blank, &$out, &$planned) {
                foreach ($variants as $v) {
                    $name = trim((string) $v->oem_name);
                    $changes = [];
                    if ($blank($v->custom_name) && $name !== '') {
                        $changes['custom_name'] = $name;
                    }
                    if ($blank($v->display_name) && $name !== '') {
                        $display = $this->uniqueDisplayName($name, $v->color_code, (string) $v->code, $v->id, $planned);
                        // the stored form: what the next vehicles compare with (the plan writes nothing)
                        $display = (string) (app(VariantService::class)->normalise(['display_name' => $display])['display_name'] ?? $display);
                        $planned[strtolower($display)] = true;
                        $changes['display_name'] = $display;
                    }
                    if ($blank($v->color) && ! $blank($v->color_code)) {
                        $changes['color'] = (string) $v->color_code;
                    }
                    // the CODE:Name pairs (owner 06-11) — not for a code without a colour suffix (LMM TZU)
                    $stem = strtoupper((string) ($v->stem_code ?: PriceGroups::stem((string) $v->code)));
                    if ($blank($v->colours) && ! $blank($v->color_code) && $stem !== strtoupper((string) $v->code)) {
                        $changes['colours'] = PriceGroups::format([(string) $v->color_code => (string) ($changes['color'] ?? $v->color)]);
                    }
                    if ($changes === []) {
                        continue;
                    }
                    $out['vehicles']++;
                    $out['custom_variant'] += isset($changes['custom_name']) ? 1 : 0;
                    $out['display_name'] += isset($changes['display_name']) ? 1 : 0;
                    $out['colour_name'] += isset($changes['color']) ? 1 : 0;
                    $out['colours'] += isset($changes['colours']) ? 1 : 0;
                    $out['rows'][] = ['code' => (string) $v->code, 'custom_variant' => $changes['custom_name'] ?? null, 'display_name' => $changes['display_name'] ?? null, 'colour_name' => $changes['color'] ?? null];
                    if ($apply) {
                        app(VariantService::class)->update($v, $changes);   // the actor: the caller's audit context (QueuedAudit)
                    }
                }
            });

        // the Display Names several vehicles already share: the lowest code keeps it, the others get the colour code
        $shared = Variant::query()->whereNotNull('display_name')->where('display_name', '!=', '')
            ->selectRaw('display_name')->groupBy('display_name')->havingRaw('count(*) > 1')->pluck('display_name')->all();
        foreach (array_chunk($shared, 200) as $chunk) {
            foreach (Variant::query()->whereIn('display_name', $chunk)->orderBy('code')->get()->groupBy(fn (Variant $v) => strtolower((string) $v->display_name)) as $rows) {
                foreach ($rows->slice(1) as $v) {
                    $name = $this->uniqueDisplayName((string) $v->display_name, $v->color_code, (string) $v->code, $v->id, $planned);
                    $name = (string) (app(VariantService::class)->normalise(['display_name' => $name])['display_name'] ?? $name);
                    $planned[strtolower($name)] = true;
                    $out['renamed']++;
                    $out['rows'][] = ['code' => (string) $v->code, 'custom_variant' => null, 'display_name' => $name, 'colour_name' => null];
                    if ($apply) {
                        app(VariantService::class)->update($v, ['display_name' => $name]);
                    }
                }
            }
        }

        return $out;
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
     * DEC-248: `colour_name` may be the `CODE:Name` list of the vehicle's colours (bulk edit / workbook) or one name;
     * `row_code` (the workbook row's own OEM code) says which colour of a merged vehicle a plain name belongs to.
     *
     * @return array{complete:bool,missing:array,active:bool,variant:Variant}
     */
    public function applyVehicleInfo(Variant $variant, array $row, ?int $userId = null, bool $mastersMustExist = false): array
    {
        $segmentCode = $this->norm($row['segment'] ?? $variant->segment_code);
        // DEC-153: sub-segment spellings ("NON XUV") resolve through the synonym service
        $subCode = $this->norm((string) app(SynonymService::class)->resolve('SubSegment', $row['sub_segment'] ?? $variant->sub_segment_code ?: $segmentCode));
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
            'colour_hex' => 'color_hex',   // DEC-205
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
            'accessories_pack' => 'accessories_pack',   // DEC-277
        ] as $sheetField => $column) {
            if (isset($row[$sheetField]) && $row[$sheetField] !== '') {
                $changes[$column] = $row[$sheetField];
            }
        }
        if (isset($changes['color'])) {
            $changes = $this->colourChanges($variant, (string) $changes['color'], $row['row_code'] ?? null) + $changes;
        }
        // DEC-242 (owner 06-11, every status, every entry point): a Display Name is unique — one another vehicle already
        // uses gets the colour code appended (then a counter); the vehicle's own current name is never a clash
        if (isset($changes['display_name'])) {
            $changes['display_name'] = $this->uniqueDisplayName((string) $changes['display_name'], $variant->color_code, (string) $variant->code, $variant->id);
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

        $changes['status_id'] = $this->kkvId('VEHICLE_STATUS', $this->nextStatus($variant, $status, $complete)) ?? $variant->status_id;

        $variant = $variants->update($variant, $changes);

        return [
            'complete' => $complete,
            'missing' => $missing,
            'active' => $variant->isOnSale(),
            'variant' => $variant,
        ];
    }

    /**
     * DEC-278 (owner 19-11): the status a vehicle takes after a Vehicle Info row / bulk edit — the status is the only
     * on-sale flag.
     * - Asked Active: Active when complete; else it stays Fresh (never completed) or becomes Incomplete.
     * - Asked Inactive / Discontinued: as asked (the operator's choice, also for an incomplete vehicle).
     * - Not asked: a complete vehicle keeps Active / Inactive / Discontinued, and a Fresh / Incomplete one becomes
     *   Inactive (complete, put on sale by choosing Active — the rule before DEC-278); an incomplete one stays Fresh when
     *   it never was complete, else becomes Incomplete.
     *
     *   $vehicles->nextStatus($variant, '', true);   // 'INACTIVE' for a Fresh vehicle just completed
     */
    public function nextStatus(Variant $variant, string $asked, bool $complete): string
    {
        $current = $this->statusCode($variant);
        $notComplete = $current === self::STATUS_FRESH ? self::STATUS_FRESH : self::STATUS_INCOMPLETE;
        $asked = $this->norm($asked);

        return match (true) {
            in_array($asked, [self::STATUS_ACTIVE, '1', 'Y', 'YES'], true) => $complete ? self::STATUS_ACTIVE : $notComplete,
            in_array($asked, [self::STATUS_INACTIVE, '0', 'N', 'NO'], true) => self::STATUS_INACTIVE,
            $asked === self::STATUS_DISCONTINUED => self::STATUS_DISCONTINUED,
            ! $complete => $notComplete,
            in_array($current, [self::STATUS_ACTIVE, self::STATUS_INACTIVE, self::STATUS_DISCONTINUED], true) => $current,
            default => self::STATUS_INACTIVE,
        };
    }

    /** DEC-278: a vehicle's VEHICLE_STATUS code ('' when it has none). */
    public function statusCode(Variant $variant): string
    {
        foreach ([self::STATUS_ACTIVE, self::STATUS_INACTIVE, self::STATUS_DISCONTINUED, self::STATUS_INCOMPLETE, self::STATUS_FRESH] as $code) {
            if ($variant->status_id !== null && (int) $variant->status_id === Variant::statusId($code)) {
                return $code;
            }
        }

        return '';
    }

    /** Whether the variant has every field pricing needs. */
    public function isComplete(Variant $variant): bool
    {
        return $this->missingFields($variant) === [];
    }

    /**
     * DEC-248 (owner 07-11): the Colour value of the bulk edit screen / Vehicle Info workbook → `color` + `colours`. A
     * `CODE:Name` list ("XM:XM,XJ:STEALTH BLACK") renames the vehicle's colours — the codes must be exactly the ones it
     * holds (a code is a real OEM colour; adding or dropping one is a merge / price matter, never an edit). A plain name
     * renames the vehicle's own colour. `color` = the name of the vehicle's own colour code.
     *
     * @return array{color: string, colours?: string|null}
     *
     * @throws ValidationException when the codes differ from the vehicle's
     */
    private function colourChanges(Variant $variant, string $value, ?string $rowCode = null): array
    {
        $own = $this->norm($variant->color_code ?: PriceGroups::colourCode((string) $variant->code));
        $held = PriceGroups::parse($variant->colours);
        if (! str_contains($value, ':')) {
            $name = trim($value);
            if ($held === []) {
                return ['color' => $name];
            }
            // a workbook row names its own colour, which may be another colour of this merged variant
            $colour = $rowCode !== null ? PriceGroups::colourCode($this->norm($rowCode)) : $own;
            $held[isset($held[$colour]) ? $colour : $own] = $name;

            return ['color' => $held[$own] ?? $name, 'colours' => PriceGroups::format($held)];
        }
        $pairs = PriceGroups::parse($value);
        $expected = $held !== [] ? array_keys($held) : [$own];
        $codes = array_keys($pairs);
        sort($expected);
        sort($codes);
        if ($codes !== $expected) {
            throw ValidationException::withMessages(['colour_name' => 'Colour codes cannot be added or removed here — only their names. This vehicle\'s codes: '.implode(', ', $expected).'; given: '.implode(', ', $codes).'.']);
        }

        return ['color' => $pairs[$own] ?? (string) reset($pairs), 'colours' => $this->isTzu($variant) ? null : PriceGroups::format($pairs)];
    }

    /** An LMM TZU vehicle (its code carries no colour; it keeps no colour pairs, DEC-235 #2). */
    private function isTzu(Variant $variant): bool
    {
        return $this->norm($variant->color_code) === 'NA' || ($variant->stem_code !== null && strtoupper((string) $variant->stem_code) === strtoupper((string) $variant->code));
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
     * `AUTOMATIC_1` collapse to the code without the numeric suffix — the known ones were merged by DEC-279). Used for the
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

    /**
     * DEC-275: the same one-entry-per-value list as keywordOptions(), keyed by the key-value id — for the variant
     * screens' id columns (permit, fuel, body make / type, status). A stored id that is a collapsed duplicate is kept
     * (with its label) so an existing vehicle never loses its value.
     *
     *   $vehicles->keywordIdOptions('PERMIT', $variant->permit_id);   // [12 => 'Goods', 13 => 'Misc', …]
     *
     * @return array<int, string> key-value id => label
     */
    public function keywordIdOptions(string $keyword, int|string|null $current = null): array
    {
        $out = [];
        foreach ($this->keywordOptions($keyword) as $code => $label) {
            $id = KeywordValueService::getValueId($keyword, (string) $code, false);
            if ($id !== null) {
                $out[(int) $id] = $label;
            }
        }
        if ($current !== null && $current !== '' && ! isset($out[(int) $current])) {
            $label = KeywordValueService::getEnum($keyword, false)[(string) array_search((int) $current, $this->keywordIdMap($keyword), true)] ?? null;
            if ($label !== null) {
                $out[(int) $current] = $label;
            }
        }
        asort($out);

        return $out;
    }

    /** @return array<string, int> key-value code => id, every value of the keyword (duplicates included) */
    private function keywordIdMap(string $keyword): array
    {
        $map = [];
        foreach (array_keys(KeywordValueService::getEnum($keyword, false)) as $code) {
            $id = KeywordValueService::getValueId($keyword, (string) $code, false);
            if ($id !== null) {
                $map[(string) $code] = (int) $id;
            }
        }

        return $map;
    }

    /**
     * DEC-275: a text field's dropdown (Transmission, Drivetrain) — the keyword's codes, plus the stored value when it is
     * not one of them, so an existing vehicle keeps it until it is corrected.
     *
     * @return array<string, string> code => label
     */
    public function keywordTextOptions(string $keyword, ?string $current = null): array
    {
        $out = $this->keywordOptions($keyword);
        $current = trim((string) $current);
        if ($current !== '' && ! isset($out[$this->norm($current)])) {
            $canonical = $this->keywordCode($keyword, $current);
            if ($canonical === null) {
                $out[$current] = $current.' (not in the list)';
            }
        }

        return $out;
    }

    /** Keyword master => synonym entity type (DEC-197): a known spelling ("BEV" → EV, "PASSANGER" → Passenger) is tried too. */
    private const KEYWORD_SYNONYMS = ['FUEL_TYPE' => 'Fuel', 'PERMIT' => 'Permit'];

    /**
     * The canonical keyword code for a code or label (case-insensitive), or null when the master has neither. When the
     * value itself does not match, its synonym (DEC-197) is tried.
     */
    public function keywordCode(string $keyword, string $value): ?string
    {
        $code = $this->keywordCodeOf($keyword, $value);
        $type = self::KEYWORD_SYNONYMS[strtoupper($keyword)] ?? null;
        if ($code === null && $type !== null && ($synonym = app(SynonymService::class)->getSynonym($type, $value)) !== null) {
            $code = $this->keywordCodeOf($keyword, $synonym);
        }

        return $code;
    }

    /** keywordCode() without the synonym step. */
    private function keywordCodeOf(string $keyword, string $value): ?string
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
            $q->active();   // DEC-278: the status
        } elseif ($status === self::STATUS_INACTIVE) {
            $q->inactive();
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

    /**
     * The code-series key of a vehicle code: the code without its 2-character colour (DEC-165). A row's `code` is the
     * OEM code of the variant followed by the colour code.
     *
     *   variantKey('AS22JPEW5T403C00QK') → 'AS22JPEW5T403C00'
     */
    public function variantKey(?string $code): string
    {
        $code = $this->norm($code);

        return strlen($code) > 2 ? substr($code, 0, -2) : $code;
    }

    /**
     * The commercial variant a vehicle belongs to (DEC-165, owner 15-10): the OEM price lists carry several code series
     * for one variant (e.g. Scorpio-N Z2 D MT as AZ1036…, AZ1096…, AZ1116… — same name, same price), so every dropdown
     * groups the active rows of a model by **variant name** — DEC-242 (owner 06-11): the Custom Variant, which many
     * vehicles share (the Display Name is unique per vehicle), else the display / OEM name; case and spacing ignored.
     * The group's key is the code-series key of its newest series (the highest code).
     */
    public function variantName(Variant $variant): string
    {
        return strtoupper(trim((string) preg_replace('/\s+/', ' ', (string) ($variant->custom_name ?: ($variant->display_name ?: $variant->oem_name)))));
    }

    /**
     * The variant group key of a value that is a full vehicle code, a code-series key or a group key (dropdown values,
     * saved records); the code-series key when the vehicle is unknown.
     */
    public function resolveVariantKey(?string $code): string
    {
        $group = $this->groupOf($code, false);

        return $group['key'] ?? $this->variantKey($code);
    }

    /**
     * The vehicle rows (every colour of every code series) of the variant a value belongs to — a full code, a
     * code-series key or a group key.
     *
     * @return Collection<int, Variant>
     */
    public function variantRows(?string $code, bool $activeOnly = true): Collection
    {
        $rows = $this->groupOf($code, ! $activeOnly)['rows'] ?? collect();

        return $activeOnly ? $rows->filter(fn (Variant $v) => $v->isOnSale())->values() : $rows;   // DEC-278
    }

    /**
     * The full vehicle code a record stores (DEC-165): the row of the chosen colour (the newest series that has it), else
     * the given code when it is a real row, else the variant's newest row; an unknown value is returned unchanged. The
     * newest series is the owner's rule (DEC-218 / BUG-278, L-4).
     */
    public function colourVariantCode(?string $variantCode, ?string $colorCode): ?string
    {
        if (trim((string) $variantCode) === '') {
            return $variantCode;
        }
        $rows = $this->variantRows($variantCode, false);
        if ($rows->isEmpty()) {
            return $variantCode;
        }
        $colour = $this->norm($colorCode);
        $pick = fn (Collection $set) => $set->sortByDesc(fn (Variant $v) => ($v->isOnSale() ? '1' : '0').$v->code)->first();
        $row = ($colour !== '' ? $pick($rows->filter(fn (Variant $v) => $this->norm($v->color_code) === $colour)) : null)
            ?? $rows->first(fn (Variant $v) => $v->code === $this->norm($variantCode))
            ?? $pick($rows);

        return (string) $row->code;
    }

    /**
     * The variants of a model, one entry per commercial variant (DEC-165): `VariantOption` rows `code` (group key),
     * `name`, `seating_capacity`, `colours` (distinct colours), `fuel_type_id`, `transmission`, `drivetrain`. Active rows
     * only.
     *
     * @return Collection<int, VariantOption>
     */
    public function variantOptions(?string $modelCode): Collection
    {
        return collect($this->groups($this->norm($modelCode)))
            ->map(function (array $g) {
                $first = $g['rows']->first();

                return new VariantOption(
                    code: $g['key'],
                    name: (string) ($first->custom_name ?: ($first->display_name ?: $first->oem_name)),   // DEC-242: the shared name
                    seating_capacity: $first->seating_capacity,
                    colours: $g['rows']->pluck('color_code')->filter()->unique()->count(),
                    fuel_type_id: $first->fuel_type_id,
                    transmission: $first->transmission,
                    drivetrain: $first->drivetrain,
                );
            })
            ->sortBy('name')
            ->values();
    }

    /**
     * One row per commercial variant of a model for the quotation picker: `code` = the group key (pass it to
     * colorOptions()), `name`.
     *
     * @return Collection<int, array{code: string, name: string}>
     */
    public function variantGroupOptions(?string $modelCode): Collection
    {
        return $this->variantOptions($modelCode)->map(fn (VariantOption $v) => ['code' => $v->code, 'name' => $v->name])->values();
    }

    /**
     * The active colours of a variant (DEC-186, owner 19-10) — the variant being model + variant name (DEC-165), given any
     * of its codes: colour code => colour name, sorted by name. The price list shows them comma-separated on one row.
     *
     *   app(VehicleService::class)->variantColours('AZ1116YGTTA4EA01BZ');   // ['BZ' => 'Blazing Bronze', 'DS' => 'Deep Forest', …]
     *
     * @return array<string, string>
     */
    public function variantColours(?string $variantCode): array
    {
        return $this->colorOptions($variantCode)->mapWithKeys(fn (ColourOption $c) => [strtoupper($c->code) => $c->name])->all();
    }

    /**
     * Every variant of a model with its active colours, for lists of many vehicles (DEC-186): one memoised query per model
     * instead of one per vehicle; `hexes` holds each colour's stored hex (DEC-205). `codes` maps each OEM code of the model (inactive ones too) to its variant's key.
     *
     * @return array{variants: array<string, array{key: string, name: string, colours: array<string, string>, hexes: array<string, string|null>}>, codes: array<string, string>}
     */
    public function variantColoursOfModel(?string $modelCode): array
    {
        $variants = $codes = [];
        foreach ($this->groups($this->norm($modelCode), true) as $group) {
            $rows = $group['rows']->filter(fn (Variant $v) => $v->isOnSale())
                ->filter(fn (Variant $v) => trim((string) $v->color_code) !== '')
                ->sortByDesc('code')
                ->unique(fn (Variant $v) => $this->norm($v->color_code));
            $colours = $rows->mapWithKeys(fn (Variant $v) => [$this->norm($v->color_code) => (string) ($v->color ?: $v->color_code)])->sort()->all();
            // DEC-205: the stored hex per colour (null = guessed from the name by ColourHexService where it is shown)
            $hexes = $rows->mapWithKeys(fn (Variant $v) => [$this->norm($v->color_code) => ColourHexService::normalise($v->color_hex)])->all();
            $variants[$group['key']] = ['key' => $group['key'], 'name' => $group['name'], 'colours' => $colours, 'hexes' => $hexes];
            foreach ($group['rows'] as $row) {
                $codes[$this->norm($row->code)] = $group['key'];
            }
        }

        return ['variants' => $variants, 'codes' => $codes];
    }

    /**
     * The colours of a variant — given a full code, a code-series key or a group key (DEC-165): one row per colour across
     * its code series as `code` (colour code), `name` (colour), `variant_code` (the full code a record stores for it —
     * the newest series that has the colour).
     *
     * @return Collection<int, ColourOption>
     */
    public function colorOptions(?string $variantCode): Collection
    {
        return $this->variantRows($variantCode)
            ->filter(fn (Variant $v) => trim((string) $v->color_code) !== '')
            ->sortByDesc('code')
            ->unique(fn (Variant $v) => $this->norm($v->color_code))
            ->map(fn (Variant $v) => new ColourOption((string) $v->color_code, (string) ($v->color ?: $v->color_code), (string) $v->code))
            ->sortBy('name')
            ->values();
    }

    /**
     * DEC-171 (owner 16-10): the body type of a variant from the vehicle master — the `BODY_TYPE` keyword code (e.g.
     * `COMPLETE`, `CHASSIS`, `CBC`) of the first row of its group that has one; null when the variant or its body type is
     * unknown. The booking takes it from here instead of a manual pick.
     *
     * Example: `app(VehicleService::class)->bodyTypeCode('SP4M11ZXP')` → `'COMPLETE'`.
     */
    public function bodyTypeCode(?string $variantCode): ?string
    {
        if (blank($variantCode)) {
            return null;
        }

        $row = $this->variantRows($variantCode, false)->first(fn (Variant $v) => ! empty($v->body_type_id));

        return $row ? (Keyvalue::query()->find($row->body_type_id)?->code ?: null) : null;
    }

    /**
     * Owner rule (15-10): vehicles of the same variant code with a different OEM price (special colours such as Dual Tone
     * or Black Edition) must be separate variants — **a different variant name** — because dropdowns list one entry per
     * name. This lists the names that break it: active rows of one model with the same name but more than one current
     * ex-showroom price (CSD list excluded).
     *
     * @return list<array{model: string, name: string, prices: list<string>, codes: list<string>}>
     */
    public function namePriceConflicts(): array
    {
        $prices = Pricing::query()->where('is_active', true)->where('price_list', '!=', 'CSD')->pluck('ex_showroom_price', 'model_code');
        $groups = app(PriceGroups::class);   // DEC-228: a colour's price lives on its price group's row
        $out = [];
        Variant::query()->active()->get(['code', 'model_code', 'display_name', 'custom_name', 'oem_name'])
            ->groupBy(fn (Variant $v) => $v->model_code.'|'.$this->variantName($v))
            ->each(function (Collection $rows) use ($prices, $groups, &$out) {
                $distinct = $rows->map(fn (Variant $v) => $prices[$v->code] ?? $prices[$groups->representative($v->code)] ?? null)->filter()->map(fn ($p) => (string) $p)->unique()->values();
                if ($distinct->count() > 1) {
                    $first = $rows->first();
                    $out[] = ['model' => (string) $first->model_code, 'name' => $this->variantName($first), 'prices' => $distinct->all(), 'codes' => $rows->pluck('code')->all()];
                }
            });

        return $out;
    }

    /** @var array<string, list<array{key: string, name: string, rows: Collection<int, Variant>}>> model (+ inactive flag) => groups, per request */
    private array $groupCache = [];

    /**
     * The commercial variants of a model: rows grouped by variant name; key = the code-series key of the highest code.
     *
     * @return list<array{key: string, name: string, rows: Collection<int, Variant>}>
     */
    private function groups(string $modelCode, bool $withInactive = false): array
    {
        if ($modelCode === '') {
            return [];
        }

        return $this->groupCache[$modelCode.'|'.(int) $withInactive] ??= Variant::query()
            ->where('model_code', $modelCode)
            ->when(! $withInactive, fn ($q) => $q->active())
            ->orderBy('code')
            ->get()
            ->pipe(fn (Collection $rows) => $this->expandColours($rows))   // DEC-236: a merged variant answers per colour
            ->groupBy(fn (Variant $v) => $this->variantName($v))
            ->map(fn (Collection $rows, string $name) => ['key' => $this->variantKey((string) $rows->max('code')), 'name' => $name, 'rows' => $rows->values()])
            ->values()->all();
    }

    /**
     * The group a value belongs to: a full code (a row), a code-series key or a group key; with `$withInactive` the
     * group also holds inactive rows (saving a record that names one).
     *
     * @return array{key: string, name: string, rows: Collection<int, Variant>}|null
     */
    private function groupOf(?string $code, bool $withInactive): ?array
    {
        $code = $this->norm($code);
        if ($code === '') {
            return null;
        }
        $row = Variant::withTrashed()->where('code', $code)->first(['code', 'model_code'])
            ?? Variant::withTrashed()->where('code', 'like', addcslashes($code, '%_\\').'__')->first(['code', 'model_code']);
        if (! $row) {
            return null;
        }
        foreach ($this->groups((string) $row->model_code, true) as $group) {
            if ($group['key'] === $code || $group['rows']->contains(fn (Variant $v) => $v->code === $row->code)) {
                if ($withInactive) {
                    return $group;
                }
                $active = collect($this->groups((string) $row->model_code))->firstWhere('name', $group['name']);

                return $active ?? $group;
            }
        }

        return null;
    }

    /**
     * Name of a colour code, read from the vehicle rows (one row per colour, DEC-048), preferring the given vehicle's
     * model; the retired colour table only as a last resort (DEC-161). Null when nothing knows the code.
     */
    public function colorName(?string $colorCode, ?string $variantCode = null): ?string
    {
        return $this->colorNames([$colorCode], $variantCode)[$this->norm($colorCode)] ?? null;
    }

    /**
     * Names of several colour codes in two queries (lists, DEC-161): see {@see colorName()}.
     *
     * @param  iterable<string|null>  $colorCodes
     * @return array<string, string> colour code => name
     */
    public function colorNames(iterable $colorCodes, ?string $variantCode = null): array
    {
        $codes = collect($colorCodes)->map(fn ($c) => $this->norm($c))->filter()->unique()->values();
        if ($codes->isEmpty()) {
            return [];
        }
        $modelCode = filled($variantCode)
            ? Variant::withTrashed()->where('code', $this->norm($variantCode))->value('model_code')
            : null;

        $names = Variant::withTrashed()
            ->whereIn('color_code', $codes)
            ->whereNotNull('color')
            ->where('color', '<>', '')
            ->when($modelCode, fn ($q) => $q->orderByRaw('model_code = ? desc', [$modelCode]))
            ->orderByRaw('status_id = ? desc', [Variant::statusId(self::STATUS_ACTIVE) ?? 0])   // DEC-278: on-sale rows first
            ->orderBy('id')
            ->get(['color_code', 'color'])
            ->unique('color_code')
            ->mapWithKeys(fn ($v) => [strtoupper((string) $v->color_code) => (string) $v->color])
            ->all();

        $missing = $codes->diff(array_keys($names));
        if ($missing->isNotEmpty()) {
            $names += Color::withTrashed()->whereIn('code', $missing)->pluck('name', 'code')
                ->mapWithKeys(fn ($name, $code) => [strtoupper((string) $code) => (string) $name])
                ->all();
        }

        return $names;
    }

    /** The colours of a variant (the variants sharing its OEM name). */
    public function colorsOfVariant(string $variantOemCode): Collection
    {
        $v = Variant::query()->where('code', $this->norm($variantOemCode))->first();
        if (! $v) {
            return collect();
        }

        return $this->expandColours(Variant::query()
            ->where('model_code', $v->model_code)
            ->where('oem_name', $v->oem_name)
            ->get(['code', 'stem_code', 'colours', 'color', 'color_code']));
    }

    /** The colours offered on a model. */
    public function colorsOfModel(string $oemModel): Collection
    {
        return $this->expandColours(Variant::query()
            ->where('model_code', $this->norm($oemModel))
            ->get(['code', 'stem_code', 'colours', 'color', 'color_code', 'oem_name']));
    }

    /** The colours offered in a segment (and sub-segment when given). */
    public function colorsOfSegment(string $segmentCode, ?string $subSegmentCode = null): Collection
    {
        return Variant::query()
            ->where('segment_code', $this->norm($segmentCode))
            ->when($subSegmentCode, fn ($q) => $q->where('sub_segment_code', $this->norm($subSegmentCode)))
            ->get(['code', 'stem_code', 'colours', 'model_code', 'color', 'color_code'])
            ->pipe(fn (Collection $rows) => $this->expandColours($rows));
    }

    /**
     * DEC-236: a variant that holds several colours (`colours`) answers as one read-only view per colour — the stored
     * full code (stem + colour code), the colour code and its name — so every list, dropdown and stored-code look-up
     * behaves as with one row per colour. Variants without `colours` pass through unchanged. The views are never saved.
     *
     * @param  Collection<int, Variant>  $rows
     * @return Collection<int, Variant>
     */
    private function expandColours(Collection $rows): Collection
    {
        return $rows->flatMap(function (Variant $v) {
            $colours = PriceGroups::parse($v->colours);
            if ($colours === []) {
                return [$v];
            }
            $stem = (string) ($v->stem_code ?: PriceGroups::stem((string) $v->code));

            return collect($colours)->map(function (string $name, string $cc) use ($v, $stem) {
                $view = clone $v;
                $view->isColourView = true;
                $view->setAttribute('code', $stem.$cc);
                $view->setAttribute('color_code', $cc);
                $view->setAttribute('color', $name === $cc ? null : $name);

                return $view;
            })->values()->all();
        })->values();
    }

    /**
     * Vehicles (variant rows) per status across the whole master; FRESH vehicles and rows without a status are counted
     * under INCOMPLETE (= not complete, DEC-278).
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

    /**
     * DEC-236: codes of the vehicles that are not complete — INCOMPLETE and FRESH (DEC-278) and rows without a known
     * status, as in statusCounts().
     *
     * @return list<string>
     */
    public function incompleteCodes(): array
    {
        $known = array_values(array_filter(array_map(fn (string $s) => $this->kkvId('VEHICLE_STATUS', $s),
            [self::STATUS_ACTIVE, self::STATUS_INACTIVE, self::STATUS_DISCONTINUED])));

        return Variant::query()->where(fn ($q) => $q->whereNull('status_id')->orWhereNotIn('status_id', $known))
            ->orderBy('code')->pluck('code')->map(fn ($c) => (string) $c)->all();
    }

    /**
     * DEC-236: the ACTIVE variants of these model stems (`stem_code`), by code.
     *
     * @param  list<string>  $stems
     * @return Collection<int, Variant>
     */
    public function activeOfStems(array $stems): Collection
    {
        $out = collect();
        foreach (array_chunk(array_values(array_unique(array_map(fn ($s) => $this->norm($s), $stems))), 500) as $chunk) {
            $out = $out->concat(Variant::query()->active()->whereIn('stem_code', $chunk)->orderBy('code')->get());
        }

        return $out->values();
    }

    /**
     * DEC-235 #10 / #11: take a vehicle off sale (status INACTIVE) through the Vehicle Info write path. Only an ACTIVE or
     * INCOMPLETE vehicle; false otherwise. (When stock is managed, a vehicle in stock will not be made Inactive — not built.)
     */
    public function markInactive(Variant $variant, ?int $userId = null): bool
    {
        $inactive = $this->kkvId('VEHICLE_STATUS', self::STATUS_INACTIVE);
        $discontinued = $this->kkvId('VEHICLE_STATUS', self::STATUS_DISCONTINUED);
        if (in_array($variant->status_id, array_filter([$inactive, $discontinued]), true)) {
            return false;
        }
        $this->applyVehicleInfo($variant, ['status' => self::STATUS_INACTIVE], $userId);

        return true;
    }

    /** The variant with that OEM code (case-insensitive), or null. */
    public function findByOemCode(string $oemCode): ?Variant
    {
        return Variant::query()->where('code', $this->norm($oemCode))->first();
    }

    /**
     * The variant (one price point, DEC-236) of any OEM code a record stores: the row itself, else the variant whose
     * `stem_code` + `colours` hold the code's colour, else the variant a merged colour row was merged into; null when
     * the code is unknown. Sales records keep the full colour code — this is how they find their vehicle.
     */
    public function resolve(?string $code): ?Variant
    {
        $code = $this->norm($code);
        if ($code === '') {
            return null;
        }
        $row = Variant::query()->where('code', $code)->first();
        if ($row !== null && $this->holdsOwnColour($row)) {
            return $row;
        }
        $colour = PriceGroups::colourCode($code);
        $byColour = Variant::query()->where('stem_code', PriceGroups::stem($code))->whereNotNull('colours')->get()
            ->first(fn (Variant $v) => isset(PriceGroups::parse($v->colours)[$colour]));
        if ($byColour !== null) {
            return $byColour;
        }
        // a merged row by its code, else (DEC-249) a code series merged into its twin: any colour of that series' stem
        $mergedInto = Variant::onlyTrashed()->where('code', $code)->value('merged_into');
        if ($mergedInto) {
            return Variant::query()->where('code', $mergedInto)->first();
        }
        // only a twin of another series: a colour merged within its own series is answered by `colours` above
        $stem = PriceGroups::stem($code);
        $twinOf = Variant::onlyTrashed()->where('stem_code', $stem)->whereNotNull('merged_into')->value('merged_into');
        $twin = $twinOf ? Variant::query()->where('code', $twinOf)->first() : null;

        return $twin !== null && strtoupper((string) $twin->stem_code) !== $stem ? $twin : null;
    }

    /**
     * Whether a variant row answers for its own code: always without `colours`; with them, only while its own colour is
     * one of them (DEC-236 — a colour can move away from the variant named after it).
     */
    private function holdsOwnColour(Variant $v): bool
    {
        $colours = PriceGroups::parse($v->colours);

        return $colours === [] || isset($colours[PriceGroups::colourCode((string) $v->code)]) || $v->stem_code === strtoupper((string) $v->code);
    }

    /**
     * DEC-272: the vehicle stored under exactly each code, then {@see resolveMany()} for the codes with none. resolveMany()
     * leaves out a vehicle whose colours lack its own colour; for a list of codes the system itself just handed out
     * (the Pricing Run's new vehicles shown in the editor) the stored row is the answer — on production such vehicles
     * were created and listed as Inactive but never showed in the filtered editor (owner 17-11).
     *
     * @param  iterable<string|null>  $codes
     * @return array<string, Variant>
     */
    public function resolveManyExactFirst(iterable $codes): array
    {
        $codes = collect($codes)->map(fn ($c) => $this->norm($c))->filter()->unique()->values();
        $exact = Variant::query()->whereIn('code', $codes)->get()->keyBy(fn (Variant $v) => strtoupper((string) $v->code))->all();
        $rest = $codes->reject(fn (string $c) => isset($exact[$c]))->values();

        return $exact + ($rest->isEmpty() ? [] : $this->resolveMany($rest));
    }

    /**
     * {@see resolve()} for many codes in three queries (lists): stored code => its variant; unknown codes are left out.
     *
     * @param  iterable<string|null>  $codes
     * @return array<string, Variant>
     */
    public function resolveMany(iterable $codes): array
    {
        $codes = collect($codes)->map(fn ($c) => $this->norm($c))->filter()->unique()->values();
        if ($codes->isEmpty()) {
            return [];
        }
        $out = Variant::query()->whereIn('code', $codes)->get()->filter(fn (Variant $v) => $this->holdsOwnColour($v))
            ->keyBy(fn (Variant $v) => strtoupper((string) $v->code))->all();
        $missing = $codes->reject(fn (string $c) => isset($out[$c]));
        if ($missing->isNotEmpty()) {
            $byStem = Variant::query()->whereIn('stem_code', $missing->map(fn (string $c) => PriceGroups::stem($c))->unique())
                ->whereNotNull('colours')->get()->groupBy(fn (Variant $v) => (string) $v->stem_code);
            foreach ($missing as $c) {
                $hit = ($byStem[PriceGroups::stem($c)] ?? collect())->first(fn (Variant $v) => isset(PriceGroups::parse($v->colours)[PriceGroups::colourCode($c)]));
                if ($hit !== null) {
                    $out[$c] = $hit;
                }
            }
        }
        $missing = $codes->reject(fn (string $c) => isset($out[$c]));
        if ($missing->isNotEmpty()) {
            $merged = Variant::onlyTrashed()->whereIn('code', $missing)->whereNotNull('merged_into')->pluck('merged_into', 'code');
            // DEC-249: a code series merged into its twin answers for every colour of its stem
            $series = Variant::onlyTrashed()->whereIn('stem_code', $missing->map(fn (string $c) => PriceGroups::stem($c))->unique())->whereNotNull('merged_into')
                ->pluck('merged_into', 'stem_code')->mapWithKeys(fn ($into, $stem) => [strtoupper((string) $stem) => $into]);
            $seriesStems = Variant::query()->whereIn('code', $series->values()->unique())->pluck('stem_code', 'code')
                ->mapWithKeys(fn ($st, $cd) => [strtoupper((string) $cd) => strtoupper((string) $st)]);
            foreach ($missing as $c) {
                $stem = PriceGroups::stem($c);
                // only a twin of another series (a colour merged within its own series is answered by `colours`)
                if (! isset($merged[$c]) && isset($series[$stem]) && ($seriesStems[strtoupper((string) $series[$stem])] ?? $stem) !== $stem) {
                    $merged[$c] = $series[$stem];
                }
            }
            $targets = Variant::query()->whereIn('code', $merged->values()->unique())->get()->keyBy(fn (Variant $v) => strtoupper((string) $v->code));
            foreach ($merged as $c => $into) {
                if (isset($targets[strtoupper((string) $into)])) {
                    $out[strtoupper((string) $c)] = $targets[strtoupper((string) $into)];
                }
            }
        }

        return $out;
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
