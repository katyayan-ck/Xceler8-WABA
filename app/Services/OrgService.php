<?php

namespace App\Services;

use App\Models\Admin\Branch;
use App\Models\Admin\Department;
use App\Models\Admin\Division;
use App\Models\Admin\Location;
use App\Models\Admin\Person;
use App\Models\Admin\PinCodes;
use App\Models\Admin\Vertical;
use App\Models\CRM\Enquiry;
use App\Models\Module\Booking\Xl_DSA_Master;
use App\Models\User;
use App\Models\Utilities\KeyValue\Keyvalue;
use App\Models\Utilities\KeyValue\KeywordMaster;
use App\Models\Vehicle\Segment;
use App\Models\Vehicle\SubSegment;
use App\Models\Vehicle\Variant;
use App\Models\Vehicle\VehicleModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Cached org and vehicle look-ups (branches, departments, users by designation…, names by code) — the read path for org data.
 */
class OrgService
{
    // ── Private Helpers ──────────────────────────────────────────────────

    private static function userQuery(array $filters = [])
    {
        return User::query()
            ->when(
                $filters['dept_code'] ?? null,
                fn ($q, $v) => $q->whereHas('employee', fn ($e) => $e->where('primary_dept_code', $v))
            )
            ->when(
                $filters['div_code'] ?? null,
                fn ($q, $v) => $q->whereHas('employee', fn ($e) => $e->where('primary_div_code', $v))
            )
            ->when(
                $filters['desig_code'] ?? null,
                fn ($q, $v) => $q->whereHas('employee', fn ($e) => $e->where('designation_code', $v))
            )
            ->when(
                isset($filters['branch_code']) && $filters['branch_code'] !== 'ALL',
                // Employee branch pivot tables don't exist; filter on the primary branch,
                // like the dept/div filters above.
                fn ($q) => $q->whereHas('employee', fn ($e) => $e->where('primary_branch_code', $filters['branch_code']))
            )
            ->select('id', 'username', 'employee_code')
            ->get();
    }

    private static function formatUsers($users): array
    {
        return $users->mapWithKeys(fn ($u) => [
            $u->id => $u->employee_code
                ? "{$u->username} ({$u->employee_code})"
                : $u->username,
        ])->toArray();
    }

    private const CACHE_TTL = 3600;

    /** @var array<string, mixed> per-request memo of repeated look-ups (W7: grids called them once per row) */
    private static array $memo = [];

    /** Forget the per-request memo (queue workers call this before every job; keyword-value writes after saving). */
    public static function flushMemo(): void
    {
        self::$memo = [];
    }

    /** Remember a look-up for the rest of the request (null results included). */
    private static function memo(string $key, \Closure $resolve): mixed
    {
        if (! array_key_exists($key, self::$memo)) {
            self::$memo[$key] = $resolve();
        }

        return self::$memo[$key];
    }

    // ── Master Entities (code-based) ─────────────────────────────────────
    /** [code => name] of the branches, cached. */
    public static function branches(): array
    {
        // 3.7 U4: memoised for the request too — list screens look up a name per row (one cache query each before)
        return self::memo('org.branches', fn () => Cache::remember(
            'org.branches',
            self::CACHE_TTL,
            fn () => Branch::where('is_active', true)
                ->select('code', 'name')
                ->orderBy('name')
                ->pluck('name', 'code')
                ->toArray()
        ));
    }

    /** [code => name] of the locations, of one branch when given, cached. */
    public static function locations(?string $branchCode = null): array
    {
        $key = $branchCode ? "org.locations.{$branchCode}" : 'org.locations.all';

        // 3.7 U4: memoised for the request too — list screens look up a name per row (one cache query each before)
        return self::memo($key, fn () => Cache::remember(
            $key,
            self::CACHE_TTL,
            fn () => Location::where('is_active', true)
                ->when($branchCode, fn ($q) => $q->where('branch_code', $branchCode))
                ->select('code', 'name')
                ->orderBy('name')
                ->pluck('name', 'code')
                ->toArray()
        ));
    }

    /**
     * Active branches as full rows keyed by code (`id, code, name, short_name`), for dropdowns
     * that need more than the code => name map of branches() (DEC-060, replaced CommonHelper).
     *
     * @return array<string, array{id: int, code: string, name: string, short_name: ?string}>
     */
    public static function branchRows(): array
    {
        return Branch::where('is_active', true)
            ->select('id', 'code', 'name', 'short_name')
            ->orderBy('name')
            ->get()
            ->keyBy('code')
            ->toArray();
    }

    /**
     * Active locations as full rows, optionally of one branch (DEC-060).
     *
     * @return list<array<string, mixed>>
     */
    public static function locationRows(?string $branchCode = null): array
    {
        return Location::where('is_active', true)
            ->when($branchCode, fn ($q) => $q->where('branch_code', $branchCode))
            ->orderBy('name')
            ->get()
            ->toArray();
    }

    /**
     * Places (cities/districts) under a state in the pincode master (`bmpl_pincodes.parent`).
     *
     * @return Collection<int, PinCodes>
     */
    public static function locationsByState(int|string $stateId): Collection
    {
        return PinCodes::where('parent', $stateId)->get(['id', 'name']);
    }

