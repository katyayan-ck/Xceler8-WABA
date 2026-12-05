<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-350 (owner 04-12): the Service process Repair orders (RORD) and its right `srv.rord.vw` (Service → RO Wise Detail),
 * granted to the superadmin designation and to Tejesvi (BMPL-0774) per user (also listed in config/user_permissions.php,
 * DEC-335). The per-user grant it adds is noted in `storage/app/private/migration-backups/dec350-{database}.json`; down()
 * removes the grants, the right and the process.
 */
return new class extends Migration
{
    private const PROCESS = ['RORD', 'Repair orders', 'Service → RO Wise Detail: one row per repair order (DEC-350)'];

    private const PERMISSION = 'srv.rord.vw';

    private const USERS = ['BMPL-0774'];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions') || ! Schema::hasTable('xlr8_iam_process')) {
            return;
        }
        $now = now();
        [$process, $name, $text] = self::PROCESS;
        if (! DB::table('xlr8_iam_process')->where('code', $process)->exists()) {
            DB::table('xlr8_iam_process')->insert(['module_code' => 'SRV', 'code' => $process, 'name' => $name, 'description' => $text,
                'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        if (! DB::table('xlr8_iam_permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->exists()) {
            DB::table('xlr8_iam_permissions')->insert(['name' => self::PERMISSION, 'guard_name' => 'web', 'module_code' => 'SRV',
                'process_code' => $process, 'description' => 'View the RO Wise Detail list (Service → RO Wise Detail)',
                'created_at' => $now, 'updated_at' => $now]);
        }
        $permissionId = DB::table('xlr8_iam_permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->value('id');
        foreach (DB::table(config('permission.table_names.roles'))->where('name', 'superadmin')->where('guard_name', 'web')->pluck('id') as $roleId) {
            DB::table('xlr8_iam_role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
        }
        $granted = [];
        $userClass = config('auth.providers.users.model', 'App\\Models\\User');
        if (Schema::hasTable('users') && Schema::hasTable('xlr8_iam_model_has_permissions')) {
            foreach (self::USERS as $code) {
                $userId = DB::table('users')->where('emp_code', $code)->value('id');
                if ($userId === null) {
                    continue;
                }
                $row = ['permission_id' => $permissionId, 'model_type' => $userClass, 'model_id' => $userId];
                if (! DB::table('xlr8_iam_model_has_permissions')->where($row)->exists()) {
                    DB::table('xlr8_iam_model_has_permissions')->insert($row);
                    $granted[] = $userId;
                }
            }
        }
        Storage::disk('local')->put($this->notePath(), (string) json_encode(['granted' => $granted]));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions')) {
            return;
        }
        $ids = DB::table('xlr8_iam_permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->pluck('id');
        DB::table('xlr8_iam_role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('xlr8_iam_model_has_permissions')->whereIn('permission_id', $ids)->delete();
        if (Schema::hasTable('xlr8_iam_user_permission_denials') && Schema::hasColumn('xlr8_iam_user_permission_denials', 'permission_id')) {
            DB::table('xlr8_iam_user_permission_denials')->whereIn('permission_id', $ids)->delete();
        }
        DB::table('xlr8_iam_permissions')->whereIn('id', $ids)->delete();
        DB::table('xlr8_iam_process')->where('code', self::PROCESS[0])->delete();
        Storage::disk('local')->delete($this->notePath());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function notePath(): string
    {
        return 'private/migration-backups/dec350-'.DB::getDatabaseName().'.json';
    }
};
