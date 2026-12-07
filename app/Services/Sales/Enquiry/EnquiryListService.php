<?php

namespace App\Services\Sales\Enquiry;

use App\Models\CRM\CreFollowup;
use App\Models\CRM\Enquiry;
use App\Models\CRM\OtfBooking;
use App\Models\CRM\Quotation;
use App\Models\Module\Booking\Financier;
use App\Models\Vehicle\Variant;
use App\Services\EnquiryReferenceService;
use App\Services\OrgService;
use App\Support\Facades\DataScope;
use App\Support\Ui\RowAction;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The enquiry list screens' plumbing (DEC-169 slice B1, to-do 2.5): base query per list type, filters / sort / search
 * for the enquiry and OTF grids, look-up maps, row mapping, the AG Grid column sets and the export rows' helpers.
 * Moved unchanged from `EnquiryCrudController`; the controller keeps the permission checks and the responses.
 */
class EnquiryListService
{
    /** Inject `EnquiryReferenceService`. */
    public function __construct(protected EnquiryReferenceService $enquiryRef) {}

    private static array $vehicleFromOemCodeCache = [];

    private const OTF_SORT_COLUMN_MAP = [
        'booking_no' => 'crm_booking.id',
        'booking_date' => 'crm_booking.booking_date',
        'booking_status' => 'crm_booking.status',
        'cancellation_date' => 'crm_booking.cancellation_date',
        'customer_name' => 'crm_booking.customer_name',
        'customer_code' => 'crm_booking.customer_code',
        'otf_number' => 'crm_booking.otf_no',
    ];

    private const OTF_FILTER_FIELD_MAP = [
        'booking_no' => 'crm_booking.id',
        'booking_date' => 'crm_booking.booking_date',
        'sc_name' => 'crm_booking.sc_mile_id',
        'booking_status' => 'crm_booking.status',
        'cancellation_date' => 'crm_booking.cancellation_date',
        'customer_code' => 'crm_booking.customer_code',
        'customer_name' => 'crm_booking.customer_name',
        'customer_address' => 'crm_booking.customer_address',
        'customer_city' => 'crm_booking.customer_city',
        'customer_tehsil' => 'crm_booking.customer_tehsil',
        'customer_district' => 'crm_booking.customer_district',
        'pan_number' => 'crm_booking.customer_pan',
        'tan_number' => 'crm_booking.customer_tan',
        'aadhaar_number' => 'crm_booking.customer_aadhar',
        'otf_number' => 'crm_booking.otf_no',
    ];

    private const FILTER_FIELD_MAP = [
        'full_name' => null,
        'action' => null,
        'source_name' => 'source_code',
        'segment_name' => null,
        'model_name' => null,
        'variant_name' => null,
        'color_name' => null,
        'exchange_make' => 'brand_make',
        'exchange_model' => 'brand_model',
        'consider_make' => 'consid_brand',
        'consider_model' => 'consid_model',
        'consider_variant' => 'consid_variant',
        'likely_purchase_in_days' => 'likely_purchase_date',
    ];

    private const FILTER_CODE_COLUMN_MAP = [
        'segment_name' => ['code' => 'segment_code', 'relation' => 'segment', 'relCols' => ['name'], 'rawCol' => 'segment'],
        'model_name' => ['code' => 'model_code', 'relation' => 'model', 'relCols' => ['name'], 'rawCol' => 'model'],
        'variant_name' => ['code' => 'variant_code', 'relation' => 'variant', 'relCols' => ['display_name', 'custom_name', 'oem_name'], 'rawCol' => 'variant'],
        'color_name' => ['code' => 'color_code', 'relation' => 'color', 'relCols' => ['name'], 'rawCol' => 'color'],
    ];

    /**
     * Cached Lookup Maps for Grid Enrichment
     */
    public function getEnquiryLookupMaps(): array
    {
        return Cache::remember('enquiry_lookup_maps_v2', now()->addMinutes(10), function () {
            $lpMap = collect(OrgService::keywordValueByCode('LIKELY_PURCHASE_DAY'))
                ->pluck('value', 'code')
                ->toArray();

            $fuelMap = collect(OrgService::getKeyValuesByCode('FUEL_TYPE'))
                ->pluck('value', 'id')
                ->toArray();

            $finMap = collect(Financier::select('id', 'name')->get())
                ->pluck('name', 'id')
                ->toArray();

            $branchesMap = collect(OrgService::branches())->toArray();
            $segmentsMap = collect(OrgService::segments())->toArray();

            $fupTypesMap = collect(OrgService::keywordValueByCode('FOLLOW_UP_TYPE'))->pluck('value', 'code')->toArray();
            $enqStageMap = collect(OrgService::keywordValueByCode('ENQ_STAGE'))->pluck('value', 'code')->toArray();
            $custStageMap = collect(OrgService::keywordValueByCode('CUSTOMER_STAGE'))->pluck('value', 'code')->toArray();
            $purcTypeMap = collect(OrgService::keywordValueByCode('PURCHASE_TYPE'))
                ->pluck('value', 'code')
                ->mapWithKeys(fn ($val, $key) => [strtoupper(trim((string) $key)) => $val])
                ->toArray();
            $purcTypeMap = collect(OrgService::keywordValueByCode('PURCHASE_TYPE'))->pluck('value', 'code')->toArray();
            $lostReasonMap = collect(OrgService::keywordValueByCode('LOST_REASON'))->pluck('value', 'code')->toArray();

            // 1. Source & Sub-Source Maps
            $sourcesMap = collect(OrgService::keywordValueByCode('ENQ_SOURCE'))->pluck('value', 'code')->toArray();
            $subSourceMap = collect(OrgService::keywordValueByCode('ENQ_SUB_SOURCE'))->pluck('value', 'code')->toArray();

            // 2. OEM Enquiry Type Map
            $enquiryTypeMap = collect(OrgService::keywordValueByCode('ENQ_TYPE'))->pluck('value', 'code')->toArray();

            // 3. Demographics: Marital Status & Age Group
            $maritalStatusMap = collect(OrgService::keywordValueByCode('MARITAL_STATUS'))->pluck('value', 'code')->toArray();
            $ageGroupMap = collect(OrgService::keywordValueByCode('AGE_GROUP'))->pluck('value', 'code')->toArray();

            // 4. Lost Sub Reason Map (checks both LOST_SUBREASON and LOST_SUB_REASON variations)
            $sub1 = OrgService::keywordValueByCode('LOST_SUBREASON');
            $sub2 = OrgService::keywordValueByCode('LOST_SUB_REASON');
            $lostSubReasonMap = collect(array_merge($sub1, $sub2))->pluck('value', 'code')->toArray();

            // 5. CRE Deviation Stage Map
            $deviationStageMap = collect(OrgService::keywordValueByCode('DEVIATION_STAGE'))->pluck('value', 'code')->toArray();

            // 6. Additional Maps for List View
            $genderMap = collect(OrgService::keywordValueByCode('GENDER'))
                ->pluck('value', 'code')
                ->mapWithKeys(fn ($val, $key) => [strtoupper(trim((string) $key)) => $val])
                ->toArray();
            $finModeMap = collect(OrgService::keywordValueByCode('FIN_MODE'))->pluck('value', 'code')->mapWithKeys(fn ($val, $key) => [strtoupper(trim((string) $key)) => $val])->toArray();
            $careOfTypeMap = collect(OrgService::keywordValueByCode('CARE_OF_TYPE'))->pluck('value', 'code')->mapWithKeys(fn ($val, $key) => [strtoupper(trim((string) $key)) => $val])->toArray();
            $referredByMap = collect(OrgService::keywordValueByCode('REFERRED_BY'))->pluck('value', 'code')->mapWithKeys(fn ($val, $key) => [strtoupper(trim((string) $key)) => $val])->toArray();
            $usageAreaMap = collect(OrgService::keywordValueByCode('USAGE_AREA'))->pluck('value', 'code')->toArray();
            $kmTravelledMap = collect(OrgService::keywordValueByCode('KM_TRAVELLED_DAILY'))->pluck('value', 'code')->toArray();
            $appTypeMap = collect(OrgService::keywordValueByCode('APPLICATION_TYPE'))->pluck('value', 'code')->toArray();
            $appMap = collect(OrgService::keywordValueByCode('APPLICATION'))->pluck('value', 'code')->toArray();
            $occTypeMap = collect(OrgService::keywordValueByCode('OCCUPATION_TYPE'))->pluck('value', 'code')->toArray();
            $locationsMap = collect(OrgService::locations())->toArray();

            $scUsers = OrgService::getUsers(
                'ALL',
                'ALL',
                'ALL',
                'ALL',
                'ALL',
                'ALL',
                'ALL',
                'ALL',
                'ALL',
                'ALL',
                null,
                true
            );

            $scByCode = [];
            $scByMileId = [];
            $scNamesByCode = [];

            foreach ($scUsers as $user) {
                $userName = trim(($user['name'] ?? '').' '.($user['last_name'] ?? '')) ?: ($user['name'] ?? '—');

                if (! empty($user['emp_code'])) {
                    $scByCode[$user['emp_code']] = $user;
                    $scNamesByCode[$user['emp_code']] = $userName;
                }
                if (! empty($user['person_code'])) {
                    $scByCode[$user['person_code']] = $user;
                    $scNamesByCode[$user['person_code']] = $userName;
                }
                if (! empty($user['mile_id'])) {
                    $scByMileId[$user['mile_id']] = $user;
                }
            }

            return compact(
                'lpMap',
                'fuelMap',
                'finMap',
                'branchesMap',
                'segmentsMap',
                'scByCode',
                'scByMileId',
                'scNamesByCode',
                'fupTypesMap',
                'enqStageMap',
                'custStageMap',
                'purcTypeMap',
                'lostReasonMap',
                'sourcesMap',
                'subSourceMap',
                'enquiryTypeMap',
                'finModeMap',
                'careOfTypeMap',
                'referredByMap',
                'maritalStatusMap',
                'ageGroupMap',
                'lostSubReasonMap',
                'deviationStageMap',
                'maritalStatusMap',
                'ageGroupMap',
                'lostSubReasonMap',
                'deviationStageMap',
                'genderMap',
                'usageAreaMap',
                'kmTravelledMap',
                'appTypeMap',
                'appMap',
                'occTypeMap',
                'locationsMap'
            );
        });
    }

