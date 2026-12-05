<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-267 (owner 13-11): the Retail sheet's phone takes whatever comes, up to 50 characters
 * (`xlr8_oem_retail_invoices.phone` 20 → 50); the process and rights of the OEM service workbook on the Sales imports
 * page — `SLS · SRVR` "OEM service reports", `sls.srvr.im` (import) / `sls.srvr.ex` (blank export), held by no
 * designation until the owner grants them. down() restores the width (values longer than 20 are cut) and removes the
 * rights with their grants.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'sls.srvr.im' => 'Import the OEM service workbook from Sarathi (Sales imports)',
        'sls.srvr.ex' => 'Export the blank OEM service workbook (Sales imports)',
    ];

    public function up(): void
    {
        if (Schema::hasColumn('xlr8_oem_retail_invoices', 'phone')) {
            Schema::table('xlr8_oem_retail_invoices', function (Blueprint $t) {
                $t->string('phone', 50)->nullable()->change();
            });
        }

        $now = now();
        if (Schema::hasTable('xlr8_iam_process') && ! DB::table('xlr8_iam_process')->where('code', 'SRVR')->exists()) {
            DB::table('xlr8_iam_process')->insert(['module_code' => 'SLS', 'code' => 'SRVR', 'name' => 'OEM service reports',
                'description' => 'Service workbook from Sarathi: RO Open, Lab, RO Billed, PIR, PRR, FS Claim, PRO, WAO, WAC (DEC-267)',
                'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        if (Schema::hasTable('xlr8_iam_permissions')) {
            foreach (self::PERMISSIONS as $name => $description) {
                if (! DB::table('xlr8_iam_permissions')->where('name', $name)->where('guard_name', 'web')->exists()) {
                    DB::table('xlr8_iam_permissions')->insert(['name' => $name, 'guard_name' => 'web', 'module_code' => 'SLS',
                        'process_code' => 'SRVR', 'description' => $description, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('xlr8_iam_permissions')) {
            $ids = DB::table('xlr8_iam_permissions')->whereIn('name', array_keys(self::PERMISSIONS))->where('guard_name', 'web')->pluck('id');
            DB::table('xlr8_iam_role_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('xlr8_iam_model_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('xlr8_iam_permissions')->whereIn('id', $ids)->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
        if (Schema::hasTable('xlr8_iam_process')) {
            DB::table('xlr8_iam_process')->where('code', 'SRVR')->delete();
        }
        if (Schema::hasColumn('xlr8_oem_retail_invoices', 'phone')) {
            DB::table('xlr8_oem_retail_invoices')->whereRaw('CHAR_LENGTH(phone) > 20')->update(['phone' => DB::raw('LEFT(phone, 20)')]);
            Schema::table('xlr8_oem_retail_invoices', function (Blueprint $t) {
                $t->string('phone', 20)->nullable()->change();
            });
        }
    }
};