    /**
     * Service branches for workshop screens: active locations flagged `is_workshop`, keyed by id
     * (DEC-060 — replaced XCommonHelper::getServiceBranch(), which read a non-existent column).
     *
     * @return array<int, array{id: int, name: string}>
     */
    public static function serviceBranches(): array
    {
        return Location::where('is_active', true)
            ->where('is_workshop', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->mapWithKeys(fn ($l) => [$l->id => ['id' => $l->id, 'name' => $l->name]])
            ->all();
    }

    /**
     * People picker for tasks / tickets (FRS §5.2 "team picker sourced from Org"): active users who
     * have an employee record, labelled "Name (Branch · Designation)", sorted by name.
     *
     * @return array<int, string> user id => label
     */
    /**
     * Who a user can report to (owner 05-10, user create / edit "Reporting to"): active users with an employee record,
     * keyed by employee code (the value `employee.reporting_manager_code` stores), labelled "Name (BRANCH · DESIG)".
     * Read live (only the user forms use it), so a new employee is pickable at once.
     *
     * @return array<string, string>
     */
    public static function managerOptions(): array
    {
        return User::query()->with(['person', 'employee'])->where('is_active', true)->whereNotNull('employee_code')->whereHas('employee')
            ->get(['id', 'username', 'person_code', 'employee_code'])
            ->mapWithKeys(function (User $u) {
                $context = implode(' · ', array_filter([$u->employee_code, $u->employee?->primary_branch_code, $u->employee?->designation_code]));

                return [(string) $u->employee_code => "{$u->display_name} ({$context})"];
            })
            ->sort()
            ->all();
    }

    /** [user id => name] of active users with an employee record — the people-picker list, cached. */
    public static function teamOptions(): array
    {
        return Cache::remember('org.team_options', self::CACHE_TTL, fn () => User::query()
            ->with(['person', 'employee'])
            ->where('is_active', true)
            ->whereHas('employee')
            ->get(['id', 'username', 'person_code', 'employee_code'])
            ->mapWithKeys(function (User $u) {
                $context = implode(' · ', array_filter([$u->employee?->primary_branch_code, $u->employee?->designation_code]));

                return [$u->id => $context === '' ? $u->display_name : "{$u->display_name} ({$context})"];
            })
            ->sort()
            ->all());
    }

    /** [code => name] of the departments, cached. */
    public static function departments(): array
    {
        // 3.7 U4: memoised for the request too — list screens look up a name per row (one cache query each before)
        return self::memo('org.departments', fn () => Cache::remember(
            'org.departments',
            self::CACHE_TTL,
            fn () => Department::where('is_active', true)
                ->select('code', 'name')
                ->orderBy('name')
                ->pluck('name', 'code')
                ->toArray()
        ));
    }

    /** [code => name] of the divisions, of one department when given, cached. */
    public static function divisions(?string $deptCode = null): array
    {
        $key = $deptCode ? "org.divisions.{$deptCode}" : 'org.divisions.all';

        // 3.7 U4: memoised for the request too — list screens look up a name per row (one cache query each before)
        return self::memo($key, fn () => Cache::remember(
            $key,
            self::CACHE_TTL,
            fn () => Division::where('is_active', true)
                ->when($deptCode, fn ($q) => $q->where('dept_code', $deptCode))
                ->select('code', 'name')
                ->orderBy('name')
                ->pluck('name', 'code')
                ->toArray()
        ));
    }

    /** [code => name] of the verticals, cached. */
    public static function verticals(): array
    {
        // 3.7 U4: memoised for the request too — list screens look up a name per row (one cache query each before)
        return self::memo('org.verticals', fn () => Cache::remember(
            'org.verticals',
            self::CACHE_TTL,
            fn () => Vertical::where('is_active', true)
                ->select('code', 'name')
                ->orderBy('name')
                ->pluck('name', 'code')
                ->toArray()
        ));
    }

    /** [code => name] of the vehicle segments, cached. */
    public static function segments(): array
    {
        return Cache::remember(
            'org.segments',
            self::CACHE_TTL,
            fn () => Segment::where('is_active', true)
                ->select('code', 'name')
                ->orderBy('name')
                ->pluck('name', 'code')
                ->toArray()
        );
    }

    /** [code => name] of the sub-segments, of one segment when given, cached. */
    public static function subSegments(?string $segmentCode = null): array
    {
        $key = $segmentCode ? "org.subsegments.{$segmentCode}" : 'org.subsegments.all';

        return Cache::remember(
            $key,
            self::CACHE_TTL,
            fn () => SubSegment::where('is_active', true)
                ->when($segmentCode, fn ($q) => $q->where('segment_code', $segmentCode))
                ->select('code', 'name')
                ->orderBy('name')
                ->pluck('name', 'code')
                ->toArray()
        );
    }

    /** [code => name] of the vehicle models, of one segment when given, cached. */
    public static function models(?string $segmentCode = null): array
    {
        $key = $segmentCode ? "org.models.{$segmentCode}" : 'org.models.all';

        return Cache::remember(
            $key,
            self::CACHE_TTL,
            fn () => VehicleModel::where('is_active', true)
                ->when($segmentCode, fn ($q) => $q->where('segment_code', $segmentCode))
                ->select('code', 'name')
                ->orderBy('name')
                ->pluck('name', 'code')
                ->toArray()
        );
    }

    // public static function variants(?string $modelCode = null): array
    // {
    //     $key = $modelCode ? "org.variants.{$modelCode}" : 'org.variants.all';
    //     return Cache::remember(
    //         $key,
    //         self::CACHE_TTL,
    //         fn() =>
    //         Variant::where('is_active', true)
    //             ->when($modelCode, fn($q) => $q->where('model_code', $modelCode))
    //             ->select('code', 'name')
    //             ->orderBy('name')
    //             ->pluck('name', 'code')
    //             ->toArray()
    //     );
    // }
    // public static function variants(?string $modelCode = null): array
    // {
    //     $key = $modelCode
    //         ? "org.variants.{$modelCode}"
    //         : 'org.variants.all';

    //     return Cache::remember(
    //         $key,
    //         self::CACHE_TTL,
    //         function () use ($modelCode) {

    //             return Variant::where('is_active', true)

    //                 ->when(
    //                     $modelCode,
    //                     fn ($q) => $q->where('model_code', $modelCode)
    //                 )

    //                 ->orderBy('display_name')

    //                 ->get()

    //                 ->mapWithKeys(function ($variant) {

    //                     return [

    //                         $variant->code => $variant->display_name
    //                             ?: $variant->custom_name
    //                             ?: $variant->oem_name,
    //                             ?: $variant->fuel_type_id,
    //                             ?: $variant->seating_capacity,
    //                             ?: $variant->transmission,
    //                             ?: $variant->drivetrain,

    //                     ];
    //                 })

    //                 ->toArray();
    //         }
    //     );
    // }

    /** [code => [name, fuel_type, …]] of the variants, of one model when given, cached. */
    public static function variants(?string $modelCode = null): array
    {
        $key = $modelCode
            ? "org.variants.{$modelCode}"
            : 'org.variants.all';

        return Cache::remember($key, self::CACHE_TTL, function () use ($modelCode) {

            return Variant::where('is_active', true)
                ->when($modelCode, fn ($q) => $q->where('model_code', $modelCode))
                ->orderBy('display_name')
                ->get()
                ->mapWithKeys(function ($variant) {

                    $transmission = self::getKeyValueById($variant->transmission);
                    $drivetrain = self::getKeyValueById($variant->drivetrain);
                    $seating = self::getKeyValueById($variant->seating_capacity);
                    $fuel = self::getKeyValueById($variant->fuel_type_id);

                    return [

                        $variant->code => [

                            'name' => $variant->display_name
                                ?: $variant->custom_name
                                ?: $variant->oem_name,

                            'fuel_type_id' => $variant->fuel_type_id,
                            'fuel_type' => $fuel?->value,

                            'transmission' => $variant->transmission,
                            'drivetrain' => $variant->drivetrain,
                            'seating' => $variant->seating_capacity,

                        ],

                    ];
                })
                ->toArray();
        });
    }

    /** [code => name] of the colours, of one variant when given, cached. */
    public static function colors(?string $variantCode = null): array
    {
        $key = $variantCode
            ? "org.colors.{$variantCode}"
            : 'org.colors.all';

        return Cache::remember(
            $key,
            self::CACHE_TTL,
            function () use ($variantCode) {

                return Variant::query()
                    ->where('is_active', 1)
                    ->whereNotNull('color_code')
                    ->where('color_code', '!=', '')

                    ->when(
                        $variantCode,
                        fn ($q) => $q->where('code', $variantCode)
                    )

                    ->distinct()
                    ->orderBy('color')
                    ->get(['color', 'color_code'])
                    ->mapWithKeys(fn ($row) => [
                        $row->color_code => $row->color ?: 'UNNAMED',
                    ])
                    ->toArray();
            }
        );
    }

    // ── User Query Helpers ───────────────────────────────────────────────
    // ── Single lookups ───────────────────────────────────────────────────
    /** A branch's name by code (the code itself when unknown). */
    public static function branchName(string $code): string
    {
        return self::branches()[$code] ?? $code;
    }

    /** A location's name by code (the code itself when unknown). */
    public static function locationName(string $code): string
    {
        return self::locations()[$code] ?? $code;
    }

    /** A department's name by code (the code itself when unknown). */
    public static function departmentName(string $code): string
    {
        return self::departments()[$code] ?? $code;
    }

    /** A division's name by code (the code itself when unknown). */
    public static function divisionName(string $code): string
    {
        return self::divisions()[$code] ?? $code;
    }

    /** A vertical's name by code (the code itself when unknown). */
    public static function verticalName(string $code): string
    {
        return self::verticals()[$code] ?? $code;
    }

    /** A segment's name by code (the code itself when unknown). */
    public static function segmentName(string $code): string
    {
        return self::segments()[$code] ?? $code;
    }

    /** A sub-segment's name by code (the code itself when unknown). */
    public static function subSegmentName(string $code): string
    {
        return self::subSegments()[$code] ?? $code;
    }
    // Add these methods to your current new OrgService.php

    /**
     * Master User Filter Function (Uses flexible User Scopes)
     *
     * Filters work on `xlr8_admin_user_scopes` table (not just primary employee columns)
     */
    public static function keywordValueByParentCode(
        string $keywordCode,
        string $parentValueCode,
        ?string $parentKeywordCode = null
    ): array {
        $keywordCode = strtoupper(trim($keywordCode));
        $parentValueCode = strtoupper(trim($parentValueCode));
        $parentKeywordCode = $parentKeywordCode ? strtoupper(trim($parentKeywordCode)) : null;

        $cacheKey = $parentKeywordCode
            ? "org.keyvalue.{$keywordCode}.parent.{$parentKeywordCode}.{$parentValueCode}"
            : "org.keyvalue.{$keywordCode}.parent.{$parentValueCode}";

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($keywordCode, $parentValueCode, $parentKeywordCode) {
            $parentId = Keyvalue::where('code', $parentValueCode)
                ->when($parentKeywordCode, fn ($q) => $q->where('keyword_code', $parentKeywordCode))
                ->where('is_active', true)
                ->value('id');

            if (! $parentId) {
                return [];
            }

            return Keyvalue::where('keyword_code', $keywordCode)
                ->whereRaw('FIND_IN_SET(?, parent_id)', [$parentId])   // <-- ye change
                ->where('is_active', true)
                ->orderBy('value')
                ->select('code', 'value')
                ->get()
                ->toArray();
        });
    }

