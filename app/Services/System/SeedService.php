<?php

declare(strict_types=1);

namespace App\Services\System;

use App\Models\User;
use App\Models\Vehicle\Pricing\CalcResult;
use App\Models\Vehicle\Pricing\Pricing;
use App\Models\Vehicle\Segment;
use App\Models\Vehicle\SubSegment;
use App\Models\Vehicle\Variant;
use App\Services\KeywordValueService;
use App\Services\Org\BranchService;
use App\Services\Org\DepartmentService;
use App\Services\Org\DesignationService;
use App\Services\Org\DivisionService;
use App\Services\Org\LocationService;
use App\Services\Org\UsersWorkbook\UsersWorkbookService;
use App\Services\Org\VerticalService;
use App\Services\Platform\Settings\SettingsService;
use App\Services\Utils\KeyvalueService;
use App\Services\Utils\KeywordMasterService;
use App\Services\Utils\SynonymService;
use App\Services\Vehicle\Pricing\Engine\PricingCalculationService;
use App\Services\Vehicle\Pricing\Engine\PricingRecalcService;
use App\Services\Vehicle\Pricing\Import\AddonDiscountWorkbookService;
use App\Services\Vehicle\Pricing\Import\CodRebateWorkbookService;
use App\Services\Vehicle\Pricing\Import\CsdIndexWorkbookService;
use App\Services\Vehicle\Pricing\Import\InsuranceWorkbookService;
use App\Services\Vehicle\Pricing\Import\PriceListDetectService;
use App\Services\Vehicle\Pricing\Import\PriceListImportService;
use App\Services\Vehicle\Pricing\Import\RtoWorkbookService;
use App\Services\Vehicle\Pricing\Import\VehicleInfoWorkbookService;
use App\Services\Vehicle\Pricing\PricingSyncStamp;
use App\Services\Vehicle\Pricing\Session\PendingChangeService;
use App\Services\Vehicle\SegmentService;
use App\Services\Vehicle\SubSegmentService;
use App\Services\Vehicle\VariantService;
use App\Services\Vehicle\VehicleModelService;
use App\Services\Vehicle\VehicleService;
use App\Support\Entity\EntityService;
use App\Support\PricingMaster\MasterRegistry;
use App\Support\Workbook\HeaderRow;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;
use Throwable;

/**
 * Initial seed from the owner's source data (DEC-193). Each step fills one area through its existing importer or entity
 * services (DEC-050 / DEC-177) — add or update, never a second set of rules — and returns a report; a row a field rule
 * rejects is reported, never forced in.
 *
 *   keywords     database/seeders/data/keywords.json (keyword masters + values; parents linked by code)
 *   settings     database/seeders/data/site-settings.json (+ branding image)
 *   masters      masterdata.xlsx M_* sheets (branch, location, department, division, vertical, designation, segment,
 *                sub-segment, model) — the workbook is the source of truth (IT is a division of ADM there)
 *   users        user-data.xlsx Users sheet (superadmin rows left out); username = Emp Code in lower case, password =
 *                personal contact number, else the Emp Code (the users workbook rule)
 *   vehicles     "Vehicle Info": missing variants created, then the sheet applied
 *   csd          "CSD Index Codes" → each variant's CSD index (DEC-194)
 *   prices       every "Price List …" sheet → live prices at the WEF date (DEC-196)
 *   insurance / rto / addons    the pricing workbook services (WEF date); add-ons from every workbook with a group sheet
 *   cod          "COD Tax Rebate" → the COD rebate settings (DEC-194)
 *   accessories  Accessories.xlsx through the accessory master (replaces the catalogue)
 *   publish      Calculate & Publish of every Active vehicle with a live price (DEC-196)
 *
 * Sources (DEC-196): each step names its sheets; the configured file is read when it has them, otherwise any workbook in
 * the source folder that does — so a reshuffle of the owner's files needs no code change. Names in the sheets go through
 * the synonym service (models, segments, sub-segments, permits …); the synonym table itself is never seeded or reset.
 *
 *   app(SeedService::class)->run(['keywords', 'settings'], null, '2026-10-19', fn ($line) => …);
 *   // ['keywords' => ['ok' => true, 'counts' => [...], 'issues' => [...], 'seconds' => 1.2], …]
 *
 * Workbooks are read from config('seed.source') at run time and never committed (personal data).
 */
