<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-343 (owner 29-11: the production package carries every database / rights fix): the hand steps of the 28-11 package
 * become one migration, so `php artisan migrate` on crm.xceler8.in applies them.
 *
 * 1. Rights, ADDITIVE ONLY: every designation in config/designation_permissions.php gets the listed codes it lacks, and
 *    every person in config/user_permissions.php (DEC-335 / DEC-336) the listed codes they lack. Nothing is removed (the
 *    full `iam:apply-designation-permissions --apply` stays a separate step after its dry run). Covers DEC-318 (WhatsApp
 *    rights of the sales chain), DEC-332 (CXH), DEC-340 (Price List right holders), DEC-342 (VIN Year Codes).
 * 2. DEC-318: DGM BMPL-0135 and CEO BMPL-0019 see every branch and location — their active branch / location scope
 *    rows are deactivated (no rows = ALL, DEC-089; rows kept, as UserScopeService::revoke()).
 * 3. BUG-330: synonym Location NOKHA_SMART → NOK (Nokha), if missing.
 * 4. DEC-342: VIN Year Code 2026-27 = character S at position 1, if the year has no row.
 *
 * What it adds or changes is noted in `storage/app/private/migration-backups/dec343-{database}.json`; down() undoes exactly that.
 */
return new class extends Migration
{
    /** DEC-318: the people who see every branch and location. */
    private const ALL_BRANCHES = ['BMPL-0135', 'BMPL-0019'];

    public function up(): void
    {
        $note = ['role_grants' => [], 'user_grants' => [], 'scopes' => [], 'synonym' => null, 'vin' => null];
        $now = now();

        if (Schema::hasTable('xlr8_iam_permissions') && Schema::hasTable('xlr8_iam_role_has_permissions') && Schema::hasTable('xlr8_admin_designation')) {
            $known = DB::table('xlr8_iam_permissions')->where('guard_name', 'web')->pluck('id', 'name')->all();
            foreach ((array) config('designation_permissions', []) as $designation => $codes) {
                $roleId = DB::table('xlr8_admin_designation')->where('code', $designation)->where('guard_name', 'web')->value('id');
                if ($roleId === null) {
                    continue;
                }
                $have = DB::table('xlr8_iam_role_has_permissions')->where('role_id', $roleId)->pluck('permission_id')->all();
                foreach (array_unique((array) $codes) as $code) {
                    $pid = $known[$code] ?? null;
                    if ($pid !== null && ! in_array($pid, $have, true)) {
                        DB::table('xlr8_iam_role_has_permissions')->insert(['permission_id' => $pid, 'role_id' => $roleId]);
                        $note['role_grants'][] = [$pid, $roleId];
                        $have[] = $pid;
                    }
                }
            }
            if (Schema::hasTable('xlr8_iam_model_has_permissions')) {
                foreach ((array) config('user_permissions', []) as $empCode => $patterns) {
                    $userId = DB::table('users')->where('emp_code', $empCode)->value('id');
                    if ($userId === null) {
                        continue;
                    }
                    $have = DB::table('xlr8_iam_model_has_permissions')->where('model_type', 'App\Models\User')->where('model_id', $userId)->pluck('permission_id')->all();
                    foreach ((array) $patterns as $pattern) {
                        $prefix = str_ends_with((string) $pattern, '*') ? substr((string) $pattern, 0, -1) : null;
                        foreach ($known as $name => $pid) {
                            $match = $prefix !== null ? str_starts_with($name, $prefix) : $name === $pattern;
                            if ($match && ! in_array($pid, $have, true)) {
                                DB::table('xlr8_iam_model_has_permissions')->insert(['permission_id' => $pid, 'model_type' => 'App\Models\User', 'model_id' => $userId]);
                                $note['user_grants'][] = [$pid, $userId];
                                $have[] = $pid;
                            }
                        }
                    }
                }
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        if (Schema::hasTable('xlr8_admin_user_scopes')) {
            foreach (self::ALL_BRANCHES as $empCode) {
                $userId = DB::table('users')->where('emp_code', $empCode)->value('id');
                if ($userId === null) {
                    continue;
                }
                $ids = DB::table('xlr8_admin_user_scopes')->where('user_id', $userId)->whereIn('scope_type', ['branch', 'location'])
                    ->where('is_active', 1)->whereNull('deleted_at')->pluck('id')->all();
                if ($ids !== []) {
                    DB::table('xlr8_admin_user_scopes')->whereIn('id', $ids)->update(['is_active' => 0, 'to_date' => $now->toDateString(), 'updated_at' => $now]);
                    $note['scopes'] = array_merge($note['scopes'], $ids);
                }
            }
        }

        if (Schema::hasTable('xlr8_utils_synonyms')
            && ! DB::table('xlr8_utils_synonyms')->where('entity_type', 'Location')->where('synonym', 'NOKHA_SMART')->whereNull('deleted_at')->exists()) {
            $note['synonym'] = DB::table('xlr8_utils_synonyms')->insertGetId(['entity_type' => 'Location', 'canonical' => 'NOK', 'synonym' => 'NOKHA_SMART',
                'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }

        if (Schema::hasTable('xlr8_vehicle_vin_year_codes')
            && ! DB::table('xlr8_vehicle_vin_year_codes')->where('financial_year', '2026-27')->exists()) {
            $note['vin'] = DB::table('xlr8_vehicle_vin_year_codes')->insertGetId(['financial_year' => '2026-27', 'position' => 1, 'year_char' => 'S',
                'remarks' => 'Owner 28-11: chassis numbers starting with S are of the current year', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }

        Storage::disk('local')->put($this->notePath(), (string) json_encode($note));
    }

    public function down(): void
    {
        if (! Storage::disk('local')->exists($this->notePath())) {
            return;
        }
        $note = (array) json_decode((string) Storage::disk('local')->get($this->notePath()), true);
        foreach ($note['role_grants'] ?? [] as [$pid, $roleId]) {
            DB::table('xlr8_iam_role_has_permissions')->where(['permission_id' => $pid, 'role_id' => $roleId])->delete();
        }
        foreach ($note['user_grants'] ?? [] as [$pid, $userId]) {
            DB::table('xlr8_iam_model_has_permissions')->where(['permission_id' => $pid, 'model_type' => 'App\Models\User', 'model_id' => $userId])->delete();
        }
        if (($note['scopes'] ?? []) !== []) {
            DB::table('xlr8_admin_user_scopes')->whereIn('id', $note['scopes'])->update(['is_active' => 1, 'to_date' => null, 'updated_at' => now()]);
        }
        if (! empty($note['synonym'])) {
            DB::table('xlr8_utils_synonyms')->where('id', $note['synonym'])->delete();
        }
        if (! empty($note['vin'])) {
            DB::table('xlr8_vehicle_vin_year_codes')->where('id', $note['vin'])->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Storage::disk('local')->delete($this->notePath());
    }

    /** Where up() notes what it changed (per database). */
    private function notePath(): string
    {
        return 'private/migration-backups/dec343-'.DB::connection()->getDatabaseName().'.json';
    }
};