    /** Which row shape a list uses (`long`, `quick`, `otf`, …) — the key `mapData()` and `getColumns()` take. */
    public function resolveMapType(string $listType): string
    {
        return match (true) {
            in_array($listType, ['assigned_long', 'unassigned_long']) => 'long',
            in_array($listType, ['assigned_quick', 'unassigned_quick']) => 'quick',
            $listType === 'otf' => 'otf',
            in_array($listType, [
                'reference',
                'virtual',
                'whatsapp',
                'hyperlocal',
                'exchange',
                'scrappage',
                'exchange_not_interested',
                'finance',
                'finance_not_interested',
                'duplicate',
                'new_enquiry_feedback',
            ]) => $listType,

            default => 'all',
        };
    }

    /**
     * The base query of one enquiry list; `otf` reads the OTF bookings with the user's data scope applied by hand
     * (BT-005 / BT-018), the others the enquiries filtered for that list.
     */
    public function getBaseQuery(string $listType)
    {
        if ($listType === 'otf') {
            // BT-005: from the model; scopes off and a plain query builder, as the raw query was. BT-018 (DEC-099): the
            // user's data scope applied explicitly — a row follows its linked booking or enquiry
            $otf = OtfBooking::withoutGlobalScopes()->from('xlr8_crm_booking as crm_booking')
                ->select([
                    'crm_booking.id',
                    'crm_booking.booking_date',
                    'crm_booking.status',
                    'crm_booking.cancellation_date',
                    'crm_booking.sc_mile_id as sc_name',
                    'crm_booking.oem_code',
                    'crm_booking.invoice_no',
                    'crm_booking.evaluation_no',
                    'crm_booking.so_no',
                    'crm_booking.customer_code',
                    'crm_booking.customer_tan as tan_no',
                    'crm_booking.customer_name',
                    'crm_booking.customer_address',
                    'crm_booking.customer_city as city',
                    'crm_booking.customer_tehsil as tehsil',
                    'crm_booking.customer_district as district',
                    'crm_booking.customer_pan as pan_no',
                    'crm_booking.customer_aadhar as adhar_no',
                    'crm_booking.otf_no as otf_number',
                ])
                ->where('crm_booking.is_active', 1)
                ->toBase();

            return DataScope::apply($otf, OtfBooking::class, 'crm_booking');
        }

        // Start a fresh Query Builder instance
        $query = Enquiry::query();

        // 1. Enforce Base is_active Routing globally
        if (in_array($listType, ['lost', 'lost-enquiries', 'lost_enquiries'])) {
            $query->where('is_active', 3);
        } else {
            $query->where('is_active', 1);
        }

        // 2. Apply Specific List Filters
        // 2. Apply Specific List Filters
        $query = match ($listType) {
            'duplicate' => tap($query, function ($q) {
                $tableName = $q->getModel()->getTable();
                // DEC-356: the one "open enquiry" rule (WhatsappEnquiryService::openForMobile); upper-case variants as stored by old rows
                $excludedStages = [...WhatsappEnquiryService::OPEN_EXCLUDED_STAGES, ...array_map('strtoupper', WhatsappEnquiryService::OPEN_EXCLUDED_STAGES)];

                // Subquery: Find mobile & segment_code combinations that exist > 1 time in open stages
                $duplicatesSub = Enquiry::query()->withoutGlobalScopes()->toBase()   // BT-026 (DEC-093): same SQL as DB::table
                    ->select('mobile', 'segment_code')
                    ->where('is_active', 1)
                    ->whereNotNull('mobile')
                    ->where('mobile', '!=', '')
                    ->whereNotNull('segment_code')
                    ->whereNotIn('stage', $excludedStages)
                    ->groupBy('mobile', 'segment_code')
                    ->havingRaw('COUNT(id) > 1');

                // Join back to main query to get all full rows belonging to those duplicates
                $q->joinSub($duplicatesSub, 'duplicates', function ($join) use ($tableName) {
                    $join->on("{$tableName}.mobile", '=', 'duplicates.mobile')
                        ->on("{$tableName}.segment_code", '=', 'duplicates.segment_code');
                })
                    ->whereNotIn("{$tableName}.stage", $excludedStages)
                    ->select("{$tableName}.*"); // Select only main table columns to prevent ID collisions
            }),
            'reference' => $query->reference(),
            'virtual' => $query->virtual(),
            'whatsapp' => $query->whatsapp(),
            'hyperlocal' => $query->hyperlocal(),
            'xceler8' => $query->xceler8(),
            'pending_in_dms' => $query->pendingInDms(),   // DEC-171
            'assigned_long' => $query->assignedLong(),
            'unassigned_long' => $query->unassignedLong(),
            'assigned_quick' => $query->assignedQuick(),
            'unassigned_quick' => $query->unassignedQuick(),
            'exchange' => $query->where(function ($q) {
                $q->whereIn('purchase_type_crm', ['Exchange Buy', 'EXCHANGE_BUY'])
                    ->orWhere(function ($sub) {
                        $sub->where(function ($sub2) {
                            $sub2->whereNull('purchase_type_crm')->orWhere('purchase_type_crm', '');
                        })->whereIn('purchase_type', ['Exchange Buy', 'EXCHANGE_BUY']);
                    });
            }),
            'scrappage' => $query->where(function ($q) {
                $q->whereIn('purchase_type_crm', ['Scrappage', 'SCRAPPAGE'])
                    ->orWhere(function ($sub) {
                        $sub->where(function ($sub2) {
                            $sub2->whereNull('purchase_type_crm')->orWhere('purchase_type_crm', '');
                        })->whereIn('purchase_type', ['Scrappage', 'SCRAPPAGE']);
                    });
            }),
            'exchange_not_interested' => $query->where(function ($q) {
                $q->whereIn('purchase_type_crm', [
                    'First Time Buy',
                    'FIRST_TIME_BUY',
                    'Additional Buy',
                    'ADDITIONAL_BUY',
                    'No Consideration',
                    'NO_CONSIDERATION',
                ])
                    ->orWhere(function ($sub) {
                        $sub->where(function ($sub2) {
                            $sub2->whereNull('purchase_type_crm')->orWhere('purchase_type_crm', '');
                        })->whereIn('purchase_type', [
                            'First Time Buy',
                            'FIRST_TIME_BUY',
                            'Additional Buy',
                            'ADDITIONAL_BUY',
                            'No Consideration',
                            'NO_CONSIDERATION',
                        ]);
                    });
            }),

            'finance' => $query->whereIn('fin_mode', ['In-house', 'IN_HOUSE']),
            'finance_not_interested' => $query->where(function ($q) {
                $q->whereNull('fin_mode')
                    ->orWhere('fin_mode', '')
                    ->orWhereNotIn('fin_mode', ['In-house', 'IN_HOUSE']);
            }),

            // DEC-131 (dev/krishan): enquiries with no CRE follow-up yet
            'new_enquiry_feedback' => $query->whereNotExists(function ($sub) use ($query) {
                $tableName = $query->getModel()->getTable();
                $sub->selectRaw('1')
                    ->from('xlr8_cre_enquiry_fup')
                    ->whereColumn('xlr8_cre_enquiry_fup.enquiry_id', "{$tableName}.id");   // indexed (BT-111)
            }),

            'lost', 'lost-enquiries', 'lost_enquiries' => $query,

            default => $query->mainListing(),
        };

        return $query->with(['segment', 'model', 'variant', 'color', 'campaign']);
    }

    /**
     * Segment / model / variant / colour names for an OEM code (`—` for each when the code is short or unknown).
     *
     * @return array{segment: string, model: string, variant: string, color: string}
     */
    public function resolveVehicleFromOemCode(?string $oemCode): array
    {
        $empty = ['segment' => '—', 'model' => '—', 'variant' => '—', 'color' => '—'];

        $oemCode = trim((string) $oemCode);
        if (strlen($oemCode) < 3) {
            return $empty;
        }

        if (isset(self::$vehicleFromOemCodeCache[$oemCode])) {
            return self::$vehicleFromOemCodeCache[$oemCode];
        }

        // 1. Base code (variant code) aur last 2 chars (color code) alag karein
        $variantCode = substr($oemCode, 0, -2);
        $colorCode = strtoupper(substr($oemCode, -2));

        // 2. Direct xlr8_vehicle_variant table se rows fetch karein
        $rows = Variant::withTrashed()   // BT-005: every row of the code, as before
            ->where('code', $variantCode)
            ->toBase()->get(['segment_code', 'model_code', 'custom_name', 'color', 'color_code']);

        if ($rows->isEmpty()) {
            return self::$vehicleFromOemCodeCache[$oemCode] = $empty;
        }

        // 3. Variant details ke liye any row
        $baseRow = $rows->first();

        // 4. Color column data jahan color_code matching ho
        $colorRow = $rows->first(fn ($r) => strtoupper((string) $r->color_code) === $colorCode);

        $result = [
            'segment' => $baseRow->segment_code ?? '—',
            'model' => $baseRow->model_code ?? '—',
            'variant' => $baseRow->custom_name ?? '—',
            'color' => ($colorRow->color ?? $baseRow->color) ?? '—',
        ];

        return self::$vehicleFromOemCodeCache[$oemCode] = $result;
    }

