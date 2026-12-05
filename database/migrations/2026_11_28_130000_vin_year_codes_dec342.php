<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-342 (owner 28-11): the VIN year code of each financial year — the character the chassis number carries at a given
 * position for vehicles of that year (Current VIN), kept as history — and the rights of its master (process PRC · VINC).
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_vehicle_vin_year_codes';

    /** permission => description */
    private const PERMISSIONS = [
        'prc.vinc.vw' => 'View the VIN year codes (the chassis character of each financial year)',
        'prc.vinc.mg' => 'Add or change the VIN year codes',
    ];

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            Schema::create(self::TABLE, function (Blueprint $t) {
                $t->id();
                $t->string('financial_year', 9)->unique();   // 2026-27
                $t->unsignedTinyInteger('position')->default(1);   // 1-based position in the chassis number (owner 28-11: the 1st, e.g. S5L81545)
                $t->string('year_char', 1);
                $t->string('remarks', 255)->nullable();
                $t->boolean('is_active')->default(true);
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->unsignedBigInteger('deleted_by')->nullable();
                $t->timestamps();
                $t->softDeletes();
            });
        }
        $now = now();
        if (Schema::hasTable('xlr8_iam_process') && ! DB::table('xlr8_iam_process')->where('module_code', 'PRC')->where('code', 'VINC')->exists()) {
            DB::table('xlr8_iam_process')->insert(['module_code' => 'PRC', 'code' => 'VINC', 'name' => 'VIN Year Codes',
                'description' => 'The chassis character of each financial year (Current / Old VIN, DEC-342)', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        if (Schema::hasTable('xlr8_iam_permissions')) {
            foreach (self::PERMISSIONS as $name => $description) {
                if (! DB::table('xlr8_iam_permissions')->where('name', $name)->where('guard_name', 'web')->exists()) {
                    DB::table('xlr8_iam_permissions')->insert(['name' => $name, 'guard_name' => 'web', 'module_code' => 'PRC',
                        'process_code' => 'VINC', 'description' => $description, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('xlr8_iam_permissions')) {
            $ids = DB::table('xlr8_iam_permissions')->whereIn('name', array_keys(self::PERMISSIONS))->where('guard_name', 'web')->pluck('id');
            if (Schema::hasTable('xlr8_iam_role_has_permissions')) {
                DB::table('xlr8_iam_role_has_permissions')->whereIn('permission_id', $ids)->delete();
            }
            if (Schema::hasTable('xlr8_iam_model_has_permissions')) {
                DB::table('xlr8_iam_model_has_permissions')->whereIn('permission_id', $ids)->delete();
            }
            DB::table('xlr8_iam_permissions')->whereIn('id', $ids)->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
        if (Schema::hasTable('xlr8_iam_process')) {
            DB::table('xlr8_iam_process')->where('module_code', 'PRC')->where('code', 'VINC')->delete();
        }
        Schema::dropIfExists(self::TABLE);   // a new table of this migration (never a live table of another)
    }
};