    // public static function getUsers(
    //     string $branchCode = 'ALL',
    //     string $locCode = 'ALL',
    //     string $deptCode = 'ALL',
    //     string $divCode = 'ALL',
    //     string $desigCode = 'ALL',
    //     string $verticalCode = 'ALL',
    //     string $segmentCode = 'ALL',
    //     string $subSegmentCode = 'ALL'
    // ): array {
    //     $query = User::with(['person', 'scopes', 'employee'])
    //         ->whereHas('employee');

    //     // Designation (from employee table)
    //     if ($desigCode !== 'ALL') {
    //         $query->whereHas('employee', function ($e) use ($desigCode) {
    //             $e->where('designation_code', $desigCode)
    //                 ->orWhere('desig_code', $desigCode);
    //         });
    //     }

    //     // Build scope filters
    //     $scopeMap = [
    //         'branch' => $branchCode,
    //         'location' => $locCode,
    //         'department' => $deptCode,
    //         'division' => $divCode,
    //         'vertical' => $verticalCode,
    //         'segment' => $segmentCode,
    //         'sub_segment' => $subSegmentCode,
    //     ];

    //     foreach ($scopeMap as $type => $code) {
    //         if ($code === 'ALL') {
    //             continue;
    //         }

    //         $query->where(function ($q) use ($type, $code) {
    //             // Match in primary employee columns
    //             $primaryColumn = match ($type) {
    //                 'branch' => 'primary_branch_code',
    //                 'location' => 'primary_loc_code',
    //                 'department' => 'primary_dept_code',
    //                 'division' => 'primary_div_code',
    //                 'vertical' => 'vertical_code',
    //                 'segment' => 'segment_code',
    //                 'sub_segment' => 'sub_segment_code',
    //             };

    //             $q->whereHas('employee', fn($e) => $e->where($primaryColumn, $code))
    //                 // OR match in flexible user_scopes
    //                 ->orWhereHas('scopes', function ($s) use ($type, $code) {
    //                     $s->where('scope_type', $type)
    //                         ->where('scope_code', $code)
    //                         ->where('is_active', true);
    //                 });
    //         });
    //     }

    //     $users = $query->get();

    //     return $users->map(function ($user) {
    //         $emp = $user->employee;

    //         return [
    //             'id' => $user->id,
    //             'employee_code' => $user->employee_code,
    //             'person_code' => $user->person_code,
    //             'display_name' => $user->display_name,
    //             'designation_code' => $emp?->designation_code ?? $emp?->desig_code,
    //             'reporting_manager_code' => $emp?->reporting_manager_code,
    //             'mile_id' => $emp?->mile_id,

    //             'primary_branch_code' => $emp?->primary_branch_code,
    //             'primary_loc_code' => $emp?->primary_loc_code,
    //             'primary_dept_code' => $emp?->primary_dept_code,
    //             'primary_div_code' => $emp?->primary_div_code,
    //             'vertical_code' => $emp?->vertical_code,
    //             'segment_code' => $emp?->segment_code,
    //             'sub_segment_code' => $emp?->sub_segment_code,

    //             // All assigned scopes from user_scopes
    //             'branches' => $user->scopes->where('scope_type', 'branch')->pluck('scope_code')->unique()->values()->toArray(),
    //             'locations' => $user->scopes->where('scope_type', 'location')->pluck('scope_code')->unique()->values()->toArray(),
    //             'departments' => $user->scopes->where('scope_type', 'department')->pluck('scope_code')->unique()->values()->toArray(),
    //             'divisions' => $user->scopes->where('scope_type', 'division')->pluck('scope_code')->unique()->values()->toArray(),
    //             'verticals' => $user->scopes->where('scope_type', 'vertical')->pluck('scope_code')->unique()->values()->toArray(),
    //             'segments' => $user->scopes->where('scope_type', 'segment')->pluck('scope_code')->unique()->values()->toArray(),
    //             'sub_segments' => $user->scopes->where('scope_type', 'sub_segment')->pluck('scope_code')->unique()->values()->toArray(),

    //             'primary_mobile' => $user->primary_mobile,
    //             'primary_email' => $user->primary_email,
    //             'profile_image' => $user->avatar ?? $user->person?->getFirstMediaUrl('profile_photos') ?? null,
    //         ];
    //     })->toArray();
    // }

