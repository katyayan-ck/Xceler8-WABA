<?php

declare(strict_types=1);

namespace App\Services\IAM;

use App\Models\IAM\ModelHasPermission;
use App\Models\IAM\Permission;
use App\Models\IAM\Role;
use App\Models\IAM\UserPermissionDenial;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * The rights mapping: designation → permission codes in `config/designation_permissions.php` (DEC-218, owner 24-10:
 * strict reset to `permission-roles.xlsx`) and, since DEC-335, person → extra codes in `config/user_permissions.php`
 * (by employee code; `prefix.*` = every code of the prefix). `apply()` makes every designation hold exactly its listed
 * codes (none when not listed), every listed person hold exactly their listed codes as direct grants (denials cleared),
 * and removes the direct grants and denials of everyone not listed. The superadmin is never touched (it bypasses every
 * check). Used by the DEC-218 migration, `RolePermissionSeeder` and `php artisan iam:apply-designation-permissions`.
 *
 *   app(DesignationPermissionMapService::class)->apply(dryRun: true);
 *   // ['designations' => 74, 'listed' => 26, 'granted' => 112, 'removed' => 2231, 'direct_grants' => 0, 'denials' => 0,
 *   //  'users_listed' => 2, 'user_granted' => 0, 'user_removed' => 0, 'users_missing' => [],
 *   //  'unknown' => [], 'changes' => ['SLS_CONS' => ['before' => 31, 'after' => 12], …]]
 */
final class DesignationPermissionMapService
{
    /** Inject the role-permission writer and the per-user override writer. */
    public function __construct(
        private readonly RolePermissionService $rolePermissions,
        private readonly UserPermissionOverrideService $overrides,
    ) {}

    /**
     * The designation mapping: designation code => permission codes.
     *
     * @return array<string, list<string>>
     */
    public function mapping(): array
    {
        return array_map(fn (array $codes) => array_values(array_unique($codes)), (array) config('designation_permissions', []));
    }

    /**
     * DEC-335: the per-user mapping, patterns resolved: employee code => permission codes.
     *
     * @return array<string, list<string>>
     */
    public function userMapping(): array
    {
        $known = Permission::query()->where('guard_name', 'web')->pluck('name')->all();
        $out = [];
        foreach ((array) config('user_permissions', []) as $empCode => $patterns) {
            $codes = [];
            foreach ((array) $patterns as $pattern) {
                $codes = array_merge($codes, $this->resolve((string) $pattern, $known));
            }
            $out[strtoupper((string) $empCode)] = array_values(array_unique($codes));
        }

        return $out;
    }

    /**
     * Codes in the mappings that are not minted (a pattern that matches nothing counts), and designation codes that do
     * not exist.
     *
     * @return list<string>
     */
    public function unknown(): array
    {
        $known = Permission::query()->where('guard_name', 'web')->pluck('name')->all();
        $roles = Role::query()->where('guard_name', 'web')->pluck('code')->all();
        $out = [];
        foreach ($this->mapping() as $designation => $codes) {
            if (! in_array($designation, $roles, true)) {
                $out[] = "designation {$designation}";
            }
            foreach (array_diff($codes, $known) as $code) {
                $out[] = "{$designation}: {$code}";
            }
        }
        foreach ((array) config('user_permissions', []) as $empCode => $patterns) {
            foreach ((array) $patterns as $pattern) {
                if ($this->resolve((string) $pattern, $known) === []) {
                    $out[] = "{$empCode}: {$pattern}";
                }
            }
        }

        return $out;
    }

    /**
     * Apply both mappings (or only report them with `$dryRun`). Refuses when a code, pattern or designation is unknown.
     * `direct_grants` / `denials` count what is removed from people who are not listed.
     *
     * @return array{designations: int, listed: int, granted: int, removed: int, direct_grants: int, denials: int, users_listed: int, user_granted: int, user_removed: int, users_missing: list<string>, unknown: list<string>, changes: array<string, array{before: int, after: int}>}
     */
    public function apply(bool $dryRun = false): array
    {
        $mapping = $this->mapping();
        $unknown = $this->unknown();
        $report = ['designations' => 0, 'listed' => count($mapping), 'granted' => 0, 'removed' => 0, 'direct_grants' => 0,
            'denials' => 0, 'users_listed' => 0, 'user_granted' => 0, 'user_removed' => 0, 'users_missing' => [],
            'unknown' => $unknown, 'changes' => []];
        if ($unknown !== []) {
            return $report;
        }

        $roles = Role::query()->where('guard_name', 'web')->where('name', '!=', 'superadmin')->with('permissions:id,name')->get();
        foreach ($roles as $role) {
            $now = $role->permissions->pluck('name')->all();
            $new = $mapping[$role->code] ?? [];
            $report['designations']++;
            $report['granted'] += count(array_diff($new, $now));
            $report['removed'] += count(array_diff($now, $new));
            if (array_diff($now, $new) !== [] || array_diff($new, $now) !== []) {
                $report['changes'][(string) $role->code] = ['before' => count($now), 'after' => count($new)];
            }
        }

        // DEC-335: the listed people (by employee code) and their exact direct grants
        $userMapping = $this->userMapping();
        $listed = User::query()->withoutGlobalScopes()->whereIn('emp_code', array_keys($userMapping))->with('permissions:id,name')->get()
            ->keyBy(fn (User $u) => strtoupper((string) $u->emp_code));
        $report['users_missing'] = array_values(array_diff(array_keys($userMapping), $listed->keys()->all()));
        $report['users_listed'] = $listed->count();
        foreach ($listed as $empCode => $user) {
            $now = $user->permissions->pluck('name')->all();
            $report['user_granted'] += count(array_diff($userMapping[$empCode], $now));
            $report['user_removed'] += count(array_diff($now, $userMapping[$empCode]));
        }
        $listedIds = $listed->pluck('id')->all();
        $morph = (new User)->getMorphClass();
        $report['direct_grants'] = ModelHasPermission::query()->where('model_type', $morph)->whereNotIn('model_id', $listedIds)->count();
        $report['denials'] = UserPermissionDenial::query()->whereNotIn('user_id', $listedIds)->count();
        if ($dryRun) {
            return $report;
        }

        $unlistedIds = ModelHasPermission::query()->where('model_type', $morph)->whereNotIn('model_id', $listedIds)->distinct()->pluck('model_id')
            ->merge(UserPermissionDenial::query()->whereNotIn('user_id', $listedIds)->distinct()->pluck('user_id'))->unique()->values();
        DB::transaction(function () use ($roles, $mapping, $listed, $userMapping, $unlistedIds): void {
            foreach ($roles as $role) {
                $this->rolePermissions->syncExact($role, $mapping[$role->code] ?? []);
            }
            foreach ($listed as $empCode => $user) {
                $this->overrides->syncDirect($user, $userMapping[$empCode]);
            }
            foreach (User::query()->withoutGlobalScopes()->whereIn('id', $unlistedIds)->get() as $user) {
                $this->overrides->clearOverrides($user);
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $report;
    }

    /**
     * The minted codes of one entry: the code itself, or every code of the prefix for `prefix.*`.
     *
     * @param  list<string>  $known
     * @return list<string>
     */
    private function resolve(string $pattern, array $known): array
    {
        if (str_ends_with($pattern, '*')) {
            $prefix = substr($pattern, 0, -1);

            return array_values(array_filter($known, fn (string $c) => str_starts_with($c, $prefix)));
        }

        return in_array($pattern, $known, true) ? [$pattern] : [];
    }
}
