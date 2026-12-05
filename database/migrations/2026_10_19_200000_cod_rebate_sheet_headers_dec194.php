<?php

use App\Services\Vehicle\Pricing\SheetHeaderService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-194: header registry rows for the "COD Tax Rebate" sheet of Vehicle-And-Pricing.xlsx (Permit | Reg Type |
 * RTO Rebate). down() removes them.
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_vehicle_pricing_sheet_headers';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE) || DB::table(self::TABLE)->where('sheet_code', 'COD_REBATE')->exists()) {
            return;
        }
        $now = now();
        DB::table(self::TABLE)->insert([
            ['sheet_code' => 'COD_REBATE', 'field_code' => 'permit', 'label' => 'Permit', 'aliases' => json_encode(['Vehicle Permit']), 'data_type' => 'string', 'is_required' => 1, 'sort_order' => 10, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['sheet_code' => 'COD_REBATE', 'field_code' => 'reg_type', 'label' => 'Reg Type', 'aliases' => json_encode(['Registration Type']), 'data_type' => 'string', 'is_required' => 1, 'sort_order' => 20, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['sheet_code' => 'COD_REBATE', 'field_code' => 'rto_rebate', 'label' => 'RTO Rebate', 'aliases' => json_encode(['Rebate', 'COD Rebate']), 'data_type' => 'string', 'is_required' => 1, 'sort_order' => 30, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
        ]);
        app(SheetHeaderService::class)->forgetCache();
    }

    public function down(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            DB::table(self::TABLE)->where('sheet_code', 'COD_REBATE')->delete();
            app(SheetHeaderService::class)->forgetCache();
        }
    }
};