    /**
     * Master User Filter Function (Uses flexible User Scopes)
     *
     * Filters work on `xlr8_admin_user_scopes` table AND primary employee columns.
     *
     * Supports:
     *  - Designation, Branch, Location, Department, Division, Vertical,
     *    Segment, SubSegment, Model, Variant filters.
     *  - Primary-only flag (if true, only primary columns are used; addon scopes ignored).
     *  - User type filter (optional).
     *
     * Returns a normalized array of user+employee+scope data (codes).
     */
    /**
     * Master User Filter Function (Uses flexible User Scopes)
     *
     * Filters work on `xlr8_admin_user_scopes` table AND primary employee columns.
     *
     * Supports:
     *  - Designation, Branch, Location, Department, Division, Vertical,
     *    Segment, SubSegment, Model, Variant filters.
     *  - Primary-only flag (if true, only primary columns are used; addon scopes ignored).
     *  - User type filter (optional).
     *
     * Returns a normalized array of user+employee+scope data (codes).
     */
    public static function getUsers(
        string $branchCode = 'ALL',
        string $locCode = 'ALL',
        string $deptCode = 'ALL',
        string $divCode = 'ALL',
        string $desigCode = 'ALL',
        string $verticalCode = 'ALL',
        string $segmentCode = 'ALL',
        string $subSegmentCode = 'ALL',
        string $modelCode = 'ALL',
        string $variantCode = 'ALL',
        ?string $userType = null,
        bool $primaryOnly = false
    ): array {
        // Base query with relations
        $query = User::with(['person', 'scopes', 'employee'])
            ->whereHas('employee');

        // Designation filter (employee table)
        if ($desigCode !== 'ALL') {
            $query->whereHas('employee', function ($e) use ($desigCode) {
                $e->where('designation_code', $desigCode)
                    ->orWhere('desig_code', $desigCode);
            });
        }

        // User type filter (optional)
        if ($userType !== null) {
            $query->where('user_type', $userType);
        }

        // Scope filters (org + vehicle + model + variant)
        $scopeMap = [
            'branch' => $branchCode,
            'location' => $locCode,
            'department' => $deptCode,
            'division' => $divCode,
            'vertical' => $verticalCode,
            'segment' => $segmentCode,
            'sub_segment' => $subSegmentCode,
            'model' => $modelCode,
            'variant' => $variantCode,
        ];

        foreach ($scopeMap as $type => $code) {
            if ($code === 'ALL') {
                continue;
            }

            $query->where(function ($q) use ($type, $code, $primaryOnly) {
                // Map type → employee primary column
                $primaryColumn = match ($type) {
                    'branch' => 'primary_branch_code',
                    'location' => 'primary_loc_code',
                    'department' => 'primary_dept_code',
                    'division' => 'primary_div_code',
                    'vertical' => 'vertical_code',
                    'segment' => 'segment_code',
                    'sub_segment' => 'sub_segment_code',
                    'model' => null, // no primary model on employee
                    'variant' => null, // no primary variant on employee
                    default => null,
                };

                // Always apply primary column filter when available
                if ($primaryColumn) {
                    $q->whereHas('employee', function ($e) use ($primaryColumn, $code) {
                        $e->where($primaryColumn, $code);
                    });
                }

                // If NOT primary-only, also match flexible user_scopes
                if (! $primaryOnly) {
                    $q->orWhereHas('scopes', function ($s) use ($type, $code) {
                        $s->where('scope_type', $type)
                            ->where('scope_code', $code)
                            ->where('is_active', true);
                    });
                }

                // For model & variant filters in primaryOnly mode, rely purely on scopes
                if ($primaryOnly && in_array($type, ['model', 'variant'], true)) {
                    $q->whereHas('scopes', function ($s) use ($type, $code) {
                        $s->where('scope_type', $type)
                            ->where('scope_code', $code)
                            ->where('is_active', true);
                    });
                }
            });
        }

        $users = $query->get();

        return $users->map(function ($user) {
            $emp = $user->employee;
            $person = $user->person;

            // Normalize avatar and person photo: treat empty string as null
            $avatarRaw = $user->avatar ?? null;
            $avatar = $avatarRaw !== '' ? $avatarRaw : null;

            $avatarInitials = $user->avatar_initials ?? 'U';

            $personPhotoRaw = $person?->getFirstMediaUrl('profile_photos') ?: null;
            $personPhotoUrl = $personPhotoRaw !== '' ? $personPhotoRaw : null;

            // Final profile_image: prefer avatar, else person photo, else null
            $profileImage = $avatar ?: $personPhotoUrl ?: null;

            return [
                // Identity
                'id' => $user->id,
                'username' => $user->username,
                'user_type' => $user->user_type ?? null,
                'employee_code' => $user->employee_code,
                'person_code' => $user->person_code,
                'display_name' => $user->display_name,

                // Designation + reporting manager
                'designation_code' => $emp?->designation_code ?? $emp?->desig_code,
                'reporting_manager_code' => $emp?->reporting_manager_code,

                // Employee misc
                'mile_id' => $emp?->mile_id,

                // Primary org & vehicle hierarchy
                'primary_branch_code' => $emp?->primary_branch_code,
                'primary_loc_code' => $emp?->primary_loc_code,
                'primary_dept_code' => $emp?->primary_dept_code,
                'primary_div_code' => $emp?->primary_div_code,
                'vertical_code' => $emp?->vertical_code,
                'segment_code' => $emp?->segment_code,
                'sub_segment_code' => $emp?->sub_segment_code,

                // All scopes (your existing arrays)
                'branches' => $user->scopes->where('scope_type', 'branch')->pluck('scope_code')->unique()->values()->toArray(),
                'locations' => $user->scopes->where('scope_type', 'location')->pluck('scope_code')->unique()->values()->toArray(),
                'departments' => $user->scopes->where('scope_type', 'department')->pluck('scope_code')->unique()->values()->toArray(),
                'divisions' => $user->scopes->where('scope_type', 'division')->pluck('scope_code')->unique()->values()->toArray(),
                'verticals' => $user->scopes->where('scope_type', 'vertical')->pluck('scope_code')->unique()->values()->toArray(),
                'segments' => $user->scopes->where('scope_type', 'segment')->pluck('scope_code')->unique()->values()->toArray(),
                'sub_segments' => $user->scopes->where('scope_type', 'sub_segment')->pluck('scope_code')->unique()->values()->toArray(),
                'models' => $user->scopes->where('scope_type', 'model')->pluck('scope_code')->unique()->values()->toArray(),
                'variants' => $user->scopes->where('scope_type', 'variant')->pluck('scope_code')->unique()->values()->toArray(),

                // Contact + avatar
                'primary_mobile' => $user->primary_mobile,
                'primary_email' => $user->primary_email,
                'avatar' => $avatar,
                'avatar_initials' => $avatarInitials,
                'profile_image' => $profileImage,
            ];
        })->toArray();
    }