final class SeedService
{
    public const STEPS = ['keywords', 'settings', 'masters', 'users', 'vehicles', 'csd', 'prices', 'insurance', 'rto', 'cod', 'addons', 'accessories', 'publish'];

    /**
     * step => [config('seed.files') key of its preferred workbook, the sheets that identify its workbook] (DEC-196); steps
     * not listed read the committed data (keywords, settings) or no file (publish).
     */
    private const SOURCES = [
        'masters' => ['masters', ['M_Branch', 'M_Location', 'M_Designation']],
        'users' => ['users', ['Users']],
        'vehicles' => ['pricing', ['Vehicle Info']],
        'csd' => ['pricing', ['CSD Index Codes']],
        'prices' => ['pricing', ['Price List PV', 'Price List CV', 'Price List BEV', 'Price List LMM', 'Price List LMM TZU', 'Price List CSD']],
        'insurance' => ['pricing', ['Insurance Co.', 'Insu Premium', 'Permit Map']],
        'rto' => ['pricing', ['RTO']],
        'cod' => ['pricing', ['COD Tax Rebate']],
        'addons' => ['pricing', ['Dealer Charges - Segment Wise', 'RSA', 'Shield', 'Exchange', 'Corporate', 'Loyalty']],
        'accessories' => ['accessories', ['Accessories']],
    ];

    /** M_* sheet => [entity service, field => header]; moved here from `dev:load-masters` (one copy). */
    public const MASTER_SHEETS = [
        'M_Branch' => [BranchService::class, ['code' => 'Branch Code*', 'name' => 'Branch Name*', 'city' => 'City', 'state' => 'State', 'is_head_office' => 'Is Head Office', 'is_active' => 'Is Active*']],
        'M_Location' => [LocationService::class, ['code' => 'Location Code*', 'name' => 'Location Name*', 'branch_code' => 'Branch Code*', 'is_sales_location' => 'Is Sales Location', 'is_workshop' => 'Is Workshop', 'is_parts_location' => 'Is Parts Location', 'is_stock_location' => 'Is Stock Location', 'is_office_only' => 'Is Office Only', 'is_mwh' => 'Is MWH', 'is_lmmws' => 'Is LMMWS', 'latitude' => 'Latitude', 'longitude' => 'Longitude', 'is_active' => 'Is Active']],
        'M_Department' => [DepartmentService::class, ['code' => 'Department Code*', 'name' => 'Department Name*', 'is_active' => 'Is Active']],
        'M_Division' => [DivisionService::class, ['dept_code' => 'Department Code*', 'code' => 'Division Code*', 'name' => 'Division Name*', 'is_active' => 'Is Active']],
        'M_Vertical' => [VerticalService::class, ['code' => 'Vertical Code*', 'name' => 'Vertical Name*', 'is_active' => 'Is Active']],
        'M_Designation' => [DesignationService::class, ['code' => 'Designation Code', 'name' => 'Designation Name', 'is_top_mgmt' => 'Is Top Mgmt', 'is_active' => 'Is Active']],
        'M_Segment' => [SegmentService::class, ['code' => 'Segment Code*', 'name' => 'Segment Name*', 'is_active' => 'Is Active']],
        'M_SubSegment' => [SubSegmentService::class, ['segment_code' => 'Segment Code*', 'code' => 'Sub Segment Code*', 'name' => 'Sub Segment Name*', 'is_active' => 'Is Active']],
        'M_Model' => [VehicleModelService::class, ['segment_code' => 'Segment Code', 'sub_segment_code' => 'Sub Segment Code', 'code' => 'Model Code*', 'oem_name' => 'Model OEM Name', 'name' => 'Model Name*', 'is_active' => 'Is Active']],
    ];

    /** Inject the importers and services each step goes through. */
    public function __construct(
        private readonly KeywordMasterService $keywordMasters,
        private readonly KeyvalueService $keyvalues,
        private readonly SettingsService $settingsService,
        private readonly UsersWorkbookService $usersWorkbook,
        private readonly VehicleService $vehicleService,
        private readonly VehicleInfoWorkbookService $vehicleInfo,
        private readonly InsuranceWorkbookService $insuranceWorkbook,
        private readonly RtoWorkbookService $rtoWorkbook,
        private readonly AddonDiscountWorkbookService $addonWorkbook,
    ) {}

