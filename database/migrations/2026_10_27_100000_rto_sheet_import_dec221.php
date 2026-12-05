<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-221 (owner 27-10) — the RTO sheet import:
 * - `xlr8_booking_rto` keeps what the RTO Manual tab says about the customer and the vehicle (`customer_name`,
 *   `model_name`, `variant_name` — also for an entry whose booking is not found) and the Vahan "pending at" as a keyword
 *   code (`pending_at`; `purpose` already holds the purpose); the HSRP statuses widen to 50 (they were cut at 10);
 * - `import_logs.import_type` gets `rto_sheet` (each run is logged);
 * - the keyword masters `RTO_PURPOSE` and `RTO_PENDING_AT` (their values are added by the import as the sheets use them).
 * down() drops the new columns / masters (with their values) and puts the column sizes and the type list back.
 */
return new class extends Migration
{
    private const MASTERS = [
        'RTO_PURPOSE' => ['RTO Purpose', 'Vahan application purpose (RTO sheet import, DEC-221)'],
        'RTO_PENDING_AT' => ['RTO Pending At', 'Vahan desk the application is pending at (RTO sheet import, DEC-221)'],
    ];

    private const TYPES = "'standard_users','rules_users','vehicle_definition','custom'";

    public function up(): void
    {
        if (Schema::hasTable('xlr8_booking_rto')) {
            Schema::table('xlr8_booking_rto', function (Blueprint $table) {
                if (! Schema::hasColumn('xlr8_booking_rto', 'customer_name')) {
                    $table->string('customer_name', 150)->nullable()->after('dms_otf');
                }
                if (! Schema::hasColumn('xlr8_booking_rto', 'model_name')) {
                    $table->string('model_name', 150)->nullable()->after('customer_name');
                }
                if (! Schema::hasColumn('xlr8_booking_rto', 'variant_name')) {
                    $table->string('variant_name', 150)->nullable()->after('model_name');
                }
                if (! Schema::hasColumn('xlr8_booking_rto', 'pending_at')) {
                    $table->string('pending_at', 150)->nullable()->after('pendat_id');
                }
                $table->string('prod_status', 50)->nullable()->change();
                $table->string('recieving_status', 50)->nullable()->change();
            });
        }
        if (Schema::hasTable('import_logs')) {
            DB::statement('ALTER TABLE import_logs MODIFY import_type ENUM('.self::TYPES.",'rto_sheet') NOT NULL DEFAULT 'standard_users'");
        }
        if (Schema::hasTable('xlr8_utils_keyword_master')) {
            foreach (self::MASTERS as $code => [$keyword, $description]) {
                if (! DB::table('xlr8_utils_keyword_master')->where('code', $code)->exists()) {
                    DB::table('xlr8_utils_keyword_master')->insert(['code' => $code, 'keyword' => $keyword, 'description' => $description,
                        'details' => $description, 'is_recursive' => 0, 'status' => 1, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('xlr8_utils_keyword_master')) {
            DB::table('xlr8_utils_keyvalue')->whereIn('keyword_code', array_keys(self::MASTERS))->delete();
            DB::table('xlr8_utils_keyword_master')->whereIn('code', array_keys(self::MASTERS))->delete();
        }
        if (Schema::hasTable('import_logs')) {
            DB::table('import_logs')->where('import_type', 'rto_sheet')->update(['import_type' => 'custom']);
            DB::statement('ALTER TABLE import_logs MODIFY import_type ENUM('.self::TYPES.") NOT NULL DEFAULT 'standard_users'");
        }
        if (Schema::hasTable('xlr8_booking_rto')) {
            Schema::table('xlr8_booking_rto', function (Blueprint $table) {
                foreach (['customer_name', 'model_name', 'variant_name', 'pending_at'] as $column) {
                    if (Schema::hasColumn('xlr8_booking_rto', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
            DB::table('xlr8_booking_rto')->update([
                'prod_status' => DB::raw('LEFT(prod_status, 10)'),
                'recieving_status' => DB::raw('LEFT(recieving_status, 10)'),
            ]);
            Schema::table('xlr8_booking_rto', function (Blueprint $table) {
                $table->string('prod_status', 10)->nullable()->change();
                $table->string('recieving_status', 10)->nullable()->change();
            });
        }
    }
};
