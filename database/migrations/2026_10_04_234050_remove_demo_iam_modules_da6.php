<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DA6 (DEC-100): remove the junk IAM demo modules `DEMO_MODULE` / `DEMOMODULE2` (already soft-deleted on 21-09) and the
 * process `DEMO_PROCESS` left under them. No permissions or grants point at them. down() puts the three rows back as they
 * were (modules soft-deleted).
 */
return new class extends Migration
{
    private const MODULES = ['DEMO_MODULE' => 'Demo Module', 'DEMOMODULE2' => 'Demo Module 2'];

    public function up(): void
    {
        if (Schema::hasTable('xlr8_iam_process')) {
            DB::table('xlr8_iam_process')->whereIn('module_code', array_keys(self::MODULES))->delete();
        }
        if (Schema::hasTable('xlr8_iam_module')) {
            DB::table('xlr8_iam_module')->whereIn('code', array_keys(self::MODULES))->delete();
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('xlr8_iam_module') || ! Schema::hasTable('xlr8_iam_process')) {
            return;
        }
        $now = now();
        foreach (self::MODULES as $code => $name) {
            if (! DB::table('xlr8_iam_module')->where('code', $code)->exists()) {
                DB::table('xlr8_iam_module')->insert(['code' => $code, 'name' => $name, 'is_active' => 0, 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => $now]);
            }
        }
        if (! DB::table('xlr8_iam_process')->where('code', 'DEMO_PROCESS')->exists()) {
            DB::table('xlr8_iam_process')->insert(['module_code' => 'DEMO_MODULE', 'code' => 'DEMO_PROCESS', 'name' => 'Demo Process', 'is_active' => 0, 'created_at' => $now, 'updated_at' => $now]);
        }
    }
};