    /**
     * Latest CRE follow-up row per enquiry, batched for a page/chunk of enquiries
     */
    public function getLatestCreFups(array $enquiryIds): array
    {
        if (empty($enquiryIds)) {
            return [];
        }

        // Clean up inputs to absolute integers
        $cleanIds = array_map(fn ($id) => (int) $this->enquiryRef->fromReference($id), $enquiryIds);

        $x8Nos = array_map(fn ($id) => (string) $id, $cleanIds);
        $legacyX8Nos = array_map(fn ($id) => 'XENQ-'.$id, $cleanIds);

        $searchNos = array_merge($x8Nos, $legacyX8Nos);

        $rows = CreFollowup::withTrashed()   // BT-005: soft-deleted rows included, as the raw query
            ->whereIn('x8_enq_no', $searchNos)
            // Use IFNULL to securely handle NULLs without complex nested closures
            ->whereRaw("IFNULL(cre_fup_deviation_stage, '') != 'OPEN_FOLLOW_UP'")
            ->orderByDesc('id')
            ->toBase()->get();

        $latest = [];
        foreach ($rows as $row) {
            // Strictly enforce integer keys to match mapData lookup exactly
            $cleanId = (int) $this->enquiryRef->fromReference($row->x8_enq_no);
            if (! isset($latest[$cleanId])) {
                $latest[$cleanId] = $row;
            }
        }

        return $latest;
    }

    /** A date for the grid: `—` when blank or zero; pure-date formats follow the site date setting. */
    public function formatDate(?string $date, string $format): string
    {
        if (empty($date) || str_starts_with($date, '0000')) {
            return '—';
        }

        // Pure-date formats follow the site's centrally-configured date format
        // instead of a hardcoded one, so they stay in sync if that setting changes.
        if ($format === 'd-M-Y') {
            return site_date($date, '—');
        }

        try {
            return Carbon::parse($date)->format($format);
        } catch (Throwable $th) {
            return '—';
        }
    }

    /** Quick search on the OTF list (id, names, numbers — `LIKE %text%`); no-op for empty text. */
    public function applyOtfSearch($query, string $searchText): void
    {
        if ($searchText === '') {
            return;
        }
        $like = "%{$searchText}%";
        $query->where(function ($q) use ($like, $searchText) {
            $q->where('crm_booking.id', (int) $searchText)
                ->orWhere('crm_booking.otf_no', 'like', $like)
                ->orWhere('crm_booking.customer_name', 'like', $like)
                ->orWhere('crm_booking.customer_code', 'like', $like)
                ->orWhere('crm_booking.customer_pan', 'like', $like)
                ->orWhere('crm_booking.customer_aadhar', 'like', $like);
        });
    }

    /**
     * AG Grid sort model → `orderBy` on the OTF list (whitelisted columns only); newest id first when none applies.
     *
     * @param  list<array{colId?: string, sort?: string}>  $sortModel
     */
    public function applyOtfSort($query, array $sortModel): void
    {
        $applied = false;
        foreach ($sortModel as $sort) {
            $colId = $sort['colId'] ?? null;
            if ($colId && isset(self::OTF_SORT_COLUMN_MAP[$colId])) {
                $query->orderBy(self::OTF_SORT_COLUMN_MAP[$colId], strtolower($sort['sort'] ?? 'asc') === 'desc' ? 'desc' : 'asc');
                $applied = true;
            }
        }
        if (! $applied) {
            $query->orderByDesc('crm_booking.id');
        }
    }

    /**
     * AG Grid filter model → conditions on the OTF list (whitelisted fields only).
     *
     * @param  array<string, mixed>  $filterModel
     */
    public function applyOtfFilter($query, array $filterModel): void
    {
        foreach ($filterModel as $field => $condition) {
            if (! is_array($condition) || ! isset(self::OTF_FILTER_FIELD_MAP[$field])) {
                continue;
            }
            $this->applyFilterCondition($query, self::OTF_FILTER_FIELD_MAP[$field], $condition);
        }
    }

    /**
     * The assigned sales consultant from the pre-loaded maps — by code first, then by Mile ID; null when neither matches.
     *
     * @return array<string, mixed>|null
     */
    public function getAssignedSc($code, $mileId, $scByCode, $scByMileId): ?array
    {
        if (! empty($code) && isset($scByCode[$code])) {
            return $scByCode[$code];
        }

        if (! empty($mileId) && isset($scByMileId[$mileId])) {
            return $scByMileId[$mileId];
        }

        return null;
    }