    /** The signed-in user as an array (person, employee placement, scopes), or null when signed out. */
    public static function getCurrentUser(): ?array
    {
        $user = Auth::user();

        if (! $user) {
            return null;
        }

        $user->load(['person', 'scopes', 'employee']);

        $emp = $user->employee;

        return [
            'id' => $user->id,
            'employee_code' => $user->employee_code,
            'person_code' => $user->person_code,
            'display_name' => $user->display_name,
            'designation_code' => $emp?->designation_code ?? $emp?->desig_code,
            'reporting_manager_code' => $emp?->reporting_manager_code,
            'mile_id' => $emp?->mile_id,
            'primary_branch_code' => $emp?->primary_branch_code,
            'primary_loc_code' => $emp?->primary_loc_code,
            'primary_dept_code' => $emp?->primary_dept_code,
            'primary_div_code' => $emp?->primary_div_code,
            'vertical_code' => $emp?->vertical_code,
            'segment_code' => $emp?->segment_code,
            'sub_segment_code' => $emp?->sub_segment_code,
            'branches' => $user->scopes->where('scope_type', 'branch')->pluck('scope_code')->unique()->values()->toArray(),
            'locations' => $user->scopes->where('scope_type', 'location')->pluck('scope_code')->unique()->values()->toArray(),
            'departments' => $user->scopes->where('scope_type', 'department')->pluck('scope_code')->unique()->values()->toArray(),
            'divisions' => $user->scopes->where('scope_type', 'division')->pluck('scope_code')->unique()->values()->toArray(),
            'verticals' => $user->scopes->where('scope_type', 'vertical')->pluck('scope_code')->unique()->values()->toArray(),
            'segments' => $user->scopes->where('scope_type', 'segment')->pluck('scope_code')->unique()->values()->toArray(),
            'sub_segments' => $user->scopes->where('scope_type', 'sub_segment')->pluck('scope_code')->unique()->values()->toArray(),
            'primary_mobile' => $user->primary_mobile,
            'primary_email' => $user->primary_email,
            'profile_image' => $user->avatar
                ?? $user->person?->getFirstMediaUrl('profile_photos')
                ?? null,
        ];
    }

    // //////
    /** Users of a designation, in one branch or ALL, cached. */
    public static function usersByDesignation(string $desigCode, string $branchCode = 'ALL'): array
    {
        return Cache::remember(
            "org.users_by_designation.{$desigCode}.{$branchCode}",
            self::CACHE_TTL,
            function () use ($desigCode, $branchCode) {
                $users = User::with('person')                    // ← Eager load person (needed for display_name)
                    ->whereHas('employee', function ($q) use ($desigCode) {
                        $q->where('designation_code', $desigCode);   // ← Use new column (recommended)
                        // $q->where('desig_code', $desigCode);      // ← Use this only if still using legacy column
                    })
                    ->when($branchCode !== 'ALL', function ($q) use ($branchCode) {
                        $q->whereHas('employee', fn ($e) => $e->where('primary_branch_code', $branchCode));
                    })
                    ->select('id', 'username', 'employee_code', 'person_code')
                    ->get();

                // Now map and include display_name (accessor will work)
                return $users->map(function ($user) {
                    return [
                        'id' => $user->id,
                        'username' => $user->username,
                        'employee_code' => $user->employee_code,
                        'person_code' => $user->person_code,
                        'display_name' => $user->display_name,     // ← This now works
                    ];
                })->toArray();
            }
        );
    }

    /** Users of a department (optionally one division), in one branch or ALL, cached. */
    public static function usersByDepartment(string $deptCode, string $branchCode = 'ALL', string $divCode = 'ALL'): array
    {
        return Cache::remember(
            "org.users_by_department.{$deptCode}.{$branchCode}.{$divCode}",
            self::CACHE_TTL,
            fn () => self::formatUsers(
                self::userQuery([
                    'dept_code' => $deptCode,
                    'branch_code' => $branchCode,
                    'div_code' => $divCode !== 'ALL' ? $divCode : null,
                ])
            )
        );
    }

    /** Users of a division, in one branch or ALL, cached. */
    public static function usersByDivision(string $divCode, string $branchCode = 'ALL'): array
    {
        return Cache::remember(
            "org.users_by_division.{$divCode}.{$branchCode}",
            self::CACHE_TTL,
            fn () => self::formatUsers(
                self::userQuery([
                    'div_code' => $divCode,
                    'branch_code' => $branchCode,
                ])
            )
        );
    }

    /** Sales consultants (designation CNS in department SLS), in one branch or ALL, cached. */
    public static function salesConsultants(string $branchCode = 'ALL'): array
    {
        return Cache::remember(
            "org.sales_consultants.{$branchCode}",
            self::CACHE_TTL,
            fn () => self::formatUsers(
                self::userQuery([
                    'desig_code' => 'CNS',
                    'dept_code' => 'SLS',
                    'branch_code' => $branchCode,
                ])
            )
        );
    }

    /** Users of the sales team, in one branch or ALL, cached. */
    public static function salesTeamUsers(string $branchCode = 'ALL'): array
    {
        return Cache::remember(
            "org.sales_team_users.{$branchCode}",
            self::CACHE_TTL,
            fn () => self::formatUsers(
                self::userQuery([
                    'dept_code' => 'SLS',
                    'branch_code' => $branchCode,
                ])
            )
        );
    }

    /**
     * Reads values by keyword_code directly (as KeywordValueService::getEnum() does)
     * rather than via the KeywordMaster row: some keyword codes (e.g. PERMIT) have
     * values but no master row, which previously returned null here.
     */
    public static function getKeyValuesByCode(string $keywordCode): ?Collection
    {
        return self::memo('kv.'.strtoupper(trim($keywordCode)), fn () => Cache::remember(
            'org.keyvalues_by_code.v2.'.strtoupper(trim($keywordCode)),
            self::CACHE_TTL,
            fn () => Keyvalue::where('keyword_code', strtoupper(trim($keywordCode)))
                ->where('is_active', true)
                ->get()
        ));
    }

    /** The active look-up values of the keyword named $colName, or null when there is no such keyword; cached. */
    public static function getKeyValuesByColName(string $colName): ?Collection
    {
        return Cache::remember(
            'org.keyvalues_by_colname.'.strtoupper(trim($colName)),
            self::CACHE_TTL,
            fn () => KeywordMaster::where('keyword', strtoupper(trim($colName)))
                ->first()?->keyvalues()->where('is_active', true)->get()
        );
    }

    // public static function getKeyValueById(int $id): ?Keyvalue
    // {
    //     return Keyvalue::where('id', $id)
    //         ->where('is_active', true)
    //         ->first();
    // }

    /** The look-up value with that id, or null. */
    public static function getKeyValueById(int|string|null $id): ?Keyvalue
    {
        if (empty($id)) {
            return null;
        }

        return Cache::remember(
            'org.keyvalue_by_id.'.(int) $id,
            self::CACHE_TTL,
            fn () => Keyvalue::where('id', (int) $id)
                ->where('is_active', true)
                ->first()
        );
    }

