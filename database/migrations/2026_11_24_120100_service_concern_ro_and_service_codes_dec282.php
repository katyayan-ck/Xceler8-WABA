<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-304 (owner 24-11):
 *  - `xlr8_oem_svc_concerns`: `ro_number` (the Concerns sheet's "Repair Order: Repair Order Number" — the RO looked up in
 *    RO Open, RO Billed, WAO / WAC with "Repair Order"), `ro_service_type_code` (its Repair Order: Service Type as a
 *    `SVC_SERVICE_TYPE` code), and the form's dropdowns `service_category_code` / `service_type_code`, which replace the
 *    typed `service_category` / `service_type_manual` (dropped only when empty);
 *  - `xlr8_oem_svc_ro_open`: `service_category_code` / `service_type_code` (ServiceCategory / ServiceType as codes).
 */
return new class extends Migration
{
    private const CONCERNS = 'xlr8_oem_svc_concerns';

    private const RO_OPEN = 'xlr8_oem_svc_ro_open';

    public function up(): void
    {
        if (Schema::hasTable(self::CONCERNS)) {
            foreach (['ro_number' => 30, 'ro_service_type_code' => 150, 'service_category_code' => 150, 'service_type_code' => 150] as $column => $length) {
                if (! Schema::hasColumn(self::CONCERNS, $column)) {
                    Schema::table(self::CONCERNS, function (Blueprint $table) use ($column, $length): void {
                        $table->string($column, $length)->nullable();
                    });
                }
            }
            if (Schema::hasColumn(self::CONCERNS, 'ro_number') && ! $this->hasIndex(self::CONCERNS, 'xlr8_oem_svc_concerns_ro_number_index')) {
                Schema::table(self::CONCERNS, fn (Blueprint $table) => $table->index('ro_number'));
            }
            foreach (['service_category', 'service_type_manual'] as $column) {
                if (Schema::hasColumn(self::CONCERNS, $column) && ! DB::table(self::CONCERNS)->whereNotNull($column)->where($column, '<>', '')->exists()) {
                    Schema::table(self::CONCERNS, fn (Blueprint $table) => $table->dropColumn($column));
                }
            }
        }
        if (Schema::hasTable(self::RO_OPEN)) {
            foreach (['service_category_code', 'service_type_code'] as $column) {
                if (! Schema::hasColumn(self::RO_OPEN, $column)) {
                    Schema::table(self::RO_OPEN, fn (Blueprint $table) => $table->string($column, 150)->nullable());
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable(self::CONCERNS)) {
            foreach (['service_category' => 255, 'service_type_manual' => 255] as $column => $length) {
                if (! Schema::hasColumn(self::CONCERNS, $column)) {
                    Schema::table(self::CONCERNS, fn (Blueprint $table) => $table->string($column, $length)->nullable());
                }
            }
            if ($this->hasIndex(self::CONCERNS, 'xlr8_oem_svc_concerns_ro_number_index')) {
                Schema::table(self::CONCERNS, fn (Blueprint $table) => $table->dropIndex('xlr8_oem_svc_concerns_ro_number_index'));
            }
            foreach (['ro_number', 'ro_service_type_code', 'service_category_code', 'service_type_code'] as $column) {
                if (Schema::hasColumn(self::CONCERNS, $column)) {
                    Schema::table(self::CONCERNS, fn (Blueprint $table) => $table->dropColumn($column));
                }
            }
        }
        if (Schema::hasTable(self::RO_OPEN)) {
            foreach (['service_category_code', 'service_type_code'] as $column) {
                if (Schema::hasColumn(self::RO_OPEN, $column)) {
                    Schema::table(self::RO_OPEN, fn (Blueprint $table) => $table->dropColumn($column));
                }
            }
        }
    }

    private function hasIndex(string $table, string $index): bool
    {
        return collect(Schema::getIndexes($table))->contains(fn (array $i) => $i['name'] === $index);
    }
};
