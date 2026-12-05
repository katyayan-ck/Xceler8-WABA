<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-109 (owner 06-10): grant the permissions added in DEC-099 … DEC-108 to the designations that already hold the
 * related permission — "the same people as today". Superadmin keeps everything. Idempotent: a grant that exists is
 * left alone, a missing source permission grants nothing. down() takes these permissions back from every designation
 * except superadmin (before this migration only superadmin held them).
 */
return new class extends Migration
{
    /** New permission => the permissions whose holders get it. */
    private const RULES = [
        'sys.audt.vw' => ['utl.settings.mg'],
        'sys.apid.vw' => ['utl.settings.mg'],
        'utl.supp.ad' => ['utl.settings.mg'],
        'utl.supp.exec' => ['utl.settings.mg'],
        'utl.import.vw' => ['fin.gen.im', 'ins.gen.im', 'rto.gen.im', 'sls.enqr.im', 'org.user.im'],
        'veh.cont.vw' => ['veh.var.vw'],
        'veh.cont.ed' => ['veh.var.ed'],
        'veh.cmpr.vw' => ['sls.quot.vw', 'veh.var.vw'],
        'sls.bkng.order_approve' => ['sls.bkng.order_verify'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions') || ! Schema::hasTable('xlr8_iam_role_has_permissions')) {
            return;
        }
        foreach (self::RULES as $permission => $sources) {
            $id = $this->permissionId($permission);
            if ($id === null) {
                continue;   // not minted on this database (its own migration did not run) — nothing to grant
            }
            $sourceIds = DB::table('xlr8_iam_permissions')->whereIn('name', $sources)->where('guard_name', 'web')->pluck('id');
            $roleIds = DB::table('xlr8_iam_role_has_permissions')->whereIn('permission_id', $sourceIds)->distinct()->pluck('role_id');
            foreach ($roleIds as $roleId) {
                DB::table('xlr8_iam_role_has_permissions')->insertOrIgnore(['permission_id' => $id, 'role_id' => $roleId]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions') || ! Schema::hasTable('xlr8_iam_role_has_permissions')) {
            return;
        }
        $superadmin = DB::table('xlr8_admin_designation')->where('name', 'superadmin')->where('guard_name', 'web')->value('id');
        foreach (array_keys(self::RULES) as $permission) {
            $id = $this->permissionId($permission);
            if ($id !== null) {
                DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $id)
                    ->when($superadmin, fn ($q) => $q->where('role_id', '!=', $superadmin))->delete();
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function permissionId(string $name): ?int
    {
        $id = DB::table('xlr8_iam_permissions')->where('name', $name)->where('guard_name', 'web')->value('id');

        return $id !== null ? (int) $id : null;
    }
};