    /**
     * The source workbooks of each step (DEC-196): the configured file first when it has one of the step's sheets, then
     * every other workbook of the folder that has one (Excel lock files `~$*` ignored). `files` is empty when none has.
     *
     * @return array<string, array{preferred: string, sheets: list<string>, files: list<string>}>
     */
    public function sources(?string $dir = null): array
    {
        $dir = rtrim($dir ?? (string) config('seed.source'), '\\/');
        $books = [];
        foreach (glob($dir.DIRECTORY_SEPARATOR.'*.{xlsx,xlsm,xls}', GLOB_BRACE) ?: [] as $file) {
            if (str_starts_with(basename($file), '~$')) {
                continue;
            }
            try {
                $reader = IOFactory::createReaderForFile($file);
                $books[$file] = method_exists($reader, 'listWorksheetNames') ? $reader->listWorksheetNames($file) : [];
            } catch (Throwable) {
                $books[$file] = [];   // unreadable: never a source
            }
        }
        $out = [];
        foreach (self::SOURCES as $step => [$key, $sheets]) {
            $preferred = $dir.DIRECTORY_SEPARATOR.config('seed.files.'.$key);
            $matching = array_keys(array_filter($books, fn (array $titles) => array_intersect($sheets, $titles) !== []));
            usort($matching, fn ($a, $b) => [$b === $preferred, basename($a)] <=> [$a === $preferred, basename($b)]);
            $out[$step] = ['preferred' => basename($preferred), 'sheets' => $sheets, 'files' => $matching];
        }

        return $out;
    }

    /**
     * Run the given steps in the standard order; a failed step is reported and the next one still runs.
     *
     * @param  list<string>  $steps  subset of STEPS (empty = all)
     * @param  (callable(string): void)|null  $say  progress lines
     * @return array<string, array{ok: bool, counts: array<string, int>, issues: list<string>, seconds: float}>
     */
    public function run(array $steps = [], ?string $source = null, ?string $wef = null, ?callable $say = null, ?int $actorId = null): array
    {
        @set_time_limit(0);
        $wef ??= now()->toDateString();
        $sources = $this->sources($source);
        $report = [];
        foreach (array_values(array_intersect(self::STEPS, $steps ?: self::STEPS)) as $step) {
            $say && $say("{$step}…");
            $started = microtime(true);
            try {
                $files = $sources[$step]['files'] ?? null;
                if ($files === []) {
                    throw new RuntimeException('source file not found: '.$sources[$step]['preferred'].' (no workbook in the folder has the sheet "'
                        .implode('" / "', array_slice($sources[$step]['sheets'], 0, 3)).'")');
                }
                $file = $files[0] ?? '';
                $result = match ($step) {
                    'keywords' => $this->keywords(),
                    'settings' => $this->settings($actorId),
                    'masters' => $this->masters((string) $file),
                    'users' => $this->users((string) $file, $actorId),
                    'vehicles' => $this->vehicles((string) $file),
                    'insurance' => $this->pricingStep(fn () => $this->insuranceWorkbook->import((string) $file, $wef)),
                    'csd' => $this->pricingStep(fn () => app(CsdIndexWorkbookService::class)->import((string) $file)),
                    'rto' => $this->pricingStep(fn () => $this->rtoWorkbook->import((string) $file, $wef)),
                    'cod' => $this->pricingStep(fn () => app(CodRebateWorkbookService::class)->import((string) $file, $actorId)),
                    'prices' => $this->prices((string) $file, $wef),
                    'addons' => $this->addons((array) $files, $wef),
                    'accessories' => $this->pricingStep(fn () => MasterRegistry::get('accessories')->import((string) $file, $wef)),
                    'publish' => $this->publish($wef),
                };
                $report[$step] = ['ok' => true] + $result;
            } catch (Throwable $e) {
                $report[$step] = ['ok' => false, 'counts' => [], 'issues' => [$e instanceof ValidationException ? $this->errors($e) : $e->getMessage()]];
            }
            $report[$step]['seconds'] = round(microtime(true) - $started, 1);
        }

        return $report;
    }