    /**
     * One grid row for an enquiry / OTF record of list shape `$type`, numbered `$i`, using the pre-loaded `$lookups`
     * (lead sources, fuels, financiers, branches, consultants …) so no row runs its own queries.
     *
     * @param  array<string, mixed>  $lookups
     */
    public function mapData($e, $i, $type, array $lookups)
    {
        $lpMap = $lookups['lpMap'] ?? [];
        $fuelMap = $lookups['fuelMap'] ?? [];
        $finMap = $lookups['finMap'] ?? [];
        $branchesMap = $lookups['branchesMap'] ?? [];
        $scByCode = $lookups['scByCode'] ?? [];
        $scByMileId = $lookups['scByMileId'] ?? [];
        $scNamesByCode = $lookups['scNamesByCode'] ?? [];
        $fupTypesMap = $lookups['fupTypesMap'] ?? [];
        $enqStageMap = $lookups['enqStageMap'] ?? [];
        $custStageMap = $lookups['custStageMap'] ?? [];
        $purcTypeMap = $lookups['purcTypeMap'] ?? [];
        $lostReasonMap = $lookups['lostReasonMap'] ?? [];
        $sourcesMap = $lookups['sourcesMap'] ?? [];
        $subSourceMap = $lookups['subSourceMap'] ?? [];
        $enquiryTypeMap = $lookups['enquiryTypeMap'] ?? [];
        $maritalStatusMap = $lookups['maritalStatusMap'] ?? [];
        $ageGroupMap = $lookups['ageGroupMap'] ?? [];
        $lostSubReasonMap = $lookups['lostSubReasonMap'] ?? [];
        $deviationStageMap = $lookups['deviationStageMap'] ?? [];
        $existingQuotations = $lookups['existingQuotations'] ?? [];
        $finModeMap = $lookups['finModeMap'] ?? [];
        $careOfTypeMap = $lookups['careOfTypeMap'] ?? [];
        $referredByMap = $lookups['referredByMap'] ?? [];
        $genderMap = $lookups['genderMap'] ?? [];
        $usageAreaMap = $lookups['usageAreaMap'] ?? [];
        $kmTravelledMap = $lookups['kmTravelledMap'] ?? [];
        $appTypeMap = $lookups['appTypeMap'] ?? [];
        $appMap = $lookups['appMap'] ?? [];
        $occTypeMap = $lookups['occTypeMap'] ?? [];
        $locationsMap = $lookups['locationsMap'] ?? [];

        $x8AssignedSc = $this->getAssignedSc($e->x8_sc_code ?? null, $e->x8_sc_mile_id ?? null, $scByCode, $scByMileId);
        $oemAssignedSc = $this->getAssignedSc($e->sc_name ?? null, $e->sc_mile_id ?? null, $scByCode, $scByMileId);

        $segmentRel = $e instanceof Model && $e->relationLoaded('segment') ? $e->getRelation('segment') : null;
        $modelRel = $e instanceof Model && $e->relationLoaded('model') ? $e->getRelation('model') : null;
        $variantRel = $e instanceof Model && $e->relationLoaded('variant') ? $e->getRelation('variant') : null;
        $colorRel = $e instanceof Model && $e->relationLoaded('color') ? $e->getRelation('color') : null;

        $cleanVal = function ($val) {
            $trimmed = trim((string) $val);
            if ($trimmed === '' || in_array(strtoupper($trimmed), ['NA', 'N/A', 'NULL', '—'])) {
                return '—';
            }

            return $trimmed;
        };

        $resolvedSegment = $resolvedModel = $resolvedVariant = $resolvedColor = null;

        if ($type !== 'otf') {
            $segmentRel = $e instanceof Model && $e->relationLoaded('segment') ? $e->getRelation('segment') : null;
            $modelRel = $e instanceof Model && $e->relationLoaded('model') ? $e->getRelation('model') : null;
            $variantRel = $e instanceof Model && $e->relationLoaded('variant') ? $e->getRelation('variant') : null;
            $colorRel = $e instanceof Model && $e->relationLoaded('color') ? $e->getRelation('color') : null;

            $resolvedSegment = $cleanVal($e->segment_code ? ($segmentRel->name ?? $e->segment ?? $e->segment_code) : $e->segment);
            $resolvedModel = $cleanVal($e->model_code ? ($modelRel->name ?? $e->model ?? $e->model_code) : $e->model);
            $resolvedVariant = $cleanVal($e->variant_code ? ($variantRel->display_name ?? $variantRel->custom_name ?? $variantRel->oem_name ?? $e->variant ?? $e->variant_code) : $e->variant);
            $resolvedColor = $cleanVal($e->color_code ? ($colorRel->name ?? $e->color ?? $e->color_code) : $e->color);
        }

        $editUrl = backpack_url("sales/enquiry/{$e->id}/edit");
        $segmentVal = trim((string) ($e->segment_code ?? ''));
        $modelVal = trim((string) ($e->model_code ?? ''));
        $variantVal = trim((string) ($e->variant_code ?? ''));
        $colorVal = trim((string) ($e->color_code ?? ''));

        if (! empty($existingQuotations[$e->id])) {
            $quotationId = $existingQuotations[$e->id];
            $quotUrl = backpack_url("sales/quotation/{$quotationId}/preview");
        } else {
            $quotUrl = backpack_url("sales/quotation/create?id={$e->id}");
        }
        $bookUrl = backpack_url("sales/booking/create?enquiry_id={$e->id}");

        if ($type === 'hyperlocal') {
            return [
                'serial_no' => $i + 1,
                'lead_id' => $e->lead_id ?? $e->id ?? '—',
                'name' => $e->name ?? '—',
                'email' => $e->email ?? '—',
                'phone_number' => $e->mobile ?? $e->phone_number ?? '—',
                'call_start_time' => $this->formatDate($e->call_start_time ?? $e->created_at, 'd-M-Y H:i:s'),
                'call_end_time' => $this->formatDate($e->call_end_time, 'd-M-Y H:i:s'),
                'call_recording_url' => $e->call_recording_url ?? '—',
                'call_duration' => $e->call_duration ?? $e->call_duration_in_seconds ?? '—',
                'call_status' => $e->call_status ?? '—',
                'call_type' => $e->call_type ?? '—',
                'notes' => $e->notes ?? $e->remarks ?? '—',
                'lead_status' => $e->lead_status ?? $e->status ?? '—',
                'multi_visit' => $e->multi_visit ?? '—',
                'lead_intent' => $e->lead_intent ?? '—',
                'lead_type' => $e->lead_type ?? '—',
                'lead_for' => $e->lead_for ?? '—',
                'medium' => $e->medium ?? '—',
                'source' => $e->source_code ?? $e->source_name ?? '—',
                'client_crm_status' => $e->client_crm_status ?? '—',
                'client_crm_message' => $e->client_crm_message ?? '—',
                'enquiry_status' => $e->enquiry_status ?? $e->status ?? '—',
                'enquiry_date' => $this->formatDate($e->enquiry_date ?? $e->created_at, 'd-M-Y'),
                'model' => $e->model_name ?? $e->model ?? ($e->model_code ? OrgService::modelName((string) $e->model_code) : null) ?? '—',   // DEC-171: Xceler8 saves the code only
                'dealer_code' => $e->dealer_code ?? $e->dealer_branch ?? '—',
                'dms_enquiry_stage' => $enqStageMap[$e->stage ?? ''] ?? $e->stage ?? '—',
                'cre_enquiry_stage' => '—',
                'cre_next_fup_date' => '—',
                'cre_next_fup_time' => '—',
                'cre_next_fup_remarks' => '—',
                'x8_quotation_no' => $e->x8_quotation_no ?? '—',
                'x8_booking_no' => $e->x8_booking_no ?? $e->booking_no ?? '—',
                'x8_booking_date' => $this->formatDate($e->x8_booking_date ?? $e->booking_date, 'd-M-Y'),
                'oem_booking_no' => $e->oem_booking_no ?? '—',
                'oem_booking_date' => $this->formatDate($e->oem_booking_date, 'd-M-Y'),
                'oem_otf_no' => $e->oem_otf_no ?? '—',
                'oem_test_drive_no' => $e->oem_test_drive_no ?? $e->test_drive_no ?? '—',
                'territory' => $e->territory ?? '—',
                'fup_count' => $e->fup_count ?? '—',
                'td_date' => $this->formatDate($e->td_date, 'd-M-Y'),
                'lost_reason' => $e->lost_reason ?? '—',
                'followup_status' => $e->fup_status ?? '—',
                'action' => '—',
            ];
        }

        if ($type === 'otf') {
            // Updated to point to the new read-only view route
            $viewUrl = backpack_url("sales/enquiry/otf-bookings/{$e->id}/show");
            $vehicle = $this->resolveVehicleFromOemCode($e->oem_code ?? null);

            return [
                'serial_no' => $i + 1,
                'booking_no' => $e->id ?? '—',
                'booking_date' => $this->formatDate($e->booking_date, 'd-M-Y'),
                'sc_name' => $e->sc_name ?? '—',
                'booking_status' => $e->status ?? '—',
                'cancellation_date' => $this->formatDate($e->cancellation_date, 'd-M-Y'),
                'segment' => $vehicle['segment'],
                'model' => $vehicle['model'],
                'variant' => $vehicle['variant'],
                'color' => $vehicle['color'],
                'oem_model_code' => $e->oem_code ?? '—',
                'customer_code' => $e->customer_code ?? '—',
                'customer_name' => $e->customer_name ?? '—',
                'customer_address' => $e->customer_address ?? '—',
                'customer_city' => $e->city ?? '—',
                'customer_tehsil' => $e->tehsil ?? '—',
                'customer_district' => $e->district ?? '—',
                'pan_number' => $e->pan_no ?? '—',
                'tan_number' => $e->tan_no ?? '—',
                'aadhaar_number' => $e->adhar_no ?? '—',
                'invoice_no' => $e->invoice_no ?? '—',
                'evaluation_id' => $e->evaluation_id ?? '—',
                'so_number' => $e->so_number ?? '—',
                'otf_number' => $e->otf_number ?? '—',
                'action' => '<div class="d-flex justify-content-center gap-2">'.RowAction::link('view', $viewUrl).'</div>',
            ];
        }

        $actionBtns = '';
        if (in_array($type, ['exchange', 'scrappage', 'exchange_not_interested'])) {
            $exchUrl = backpack_url("sales/enquiry/exchange/{$e->id}/edit");
            $viewUrl = backpack_url("sales/enquiry/exchange/{$e->id}/view");
            $actionBtns .= RowAction::link('process', $exchUrl);
            $actionBtns .= RowAction::link('view', $viewUrl);
        } elseif (in_array($type, ['finance', 'finance_not_interested'])) {
            $finUrl = backpack_url("sales/enquiry/finance/{$e->id}/edit");
            $viewUrl = backpack_url("sales/enquiry/finance/{$e->id}/view");
            $actionBtns .= RowAction::link('process', $finUrl);
            $actionBtns .= RowAction::link('view', $viewUrl);
        } elseif ($type === 'duplicate') {
            $viewUrl = backpack_url("sales/enquiry/{$e->id}/view");
            $actionBtns .= RowAction::link('view', $viewUrl);
            $actionBtns .= RowAction::link('edit', $editUrl);
        } else {
            // Standard Master Grid Buttons
            $viewUrl = backpack_url("sales/enquiry/{$e->id}/view");
            $actionBtns .= RowAction::link('view', $viewUrl);
            $actionBtns .= RowAction::link('edit', $editUrl);

            // js-quote-link + data-*: the list's click handler validates the vehicle before opening the quotation
            $actionBtns .= RowAction::link('quote', $quotUrl, [
                'class' => 'js-quote-link',
                'data-enquiry-id' => $e->id,
                'data-segment' => $segmentVal,
                'data-model' => $modelVal,
                'data-variant' => $variantVal,
                'data-color' => $colorVal,
            ]);
            $actionBtns .= RowAction::link('book', $bookUrl);
            // DEC-361 (meeting 05-12, to-do 1.130): Xceler8 Fresh Enquiries call the customer from the row (phone dialer)
            $callMobile = WhatsappEnquiryService::normaliseMobile((string) ($e->mobile ?? ''));
            if (($lookups['listType'] ?? null) === 'xceler8' && preg_match('/^[6-9]\d{9}$/', $callMobile) === 1) {
                $actionBtns .= RowAction::link('call', 'tel:+91'.$callMobile);
            }
        }

        $row = [
            'serial_no' => $i + 1,
            'x8_enquiry_no' => $this->enquiryRef->toReference($e->id),
            'x8_enquiry_date' => $e->created_at ? site_datetime(Carbon::parse($e->created_at)->timezone('Asia/Kolkata')) : '—',
            'x8_enquiry_assign_date' => $this->formatDate($e->x8_enq_assign_date ?? $e->enq_assign_date, 'd-M-Y'),
            'oem_enquiry_no' => $e->x8_enquiry_no ?? $e->enquiry_no ?? $e->oem_enquiry_no ?? '—',
            'oem_enquiry_date' => $this->formatDate($e->x8_enquiry_date ?? $e->enquiry_date ?? $e->oem_enquiry_date, 'd-M-Y'),
            'oem_enquiry_assign_date' => $this->formatDate($e->oem_enquiry_assign_date ?? $e->enq_assign_date, 'd-M-Y'),
            'segment_name' => $resolvedSegment,
            'model_name' => $resolvedModel,
            'variant_name' => $resolvedVariant,
            'color_name' => $resolvedColor,
            'mobile' => $e->mobile ?? '—',
            'alternate_mobile' => $e->alternate_mobile ?? '—',
            'dms_enquiry_stage' => $enqStageMap[$e->stage ?? ''] ?? $e->stage ?? '—',
            'cre_enquiry_stage' => '—',
            'cre_next_fup_date' => '—',
            'cre_next_fup_time' => '—',
            'cre_next_fup_remarks' => '—',
            'x8_quotation_no' => $e->x8_quotation_no ?? '—',
            'x8_booking_no' => $e->x8_booking_no ?? $e->booking_no ?? '—',
            'x8_booking_date' => $this->formatDate($e->x8_booking_date ?? $e->booking_date, 'd-M-Y'),
            'oem_booking_no' => $e->oem_booking_no ?? '—',
            'oem_booking_date' => $this->formatDate($e->oem_booking_date, 'd-M-Y'),
            'oem_otf_no' => $e->oem_otf_no ?? '—',
            'oem_test_drive_no' => $e->oem_test_drive_no ?? $e->test_drive_no ?? '—',
            'territory' => $e->territory ?? '—',
            'fup_count' => $e->fup_count ?? '—',
            'td_date' => $this->formatDate($e->td_date, 'd-M-Y'),
            'lost_reason' => $lostReasonMap[$e->lost_reason ?? ''] ?? $e->lost_reason ?? '—',
            'followup_status' => $e->fup_status ?? '—',
            'action' => '<div class="d-flex justify-content-center gap-2">'.$actionBtns.'</div>',
        ];

        if (in_array($type, ['long', 'quick', 'all', 'reference', 'virtual', 'whatsapp', 'exchange', 'scrappage', 'exchange_not_interested', 'finance', 'finance_not_interested'])) {
            $x8BranchCode = $x8AssignedSc['primary_branch_code'] ?? null;
            $oemBranchCode = $oemAssignedSc['primary_branch_code'] ?? null;

            // Strictly cast to integer to ensure it maps to the array keys generated by getLatestCreFups
            $x8EnqNo = (int) $this->enquiryRef->fromReference($e->id);
            $creFup = $lookups['creFups'][$x8EnqNo] ?? null;

            // Direct assignment guarantees exact keys are matched for AG-Grid without array_merge overwrites
            $row['oem_long_enquiry_no'] = $e->oem_long_enquiry_no ?? '—';
            $row['oem_long_enquiry_date'] = $this->formatDate($e->oem_long_enquiry_date, 'd-M-Y');
            $row['oem_long_enquiry_assign_date'] = $this->formatDate($e->oem_long_enquiry_assign_date, 'd-M-Y');
            $row['oem_quick_enquiry_no'] = $e->oem_quick_enquiry_no ?? $e->quick_enquiry_no ?? '—';
            $row['oem_quick_enquiry_date'] = $this->formatDate($e->oem_quick_enquiry_date ?? $e->quick_enquiry_date, 'd-M-Y');
            $row['oem_quick_enquiry_status'] = $e->oem_quick_enquiry_status ?? $e->quick_status ?? '—';
            $row['oem_quick_enquiry_assign_date'] = $this->formatDate($e->oem_quick_enquiry_assign_date ?? $e->quick_enq_assign_date, 'd-M-Y');
            // $row['x8_enq_source'] = $e->x8_enq_source ?? $e->x8_source_code ?? '—';
            $row['name'] = $e->name ?? '—';
            $row['care_of_type'] = match ((string) ($e->care_of_type ?? '')) {
                '1' => 'Son of',
                '2' => 'Daughter of',
                '3' => 'Married to',
                '4' => 'Guardian Name',
                '5' => 'Owned By',
                default => $careOfTypeMap[strtoupper(trim((string) ($e->care_of_type ?? '')))] ?? $e->care_of_type ?? '—',
            };
            $row['care_of'] = $e->care_of ?? '—';
            $row['email'] = $e->email ?? '—';
            $row['gender'] = $genderMap[strtoupper(trim((string) ($e->gender ?? '')))] ?? $e->gender ?? '—';
            $row['enquiry_type'] = $enquiryTypeMap[$e->enquiry_type ?? ''] ?? $e->enquiry_type ?? '—';
            $row['source_code'] = $sourcesMap[$e->source_code ?? ''] ?? $e->source->name ?? $e->source_code ?? '—';
            $row['sub_source'] = $subSourceMap[$e->sub_source ?? ''] ?? $e->sub_source ?? '—';
            $row['likely_purchase_date'] = $lpMap[$e->likely_purchase_date] ?? $e->likely_purchase_date ?? '—';
            $row['x8_quotation_date'] = $this->formatDate($e->x8_quotation_date, 'd-M-Y');
            $row['fuel_type'] = $cleanVal($fuelMap[$variantRel->fuel_type_id ?? ''] ?? $fuelMap[$variantRel->fuel_type ?? ''] ?? $variantRel?->fuel_type);
            $row['transmission'] = $cleanVal($variantRel?->transmission);
            $row['drivetrain'] = $cleanVal($variantRel?->drivetrain);
            $row['seating'] = $cleanVal($variantRel->seating ?? $variantRel?->seating_capacity);
            $row['pincode'] = $e->pincode ?? $e->zipcode ?? '—';
            $row['vpo'] = $e->vpo ?? '—';
            $row['tehsil'] = $e->tehsil ?? '—';
            $row['district'] = $e->district ?? '—';
            $row['city'] = $e->city ?? '—';
            $row['address'] = $e->address ?? $e->customer_address ?? '—';
            $row['x8_sc_code'] = $x8AssignedSc['display_name'] ?? $scNamesByCode[$e->x8_sc_code] ?? $e->x8_sc_code ?? '—';
            $row['x8_sc_mile_id'] = $e->x8_sc_mile_id ?? $x8AssignedSc['mile_id'] ?? '—';
            $row['x8_sc_branch'] = strtoupper($branchesMap[$x8BranchCode] ?? $x8BranchCode ?? '—');
            $row['x8_sc_location'] = $locationsMap[$x8AssignedSc['primary_loc_code'] ?? ''] ?? $x8AssignedSc['primary_loc_code'] ?? '—';
            $row['sc_name'] = $scNamesByCode[$e->sc_name] ?? $e->sc_name ?? '—';
            $row['sc_mile_id'] = $e->sc_mile_id ?? $oemAssignedSc['mile_id'] ?? '—';
            $row['oem_sc_branch'] = $branchesMap[$oemBranchCode] ?? $oemBranchCode ?? '—';
            $row['oem_sc_location'] = $locationsMap[$oemAssignedSc['primary_loc_code'] ?? ''] ?? $oemAssignedSc['primary_loc_code'] ?? '—';
            $row['dealer_branch'] = $e->dealer_branch ?? '—';
            $row['dealer_location'] = $e->dealer_location ?? '—';
            $row['occupation_type'] = $occTypeMap[$e->occupation_type ?? ''] ?? $e->occupation_type ?? '—';
            $row['customer_type'] = $e->customer_type ?? '—';
            $row['occupation_sub_type'] = $e->occupation_sub_type ?? '—';
            $row['company_name'] = $e->company_name ?? '—';
            $row['dob'] = $this->formatDate($e->dob, 'd-M-Y');
            $row['marital_status'] = $maritalStatusMap[$e->marital_status ?? ''] ?? $e->marital_status ?? '—';
            $row['marriage_date'] = $this->formatDate($e->marriage_date, 'd-M-Y');
            $row['age_group'] = $ageGroupMap[$e->age_group ?? ''] ?? $e->age_group ?? '—';
            $row['usage_area'] = $usageAreaMap[$e->usage_area ?? ''] ?? $e->usage_area ?? '—';
            $row['km_travelled_daily'] = $kmTravelledMap[$e->km_travelled_daily ?? ''] ?? $e->km_travelled_daily ?? '—';
            $row['application_type'] = $appTypeMap[$e->application_type ?? ''] ?? $e->application_type ?? '—';
            $row['application'] = $appMap[$e->application ?? ''] ?? $e->application ?? '—';
            $row['has_ev'] = $e->has_ev ?? '—';
            $row['purchase_type'] = $purcTypeMap[strtoupper(trim((string) ($e->purchase_type ?? '')))] ?? $e->purchase_type ?? '—';
            $row['purchase_type_crm'] = $purcTypeMap[strtoupper(trim((string) ($e->purchase_type_crm ?? '')))] ?? $e->purchase_type_crm ?? '—';
            $row['consid_brand'] = $e->consid_brand ?? $e->consider_make ?? '—';
            $row['consid_model'] = $e->consid_model ?? $e->consider_model ?? '—';
            $row['consid_variant'] = $e->consid_variant ?? $e->consider_variant ?? '—';
            $row['expected_price'] = $e->expected_price ?? '—';
            $row['offered_price'] = $e->offered_price ?? '—';
            $row['exchange_bonus'] = $e->exchange_bonus ?? '—';
            $row['price_gap'] = ($e->expected_price || $e->offered_price || $e->exchange_bonus) ? (($e->expected_price ?? 0) - ($e->offered_price ?? 0) - ($e->exchange_bonus ?? 0)) : '—';
            $row['fin_mode'] = $finModeMap[strtoupper(trim((string) ($e->fin_mode ?? '')))] ?? $e->fin_mode ?? '—';
            $row['financier_name'] = $finMap[$e->financier] ?? $e->financier ?? '—';
            $row['loan_status'] = $e->loan_status ?? '—';

            $row['fup_type'] = $fupTypesMap[$e->followup_type] ?? $e->followup_type ?? '—';
            $row['followup_type'] = $fupTypesMap[$e->followup_type] ?? $e->followup_type ?? '—';
            $row['followup_date'] = $this->formatDate($e->followup_date, 'd-M-Y');
            $row['followup_time'] = $e->followup_time ?? '—';
            $row['recent_planned_followup_date'] = trim($this->formatDate($e->followup_date, 'd-M-Y').' '.($e->followup_time ?? '')) ?: '—';
            $row['recent_actual_followup_date'] = $this->formatDate($e->recent_actual_followup_date, 'd-M-Y H:i');
            $row['call_duration'] = $e->actual_fup_duration ?? $e->call_duration ?? '—';
            $row['deviation_stage'] = $deviationStageMap[$e->deviation_stage ?? ''] ?? $e->deviation_stage ?? '—';
            $row['remarks'] = $e->recent_fup_remarks ?? $e->remarks ?? '—';
            $row['followup_remarks_type'] = $e->recent_fup_remarks_type ?? '—';
            $row['comments'] = $e->recent_fup_comments ?? '—';
            $row['stage'] = $enqStageMap[$e->stage ?? ''] ?? $e->stage ?? '—';
            $row['td_count'] = $e->test_drive_count ?? '—';
            $row['test_drive_no'] = $e->test_drive_no ?? $e->oem_test_drive_no ?? '—';
            $row['td_date'] = $this->formatDate($e->td_date, 'd-M-Y');
            $row['lost_reason'] = $lostReasonMap[$e->lost_reason ?? ''] ?? $e->lost_reason ?? '—';
            $row['lost_sub_reason'] = $lostSubReasonMap[$e->lost_sub_reason ?? ''] ?? $e->lost_sub_reason ?? '—';
            $row['lost_detail_reason'] = $e->lost_detail_reason ?? '—';
            $row['lost_remarks'] = $e->lost_remarks ?? '—';

            // Direct CRE mapping to exact AG-Grid columns
            $row['cre_fup_count'] = $creFup->cre_fup_count ?? '—';
            $row['cre_planned_fup_date'] = $creFup ? $this->formatDate($creFup->cre_planned_fup_date, 'd-M-Y') : '—';
            $row['cre_actual_fup_date'] = $creFup ? $this->formatDate($creFup->cre_actual_fup_date, 'd-M-Y H:i') : '—';
            $row['cre_fup_call_duration'] = $creFup->cre_fup_call_duration ?? '—';
            $row['cre_fup_deviation_stage'] = $deviationStageMap[$creFup->cre_fup_deviation_stage ?? ''] ?? $creFup->cre_fup_deviation_stage ?? '—';
            $row['cre_enq_stage'] = $enqStageMap[$creFup->cre_enq_stage ?? ''] ?? $creFup->cre_enq_stage ?? '—';
            $row['cre_customer_stage'] = $custStageMap[$creFup->cre_customer_stage ?? ''] ?? $creFup->cre_customer_stage ?? '—';
            $row['cre_fup_remarks'] = $creFup->cre_fup_remarks ?? '—';
            $row['cre_next_fup_date'] = $creFup ? $this->formatDate($creFup->cre_next_fup_date, 'd-M-Y H:i') : '—';

            $row['cre_lost_reason'] = $lostReasonMap[$e->cre_lost_reason ?? ''] ?? ($e->cre_lost_reason ?? '—');
            $row['cre_lost_sub_reason'] = $lostSubReasonMap[$e->cre_lost_sub_reason ?? ''] ?? ($e->cre_lost_sub_reason ?? '—');
        }

        if ($type === 'reference') {
            $row['referee_name'] = $e->referee_name ?? '—';
            $row['referee_phone'] = $e->referee_phone ?? '—';
            $row['referred_by'] = $referredByMap[strtoupper(trim((string) ($e->referred_by ?? '')))] ?? $e->referred_by ?? '—';
            $row['name'] = $e->name ?? '—';
        } elseif ($type === 'virtual') {
            $row['virtual_no'] = $e->virtual_no ?? '—';
            $row['call_date_and_time'] = $this->formatDate($e->virtual_call_date, 'd-M-Y H:i');
            $row['call_date'] = $this->formatDate($e->virtual_call_date, 'd-M-Y');
            $row['call_nature'] = $e->call_nature ?? '—';
            $row['call_duration'] = $e->call_duration ?? $e->virtual_call_duration ?? ($row['call_duration'] ?? '—');
            $row['remarks'] = $e->remarks ?? ($row['remarks'] ?? '—');
        } elseif ($type === 'whatsapp') {
            $row['campaign_id'] = $e->wapp_campaign_id ?? '—';   // DEC-271
            $row['campaign_name'] = $e->wapp_campaign_name ?? '—';
            $row['campaign_date'] = $this->formatDate($e->wapp_campaign_date, 'd-M-Y');
            $row['campaign_segment'] = $e->wapp_campaign_segment ?? '—';
            $row['campaign_model'] = $e->wapp_campaign_model ?? '—';
            $row['name'] = $e->name ?? '—';
        }

        return $row;
    }

