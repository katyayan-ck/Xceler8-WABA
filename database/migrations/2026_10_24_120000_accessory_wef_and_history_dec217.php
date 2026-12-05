<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-217 / B-6 (BUG-301): accessories get an effective date and a price history, like the other pricing inputs.
 * - `xlr8_vehicle_accessories.wef_date`: the date from which the part's current price applies (set by the import when a
 *   part is new or its MRP / discount changes; blank on rows imported before this).
 * - `xlr8_vehicle_pricing_accessory_history`: one row per part the import adds or re-prices — the values before and
 *   after, the WEF and the action. Written only by `PricingHistoryService::accessory()`.
 * down() drops the history table and the column (the history rows are lost).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('xlr8_vehicle_accessories') && ! Schema::hasColumn('xlr8_vehicle_accessories', 'wef_date')) {
            Schema::table('xlr8_vehicle_accessories', function (Blueprint $table) {
                $table->date('wef_date')->nullable()->after('status');
            });
        }
        if (! Schema::hasTable('xlr8_vehicle_pricing_accessory_history')) {
            Schema::create('xlr8_vehicle_pricing_accessory_history', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('accessory_id')->nullable()->index();
                $table->string('part_no', 25)->index();
                $table->date('wef_date')->nullable();
                $table->string('action', 20);
                $table->json('payload')->nullable();
                $table->timestamps();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->softDeletes();
                $table->unsignedBigInteger('deleted_by')->nullable();
                $table->index(['part_no', 'wef_date'], 'acc_hist_part_wef_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('xlr8_vehicle_pricing_accessory_history');
        if (Schema::hasTable('xlr8_vehicle_accessories') && Schema::hasColumn('xlr8_vehicle_accessories', 'wef_date')) {
            Schema::table('xlr8_vehicle_accessories', function (Blueprint $table) {
                $table->dropColumn('wef_date');
            });
        }
    }
};