    /**
     * Keyword masters and values from the committed file; parents (stored as KEYWORD:CODE) are linked once every value
     * exists, by id, the way the Key Value screen stores them.
     *
     * @return array{counts: array<string, int>, issues: list<string>}
     */
    public function keywords(): array
    {
        $data = $this->json('keywords.json');
        $counts = ['keywords' => 0, 'values' => 0, 'parents' => 0, 'failed' => 0];
        $issues = [];
        foreach ($data['keywords'] as $keyword) {
            $this->attempt($counts, $issues, 'keyword '.$keyword['code'], function () use ($keyword, &$counts) {
                $this->keywordMasters->upsert($keyword, ['code']);
                $counts['keywords']++;
            });
        }
        $ids = [];
        $pending = [];
        foreach ($data['values'] as $value) {
            $parents = $value['parents'] ?? [];
            unset($value['parents']);
            $ref = $value['keyword_code'].':'.$value['code'];
            $this->attempt($counts, $issues, 'value '.$ref, function () use ($value, $parents, $ref, &$ids, &$pending, &$counts) {
                $row = $this->keyvalues->upsert($value + ['level' => 0, 'status' => 1, 'is_active' => 1], ['keyword_code', 'code']);
                $ids[$ref] = (int) $row->getKey();
                $counts['values']++;
                if ($parents !== []) {
                    $pending[] = [$row, $parents];
                }
            });
        }
        foreach ($pending as [$row, $parents]) {
            $linked = array_values(array_filter(array_map(fn (string $p) => $ids[$p] ?? null, $parents)));
            if (count($linked) !== count($parents)) {
                $issues[] = "value {$row->keyword_code}:{$row->code}: parent not found (".implode(', ', array_diff($parents, array_keys($ids))).')';
            }
            $this->attempt($counts, $issues, "parent of {$row->keyword_code}:{$row->code}", function () use ($row, $linked, &$counts) {
                $this->keyvalues->update($row, ['parent_id' => implode(',', $linked)]);
                $counts['parents']++;
            });
        }
        KeywordValueService::clearCache();

        return ['counts' => $counts, 'issues' => $issues];
    }

    /**
     * Site settings from the committed file through SettingsService (typed, audited); image settings get their file.
     *
     * @return array{counts: array<string, int>, issues: list<string>}
     */
    public function settings(?int $actorId = null): array
    {
        $data = $this->json('site-settings.json');
        $counts = ['saved' => 0, 'failed' => 0];
        $issues = [];
        foreach ($data['settings'] as $setting) {
            if (isset($setting['file'])) {
                $from = config('seed.data').DIRECTORY_SEPARATOR.$setting['file'];
                $copy = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('xl-seed-').'-'.basename($from);
                copy($from, $copy);   // the media library moves the upload — keep the committed file
                $result = $this->settingsService->setImage($setting['key'], new UploadedFile($copy, basename($from), mime_content_type($copy) ?: null, null, true), $actorId);
            } else {
                $result = $this->settingsService->set($setting['key'], $setting['value'], null, null, $actorId);
            }
            $result->ok ? $counts['saved']++ : $counts['failed']++;
            if (! $result->ok) {
                $issues[] = "{$setting['key']}: {$result->message}";
            }
        }

        return ['counts' => $counts, 'issues' => $issues];
    }