    /** AG Grid column definitions for list shape `$type`, with the pinned Action column. */
    public function getColumns($type)
    {

        $actionColumn = [
            'field' => 'action',
            'headerName' => 'Action',
            'pinned' => 'right',
            'sortable' => false,
            'filter' => false,
            'suppressSizeToFit' => true,
            'cellClass' => 'text-center p-0 action-cell',
        ];

        $commonEnd = [
            $actionColumn,
        ];

        if ($type === 'reference') {
            return [
                ['field' => 'serial_no', 'headerName' => 'S.No.'],
                ['field' => 'x8_enquiry_date', 'headerName' => 'Lead Date & Time'],
                ['field' => 'referred_by', 'headerName' => 'Referee Type'],
                ['field' => 'referee_name', 'headerName' => 'Referee Name'],
                ['field' => 'referee_phone', 'headerName' => 'Referee Contact No.'],
                ['field' => 'name', 'headerName' => 'Customer Name'],
                ['field' => 'mobile', 'headerName' => 'Customer Contact No.'],
                ['field' => 'model_name', 'headerName' => 'Model'],
                ['field' => 'variant_name', 'headerName' => 'Variant'],
                ['field' => 'color_name', 'headerName' => 'Color'],
                ['field' => 'pincode', 'headerName' => 'Pin Code'],
                ['field' => 'vpo', 'headerName' => 'VPO'],
                ['field' => 'tehsil', 'headerName' => 'Tehsil'],
                ['field' => 'district', 'headerName' => 'District'],
                ['field' => 'x8_sc_code', 'headerName' => 'X8 Assigned SC'],
                ['field' => 'x8_sc_mile_id', 'headerName' => 'X8 Assigned SC Mile ID'],
                ['field' => 'x8_sc_branch', 'headerName' => 'X8 Assigned SC Branch'],
                ['field' => 'x8_sc_location', 'headerName' => 'X8 Assigned SC Location'],
                ['field' => 'oem_enquiry_no', 'headerName' => 'OEM Enquiry No.'],
                $actionColumn,
            ];
        }

        if ($type === 'virtual') {
            return [
                ['field' => 'serial_no', 'headerName' => 'S.No.'],
                ['field' => 'virtual_no', 'headerName' => 'Virtual Number'],
                ['field' => 'call_date', 'headerName' => 'Call Date'],
                ['field' => 'call_duration', 'headerName' => 'Call Duration'],
                ['field' => 'call_nature', 'headerName' => 'Call Nature'],
                ['field' => 'mobile', 'headerName' => 'Contact No.'],
                ['field' => 'alternate_mobile', 'headerName' => 'Alternate Contact No.'],
                ['field' => 'pincode', 'headerName' => 'Pin Code'],
                ['field' => 'vpo', 'headerName' => 'VPO'],
                ['field' => 'tehsil', 'headerName' => 'Tehsil'],
                ['field' => 'district', 'headerName' => 'District'],
                ['field' => 'x8_sc_code', 'headerName' => 'X8 Assigned SC'],
                ['field' => 'x8_sc_mile_id', 'headerName' => 'X8 Assigned SC Mile ID'],
                ['field' => 'x8_sc_branch', 'headerName' => 'X8 Assigned SC Branch'],
                ['field' => 'x8_sc_location', 'headerName' => 'X8 Assigned SC Location'],
                ['field' => 'oem_enquiry_no', 'headerName' => 'OEM Enquiry No.'],
                $actionColumn,
            ];
        }

        if ($type === 'otf') {
            return [
                ['field' => 'serial_no', 'headerName' => 'S.No.', 'width' => 80, 'pinned' => 'left'],
                ['field' => 'booking_no', 'headerName' => 'Booking Number', 'width' => 150, 'pinned' => 'left'],
                ['field' => 'booking_date', 'headerName' => 'Booking Date', 'width' => 130],
                ['field' => 'sc_name', 'headerName' => 'SC Code', 'width' => 120],
                ['field' => 'booking_status', 'headerName' => 'Booking Status', 'width' => 130],
                ['field' => 'cancellation_date', 'headerName' => 'Booking Cancellation Date', 'width' => 160],
                ['field' => 'segment', 'headerName' => 'Segment', 'width' => 120],
                ['field' => 'model', 'headerName' => 'Model', 'width' => 140],
                ['field' => 'variant', 'headerName' => 'Variant', 'width' => 160],
                ['field' => 'color', 'headerName' => 'Color', 'width' => 130],
                ['field' => 'oem_model_code', 'headerName' => 'OEM Model Code', 'width' => 160],
                ['field' => 'customer_code', 'headerName' => 'Booking Customer Code', 'width' => 160],
                ['field' => 'customer_name', 'headerName' => 'Booking Customer Name', 'width' => 200],
                ['field' => 'customer_address', 'headerName' => 'Booking Customer Address', 'width' => 250],
                ['field' => 'customer_city', 'headerName' => 'Booking Customer City', 'width' => 150],
                ['field' => 'customer_tehsil', 'headerName' => 'Booking Customer Tehsil', 'width' => 150],
                ['field' => 'customer_district', 'headerName' => 'Booking Customer District', 'width' => 150],
                ['field' => 'pan_number', 'headerName' => 'Billing Customer PAN Number', 'width' => 160],
                ['field' => 'tan_number', 'headerName' => 'Billing Customer TAN Number', 'width' => 160],
                ['field' => 'aadhaar_number', 'headerName' => 'Billing Customer Aadhaar Number', 'width' => 180],
                ['field' => 'invoice_no', 'headerName' => 'Invoice No.', 'width' => 150],
                ['field' => 'evaluation_id', 'headerName' => 'Evaluation ID', 'width' => 150],
                ['field' => 'so_number', 'headerName' => 'SO Number', 'width' => 150],
                ['field' => 'otf_number', 'headerName' => 'OTF Number', 'width' => 160],
                [
                    'field' => 'action',
                    'headerName' => 'Action',
                    'pinned' => 'right',
                    'sortable' => false,
                    'filter' => false,
                    'suppressSizeToFit' => true,
                    'cellRenderer' => 'htmlRenderer',
                    'cellClass' => 'text-center p-0 action-cell',
                ],
            ];
        }

        if ($type === 'hyperlocal') {
            return array_merge([
                ['field' => 'serial_no', 'headerName' => 'S.No.', 'width' => 80, 'pinned' => 'left'],
                ['field' => 'lead_id', 'headerName' => 'Leads-ID', 'width' => 120],
                ['field' => 'name', 'headerName' => 'Name', 'width' => 180],
                ['field' => 'email', 'headerName' => 'Email', 'width' => 200],
                ['field' => 'phone_number', 'headerName' => 'Phone-Number', 'width' => 150],
                ['field' => 'call_start_time', 'headerName' => 'Call-Start-Time', 'width' => 180, 'type' => 'date'],
                ['field' => 'call_end_time', 'headerName' => 'Call-End-Time', 'width' => 180, 'type' => 'date'],
                ['field' => 'call_recording_url', 'headerName' => 'Call-Recording-URL', 'width' => 250],
                ['field' => 'call_duration', 'headerName' => 'Call-Duration-in-Seconds', 'width' => 180, 'type' => 'number'],
                ['field' => 'call_status', 'headerName' => 'Call-Status', 'width' => 150],
                ['field' => 'call_type', 'headerName' => 'Call-Type', 'width' => 150],
                ['field' => 'notes', 'headerName' => 'Notes', 'width' => 250],
                ['field' => 'lead_status', 'headerName' => 'Lead-Status', 'width' => 150],
                ['field' => 'multi_visit', 'headerName' => 'Multi-Visit', 'width' => 130],
                ['field' => 'lead_intent', 'headerName' => 'Lead-Intent', 'width' => 150],
                ['field' => 'lead_type', 'headerName' => 'Lead-Type', 'width' => 150],
                ['field' => 'lead_for', 'headerName' => 'Lead-For', 'width' => 150],
                ['field' => 'medium', 'headerName' => 'Medium', 'width' => 150],
                ['field' => 'source', 'headerName' => 'Source', 'width' => 150],
                ['field' => 'client_crm_status', 'headerName' => 'Client-CRM-Status', 'width' => 180],
                ['field' => 'client_crm_message', 'headerName' => 'Client-CRM-Message', 'width' => 250],
                ['field' => 'enquiry_status', 'headerName' => 'Enquiry-Status', 'width' => 150],
                ['field' => 'enquiry_date', 'headerName' => 'Enquiry-Date', 'width' => 150, 'type' => 'date'],
                ['field' => 'model', 'headerName' => 'Model', 'width' => 180],
                ['field' => 'dealer_code', 'headerName' => 'Dealer-Code', 'width' => 150],
            ], $commonEnd);
        }

        if ($type === 'whatsapp') {
            return [
                ['field' => 'serial_no', 'headerName' => 'S.No.'],
                ['field' => 'x8_enquiry_date', 'headerName' => 'Lead Date & Time'],
                ['field' => 'campaign_id', 'headerName' => 'Whatsapp Campaign ID'],   // DEC-271
                ['field' => 'campaign_name', 'headerName' => 'Whatsapp Campaign Name'],
                ['field' => 'campaign_date', 'headerName' => 'Whatsapp Campaign Date'],
                ['field' => 'campaign_segment', 'headerName' => 'Whatsapp Campaign Segment'],
                ['field' => 'campaign_model', 'headerName' => 'Whatsapp Campaign Model'],
                ['field' => 'name', 'headerName' => 'Customer Name'],
                ['field' => 'mobile', 'headerName' => 'Customer Contact No.'],
                ['field' => 'model_name', 'headerName' => 'Model'],
                ['field' => 'variant_name', 'headerName' => 'Variant'],
                ['field' => 'pincode', 'headerName' => 'Pin Code'],
                ['field' => 'vpo', 'headerName' => 'VPO'],
                ['field' => 'tehsil', 'headerName' => 'Tehsil'],
                ['field' => 'district', 'headerName' => 'District'],
                ['field' => 'x8_sc_code', 'headerName' => 'X8 Assigned SC'],
                ['field' => 'x8_sc_mile_id', 'headerName' => 'X8 Assigned SC Mile ID'],
                ['field' => 'x8_sc_branch', 'headerName' => 'X8 Assigned SC Branch'],
                ['field' => 'x8_sc_location', 'headerName' => 'X8 Assigned SC Location'],
                ['field' => 'oem_enquiry_no', 'headerName' => 'OEM Enquiry No.'],
                $actionColumn,
            ];
        }

        $baseCols = [
            ['field' => 'serial_no', 'headerName' => 'S.No.'],
            ['field' => 'x8_enquiry_no', 'headerName' => 'X8 Enquiry No.'],
            ['field' => 'x8_enquiry_date', 'headerName' => 'X8 Enquiry Date'],
            ['field' => 'x8_enquiry_assign_date', 'headerName' => 'X8 Enquiry Assign Date'],
            ['field' => 'oem_enquiry_no', 'headerName' => 'OEM Enquiry No.'],
            ['field' => 'oem_enquiry_date', 'headerName' => 'OEM Enquiry Date'],
            ['field' => 'oem_enquiry_assign_date', 'headerName' => 'OEM Enquiry Assign Date'],
            ['field' => 'oem_quick_enquiry_no', 'headerName' => 'OEM Quick Enquiry No.'],
            ['field' => 'oem_quick_enquiry_date', 'headerName' => 'OEM Quick Enquiry Date'],
            ['field' => 'oem_quick_enquiry_assign_date', 'headerName' => 'OEM Quick Enquiry Assign Date'],
            // ['field' => 'x8_enq_source', 'headerName' => 'X8 Enquiry Source'],
            ['field' => 'enquiry_type', 'headerName' => 'OEM Enquiry Type'],
            ['field' => 'source_code', 'headerName' => 'OEM Enquiry Source'],
            ['field' => 'sub_source', 'headerName' => 'OEM Enquiry Sub Source'],
            ['field' => 'likely_purchase_date', 'headerName' => 'Likely Purchase In Days'],
            ['field' => 'x8_quotation_no', 'headerName' => 'X8 Quotation No.'],
            ['field' => 'x8_quotation_date', 'headerName' => 'X8 Quotation Date'],
            ['field' => 'oem_booking_no', 'headerName' => 'OEM Booking No.'],
            ['field' => 'oem_booking_date', 'headerName' => 'OEM Booking Date'],
            ['field' => 'oem_otf_no', 'headerName' => 'OEM OTF No.'],
            ['field' => 'x8_booking_no', 'headerName' => 'X8 Booking No.'],
            ['field' => 'x8_booking_date', 'headerName' => 'X8 Booking Date'],
        ];

        $midCols = [
            ['field' => 'segment_name', 'headerName' => 'Segment'],
            ['field' => 'model_name', 'headerName' => 'Model'],
            ['field' => 'variant_name', 'headerName' => 'Variant'],
            ['field' => 'color_name', 'headerName' => 'Color'],
            ['field' => 'fuel_type', 'headerName' => 'Fuel Type'],
            ['field' => 'transmission', 'headerName' => 'Transmission'],
            ['field' => 'drivetrain', 'headerName' => 'Drivetrain'],
            ['field' => 'seating', 'headerName' => 'Seating'],
            ['field' => 'usage_area', 'headerName' => 'Usage Area'],
            ['field' => 'km_travelled_daily', 'headerName' => 'KM Travelled Daily'],
            ['field' => 'application_type', 'headerName' => 'Application Type'],
            ['field' => 'application', 'headerName' => 'Application'],
            ['field' => 'has_ev', 'headerName' => 'Has EV?'],
            ['field' => 'name', 'headerName' => 'Customer Name'],
            ['field' => 'care_of_type', 'headerName' => 'Care Of'],
            ['field' => 'care_of', 'headerName' => 'Care Of Name'],
            ['field' => 'mobile', 'headerName' => 'Contact No.'],
            ['field' => 'alternate_mobile', 'headerName' => 'Alternate Contact No.'],
            ['field' => 'email', 'headerName' => 'Email'],
            ['field' => 'gender', 'headerName' => 'Gender'],
            ['field' => 'pincode', 'headerName' => 'Pincode'],
            ['field' => 'territory', 'headerName' => 'Territory'],
            ['field' => 'tehsil', 'headerName' => 'Tehsil'],
            ['field' => 'district', 'headerName' => 'District'],
            ['field' => 'city', 'headerName' => 'State'],
            ['field' => 'address', 'headerName' => 'Address'],
            ['field' => 'purchase_type', 'headerName' => 'Purchase Type'],
            ['field' => 'purchase_type_crm', 'headerName' => 'Purchase Type (CRE)'],
            ['field' => 'expected_price', 'headerName' => 'Expected Price'],
            ['field' => 'offered_price', 'headerName' => 'Offered Price'],
            ['field' => 'exchange_bonus', 'headerName' => 'Exchange Bonus'],
            ['field' => 'price_gap', 'headerName' => 'Price Gap'],
            ['field' => 'fin_mode', 'headerName' => 'Finance Mode'],
            ['field' => 'financier_name', 'headerName' => 'Financier'],
            ['field' => 'loan_status', 'headerName' => 'Loan Status'],
            ['field' => 'x8_sc_code', 'headerName' => 'X8 Assigned SC'],
            ['field' => 'x8_sc_mile_id', 'headerName' => 'X8 Assigned SC Mile ID'],
            ['field' => 'x8_sc_branch', 'headerName' => 'X8 Assigned SC Branch'],
            ['field' => 'x8_sc_location', 'headerName' => 'X8 Assigned SC Location'],
            ['field' => 'sc_name', 'headerName' => 'OEM Assigned SC'],
            ['field' => 'sc_mile_id', 'headerName' => 'OEM Assigned SC Mile ID'],
            ['field' => 'oem_sc_branch', 'headerName' => 'OEM Assigned SC Branch'],
            ['field' => 'oem_sc_location', 'headerName' => 'OEM Assigned SC Location'],
            ['field' => 'occupation_type', 'headerName' => 'Occupation Type'],
            ['field' => 'customer_type', 'headerName' => 'Customer Type'],
            ['field' => 'occupation_sub_type', 'headerName' => 'Occupation Sub Type'],
            ['field' => 'company_name', 'headerName' => 'Company Name'],
            ['field' => 'dob', 'headerName' => 'D.O.B.'],
            ['field' => 'marital_status', 'headerName' => 'Marital Status'],
            ['field' => 'marriage_date', 'headerName' => 'Marriage Date'],
            ['field' => 'age_group', 'headerName' => 'Age Group'],
            ['field' => 'consid_brand', 'headerName' => 'Consideration Make'],
            ['field' => 'consid_model', 'headerName' => 'Consideration Model'],
            ['field' => 'consid_variant', 'headerName' => 'Consideration Variant'],
            ['field' => 'fup_count', 'headerName' => 'FUP Count'],
            ['field' => 'followup_type', 'headerName' => 'FUP Type'],
            ['field' => 'recent_planned_followup_date', 'headerName' => 'Planned FUP Date & Time'],
            ['field' => 'recent_actual_followup_date', 'headerName' => 'Actual FUP Date & Time'],
            ['field' => 'call_duration', 'headerName' => 'FUP Call Duration'],
            ['field' => 'deviation_stage', 'headerName' => 'FUP Deviation Stage'],
            ['field' => 'remarks', 'headerName' => 'FUP Remarks'],
            ['field' => 'followup_remarks_type', 'headerName' => 'FUP Remarks Type'],
            ['field' => 'comments', 'headerName' => 'FUP Comments'],
            ['field' => 'stage', 'headerName' => 'Enquiry Stage'],
            ['field' => 'td_count', 'headerName' => 'Test Drive Count'],
            ['field' => 'test_drive_no', 'headerName' => 'Test Drive No.'],
            ['field' => 'td_date', 'headerName' => 'Test Drive Date'],
            ['field' => 'lost_reason', 'headerName' => 'Lost Reason'],
            ['field' => 'lost_sub_reason', 'headerName' => 'Lost Sub Reason'],
            ['field' => 'lost_detail_reason', 'headerName' => 'Lost Detail Reason'],
            ['field' => 'lost_remarks', 'headerName' => 'Lost Remarks'],
            ['field' => 'cre_fup_count', 'headerName' => 'CRE FUP Count'],
            ['field' => 'cre_planned_fup_date', 'headerName' => 'CRE Planned FUP Date & Time'],
            ['field' => 'cre_actual_fup_date', 'headerName' => 'CRE Actual FUP Date & Time'],
            ['field' => 'cre_fup_call_duration', 'headerName' => 'CRE FUP Call Duration'],
            ['field' => 'cre_fup_deviation_stage', 'headerName' => 'CRE FUP Deviation Stage'],
            ['field' => 'cre_enq_stage', 'headerName' => 'CRE Enquiry Satge'],
            ['field' => 'cre_customer_stage', 'headerName' => 'CRE Customer Stage'],
            ['field' => 'cre_fup_remarks', 'headerName' => 'CRE FUP Remarks'],
            ['field' => 'cre_next_fup_date', 'headerName' => 'CRE Next FUP Date'],
        ];

        return array_merge($baseCols, $midCols, $commonEnd);
    }

