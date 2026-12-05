<?php

namespace App\Services;

use App\Models\Admin\Branch;
use App\Models\Admin\Department;
use App\Models\Admin\Designation;
use App\Models\Admin\Division;
use App\Models\Admin\Location;
use App\Models\Admin\Person;
use App\Models\Admin\Vertical;
use App\Models\CRM\Enquiry;
use App\Models\Module\Booking\Booking;
use App\Models\Module\Booking\BookingAmount;
use App\Models\Module\Booking\Dsa;
use App\Models\User;
use App\Models\Utilities\KeyValue\Keyvalue;
use App\Models\Utilities\KeyValue\KeywordMaster;
use App\Models\Vehicle\Segment;
use App\Models\Vehicle\SubSegment;
use App\Models\Vehicle\Variant;
use App\Models\Vehicle\VehicleModel;
use App\Services\Platform\Postal\PostalService;
use App\Services\Vehicle\VehicleService;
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
                fn ($q, $v) => $q->whereHas('employee', fn ($e) => $e->whereIn('designation_code', array_values(array_filter(array_map('trim', explode(',', (string) $v))))))   // DEC-166: a list
            )
            ->when(
                isset($filters['branch_code']) && $filters['branch_code'] !== 'ALL',
                // Employee branch pivot tables don't exist; filter on the primary branch,
                // like the dept/div filters above.
                fn ($q) => $q->whereHas('employee', fn ($e) => $e->where('primary_branch_code', $filters['branch_code']))
            )
            ->select('id', 'username', 'emp_code')
            ->get();
    }

    private static function formatUsers($users): array
    {
        return $users->mapWithKeys(fn ($u) => [
            $u->id => $u->emp_code
                ? "{$u->username} ({$u->emp_code})"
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
        self::$version = null;   // F-11: a worker reads the current org cache version again for the next job
        self::$bumped = false;
        self::$pending = false;
    }

    /** @var int|null the org cache version, read once per request */
    private static ?int $version = null;

    /**
     * Every org look-up is cached under a key carrying the org cache version (DEC-207 F-11): one save of a branch,
     * location, department, division, vertical, designation, employee, user, vehicle master or look-up value bumps it
     * (`forgetCaches()`, wired to the models' saved / deleted events), so no list stays stale for the hour it is cached.
     */
    private static function remember(string $key, int $ttl, \Closure $resolve): mixed
    {
        if (self::$pending) {
            return $resolve();   // saves since the last bump: read the tables, never cache a half-updated list
        }

        return Cache::remember(self::cacheKey($key), $ttl, $resolve);
    }

    /** The cache key actually used for an org look-up key (the key + the current org cache version). */
    public static function cacheKey(string $key): string
    {
        self::$version ??= (int) Cache::get('org.cache_version', 0);

        return $key.'|v'.self::$version;
    }

    /** Whether this request / job already bumped the version, and whether saves happened after that. */
    private static bool $bumped = false;

    private static bool $pending = false;

    /**
     * Make every cached org look-up stale (the next read rebuilds it). The first save in a request / job bumps the
     * version at once; later ones only mark it, and `flushPending()` (request end, after each queued job) bumps once
     * more — so an import of thousands of rows costs two cache writes, not thousands.
     */
    public static function forgetCaches(): void
    {
        self::$memo = [];
        if (self::$bumped) {
            self::$pending = true;

            return;
        }
        self::bump();
        self::$bumped = true;
    }

    /** Bump the version once more when saves happened after the first bump of this request / job. */
    public static function flushPending(): void
    {
        if (self::$pending) {
            self::bump();
            self::$pending = false;
        }
    }

    private static function bump(): void
    {
        $next = (int) Cache::get('org.cache_version', 0) + 1;
        Cache::forever('org.cache_version', $next);
        self::$version = $next;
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
        return self::memo('org.branches', fn () => self::remember(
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
        return self::memo($key, fn () => self::remember(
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
     * keyed by employee code (the value `employee.reporting_manager_code` stores), labelled "Name - (EMP_CODE)" (DEC-313).
     * Read live (only the user forms use it), so a new employee is pickable at once.
     *
     * @return array<string, string>
     */
    public static function managerOptions(): array
    {
        return User::query()->with(['person', 'employee'])->where('is_active', true)->whereNotNull('emp_code')->whereHas('employee')
            ->get(['id', 'username', 'person_code', 'emp_code'])
            ->mapWithKeys(fn (User $u) => [(string) $u->emp_code => self::userLabel($u->display_name, $u->emp_code)])
            ->sort()
            ->all();
    }

    /** [user id => "Name - (EMP_CODE)"] of active users with an employee record — the people-picker list, cached (DEC-313). */
    public static function teamOptions(): array
    {
        return self::remember('org.team_options.v2', self::CACHE_TTL, fn () => User::query()
            ->with(['person'])
            ->where('is_active', true)
            ->whereHas('employee')
            ->get(['id', 'username', 'person_code', 'emp_code'])
            ->mapWithKeys(fn (User $u) => [$u->id => self::userLabel($u->display_name, $u->emp_code)])
            ->sort()
            ->all());
    }

    /** [code => name] of the departments, cached. */
    public static function departments(): array
    {
        // 3.7 U4: memoised for the request too — list screens look up a name per row (one cache query each before)
        return self::memo('org.departments', fn () => self::remember(
            'org.departments',
            self::CACHE_TTL,
            fn () => Department::where('is_active', true)
                ->select('code', 'name')
                ->orderBy('name')
                ->pluck('name', 'code')
                ->toArray()
        ));
    }

    /** [code => name] of the active designations, cached (people / share pickers, DEC-224). */
    public static function designations(): array
    {
        return self::memo('org.designations', fn () => self::remember(
            'org.designations',
            self::CACHE_TTL,
            fn () => Designation::where('is_active', true)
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
        return self::memo($key, fn () => self::remember(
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
        return self::memo('org.verticals', fn () => self::remember(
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
        return self::remember(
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

        return self::remember(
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

        return self::remember(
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

    /**
     * [variant key => [name, fuel_type_id, fuel_type, transmission, drivetrain, seating]] of the variants of a model,
     * cached — one entry per commercial variant, read from `VehicleService::variantOptions()` (the single source,
     * DEC-165). Without a model: every model's variants.
     */
    public static function variants(?string $modelCode = null): array
    {
        $key = $modelCode
            ? "org.variants.v3.{$modelCode}"
            : 'org.variants.v3.all';

        return self::remember($key, self::CACHE_TTL, function () use ($modelCode) {
            $vehicles = app(VehicleService::class);
            $models = $modelCode !== null && $modelCode !== ''
                ? [$modelCode]
                : Variant::query()->active()->distinct()->pluck('model_code')->all();
            $out = [];
            foreach ($models as $model) {
                foreach ($vehicles->variantOptions((string) $model) as $variant) {
                    $out[$variant->code] = [
                        'name' => $variant->name,
                        'fuel_type_id' => $variant->fuel_type_id,
                        'fuel_type' => $variant->fuel_type_id ? self::getKeyValueById((int) $variant->fuel_type_id)?->value : null,
                        'transmission' => $variant->transmission,
                        'drivetrain' => $variant->drivetrain,
                        'seating' => $variant->seating_capacity,
                    ];
                }
            }

            return $out;
        });
    }

    /**
     * [colour code => colour] of the colours, of one variant when given (its variant code or any of its full codes —
     * every colour of the variant, DEC-165), cached.
     */
    public static function colors(?string $variantCode = null): array
    {
        $key = $variantCode
            ? "org.colors.v3.{$variantCode}"
            : 'org.colors.v3.all';

        return self::remember(
            $key,
            self::CACHE_TTL,
            function () use ($variantCode) {
                if ($variantCode) {
                    return app(VehicleService::class)->colorOptions($variantCode)
                        ->mapWithKeys(fn ($colour) => [$colour->code => $colour->name ?: 'UNNAMED'])->all();
                }

                return Variant::query()
                    ->active()   // DEC-278
                    ->whereNotNull('color_code')
                    ->where('color_code', '!=', '')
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

        return self::remember($cacheKey, self::CACHE_TTL, function () use ($keywordCode, $parentValueCode, $parentKeywordCode) {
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

        // Designation filter (employee table); a comma-separated list means any of them (DEC-166)
        if ($desigCode !== 'ALL') {
            $codes = array_values(array_filter(array_map('trim', explode(',', $desigCode))));
            $query->whereHas('employee', function ($e) use ($codes) {
                $e->whereIn('designation_code', $codes)
                    ->orWhereIn('desig_code', $codes);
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
                'emp_code' => $user->emp_code,
                'person_code' => $user->person_code,
                'display_name' => $user->display_name,

                // Designation + reporting manager
                'designation_code' => $emp->designation_code ?? $emp?->desig_code,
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
            'emp_code' => $user->emp_code,
            'person_code' => $user->person_code,
            'display_name' => $user->display_name,
            'designation_code' => $emp->designation_code ?? $emp?->desig_code,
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
    /**
     * DEC-313 (owner 25-11): the option text of every user / employee dropdown — "Name - (EMP_CODE)", the name alone
     * when there is no employee code, the code alone when there is no name.
     *
     * Example: `OrgService::userLabel('Tejesvi', 'BMPL-0774')` → `Tejesvi - (BMPL-0774)`.
     */
    public static function userLabel(?string $name, ?string $empCode): string
    {
        $name = trim((string) $name);
        $empCode = trim((string) $empCode);
        if ($empCode === '') {
            return $name;
        }

        return $name === '' ? $empCode : $name.' - ('.$empCode.')';
    }

    /**
     * DEC-322 (owner 27-11): the option text of every Sales Consultant dropdown — "Name - (MILE_ID)", the employee code
     * when the person has no Mile Id (then as `userLabel()`).
     *
     * Example: `OrgService::consultantLabel('Ravi Kumar', '1234567', 'BMPL-0101')` → `Ravi Kumar - (1234567)`.
     */
    public static function consultantLabel(?string $name, ?string $mileId, ?string $empCode): string
    {
        $mileId = trim((string) $mileId);

        return self::userLabel($name, $mileId !== '' ? $mileId : $empCode);
    }

    /**
     * Users of a designation, in one branch or ALL, cached; DEC-312: optionally only those whose employee's primary
     * department is `$deptCode` (e.g. the Service concern's SM = Service Managers of the Service department).
     *
     * @return list<array{id: int, username: string, emp_code: ?string, person_code: ?string, display_name: ?string, mile_id: ?string}>
     */
    public static function usersByDesignation(string $desigCode, string $branchCode = 'ALL', ?string $deptCode = null): array
    {
        return self::remember(
            "org.users_by_designation.v2.{$desigCode}.{$branchCode}".($deptCode === null ? '' : ".{$deptCode}"),
            self::CACHE_TTL,
            function () use ($desigCode, $branchCode, $deptCode) {
                $users = User::with(['person', 'employee:code,mile_id'])   // person for display_name; DEC-322: the Mile Id
                    ->whereHas('employee', function ($q) use ($desigCode, $deptCode) {
                        // one code, or a comma-separated list meaning any of them (DEC-166)
                        $q->whereIn('designation_code', array_values(array_filter(array_map('trim', explode(',', $desigCode)))));
                        if ($deptCode !== null) {
                            $q->where('primary_dept_code', $deptCode);   // DEC-312
                        }
                    })
                    ->when($branchCode !== 'ALL', function ($q) use ($branchCode) {
                        $q->whereHas('employee', fn ($e) => $e->where('primary_branch_code', $branchCode));
                    })
                    ->select('id', 'username', 'emp_code', 'person_code')
                    ->get();

                // Now map and include display_name (accessor will work)
                return $users->map(function ($user) {
                    return [
                        'id' => $user->id,
                        'username' => $user->username,
                        'emp_code' => $user->emp_code,
                        'person_code' => $user->person_code,
                        'display_name' => $user->display_name,     // ← This now works
                        'mile_id' => $user->employee?->mile_id,    // DEC-322
                    ];
                })->toArray();
            }
        );
    }

    /** Users of a department (optionally one division), in one branch or ALL, cached. */
    public static function usersByDepartment(string $deptCode, string $branchCode = 'ALL', string $divCode = 'ALL'): array
    {
        return self::remember(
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
        return self::remember(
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
    /**
     * The designation codes of sales consultants, comma-separated — every Sales Consultant dropdown (X8 Assigned SC,
     * X8 SC, FSC) lists their users (DEC-166; setting `sales.consultant_designations`, no hard-coded role).
     */
    public static function salesConsultantDesignations(): string
    {
        return (string) setting('sales.consultant_designations', 'SLS_CONS');
    }

    /**
     * Sales consultants (designations from `salesConsultantDesignations()`, department SLS) in one branch or ALL, as
     * `formatUsers()` rows; cached per branch (`org.sales_consultants.v2.{branch}`).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function salesConsultants(string $branchCode = 'ALL'): array
    {
        return self::remember(
            "org.sales_consultants.v2.{$branchCode}",
            self::CACHE_TTL,
            fn () => self::formatUsers(
                self::userQuery([
                    'desig_code' => self::salesConsultantDesignations(),
                    'dept_code' => 'SLS',
                    'branch_code' => $branchCode,
                ])
            )
        );
    }

    /** Users of the sales team, in one branch or ALL, cached. */
    public static function salesTeamUsers(string $branchCode = 'ALL'): array
    {
        return self::remember(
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
        $keywordCode = strtoupper(trim($keywordCode));
        // DEC-207 F-03: the key carries the keyword's look-up version, so an edited value is never served stale
        $key = 'org.keyvalues_by_code.v3.'.$keywordCode.'.'.KeywordValueService::version($keywordCode);

        return self::memo($key, fn () => self::remember($key, self::CACHE_TTL,
            fn () => Keyvalue::where('keyword_code', $keywordCode)->where('is_active', true)->get()));
    }

    /** The active look-up values of the keyword named $colName, or null when there is no such keyword; cached. */
    public static function getKeyValuesByColName(string $colName): ?Collection
    {
        $code = KeywordMaster::where('keyword', strtoupper(trim($colName)))->value('code');

        return $code === null ? null : self::getKeyValuesByCode((string) $code);   // one cache, cleared with the keyword (F-03)
    }

    /** The look-up value with that id, or null. */
    public static function getKeyValueById(int|string|null $id): ?Keyvalue
    {
        if (empty($id)) {
            return null;
        }

        return self::remember(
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
        return self::remember(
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
        return self::memo('kvbc.'.strtoupper(trim($keywordCode)), fn () => self::remember(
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
            return self::memo('dsa.'.(int) $code, fn () => Dsa::find((int) $code)?->name) ?? $default;
        }

        return self::memo('uname.'.$code, function () use ($code) {
            $user = User::with('person')
                ->where('person_code', $code)
                ->orWhere('emp_code', $code)
                ->first();

            return $user?->display_name;
        }) ?? $default;
    }

    /** 1 when a receipt number is already used in any branch, else 0 (receipt numbers are unique, DEC-071). */
    public static function checkReceiptX($rn)
    {
        // receipt numbers are unique across every branch (DEC-071)
        return BookingAmount::withoutDataScope()->where('type_number', $rn)->exists() ? 1 : 0;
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
                            $user->person_code => $user->display_name.' ('.$user->emp_code.')',
                        ];
                    })
                    ->toArray();

            case 'Promoter':

                return Dsa::where('mobile', $mobile)
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->toArray();

            default:

                return [];
        }
    }

    /**
     * Tehsil, district and state of a PIN through PostalService (DEC-198 — no pincode table); `city` carries the state, as
     * the enquiry form stores it. [] when the PIN is unknown or the look-up service is down.
     *
     * @return array{tehsil?: string|null, district?: string|null, city?: string|null}
     */
    public static function getLocationByPincode(?string $pincode): array
    {
        $result = app(PostalService::class)->lookup($pincode);
        if (! $result->ok) {
            return [];
        }

        return [
            'tehsil' => $result->data['tehsils'][0] ?? null,
            'district' => $result->data['districts'][0] ?? null,
            'city' => $result->data['states'][0] ?? null,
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
        $visited = [strtoupper($current->emp_code ?? '')];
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
                    'broken_at_employee' => $current->getAttribute('emp_code'),
                    'missing_manager_code' => $managerCode,
                    'status_filter' => $status,
                ]);
                break;
            }

            if ($excludeBypassUsers && $manager->bypass_data_scoping) {
                Log::info('OrgService::getUpline — skipped bypass_data_scoping user', ['emp_code' => $managerCode]);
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

        $rootCode = strtoupper($root->emp_code ?? '');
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

    /**
     * DEC-317: the user's team — the user and every active user below them on the reporting chain — as user ids and
     * upper-case emp / person codes (enquiry owner columns hold either). Kept per process for five minutes (array store).
     *
     *   $team = OrgService::teamOf($user);   // ['ids' => [348, 412], 'codes' => ['BMPL-0557', 'PER-00912', …]]
     *
     * @return array{ids: list<int>, codes: list<string>}
     */
    public static function teamOf(User $user): array
    {
        return Cache::driver('array')->remember('org.team.'.$user->id, 300, function () use ($user): array {
            $empCodes = array_values(array_filter(array_map(
                fn (array $node) => strtoupper((string) ($node['emp_code'] ?? '')),
                $user->username ? self::getDownline((string) $user->username, true) : [],
            )));
            $members = $empCodes === [] ? collect() : User::query()->whereIn('emp_code', $empCodes)->get(['id', 'emp_code', 'person_code']);
            $members->push($user);

            return [
                'ids' => $members->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all(),
                'codes' => $members->flatMap(fn (User $u) => [$u->getAttribute('emp_code'), $u->getAttribute('person_code')])
                    ->filter(fn ($c) => is_string($c) && trim($c) !== '')->map(fn (string $c) => strtoupper(trim($c)))->unique()->values()->all(),
            ];
        });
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

        $rootCode = strtoupper($root->emp_code ?? '');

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
            'emp_code' => $user->getAttribute('emp_code'),
            'display_name' => $user->display_name,
            'designation_code' => $emp->designation_code ?? $emp?->desig_code,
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
            $empCode = strtoupper($user->emp_code ?? '');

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
                'emp_code' => $row['emp_code'],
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

    /**
     * Fetch customer & transaction details dynamically based on priority:
     * 1. Enquiry ID
     * 2. Booking ID
     * 3. VOTF No
     */
    public static function getCustomerByTransactionIds($enqNo = null, $bookingId = null, $votfNo = null)
    {
        $enquiry = null;
        $booking = null;
        $enqNoClean = $enqNo ? app(EnquiryReferenceService::class)->fromReference($enqNo) : null;

        if ($enqNoClean) {
            $enquiry = Enquiry::query()->withoutGlobalScopes()->where('id', $enqNoClean)->toBase()->first();
        }

        if (! $enquiry && $bookingId) {
            $booking = Booking::query()->withoutGlobalScopes()->where('id', $bookingId)->toBase()->first();
            if ($booking && $booking->enq_no) {
                $cleanRef = app(EnquiryReferenceService::class)->fromReference($booking->enq_no);
                $enquiry = Enquiry::query()->withoutGlobalScopes()->where('id', $cleanRef)->toBase()->first();
            }
        }

        if (! $enquiry && $votfNo) {
            $booking = Booking::query()->withoutGlobalScopes()->where('votf_no', $votfNo)->toBase()->first();
            if ($booking && $booking->enq_no) {
                $cleanRef = app(EnquiryReferenceService::class)->fromReference($booking->enq_no);
                $enquiry = Enquiry::query()->withoutGlobalScopes()->where('id', $cleanRef)->toBase()->first();
            } else {
                // Fallback: Check enquiry table directly for oem_otf_no
                $enquiry = Enquiry::query()->withoutGlobalScopes()->where('oem_otf_no', $votfNo)->toBase()->first();
            }
        }

        if (! $enquiry) {
            return ['success' => false];
        }

        if (! $booking) {
            $booking = Booking::query()->withoutGlobalScopes()
                ->where(fn ($q) => $q->where('enq_no', app(EnquiryReferenceService::class)->toReference($enquiry->id))->orWhere('enq_no', $enquiry->id))
                ->toBase()->first();
        }

        return [
            'success' => true,
            'enq_id' => $enquiry->id,
            'customer_name' => $enquiry->name ?? $enquiry->customer_name ?? $enquiry->first_name ?? '',
            'care_of_type' => $enquiry->care_of_type ?? '',
            'care_of' => $enquiry->care_of ?? '',
            'address' => $enquiry->address ?? $enquiry->address1 ?? '',
            'mobile' => $enquiry->mobile ?? $enquiry->contact_no ?? '',
            'alternate_mobile' => $enquiry->alternate_mobile ?? '',
            'booking_no' => $booking->id ?? $enquiry->booking_no ?? $enquiry->x8_booking_no ?? '',
            'votf_no' => $booking->votf_no ?? $enquiry->oem_otf_no ?? '',
            'vehicle_registration_no' => $enquiry->vehicle_no ?? '',
        ];
    }
}
// changing the demo document
