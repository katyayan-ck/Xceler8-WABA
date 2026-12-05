<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-123 (owner 09-10, lite): WhatsApp campaign permissions on a new SLS process `WCMP`:
 *   - `sls.wcmp.mg`        manage campaigns — create / edit / delete the saved enquiry filters (the audiences);
 *   - `sls.wcmp.broadcast` blast messages — see the saved filters and fetch their data for sending.
 * Granted to superadmin only; the owner grants them to designations. Idempotent; down() removes them and the process.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'sls.wcmp.mg' => 'Manage WhatsApp campaigns: create, edit and delete the saved enquiry filters (Sales).',
        'sls.wcmp.broadcast' => 'Blast messages: see the saved enquiry filters and fetch their data for sending (Sales).',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions') || ! Schema::hasTable('xlr8_iam_process')) {
            return;
        }
        $now = now();
        if (! DB::table('xlr8_iam_process')->where('module_code', 'SLS')->where('code', 'WCMP')->exists()) {
            DB::table('xlr8_iam_process')->insert(['module_code' => 'SLS', 'code' => 'WCMP', 'name' => 'Whatsapp Campaign',
                'description' => 'WhatsApp campaigns: saved enquiry filters (audiences) and message blasts', 'is_active' => 1,
                'created_at' => $now, 'updated_at' => $now]);
        }
        $roleId = DB::table('xlr8_admin_designation')->where('name', 'superadmin')->where('guard_name', 'web')->value('id');
        foreach (self::PERMISSIONS as $name => $description) {
            $row = ['name' => $name, 'guard_name' => 'web', 'module_code' => 'SLS', 'process_code' => 'WCMP', 'created_at' => $now, 'updated_at' => $now];
            if (Schema::hasColumn('xlr8_iam_permissions', 'description')) {
                $row['description'] = $description;
            }
            $id = DB::table('xlr8_iam_permissions')->where('name', $name)->where('guard_name', 'web')->value('id')
                ?? DB::table('xlr8_iam_permissions')->insertGetId($row);
            if ($roleId && ! DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $id)->where('role_id', $roleId)->exists()) {
                DB::table('xlr8_iam_role_has_permissions')->insert(['permission_id' => $id, 'role_id' => $roleId]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions')) {
            return;
        }
        foreach (array_keys(self::PERMISSIONS) as $name) {
            $id = DB::table('xlr8_iam_permissions')->where('name', $name)->where('guard_name', 'web')->value('id');
            if ($id) {
                DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $id)->delete();
                DB::table('xlr8_iam_model_has_permissions')->where('permission_id', $id)->delete();
                DB::table('xlr8_iam_permissions')->where('id', $id)->delete();
            }
        }
        if (Schema::hasTable('xlr8_iam_process')) {
            DB::table('xlr8_iam_process')->where('module_code', 'SLS')->where('code', 'WCMP')->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