    /**
     * Fields the enquiry lists show by default (passed to the grid as `defaultColumns`).
     *
     * @return list<string>
     */
    public function getDefaultColumns(): array
    {
        return [
            'serial_no',
            'x8_enquiry_no',
            'x8_enquiry_date',
            'oem_enquiry_no',
            'oem_quick_enquiry_no',
            'source_code',
            'sub_source',
            'x8_quotation_no',
            'oem_booking_no',
            'x8_booking_no',
            'model_name',
            'variant_name',
            'color_name',
            'fuel_type',
            'transmission',
            'drivetrain',
            'seating',
            'name',
            'mobile',
            'alternate_mobile',
            'tehsil',
            'district',
            'purchase_type',
            'purchase_type_crm',
            'expected_price',
            'price_gap',
            'fin_mode',
            'x8_sc_code',
            'sc_name',
            'dob',
            'marital_status',
            'consid_brand',
            'consid_model',
            'consid_variant',
            'recent_planned_followup_date',
            'deviation_stage',
            'stage',
            'td_count',
            'td_date',
            'cre_planned_fup_date',
            'cre_next_fup_date',
            'cre_enq_stage',
            'cre_customer_stage',
            'action',
        ];
    }

    /** Quick search on the enquiry lists (an XENQ reference, numbers, names — `LIKE %text%`); no-op for empty text. */
    public function applyEnquirySearch($query, string $searchText): void
    {
        if ($searchText === '') {
            return;
        }

        $like = "%{$searchText}%";
        $xenqId = $this->enquiryRef->fromReference($searchText);
        $isXenq = $xenqId !== null && str_starts_with(strtoupper(trim($searchText)), 'XENQ-');

        $tableName = $query->getModel()->getTable();

        // Cache and filter only text/string columns to avoid scanning dates, IDs, and numbers
        $tableColumns = Cache::remember('text_columns_'.$tableName, 3600, function () use ($tableName) {
            $columns = Schema::getColumnListing($tableName);

            // Exclude IDs, timestamps, and numeric fields that ruin 'LIKE' performance
            $excluded = ['id', 'created_at', 'updated_at', 'deleted_at', 'cne', 'fup_count', 'test_drive_count'];

            return array_diff($columns, $excluded);
        });

        $query->where(function ($q) use ($like, $xenqId, $isXenq, $tableColumns, $tableName) {
            if ($isXenq && $xenqId) {
                $q->where($tableName.'.id', $xenqId);
            } else {
                $q->where(function ($sub) use ($tableColumns, $tableName, $like) {
                    foreach ($tableColumns as $index => $column) {
                        if ($index === 0) {
                            $sub->where($tableName.'.'.$column, 'like', $like);
                        } else {
                            $sub->orWhere($tableName.'.'.$column, 'like', $like);
                        }
                    }
                });

                // Search relationships
                $q->orWhereHas('model', fn ($q2) => $q2->where('name', 'like', $like))
                    ->orWhereHas('segment', fn ($q2) => $q2->where('name', 'like', $like))
                    ->orWhereHas('color', fn ($q2) => $q2->where('name', 'like', $like))
                    ->orWhereHas('variant', fn ($q2) => $q2->where('display_name', 'like', $like)
                        ->orWhere('custom_name', 'like', $like)
                        ->orWhere('oem_name', 'like', $like));
            }
        });
    }