    /** The look-up value with that code, cached, or null. */
    public static function getKeyValueByCode(string $code): ?Keyvalue
    {
        return Cache::remember(
            'org.keyvalue_by_code.'.strtoupper(trim($code)),
            self::CACHE_TTL,
            fn () => Keyvalue::where('code', strtoupper(trim($code)))
                ->where('is_active', true)
                ->first()
        );
    }

    /**
     * Existing shorthand — keyword_code se code=>value array (Backpack dropdown ready).
     */
    public static function keywordValueByCode(string $keywordCode): array
    {
        return self::memo('kvbc.'.strtoupper(trim($keywordCode)), fn () => Cache::remember(
            'org.keyword_value_by_code.'.strtoupper(trim($keywordCode)),
            self::CACHE_TTL,
            fn () => Keyvalue::where('keyword_code', strtoupper(trim($keywordCode)))
                ->where('is_active', true)
                ->orderBy('value')
                ->select('code', 'value')
                ->get()
                ->toArray()
        ));
    }

    /** Users matching the filters (designation, department, branch…), formatted for pickers. */
    public static function users(array $filters = []): array
    {
        return self::formatUsers(self::userQuery($filters));
    }

    /** A user's display name by person / employee code ($colType 3 = DSA id), or $default. */
    public static function getUserNameByCode(?string $code, ?int $colType = null, string $default = 'N/A'): string
    {
        if (blank($code)) {
            return $default;
        }

        if ($colType === 3) {
            return self::memo('dsa.'.(int) $code, fn () => Xl_DSA_Master::find((int) $code)?->name) ?? $default;
        }

        return self::memo('uname.'.$code, function () use ($code) {
            $user = User::with('person')
                ->where('person_code', $code)
                ->orWhere('employee_code', $code)
                ->first();

            return $user?->display_name;
        }) ?? $default;
    }

    /** [code => name] of the people a reference enquiry can point to, by type (Customer, Employee…) and mobile. */
    public static function getReferenceUsers(string $type, string $mobile): array
    {
        switch ($type) {

            case 'Customer':

                return Person::whereHas('contacts', function ($q) use ($mobile) {
                    $q->where('data_type', 'Mobile')
                        ->where('contact_detail', $mobile);
                })
                    ->orderBy('display_name')
                    ->pluck('display_name', 'person_code')
                    ->toArray();

            case 'Team Member':

                return User::whereHas('person.contacts', function ($q) use ($mobile) {
                    $q->where('data_type', 'Mobile')
                        ->where('contact_detail', $mobile);
                })
                    ->get()
                    ->mapWithKeys(function ($user) {
                        return [
                            $user->person_code => $user->display_name.' ('.$user->employee_code.')',
                        ];
                    })
                    ->toArray();

            case 'Promoter':

                return Xl_DSA_Master::where('mobile', $mobile)
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->toArray();

            default:

                return [];
        }
    }

    /** The post offices of a pincode, ordered by name. */
    public static function getPostOfficesByPincode($pincode)
    {
        return PinCodes::where('level', 'POSTOFFICE')
            ->where('pincode', $pincode)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();
    }

    /** Post office, district, state and country of a pincode, or null when unknown. */
    public static function getLocationByPincode($pincode)
    {
        $postOffice = PinCodes::with(
            'parentLocation.parentLocation.parentLocation'
        )
            ->where('level', 'POSTOFFICE')
            ->where('pincode', $pincode)
            ->first();

        if (! $postOffice) {
            return [];
        }

        $tehsil = $postOffice->parentLocation;
        $district = $tehsil?->parentLocation;
        $state = $district?->parentLocation;

        return [
            'tehsil' => $tehsil?->name,
            'district' => $district?->name,
            'city' => $state?->name,
        ];
    }

    // ── HIERARCHY: UPLINE / DOWNLINE (with status & bypass controls) ─────

    /**
     * @param  string  $status  'active' | 'inactive' | 'all' — filters employees by is_active/separation status
     * @param  bool  $excludeBypassUsers  if true, skips users flagged bypass_data_scoping=1
     */
    public static function getUpline(
        string $username,
        int $maxDepth = 50,
        string $status = 'active',
        bool $excludeBypassUsers = false
    ): array {
        $current = self::findUserByCode($username, $status);

        if (! $current) {
            Log::warning('OrgService::getUpline — root user not found', ['username' => $username, 'status' => $status]);

            return [];
        }

        $upline = [];
        $visited = [strtoupper($current->employee_code ?? '')];
        $depth = 0;

        while ($current?->employee?->reporting_manager_code && $depth < $maxDepth) {
            $managerCode = strtoupper(trim($current->employee->reporting_manager_code));

            if (in_array($managerCode, $visited)) {
                Log::warning('OrgService::getUpline — cycle detected', [
                    'root_username' => $username,
                    'cycle_at' => $managerCode,
                    'chain' => $visited,
                ]);
                break;
            }

            $manager = self::findUserByCode($managerCode, $status);

            if (! $manager) {
                Log::warning('OrgService::getUpline — broken chain or manager filtered out by status', [
                    'root_username' => $username,
                    'broken_at_employee' => $current->getAttribute('employee_code'),
                    'missing_manager_code' => $managerCode,
                    'status_filter' => $status,
                ]);
                break;
            }

            if ($excludeBypassUsers && $manager->bypass_data_scoping) {
                Log::info('OrgService::getUpline — skipped bypass_data_scoping user', ['employee_code' => $managerCode]);
                $current = $manager; // keep walking past them, just don't add to result
                $visited[] = $managerCode;
                $depth++;

                continue;
            }

            $upline[] = self::formatHierarchyNode($manager, ++$depth);
            $visited[] = $managerCode;
            $current = $manager;
        }

        if ($depth >= $maxDepth) {
            Log::warning('OrgService::getUpline — maxDepth reached', ['root_username' => $username]);
        }

        return $upline;
    }

    /**
     * @param  string  $status  'active' | 'inactive' | 'all'
     */
    public static function getDownline(
        string $username,
        bool $flat = false,
        string $status = 'active',
        bool $excludeBypassUsers = false
    ): array {
        $root = self::findUserByCode($username, 'all'); // root itself always resolved regardless of status
        if (! $root) {
            Log::warning('OrgService::getDownline — root user not found', ['username' => $username]);

            return [];
        }

        $rootCode = strtoupper($root->employee_code ?? '');
        $flatList = [];
        $tree = self::buildDownlineTree($rootCode, $flatList, 1, [$rootCode], $status, $excludeBypassUsers);

        return $flat ? $flatList : $tree;
    }

    /** How many users are below a user (all levels) with that status. */
    public static function getDownlineCount(
        string $username,
        string $status = 'active',
        bool $excludeBypassUsers = false
    ): int {
        return count(self::getDownline($username, true, $status, $excludeBypassUsers));
    }

