<?php

use App\Services\KeywordValueService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-278 (owner 19-11): the vehicle status is the only on-sale flag — `xlr8_vehicle_variant.is_active` is dropped.
 *
 * 1. `VEHICLE_STATUS` gains FRESH ("Fresh" — created from a price list, never completed).
 * 2. Every variant's status is made to carry what `is_active` said:
 *    - no status → ACTIVE when on sale, else INACTIVE;
 *    - ACTIVE but not on sale → INACTIVE;
 *    - INACTIVE / no status but on sale → ACTIVE;
 *    - INCOMPLETE never priced (no snapshot ever) → FRESH (a vehicle that was complete keeps INCOMPLETE).
 * 3. The column (and its index) is dropped.
 *
 * down() re-creates the column from the status (ACTIVE = 1) and maps FRESH back to INCOMPLETE; the FRESH key value stays.
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_vehicle_variant';

    private const KV = 'xlr8_utils_keyvalue';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE) || ! Schema::hasTable(self::KV)) {
            return;
        }
        $now = now();
        if (! DB::table(self::KV)->where('keyword_code', 'VEHICLE_STATUS')->where('code', 'FRESH')->whereNull('deleted_at')->exists()) {
            DB::table(self::KV)->insert(['keyword_code' => 'VEHICLE_STATUS', 'code' => 'FRESH', 'value' => 'Fresh', 'level' => 0, 'path' => '',
                'status' => 1, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        $id = fn (string $code) => DB::table(self::KV)->where('keyword_code', 'VEHICLE_STATUS')->where('code', $code)->whereNull('deleted_at')->value('id');
        [$active, $inactive, $incomplete, $fresh] = [$id('ACTIVE'), $id('INACTIVE'), $id('INCOMPLETE'), $id('FRESH')];

        if (Schema::hasColumn(self::TABLE, 'is_active') && $active && $inactive) {
            DB::transaction(function () use ($active, $inactive, $incomplete, $fresh, $now) {
                DB::table(self::TABLE)->whereNull('status_id')->update(['status_id' => DB::raw('CASE WHEN is_active = 1 THEN '.(int) $active.' ELSE '.(int) $inactive.' END')]);
                DB::table(self::TABLE)->where('status_id', $active)->where('is_active', 0)->update(['status_id' => $inactive]);
                DB::table(self::TABLE)->where('status_id', $inactive)->where('is_active', 1)->update(['status_id' => $active]);
                if ($incomplete && $fresh) {
                    DB::table(self::TABLE.' as v')->where('v.status_id', $incomplete)
                        ->whereNotExists(fn ($q) => $q->from('xlr8_vehicle_pricing_snapshots as s')->whereColumn('s.model_code', 'v.code'))
                        ->update(['v.status_id' => $fresh, 'v.updated_at' => $now]);
                }
            });
        }

        if (Schema::hasColumn(self::TABLE, 'is_active')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropIndex('xlr8_vehicle_variant_is_active_index');
                $table->dropColumn('is_active');
            });
        }
        KeywordValueService::clearCache('VEHICLE_STATUS');   // the new FRESH value is listed at once
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE) || Schema::hasColumn(self::TABLE, 'is_active')) {
            return;
        }
        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->boolean('is_active')->default(false)->after('csd_index')->index();
        });
        $id = fn (string $code) => DB::table(self::KV)->where('keyword_code', 'VEHICLE_STATUS')->where('code', $code)->whereNull('deleted_at')->value('id');
        [$active, $incomplete, $fresh] = [$id('ACTIVE'), $id('INCOMPLETE'), $id('FRESH')];
        if ($active) {
            DB::table(self::TABLE)->where('status_id', $active)->update(['is_active' => 1]);
        }
        if ($fresh && $incomplete) {
            DB::table(self::TABLE)->where('status_id', $fresh)->update(['status_id' => $incomplete]);
        }
        KeywordValueService::clearCache('VEHICLE_STATUS');
    }
};