    /**
     * AG Grid sort model → `orderBy` on the enquiry lists (whitelisted columns only); latest `updated_at` first when none applies.
     *
     * @param  list<array{colId?: string, sort?: string}>  $sortModel
     */
    public function applyEnquirySort($query, array $sortModel): void
    {
        $cols = ['enquiry_no', 'enquiry_type', 'sub_source', 'person_code', 'name', 'mobile', 'email', 'occupation_type', 'customer_type', 'company_name', 'gender', 'dob', 'marital_status', 'city', 'district', 'purchase_type', 'created_at', 'updated_at'];
        $sortApplied = false;

        foreach ($sortModel as $sort) {
            $colId = $sort['colId'] ?? null;
            if ($colId && in_array($colId, $cols, true)) {
                $query->orderBy($colId, strtolower($sort['sort'] ?? 'asc') === 'desc' ? 'desc' : 'asc');
                $sortApplied = true;
            }
        }
        if (! $sortApplied) {
            $query->orderByDesc('updated_at');
        }
    }

    /**
     * AG Grid filter model → conditions on the enquiry lists.
     *
     * @param  array<string, mixed>  $filterModel
     */
    public function applyEnquiryFilter($query, array $filterModel): void
    {
        if (empty($filterModel)) {
            return;
        }

        foreach ($filterModel as $field => $condition) {
            if (! is_array($condition)) {
                continue;
            }

            if (isset(self::FILTER_CODE_COLUMN_MAP[$field])) {
                $map = self::FILTER_CODE_COLUMN_MAP[$field];
                $query->where(function ($q) use ($map, $condition) {
                    $q->where(function ($q2) use ($map, $condition) {
                        $q2->whereNotNull($map['code'])->where($map['code'], '!=', '')
                            ->whereHas($map['relation'], function ($q3) use ($map, $condition) {
                                $this->applyFilterConditionAnyColumn($q3, $map['relCols'], $condition);
                            });
                    })->orWhere(function ($q2) use ($map, $condition) {
                        $q2->where(function ($q3) use ($map) {
                            $q3->whereNull($map['code'])->orWhere($map['code'], '');
                        });
                        $this->applyFilterCondition($q2, $map['rawCol'], $condition);
                    });
                });

                continue;
            }

            $column = array_key_exists($field, self::FILTER_FIELD_MAP) ? self::FILTER_FIELD_MAP[$field] : $field;
            if ($column === null) {
                continue;
            }
            $this->applyFilterCondition($query, $column, $condition);
        }
    }