    /**
     * The org and vehicle-hierarchy masters from the M_* sheets (add or update by code; designations — they are roles —
     * only added, never renamed). The workbook is the source of truth: the old IT-department fix-up (DEC-046) is not applied.
     *
     * @return array{counts: array<string, int>, issues: list<string>, sheets: array<string, array{created: int, updated: int, failed: int, errors: list<string>}>}
     */
    public function masters(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $book = $reader->load($path);
        $sheets = [];
        foreach (self::MASTER_SHEETS as $title => [$serviceClass, $columns]) {
            $sheet = $book->getSheetByName($title);
            if (! $sheet) {
                continue;
            }
            $sheets[$title] = ['created' => 0, 'updated' => 0, 'failed' => 0, 'errors' => []];
            $rows = $sheet->toArray(null, true, false, false);
            // DEC-199: the header may sit below blank rows; columns match without case, spaces or "*"
            $at = HeaderRow::find($rows, [$columns['code']]);
            if ($at === null) {
                $sheets[$title]['failed']++;
                $sheets[$title]['errors'][] = 'header row ("'.$columns['code'].'") not found — sheet skipped';

                continue;
            }
            $position = [];
            foreach ($rows[$at] as $index => $label) {
                $position[HeaderRow::norm((string) $label)] ??= $index;
            }
            foreach (array_slice($rows, $at + 1, null, true) as $i => $cells) {
                $input = [];
                foreach ($columns as $field => $col) {
                    $value = isset($position[HeaderRow::norm($col)]) ? ($cells[$position[HeaderRow::norm($col)]] ?? null) : null;
                    if ($value === null || (is_string($value) && trim($value) === '')) {
                        continue;
                    }
                    if (in_array($field, ['latitude', 'longitude'], true) && ! is_numeric($value)) {
                        $sheets[$title]['errors'][] = 'row '.($i + 1)." {$field} \"{$value}\" is not a number — left empty";

                        continue;
                    }
                    $input[$field] = str_starts_with($field, 'is_') ? $this->bool($value) : (is_string($value) ? trim($value) : $value);
                }
                if (! isset($input['code'])) {
                    continue;   // blank / spare row
                }
                $input['is_active'] ??= true;
                $this->saveMaster($sheets[$title], app($serviceClass), $input, $i + 1, $title === 'M_Designation', $title === 'M_SubSegment' ? ['segment_code', 'code'] : ['code']);
            }
        }
        $book->disconnectWorksheets();

        $counts = ['created' => 0, 'updated' => 0, 'failed' => 0];
        $issues = [];
        foreach ($sheets as $title => $r) {
            foreach (['created', 'updated', 'failed'] as $k) {
                $counts[$k] += $r[$k];
            }
            foreach ($r['errors'] as $error) {
                $issues[] = "{$title} {$error}";
            }
        }

        return ['counts' => $counts, 'issues' => $issues, 'sheets' => $sheets];
    }

