<?php

use App\Services\Vehicle\Pricing\SheetHeaderService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * BUG-304: the "Dealer Charges - Segment Wise" sheet gets a Kazam column (the table and master screen already have the
 * amount; the workbook could never set it). Header registry row `kazam`, after the sheet's last column. down() removes it.
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_vehicle_pricing_sheet_headers';

    private const SHEET = 'DEALER_CHARGES';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE) || DB::table(self::TABLE)->where('sheet_code', self::SHEET)->where('field_code', 'kazam')->exists()) {
            return;
        }
        $now = now();
        DB::table(self::TABLE)->insert([
            'sheet_code' => self::SHEET, 'field_code' => 'kazam', 'label' => 'Kazam', 'aliases' => json_encode(['Kazam Kit', 'Kazam Charges']),
            'data_type' => 'number', 'is_required' => 0, 'sort_order' => (int) DB::table(self::TABLE)->where('sheet_code', self::SHEET)->max('sort_order') + 10,
            'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        app(SheetHeaderService::class)->forgetCache();
    }

    public function down(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            DB::table(self::TABLE)->where('sheet_code', self::SHEET)->where('field_code', 'kazam')->delete();
            app(SheetHeaderService::class)->forgetCache();
        }
    }
};
