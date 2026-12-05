<?php

use App\Services\Vehicle\Pricing\SheetHeaderService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-205: a variant's colour RGB hex code (`#RRGGBB`, nullable — a blank one is guessed from the colour name on screen)
 * and its "Colour Hex" column in the Vehicle Info sheet's header registry. down() removes both.
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_vehicle_variant';

    private const HEADERS = 'xlr8_vehicle_pricing_sheet_headers';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE) && ! Schema::hasColumn(self::TABLE, 'color_hex')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->string('color_hex', 7)->nullable()->after('color_code');
            });
        }
        if (Schema::hasTable(self::HEADERS) && ! DB::table(self::HEADERS)->where('sheet_code', 'VEHICLE_INFO')->where('field_code', 'colour_hex')->exists()) {
            $now = now();
            DB::table(self::HEADERS)->insert([
                'sheet_code' => 'VEHICLE_INFO', 'field_code' => 'colour_hex', 'label' => 'Colour Hex', 'aliases' => json_encode(['Color Hex', 'Hex Code', 'Colour Hex Code', 'Color Hex Code']),
                'data_type' => 'string', 'is_required' => 0, 'sort_order' => 225, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
            app(SheetHeaderService::class)->forgetCache();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable(self::HEADERS)) {
            DB::table(self::HEADERS)->where('sheet_code', 'VEHICLE_INFO')->where('field_code', 'colour_hex')->delete();
            app(SheetHeaderService::class)->forgetCache();
        }
        if (Schema::hasTable(self::TABLE) && Schema::hasColumn(self::TABLE, 'color_hex')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropColumn('color_hex');
            });
        }
    }
};