    /**
     * The users workbook through UsersWorkbookService (one row at a time; a bad row never blocks the others): every row
     * first without its reporting manager, then the managers once everyone exists. Superadmin accounts are left exactly
     * as they are.
     *
     * @return array{counts: array<string, int>, issues: list<string>}
     */
    public function users(string $path, ?int $actorId = null): array
    {
        $superadmins = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'superadmin'))->whereNotNull('emp_code')->pluck('emp_code')->all();
        $rows = $this->usersWorkbook->readRows($path, $superadmins);
        // two passes: a reporting manager must already be an employee, and the file is not in hierarchy order
        $first = $this->usersWorkbook->saveRows(array_map(fn (array $row) => array_diff_key($row, ['reporting_manager' => true]), $rows), $actorId);
        $saved = array_flip(array_column(array_filter($first['rows'], fn ($r) => $r['status'] !== 'failed'), 'row'));
        $managers = [];
        foreach ($rows as $rowNo => $row) {
            if (isset($saved[$rowNo]) && trim((string) ($row['reporting_manager'] ?? '')) !== '') {
                $managers[$rowNo] = ['emp_code' => $row['emp_code'], 'reporting_manager' => $row['reporting_manager']];
            }
        }
        $second = $this->usersWorkbook->saveRows($managers, $actorId);
        $counts = $first['summary'] + ['managers_set' => $second['summary']['success'], 'managers_failed' => $second['summary']['failed']];

        return ['counts' => $counts, 'issues' => array_merge($first['issues'], $second['issues'])];
    }

    /**
     * Vehicle Info: every model code not yet in the master gets its variant (and model) created as incomplete — a fresh
     * system has no price list yet — then the sheet is applied by the Vehicle Info import.
     *
     * @return array{counts: array<string, int>, issues: list<string>}
     */
    public function vehicles(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly([VehicleInfoWorkbookService::SHEET]);
        $book = $reader->load($path);
        $cells = $book->getSheetByName(VehicleInfoWorkbookService::SHEET)?->toArray(null, true, false, false) ?? [];
        $book->disconnectWorksheets();
        $at = HeaderRow::find($cells, ['Model Code']);   // DEC-199: the header may sit below blank rows
        if ($at === null) {
            throw new RuntimeException('"'.VehicleInfoWorkbookService::SHEET.'": header row (Model Code) not found');
        }
        $header = array_map(fn ($h) => trim((string) $h), $cells[$at]);
        $cells = array_slice($cells, $at + 1, null, true);

        $created = 0;
        $issues = [];
        $withSegment = [];
        $withoutSegment = [];
        foreach ($cells as $i => $line) {
            $r = array_combine($header, array_map(fn ($v) => is_float($v) && floor($v) === $v ? sprintf('%.0f', $v) : (string) $v, array_pad(array_slice($line, 0, count($header)), count($header), '')));
            if (trim($r['Model Code'] ?? '') !== '') {
                trim($r['Segment'] ?? '') !== '' ? $withSegment[$i + 1] = $r : $withoutSegment[$i + 1] = $r;
            }
        }
        // rows with a segment first; a row without one then takes the segment of its (now known) model
        foreach ([$withSegment, $withoutSegment] as $rows) {
            foreach ($rows as $line => $r) {
                try {
                    $created += $this->ensureVariant($r) ? 1 : 0;
                } catch (ValidationException $e) {
                    $issues[] = "line {$line} {$r['Model Code']}: ".$this->errors($e);
                } catch (Throwable $e) {
                    $issues[] = "line {$line} {$r['Model Code']}: ".$e->getMessage();
                }
            }
        }

        $applied = $this->vehicleInfo->import($path);
        foreach ($applied['issues'] as $issue) {
            $issues[] = "row {$issue['row']} {$issue['code']}: {$issue['result']} — {$issue['reason']}";
        }

        return ['counts' => ['variants_created' => $created] + array_diff_key($applied, ['issues' => true]), 'issues' => $issues];
    }

    /**
     * Create the variant (and its model) of one Vehicle Info row when the code is not in the master yet; true when
     * created. Used by the seed and by `dev:load-masters`.
     *
     * @param  array<string, string>  $r  one Vehicle Info row (header => text)
     */
    public function ensureVariant(array $r): bool
    {
        $code = strtoupper(trim((string) ($r['Model Code'] ?? '')));
        // DEC-260: a colour merged into its price point resolves to that vehicle, so no duplicate stub is created
        if ($code === '' || $this->vehicleService->resolve($code) !== null) {
            return false;
        }
        [$segment, $sub] = $this->segmentCodes((string) ($r['Segment'] ?? ''), (string) ($r['Sub Segment'] ?? ''), (string) ($r['OEM Model'] ?? ''));

        return DB::transaction(function () use ($r, $code, $segment, $sub) {
            $model = $this->vehicleService->findOrCreateModel((string) $r['OEM Model'], $segment, $sub);
            app(VariantService::class)->create([
                'segment_code' => $model->segment_code, 'sub_segment_code' => $model->sub_segment_code,
                'model_code' => $model->code, 'code' => $code,
                'oem_name' => trim((string) ($r['OEM Variant'] ?? '')) ?: (string) $r['OEM Model'],
                'color_code' => trim((string) ($r['Colour Code'] ?? '')) ?: $this->vehicleService->colorFromOemCode($code),
                'is_csd' => false,   // DEC-278: no is_active — a seeded stub is FRESH
                'status_id' => $this->vehicleService->kkvId('VEHICLE_STATUS', VehicleService::STATUS_FRESH) ?? $this->vehicleService->kkvId('VEHICLE_STATUS', VehicleService::STATUS_INCOMPLETE),
            ]);

            return true;
        });
    }

    /**
     * Segment / sub-segment CODES for a row that may carry names ("PERSONAL", "NON XUV") instead of codes. A blank
     * segment takes the segment of the row's model when that model is already known.
     *
     * @return array{0: string, 1: string}
     */
    public function segmentCodes(string $segment, string $sub, string $oemModel): array
    {
        $compact = fn (string $v) => (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($v));
        // known spellings first ("C V" → CV, "NON XUV" → NXUV …): the synonym service (DEC-153), then a loose match
        $synonyms = app(SynonymService::class);
        $segment = trim((string) $synonyms->resolve('Segment', $segment));
        $sub = trim((string) $synonyms->resolve('SubSegment', $sub));
        if ($segment === '') {
            $model = $this->vehicleService->findModel($oemModel);
            if (! $model) {
                throw new RuntimeException('no segment, and the model "'.$oemModel.'" is not known yet');
            }

            return [$model->segment_code, $model->sub_segment_code ?: $model->segment_code];
        }
        $seg = Segment::query()->get(['code', 'name'])
            ->first(fn ($s) => $compact($s->code) === $compact($segment) || $compact((string) $s->name) === $compact($segment));
        if (! $seg) {
            throw new RuntimeException('unknown segment "'.$segment.'"');
        }
        if (trim($sub) === '') {
            return [$seg->code, $seg->code];
        }
        // "NON XUV" → NXUV: the masters spell "non-" as a leading N
        $wanted = array_unique([$compact($sub), (string) preg_replace('/^NON/', 'N', $compact($sub))]);
        $hit = SubSegment::query()->where('segment_code', $seg->code)->get(['code', 'name'])
            ->first(fn ($s) => in_array($compact($s->code), $wanted, true) || in_array($compact((string) $s->name), $wanted, true));
        if (! $hit) {
            throw new RuntimeException('unknown sub segment "'.$sub.'" for segment '.$seg->code);
        }

        return [$seg->code, $hit->code];
    }

    /**
     * Add-ons & discounts: every group whose sheet one of the workbooks has (Dealer Charges, RSA, Shield, Exchange with the
     * Green Bonus, Corporate, Loyalty) — the owner keeps them in one workbook or one each (DEC-196). A group is read from
     * the first workbook that has it.
     *
     * @param  list<string>  $paths
     * @return array{counts: array<string, int>, issues: list<string>}
     */
    private function addons(array $paths, string $wef): array
    {
        $counts = [];
        $issues = [];
        $done = [];
        foreach ($paths as $path) {
            $reader = IOFactory::createReaderForFile($path);
            $titles = method_exists($reader, 'listWorksheetNames') ? $reader->listWorksheetNames($path) : [];
            $groups = array_values(array_diff(array_keys(array_intersect(AddonDiscountWorkbookService::SHEETS, $titles)), $done));
            if ($groups === []) {
                continue;
            }
            $done = [...$done, ...$groups];
            $result = $this->pricingStep(fn () => $this->addonWorkbook->import($path, $groups, $wef));
            $counts += $result['counts'];
            array_push($issues, ...array_map(fn ($i) => basename($path).': '.$i, $result['issues']));
        }
        if ($done === []) {
            throw new RuntimeException('no add-on / discount sheet found');
        }

        return ['counts' => $counts, 'issues' => $issues];
    }

    /**
     * Price lists (DEC-196): every "Price List …" sheet of the workbook through the price-list import at the WEF date.
     * Vehicles the masters do not know or that are incomplete are skipped and reported by the import.
     *
     * @return array{counts: array<string, int>, issues: list<string>}
     */
    private function prices(string $path, string $wef): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $titles = method_exists($reader, 'listWorksheetNames') ? $reader->listWorksheetNames($path) : [];
        $sheets = array_values(array_filter($titles, fn (string $t) => PriceListDetectService::sheetCode($t) !== null));
        if ($sheets === []) {
            throw new RuntimeException('no price list sheet found');
        }
        $result = app(PriceListImportService::class)->import($path, $sheets, $wef);
        $counts = [];
        foreach ($result['totals'] as $k => $n) {
            $counts[(string) $k] = (int) $n;
        }
        $issues = array_map(fn (array $i) => trim($i['sheet'].' '.$i['code'].': '.$i['reason']), $result['issues']);

        return ['counts' => ['sheets' => count($sheets)] + $counts, 'issues' => $issues];
    }

    /**
     * Calculate & Publish (DEC-196): snapshots for every Active vehicle with a live normal price, through the same code
     * the pricing workflow and the automatic recalculation use (held lists respected; a failing vehicle is reported).
     *
     * @return array{counts: array<string, int>, issues: list<string>}
     */
    private function publish(string $wef): array
    {
        $codes = Pricing::query()->where('channel', 'normal')->where('is_active', true)
            ->whereIn('model_code', Variant::query()->active()->select('code'))
            ->distinct()->pluck('model_code')->map(fn ($c) => strtoupper((string) $c))->unique()->values()->all();
        $counts = ['vehicles' => count($codes), 'published' => 0, 'snapshots' => 0, 'failed' => 0, 'skipped' => 0];
        $issues = [];
        app(PricingCalculationService::class)->publishVehicles($codes, fn (string $code) => $wef, null,
            function (string $code, ?string $list, string $status, int $snapshots, ?string $message) use (&$counts, &$issues) {
                $key = match ($status) {
                    CalcResult::PUBLISHED => 'published',
                    CalcResult::FAILED => 'failed',
                    default => 'skipped',
                };
                $counts[$key]++;
                $counts['snapshots'] += $snapshots;
                if ($status !== CalcResult::PUBLISHED) {
                    $issues[] = "{$code} ({$list}): {$status} — {$message}";
                }
            });
        app(PricingSyncStamp::class)->touch();
        // DEC-257: every vehicle is priced from what the seed wrote — nothing waits for a Recalculate any more
        app(PendingChangeService::class)->clear();
        app(PricingRecalcService::class)->forgetAll();

        return ['counts' => $counts, 'issues' => $issues];
    }

    /**
     * Run a pricing import and flatten its result: numbers (also per sheet) become counts, issues become lines.
     *
     * @param  callable(): array<string, mixed>  $import
     * @return array{counts: array<string, int>, issues: list<string>}
     */
    private function pricingStep(callable $import): array
    {
        $result = $import();
        $counts = [];
        foreach ($result as $key => $value) {
            if (is_int($value)) {
                $counts[$key] = $value;
            } elseif ($key === 'sheets' && is_array($value)) {
                foreach ($value as $sheet => $numbers) {
                    foreach ((array) $numbers as $k => $n) {
                        if (is_int($n)) {
                            $counts["{$sheet}.{$k}"] = $n;
                        }
                    }
                }
            }
        }
        $issues = array_map(fn ($i) => is_array($i) ? trim(($i['sheet'] ?? '').' row '.($i['row'] ?? '?').': '.($i['reason'] ?? json_encode($i))) : (string) $i, $result['issues'] ?? []);

        return ['counts' => $counts, 'issues' => $issues];
    }

    /**
     * @param  array{created: int, updated: int, failed: int, errors: list<string>}  $report
     * @param  array<string, mixed>  $input
     * @param  list<string>  $key
     */
    private function saveMaster(array &$report, EntityService $service, array $input, int $row, bool $addOnly, array $key): void
    {
        try {
            $model = DB::transaction(fn () => $addOnly
                ? $service->firstOrCreate(['code' => $input['code']], $input)
                : $service->upsert($input, $key));
            $report[$model->wasRecentlyCreated ? 'created' : 'updated']++;
        } catch (ValidationException $e) {
            $report['failed']++;
            $report['errors'][] = "row {$row} {$input['code']}: ".$this->errors($e);
        } catch (Throwable $e) {
            $report['failed']++;
            $report['errors'][] = "row {$row} {$input['code']}: ".$e->getMessage();
        }
    }

    /**
     * Run one write; a rejection is counted and reported instead of stopping the step.
     *
     * @param  array<string, int>  $counts
     * @param  list<string>  $issues
     */
    private function attempt(array &$counts, array &$issues, string $label, callable $write): void
    {
        try {
            DB::transaction($write);
        } catch (ValidationException $e) {
            $counts['failed']++;
            $issues[] = "{$label}: ".$this->errors($e);
        } catch (Throwable $e) {
            $counts['failed']++;
            $issues[] = "{$label}: ".$e->getMessage();
        }
    }

    /** @return array<string, mixed> a committed seed data file */
    private function json(string $name): array
    {
        $path = config('seed.data').DIRECTORY_SEPARATOR.$name;
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (! is_array($data)) {
            throw new RuntimeException("seed data file {$name} is missing or not valid JSON");
        }

        return $data;
    }

    private function errors(ValidationException $e): string
    {
        return implode(' ', array_map(fn ($m) => implode(' ', (array) $m), $e->errors()));
    }

    private function bool(mixed $value): bool
    {
        return in_array(strtoupper(trim((string) $value)), ['1', 'Y', 'YES', 'TRUE', 'ACTIVE'], true);
    }
}
