<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-163 (owner 15-10-2026): CRM feedback → internal concerns.
 *
 * - `xlr8_crm_feedback.concern_status` widens to VARCHAR(20) for OPEN / CLOSED_SATISFIED / CLOSED_DISSATISFIED (rows
 *   closed before keep `CLOSED`).
 * - New permission `sls.cncn.ed` (add remarks to and close concerns, IAM process SLS.CNCN), granted to every
 *   designation and user that holds `sls.fdbk.ed` today, so nobody loses the close action, and to superadmin.
 */
return new class extends Migration
{
    private const NAME = 'sls.cncn.ed';

    public function up(): void
    {
        if (Schema::hasColumn('xlr8_crm_feedback', 'concern_status')) {
            Schema::table('xlr8_crm_feedback', function (Blueprint $table) {
                $table->string('concern_status', 20)->nullable()->change();
            });
        }

        if (! Schema::hasTable('xlr8_iam_permissions')) {
            return;
        }
        $now = now();
        if (Schema::hasTable('xlr8_iam_process') && ! DB::table('xlr8_iam_process')->where('module_code', 'SLS')->where('code', 'CNCN')->exists()) {
            DB::table('xlr8_iam_process')->insert(['module_code' => 'SLS', 'code' => 'CNCN', 'name' => 'Concerns',
                'description' => 'Concerns (DEC-151)', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        $id = $this->permissionId(self::NAME) ?? DB::table('xlr8_iam_permissions')->insertGetId([
            'name' => self::NAME, 'guard_name' => 'web', 'module_code' => 'SLS', 'process_code' => 'CNCN',
            'description' => 'Add remarks to concerns and close them (Sales).', 'created_at' => $now, 'updated_at' => $now,
        ]);

        $roles = collect();
        $models = collect();
        if ($close = $this->permissionId('sls.fdbk.ed')) {
            $roles = DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $close)->pluck('role_id');
            $models = DB::table('xlr8_iam_model_has_permissions')->where('permission_id', $close)->get(['model_type', 'model_id']);
        }
        if ($superadmin = DB::table('xlr8_admin_designation')->where('name', 'superadmin')->where('guard_name', 'web')->value('id')) {
            $roles->push($superadmin);
        }
        foreach ($roles->unique() as $role) {
            if (! DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $id)->where('role_id', $role)->exists()) {
                DB::table('xlr8_iam_role_has_permissions')->insert(['permission_id' => $id, 'role_id' => $role]);
            }
        }
        foreach ($models as $m) {
            if (! DB::table('xlr8_iam_model_has_permissions')->where('permission_id', $id)->where('model_type', $m->model_type)->where('model_id', $m->model_id)->exists()) {
                DB::table('xlr8_iam_model_has_permissions')->insert(['permission_id' => $id, 'model_type' => $m->model_type, 'model_id' => $m->model_id]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (Schema::hasTable('xlr8_iam_permissions') && ($id = $this->permissionId(self::NAME))) {
            DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $id)->delete();
            DB::table('xlr8_iam_model_has_permissions')->where('permission_id', $id)->delete();
            DB::table('xlr8_iam_permissions')->where('id', $id)->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
        // The column stays VARCHAR(20): narrowing it back would cut the new status values.
    }

    private function permissionId(string $name): ?int
    {
        $id = DB::table('xlr8_iam_permissions')->where('name', $name)->where('guard_name', 'web')->value('id');

        return $id ? (int) $id : null;
    }
};