    /** The users who report directly to a user, with that status. */
    public static function getDirectReports(
        string $username,
        string $status = 'active',
        bool $excludeBypassUsers = false
    ): array {
        $root = self::findUserByCode($username, 'all');
        if (! $root) {
            return [];
        }

        $rootCode = strtoupper($root->employee_code ?? '');

        return self::applyStatusFilter(
            User::with(['employee', 'person'])
                ->whereHas('employee', fn ($e) => $e->whereRaw('UPPER(reporting_manager_code) = ?', [$rootCode])),
            $status
        )
            ->when($excludeBypassUsers, fn ($q) => $q->where('bypass_data_scoping', false))
            ->get()
            ->map(fn ($u) => self::formatHierarchyNode($u, 1))
            ->values()
            ->toArray();
    }

    // ── Private hierarchy helpers ─────────────────────────────────────────

    private static function findUserByCode(string $code, string $status = 'active'): ?User
    {
        $normalized = strtolower(trim($code));
        $query = User::with(['employee', 'person'])
            ->whereRaw('LOWER(username) = ?', [$normalized]);

        return self::applyStatusFilter($query, $status)->first();
    }

    /**
     * Applies active/inactive/all filter to a query builder.
     * 'active'   → users.is_active = 1 AND employee not separated
     * 'inactive' → users.is_active = 0 OR employee separated
     * 'all'      → no filter
     */
    private static function applyStatusFilter($query, string $status)
    {
        $status = strtolower($status);

        return match ($status) {
            'active' => $query->where('is_active', true)
                ->whereHas('employee', fn ($e) => $e->whereNull('separation_date')),
            'inactive' => $query->where(function ($q) {
                $q->where('is_active', false)
                    ->orWhereHas('employee', fn ($e) => $e->whereNotNull('separation_date'));
            }),
            default => $query, // 'all'
        };
    }

    private static function formatHierarchyNode(User $user, int $depth = 0): array
    {
        $emp = $user->employee;

        return [
            'username' => $user->username,
            'employee_code' => $user->getAttribute('employee_code'),
            'display_name' => $user->display_name,
            'designation_code' => $emp?->designation_code ?? $emp?->desig_code,
            'reporting_manager_code' => $emp?->reporting_manager_code,
            'primary_branch_code' => $emp?->primary_branch_code,
            'primary_loc_code' => $emp?->primary_loc_code,
            'primary_dept_code' => $emp?->primary_dept_code,
            'primary_div_code' => $emp?->primary_div_code,
            'is_active' => (bool) $user->is_active,
            'bypass_data_scoping' => (bool) $user->bypass_data_scoping,
            'separation_date' => $emp?->separation_date,
            'depth' => $depth,
        ];
    }

    private static function buildDownlineTree(
        string $managerCode,
        array &$flatList,
        int $depth,
        array $visited,
        string $status,
        bool $excludeBypassUsers
    ): array {
        $query = User::with(['employee', 'person'])
            ->whereHas('employee', fn ($e) => $e->whereRaw('UPPER(reporting_manager_code) = ?', [$managerCode]));

        $reports = self::applyStatusFilter($query, $status)
            ->when($excludeBypassUsers, fn ($q) => $q->where('bypass_data_scoping', false))
            ->get();

        $nodes = [];

        foreach ($reports as $user) {
            $empCode = strtoupper($user->employee_code ?? '');

            if (in_array($empCode, $visited)) {
                Log::warning('OrgService::buildDownlineTree — cycle detected', [
                    'manager_code' => $managerCode,
                    'repeated_code' => $empCode,
                    'chain' => $visited,
                ]);

                continue;
            }

            $node = self::formatHierarchyNode($user, $depth);
            $flatList[] = $node;

            // Note: children traversal continues WITHOUT status filter re-applied to $managerCode itself,
            // but each recursive level re-applies $status/$excludeBypassUsers to its own children query.
            $children = self::buildDownlineTree($empCode, $flatList, $depth + 1, [...$visited, $empCode], $status, $excludeBypassUsers);
            $node['children'] = $children;
            $nodes[] = $node;
        }

        return $nodes;
    }

    /**
     * Format a single code using a name resolver and a format option.
     *
     * $format: 'code' | 'name' | 'code_name'
     */
    public static function formatCodeWithName(
        ?string $code,
        callable $nameResolver,
        string $format = 'code'
    ): ?string {
        if (! $code) {
            return null;
        }

        $code = strtoupper(trim($code));
        $name = $nameResolver($code);

        return match ($format) {
            'name' => $name ?? $code,
            'code_name' => $name ? sprintf('[%s] %s', $code, $name) : $code,
            default => $code,
        };
    }

    /**
     * Format list of codes into a comma-separated string.
     */
    public static function formatCodeList(
        array $codes,
        callable $nameResolver,
        string $format = 'code'
    ): string {
        $codes = array_values(array_unique(array_filter($codes)));

        $parts = collect($codes)->map(function ($code) use ($nameResolver, $format) {
            return self::formatCodeWithName($code, $nameResolver, $format);
        })->filter()->values();

        return $parts->implode(', ');
    }

    /**
     * Vehicle helpers (using existing maps).
     */
    public static function modelName(string $code): string
    {
        $code = strtoupper(trim($code));
        $models = self::models(); // [code => name]

        return $models[$code] ?? $code;
    }

    /** A variant's name by code (case-insensitive; the code itself when unknown). */
    public static function variantName(string $code): string
    {
        $code = strtoupper(trim($code));
        $variants = self::variants(null); // [code => ['name' => …, 'fuel_type' => …, …]] (BUG-186)

        return $variants[$code]['name'] ?? $code;
    }

    /**
     * Reporting manager: code/name/"[code] Name" using getUserNameByCode()
     */
    public static function formatReportingManager(
        ?string $code,
        string $format = 'code'
    ): ?string {
        return self::formatCodeWithName(
            $code,
            fn ($c) => self::getUserNameByCode($c, null, 'N/A'),
            $format
        );
    }

