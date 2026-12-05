<?php

use App\Services\KeywordValueService;
use App\Services\OrgService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 27-11 — concern screens:
 * - DEC-323: `xlr8_oem_svc_concerns.repair_order_owner` (Concerns column AF "Repair Order Owner", as imported).
 * - DEC-324: `xlr8_oem_svc_concerns.ndc_remarks` (NDC Remarks, typed on Service → Concern).
 * - DEC-325: Concern Status (Dealer) values "Transferred to Sales Department" (service) and "Lost to Another Dealer" (both
 *   sides) in `CONCERN_DEALER_STATUS`, and `lost_dealer_name` / `lost_dealer_location` on the four concern tables.
 * Every step is guarded; down() drops the columns and removes the two values only when no concern uses them.
 */
return new class extends Migration
{
    /** @var list<string> the four concern tables */
    private const TABLES = ['xlr8_oem_sls_pre_concerns', 'xlr8_oem_sls_post_concerns', 'xlr8_oem_sls_itc_interactions', 'xlr8_oem_svc_concerns'];

    private const SVC = 'xlr8_oem_svc_concerns';

    /** @var array<string, string> code => value */
    private const VALUES = [
        'TRANSFERRED_TO_SALES_DEPARTMENT' => 'Transferred to Sales Department',
        'LOST_TO_ANOTHER_DEALER' => 'Lost to Another Dealer',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) use ($table) {
                if (! Schema::hasColumn($table, 'lost_dealer_name')) {
                    $t->string('lost_dealer_name', 150)->nullable()->after('dealer_status_code')->comment('DEC-325: Lost to Another Dealer — dealer name');
                }
                if (! Schema::hasColumn($table, 'lost_dealer_location')) {
                    $t->string('lost_dealer_location', 150)->nullable()->after('lost_dealer_name')->comment('DEC-325: Lost to Another Dealer — dealer location');
                }
            });
        }
        if (Schema::hasTable(self::SVC)) {
            Schema::table(self::SVC, function (Blueprint $t) {
                if (! Schema::hasColumn(self::SVC, 'repair_order_owner')) {
                    $t->string('repair_order_owner', 150)->nullable()->after('ro_number')->comment('DEC-323: Concerns column "Repair Order Owner"');
                }
                if (! Schema::hasColumn(self::SVC, 'ndc_remarks')) {
                    $t->text('ndc_remarks')->nullable()->after('psf_remarks')->comment('DEC-324: NDC Remarks');
                }
            });
        }
        if (Schema::hasTable('xlr8_utils_keyvalue')) {
            foreach (self::VALUES as $code => $value) {
                if (! DB::table('xlr8_utils_keyvalue')->where('keyword_code', 'CONCERN_DEALER_STATUS')->where('code', $code)->exists()) {
                    DB::table('xlr8_utils_keyvalue')->insert([
                        'keyword_code' => 'CONCERN_DEALER_STATUS', 'code' => $code, 'key' => $code, 'value' => $value,
                        'parent_id' => null, 'level' => 0, 'status' => 1, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
            $this->forget();
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $drop = array_values(array_filter(['lost_dealer_name', 'lost_dealer_location'], fn (string $c) => Schema::hasColumn($table, $c)));
            if ($drop !== []) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($drop));
            }
        }
        if (Schema::hasTable(self::SVC)) {
            $drop = array_values(array_filter(['repair_order_owner', 'ndc_remarks'], fn (string $c) => Schema::hasColumn(self::SVC, $c)));
            if ($drop !== []) {
                Schema::table(self::SVC, fn (Blueprint $t) => $t->dropColumn($drop));
            }
        }
        if (Schema::hasTable('xlr8_utils_keyvalue')) {
            foreach (array_keys(self::VALUES) as $code) {
                $used = false;
                foreach (self::TABLES as $table) {
                    $used = $used || (Schema::hasTable($table) && DB::table($table)->where('dealer_status_code', $code)->exists());
                }
                if (! $used) {
                    DB::table('xlr8_utils_keyvalue')->where('keyword_code', 'CONCERN_DEALER_STATUS')->where('code', $code)->delete();
                }
            }
            $this->forget();
        }
    }

    private function forget(): void
    {
        KeywordValueService::clearCache('CONCERN_DEALER_STATUS');
        OrgService::forgetCaches();
    }
};
