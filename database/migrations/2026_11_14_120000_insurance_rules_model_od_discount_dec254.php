<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-254 (owner 14-11): an insurance base rule may be for one model (`model_code`, blank = every model) and carry its own
 * OD discount (`od_discount_rate`, now nullable — blank = the setting `pricing.insurance.od_discount_pct`; the stored
 * zeros were never imported values, so they become blank). The "Insu Premium" header registry gains "Model" and
 * "OD Disc %". Guarded; down() restores the previous shape.
 */
return new class extends Migration
{
    private const RULES = 'xlr8_vehicle_pricing_ins_base_rules';

    private const HEADERS = 'xlr8_vehicle_pricing_sheet_headers';

    /** @var list<array{field_code: string, label: string, aliases: list<string>, sort_order: int}> */
    private const NEW_HEADERS = [
        ['field_code' => 'model', 'label' => 'Model', 'aliases' => ['OEM Model', 'Vehicle Model'], 'sort_order' => 25],
        ['field_code' => 'od_disc', 'label' => 'OD Disc %', 'aliases' => ['OD Discount %', 'OD Discount', 'OD Disc'], 'sort_order' => 27],
    ];

    public function up(): void
    {
        if (Schema::hasTable(self::RULES)) {
            if (! Schema::hasColumn(self::RULES, 'model_code')) {
                Schema::table(self::RULES, function (Blueprint $table) {
                    $table->string('model_code', 30)->nullable()->index()->after('permit')->comment('DEC-254: blank = every model');
                });
            }
            if (Schema::hasColumn(self::RULES, 'od_discount_rate')) {
                Schema::table(self::RULES, function (Blueprint $table) {
                    $table->decimal('od_discount_rate', 8, 2)->nullable()->default(null)->comment('DEC-254: OD discount %, blank = the setting')->change();
                });
                DB::table(self::RULES)->where('od_discount_rate', 0)->update(['od_discount_rate' => null]);
            }
        }
        if (Schema::hasTable(self::HEADERS)) {
            foreach (self::NEW_HEADERS as $h) {
                if (! DB::table(self::HEADERS)->where('sheet_code', 'INSU_PREMIUM')->where('field_code', $h['field_code'])->exists()) {
                    DB::table(self::HEADERS)->insert(['sheet_code' => 'INSU_PREMIUM', 'field_code' => $h['field_code'], 'label' => $h['label'],
                        'aliases' => json_encode($h['aliases']), 'data_type' => 'string', 'is_required' => 0, 'sort_order' => $h['sort_order'],
                        'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable(self::HEADERS)) {
            DB::table(self::HEADERS)->where('sheet_code', 'INSU_PREMIUM')->whereIn('field_code', array_column(self::NEW_HEADERS, 'field_code'))->delete();
        }
        if (Schema::hasTable(self::RULES)) {
            if (Schema::hasColumn(self::RULES, 'od_discount_rate')) {
                DB::table(self::RULES)->whereNull('od_discount_rate')->update(['od_discount_rate' => 0]);
                Schema::table(self::RULES, function (Blueprint $table) {
                    $table->decimal('od_discount_rate', 8, 2)->default(0)->change();
                });
            }
            if (Schema::hasColumn(self::RULES, 'model_code')) {
                Schema::table(self::RULES, function (Blueprint $table) {
                    $table->dropIndex(['model_code']);
                    $table->dropColumn('model_code');
                });
            }
        }
    }
};