    /**
     * Convenience wrapper for listing/grid:
     * - Calls getUsers(...) for codes
     * - Applies display format for all entities
     *
     * $orgFormat:     'code' | 'name' | 'code_name'  (Branch/Location/Dept/Division/Vertical)
     * $vehFormat:     'code' | 'name' | 'code_name'  (Segment/SubSegment/Model/Variant)
     * $managerFormat: 'code' | 'name' | 'code_name'  (Reporting manager)
     */
    public static function getUsersForListing(
        string $branchCode = 'ALL',
        string $locCode = 'ALL',
        string $deptCode = 'ALL',
        string $divCode = 'ALL',
        string $desigCode = 'ALL',
        string $verticalCode = 'ALL',
        string $segmentCode = 'ALL',
        string $subSegmentCode = 'ALL',
        string $modelCode = 'ALL',
        string $variantCode = 'ALL',
        ?string $userType = null,
        bool $primaryOnly = false,
        string $orgFormat = 'code',
        string $vehFormat = 'code',
        string $managerFormat = 'code'
    ): array {
        $rows = self::getUsers(
            $branchCode,
            $locCode,
            $deptCode,
            $divCode,
            $desigCode,
            $verticalCode,
            $segmentCode,
            $subSegmentCode,
            $modelCode,
            $variantCode,
            $userType,
            $primaryOnly
        );

        return collect($rows)->map(function ($row) use ($orgFormat, $vehFormat, $managerFormat) {
            // Primary org
            $primaryBranch = self::formatCodeWithName(
                $row['primary_branch_code'],
                fn ($c) => self::branchName($c),
                $orgFormat
            );

            $primaryLocation = self::formatCodeWithName(
                $row['primary_loc_code'],
                fn ($c) => self::locationName($c),
                $orgFormat
            );

            $primaryDept = self::formatCodeWithName(
                $row['primary_dept_code'],
                fn ($c) => self::departmentName($c),
                $orgFormat
            );

            $primaryDiv = self::formatCodeWithName(
                $row['primary_div_code'],
                fn ($c) => self::divisionName($c),
                $orgFormat
            );

            $primaryVertical = self::formatCodeWithName(
                $row['vertical_code'],
                fn ($c) => self::verticalName($c),
                $orgFormat
            );

            $primarySegment = self::formatCodeWithName(
                $row['segment_code'],
                fn ($c) => self::segmentName($c),
                $vehFormat
            );

            $primarySubSegment = self::formatCodeWithName(
                $row['sub_segment_code'],
                fn ($c) => self::subSegmentName($c),
                $vehFormat
            );

            // Addon org scopes
            $addonBranches = self::formatCodeList(
                $row['branches'],
                fn ($c) => self::branchName($c),
                $orgFormat
            );

            $addonLocations = self::formatCodeList(
                $row['locations'],
                fn ($c) => self::locationName($c),
                $orgFormat
            );

            $addonDepts = self::formatCodeList(
                $row['departments'],
                fn ($c) => self::departmentName($c),
                $orgFormat
            );

            $addonDivs = self::formatCodeList(
                $row['divisions'],
                fn ($c) => self::divisionName($c),
                $orgFormat
            );

            $addonVerticals = self::formatCodeList(
                $row['verticals'],
                fn ($c) => self::verticalName($c),
                $orgFormat
            );

            $addonSegments = self::formatCodeList(
                $row['segments'],
                fn ($c) => self::segmentName($c),
                $vehFormat
            );

            $addonSubSegments = self::formatCodeList(
                $row['sub_segments'],
                fn ($c) => self::subSegmentName($c),
                $vehFormat
            );

            // Models and variants in scope
            $modelsFormatted = self::formatCodeList(
                $row['models'],
                fn ($c) => self::modelName($c),
                $vehFormat
            );

            $variantsFormatted = self::formatCodeList(
                $row['variants'],
                fn ($c) => self::variantName($c),
                $vehFormat
            );

            // Reporting manager
            $managerFormatted = self::formatReportingManager(
                $row['reporting_manager_code'],
                $managerFormat
            );

            // Merge with original basic fields
            return [
                'id' => $row['id'],
                'username' => $row['username'],
                'user_type' => $row['user_type'],
                'employee_code' => $row['employee_code'],
                'person_code' => $row['person_code'],
                'display_name' => $row['display_name'],
                'designation_code' => $row['designation_code'],

                'reporting_manager' => $managerFormatted,

                'primary_branch' => $primaryBranch,
                'primary_location' => $primaryLocation,
                'primary_department' => $primaryDept,
                'primary_division' => $primaryDiv,
                'primary_vertical' => $primaryVertical,
                'primary_segment' => $primarySegment,
                'primary_sub_segment' => $primarySubSegment,

                'addon_branches' => $addonBranches,
                'addon_locations' => $addonLocations,
                'addon_departments' => $addonDepts,
                'addon_divisions' => $addonDivs,
                'addon_verticals' => $addonVerticals,
                'addon_segments' => $addonSegments,
                'addon_sub_segments' => $addonSubSegments,

                'models' => $modelsFormatted,
                'variants' => $variantsFormatted,

                'primary_mobile' => $row['primary_mobile'],
                'primary_email' => $row['primary_email'],
                'profile_image' => $row['profile_image'],
            ];
        })->toArray();
    }

    /**
     * Applies the UI Highlight Filters to the given Enquiry query.
     *
     * @param  Builder  $query
     */
    public static function applyHighlightFilter($query, ?string $filter): void
    {
        if (empty($filter)) {
            return;
        }

        $today = now()->toDateString();

        switch ($filter) {

            case 'missed_fup':
                // first_planned_followup_date is filled AND
                // first_actual_followup_date is blank OR came before the planned date.
                $query->whereNotNull('first_planned_followup_date')
                    ->where('first_planned_followup_date', '!=', '')
                    ->where(function ($q) {
                        $q->whereNull('first_actual_followup_date')
                            ->orWhere('first_actual_followup_date', '')
                            ->orWhereColumn('first_actual_followup_date', '<', 'first_planned_followup_date');
                    });
                break;

            case 'today_fup':
                // first_planned_followup_date is today AND
                // first_actual_followup_date is not today (blank, earlier, or otherwise different).
                $query->whereDate('first_planned_followup_date', $today)
                    ->where(function ($q) use ($today) {
                        $q->whereNull('first_actual_followup_date')
                            ->orWhere('first_actual_followup_date', '')
                            ->orWhereDate('first_actual_followup_date', '!=', $today);
                    });
                break;

            case 'birthday':
                // dob's month & day match today's month & day
                $query->whereNotNull('dob')
                    ->whereMonth('dob', now()->month)
                    ->whereDay('dob', now()->day);
                break;

            case 'anniversary':
                // marriage_date's month & day match today's month & day
                $query->whereNotNull('marriage_date')
                    ->whereMonth('marriage_date', now()->month)
                    ->whereDay('marriage_date', now()->day);
                break;

            case 'exchange':
                // purchase_type is Exchange Buy
                $query->where('purchase_type', 'Exchange Buy');
                break;

            case 'pending_eval':
                // Exchange Buy entries whose exchange_bonus hasn't been evaluated yet (blank).
                $query->where('purchase_type', 'Exchange Buy')
                    ->where(function ($q) {
                        $q->whereNull('exchange_bonus')
                            ->orWhere('exchange_bonus', '');
                    });
                break;

            case 'delayed':
                // Any entry with a non-zero delayed count
                $query->where('delayed', '>', 0);
                break;

            case 'wrong_assign':
                // wrong_assign count is exactly 1
                $query->where('wrong_assign', 1);
                break;

            case 'finance':
                // fin_mode is In-house
                $query->where('fin_mode', 'In-house');
                break;

            case 'stage_mismatch':
                // DMS stage and CRE stage do not match
                // $query->whereNotNull('dms_enquiry_stage')
                //     ->whereNotNull('cre_enquiry_stage')
                //     ->whereColumn('dms_enquiry_stage', '!=', 'cre_enquiry_stage');
                break;

            case 'lost_verif':
                // stage is Lost but the entry is still marked active
                $query->where('stage', 'Lost')
                    ->where('is_active', 1);
                break;
        }
    }
}
// changing the demo document