    /**
     * One filter condition matched against any of `$columns` (OR across the columns).
     *
     * @param  list<string>  $columns
     * @param  array<string, mixed>  $condition
     */
    public function applyFilterConditionAnyColumn($query, array $columns, array $condition): void
    {
        $query->where(function ($q) use ($columns, $condition) {
            foreach ($columns as $col) {
                $q->orWhere(function ($q2) use ($col, $condition) {
                    $this->applyFilterCondition($q2, $col, $condition);
                });
            }
        });
    }

    /**
     * One AG Grid filter condition on a column (text / number / date / set); a combined condition (`conditions` +
     * `operator` AND / OR) recurses into its parts.
     *
     * @param  array<string, mixed>  $condition
     */
    public function applyFilterCondition($query, string $column, array $condition): void
    {
        if (isset($condition['conditions']) && is_array($condition['conditions'])) {
            $operator = strtoupper($condition['operator'] ?? 'AND') === 'OR' ? 'orWhere' : 'where';
            $query->where(function ($q) use ($column, $condition, $operator) {
                foreach ($condition['conditions'] as $sub) {
                    $q->{$operator}(function ($q2) use ($column, $sub) {
                        $this->applyFilterCondition($q2, $column, $sub);
                    });
                }
            });

            return;
        }

        $type = $condition['type'] ?? 'contains';
        $value = $condition['filter'] ?? null;

        switch ($type) {
            case 'equals':
                $query->where($column, $value);
                break;
            case 'notEqual':
                $query->where($column, '!=', $value);
                break;
            case 'startsWith':
                $query->where($column, 'like', "{$value}%");
                break;
            case 'endsWith':
                $query->where($column, 'like', "%{$value}");
                break;
            case 'blank':
                $query->where(function ($q) use ($column) {
                    $q->whereNull($column)->orWhere($column, '');
                });
                break;
            case 'notBlank':
                $query->whereNotNull($column)->where($column, '!=', '');
                break;
            case 'contains':
            default:
                if ($value !== null && $value !== '') {
                    $query->where($column, 'like', "%{$value}%");
                }
                break;
        }
    }

    /**
     * Get quotation IDs for a batch of enquiry IDs.
     * Returns [enquiry_id => quotation_id, ...]
     */
    public function getExistingQuotations(array $enquiryIds): array
    {
        if (empty($enquiryIds)) {
            return [];
        }

        // Fetch the latest quotation per enquiry (most recent revision)
        $quotations = Quotation::whereIn('enquiry_no', $enquiryIds)
            ->orderByDesc('id')
            ->get(['id', 'enquiry_no']);

        $map = [];
        foreach ($quotations as $q) {
            // Keep only the first (latest) quotation per enquiry
            if (! isset($map[$q->enquiry_no])) {
                $map[$q->enquiry_no] = $q->id;
            }
        }

        return $map;
    }
}
