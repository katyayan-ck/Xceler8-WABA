<?php

use App\Services\Vehicle\Pricing\SheetHeaderService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-277 (owner 19-11): a vehicle's Accessories Pack value (₹, blank = no rule) and its "Accessories Pack" column in the
 * Vehicle Info sheet's header registry. With a pack, the quotation / OTF accessories discount applies only while the
 * accessories chosen are worth at least pack × the price list's Acc Dsc Elg (100 % when the list has none). down()
 * removes both.
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_vehicle_variant';

    private const HEADERS = 'xlr8_vehicle_pricing_sheet_headers';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE) && ! Schema::hasColumn(self::TABLE, 'accessories_pack')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->decimal('accessories_pack', 15, 2)->nullable()->after('shield_pack')
                    ->comment('DEC-277: accessories pack value — the accessories discount needs pack × Acc Dsc Elg chosen');
            });
        }
        if (Schema::hasTable(self::HEADERS) && ! DB::table(self::HEADERS)->where('sheet_code', 'VEHICLE_INFO')->where('field_code', 'accessories_pack')->exists()) {
            $now = now();
            DB::table(self::HEADERS)->insert([
                'sheet_code' => 'VEHICLE_INFO', 'field_code' => 'accessories_pack', 'label' => 'Accessories Pack',
                'aliases' => json_encode(['Accessory Pack', 'Acc Pack', 'Accessories Pack Value', 'Acc. Pack']),
                'data_type' => 'decimal', 'is_required' => 0, 'sort_order' => 245, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
            app(SheetHeaderService::class)->forgetCache();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable(self::HEADERS)) {
            DB::table(self::HEADERS)->where('sheet_code', 'VEHICLE_INFO')->where('field_code', 'accessories_pack')->delete();
            app(SheetHeaderService::class)->forgetCache();
        }
        if (Schema::hasTable(self::TABLE) && Schema::hasColumn(self::TABLE, 'accessories_pack')) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn('accessories_pack'));
        }
    }
};
