<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-236 — a variant is one price point (model code without its 2-character colour + price):
 * - `stem_code`  the OEM code without its colour (indexed; LMM TZU codes keep their full code — never grouped, DEC-235);
 * - `colours`    the variant's colours, `CODE:Name,…`;
 * - `merged_into` on a colour row merged into its variant (that row is soft-deleted, so a revert restores it exactly).
 * `stem_code` is backfilled for every row. down() first restores merged rows, then drops the columns.
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_vehicle_variant';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }
        Schema::table(self::TABLE, function (Blueprint $table) {
            if (! Schema::hasColumn(self::TABLE, 'stem_code')) {
                $table->string('stem_code', 40)->nullable()->after('code')->index('xlr8_vehicle_variant_stem_code_index');
            }
            if (! Schema::hasColumn(self::TABLE, 'colours')) {
                $table->string('colours', 2000)->nullable()->after('color_hex');
            }
            if (! Schema::hasColumn(self::TABLE, 'merged_into')) {
                $table->string('merged_into', 40)->nullable()->after('colours')->index('xlr8_vehicle_variant_merged_into_index');
            }
        });

        // set-based (two statements, fast on shared hosting): the code without its 2-character colour …
        DB::table(self::TABLE)->whereNull('stem_code')->update([
            'stem_code' => DB::raw('UPPER(CASE WHEN CHAR_LENGTH(TRIM(code)) > 2 THEN LEFT(TRIM(code), CHAR_LENGTH(TRIM(code)) - 2) ELSE TRIM(code) END)'),
        ]);
        // … except LMM TZU codes, which carry no colour suffix: their stem is the full code (DEC-235 #2)
        if (Schema::hasTable('xlr8_vehicle_pricing')) {
            DB::table(self::TABLE)->whereIn('code', DB::table('xlr8_vehicle_pricing')->where('price_list', 'LMM_TZU')->select('model_code'))
                ->update(['stem_code' => DB::raw('UPPER(TRIM(code))')]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }
        if (Schema::hasColumn(self::TABLE, 'merged_into')) {
            DB::table(self::TABLE)->whereNotNull('merged_into')->update(['deleted_at' => null, 'deleted_by' => null, 'merged_into' => null]);
        }
        Schema::table(self::TABLE, function (Blueprint $table) {
            foreach (['stem_code' => 'xlr8_vehicle_variant_stem_code_index', 'merged_into' => 'xlr8_vehicle_variant_merged_into_index'] as $column => $index) {
                if (Schema::hasColumn(self::TABLE, $column)) {
                    $table->dropIndex($index);
                    $table->dropColumn($column);
                }
            }
            if (Schema::hasColumn(self::TABLE, 'colours')) {
                $table->dropColumn('colours');
            }
        });
    }
};
