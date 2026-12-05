<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-296 (owner 19-11 / 20-11: "give different rights and remove the before rights as different people will have
 * different duties … simply assign all of them to the super admin for now"): one process with an import (`im`) and a
 * blank-export (`ex`) right per OEM workbook — SLS · RBST Retail, Billing & Stock; CLMD Claim Data; CNCD Concern Data
 * (Sales page); SBDT service Business Data; SCND service Concern Data — granted to the superadmin designation. The
 * earlier rights `sls.dmsr.*` (Retail / Billing / Stock / Claims) and `sls.srvr.*` (Sarathi service workbook) are
 * deleted with their grants and processes (held by no designation or user on 20-11).
 * down() removes the new rights and processes and restores the earlier ones (without grants).
 */
return new class extends Migration
{
    /** process code => [name, description, [permission => description]] */
    private const PROCESSES = [
        'RBST' => ['Retail, Billing & Stock', 'OEM workbook: Retail, Billing, Stock (DEC-296)', [
            'sls.rbst.im' => 'Import the Retail, Billing & Stock workbook (Sales imports)',
            'sls.rbst.ex' => 'Export the blank Retail, Billing & Stock workbook (Sales imports)',
        ]],
        'CLMD' => ['Claim Data', 'OEM workbook: Exchange, Corporate, Loyalty, ORC, Online GST, CSD claims (DEC-296)', [
            'sls.clmd.im' => 'Import the Claim Data workbook (Sales imports)',
            'sls.clmd.ex' => 'Export the blank Claim Data workbook (Sales imports)',
        ]],
        'CNCD' => ['Concern Data (sales)', 'OEM workbook: Pre Sales, Post Sales, ITC concerns (DEC-296)', [
            'sls.cncd.im' => 'Import the Concern Data workbook (Sales imports)',
            'sls.cncd.ex' => 'Export the blank Concern Data workbook (Sales imports)',
        ]],
        'SBDT' => ['Service Business Data', 'Sarathi workbook: RO Open, Lab, RO Billed, PIR, PRR, PRO (DEC-296)', [
            'sls.sbdt.im' => 'Import the service Business Data workbook (Service imports)',
            'sls.sbdt.ex' => 'Export the blank service Business Data workbook (Service imports)',
        ]],
        'SCND' => ['Service Concern Data', 'Sarathi workbook: WAO, WAC, Concerns (DEC-296)', [
            'sls.scnd.im' => 'Import the service Concern Data workbook (Service imports)',
            'sls.scnd.ex' => 'Export the blank service Concern Data workbook (Service imports)',
        ]],
    ];

    /** The rights and processes this migration retires (as DEC-265 / DEC-267 created them, for down()). */
    private const RETIRED = [
        'DMSR' => ['OEM DMS reports', 'Retail, Billing, Stock and Claims workbook (DEC-265)', [
            'sls.dmsr.im' => 'Import the OEM Retail / Billing / Stock / Claims workbook (Sales imports)',
            'sls.dmsr.ex' => 'Export the blank OEM Retail / Billing / Stock / Claims workbook (Sales imports)',
        ]],
        'SRVR' => ['OEM service reports', 'Service workbook from Sarathi: RO Open, Lab, RO Billed, PIR, PRR, PRO, WAO, WAC (DEC-267)', [
            'sls.srvr.im' => 'Import the OEM service workbook from Sarathi (Sales imports)',
            'sls.srvr.ex' => 'Export the blank OEM service workbook (Sales imports)',
        ]],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions') || ! Schema::hasTable('xlr8_iam_process')) {
            return;
        }
        $this->remove(self::RETIRED);
        $this->add(self::PROCESSES);

        if (Schema::hasTable('xlr8_iam_role_has_permissions')) {
            $roleIds = DB::table(config('permission.table_names.roles'))->where('name', 'superadmin')->where('guard_name', 'web')->pluck('id');
            $permissionIds = DB::table('xlr8_iam_permissions')->whereIn('name', $this->names(self::PROCESSES))->where('guard_name', 'web')->pluck('id');
            foreach ($roleIds as $roleId) {
                foreach ($permissionIds as $permissionId) {
                    DB::table('xlr8_iam_role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
                }
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions') || ! Schema::hasTable('xlr8_iam_process')) {
            return;
        }
        $this->remove(self::PROCESSES);
        $this->add(self::RETIRED);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @param  array<string, array{0: string, 1: string, 2: array<string, string>}>  $processes */
    private function add(array $processes): void
    {
        $now = now();
        foreach ($processes as $code => [$name, $description, $permissions]) {
            if (! DB::table('xlr8_iam_process')->where('code', $code)->exists()) {
                DB::table('xlr8_iam_process')->insert(['module_code' => 'SLS', 'code' => $code, 'name' => $name,
                    'description' => $description, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
            }
            foreach ($permissions as $permission => $permissionDescription) {
                if (! DB::table('xlr8_iam_permissions')->where('name', $permission)->where('guard_name', 'web')->exists()) {
                    DB::table('xlr8_iam_permissions')->insert(['name' => $permission, 'guard_name' => 'web', 'module_code' => 'SLS',
                        'process_code' => $code, 'description' => $permissionDescription, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        }
    }

    /** @param  array<string, array{0: string, 1: string, 2: array<string, string>}>  $processes */
    private function remove(array $processes): void
    {
        $ids = DB::table('xlr8_iam_permissions')->whereIn('name', $this->names($processes))->where('guard_name', 'web')->pluck('id');
        DB::table('xlr8_iam_role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('xlr8_iam_model_has_permissions')->whereIn('permission_id', $ids)->delete();
        if (Schema::hasTable('xlr8_iam_user_permission_denials') && Schema::hasColumn('xlr8_iam_user_permission_denials', 'permission_id')) {
            DB::table('xlr8_iam_user_permission_denials')->whereIn('permission_id', $ids)->delete();
        }
        DB::table('xlr8_iam_permissions')->whereIn('id', $ids)->delete();
        DB::table('xlr8_iam_process')->whereIn('code', array_keys($processes))->delete();
    }

    /**
     * @param  array<string, array{0: string, 1: string, 2: array<string, string>}>  $processes
     * @return list<string>
     */
    private function names(array $processes): array
    {
        return array_merge(...array_values(array_map(fn (array $p) => array_keys($p[2]), $processes)));
    }
};
