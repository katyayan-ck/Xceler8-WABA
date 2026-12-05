<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-151 (owner 13-10): the permissions the site-map answers need.
 * - Foundation screens on their own codes: the org.brch / locn / dept / divn / desg codes exist; Vertical gets
 *   `org.vert.*` (new IAM process ORG.VERT). Every designation and user holding `org.entity.mg` today is granted the
 *   six screens' vw / cr / ed / dl codes here, so nobody loses access on deploy.
 * - Fee collection: `sls.fee.cr` (add fee), `sls.fee.ap` (verify).
 * - The coming-soon menu items' future view codes: `sls.crmv.vw`, `sls.actv.vw`, `sls.alrt.vw`, `sls.cncn.vw`,
 *   `sls.outs.vw`, `sls.clam.vw`, `acc.cshr.vw`, `acc.exec.vw`.
 * New codes go to the superadmin designation only (the owner grants the rest).
 */
return new class extends Migration
{
    /** module => [process => name] */
    private const PROCESSES = [
        'ORG' => ['VERT' => 'Vertical'],
        'SLS' => ['FEE' => 'Fee collection', 'CRMV' => 'CRM verifications', 'ACTV' => 'Activations', 'ALRT' => 'CRM alerts',
            'CNCN' => 'Concerns', 'OUTS' => 'Outstanding management', 'CLAM' => 'Claims'],
        'ACC' => ['CSHR' => 'Accounts cashier', 'EXEC' => 'Accounts executive'],
    ];

    /** permission => [module, process, description] */
    private const PERMISSIONS = [
        'org.vert.vw' => ['ORG', 'VERT', 'Open and view Vertical screens and records (Organization).'],
        'org.vert.cr' => ['ORG', 'VERT', 'Create new Vertical records (Organization).'],
        'org.vert.ed' => ['ORG', 'VERT', 'Edit existing Vertical records (Organization).'],
        'org.vert.dl' => ['ORG', 'VERT', 'Delete Vertical records (Organization).'],
        'sls.fee.cr' => ['SLS', 'FEE', 'Add registration fee collections (Sales).'],
        'sls.fee.ap' => ['SLS', 'FEE', 'Verify registration fee collections (Sales).'],
        'sls.crmv.vw' => ['SLS', 'CRMV', 'Open the CRM verification lists (Sales).'],
        'sls.actv.vw' => ['SLS', 'ACTV', 'Open the activations list (Sales).'],
        'sls.alrt.vw' => ['SLS', 'ALRT', 'Open the CRM alert lists (Sales).'],
        'sls.cncn.vw' => ['SLS', 'CNCN', 'Open the internal / Intello / escalated concern lists (Sales).'],
        'sls.outs.vw' => ['SLS', 'OUTS', 'Open the outstanding management lists (Sales).'],
        'sls.clam.vw' => ['SLS', 'CLAM', 'Open the claim lists (Sales).'],
        'acc.cshr.vw' => ['ACC', 'CSHR', 'Open the accounts cashier screens (Accounts).'],
        'acc.exec.vw' => ['ACC', 'EXEC', 'Open the accounts executive screens (Accounts).'],
    ];

    /** The six Foundation screens' codes, granted to whoever manages reference data today. */
    private const FOUNDATION = ['brch', 'locn', 'dept', 'divn', 'desg', 'vert'];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions') || ! Schema::hasTable('xlr8_iam_process')) {
            return;
        }
        $now = now();
        foreach (self::PROCESSES as $module => $processes) {
            foreach ($processes as $code => $name) {
                if (! DB::table('xlr8_iam_process')->where('module_code', $module)->where('code', $code)->exists()) {
                    DB::table('xlr8_iam_process')->insert(['module_code' => $module, 'code' => $code, 'name' => $name,
                        'description' => $name.' (DEC-151)', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        }

        $superadmin = DB::table('xlr8_admin_designation')->where('name', 'superadmin')->where('guard_name', 'web')->value('id');
        foreach (self::PERMISSIONS as $name => [$module, $process, $description]) {
            $id = $this->permissionId($name) ?? DB::table('xlr8_iam_permissions')->insertGetId([
                'name' => $name, 'guard_name' => 'web', 'module_code' => $module, 'process_code' => $process,
                'description' => $description, 'created_at' => $now, 'updated_at' => $now,
            ]);
            if ($superadmin) {
                $this->grantRole($id, (int) $superadmin);
            }
        }

        // DEC-151 #2: whoever has org.entity.mg keeps every Foundation screen
        $entity = $this->permissionId('org.entity.mg');
        if ($entity) {
            $roles = DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $entity)->pluck('role_id');
            $models = DB::table('xlr8_iam_model_has_permissions')->where('permission_id', $entity)->get(['model_type', 'model_id']);
            foreach (self::FOUNDATION as $screen) {
                foreach (['vw', 'cr', 'ed', 'dl'] as $act) {
                    $id = $this->permissionId("org.{$screen}.{$act}");
                    if (! $id) {
                        continue;
                    }
                    foreach ($roles as $role) {
                        $this->grantRole($id, (int) $role);
                    }
                    foreach ($models as $m) {
                        if (! DB::table('xlr8_iam_model_has_permissions')->where('permission_id', $id)->where('model_type', $m->model_type)->where('model_id', $m->model_id)->exists()) {
                            DB::table('xlr8_iam_model_has_permissions')->insert(['permission_id' => $id, 'model_type' => $m->model_type, 'model_id' => $m->model_id]);
                        }
                    }
                }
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
            $id = $this->permissionId($name);
            if ($id) {
                DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $id)->delete();
                DB::table('xlr8_iam_model_has_permissions')->where('permission_id', $id)->delete();
                DB::table('xlr8_iam_permissions')->where('id', $id)->delete();
            }
        }
        foreach (self::PROCESSES as $module => $processes) {
            DB::table('xlr8_iam_process')->where('module_code', $module)->whereIn('code', array_keys($processes))->delete();
        }
        // The Foundation grants added for org.entity.mg holders stay: removing them could take away grants the owner
        // made by hand after this migration.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function permissionId(string $name): ?int
    {
        $id = DB::table('xlr8_iam_permissions')->where('name', $name)->where('guard_name', 'web')->value('id');

        return $id ? (int) $id : null;
    }

    private function grantRole(int $permissionId, int $roleId): void
    {
        if (! DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $permissionId)->where('role_id', $roleId)->exists()) {
            DB::table('xlr8_iam_role_has_permissions')->insert(['permission_id' => $permissionId, 'role_id' => $roleId]);
        }
    }
};
