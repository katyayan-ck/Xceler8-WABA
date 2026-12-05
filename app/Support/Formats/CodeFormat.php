<?php

declare(strict_types=1);

namespace App\Support\Formats;

use App\Models\Admin\Branch;
use App\Models\Admin\Department;
use App\Models\Admin\Designation;
use App\Models\Admin\Division;
use App\Models\Admin\Employee;
use App\Models\Admin\Location;
use App\Models\Admin\Person;
use App\Models\Admin\Vertical;
use App\Models\IAM\Module;
use App\Models\IAM\Permission;
use App\Models\IAM\Process;
use App\Models\Utilities\KeyValue\Keyvalue;
use App\Models\Utilities\KeyValue\KeywordMaster;
use App\Models\Vehicle\Segment;
use App\Models\Vehicle\SubSegment;
use App\Models\Vehicle\Variant;
use App\Models\Vehicle\VehicleModel;
use App\Support\Permissions\PermissionCode;
use InvalidArgumentException;

/**
 * The code-format registry (DEC-217 B-14, to-do 1.13 / F4): one definition per code family — its pattern, an example
 * and, for stored codes, the model / column that holds it. The data dictionary in FRS 02 is generated from the same
 * list; entity services validate through it (`Field::code(…)->family('branch')`, rule `App\Rules\CodeFormat`);
 * `php artisan formats:audit` reports stored values that break it; `CodeLiteralFormatTest` checks code literals.
 *
 * Most families take the general code shape (each field keeps its own length limit); only the rules that already
 * existed or have a reason are stricter — permission names (DEC-104), employee `BMPL-####`, the generated person code,
 * and keyword master codes without a hyphen (so `FUEL-TYPE` cannot duplicate `FUEL_TYPE`). Local audit 24-10: every
 * stored code fits. Changing a pattern never rewrites stored codes.
 *
 *   CodeFormat::matches('branch', 'BKN');        // true
 *   CodeFormat::example('employee');             // 'BMPL-0018'
 */
final class CodeFormat
{
    /**
     * family => [pattern, example, plain-English rule, model|null, column|null]
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: class-string|null, 4: string|null}>
     */
    /** The general code shape (DEC-049 / `Field::code()`): capital letters / digits, parts joined by one - or _. */
    private const CODE = '/^[A-Z0-9]+([_-][A-Z0-9]+)*$/';

    private const CODE_RULE = 'capital letters / digits, parts joined by one - or _';

    private const FAMILIES = [
        'permission' => [PermissionCode::PATTERN, 'sls.bkng.cr', 'module.process.activity, lower case (DEC-104)', Permission::class, 'name'],
        'module' => [self::CODE, 'SLS', self::CODE_RULE, Module::class, 'code'],
        'process' => [self::CODE, 'BKNG', self::CODE_RULE, Process::class, 'code'],
        'designation' => [self::CODE, 'SLS_CONS', self::CODE_RULE, Designation::class, 'code'],
        'branch' => [self::CODE, 'BKN', self::CODE_RULE, Branch::class, 'code'],
        'department' => [self::CODE, 'SLS', self::CODE_RULE, Department::class, 'code'],
        'division' => [self::CODE, 'MECH_C', self::CODE_RULE, Division::class, 'code'],
        'vertical' => [self::CODE, 'NC', self::CODE_RULE, Vertical::class, 'code'],
        'location' => [self::CODE, 'BKN', self::CODE_RULE, Location::class, 'code'],
        'person' => ['/^(PERS-[0-9]{6}|SUP[0-9]{3})$/', 'PERS-000123', 'PERS- and 6 digits (generated; SUP### = the seeded superadmin)', Person::class, 'person_code'],
        'employee' => ['/^BMPL-[0-9]{4}$/', 'BMPL-0018', 'BMPL- and 4 digits', Employee::class, 'code'],
        'segment' => [self::CODE, 'PV', self::CODE_RULE, Segment::class, 'code'],
        'subsegment' => [self::CODE, 'NXUV', self::CODE_RULE, SubSegment::class, 'code'],
        'model' => [self::CODE, 'SCORPIO-N', self::CODE_RULE, VehicleModel::class, 'code'],
        'variant' => [self::CODE, 'AZ1116YJT2A4FA01WQ', self::CODE_RULE, Variant::class, 'code'],
        'keyword_master' => ['/^[A-Z0-9]+(_[A-Z0-9]+)*$/', 'FUEL_TYPE', 'capital letters / digits joined by _ (no hyphen, so FUEL-TYPE cannot duplicate FUEL_TYPE)', KeywordMaster::class, 'code'],
        'keyword_value' => ['/^[A-Z0-9]+([_-]+[A-Z0-9]+)*$/', 'DIESEL', 'capital letters / digits joined by - or _', Keyvalue::class, 'code'],
        // code-only families (checked on the literals in code, CodeLiteralFormatTest)
        'setting_key' => ['/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)+$/', 'security.csp_mode', 'lower-case dotted', null, null],
        'route_name' => ['/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', 'sales.booking.index', 'lower-case dotted, - inside a part', null, null],
        'result_code' => ['/^[A-Z][A-Z0-9]*(_[A-Z0-9]+)*$/', 'PRICING_NOT_FOUND', 'capital letters joined by _', null, null],
        'entity_type' => ['/^[A-Z][A-Z0-9]*(_[A-Z0-9]+)*$/', 'QUOTE', 'capital letters joined by _, max 20', null, null],
    ];

    /** @return list<string> every family name */
    public static function families(): array
    {
        return array_keys(self::FAMILIES);
    }

    /** The family's regular expression. */
    public static function pattern(string $family): string
    {
        return self::definition($family)[0];
    }

    /** A valid example of the family. */
    public static function example(string $family): string
    {
        return self::definition($family)[1];
    }

    /** The rule in words, with the example: "2–5 capital letters (e.g. PV)". */
    public static function describe(string $family): string
    {
        return self::definition($family)[2].' (e.g. '.self::example($family).')';
    }

    /** Whether a value fits the family (a blank value is not checked here — `required` decides). */
    public static function matches(string $family, ?string $value): bool
    {
        return $value === null || $value === '' || preg_match(self::pattern($family), $value) === 1;
    }

    /**
     * The stored families: family => [model class, column].
     *
     * @return array<string, array{0: class-string, 1: string}>
     */
    public static function stored(): array
    {
        $out = [];
        foreach (self::FAMILIES as $family => [, , , $model, $column]) {
            if ($model !== null && $column !== null) {
                $out[$family] = [$model, $column];
            }
        }

        return $out;
    }

    /** @return array{0: string, 1: string, 2: string, 3: class-string|null, 4: string|null} */
    private static function definition(string $family): array
    {
        return self::FAMILIES[$family] ?? throw new InvalidArgumentException("Unknown code family {$family}.");
    }
}
